<?php
if (!defined('ABSPATH')) exit;

/**
 * Referrals: each referrer's code is a real percent-off WC_Coupon. When an order using it is
 * completed, the referrer is emailed a reward: a single-use coupon, only for them, worth a share
 * of what the friend paid, expiring after REWARD_MONTHS. A refunded order cancels an unused reward.
 */
class BHM_Referrals {
    const DISCOUNT_PERCENT = 10; // what the friend saves by using the code
    const REWARD_PERCENT = 10;   // the referrer's reward coupon, as a share of the order's actual (post-discount) total
    const REWARD_MONTHS = 12;    // how long a reward coupon lasts
    const REWARD_OWNER_META = '_bhm_referral_reward_user_id';

    public static function init(): void {
        // Priority 20: after entitlements (priority 10) are granted.
        add_action('woocommerce_order_status_completed', [self::class, 'on_order_completed'], 20);
        add_action('woocommerce_order_status_refunded', [self::class, 'on_order_reversed'], 20);
        add_action('woocommerce_order_status_cancelled', [self::class, 'on_order_reversed'], 20);
        add_filter('woocommerce_coupon_is_valid', [self::class, 'check_coupon'], 10, 2);
    }

    public static function code_for_user(int $user_id): ?string {
        global $wpdb;
        return $wpdb->get_var($wpdb->prepare(
            "SELECT code FROM " . BHM_Tables::referral_codes() . " WHERE user_id = %d", $user_id
        ));
    }

    public static function owner_of_code(string $code): int {
        global $wpdb;
        return (int) $wpdb->get_var($wpdb->prepare(
            "SELECT user_id FROM " . BHM_Tables::referral_codes() . " WHERE code = %s", strtoupper($code)
        ));
    }

    // Created lazily, the first time a referrer views their referral section.
    public static function get_or_create_code(int $user_id): string {
        $existing = self::code_for_user($user_id);
        if ($existing) return $existing;
        if (!BH_Commerce::available()) return '';

        global $wpdb;
        $code = self::generate_unique_code();
        if (!$code) return '';

        $coupon = new WC_Coupon();
        $coupon->set_code($code);
        $coupon->set_discount_type('percent');
        $coupon->set_amount(self::DISCOUNT_PERCENT);
        $coupon->set_individual_use(false);
        $coupon->save();

        $inserted = $wpdb->insert(BHM_Tables::referral_codes(), ['user_id' => $user_id, 'code' => $code]);
        if ($inserted !== 1) return '';
        return $code;
    }

    private static function generate_unique_code(string $prefix = ''): string {
        for ($i = 0; $i < 5; $i++) {
            $code = $prefix . strtoupper(substr(wp_generate_password(8, false, false), 0, 6));
            if (!self::code_taken($code)) return $code;
        }
        return '';
    }

    private static function code_taken(string $code): bool {
        global $wpdb;
        $exists = $wpdb->get_var($wpdb->prepare(
            "SELECT 1 FROM " . BHM_Tables::referral_codes() . " WHERE code = %s", $code
        ));
        return (bool) $exists || (function_exists('wc_get_coupon_id_by_code') && wc_get_coupon_id_by_code($code));
    }

    public static function calculate_reward_cents(float $order_total_dollars): int {
        return (int) round(((float) $order_total_dollars) * 100 * (self::REWARD_PERCENT / 100));
    }

    /**
     * Checkout check: nobody can use their own referral code, and a reward coupon only works
     * for the referrer it was made for.
     *
     * @param mixed $valid
     * @param mixed $coupon
     * @return mixed
     * @throws \Exception with the message WooCommerce shows the shopper.
     */
    public static function check_coupon($valid, $coupon) {
        if (!$valid || !$coupon instanceof \WC_Coupon) return $valid;
        $user_id = get_current_user_id();
        // WHY: staff applying a coupon to someone else's order in wp-admin are not the shopper.
        if (is_admin() && !wp_doing_ajax() && current_user_can('manage_woocommerce')) return $valid;

        $owner = self::owner_of_code($coupon->get_code());
        if ($owner && $user_id && $owner === $user_id) {
            throw new \Exception(esc_html(BHM_Words::get('referral.own_code')), 100);
        }
        $reward_for = (int) $coupon->get_meta(self::REWARD_OWNER_META);
        if ($reward_for && $reward_for !== $user_id) {
            throw new \Exception(esc_html(BHM_Words::get($user_id ? 'referral.not_your_reward' : 'referral.log_in_for_reward')), 100);
        }
        return $valid;
    }

