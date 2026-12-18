<?php
/**
 * Cart and checkout comfort: the page's styles, and no street address for orders with nothing to ship.
 */
if (!defined('ABSPATH')) exit;

class BHM_Checkout {

    /** Address parts a digital-only order doesn't need (name, email and country stay). */
    private const DIGITAL_HIDDEN_FIELDS = ['company', 'address_1', 'address_2', 'city', 'state', 'postcode'];

    public static function init(): void {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
        add_filter('woocommerce_get_country_locale', [self::class, 'trim_locales']);
        add_filter('woocommerce_get_country_locale_default', [self::class, 'trim_locale']);
        add_filter('woocommerce_get_country_locale_base', [self::class, 'trim_locale']);
    }

    public static function enqueue(): void {
        if (!function_exists('is_checkout') || !(is_checkout() || is_cart())) return;
        wp_enqueue_style('bhm-checkout', BHM_URL . 'assets/css/checkout.css', [], BHM_VER);
    }

    /** True when the cart has items and none of them ships. */
    public static function is_digital_only_cart(): bool {
        // WHY: never in wp-admin, where the same address rules shape the order edit screen.
        if (is_admin() && !wp_doing_ajax()) return false;
        if (!function_exists('WC')) return false;
        /** @var \WC_Cart|null $cart */
        $cart = WC()->cart;
        if (!$cart || $cart->is_empty()) return false;
        return !$cart->needs_shipping();
    }

    /**
     * @param array<string, array<string, mixed>> $locales
     * @return array<string, array<string, mixed>>
     */
    public static function trim_locales($locales) {
        if (!is_array($locales) || !self::is_digital_only_cart()) return $locales;
        foreach ($locales as $country => $fields) {
            $locales[$country] = self::hide_fields($fields);
        }
        return $locales;
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function trim_locale($fields) {
        if (!is_array($fields) || !self::is_digital_only_cart()) return $fields;
        return self::hide_fields($fields);
    }

    /**
     * @param array<string, mixed> $fields
     * @return array<string, mixed>
     */
    public static function hide_fields(array $fields): array {
        foreach (self::DIGITAL_HIDDEN_FIELDS as $key) {
            $field = isset($fields[$key]) && is_array($fields[$key]) ? $fields[$key] : [];
            $fields[$key] = array_merge($field, ['required' => false, 'hidden' => true]);
        }
        return $fields;
    }
}
