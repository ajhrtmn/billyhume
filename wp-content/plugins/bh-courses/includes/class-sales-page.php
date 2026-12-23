<?php
if (!defined('ABSPATH')) exit;

/**
 * The Sales Page: the /courses page (bhc_catalog_page_id) shows every course in its own box,
 * with everything needed to learn about it and buy it, plus the course-site footer. All of it
 * is edited in Customize -> Sales Page and stored in one option, bhc_sales.
 */
class BHC_Sales_Page {
    const OPTION = 'bhc_sales';

    public static function init(): void {
        add_action('customize_register', [self::class, 'customize'], 20);
        add_action('customize_preview_init', [self::class, 'enqueue_preview']);
        add_filter('bh_eco_nav_brand', [self::class, 'nav_logo']);
        add_filter('bh_eco_nav_items', [self::class, 'nav_items']);
        add_filter('bh_eco_nav_extra', [self::class, 'nav_course_logo']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('body_class', [self::class, 'body_class']);
        add_action('wp_footer', [self::class, 'render_footer'], 5);
        add_filter('bh_settings_transfer', [self::class, 'transfer_source']);
        add_action('admin_init', [self::class, 'adopt_typed_prices']);
    }

    /**
     * Once, after updating to 0.35: a price typed in a Sales Page course box ("$100.00") becomes
     * the course's own price when the course has none, so the course stays on sale.
     * WHY: the typed text is no longer shown; the course price (edit screen = Customize) is.
     */
    public static function adopt_typed_prices(bool $force = false): void {
        if (!$force && get_option('bhc_sales_prices_adopted')) return;
        if (!BHC_Gate::purchase_feature_enabled() || !class_exists('BH_Commerce') || !BH_Commerce::available()) return; // try again once the store is on
        foreach ((array) (self::settings()['courses'] ?? []) as $course_id => $box) {
            $cents = BHC_Gate::price_to_cents((string) ($box['purchase_price'] ?? ''));
            if (!$cents || get_post_type((int) $course_id) !== 'bh_course' || BHC_Gate::purchase_price_cents((int) $course_id) > 0) continue;
            BHC_Gate::set_purchase_price((int) $course_id, $cents);
            if (class_exists('OUS_DebugLog')) OUS_DebugLog::log('info', 'Sales Page price became the course price.', ['course' => (int) $course_id, 'cents' => $cents], 'BHC_Sales_Page');
        }
        update_option('bhc_sales_prices_adopted', BHC_VER, false);
    }

    /**
     * Debug Tools -> Copy settings between sites: the Sales Page option and the pictures it uses.
     * @param mixed $sources
     * @return array<string, array<string, mixed>>
     */
    public static function transfer_source($sources): array {
        $sources = is_array($sources) ? $sources : [];
        $sources['sales'] = [
            'label' => BHC_Words::get('admin.sales.transfer_label'), 'option' => self::OPTION,
            'image_paths' => ['header_logo', 'courses.*.title_logo', 'courses.*.purchase_image', 'courses.*.cart_image', 'courses.*.feature1_icon', 'courses.*.feature2_icon', 'courses.*.feature3_icon', 'bio_photo'],
            // WHY: each site numbers its courses differently, so course boxes travel by address name.
            'export_map' => [self::class, 'transfer_export_map'], 'import_map' => [self::class, 'transfer_import_map'],
        ];
        return $sources;
    }

    /**
     * @param array<string, mixed> $value
     * @param (callable(int): string)|null $name_of course id => address name; Match a Local export
     *        passes one that reads the other site's courses.
     * @return array<string, mixed>
     */
    public static function transfer_export_map(array $value, ?callable $name_of = null): array {
        $by_name = [];
        foreach ((array) ($value['courses'] ?? []) as $id => $box) {
            $name = $name_of ? (string) $name_of((int) $id) : (string) get_post_field('post_name', (int) $id);
            if ($name !== '') $by_name[$name] = $box;
        }
        $value['courses'] = $by_name;
        return $value;
    }

    /**
     * @param array<string, mixed> $value
     * @return array{0: array<string, mixed>, 1: string[]}
     */
    public static function transfer_import_map(array $value): array {
        $by_id = [];
        $notes = [];
        foreach ((array) ($value['courses'] ?? []) as $name => $box) {
            if (is_int($name) || ctype_digit((string) $name)) {
                $notes[] = BHC_Words::get('admin.sales.transfer_old_file');
                continue;
            }
            $found = get_posts(['post_type' => 'bh_course', 'name' => (string) $name, 'post_status' => 'any', 'numberposts' => 1, 'fields' => 'ids']);
            if ($found) $by_id[(int) $found[0]] = $box;
            else $notes[] = BHC_Words::get('admin.sales.transfer_not_here', ['name' => (string) $name]);
        }
        // Boxes for courses the file doesn't mention stay as they are here.
        $value['courses'] = $by_id + (array) (self::settings()['courses'] ?? []);
        return [$value, array_values(array_unique($notes))];
    }

    /* ---------------- settings ---------------- */

    /** @return array<string, mixed> */
    public static function settings(): array {
        $s = get_option(self::OPTION, []);
        return is_array($s) ? $s : [];
    }

    /** @return mixed */
    private static function course_setting(int $course_id, string $key) {
        return self::settings()['courses'][$course_id][$key] ?? null;
    }

    /** @return int[] published courses, in the Courses screen's order */
    public static function course_ids(): array {
        return array_map('intval', get_posts([
            'post_type' => 'bh_course', 'post_status' => 'publish', 'numberposts' => 10, 'fields' => 'ids',
            'orderby' => ['menu_order' => 'ASC', 'date' => 'ASC'],
        ]));
    }

    public static function is_sales_page(): bool {
        $id = (int) get_option('bhc_catalog_page_id', 0);
        return $id > 0 && is_page($id);
    }

    /* ---------------- top bar (core's eco-nav) ---------------- */

    public static function nav_logo(string $html): string {
        $logo = (int) (self::settings()['header_logo'] ?? 0);
        if (!$logo) return $html;
        $img = wp_get_attachment_image($logo, 'medium', false, ['alt' => get_bloginfo('name'), 'loading' => 'eager']);
        return $img ?: $html;
    }

    /**
     * @param mixed $items
     * @return array<int, array<string, mixed>>
     */
    public static function nav_items($items): array {
        $items = is_array($items) ? $items : [];
        if (!(self::settings()['hide_contests'] ?? true)) return $items;
        return array_values(array_filter($items, fn($it) => ($it['match'] ?? '') !== 'Contests'));
    }

    /**
     * @param string[] $classes
     * @return string[]
     */
    public static function body_class(array $classes): array {
        if (self::is_sales_page()) $classes[] = 'bhc-sales-page-body';
        return $classes;
    }

    public static function enqueue(): void {
        if (!self::is_sales_page() && !self::is_checkout() && !apply_filters('bh_standalone_surface', false)) return;
        wp_enqueue_style('bhc-sales', BHC_URL . 'assets/css/sales.css', [], BHC_VER);
        // Fonts picked with the text boxes' Font menu (all of them while editing in Customize).
        if (self::is_sales_page() && class_exists('BHY_Style')) {
            $fonts = is_customize_preview() ? BHY_Style::preview_all_fonts_url() : BHY_Style::fonts_url_for_text((string) wp_json_encode(self::settings()) . implode('', array_map(fn($id) => (string) get_post_field('post_content', $id), self::course_ids())));
            if ($fonts !== '') wp_enqueue_style('bhc-sales-fonts', $fonts, [], null);
        }
        // The cart panel and PayPal window (sales.ts).
        if (self::is_sales_page()) {
            $deps = [];
            foreach (self::course_ids() as $id) {
                if (!$deps && self::course_setting($id, 'trailer')) {
                    wp_enqueue_script('bhc-bunny-playerjs', 'https://assets.mediadelivery.net/playerjs/player-0.1.0.min.js', [], null, true);
                    $deps[] = 'bhc-bunny-playerjs';
                }
            }
            wp_enqueue_script('bhc-sales', BHC_URL . 'assets/js/sales.js', $deps, BHC_VER, true);
        }
    }

    /* ---------------- page ---------------- */

    public static function render(): string {
        $ids = self::course_ids();
        ob_start();
        echo '<div class="bhc-sales">';
        if (!$ids) echo '<p class="bhc-empty">' . BHC_Words::e('sales.no_courses') . '</p>';
        foreach ($ids as $course_id) echo self::render_course($course_id);
        echo self::faq();
        echo self::bio();
        echo '</div>';
        return (string) ob_get_clean();
    }

    /** @return array<int, array{q: string, a: string}> the Customizer list, or Billy's questions in words.php until it's edited */
    public static function faq_rows(): array {
        $saved = self::settings()['faq'] ?? null;
        $rows = is_string($saved) ? json_decode($saved, true) : null;
        if (!is_array($rows)) {
            $rows = [];
            for ($i = 1; $i <= 9; $i++) $rows[] = ['q' => BHC_Words::get('sales.faq' . $i . '_q'), 'a' => BHC_Words::get('sales.faq' . $i . '_a')];
        }
        $out = [];
        foreach ($rows as $r) {
            if (is_array($r) && trim((string) ($r['q'] ?? '')) !== '') $out[] = ['q' => (string) $r['q'], 'a' => (string) ($r['a'] ?? '')];
        }
        return $out;
    }

    /** FAQ under all the course boxes: a ? in a circle beside each question; click to open the answer. */
    private static function faq(): string {
        $rows = self::faq_rows();
        $items = '';
        foreach ($rows as $r) {
            // name="": the browser keeps one answer open at a time (opening one closes the last).
            $items .= '<details class="bhc-faq-item" name="bhc-faq"><summary><span class="bhc-faq-icon" aria-hidden="true">?</span>'
                . '<span class="bhc-faq-q">' . esc_html($r['q']) . '</span></summary>'
                . '<div class="bhc-faq-a">' . wpautop(make_clickable(esc_html($r['a']))) . '</div></details>';
        }
        // <div role="region">, not <section>: Automatic.css pads every <section> (CLAUDE.md rule 10).
        return '<div class="bhc-sales-faq" role="region" data-bhc-faq aria-labelledby="bhc-faq-title"' . ($rows ? '' : ' hidden') . '>'
            . '<h2 class="bhc-sales-faq-heading" id="bhc-faq-title">' . BHC_Words::e('sales.faq_heading') . '</h2>'
            . '<div class="bhc-faq-list">' . $items . '</div></div>';
    }

    /** @return array<int, array{label: string, url: string}> the Customizer list, or Billy's three link names (no addresses yet) */
    public static function bio_link_rows(): array {
        $saved = self::settings()['bio_links'] ?? null;
        $rows = is_string($saved) ? json_decode($saved, true) : null;
        if (!is_array($rows)) {
            $rows = array_map(fn($label) => ['label' => $label, 'url' => ''], [BHC_Words::get('sales.bio_link1'), BHC_Words::get('sales.bio_link2'), BHC_Words::get('sales.bio_link3')]);
        }
        $out = [];
        foreach ($rows as $r) {
            if (is_array($r)) $out[] = ['label' => trim((string) ($r['label'] ?? '')), 'url' => trim((string) ($r['url'] ?? ''))];
        }
        return $out;
    }

    /** "About Billy" under the FAQ: photo, a few paragraphs, and links (only those with an address). */
    private static function bio(): string {
        $s = self::settings();
        $text = trim((string) ($s['bio_text'] ?? ''));
        if ($text === '') return '';
        $photo = (int) ($s['bio_photo'] ?? 0);
        $heading = (string) ($s['bio_heading'] ?? BHC_Words::get('sales.bio_heading'));
        $img = $photo ? (string) wp_get_attachment_image($photo, 'medium_large', false, ['sizes' => '180px', 'loading' => 'lazy']) : '';
        $links = '';
        foreach (self::bio_link_rows() as $r) {
            if ($r['label'] === '' || $r['url'] === '') continue;
            $links .= '<li><a href="' . esc_url($r['url']) . '" target="_blank" rel="noopener">' . esc_html($r['label']) . '</a></li>';
        }
        return '<div class="bhc-sales-bio" role="region" data-bhc-bio aria-labelledby="bhc-bio-title">'
            . ($img !== '' ? '<div class="bhc-sales-bio-photo" data-bhc-bio-photo>' . $img . '</div>' : '')
            . '<div class="bhc-sales-bio-body"><h2 class="bhc-sales-bio-heading" id="bhc-bio-title">' . esc_html($heading) . '</h2>'
            . '<div class="bhc-sales-bio-text">' . wpautop(wp_kses_post($text)) . '</div>'
            . ($links !== '' ? '<ul class="bhc-sales-bio-links" data-bhc-bio-links>' . $links . '</ul>' : '')
            . '</div></div>';
    }

    private static function render_course(int $course_id): string {
        // id = the course's slug, so /courses/#low-end-theory jumps straight to this box.
        $out = '<article class="bhc-sales-course" id="' . esc_attr(self::anchor($course_id)) . '" data-bhc-sales-course="' . $course_id . '">';
        // WHY the video comes first: it floats right, and only what follows can wrap around it.
        $out .= '<div class="bhc-sales-top"><div class="bhc-sales-trailer" data-bhc-video-size="' . self::video_choice($course_id, 'trailer_size') . '" data-bhc-video-shape="' . self::video_choice($course_id, 'trailer_shape') . '">' . self::trailer($course_id) . '</div>';
        $out .= '<div class="bhc-sales-info">';
        $out .= '<div class="bhc-sales-head">' . self::title($course_id);
        $buying = !self::owns($course_id) && (self::for_sale($course_id) || self::course_setting($course_id, 'buy_url'));
        $out .= '<a class="bhc-btn bhc-sales-buy" href="' . esc_url($buying ? self::buy_url($course_id) : (string) get_permalink($course_id)) . '">'
            . ($buying ? BHC_Words::e('sales.buy_now') : BHC_Words::e('landing.go_to_course')) . '</a></div>';
        $out .= '<div class="bhc-sales-desc">' . self::description($course_id) . '</div>';
        $out .= '</div>';
        $out .= self::contents($course_id);
        $out .= '</div>';
        $out .= self::purchase($course_id);
        $out .= self::features($course_id);
        $out .= self::testimonials($course_id);
        return $out . '</article>';
    }

    /** @return array<int, array{name: string, detail: string, text: string}> */
    public static function testimonial_rows(int $course_id): array {
        $rows = json_decode((string) (self::course_setting($course_id, 'testimonials') ?? '[]'), true);
        if (!is_array($rows)) return [];
        $out = [];
        foreach ($rows as $r) {
            if (!is_array($r) || trim((string) ($r['text'] ?? '')) === '') continue;
            $out[] = ['name' => (string) ($r['name'] ?? ''), 'detail' => (string) ($r['detail'] ?? ''), 'text' => (string) $r['text']];
        }
        return $out;
    }

    /**
     * Testimonials: boxes drifting slowly across (sales.ts loops them), each showing the first
     * lines; hovering, focusing or tapping one shows the whole thing. Hidden until one is added.
     */
    private static function testimonials(int $course_id): string {
        $rows = self::testimonial_rows($course_id);
        $items = '';
        foreach ($rows as $r) {
            $items .= '<figure class="bhc-testi" tabindex="0"><blockquote><p>' . nl2br(esc_html($r['text'])) . '</p></blockquote>'
                . '<figcaption>' . ($r['name'] !== '' ? '<strong>' . esc_html($r['name']) . '</strong>' : '')
                . ($r['detail'] !== '' ? '<span>' . esc_html($r['detail']) . '</span>' : '') . '</figcaption></figure>';
        }
        return '<div class="bhc-sales-testimonials" data-bhc-testimonials' . ($rows ? '' : ' hidden') . '>'
            . '<h3 class="bhc-sales-testimonials-heading">' . BHC_Words::e('sales.testimonials_heading') . '</h3>'
            . '<div class="bhc-testi-viewport"><div class="bhc-testi-track">' . $items . '</div></div>'
            . '<div class="bhc-testi-pop" role="tooltip" hidden></div></div>';
    }

    /** The three promises under the purchase area: icon, title, two sentences each. */
    private static function features(int $course_id): string {
        $items = '';
        for ($i = 1; $i <= 3; $i++) {
            $icon_id = (int) self::course_setting($course_id, 'feature' . $i . '_icon');
            $icon = $icon_id
                ? (string) wp_get_attachment_image($icon_id, 'medium', false, ['alt' => '', 'class' => 'bhc-sales-feature-img'])
                : '<img class="bhc-sales-feature-img" src="' . esc_url(BHC_URL . 'assets/img/feature-' . $i . '.png') . '" alt="">';
            $title = (string) (self::course_setting($course_id, 'feature' . $i . '_title') ?? BHC_Words::get('sales.feature' . $i . '_title'));
            $text = (string) (self::course_setting($course_id, 'feature' . $i . '_text') ?? BHC_Words::get('sales.feature' . $i . '_text'));
            $items .= '<div class="bhc-sales-feature" data-bhc-feature="' . $i . '"><div class="bhc-sales-feature-icon">' . $icon . '</div>'
                . '<h3 class="bhc-sales-feature-title">' . esc_html($title) . '</h3>'
                . '<p class="bhc-sales-feature-text">' . nl2br(esc_html($text)) . '</p></div>';
        }
        return '<div class="bhc-sales-features">' . $items . '</div>';
    }

    /**
     * The course's WooCommerce product when it's sold on its own here (set a price in the course's
     * Access box); 0 for free and supporter-only courses, or before a price is saved.
     */
    private static function product_id(int $course_id): int {
        if (!class_exists('BHC_Gate') || !BHC_Gate::has_purchase_option($course_id) || !function_exists('wc_get_checkout_url')) return 0;
        $product_id = (int) get_post_meta($course_id, '_bhm_purchase_wc_product_id', true);
        return $product_id && get_post_status($product_id) === 'publish' ? $product_id : 0;
    }

    /** Signed in and already able to open the course (bought it, a supporter, or it's free). */
    private static function owns(int $course_id): bool {
        return is_user_logged_in() && class_exists('BHC_Gate') && BHC_Gate::user_can_access_course(get_current_user_id(), $course_id);
    }

    /** "Buy it as a gift" (bh-monetization-woo), for owners too; '' when that plugin is off or it isn't sold. */
    private static function gift(int $course_id): string {
        $product_id = self::product_id($course_id);
        return $product_id ? (string) apply_filters('bhm_gift_form', '', $product_id) : '';
    }

    private static function for_sale(int $course_id): bool {
        return self::product_id($course_id) > 0;
    }

    /**
     * Where Check Out, More payment options and PayPal go: the Customizer link if one is set, else
     * the checkout with this course already in the cart.
     * WHY a buy link: a bare checkout link lands on an empty cart.
     */
    private static function checkout_url(int $course_id): string {
        $url = (string) self::course_setting($course_id, 'checkout_url');
        if ($url !== '') return $url;
        $product_id = self::product_id($course_id);
        return $product_id ? BHC_Gate::buy_link($product_id) : (string) get_permalink($course_id);
    }

    /**
     * The price shown: once the course is for sale, what checkout will charge (a store sale
     * price or launch offer shown against the regular price, as on the course page). The
     * Empty for a course that isn't sold on its own.
     * @return array{now: string, was: string, note: string}
     */
    private static function price(int $course_id): array {
        $product = self::for_sale($course_id) && function_exists('wc_get_product') ? wc_get_product(self::product_id($course_id)) : null;
        if (!$product) return ['now' => '', 'was' => '', 'note' => ''];
        $plain = fn(float $v): string => html_entity_decode(wp_strip_all_tags(wc_price($v)), ENT_QUOTES, 'UTF-8');
        // An automatic launch coupon (bh-monetization-woo), if one applies; null otherwise.
        $offer = apply_filters('bhm_product_offer', null, $product->get_id());
        if (is_array($offer)) {
            $left = (int) ($offer['remaining'] ?? 0);
            $note = $left ? BHC_Words::get($left === 1 ? 'landing.offer_one_left' : 'landing.offer_left', ['count' => $left]) : BHC_Words::get('landing.offer');
            return ['now' => $plain((float) $offer['price']), 'was' => $plain((float) $offer['regular']), 'note' => $note];
        }
        // The course's own price (what Customize previews), or the store's sale price below it.
        $regular = BHC_Gate::purchase_price_cents($course_id) / 100;
        $now = $product->is_on_sale() ? min($regular, (float) $product->get_sale_price()) : $regular;
        return ['now' => $plain($now), 'was' => $regular > $now ? $plain($regular) : '', 'note' => ''];
    }

    /**
     * "Already purchased? Log in here": the Account login (styled, with its own styled password
     * reset), coming back to the course afterwards; WordPress's login if core's portal is missing.
     */
    private static function login_url(int $course_id): string {
        $course = (string) get_permalink($course_id);
        if (!class_exists('BHI_Portal')) return wp_login_url($course);
        return add_query_arg('redirect_to', rawurlencode($course), home_url('/' . BHI_Portal::REWRITE_SLUG . '/'));
    }

    private static function image_html(int $attachment_id, int $course_id, string $size = 'large'): string {
        $id = $attachment_id ?: (int) get_post_thumbnail_id($course_id);
        return $id ? (string) wp_get_attachment_image($id, $size, false, ['alt' => get_the_title($course_id)]) : '';
    }

    /**
     * Full-width purchase area: picture, heading, price, text, the three ways to pay, and a way in
     * for people who already bought. The cart panel opens from Add to Cart (sales.ts).
     * Free and supporter-only courses get a plain way in instead.
     */
    // The cart panel's wording for sales.ts (words.php cart.*).
    const CART_WORDS = ['remove', 'fewer', 'more', 'empty', 'error'];

    private static function purchase(int $course_id): string {
        $title = get_the_title($course_id);
        $heading = (string) (self::course_setting($course_id, 'purchase_heading') ?? BHC_Words::get('sales.purchase_heading', ['course' => $title]));
        $p = self::price($course_id);
        $price = $p['now'];
        $text = (string) (self::course_setting($course_id, 'purchase_text') ?? '');
        $checkout = self::checkout_url($course_id);
        // WHY: a PayPal payment link makes no order, so it can't open the course; once the course
        // has a product, PayPal is paid for at checkout (WooCommerce's PayPal plugin) instead.
        $paypal = self::for_sale($course_id) ? '' : (string) (self::course_setting($course_id, 'paypal_url') ?? '');
        $sells = self::for_sale($course_id) || $paypal !== '' || (string) self::course_setting($course_id, 'checkout_url') !== '';
        $art = self::image_html((int) self::course_setting($course_id, 'purchase_image'), $course_id);
        $cart_img = self::image_html((int) (self::course_setting($course_id, 'cart_image') ?: self::course_setting($course_id, 'purchase_image')), $course_id, 'medium');
        $dialog_id = 'bhc-cart-' . $course_id;

        $out = '<div class="bhc-sales-purchase">';
        $out .= '<div class="bhc-sales-purchase-art">' . $art . '</div>';
        $out .= '<div class="bhc-sales-purchase-body">';
        $out .= '<h3 class="bhc-sales-purchase-heading">' . esc_html($heading) . '</h3>';
        $out .= '<p class="bhc-sales-price"' . ($price === '' ? ' hidden' : '') . '>'
            . ($p['was'] !== '' ? '<del>' . esc_html($p['was']) . '</del> ' : '') . esc_html($price) . '</p>';
        if ($p['note'] !== '') $out .= '<p class="bhc-sales-offer">' . esc_html($p['note']) . '</p>';
        $out .= '<div class="bhc-sales-purchase-text">' . wpautop(wp_kses_post($text)) . '</div>';
        if (!$sells || self::owns($course_id)) {
            // Free or supporter-only: nothing to pay for here, so just the way in.
            $out .= '<div class="bhc-sales-purchase-actions"><a class="bhc-btn" href="' . esc_url((string) get_permalink($course_id)) . '">' . BHC_Words::e('landing.go_to_course') . '</a></div>';
            return $out . self::gift($course_id) . '</div></div>';
        }
        $out .= '<div class="bhc-sales-purchase-actions">';
        $out .= '<button type="button" class="bhc-btn bhc-sales-cart-btn" data-bhc-cart-open="' . esc_attr($dialog_id) . '">' . BHC_Words::e('sales.add_to_cart') . '</button>';
        $out .= '<a class="bhc-sales-paypal" href="' . esc_url($paypal !== '' ? $paypal : $checkout) . '"' . ($paypal !== '' ? ' data-bhc-paypal' : '') . '>' . BHC_Words::html('sales.paypal', ['paypal' => '<strong>PayPal</strong>']) . '</a>';
        $out .= '</div>';
        $out .= '<a class="bhc-sales-more" href="' . esc_url($checkout) . '">' . BHC_Words::e('sales.more_options') . '</a>';
        $out .= self::gift($course_id);
        if (!is_user_logged_in()) $out .= '<p class="bhc-sales-owned">' . BHC_Words::e('sales.already_purchased') . ' <a href="' . esc_url(self::login_url($course_id)) . '">' . BHC_Words::e('sales.log_in') . '</a></p>';
        $out .= '</div></div>';

        // The cart panel: a <dialog>, so Esc, focus and the dimmed backdrop come from the browser.
        // With WooCommerce, sales.ts makes it the real cart (Store API); this markup is the fallback.
        $live = self::for_sale($course_id) && (string) self::course_setting($course_id, 'checkout_url') === '' && function_exists('wc_get_checkout_url');
        $store = $live ? ' data-store="' . esc_url(rest_url('wc/store/v1/')) . '" data-product="' . (int) self::product_id($course_id) . '" data-checkout="' . esc_url(wc_get_checkout_url()) . '" data-words="' . esc_attr((string) wp_json_encode(array_combine(self::CART_WORDS, array_map(fn($k) => BHC_Words::get('cart.' . $k), self::CART_WORDS)))) . '"' : '';
        $out .= '<dialog class="bhc-cart" id="' . esc_attr($dialog_id) . '" aria-labelledby="' . esc_attr($dialog_id) . '-title"' . $store . '>';
        $out .= '<div class="bhc-cart-head"><h2 id="' . esc_attr($dialog_id) . '-title">' . BHC_Words::e('cart.title') . '</h2>'
            . '<button type="button" class="bhc-cart-close" data-bhc-cart-close aria-label="' . esc_attr(BHC_Words::get('cart.close')) . '">&times;</button></div>';
        $out .= '<div class="bhc-cart-items" data-bhc-cart-items aria-live="polite"><div class="bhc-cart-item"><div class="bhc-cart-thumb">' . $cart_img . '</div>'
            . '<div class="bhc-cart-name"><strong>' . esc_html($title) . '</strong>'
            // WHY: the panel is a preview (nothing is in WooCommerce's cart until Check Out), so Remove just closes it.
            . '<button type="button" class="bhc-cart-remove" data-bhc-cart-close>' . BHC_Words::e('cart.remove') . '</button>'
            . '</div>'
            . '<span class="bhc-cart-price" data-bhc-cart-price>' . esc_html($price) . '</span></div></div>';
        $out .= '<div class="bhc-cart-total"><span>' . BHC_Words::e('cart.estimated_total') . '</span><strong data-bhc-cart-price data-bhc-cart-total>' . esc_html($price) . '</strong></div>';
        $out .= '<p class="bhc-cart-note">' . BHC_Words::e('cart.note') . '</p>';
        $out .= '<a class="bhc-btn bhc-cart-checkout" data-bhc-cart-checkout href="' . esc_url($checkout) . '">' . BHC_Words::e('cart.checkout') . '</a>';
        $out .= '</dialog>';
        return $out;
    }

    /**
     * The course title: its logo when there is one (the Customize "Title logo", else a file
     * shipped as assets/img/course-logo-<slug>.png), otherwise plain text. The logo's alt text
     * is the course name, so the heading still reads "Low End Theory" to search engines and
     * screen readers.
     */
    private static function title(int $course_id): string {
        $name = get_the_title($course_id);
        $img = self::logo_img($course_id);
        return $img !== ''
            ? '<h2 class="bhc-sales-title bhc-sales-title-logo">' . $img . '</h2>'
            : '<h2 class="bhc-sales-title">' . esc_html($name) . '</h2>';
    }

    /** The course's logo as an <img> (Customize "Title logo", else the shipped file), or ''. */
    public static function logo_img(int $course_id, string $variant = ''): string {
        $name = get_the_title($course_id);
        $chosen = $variant === '' ? (int) self::course_setting($course_id, 'title_logo') : 0;
        if ($chosen) {
            $img = (string) wp_get_attachment_image($chosen, 'large', false, ['alt' => $name]);
            if ($img !== '') return $img;
        }
        $base = 'assets/img/course-logo-' . sanitize_file_name(self::anchor($course_id));
        $file = $base . ($variant !== '' ? '-' . $variant : '') . '.png';
        if (!file_exists(BHC_PATH . $file)) {
            if ($variant === '') return '';
            return self::logo_img($course_id); // no bar version yet: use the main logo
        }
        $size = @getimagesize(BHC_PATH . $file); // width/height so the page doesn't jump as it loads
        $dims = $size ? ' width="' . (int) $size[0] . '" height="' . (int) $size[1] . '"' : '';
        return '<img src="' . esc_url(BHC_URL . $file) . '?ver=' . BHC_VER . '" alt="' . esc_attr($name) . '"' . $dims . '>';
    }

    /**
     * The course logo in the top bar, linking to the course, on the course's lessons, its
     * Downloads page (not the Sales Page, the course page or My Notes, which shows it per course).
     */
    public static function nav_course_logo(string $html): string {
        $course_id = self::bar_course();
        if (!$course_id) return $html;
        $img = self::logo_img($course_id, 'nav'); // course-logo-<slug>-nav.png if there is one
        return $img === '' ? $html : $html . '<a href="' . esc_url((string) get_permalink($course_id)) . '" class="bh-eco-nav-course">' . $img . '</a>';
    }

    /** Which course's logo the top bar shows on this page; 0 for none. */
    private static function bar_course(): int {
        if (is_singular('bh_lesson')) return BHC_PostTypes::course_for_lesson((int) get_queried_object_id());
        if (is_singular('bh_course') && class_exists('BHC_Downloads') && BHC_Downloads::is_requested()) return (int) get_queried_object_id();
        return 0;
    }

    /** The course box's jump-to name: its slug (e.g. low-end-theory). */
    public static function anchor(int $course_id): string {
        return (string) get_post_field('post_name', $course_id) ?: 'course-' . $course_id;
    }

    /** e.g. https://billyhume.net/courses/#low-end-theory */
    public static function anchor_url(int $course_id): string {
        $page = (int) get_option('bhc_catalog_page_id', 0);
        return ($page ? (string) get_permalink($page) : home_url('/courses/')) . '#' . self::anchor($course_id);
    }

    /** Buy Now: the Customizer link if set, else checkout with the course in the cart (the course page if it isn't sold). */
    private static function buy_url(int $course_id): string {
        $url = (string) self::course_setting($course_id, 'buy_url');
        return $url !== '' ? $url : self::checkout_url($course_id);
    }

    private static function description(int $course_id): string {
        $html = self::course_setting($course_id, 'description');
        if (is_string($html) && trim(wp_strip_all_tags($html)) !== '') return wpautop(wp_kses_post($html));
        return wpautop(wp_kses_post((string) get_post_field('post_content', $course_id)));
    }

    /** @return array<int, array{title: string, text: string}> the Customizer list, or the lessons until it's edited */
    public static function contents_rows(int $course_id): array {
        $saved = self::course_setting($course_id, 'contents');
        if (is_string($saved) && $saved !== '') {
            $rows = json_decode($saved, true);
            if (is_array($rows)) return array_map(fn($r) => ['title' => (string) ($r['title'] ?? ''), 'text' => (string) ($r['text'] ?? '')], array_filter($rows, 'is_array'));
        }
        $rows = [];
        foreach (BHC_PostTypes::lesson_order($course_id) as $lesson_id) {
            if (get_post_status($lesson_id) !== 'publish') continue;
            $rows[] = ['title' => get_the_title($lesson_id), 'text' => has_excerpt($lesson_id) ? (string) get_the_excerpt($lesson_id) : ''];
        }
        return $rows;
    }

    private static function contents(int $course_id): string {
        $rows = self::contents_rows($course_id);
        if (!$rows) return '';
        $items = '';
        // Each chapter with a description opens on its own; the shared name keeps one open at a time.
        $group = 'bhc-toc-' . $course_id;
        foreach ($rows as $r) {
            $title = '<strong>' . esc_html($r['title']) . '</strong>';
            $items .= $r['text'] !== ''
                ? '<li><details class="bhc-sales-toc-item" name="' . esc_attr($group) . '"><summary>' . $title . '</summary><p>' . nl2br(esc_html($r['text'])) . '</p></details></li>'
                : '<li>' . $title . '</li>';
        }
        // <details>: closed by default so the description stays in view; opens on click, no script.
        return '<details class="bhc-sales-toc"><summary>' . BHC_Words::e('sales.contents')
            . ' <span class="bhc-sales-toc-count">' . BHC_Words::e('sales.contents_count', ['count' => count($rows)]) . '</span></summary>'
            . '<ol>' . $items . '</ol></details>';
    }

    // Customize choices for the video; the first of each is the default. Sizes are widths in sales.css.
    const VIDEO_CHOICES = ['trailer_size' => ['medium', 'small', 'large'], 'trailer_shape' => ['standard', 'wide']];

    public static function clean_video_choice(string $setting, string $value): string {
        $allowed = self::VIDEO_CHOICES[$setting];
        return in_array($value, $allowed, true) ? $value : $allowed[0];
    }

    private static function video_choice(int $course_id, string $setting): string {
        return self::clean_video_choice($setting, (string) self::course_setting($course_id, $setting));
    }

    /** The video's ID from whatever was pasted: the ID itself, a Bunny link, or its embed code. */
    public static function bunny_id(string $pasted): string {
        if (preg_match('/[a-f0-9]{8}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{4}-[a-f0-9]{12}/i', $pasted, $m)) return strtolower($m[0]);
        return '';
    }

    /** The Bunny trailer, autoplaying muted, once; the course cover until one is set. */
    private static function trailer(int $course_id): string {
        $guid = (string) self::course_setting($course_id, 'trailer');
        $embed = ($guid !== '' && class_exists('BHY_MediaToken')) ? BHY_MediaToken::sign_bunny($guid) : null;
        if ($embed) {
            // WHY autoplay is off here: Bunny remembers a visitor's sound setting over "muted", so
            // sales.ts turns the sound off and then plays. It plays once, from the start each visit.
            $embed = add_query_arg(['autoplay' => 'false', 'loop' => 'false', 'rememberPosition' => 'false', 'preload' => 'true'], $embed);
            $end = self::logo_img($course_id);
            return '<div class="bhc-sales-trailer-frame" data-bhc-trailer><iframe src="' . esc_url($embed) . '" title="' . esc_attr(BHC_Words::get('sales.trailer_title', ['course' => get_the_title($course_id)])) . '"'
                . ' allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture;" allowfullscreen></iframe>'
                // Over the finished video, so the player's controls stay out of sight until hover.
                . '<div class="bhc-sales-end" aria-hidden="true">' . ($end !== '' ? $end : '<span>' . esc_html(get_the_title($course_id)) . '</span>') . '</div>'
                // Hidden until sales.ts can reach the player, so it's never a button that does nothing.
                . '<button type="button" class="bhc-sales-sound" data-bhc-play-sound hidden>'
                . '<svg viewBox="0 0 24 24" width="18" height="18" aria-hidden="true" focusable="false"><path fill="currentColor" d="M3 9v6h4l5 5V4L7 9H3zm13.5 3A4.5 4.5 0 0 0 14 7.97v8.05A4.5 4.5 0 0 0 16.5 12zM14 3.23v2.06a7 7 0 0 1 0 13.42v2.06a9 9 0 0 0 0-17.54z"/></svg>'
                . '<span>' . BHC_Words::e('sales.play_with_sound') . '</span></button></div>';
        }
        $img = has_post_thumbnail($course_id) ? get_the_post_thumbnail($course_id, 'large') : '';
        return '<div class="bhc-sales-trailer-frame bhc-sales-trailer-placeholder">' . $img . '</div>';
    }

    /* ---------------- footer on every course-site page ---------------- */

    /** WooCommerce's checkout, and the thank-you page after it: they come with no footer of their own. */
    private static function is_checkout(): bool {
        return function_exists('is_checkout') && is_checkout();
    }

    public static function render_footer(): void {
        if (is_admin() || (!self::is_sales_page() && !self::is_checkout() && !apply_filters('bh_standalone_surface', false))) return;
        $s = self::settings();
        $copyright = str_replace('{year}', gmdate('Y'), (string) ($s['footer_copyright'] ?? BHC_Words::get('footer.copyright')));
        $links = '';
        foreach (['refund' => 'refund_page', 'privacy' => 'privacy_page', 'terms' => 'terms_page'] as $word => $key) {
            $page = (int) ($s[$key] ?? 0);
            if ($page && get_post_status($page) === 'publish') {
                $links .= '<a href="' . esc_url((string) get_permalink($page)) . '">' . BHC_Words::e('footer.' . $word) . '</a>';
            }
        }
        // antispambot() writes the address as character codes: the same to people, harder for spam robots to collect.
        $contact = '';
        foreach (['support', 'feedback'] as $word) {
            $email = sanitize_email(BHC_Words::get('footer.' . $word . '_email'));
            if (!is_email($email)) continue;
            $contact .= '<span>' . BHC_Words::e('footer.' . $word . '_label') . ' <a href="mailto:' . antispambot($email) . '" data-bh-support="' . $word . '">' . antispambot($email) . '</a></span>';
        }
        echo '<footer class="bhc-site-footer" data-bh-keep><div class="bhc-site-footer-inner"><span>' . esc_html($copyright) . '</span>'
            . ($contact !== '' ? '<div class="bhc-site-footer-contact">' . $contact . '</div>' : '')
            . ($links !== '' ? '<nav aria-label="' . esc_attr(BHC_Words::get('footer.nav_label')) . '">' . $links . '</nav>' : '') . '</div></footer>';
    }

    /* ---------------- Customize -> Sales Page ---------------- */

    /** Text edits update the preview in place (sales-preview.ts) instead of reloading it. */
    public static function enqueue_preview(): void {
        wp_enqueue_script('bhc-sales-preview', BHC_URL . 'assets/js/sales-preview.js', ['customize-preview'], BHC_VER, true);
        wp_localize_script('bhc-sales-preview', 'bhcSalesPreview', ['option' => self::OPTION, 'courses' => self::course_ids(), 'year' => gmdate('Y')]);
    }

    /** @param \WP_Customize_Manager $wp_customize */
    public static function customize($wp_customize): void {
        if (!$wp_customize->get_panel('bhy_area_sales')) return;
        $opt = self::OPTION;
        $add = function (string $key, array $setting, array $control, string $section, string $class = '') use ($wp_customize, $opt): void {
            $id = $opt . $key;
            $wp_customize->add_setting($id, array_merge(['type' => 'option', 'capability' => 'manage_options', 'transport' => 'refresh'], $setting));
            $control = array_merge(['section' => $section, 'settings' => $id], $control);
            if ($class !== '') $wp_customize->add_control(new $class($wp_customize, $id, $control));
            else $wp_customize->add_control($id, $control);
        };

        // Top bar: logo and the Contests link, next to core's color/size sliders.
        if ($wp_customize->get_section('bhy_live_component_eco_nav')) {
            $add('[header_logo]', ['default' => 0, 'sanitize_callback' => 'absint'],
                ['label' => BHC_Words::get('admin.sales.logo'), 'description' => BHC_Words::get('admin.sales.logo_desc'), 'mime_type' => 'image', 'priority' => 1],
                'bhy_live_component_eco_nav', 'WP_Customize_Media_Control');
            $add('[hide_contests]', ['default' => true, 'sanitize_callback' => fn($v) => !empty($v)],
                ['label' => BHC_Words::get('admin.sales.hide_contests'), 'type' => 'checkbox', 'priority' => 2],
                'bhy_live_component_eco_nav');
        }

        require_once __DIR__ . '/class-customize-bunny-control.php';
        $priority = 30;
        foreach (self::course_ids() as $course_id) {
            $section = 'bhc_sales_course_' . $course_id;
            $key = '[courses][' . $course_id . ']';
            $wp_customize->add_section($section, [
                'title' => BHC_Words::get('admin.sales.course_section', ['course' => get_the_title($course_id)]),
                'description' => BHC_Words::get('admin.sales.course_section_desc', ['link' => self::anchor_url($course_id)]),
                'panel' => 'bhy_area_sales', 'priority' => $priority++,
            ]);
            $add($key . '[title_logo]', ['default' => 0, 'sanitize_callback' => 'absint'],
                ['label' => BHC_Words::get('admin.sales.title_logo'), 'description' => BHC_Words::get('admin.sales.title_logo_desc'), 'mime_type' => 'image'], $section, 'WP_Customize_Media_Control');
            $add($key . '[trailer]', ['default' => '', 'sanitize_callback' => fn($v) => self::bunny_id((string) $v)],
                ['label' => BHC_Words::get('admin.sales.trailer'), 'description' => BHC_Words::get('admin.sales.trailer_desc')], $section, 'BHC_Customize_Bunny_Control');
            $add($key . '[trailer_size]', ['default' => 'medium', 'sanitize_callback' => fn($v) => self::clean_video_choice('trailer_size', (string) $v)],
                ['label' => BHC_Words::get('admin.sales.trailer_size'), 'description' => BHC_Words::get('admin.sales.trailer_size_desc'), 'type' => 'select', 'choices' => [
                    'small' => BHC_Words::get('admin.sales.trailer_small'), 'medium' => BHC_Words::get('admin.sales.trailer_medium'), 'large' => BHC_Words::get('admin.sales.trailer_large'),
                ]], $section);
            $add($key . '[trailer_shape]', ['default' => 'standard', 'sanitize_callback' => fn($v) => self::clean_video_choice('trailer_shape', (string) $v)],
                ['label' => BHC_Words::get('admin.sales.trailer_shape'), 'type' => 'select', 'choices' => [
                    'standard' => BHC_Words::get('admin.sales.trailer_standard'), 'wide' => BHC_Words::get('admin.sales.trailer_wide'),
                ]], $section);
            $add($key . '[buy_url]', ['default' => '', 'sanitize_callback' => 'esc_url_raw', 'transport' => 'postMessage'],
                ['label' => BHC_Words::get('admin.sales.buy_url'), 'description' => BHC_Words::get('admin.sales.buy_url_desc'), 'type' => 'url'], $section);
            if (class_exists('BHY_Customize_Richtext_Control')) {
                $add($key . '[description]', ['default' => (string) get_post_field('post_content', $course_id), 'sanitize_callback' => 'wp_kses_post', 'transport' => 'postMessage'],
                    ['label' => BHC_Words::get('admin.sales.description'), 'description' => BHC_Words::get('admin.sales.description_desc')], $section, 'BHY_Customize_Richtext_Control');
            }
            if (class_exists('BHY_Customize_List_Control')) {
                $fields = [['key' => 'title', 'label' => BHC_Words::get('admin.sales.toc_title')], ['key' => 'text', 'label' => BHC_Words::get('admin.sales.toc_text'), 'type' => 'textarea']];
                $add($key . '[contents]', ['default' => (string) wp_json_encode(self::contents_rows($course_id)), 'sanitize_callback' => fn($v) => BHY_Customize_List_Control::sanitize($v, $fields), 'transport' => 'postMessage'],
                    ['label' => BHC_Words::get('admin.sales.toc'), 'description' => BHC_Words::get('admin.sales.toc_desc'), 'fields' => $fields, 'add_label' => BHC_Words::get('admin.sales.toc_add')], $section, 'BHY_Customize_List_Control');
            }
            self::customize_purchase($add, $key, $section, $course_id, $wp_customize);
            self::customize_features($add, $key, $section);
            if (class_exists('BHY_Customize_List_Control')) {
                $tfields = [
                    ['key' => 'name', 'label' => BHC_Words::get('admin.sales.testi_name')],
                    ['key' => 'detail', 'label' => BHC_Words::get('admin.sales.testi_detail')],
                    ['key' => 'text', 'label' => BHC_Words::get('admin.sales.testi_text'), 'type' => 'textarea'],
                ];
                $add($key . '[testimonials]', ['default' => '[]', 'sanitize_callback' => fn($v) => BHY_Customize_List_Control::sanitize($v, $tfields), 'transport' => 'postMessage'],
                    ['label' => BHC_Words::get('admin.sales.testimonials'), 'description' => BHC_Words::get('admin.sales.testimonials_desc'), 'fields' => $tfields, 'add_label' => BHC_Words::get('admin.sales.testi_add')], $section, 'BHY_Customize_List_Control');
            }
        }

        $wp_customize->add_section('bhc_sales_faq', [
            'title' => BHC_Words::get('admin.sales.faq'), 'description' => BHC_Words::get('admin.sales.faq_desc'),
            'panel' => 'bhy_area_sales', 'priority' => 80,
        ]);
        if (class_exists('BHY_Customize_List_Control')) {
            $ffields = [['key' => 'q', 'label' => BHC_Words::get('admin.sales.faq_q')], ['key' => 'a', 'label' => BHC_Words::get('admin.sales.faq_a'), 'type' => 'textarea']];
            $add('[faq]', ['default' => (string) wp_json_encode(self::faq_rows()), 'sanitize_callback' => fn($v) => BHY_Customize_List_Control::sanitize($v, $ffields), 'transport' => 'postMessage'],
                ['label' => BHC_Words::get('admin.sales.faq_list'), 'fields' => $ffields, 'add_label' => BHC_Words::get('admin.sales.faq_add')], 'bhc_sales_faq', 'BHY_Customize_List_Control');
        }

        $wp_customize->add_section('bhc_sales_bio', [
            'title' => BHC_Words::get('admin.sales.bio'), 'description' => BHC_Words::get('admin.sales.bio_desc'),
            'panel' => 'bhy_area_sales', 'priority' => 85,
        ]);
        $add('[bio_photo]', ['default' => 0, 'sanitize_callback' => 'absint'],
            ['label' => BHC_Words::get('admin.sales.bio_photo'), 'description' => BHC_Words::get('admin.sales.bio_photo_desc'), 'mime_type' => 'image'], 'bhc_sales_bio', 'WP_Customize_Media_Control');
        $add('[bio_heading]', ['default' => BHC_Words::get('sales.bio_heading'), 'sanitize_callback' => 'sanitize_text_field'],
            ['label' => BHC_Words::get('admin.sales.bio_heading'), 'type' => 'text'], 'bhc_sales_bio');
        if (class_exists('BHY_Customize_Richtext_Control')) {
            $add('[bio_text]', ['default' => '', 'sanitize_callback' => 'wp_kses_post'],
                ['label' => BHC_Words::get('admin.sales.bio_text'), 'description' => BHC_Words::get('admin.sales.bio_text_desc')], 'bhc_sales_bio', 'BHY_Customize_Richtext_Control');
        }
        if (class_exists('BHY_Customize_List_Control')) {
            $lfields = [['key' => 'label', 'label' => BHC_Words::get('admin.sales.bio_link_label')], ['key' => 'url', 'label' => BHC_Words::get('admin.sales.bio_link_url')]];
            $add('[bio_links]', ['default' => (string) wp_json_encode(self::bio_link_rows()), 'sanitize_callback' => fn($v) => BHY_Customize_List_Control::sanitize($v, $lfields)],
                ['label' => BHC_Words::get('admin.sales.bio_links'), 'description' => BHC_Words::get('admin.sales.bio_links_desc'), 'fields' => $lfields, 'add_label' => BHC_Words::get('admin.sales.bio_link_add')], 'bhc_sales_bio', 'BHY_Customize_List_Control');
        }

        $wp_customize->add_section('bhc_sales_footer', [
            'title' => BHC_Words::get('admin.sales.footer'), 'description' => BHC_Words::get('admin.sales.footer_desc'),
            'panel' => 'bhy_area_sales', 'priority' => 90,
        ]);
        $add('[footer_copyright]', ['default' => BHC_Words::get('footer.copyright'), 'sanitize_callback' => 'sanitize_text_field', 'transport' => 'postMessage'],
            ['label' => BHC_Words::get('admin.sales.copyright'), 'description' => BHC_Words::get('admin.sales.copyright_desc'), 'type' => 'text'], 'bhc_sales_footer');
        foreach (['refund_page' => 'admin.sales.refund_page', 'privacy_page' => 'admin.sales.privacy_page', 'terms_page' => 'admin.sales.terms_page'] as $k => $label) {
            $add('[' . $k . ']', ['default' => 0, 'sanitize_callback' => 'absint'],
                ['label' => BHC_Words::get($label), 'type' => 'dropdown-pages', 'allow_addition' => true], 'bhc_sales_footer');
        }
    }

    /** The purchase area's fields, under the course's own section. */
    private static function customize_purchase(callable $add, string $key, string $section, int $course_id, \WP_Customize_Manager $wp_customize): void {
        $add($key . '[purchase_image]', ['default' => 0, 'sanitize_callback' => 'absint'],
            ['label' => BHC_Words::get('admin.sales.purchase_image'), 'description' => BHC_Words::get('admin.sales.purchase_image_desc'), 'mime_type' => 'image'], $section, 'WP_Customize_Media_Control');
        $add($key . '[purchase_heading]', ['default' => BHC_Words::get('sales.purchase_heading', ['course' => get_the_title($course_id)]), 'sanitize_callback' => 'sanitize_text_field', 'transport' => 'postMessage'],
            ['label' => BHC_Words::get('admin.sales.purchase_heading'), 'type' => 'text'], $section);
        // The real price (same as the course screen's), not a separate display text.
        if (class_exists('BHC_Gate') && BHC_Gate::purchase_feature_enabled() && class_exists('BHM_ProductSync')) {
            require_once __DIR__ . '/class-customize-price-setting.php';
            $id = 'bhc_course_price_' . $course_id;
            $wp_customize->add_setting(new BHC_Customize_Price_Setting($wp_customize, $id, [
                'course_id' => $course_id, 'capability' => 'manage_options', 'default' => '',
                'sanitize_callback' => fn($v) => ($c = BHC_Gate::price_to_cents((string) $v)) ? number_format($c / 100, 2, '.', '') : '',
            ]));
            $wp_customize->add_control($id, [
                'label' => BHC_Words::get('admin.sales.purchase_price'), 'description' => BHC_Words::get('admin.sales.purchase_price_desc'),
                'section' => $section, 'type' => 'text', 'input_attrs' => ['inputmode' => 'decimal', 'placeholder' => '0.00'],
            ]);
        }
        if (class_exists('BHY_Customize_Richtext_Control')) {
            $add($key . '[purchase_text]', ['default' => '', 'sanitize_callback' => 'wp_kses_post', 'transport' => 'postMessage'],
                ['label' => BHC_Words::get('admin.sales.purchase_text'), 'description' => BHC_Words::get('admin.sales.description_desc')], $section, 'BHY_Customize_Richtext_Control');
        }
        $add($key . '[cart_image]', ['default' => 0, 'sanitize_callback' => 'absint'],
            ['label' => BHC_Words::get('admin.sales.cart_image'), 'description' => BHC_Words::get('admin.sales.cart_image_desc'), 'mime_type' => 'image'], $section, 'WP_Customize_Media_Control');
        $add($key . '[paypal_url]', ['default' => '', 'sanitize_callback' => 'esc_url_raw'],
            ['label' => BHC_Words::get('admin.sales.paypal_url'), 'description' => BHC_Words::get('admin.sales.paypal_url_desc'), 'type' => 'url'], $section);
        $add($key . '[checkout_url]', ['default' => '', 'sanitize_callback' => 'esc_url_raw'],
            ['label' => BHC_Words::get('admin.sales.checkout_url'), 'description' => BHC_Words::get('admin.sales.checkout_url_desc'), 'type' => 'url'], $section);
    }

    /** The three icons, each with a picture, title and short text. */
    private static function customize_features(callable $add, string $key, string $section): void {
        for ($i = 1; $i <= 3; $i++) {
            $add($key . '[feature' . $i . '_icon]', ['default' => 0, 'sanitize_callback' => 'absint'],
                ['label' => BHC_Words::get('admin.sales.feature_icon', ['n' => $i]), 'description' => $i === 1 ? BHC_Words::get('admin.sales.feature_icon_desc') : '', 'mime_type' => 'image'], $section, 'WP_Customize_Media_Control');
            $add($key . '[feature' . $i . '_title]', ['default' => BHC_Words::get('sales.feature' . $i . '_title'), 'sanitize_callback' => 'sanitize_text_field', 'transport' => 'postMessage'],
                ['label' => BHC_Words::get('admin.sales.feature_title', ['n' => $i]), 'type' => 'text'], $section);
            $add($key . '[feature' . $i . '_text]', ['default' => BHC_Words::get('sales.feature' . $i . '_text'), 'sanitize_callback' => 'sanitize_textarea_field', 'transport' => 'postMessage'],
                ['label' => BHC_Words::get('admin.sales.feature_text', ['n' => $i]), 'type' => 'textarea'], $section);
        }
    }
}