    // WHY: try/catch because WooCommerce wraps all callbacks of a hook in one try/catch.
    public static function on_order_completed(int $order_id): void {
        try {
            self::do_on_order_completed($order_id);
        } catch (\Throwable $e) {
            if (class_exists('OUS_DebugLog')) {
                OUS_DebugLog::log('error', 'Referral reward failed for order #' . $order_id . ': ' . $e->getMessage(), ['order_id' => $order_id], 'BH Monetization');
            }
        }
    }

    private static function do_on_order_completed(int $order_id): void {
        if (!function_exists('wc_get_order')) return;
        $order = wc_get_order($order_id);
        if (!$order) return;

        $used_codes = $order->get_coupon_codes();
        if (!$used_codes) return;

        $referrer_user_id = 0;
        $matched_code = '';
        foreach ($used_codes as $used_code) {
            $owner = self::owner_of_code((string) $used_code);
            if ($owner) { $referrer_user_id = $owner; $matched_code = strtoupper((string) $used_code); break; }
        }
        if (!$referrer_user_id) return;
        $referrer = get_userdata($referrer_user_id);
        if (!$referrer) return;

        // No reward for buying with your own code (same account, or same email on another account).
        $customer_user_id = (int) $order->get_customer_id();
        if ($customer_user_id === $referrer_user_id) return;
        if (strtolower((string) $order->get_billing_email()) === strtolower($referrer->user_email)) return;

        $reward_cents = self::calculate_reward_cents((float) $order->get_total());
        if ($reward_cents <= 0) return;

        // WHY: the INSERT is the atomic claim (UNIQUE wc_order_id), so a repeat call never rewards twice.
        // Errors suppressed because the duplicate-key failure is the expected outcome.
        global $wpdb;
        $suppress_state = $wpdb->suppress_errors(true);
        $inserted = $wpdb->insert(BHM_Tables::referrals(), [
            'code' => $matched_code,
            'referrer_user_id' => $referrer_user_id,
            'customer_user_id' => $customer_user_id,
            'wc_order_id' => $order_id,
            'commission_cents' => $reward_cents,
            'status' => 'rewarded',
        ]);
        $wpdb->suppress_errors($suppress_state);
        // WHY: !== 1, not === false: on some MySQL setups a duplicate-key insert returns -1, not false.
        if ($inserted !== 1) return; // already rewarded for this order
        $row_id = (int) $wpdb->insert_id;

        $coupon = self::create_reward_coupon($referrer_user_id, $reward_cents, $order_id);
        if (!$coupon) {
            if (class_exists('OUS_DebugLog')) {
                OUS_DebugLog::log('error', 'Could not create the referral reward coupon for order #' . $order_id . '.', ['order_id' => $order_id, 'referrer_user_id' => $referrer_user_id], 'BH Monetization');
            }
            return;
        }
        $wpdb->update(BHM_Tables::referrals(), ['reward_coupon_id' => $coupon->get_id()], ['id' => $row_id]);
        self::send_reward_email($referrer, $coupon, $reward_cents);

        if (class_exists('BH_Event')) {
            BH_Event::emit('bhm/referral_credited', [
                'user_id' => $referrer_user_id, 'subject_type' => 'bhm_referral', 'subject_id' => $order_id,
                'payload' => ['code' => $matched_code, 'reward_cents' => $reward_cents, 'reward_coupon' => $coupon->get_code(), 'customer_user_id' => $customer_user_id],
            ]);
        }
    }

    private static function create_reward_coupon(int $user_id, int $reward_cents, int $order_id): ?\WC_Coupon {
        $code = self::generate_unique_code('THANKS-');
        if (!$code) return null;
        $coupon = new \WC_Coupon();
        $coupon->set_code($code);
        $coupon->set_discount_type('fixed_cart');
        $coupon->set_amount(BHM_Money::price($reward_cents));
        $coupon->set_usage_limit(1);
        $coupon->set_usage_limit_per_user(1);
        $coupon->set_individual_use(false);
        $coupon->set_date_expires(strtotime('+' . self::REWARD_MONTHS . ' months'));
        $coupon->set_description('Referral reward for order #' . $order_id);
        $coupon->update_meta_data(self::REWARD_OWNER_META, (string) $user_id);
        $coupon->update_meta_data('_bhm_referral_order_id', (string) $order_id);
        $coupon->save();
        return $coupon->get_id() ? $coupon : null;
    }

