<?php
if (!defined('ABSPATH')) exit;

/**
 * Gifts: the buyer buys the normal product (a supporter tier or a one-time course) with a
 * recipient email; at fulfilment the line item becomes a code the recipient claims on their own
 * account. A refunded or cancelled order cancels its unclaimed codes. Codes don't expire.
 */
class BHM_Gifts {

    public static function init(): void {
        add_filter('woocommerce_add_cart_item_data', [self::class, 'capture_gift_email'], 10, 2);
        add_filter('woocommerce_add_to_cart_redirect', [self::class, 'clean_cart_url'], 20);
        add_filter('woocommerce_get_item_data', [self::class, 'show_gift_email_in_cart'], 10, 2);
        add_action('woocommerce_checkout_create_order_line_item', [self::class, 'persist_gift_email_to_order_item'], 10, 4);
        add_shortcode('bhm_redeem_gift', [self::class, 'render_redeem_form']);
        add_action('admin_post_bhm_redeem_gift', [self::class, 'handle_redeem']);
        add_action('admin_post_nopriv_bhm_redeem_gift', [self::class, 'handle_redeem']);
        // Other plugins (bh-courses) ask for the "Give as a gift" form with apply_filters('bhm_gift_form', '', $product_id).
        add_filter('bhm_gift_form', [self::class, 'gift_form_filter'], 10, 2);
        add_action('woocommerce_order_status_refunded', [self::class, 'cancel_unclaimed']);
        add_action('woocommerce_order_status_cancelled', [self::class, 'cancel_unclaimed']);
        // WHY: admin_init, never plugins_loaded: wp_insert_post needs $wp_rewrite.
        add_action('admin_init', [self::class, 'ensure_redeem_page']);
    }

    /**
     * After adding a gift, go to the plain cart address.
     * WHY: the form's address (?add-to-cart=…&bhm_gift_email=…) adds another gift on every
     * refresh, and would keep the friend's email in the address bar and browser history.
     * @param mixed $url
     * @return mixed
     */
    public static function clean_cart_url($url) {
        return !empty($_REQUEST['bhm_gift']) && function_exists('wc_get_cart_url') ? wc_get_cart_url() : $url;
    }

    // Captures the gift form's fields (tier picker or course page) into cart item data.
    /**
     * @param array<string, mixed> $cart_item_data
     * @return array<string, mixed>
     */
    public static function capture_gift_email($cart_item_data, int $product_id): array {
        if (!empty($_REQUEST['bhm_gift']) && !empty($_REQUEST['bhm_gift_email'])) {
            $email = sanitize_email(wp_unslash($_REQUEST['bhm_gift_email']));
            if (is_email($email)) {
                $cart_item_data['bhm_gift_email'] = $email;
                // WHY: unique key stops WooCommerce merging a gift with a normal purchase (or another gift) of the same product.
                $cart_item_data['unique_key'] = md5(microtime() . wp_rand());
            }
        }
        return $cart_item_data;
    }

    /**
     * @param array<int, mixed> $item_data
     * @param array<string, mixed> $cart_item
     * @return array<int, mixed>
     */
    public static function show_gift_email_in_cart($item_data, $cart_item): array {
        if (!empty($cart_item['bhm_gift_email'])) {
            $item_data[] = ['name' => BHM_Words::get('admin.gifts.gift'), 'value' => esc_html($cart_item['bhm_gift_email'])];
        }
        return $item_data;
    }

    /**
     * @param array<string, mixed> $values
     */
    public static function persist_gift_email_to_order_item(\WC_Order_Item $item, string $cart_item_key, $values, \WC_Order $order): void {
        if (!empty($values['bhm_gift_email'])) {
            $item->add_meta_data('_bhm_gift_email', $values['bhm_gift_email'], true);
        }
    }

    /* ---------- the "Give as a gift" form ---------- */

    /**
     * @param mixed $html
     * @param mixed $product_id
     */
    public static function gift_form_filter($html, $product_id): string {
        $form = self::render_gift_form((int) $product_id);
        return $form !== '' ? $form : (string) $html;
    }

