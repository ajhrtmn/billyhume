<?php
if (!defined('ABSPATH')) exit;

/**
 * Course sales page: the bhc/course-landing block and [bh_course_landing id=""] shortcode.
 * Every section comes from the course's own fields (Course Details → Sales page), so the
 * same page works dropped into the block editor or an Etch layout.
 */
class BHC_Render_Landing {
    private static bool $rendering = false;

    public static function init(): void {
        add_filter('oust_show_page_header', [self::class, 'hide_theme_title'], 10, 2);
    }

    /**
     * Sales pages and course pages open with their own hero title, so the theme's would repeat it.
     * @param mixed $post
     */
    public static function hide_theme_title(bool $show, $post): bool {
        if (!$post instanceof \WP_Post) return $show;
        if ($post->post_type === 'bh_course') return false;
        // The catalog prints its own "Course catalog / Courses" header.
        if (has_block('bhc/catalog', $post) || has_shortcode($post->post_content, 'bh_courses')) return false;
        return (has_block('bhc/course-landing', $post) || has_shortcode($post->post_content, 'bh_course_landing')) ? false : $show;
    }

    /** @param mixed $atts */
    public static function render($atts): string {
        $course_id = (int) ((is_array($atts) ? ($atts['id'] ?? 0) : 0) ?: get_the_ID());
        if (!$course_id || get_post_type($course_id) !== 'bh_course' || get_post_status($course_id) !== 'publish') return '';
        // WHY: the About section runs the_content on the course description, which could hold this shortcode.
        if (self::$rendering) return '';
        self::$rendering = true;
        try {
            return self::render_page($course_id, get_current_user_id());
        } finally {
            self::$rendering = false;
        }
    }

    private static function render_page(int $course_id, int $uid): string {
        ob_start();
        echo '<div class="bhc-landing">';
        echo self::hero($course_id, $uid);

        $content = (string) get_post_field('post_content', $course_id);
        if (trim($content) !== '') {
            echo '<div class="bhc-landing-section bhc-landing-about"><h2>' . BHC_Words::e('landing.about') . '</h2>' . apply_filters('the_content', $content) . '</div>';
        }
        echo self::contents($course_id);
        echo self::testimonials((string) get_post_meta($course_id, '_bhc_landing_testimonials', true));
        echo self::faq((string) get_post_meta($course_id, '_bhc_landing_faq', true));

        echo '<div class="bhc-landing-section bhc-landing-final">';
        echo '<h2>' . esc_html(get_the_title($course_id)) . '</h2>';
        echo self::cta($course_id, $uid);
        echo self::fine_print();
        echo '</div>';
        echo '</div>';
        return (string) ob_get_clean();
    }

    private static function hero(int $course_id, int $uid): string {
        $video = (string) get_post_meta($course_id, '_bhc_landing_video', true);
        $poster = has_post_thumbnail($course_id) ? (string) get_the_post_thumbnail_url($course_id, 'full') : '';
        $tagline = (string) get_post_meta($course_id, '_bhc_landing_tagline', true);
        $out = '<header class="bhc-landing-hero' . ($video || $poster ? ' bhc-landing-hero-media' : '') . '">';
        if ($video) {
            // WHY: muted + playsinline are what let browsers autoplay; courses.js pauses it for reduced motion.
            $out .= '<video class="bhc-landing-hero-video" data-bhc-landing-video autoplay muted loop playsinline preload="metadata" aria-hidden="true"'
                . ($poster ? ' poster="' . esc_url($poster) . '"' : '') . '><source src="' . esc_url($video) . '"></video>';
        } elseif ($poster) {
            $out .= '<img class="bhc-landing-hero-video" src="' . esc_url($poster) . '" alt="">';
        }
        $out .= '<div class="bhc-landing-hero-inner">';
        $out .= '<h1>' . esc_html(get_the_title($course_id)) . '</h1>';
        if ($tagline !== '') $out .= '<p class="bhc-landing-tagline">' . esc_html($tagline) . '</p>';
        $count = BHC_PostTypes::lesson_count($course_id);
        $duration = BHC_PostTypes::duration_note($course_id);
        $out .= '<p class="bhc-landing-meta">' . BHC_Words::e($count === 1 ? 'course.lesson_count_one' : 'course.lesson_count', ['count' => (int) $count]) . ($duration ? ' &middot; ' . esc_html($duration) : '') . '</p>';
        $out .= self::cta($course_id, $uid);
        $out .= '</div></header>';
        return $out;
    }

