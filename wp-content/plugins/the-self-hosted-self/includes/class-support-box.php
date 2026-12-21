<?php
if (!defined('ABSPATH')) exit;

/**
 * The Support box: "Support" in the top bar (and the footer addresses) open a small form instead
 * of the visitor's email app. It emails words.php's nav.support_email, and each administrator
 * gets a copy in their site notifications so a lost email isn't a lost message.
 */
class OUS_SupportBox {
    const KINDS = ['support', 'feedback'];
    const MAX_LENGTH = 5000;
    const PER_HOUR = 5;

    public static function init(): void {
        add_action('wp_enqueue_scripts', [self::class, 'enqueue']);
        add_action('wp_footer', [self::class, 'render']);
        add_action('rest_api_init', [self::class, 'register_route']);
        add_filter('bhcore_test_suites', [self::class, 'register_test_suite']);
    }

    public static function address(): string {
        $email = sanitize_email(OUS_Words::get('nav.support_email'));
        return is_email($email) ? $email : '';
    }

    /** The pages with our top bar or course footer. */
    private static function is_wanted(): bool {
        if (is_admin() || self::address() === '') return false;
        return (bool) apply_filters('bh_standalone_surface', false) || (function_exists('is_checkout') && is_checkout());
    }

    public static function enqueue(): void {
        if (!self::is_wanted()) return;
        wp_enqueue_style('ous-support-box', OUS_URL . 'assets/css/support-box.css', [], OUS_VER);
        wp_enqueue_script('ous-support-box', OUS_URL . 'assets/js/support-box.js', [], OUS_VER, true);
    }

    public static function render(): void {
        if (!self::is_wanted()) return;
        $user = wp_get_current_user();
        $words = [];
        foreach (self::KINDS as $kind) {
            foreach (['heading', 'message'] as $part) $words[$kind . '_' . $part] = OUS_Words::get('support_box.' . $kind . '_' . $part);
        }
        foreach (['send', 'sending', 'sent', 'missing', 'limit'] as $k) $words[$k] = OUS_Words::get('support_box.' . $k);
        $words['failed'] = OUS_Words::get('support_box.failed', ['email' => self::address()]);
        // <dialog>: the browser handles focus, Esc and the dimmed page behind it.
        echo '<dialog class="bh-support" data-bh-support-box aria-labelledby="bh-support-title" data-url="' . esc_url(rest_url('bh/v1/support')) . '" data-words="' . esc_attr((string) wp_json_encode($words)) . '">';
        echo '<div class="bh-support-head"><h2 id="bh-support-title" aria-live="polite">' . esc_html($words['support_heading']) . '</h2>';
        echo '<button type="button" class="bh-support-close" data-bh-support-close aria-label="' . esc_attr(OUS_Words::get('support_box.close')) . '">&times;</button></div>';
        echo '<form novalidate>';
        echo '<label>' . OUS_Words::e('support_box.name') . '<input type="text" name="name" maxlength="100" autocomplete="name" required value="' . esc_attr($user->exists() ? $user->display_name : '') . '"></label>';
        echo '<label>' . OUS_Words::e('support_box.email') . '<input type="email" name="email" maxlength="200" autocomplete="email" required value="' . esc_attr($user->exists() ? $user->user_email : '') . '"></label>';
        echo '<label><span data-bh-support-message>' . esc_html($words['support_message']) . '</span><textarea name="message" rows="5" maxlength="' . self::MAX_LENGTH . '" required></textarea></label>';
        // Hidden from people; robots fill it in and give themselves away.
        echo '<label class="bh-support-trap" aria-hidden="true">Website<input type="text" name="website" tabindex="-1" autocomplete="off"></label>';
        echo '<button type="submit" class="bh-support-send">' . esc_html($words['send']) . '</button>';
        echo '</form><p class="bh-support-result" role="status"></p></dialog>';
    }

    public static function register_route(): void {
        register_rest_route('bh/v1', '/support', [
            'methods' => 'POST',
            'callback' => [self::class, 'handle'],
            // WHY no nonce: signed-out visitors all share one, and a stored page would carry a stale one.
            // The request has to come from this site; handle() adds the robot trap and hourly limit.
            'permission_callback' => fn(\WP_REST_Request $r) => !class_exists('BHI_Auth') || BHI_Auth::is_same_origin_request($r->get_header('origin'), $r->get_header('referer')),
        ]);
    }