    // A <details>, so no JS is needed to open it. Sends the product to the cart as a gift line.
    public static function render_gift_form(int $product_id): string {
        if (!$product_id || !function_exists('wc_get_cart_url') || !BH_Commerce::available()) return '';
        $field_id = 'bhm-gift-email-' . $product_id;
        $out = '<details class="bhm-gift"><summary class="bhm-gift-toggle"><span aria-hidden="true">&#127873;</span> ' . BHM_Words::e('gift.toggle') . '</summary>';
        // WHY: a GET form drops its action's query string, so add-to-cart goes in a hidden field.
        $out .= '<form class="bhm-gift-form" method="get" action="' . esc_url(wc_get_cart_url()) . '">';
        $out .= '<input type="hidden" name="add-to-cart" value="' . (int) $product_id . '">';
        $out .= '<input type="hidden" name="bhm_gift" value="1">';
        $out .= '<label class="bhm-gift-label" for="' . esc_attr($field_id) . '">' . BHM_Words::e('gift.email_label') . '</label>';
        $out .= '<div class="bhm-gift-row"><input type="email" id="' . esc_attr($field_id) . '" name="bhm_gift_email" autocomplete="off" placeholder="' . esc_attr(BHM_Words::get('gift.email_placeholder')) . '" required>';
        $out .= '<button type="submit" class="bhm-btn bhm-gift-submit">' . BHM_Words::e('gift.submit') . '</button></div>';
        $out .= '<p class="bhm-gift-note">' . BHM_Words::e('gift.note') . '</p>';
        $out .= '</form></details>';
        return $out;
    }

    /* ---------- fulfilment ---------- */

    // Called instead of a grant when a paid tier line item carries a gift email.
    public static function create_redemption(int $tier_id, int $buyer_user_id, int $order_id, string $recipient_email): string {
        return self::create($buyer_user_id, $order_id, $recipient_email, ['tier_id' => $tier_id]);
    }

    // Called instead of a grant when a paid one-time purchase (a course) carries a gift email.
    public static function create_purchase_redemption(int $object_id, string $scope, int $buyer_user_id, int $order_id, string $recipient_email): string {
        return self::create($buyer_user_id, $order_id, $recipient_email, ['object_id' => $object_id, 'scope' => $scope]);
    }

    /** @param array<string, int|string> $what tier_id, or object_id + scope */
    private static function create(int $buyer_user_id, int $order_id, string $recipient_email, array $what): string {
        global $wpdb;
        $t = BHM_Tables::gift_redemptions();
        // WHY: a replayed "order completed" must not mail a second code for the same gift.
        $existing = $wpdb->get_var($wpdb->prepare(
            "SELECT code FROM $t WHERE wc_order_id = %d AND recipient_email = %s AND tier_id = %d AND object_id = %d LIMIT 1",
            $order_id, $recipient_email, (int) ($what['tier_id'] ?? 0), (int) ($what['object_id'] ?? 0)
        ));
        if ($existing) return (string) $existing;

        $code = wp_generate_password(20, false, false);
        $wpdb->insert($t, [
            'code' => $code,
            'tier_id' => (int) ($what['tier_id'] ?? 0),
            'object_id' => (int) ($what['object_id'] ?? 0),
            'scope' => (string) ($what['scope'] ?? ''),
            'buyer_user_id' => $buyer_user_id,
            'recipient_email' => $recipient_email,
            'wc_order_id' => $order_id,
            'status' => 'pending',
        ]);

        $row = ['tier_id' => (int) ($what['tier_id'] ?? 0), 'object_id' => (int) ($what['object_id'] ?? 0)];
        $item_name = self::item_name($row);
        $buyer = get_userdata($buyer_user_id);
        $buyer_name = $buyer ? $buyer->display_name : BHM_Words::get('gift.someone');
        $claim_url = add_query_arg('gift_code', $code, self::redeem_page_url());
        $is_course = $row['object_id'] > 0;

        $subject = BHM_Words::get($is_course ? 'gift.email_subject_course' : 'gift.email_subject_tier', ['buyer' => $buyer_name]);
        $body = BHM_Words::get('gift.email_body', ['buyer' => $buyer_name, 'item' => $item_name, 'link' => $claim_url]);
        $log = ['recipient_email' => $recipient_email, 'order_id' => $order_id, 'code' => $code] + $row;
        if (class_exists('BH_Mail')) {
            BH_Mail::send(['to' => $recipient_email, 'subject' => $subject, 'body' => $body, 'source' => BHM_Words::get('admin.crm_integration.bh_monetization'), 'log_context' => $log]);
        } else {
            $sent = wp_mail($recipient_email, $subject, $body);
            if (!$sent && class_exists('OUS_DebugLog')) {
                OUS_DebugLog::log('warning', 'Gift redemption email failed to send (wp_mail() returned false).', $log, 'BH Monetization');
            }
        }

        // Tell the buyer it went out (in-app only; WooCommerce already emails their receipt).
        if (class_exists('OUS_Notifications')) {
            OUS_Notifications::notify(
                $buyer_user_id, 'gift_sent',
                BHM_Words::get('gift.sent_title', ['item' => $item_name]),
                BHM_Words::get('gift.sent_body', ['email' => $recipient_email]),
                '', BHM_Words::get('admin.crm_integration.bh_monetization'), false
            );
        }
        return $code;
    }

