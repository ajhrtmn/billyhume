<?php
if (!defined('ABSPATH')) exit;

/**
 * Optional tier-gating for a course via `_bhm_required_tier` and BHM_Gate. Checked with
 * class_exists() at call time; without bh-monetization-woo courses are open.
 */
class BHC_Gate {
    public static function init(): void {
        // Best-effort notice that course access may have changed after a revocation.
        add_action('bhm_entitlement_revoked', [self::class, 'maybe_notify_course_access_change'], 10, 5);
        // After WooCommerce's own cart handling (wp_loaded, 20), so its cart is ready.
        add_action('wp_loaded', [self::class, 'handle_buy_link'], 25);
    }

    /**
     * A course's buy link: puts it in the cart (once) and opens the checkout, or the cart page.
     * WHY not ?add-to-cart=: a course is sold one per cart, so following that link a second
     * time shows an error that blocks Place Order.
     */
    public static function buy_link(int $product_id, string $to = 'checkout'): string {
        return add_query_arg(array_filter(['bhc_buy' => $product_id, 'bhc_to' => $to === 'cart' ? 'cart' : '']), home_url('/'));
    }

    public static function handle_buy_link(): void {
        if (!isset($_GET['bhc_buy']) || !function_exists('WC')) return;
        // WHY the @var: WC()->cart is null on requests where WooCommerce doesn't load a cart.
        /** @var \WC_Cart|null $cart */
        $cart = WC()->cart;
        if (!$cart) return;
        $product_id = absint($_GET['bhc_buy']);
        $product = $product_id && function_exists('wc_get_product') ? wc_get_product($product_id) : null;
        // WHY by product, not cart id: extra line data (price, gift) gives the same course a different id.
        $in_cart = false;
        foreach ($cart->get_cart() as $item) {
            if ((int) ($item['product_id'] ?? 0) === $product_id && empty($item['bhm_gift_email'])) $in_cart = true;
        }
        if ($product && $product->is_purchasable() && !$in_cart) $cart->add_to_cart($product_id);
        $cart = isset($_GET['bhc_to']) && $_GET['bhc_to'] === 'cart';
        wp_safe_redirect($cart ? wc_get_cart_url() : wc_get_checkout_url());
        exit;
    }

    // Course gating is account-wide, so only 'account' scope revocations matter.
    public static function maybe_notify_course_access_change(int $user_id, string $type, string $scope, int $object_id, string $reason): void {
        if (!$user_id || $scope !== 'account' || !class_exists('BHM_Tiers') || !class_exists('OUS_Notifications')) return;

        $courses = get_posts(['post_type' => 'bh_course', 'post_status' => 'publish', 'numberposts' => -1, 'fields' => 'ids']);
        $affected_titles = [];
        foreach ($courses as $course_id) {
            $required_tier = self::required_tier($course_id);
            $required_benefit = self::required_benefit($course_id);
            $affected = false;
            if ($required_benefit) {
                $affected = in_array((int) $object_id, BHM_Tiers::ids_granting_benefit($required_benefit), true);
            } elseif ($required_tier) {
                $affected = in_array((int) $object_id, BHM_Tiers::ids_at_or_above($required_tier), true);
            }
            if ($affected) $affected_titles[] = get_the_title($course_id);
            if (count($affected_titles) >= 3) break; // enough to name; the rest is "and more"
        }
        if (!$affected_titles) return;

        OUS_Notifications::notify(
            $user_id,
            'course_access_changed',
            BHC_Words::get('admin.gate.course_access_may_have_changed'),
            BHC_Words::get('admin.gate.supporter_tier_changed_which_affects') . ' ' . implode(', ', $affected_titles) . '.',
            home_url('/courses/'),
            BHC_Words::get('admin.crm_integration.bh_courses')
        );
    }

    public static function required_tier(int $course_id): int {
        return (int) get_post_meta($course_id, '_bhm_required_tier', true);
    }

    // "Any tier granting this benefit" alternative to required_tier(); takes priority when set.
    public static function required_benefit(int $course_id): string {
        $key = get_post_meta($course_id, '_bhm_required_benefit', true);
        return $key ? sanitize_key($key) : '';
    }

