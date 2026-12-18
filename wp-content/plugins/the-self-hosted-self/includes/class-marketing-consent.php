<?php
if (!defined('ABSPATH')) exit;

/**
 * Marketing-email consent per account. EU/EEA/UK people are asked with an empty "send me news"
 * box (sign-up and checkout); everyone else is opted in as before. Stored as user meta:
 * 'yes' = ticked, 'no' = left unticked; no meta = never asked (US and other countries).
 */
class OUS_MarketingConsent {
    const META = 'bh_marketing_consent';

    /** @var string|null Answer given during a sign-up, applied as the account is created. */
    private static $pending = null;

    public static function init(): void {
        // WHY priority 1: the mailing-list sync also runs on user_register (priority 10) and must
        // already see a "no", or a European who left the box empty would be added to the list.
        add_action('user_register', [self::class, 'apply_pending'], 1);
    }

    /**
     * EU + EEA + UK country codes; filterable via bh_marketing_consent_countries.
     * @return string[]
     */
    public static function consent_countries(): array {
        $eu = ['AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT', 'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE'];
        $more = ['IS', 'LI', 'NO', 'GB'];
        return (array) apply_filters('bh_marketing_consent_countries', array_merge($eu, $more));
    }

    public static function country_needs_consent(string $country): bool {
        return in_array(strtoupper($country), self::consent_countries(), true);
    }

    /** True unless this person was asked and said no. */
    public static function allows(int $user_id): bool {
        return get_user_meta($user_id, self::META, true) !== 'no';
    }

    public static function set(int $user_id, bool $yes): void {
        if ($user_id) update_user_meta($user_id, self::META, $yes ? 'yes' : 'no');
    }

    /** Call just before creating an account whose owner answered the box. */
    public static function expect(bool $yes): void {
        self::$pending = $yes ? 'yes' : 'no';
    }

    /** @param mixed $user_id hook-supplied */
    public static function apply_pending($user_id): void {
        if (self::$pending === null || !$user_id) return;
        update_user_meta((int) $user_id, self::META, self::$pending);
        self::$pending = null;
    }
}
