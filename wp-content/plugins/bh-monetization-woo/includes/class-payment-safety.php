<?php
if (!defined('ABSPATH')) exit;

/**
 * Two checkout guards:
 * - A repeat add-to-cart link for a one-per-cart item (a course, the same gift) does nothing,
 *   instead of leaving WooCommerce's "You cannot add another…" error, which blocks Place Order.
 * - A paid order with nothing to ship completes at once, so the course opens right after payment.
 * - A red wp-admin warning while a payment method takes test payments on the live site.
 */
class BHM_PaymentSafety {
    public static function init(): void {
        add_filter('woocommerce_add_to_cart_validation', [self::class, 'skip_repeat_add'], 5, 2);
        add_action('admin_notices', [self::class, 'test_mode_notice']);
        add_filter('woocommerce_payment_complete_order_status', [self::class, 'complete_digital_orders'], 20, 3);
    }

    /**
     * WHY: WooCommerce completes a paid order by itself only if every item is a download; a course
     * bought with a tip or a tier would sit at "processing" and open nothing until completed by hand.
     * @param mixed $status
     * @param mixed $order_id
     * @param mixed $order
     * @return mixed
     */
    public static function complete_digital_orders($status, $order_id = 0, $order = null) {
        if ($status !== 'processing') return $status;
        $order = $order instanceof \WC_Order ? $order : wc_get_order((int) $order_id);
        if (!$order || !$order->get_items()) return $status;
        foreach ($order->get_items() as $item) {
            $product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
            if (!$product || !$product->is_virtual()) return $status; // something to ship: leave it for Billy
        }
        return 'completed';
    }

    /**
     * @param mixed $passed
     * @param mixed $product_id
     * @return mixed
     */
    public static function skip_repeat_add($passed, $product_id) {
        // Only WooCommerce's ?add-to-cart= links; the shop API reports its own error and stores none.
        if (!$passed || empty($_REQUEST['add-to-cart']) || !function_exists('WC')) return $passed;
        /** @var \WC_Cart|null $cart WHY: null on requests where WooCommerce loads no cart */
        $cart = WC()->cart;
        if (!$cart) return $passed;
        $product = wc_get_product((int) $product_id);
        if (!$product || !$product->is_sold_individually()) return $passed;
        $gift = !empty($_REQUEST['bhm_gift']) ? strtolower(sanitize_email(wp_unslash($_REQUEST['bhm_gift_email'] ?? ''))) : '';
        foreach ($cart->get_cart() as $item) {
            if ((int) ($item['product_id'] ?? 0) === (int) $product_id && strtolower((string) ($item['bhm_gift_email'] ?? '')) === $gift) return false;
        }
        return $passed;
    }

    /**
     * Test mode means the payment service sends no real money and, for the Bluehost PayPal
     * plugin, its "paid" messages are trusted without checking they came from PayPal.
     */
    public static function is_test_mode(object $gateway): bool {
        if (method_exists($gateway, 'get_environment') && $gateway->get_environment() === 'sandbox') return true;
        $settings = property_exists($gateway, 'settings') && is_array($gateway->settings) ? $gateway->settings : [];
        foreach (['testmode', 'test_mode', 'sandbox'] as $key) {
            if (($settings[$key] ?? '') === 'yes') return true;
        }
        // WHY: WooCommerce PayPal Payments (gateway ids "ppcp-...") keeps this outside the gateway, in
        // its own option. sandbox_merchant is the connected account; use_sandbox is only a form switch.
        if (strpos((string) ($gateway->id ?? ''), 'ppcp-') === 0) {
            $paypal = get_option('woocommerce-ppcp-data-common', []);
            return is_array($paypal) && !empty($paypal['sandbox_merchant']);
        }
        return false;
    }

    /** @return string[] names of switched-on payment methods in test mode */
    public static function test_mode_gateways(): array {
        if (!function_exists('WC')) return [];
        $names = [];
        foreach (WC()->payment_gateways()->payment_gateways() as $gateway) {
            if (($gateway->enabled ?? 'no') === 'yes' && self::is_test_mode($gateway)) $names[] = wp_strip_all_tags((string) $gateway->get_title());
        }
        return $names;
    }

    public static function test_mode_notice(): void {
        if (wp_get_environment_type() !== 'production' || !current_user_can('manage_woocommerce')) return;
        $names = self::test_mode_gateways();
        if (!$names) return;
        echo '<div class="notice notice-error"><p><strong>' . BHM_Words::e('admin.payment_safety.test_mode_title') . '</strong> '
            . BHM_Words::e('admin.payment_safety.test_mode_text', ['names' => implode(', ', $names)]) . '</p></div>';
    }
}