    /** Start/Continue for students, Buy for everyone else, log-in for returning buyers. */
    private static function cta(int $course_id, int $uid): string {
        $has_access = $uid && BHC_Gate::user_can_access_course($uid, $course_id);
        $product_id = (int) get_post_meta($course_id, '_bhm_purchase_wc_product_id', true);
        $for_sale = BHC_Gate::has_purchase_option($course_id) && $product_id && function_exists('wc_get_cart_url');
        // "Buy it as a gift" (bh-monetization-woo), for owners too; '' when that plugin is off.
        $gift = $for_sale ? (string) apply_filters('bhm_gift_form', '', $product_id) : '';
        if ($has_access) {
            $cta = BHC_Render_Course::render_continue_cta($uid, $course_id, BHC_Progress::course_percent($uid, $course_id));
            return '<div class="bhc-landing-cta">' . ($cta ?: '<a class="bhc-btn" href="' . esc_url((string) get_permalink($course_id)) . '">' . BHC_Words::e('landing.go_to_course') . '</a>') . $gift . '</div>';
        }
        $out = '<div class="bhc-landing-cta">';
        if ($for_sale) {
            $price = function_exists('wc_price') ? wc_price(BHC_Gate::purchase_price_cents($course_id) / 100) : '';
            // An automatic launch coupon (bh-monetization-woo), if one applies; null otherwise.
            $offer = apply_filters('bhm_product_offer', null, $product_id);
            if (is_array($offer) && function_exists('wc_price')) {
                $price = '<del>' . wc_price($offer['regular']) . '</del> ' . wc_price($offer['price']);
            }
            $out .= '<a class="bhc-btn bhc-btn-buy-once" href="' . esc_url(add_query_arg('add-to-cart', $product_id, wc_get_cart_url())) . '">' . ($price ? BHC_Words::html('landing.buy_with_price', ['price' => $price]) : BHC_Words::e('landing.buy')) . '</a>';
            if (is_array($offer)) {
                $out .= '<p class="bhc-landing-offer">' . (!empty($offer['remaining'])
                    ? BHC_Words::e((int) $offer['remaining'] === 1 ? 'landing.offer_one_left' : 'landing.offer_left', ['count' => (int) $offer['remaining']])
                    : BHC_Words::e('landing.offer')) . '</p>';
            }
            $out .= $gift;
        } elseif (self::is_free($course_id)) {
            $first = BHC_PostTypes::lesson_order($course_id)[0] ?? 0;
            $out .= '<a class="bhc-btn" href="' . esc_url((string) get_permalink($first ?: $course_id)) . '">' . BHC_Words::e('landing.start_free') . '</a>';
        } else {
            $out .= '<a class="bhc-btn" href="' . esc_url((string) get_permalink($course_id)) . '">' . BHC_Words::e('landing.view_course') . '</a>';
        }
        if (!$uid) {
            $out .= '<p class="bhc-landing-login">' . BHC_Words::html(self::is_free($course_id) ? 'landing.login_free' : 'landing.login_paid', ['link' => '<a href="' . esc_url(wp_login_url((string) get_permalink($course_id))) . '">' . BHC_Words::e('landing.login_link') . '</a>']) . '</p>';
        }
        return $out . '</div>';
    }

    // Open to anyone: no price, no tier, and viewable logged out.
    private static function is_free(int $course_id): bool {
        return !BHC_Gate::has_purchase_option($course_id) && !BHC_Gate::required_tier($course_id) && OUS_Visibility::is_public($course_id);
    }

