<?php
if (!defined('ABSPATH')) exit;

/**
 * The checkout's "Send me news" box, shown only when the billing country is in the EU/EEA/UK
 * (OUS_MarketingConsent in the core decides which). The answer is saved on the buyer's account
 * so the mailing-list sync leaves out anyone who didn't tick it. Other countries see no box.
 */
class BHM_MarketingOptin {
    const FIELD = 'bh/marketing-optin';

    public static function init(): void {
        add_action('woocommerce_init', [self::class, 'register_field']);
        // WHY this hook: WooCommerce runs it before creating a new buyer's account, so the answer is
        // known when the account (and its mailing-list sync) is created moments later.
        add_action('woocommerce_store_api_checkout_update_order_from_request', [self::class, 'from_checkout'], 10, 2);
        add_action('woocommerce_order_status_completed', [self::class, 'from_completed_order'], 0);
    }

    public static function register_field(): void {
        if (!function_exists('woocommerce_register_additional_checkout_field') || !class_exists('OUS_MarketingConsent')) return;
        try {
            woocommerce_register_additional_checkout_field([
                'id'       => self::FIELD,
                'label'    => BHM_Words::get('checkout.marketing_optin'),
                'location' => 'order',
                'type'     => 'checkbox',
                // Hidden unless the billing country is one that needs opt-in.
                'hidden'   => [
                    'type' => 'object',
                    'properties' => ['customer' => ['properties' => ['billing_address' => ['properties' => [
                        'country' => ['not' => ['enum' => OUS_MarketingConsent::consent_countries()]],
                    ]]]]],
                ],
            ]);
        } catch (\Throwable $e) {
            if (class_exists('OUS_DebugLog')) OUS_DebugLog::log('error', 'Could not add the checkout news opt-in box.', ['error' => $e->getMessage()], 'BH Monetization');
        }
    }

    /** null when the box wasn't shown (country doesn't need it); else whether it was ticked. */
    private static function answer(\WC_Order $order, ?bool $ticked): ?bool {
        if (!class_exists('OUS_MarketingConsent')) return null;
        if (!OUS_MarketingConsent::country_needs_consent((string) $order->get_billing_country())) return null;
        return (bool) $ticked;
    }

    /**
     * @param mixed $order
     * @param mixed $request
     */
    public static function from_checkout($order, $request): void {
        if (!$order instanceof \WC_Order || !$request instanceof \WP_REST_Request) return;
        $fields = (array) $request->get_param('additional_fields');
        $yes = self::answer($order, !empty($fields[self::FIELD]));
        if ($yes === null) return;
        $user_id = (int) $order->get_customer_id();
        if ($user_id) self::save($user_id, $yes);
        else OUS_MarketingConsent::expect($yes);
    }

    /**
     * Covers accounts created after payment (guest buyers) and orders made outside the block checkout.
     * @param mixed $order_id
     */
    public static function from_completed_order($order_id): void {
        $order = function_exists('wc_get_order') ? wc_get_order($order_id) : null;
        if (!$order instanceof \WC_Order) return;
        $yes = self::answer($order, (bool) $order->get_meta('_wc_other/' . self::FIELD));
        if ($yes === null) return;
        $user_id = (int) $order->get_customer_id();
        if ($user_id) self::save($user_id, $yes);
        else OUS_MarketingConsent::expect($yes);
    }

    // A "yes" from any purchase stands; an unticked box never overrides an earlier yes.
    private static function save(int $user_id, bool $yes): void {
        if (!$yes && get_user_meta($user_id, OUS_MarketingConsent::META, true) === 'yes') return;
        OUS_MarketingConsent::set($user_id, $yes);
    }
}
