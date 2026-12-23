<?php
if (!defined('ABSPATH')) exit;

/**
 * Turns a stored date into a real moment (Unix time). Stored dates carry no time zone, and this site has
 * three kinds; comparing one kind with another puts times off by hours. Use the one matching how it was saved:
 *   from_utc()  - current_time('mysql', true) or gmdate()
 *   from_db()   - a column filled by the database itself (DEFAULT CURRENT_TIMESTAMP)
 *   from_site() - current_time('mysql'), or a date somebody typed in
 */
class OUS_Clock {
    private static ?int $db_offset = null;

    public static function from_utc(string $stored): int {
        return (int) strtotime($stored . ' UTC');
    }

    // WHY asked, not assumed: the database runs on its server's own time zone, which differs between hosts.
    public static function from_db(string $stored): int {
        if (self::$db_offset === null) {
            global $wpdb;
            self::$db_offset = (int) $wpdb->get_var('SELECT TIMESTAMPDIFF(SECOND, UTC_TIMESTAMP(), NOW())');
        }
        return self::from_utc($stored) - self::$db_offset;
    }

    public static function from_site(string $stored): int {
        $date = date_create($stored, wp_timezone());
        return $date ? $date->getTimestamp() : 0;
    }

    /** "5 minutes" since that moment. */
    public static function since(int $moment): string {
        $now = time();
        return human_time_diff(min($moment, $now), $now);
    }
}