    private static function contents(int $course_id): string {
        $groups = BHC_PostTypes::grouped_lesson_order($course_id);
        $items = '';
        foreach ($groups as $group) {
            $lessons = '';
            foreach ($group['lesson_ids'] as $lesson_id) {
                if (get_post_status($lesson_id) !== 'publish') continue;
                $lessons .= '<li><strong>' . esc_html(get_the_title($lesson_id)) . '</strong>'
                    . (has_excerpt($lesson_id) ? '<p>' . esc_html(get_the_excerpt($lesson_id)) . '</p>' : '') . '</li>';
            }
            if ($lessons === '') continue;
            $items .= $group['title'] !== ''
                ? '<li class="bhc-landing-module"><h3>' . esc_html($group['title']) . '</h3><ol>' . $lessons . '</ol></li>'
                : $lessons;
        }
        return $items === '' ? '' : '<div class="bhc-landing-section bhc-landing-contents"><h2>' . BHC_Words::e('landing.contents') . '</h2><ol class="bhc-landing-lessons">' . $items . '</ol></div>';
    }

    /** @return array<int, string[]> blank-line separated blocks, each as trimmed lines */
    private static function blocks(string $text): array {
        $blocks = preg_split('/\R\s*\R/', trim($text)) ?: [];
        $out = [];
        foreach ($blocks as $block) {
            $lines = array_values(array_filter(array_map('trim', preg_split('/\R/', $block) ?: []), fn($line) => $line !== ''));
            if ($lines) $out[] = $lines;
        }
        return $out;
    }

    private static function testimonials(string $text): string {
        $items = '';
        foreach (self::blocks($text) as $lines) {
            $who = '';
            if (count($lines) > 1 && preg_match('/^(?:—|–|-{1,2})\s*(.+)$/u', end($lines), $m)) {
                $who = $m[1];
                array_pop($lines);
            }
            $items .= '<figure class="bhc-landing-quote"><blockquote><p>' . implode('<br>', array_map('esc_html', $lines)) . '</p></blockquote>'
                . ($who !== '' ? '<figcaption>' . esc_html($who) . '</figcaption>' : '') . '</figure>';
        }
        return $items === '' ? '' : '<div class="bhc-landing-section bhc-landing-testimonials"><h2>' . BHC_Words::e('landing.testimonials') . '</h2><div class="bhc-landing-quotes">' . $items . '</div></div>';
    }

    private static function faq(string $text): string {
        $items = '';
        foreach (self::blocks($text) as $lines) {
            $question = array_shift($lines);
            $items .= '<details class="bhc-landing-faq-item"><summary>' . esc_html($question) . '</summary>'
                . ($lines ? '<p>' . implode('<br>', array_map('esc_html', $lines)) . '</p>' : '') . '</details>';
        }
        return $items === '' ? '' : '<div class="bhc-landing-section bhc-landing-faq"><h2>' . BHC_Words::e('landing.faq') . '</h2>' . $items . '</div>';
    }

    private static function fine_print(): string {
        $links = [];
        $terms_id = (int) get_option('woocommerce_terms_page_id', 0);
        if ($terms_id && get_post_status($terms_id) === 'publish') $links[] = '<a href="' . esc_url((string) get_permalink($terms_id)) . '">' . BHC_Words::e('landing.terms') . '</a>';
        $privacy = get_privacy_policy_url();
        if ($privacy) $links[] = '<a href="' . esc_url($privacy) . '">' . BHC_Words::e('landing.privacy') . '</a>';
        $support = method_exists('OUS_Pages', 'url') ? OUS_Pages::url('bht_support') : null;
        if ($support) $links[] = '<a href="' . esc_url($support) . '">' . BHC_Words::e('landing.contact') . '</a>';
        return $links ? '<p class="bhc-landing-fine-print">' . implode(' &middot; ', $links) . '</p>' : '';
    }
}