    /** @return \WP_REST_Response */
    public static function handle(\WP_REST_Request $r) {
        $reply = fn(string $result, int $status) => new WP_REST_Response(['result' => $result], $status);
        if (trim((string) $r['website']) !== '') return $reply('sent', 200); // don't tell the robot
        $name = sanitize_text_field((string) $r['name']);
        $email = sanitize_email((string) $r['email']);
        $message = trim(mb_substr(sanitize_textarea_field((string) $r['message']), 0, self::MAX_LENGTH));
        if ($name === '' || $message === '' || !is_email($email)) return $reply('missing', 400);

        $key = 'support_box_' . md5((string) ($_SERVER['REMOTE_ADDR'] ?? ''));
        if ((int) OUS_ReliableStore::get($key, 0) >= self::PER_HOUR) return $reply('limit', 429);
        OUS_ReliableStore::increment($key, HOUR_IN_SECONDS);

        $kind = in_array($r['kind'], self::KINDS, true) ? (string) $r['kind'] : 'support';
        $page = esc_url_raw((string) $r['page']);
        if (strpos($page, home_url('/')) !== 0) $page = '';
        return self::deliver($kind, mb_substr($name, 0, 100), $email, $message, $page) ? $reply('sent', 200) : $reply('failed', 500);
    }

    /** True when the message got through by email or, failing that, to the administrators' notifications. */
    public static function deliver(string $kind, string $name, string $email, string $message, string $page): bool {
        $title = OUS_Words::get('support_box.' . $kind . '_subject') . ' ' . $name;
        // Letters, digits and spaces only: the name goes into a mail header.
        $header_name = trim((string) preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $name));
        $sent = wp_mail(self::address(), $title, $name . ' (' . $email . ")\n\n" . $message . ($page !== '' ? "\n\n" . $page : ''), ['Reply-To: ' . $header_name . ' <' . $email . '>']);
        $noted = 0;
        if (class_exists('OUS_Notifications')) {
            $body = esc_html($name . ' (' . $email . ')') . '<br><br>' . nl2br(esc_html($message));
            foreach (get_users(['role' => 'administrator', 'fields' => 'ID']) as $id) {
                $noted += OUS_Notifications::notify((int) $id, 'support_message', $title, $body, $page, OUS_Words::get('nav.support'), false) ? 1 : 0;
            }
        }
        if (!$sent && class_exists('OUS_DebugLog')) OUS_DebugLog::log('warning', 'Support box: the email could not be sent.', ['notified' => $noted], 'OUS_SupportBox');
        return $sent || $noted > 0;
    }

    /**
     * @param array<string, mixed> $suites
     * @return array<string, mixed>
     */
    public static function register_test_suite($suites): array {
        $suites['the-self-hosted-self-support-box'] = ['label' => 'Support box', 'callback' => [self::class, 'run_tests']];
        return $suites;
    }

    /** @return array<int, mixed> */
    public static function run_tests(): array {
        if (!class_exists('OUS_TestRunner')) return [];
        global $wpdb;
        $rows = [];
        $sent = [];
        // Caught here: a test never sends real mail.
        $catch = function ($short, $atts) use (&$sent) { $sent[] = $atts; return true; };
        add_filter('pre_wp_mail', $catch, 10, 2);
        $ip = $_SERVER['REMOTE_ADDR'] ?? null;
        $_SERVER['REMOTE_ADDR'] = '192.0.2.77'; // a reserved example address, so nobody's limit is touched
        $key = 'support_box_' . md5('192.0.2.77');
        OUS_ReliableStore::delete($key);
        $last_note = (int) $wpdb->get_var('SELECT MAX(id) FROM ' . OUS_Tables::notifications());
        $post = function (array $fields): string {
            $r = new WP_REST_Request('POST', '/bh/v1/support');
            foreach ($fields + ['name' => 'Support Test', 'email' => 'support-test@example.com', 'message' => "It won't play\nHelp", 'kind' => 'support'] as $k => $v) $r->set_param($k, $v);
            return (string) (self::handle($r)->get_data()['result'] ?? '');
        };

        $rows[] = OUS_TestRunner::assert_same(['missing', 'missing', 'sent', 0], [$post(['message' => ' ']), $post(['email' => 'nope']), $post(['website' => 'x']), count($sent)], 'Support box: a blank message or bad email is refused, and a robot is ignored quietly');
        $first = $post([]);
        $m = $sent[0] ?? ['to' => '', 'message' => '', 'headers' => []];
        $rows[] = OUS_TestRunner::assert_same(['sent', 1, self::address(), true, true], [
            $first, count($sent), $m['to'], strpos($m['message'], "It won't play\nHelp") !== false, strpos(implode("\n", (array) $m['headers']), '<support-test@example.com>') !== false,
        ], 'Support box: one email to the support address, and replies go to the person who wrote');
        for ($i = 1; $i < self::PER_HOUR; $i++) $post([]);
        $rows[] = OUS_TestRunner::assert_same('limit', $post([]), 'Support box: the same visitor is stopped after ' . self::PER_HOUR . ' messages an hour');

        $wpdb->query($wpdb->prepare('DELETE FROM ' . OUS_Tables::notifications() . " WHERE id > %d AND type = 'support_message' AND title LIKE %s", $last_note, '%Support Test'));
        OUS_ReliableStore::delete($key);
        remove_filter('pre_wp_mail', $catch, 10);
        if ($ip === null) unset($_SERVER['REMOTE_ADDR']); else $_SERVER['REMOTE_ADDR'] = $ip;
        return $rows;
    }
}
