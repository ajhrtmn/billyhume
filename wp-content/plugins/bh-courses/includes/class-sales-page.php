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
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
        add_action('wp_footer', [self::class, 'render_footer'], 5);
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
     * @param array<int, array<string, mixed>> $items
     * @return array<int, array<string, mixed>>
     */
    public static function nav_items($items): array {
        $items = is_array($items) ? $items : [];
        if (!(self::settings()['hide_contests'] ?? true)) return $items;
        return array_values(array_filter($items, fn($it) => ($it['match'] ?? '') !== 'Contests'));
    }

    public static function enqueue(): void {
        if (!self::is_sales_page() && !apply_filters('bh_standalone_surface', false)) return;
        wp_enqueue_style('bhc-sales', BHC_URL . 'assets/css/sales.css', [], BHC_VER);
    }

    /* ---------------- page ---------------- */

    public static function render(): string {
        $ids = self::course_ids();
        ob_start();
        echo '<div class="bhc-sales">';
        if (!$ids) echo '<p class="bhc-empty">' . BHC_Words::e('sales.no_courses') . '</p>';
        foreach ($ids as $course_id) echo self::render_course($course_id);
        echo '</div>';
        return (string) ob_get_clean();
    }

    private static function render_course(int $course_id): string {
        $out = '<article class="bhc-sales-course" data-bhc-sales-course="' . $course_id . '">';
        // The contents sit outside the text column so, opened, they can span the whole box.
        $out .= '<div class="bhc-sales-top"><div class="bhc-sales-info">';
        $out .= '<div class="bhc-sales-head"><h2 class="bhc-sales-title">' . esc_html(get_the_title($course_id)) . '</h2>';
        $out .= '<a class="bhc-btn bhc-sales-buy" href="' . esc_url(self::buy_url($course_id)) . '">' . BHC_Words::e('sales.buy_now') . '</a></div>';
        $out .= '<div class="bhc-sales-desc">' . self::description($course_id) . '</div>';
        $out .= '</div>';
        $out .= '<div class="bhc-sales-trailer">' . self::trailer($course_id) . '</div>';
        $out .= self::contents($course_id);
        $out .= '</div>';
        return $out . '</article>';
    }

    /** Until the course has a WooCommerce product, Buy Now goes where the Customizer says (or the course page). */
    private static function buy_url(int $course_id): string {
        $url = (string) self::course_setting($course_id, 'buy_url');
        return $url !== '' ? $url : (string) get_permalink($course_id);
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
        foreach ($rows as $r) {
            $items .= '<li><strong>' . esc_html($r['title']) . '</strong>' . ($r['text'] !== '' ? '<p>' . nl2br(esc_html($r['text'])) . '</p>' : '') . '</li>';
        }
        // <details>: closed by default so the description stays in view; opens on click, no script.
        return '<details class="bhc-sales-toc"><summary>' . BHC_Words::e('sales.contents')
            . ' <span class="bhc-sales-toc-count">' . BHC_Words::e('sales.contents_count', ['count' => count($rows)]) . '</span></summary>'
            . '<ol>' . $items . '</ol></details>';
    }

    /** The Bunny trailer, autoplaying muted on a loop; the course cover until one is set. */
    private static function trailer(int $course_id): string {
        $guid = (string) self::course_setting($course_id, 'trailer');
        $embed = ($guid !== '' && class_exists('BHY_MediaToken')) ? BHY_MediaToken::sign_bunny($guid) : null;
        if ($embed) {
            // WHY: muted is what lets browsers autoplay; loop keeps the trailer going.
            $embed = add_query_arg(['autoplay' => 'true', 'muted' => 'true', 'loop' => 'true', 'preload' => 'true'], $embed);
            return '<div class="bhc-sales-trailer-frame"><iframe src="' . esc_url($embed) . '" title="' . esc_attr(BHC_Words::get('sales.trailer_title', ['course' => get_the_title($course_id)])) . '"'
                . ' allow="accelerometer; gyroscope; autoplay; encrypted-media; picture-in-picture;" allowfullscreen></iframe></div>';
        }
        $img = has_post_thumbnail($course_id) ? get_the_post_thumbnail($course_id, 'large') : '';
        return '<div class="bhc-sales-trailer-frame bhc-sales-trailer-placeholder">' . $img . '</div>';
    }

    /* ---------------- footer on every course-site page ---------------- */

    public static function render_footer(): void {
        if (is_admin() || (!self::is_sales_page() && !apply_filters('bh_standalone_surface', false))) return;
        $s = self::settings();
        $copyright = str_replace('{year}', gmdate('Y'), (string) ($s['footer_copyright'] ?? BHC_Words::get('footer.copyright')));
        $links = '';
        foreach (['refund' => 'refund_page', 'privacy' => 'privacy_page', 'terms' => 'terms_page'] as $word => $key) {
            $page = (int) ($s[$key] ?? 0);
            if ($page && get_post_status($page) === 'publish') {
                $links .= '<a href="' . esc_url((string) get_permalink($page)) . '">' . BHC_Words::e('footer.' . $word) . '</a>';
            }
        }
        echo '<footer class="bhc-site-footer"><div class="bhc-site-footer-inner"><span>' . esc_html($copyright) . '</span>'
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

        $priority = 30;
        foreach (self::course_ids() as $course_id) {
            $section = 'bhc_sales_course_' . $course_id;
            $key = '[courses][' . $course_id . ']';
            $wp_customize->add_section($section, [
                'title' => BHC_Words::get('admin.sales.course_section', ['course' => get_the_title($course_id)]),
                'description' => BHC_Words::get('admin.sales.course_section_desc'),
                'panel' => 'bhy_area_sales', 'priority' => $priority++,
            ]);
            $add($key . '[trailer]', ['default' => '', 'sanitize_callback' => fn($v) => preg_replace('/[^a-f0-9-]/i', '', trim((string) $v))],
                ['label' => BHC_Words::get('admin.sales.trailer'), 'description' => BHC_Words::get('admin.sales.trailer_desc'), 'type' => 'text'], $section);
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
}