    // Kill switch for one-time purchases: `add_filter('bhc_course_purchase_enabled',
    // '__return_false')` hides the admin UI, stops product sync, and stops new purchase
    // access. Not retroactive: existing purchases keep working.
    public static function purchase_feature_enabled(): bool {
        return (bool) apply_filters('bhc_course_purchase_enabled', true);
    }

    public static function user_can_access_course(int $user_id, int $course_id): bool {
        if (!class_exists('BHM_Gate')) return true; // bh-monetization-woo not active

        // WHY: purchase ownership is checked first, since user_has_tier_access() returns true
        // early when no tier is set and never reaches its own purchase check. Checked even when
        // the kill switch is off, so paid access is never revoked by config.
        if (BHM_Gate::user_owns_object($user_id, $course_id)) return true;
        // Staff who can edit the course always see it, so Billy can preview paid courses.
        if ($user_id && user_can($user_id, 'edit_post', $course_id)) return true;

        $benefit = self::required_benefit($course_id);
        if ($benefit) {
            return BHM_Gate::user_has_benefit($user_id, $benefit, $course_id);
        }

        $tier = self::required_tier($course_id);
        // WHY: user_has_tier_access() passes when no tier is set, which left a price-only
        // course open to any logged-in account. Sold by price alone means buying is the way in.
        if (!$tier && self::has_purchase_option($course_id)) return false;
        return BHM_Gate::user_has_tier_access($user_id, $tier, $course_id);
    }

    // Whether the course sells as a one-time purchase; the single choke point for the kill switch.
    public static function has_purchase_option(int $course_id): bool {
        if (!self::purchase_feature_enabled()) return false;
        return self::purchase_price_cents($course_id) > 0;
    }

    public static function purchase_price_cents(int $course_id): int {
        return (int) get_post_meta($course_id, '_bhc_purchase_price_cents', true);
    }

    /** "49", "$49.00" or "1,250" to cents; 0 for blank or nonsense. */
    public static function price_to_cents(string $text): int {
        $n = (float) preg_replace('/[^0-9.]/', '', $text);
        return $n > 0 ? (int) round(min($n, 100000) * 100) : 0;
    }

    /**
     * Sets the course's one-time price and keeps its store product in step. The one writer for
     * the course screen and Customize -> Sales Page, so both always show the same price.
     */
    public static function set_purchase_price(int $course_id, int $cents): void {
        if (!self::purchase_feature_enabled()) return;
        update_post_meta($course_id, '_bhc_purchase_price_cents', max(0, $cents));
        if ($cents > 0 && class_exists('BHM_ProductSync') && class_exists('BH_Commerce') && BH_Commerce::available()) {
            BHM_ProductSync::sync_object_purchase_product($course_id, 'bh_course', $cents);
        }
    }

    // Tier access ("allowed in?") and drip ("open yet?") must both pass.
    public static function user_can_access_lesson(int $user_id, int $lesson_id): bool {
        $course_id = BHC_PostTypes::course_for_lesson($lesson_id);
        if (!$course_id) return true; // orphaned lesson
        if (!self::user_can_access_course($user_id, $course_id)) return false;
        return self::lesson_is_open($user_id, $lesson_id);
    }

    /* ---------------- drip scheduling ---------------- */

    // Either a relative delay from enrollment or a fixed date (not both); neither means open.
    public static function drip_after_days(int $lesson_id): ?int {
        $v = get_post_meta($lesson_id, '_bhc_available_after_days', true);
        return $v === '' ? null : max(0, (int) $v);
    }

    public static function drip_on_date(int $lesson_id): ?string {
        $v = get_post_meta($lesson_id, '_bhc_available_on_date', true);
        return $v ?: null;
    }

    // WHY: the fixed date is resolved in wp_timezone(); enrolled_at is MySQL UTC, so it's
    // compared against time(), not current_time().
    private static function on_date_timestamp_utc(string $on_date): int {
        try {
            $dt = new DateTime($on_date . ' 00:00:00', wp_timezone());
            return $dt->getTimestamp();
        } catch (Exception $e) {
            return strtotime($on_date . ' 00:00:00'); // malformed date: best-effort fallback
        }
    }