    /** @param array<string, mixed> $row a gift_redemptions row */
    private static function item_name(array $row): string {
        if ((int) ($row['object_id'] ?? 0) > 0) return get_the_title((int) $row['object_id']);
        $tier = class_exists('BHM_Tiers') ? BHM_Tiers::get((int) $row['tier_id']) : null;
        return $tier ? (string) $tier['name'] : BHM_Words::get('gift.a_supporter_tier');
    }

    // A refunded/cancelled order takes back its unclaimed gifts (claimed ones lose access through the order's entitlements).
    public static function cancel_unclaimed(int $order_id): void {
        global $wpdb;
        $t = BHM_Tables::gift_redemptions();
        $wpdb->query($wpdb->prepare("UPDATE $t SET status = 'cancelled' WHERE wc_order_id = %d AND status = 'pending'", $order_id));
    }

    /* ---------- claiming ---------- */

    // The page holding [bhm_redeem_gift]; created once so claim links never land on the home page.
    public static function ensure_redeem_page(): void {
        // WHY: method_exists, not class_exists: this plugin can deploy ahead of a core that lacks the method.
        if (!method_exists('OUS_Pages', 'ensure')) return;
        OUS_Pages::ensure('bhm_redeem_gift', 'bhm_gift_redeem_page_id', BHM_Words::get('gift.page_title'));
    }

    // Falls back to the homepage until a [bhm_redeem_gift] page exists.
    public static function redeem_page_url(): string {
        $page_id = (int) get_option('bhm_gift_redeem_page_id', 0);
        return $page_id && get_post_status($page_id) === 'publish' ? (string) get_permalink($page_id) : home_url('/');
    }

    /** @return array<string, mixed>|null */
    private static function find(string $code): ?array {
        global $wpdb;
        $t = BHM_Tables::gift_redemptions();
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM $t WHERE code = %s", $code), ARRAY_A);
        return $row ?: null;
    }

    public static function render_redeem_form(): string {
        $code = isset($_GET['gift_code']) ? sanitize_text_field(wp_unslash($_GET['gift_code'])) : '';
        if (!$code) return self::claim_box('<p>' . BHM_Words::e('gift.no_code') . '</p>');
        $row = self::find($code);
        if (!$row) return self::claim_box('<p>' . BHM_Words::e('gift.bad_code') . '</p>');
        if ($row['status'] === 'redeemed') return self::claim_box('<p>' . BHM_Words::e('gift.already_claimed') . '</p>');
        if ($row['status'] !== 'pending') return self::claim_box('<p>' . BHM_Words::e('gift.not_available') . '</p>');

        $out = '<h2>' . BHM_Words::e('gift.claim_heading', ['item' => self::item_name($row)]) . '</h2>';
        $here = add_query_arg('gift_code', $code, self::redeem_page_url());
        if (!is_user_logged_in()) {
            $out .= '<p>' . BHM_Words::e('gift.log_in_first') . '</p>';
            $out .= '<p><a class="bhm-btn" href="' . esc_url(self::login_url($here)) . '">' . BHM_Words::e('gift.log_in') . '</a></p>';
        } elseif ((int) $row['object_id'] > 0 && class_exists('BHM_Gate') && BHM_Gate::user_owns_object(get_current_user_id(), (int) $row['object_id'])) {
            $out .= '<p>' . BHM_Words::e('gift.already_own') . '</p>';
        } else {
            $out .= '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
            $out .= '<input type="hidden" name="action" value="bhm_redeem_gift">';
            $out .= '<input type="hidden" name="gift_code" value="' . esc_attr($code) . '">';
            $out .= wp_nonce_field('bhm_redeem_gift_' . $code, 'bhm_redeem_nonce', true, false);
            $out .= '<button type="submit" class="bhm-btn">' . BHM_Words::e('gift.claim') . '</button>';
            $out .= '</form>';
        }
        return self::claim_box($out);
    }

