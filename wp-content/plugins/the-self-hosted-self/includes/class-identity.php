<?php
if (!defined('ABSPATH')) exit;

/**
 * Anonymous client_id <-> user_id stitching for BH_Event. A long-lived first-party `bh_cid`
 * cookie is the join key; on login/registration BH_Event::backfill_user_id() stamps that
 * user_id onto existing rows in one UPDATE (no separate stitching table).
 * The cookie is off unless the 'bh_identity_cookie_enabled' filter returns true.
 */
class BH_Identity {
    const COOKIE = 'bh_cid';
    const COOKIE_TTL = YEAR_IN_SECONDS * 2;

    /** @var string|null */
    private static $client_id = null;

    public static function init(): void {
        add_action('init', [self::class, 'maybe_issue_cookie'], 1);
        add_action('wp_login', [self::class, 'on_known'], 10, 2);
        add_action('user_register', [self::class, 'on_registered']);
    }

    // WHY: off by default. A 2-year ID cookie on every visitor needs consent in the EU/UK, and
    // the Privacy Policy no longer lists it. Re-enable only behind a cookie banner:
    // add_filter('bh_identity_cookie_enabled', '__return_true');
    public static function enabled(): bool {
        return (bool) apply_filters('bh_identity_cookie_enabled', false);
    }

    // Issues the cookie on first front-end touch, at init priority 1 so it is available to
    // normal-priority 'init' consumers. While disabled, it erases any copy a browser still has.
    public static function maybe_issue_cookie(): void {
        if (is_admin() || wp_doing_ajax() || wp_doing_cron()) return;
        if (!self::enabled()) {
            self::$client_id = '';
            if (isset($_COOKIE[self::COOKIE]) && !headers_sent()) {
                setcookie(self::COOKIE, '', ['expires' => time() - YEAR_IN_SECONDS, 'path' => '/', 'secure' => is_ssl(), 'httponly' => true, 'samesite' => 'Lax']);
            }
            return;
        }
        $existing = self::cookie_value();
        if ($existing !== '') {
            self::$client_id = $existing;
            return;
        }
        if (headers_sent()) return;

        $cid = wp_generate_password(32, false, false);
        self::$client_id = $cid;
        setcookie(self::COOKIE, $cid, [
            'expires'  => time() + self::COOKIE_TTL,
            'path'     => '/',
            'secure'   => is_ssl(),
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
    }

    // Works after maybe_issue_cookie() or, before it runs (e.g. REST), straight from $_COOKIE.
    public static function client_id(): string {
        if (self::$client_id !== null) return self::$client_id;
        if (!self::enabled()) return '';
        return self::cookie_value();
    }

    private static function cookie_value(): string {
        if (empty($_COOKIE[self::COOKIE])) return '';
        return sanitize_text_field(wp_unslash($_COOKIE[self::COOKIE]));
    }

    /* ---------------- stitching ---------------- */

    public static function on_known(string $user_login, \WP_User $user): void {
        self::stitch((int) $user->ID);
    }

    public static function on_registered(int $user_id): void {
        self::stitch((int) $user_id);
    }

    private static function stitch(int $user_id): void {
        $cid = self::client_id();
        if (!$cid || !$user_id) return;
        if (class_exists('BH_Event')) {
            BH_Event::backfill_user_id($cid, $user_id);
        }
    }

    /* ---------------- reverse lookup for consumers ---------------- */

    /**
     * Distinct client_ids seen on events rows already stamped with this user_id (inspection
     * only; activity queries should use WHERE user_id = %d directly). Empty if none.
     *
     * @return array<int, string>
     */
    public static function client_ids_for_user(int $user_id): array {
        $user_id = (int) $user_id;
        if (!$user_id) return [];
        if (!class_exists('BH_Event')) return [];
        global $wpdb;
        $table = BH_Event::table();
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT DISTINCT client_id FROM {$table} WHERE user_id = %d AND client_id != ''",
            $user_id
        ));
        return is_array($ids) ? $ids : [];
    }
}