    public static function lesson_is_open(int $user_id, int $lesson_id): bool {
        $after_days = self::drip_after_days($lesson_id);
        $on_date = self::drip_on_date($lesson_id);
        if ($after_days === null && $on_date === null) return true; // no drip rule

        if ($on_date !== null) {
            return time() >= self::on_date_timestamp_utc($on_date);
        }

        // No enrollment yet means no clock to count from, so fail open.
        $course_id = BHC_PostTypes::course_for_lesson($lesson_id);
        $enrolled_at = BHC_Progress::enrolled_at($user_id, $course_id);
        if (!$enrolled_at) return true;

        return time() >= (strtotime($enrolled_at . ' UTC') + $after_days * DAY_IN_SECONDS);
    }

    // Human-readable reason a drip-locked lesson is locked.
    public static function drip_notice(int $user_id, int $lesson_id): string {
        $on_date = self::drip_on_date($lesson_id);
        if ($on_date !== null) {
            return BHC_Words::e('drip.opens_on', ['date' => date_i18n(get_option('date_format'), self::on_date_timestamp_utc($on_date))]);
        }
        $after_days = self::drip_after_days($lesson_id);
        $course_id = BHC_PostTypes::course_for_lesson($lesson_id);
        $enrolled_at = BHC_Progress::enrolled_at($user_id, $course_id);
        if ($after_days !== null && $enrolled_at) {
            $opens = strtotime($enrolled_at . ' UTC') + $after_days * DAY_IN_SECONDS;
            return BHC_Words::e('drip.opens_in', ['time' => human_time_diff(time(), $opens)]);
        }
        return BHC_Words::e('drip.not_yet');
    }

    // Builds the purchase notice directly, since BHM_Gate's tier-shaped notice has no CTA
    // for a purchase-only course.
    public static function render_paywall_notice(int $course_id): string {
        $tier_notice = '';
        if (class_exists('BHM_Gate')) {
            $required_tier = self::required_tier($course_id);
            // A benefit-gated course has no single tier for BHM_Gate's notice, so skip it.
            if ($required_tier) {
                $tier_notice = BHM_Gate::render_paywall_notice($required_tier);
            }
        }

        $buy_notice = '';
        if (self::has_purchase_option($course_id) && class_exists('BH_Commerce') && BH_Commerce::available()) {
            $product_id = (int) get_post_meta($course_id, '_bhm_purchase_wc_product_id', true);
            if ($product_id) {
                // wc_price(): BHM_Money::price() has no currency symbol. Safe to echo.
                $price_display = function_exists('wc_price') ? wc_price(self::purchase_price_cents($course_id) / 100) : '$' . number_format(self::purchase_price_cents($course_id) / 100, 2);
                $buy_url = function_exists('wc_get_cart_url') ? self::buy_link($product_id, 'cart') : '';
                if ($buy_url) {
                    // "Or ... no tier required" only reads right next to a tier offer.
                    $title = $tier_notice
                        ? BHC_Words::html('paywall.buy_title_with_tier', ['price' => '<strong>' . $price_display . '</strong>'])
                        : BHC_Words::html('paywall.buy_title', ['price' => '<strong>' . $price_display . '</strong>']);
                    $buy_notice = '<div class="bhc-paywall bhc-paywall-purchase">'
                        . '<p class="bhc-paywall-title">' . $title . '</p>'
                        . '<a class="bhc-btn bhc-btn-buy-once" href="' . esc_url($buy_url) . '">' . BHC_Words::html('paywall.buy_button', ['price' => $price_display]) . '</a>'
                        // "Buy it as a gift" (bh-monetization-woo); '' when that plugin is off.
                        . (string) apply_filters('bhm_gift_form', '', $product_id)
                        . '</div>';
                }
            }
        }

        if ($tier_notice || $buy_notice) {
            // Both together read as two options ("Or buy it outright").
            return $tier_notice . $buy_notice;
        }
        return '<div class="bhc-paywall"><p>' . BHC_Words::e('paywall.supporters_only') . '</p></div>';
    }
}