    private static function claim_box(string $inner): string {
        return '<div class="bhm-gift-claim">' . $inner . '</div>';
    }

    // The site's own Account log-in/sign-up page when core's portal is there; WordPress's otherwise.
    private static function login_url(string $back): string {
        if (!class_exists('BHI_Portal')) return wp_login_url($back);
        return add_query_arg('redirect_to', rawurlencode($back), home_url('/' . BHI_Portal::REWRITE_SLUG . '/'));
    }

    public static function handle_redeem(): void {
        $code = isset($_POST['gift_code']) ? sanitize_text_field(wp_unslash($_POST['gift_code'])) : '';
        if (!$code || !isset($_POST['bhm_redeem_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['bhm_redeem_nonce'])), 'bhm_redeem_gift_' . $code)) {
            wp_die(BHM_Words::e('admin.frontend.invalid_request'), '', ['response' => 400]);
        }
        if (!is_user_logged_in()) {
            wp_safe_redirect(self::login_url(add_query_arg('gift_code', $code, self::redeem_page_url())));
            exit;
        }

        $result = self::claim($code, get_current_user_id());
        if (is_wp_error($result)) {
            if ($result->get_error_code() === 'owned') {
                wp_safe_redirect(add_query_arg('gift_code', $code, self::redeem_page_url()));
                exit;
            }
            wp_die(BHM_Words::e('gift.not_available'), '', ['response' => 409]);
        }
        wp_safe_redirect($result);
        exit;
    }

    /**
     * Gives the gift to $user_id. Returns where to send them next, or a WP_Error
     * ('unavailable', or 'owned' when they already own the course).
     *
     * @return string|\WP_Error
     */
    public static function claim(string $code, int $user_id) {
        $row = self::find($code);
        if (!$row || $row['status'] !== 'pending' || !$user_id) return new \WP_Error('unavailable', 'Gift not available');
        $object_id = (int) $row['object_id'];
        // Left unclaimed (so it can still be refunded) rather than spent on someone who owns the course.
        if ($object_id && BHM_Gate::user_owns_object($user_id, $object_id)) return new \WP_Error('owned', 'Already owned');

        global $wpdb;
        $t = BHM_Tables::gift_redemptions();
        // WHY: claim first with one conditional UPDATE, so two simultaneous claims can't both win;
        // only the request that actually flipped the row grants the entitlement.
        $claimed = $wpdb->query($wpdb->prepare(
            "UPDATE $t SET status = 'redeemed', redeemed_by_user_id = %d, redeemed_at = %s WHERE id = %d AND status = 'pending'",
            $user_id, current_time('mysql'), (int) $row['id']
        ));
        if ($claimed !== 1) return new \WP_Error('unavailable', 'Gift not available');

        if ($object_id) {
            BHM_Entitlements::grant_gift_purchase($user_id, (string) $row['scope'], $object_id, (int) $row['wc_order_id']);
            return (string) get_permalink($object_id);
        }
        // One-time streaming_tier grant; a gift is never recurring.
        BHM_Entitlements::grant_gift_entitlement($user_id, (int) $row['tier_id'], (int) $row['wc_order_id']);
        return class_exists('BHM_Tiers') ? BHM_Tiers::tiers_page_url() : home_url('/');
    }
}