    private static function send_reward_email(\WP_User $referrer, \WC_Coupon $coupon, int $reward_cents): void {
        $expires = $coupon->get_date_expires();
        $vars = [
            'name' => $referrer->display_name,
            'amount' => '$' . BHM_Money::display($reward_cents),
            'code' => strtoupper($coupon->get_code()), // WooCommerce stores codes lowercase; any case works at checkout
            'date' => $expires ? $expires->date_i18n(get_option('date_format')) : '',
        ];
        $subject = BHM_Words::get('referral.email_subject', $vars);
        $body = BHM_Words::get('referral.email_body', $vars);
        if (class_exists('BH_Mail')) {
            BH_Mail::send(['user_id' => $referrer->ID, 'subject' => $subject, 'body' => $body, 'source' => BHM_Words::get('admin.crm_integration.bh_monetization'), 'log_context' => ['coupon' => $coupon->get_code()]]);
        } else {
            wp_mail($referrer->user_email, $subject, $body);
        }
        if (class_exists('OUS_Notifications')) {
            OUS_Notifications::notify($referrer->ID, 'referral_reward', $subject, BHM_Words::get('referral.notice_body', $vars), '', BHM_Words::get('admin.crm_integration.bh_monetization'), false);
        }
    }

    // A refunded/cancelled referred order: an unused reward coupon is taken back (moved to the trash).
    public static function on_order_reversed(int $order_id): void {
        try {
            global $wpdb;
            $t = BHM_Tables::referrals();
            $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE wc_order_id = %d AND status = 'rewarded'", $order_id), ARRAY_A);
            if (!$row) return;
            $coupon_id = (int) $row['reward_coupon_id'];
            $coupon = $coupon_id ? new \WC_Coupon($coupon_id) : null;
            if ($coupon && $coupon->get_id() && $coupon->get_usage_count() > 0) {
                // Already spent: nothing to take back. Logged so a person can decide.
                $wpdb->update($t, ['status' => 'reversed_after_use'], ['id' => (int) $row['id']]);
                if (class_exists('OUS_DebugLog')) {
                    OUS_DebugLog::log('warning', 'Referred order #' . $order_id . ' was refunded after its reward coupon ' . $coupon->get_code() . ' was already used.', ['order_id' => $order_id, 'referrer_user_id' => (int) $row['referrer_user_id']], 'BH Monetization');
                }
                return;
            }
            if ($coupon_id) wp_trash_post($coupon_id);
            $wpdb->update($t, ['status' => 'cancelled'], ['id' => (int) $row['id']]);
        } catch (\Throwable $e) {
            if (class_exists('OUS_DebugLog')) {
                OUS_DebugLog::log('error', 'Referral reward cancel failed for order #' . $order_id . ': ' . $e->getMessage(), ['order_id' => $order_id], 'BH Monetization');
            }
        }
    }

    /** @return array{redemptions:int, total_cents:int} rewards that still stand */
    public static function stats_for_referrer(int $user_id): array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare(
            "SELECT COUNT(*) AS redemptions, COALESCE(SUM(commission_cents), 0) AS total_cents
             FROM " . BHM_Tables::referrals() . " WHERE referrer_user_id = %d AND status <> 'cancelled'",
            $user_id
        ), ARRAY_A);
        return [
            'redemptions' => $row ? (int) $row['redemptions'] : 0,
            'total_cents' => $row ? (int) $row['total_cents'] : 0,
        ];
    }

    // A section of the account area's panel (BHM_PortalPanel::render()).
    public static function render_section(int $user_id): void {
        if (!BH_Commerce::available()) return;
        $code = self::get_or_create_code($user_id);
        if (!$code) return;

        $stats = self::stats_for_referrer($user_id);
        echo '<div class="bhi-portal-section">';
        echo '<h2>' . BHM_Words::e('referral.heading') . '</h2>';
        echo '<p>' . BHM_Words::e('referral.explain', ['discount' => (string) self::DISCOUNT_PERCENT, 'reward' => (string) self::REWARD_PERCENT, 'months' => (string) self::REWARD_MONTHS]) . '</p>';
        echo '<p class="bhi-referral-code">' . esc_html($code) . '</p>';
        if ($stats['redemptions'] > 0) {
            echo '<p>' . BHM_Words::e($stats['redemptions'] === 1 ? 'referral.stats_one' : 'referral.stats', ['count' => (string) $stats['redemptions'], 'total' => '$' . BHM_Money::display($stats['total_cents'])]) . '</p>';
        }
        echo '</div>';
    }
}
