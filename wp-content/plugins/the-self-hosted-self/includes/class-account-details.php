<?php
if (!defined('ABSPATH')) exit;

/**
 * "Sign-in details" on the Account page's Profile tab: members change their own username, email
 * and password (those last two need the current password). The username is the one WordPress has
 * no way to change; buyers and gifted students never got to pick theirs.
 */
class BHI_AccountDetails {
    const ACTION = 'bhi_save_account_details';
    const CONFIRM = 'bhi_confirm_email';
    const PENDING = '_bhi_pending_email';
    const NAME_MAX = 60;
    const MAX_FAILS = 5;
    const LINK_HOURS = 48;

    public static function init(): void {
        add_action('admin_post_' . self::ACTION, [self::class, 'handle_save']);
        add_action('admin_post_' . self::CONFIRM, [self::class, 'handle_confirm']);
        add_action('admin_post_nopriv_' . self::CONFIRM, [self::class, 'handle_confirm']);
    }

    /* ---------- checks ---------- */

    /** The screen name (WordPress's display name). Returns '' when fine, else a message. */
    public static function screen_name_problem(string $name): string {
        if ($name === '') return OUS_Words::get('account.need_screen_name');
        if (mb_strlen($name) > self::NAME_MAX) return OUS_Words::get('account.screen_name_long', ['max' => self::NAME_MAX]);
        return '';
    }

    public static function username_problem(string $username, \WP_User $user): string {
        $problem = BHI_Auth::username_problem($username);
        if ($problem !== '') return $problem;
        // WHY: sign-in looks a username up before an email, so a username that is someone's
        // email would lock that person out of signing in with it.
        if (is_email($username) && strcasecmp($username, $user->user_email) !== 0) return OUS_Words::get('account.username_is_email');
        $owner = username_exists($username);
        return ($owner && (int) $owner !== (int) $user->ID) ? OUS_Words::get('signup.username_taken') : '';
    }

    public static function email_problem(string $email, \WP_User $user): string {
        if ($email === '' || sanitize_email($email) !== $email || !is_email($email) || strlen($email) > BHI_Auth::EMAIL_MAX) return OUS_Words::get('signup.bad_email');
        $owner = email_exists($email) ?: username_exists($email);
        return ($owner && (int) $owner !== (int) $user->ID) ? OUS_Words::get('account.email_taken') : '';
    }

    /* ---------- saving ---------- */

    /**
     * Checks everything first, so a problem with one box never leaves the others half saved.
     * @param array{username?: string, email?: string, new_password?: string, current_password?: string} $in
     * @return array<int, string>|\WP_Error what changed: 'username', 'password', 'email_pending'
     */
    public static function apply(int $user_id, array $in) {
        $user = get_userdata($user_id);
        if (!$user) return new WP_Error('no_user', OUS_Words::get('account.failed'));
        $username = trim((string) ($in['username'] ?? ''));
        $email = trim((string) ($in['email'] ?? ''));
        $new_password = (string) ($in['new_password'] ?? '');
        $current = (string) ($in['current_password'] ?? '');

        $change_username = $username !== '' && $username !== $user->user_login;
        $change_email = $email !== '' && strcasecmp($email, $user->user_email) !== 0;
        $change_password = $new_password !== '';
        if (!$change_username && !$change_email && !$change_password) return [];

        // WHY only these two: at a computer left signed in, a changed email or password would hand over the
        // account. A username gives no access, and the owner is emailed about it.
        if ($change_email || $change_password) {
            $fails = 'bhi_details_fail_' . $user_id;
            if ((int) OUS_ReliableStore::get($fails, 0) >= self::MAX_FAILS) return new WP_Error('locked', OUS_Words::get('login.locked_out'));
            if ($current === '') return new WP_Error('need_password', OUS_Words::get('account.need_password'));
            if (strlen($current) > BHI_Auth::PASSWORD_MAX || !wp_check_password($current, $user->user_pass, $user_id)) {
                OUS_ReliableStore::increment($fails, 15 * MINUTE_IN_SECONDS);
                return new WP_Error('wrong_password', OUS_Words::get('account.wrong_password'));
            }
            OUS_ReliableStore::delete($fails);
        }

        $problem = $change_username ? self::username_problem($username, $user) : '';
        if ($problem === '' && $change_email) $problem = self::email_problem($email, $user);
        if ($problem === '' && $change_password) {
            $problem = BHI_Auth::password_problem($new_password, $change_username ? $username : $user->user_login, $user->user_email);
        }
        if ($problem !== '') return new WP_Error('invalid', $problem);

        $changed = [];
        if ($change_username) {
            if (!self::change_username($user, $username)) return new WP_Error('failed', OUS_Words::get('account.failed'));
            $changed[] = 'username';
        }
        if ($change_password) {
            // WordPress emails its own "your password was changed" notice.
            $result = wp_update_user(['ID' => $user_id, 'user_pass' => $new_password]);
            if (is_wp_error($result)) return $result;
            $changed[] = 'password';
        }
        if ($change_email) {
            self::send_email_link($user_id, $email);
            $changed[] = 'email_pending';
        }
        if (class_exists('OUS_Audit')) OUS_Audit::log('account_details_changed', 'user', $user_id, ['changed' => $changed], $user_id);
        return $changed;
    }

    /** Orders, progress and notes hang on the account's number, not its username, so nothing else moves. */
    private static function change_username(\WP_User $user, string $username): bool {
        global $wpdb;
        $old = $user->user_login;
        // WHY direct: wp_update_user() silently ignores user_login.
        $done = $wpdb->update($wpdb->users, ['user_login' => $username], ['ID' => $user->ID], ['%s'], ['%d']);
        clean_user_cache($user);
        wp_cache_delete($username, 'userlogins');
        if (!$done) return false;
        self::mail($user->user_email, 'username', ['name' => $user->display_name, 'old' => $old, 'new' => $username]);
        return true;
    }

    /** The old email keeps working until the link sent to the new one is clicked: a typo can't lock anyone out. */
    private static function send_email_link(int $user_id, string $email): void {
        $user = get_userdata($user_id);
        if (!$user) return;
        $token = wp_generate_password(32, false, false);
        update_user_meta($user_id, self::PENDING, ['email' => $email, 'hash' => wp_hash($token), 'sent' => time(), 'pass' => wp_hash($user->user_pass)]);
        $url = add_query_arg(['action' => self::CONFIRM, 'uid' => $user_id, 'token' => $token], admin_url('admin-post.php'));
        self::mail($email, 'email', ['name' => $user->display_name, 'url' => $url, 'hours' => self::LINK_HOURS]);
    }

    public static function pending_email(int $user_id): string {
        $p = get_user_meta($user_id, self::PENDING, true);
        $user = get_userdata($user_id);
        if (!$user || !is_array($p) || time() - (int) ($p['sent'] ?? 0) >= self::LINK_HOURS * HOUR_IN_SECONDS) return '';
        // WHY: any new password (changed here, reset by email or set by staff) cancels the link, so someone who
        // knew the old one can't still take the account over.
        return hash_equals((string) ($p['pass'] ?? ''), wp_hash($user->user_pass)) ? (string) ($p['email'] ?? '') : '';
    }

    public static function confirm_email(int $user_id, string $token): bool {
        $p = get_user_meta($user_id, self::PENDING, true);
        $user = get_userdata($user_id);
        if (!$user || !is_array($p) || $token === '' || strlen($token) > 64 || !hash_equals((string) ($p['hash'] ?? ''), wp_hash($token))) return false;
        $email = self::pending_email($user_id);
        if ($email === '' || self::email_problem($email, $user) !== '') return false;
        $old = $user->user_email;
        // WordPress tells the old address that the email was changed.
        if (is_wp_error(wp_update_user(['ID' => $user_id, 'user_email' => $email]))) return false;
        delete_user_meta($user_id, self::PENDING);
        update_user_meta($user_id, '_bhi_email_verified', '1');
        // Receipts go to the billing email the store remembers.
        if (strcasecmp((string) get_user_meta($user_id, 'billing_email', true), $old) === 0) update_user_meta($user_id, 'billing_email', $email);
        if (class_exists('OUS_Audit')) OUS_Audit::log('account_email_confirmed', 'user', $user_id, [], $user_id);
        return true;
    }

    /** @param array<string, string|int> $vars */
    private static function mail(string $to, string $which, array $vars): void {
        $vars['site'] = wp_specialchars_decode(get_bloginfo('name'), ENT_QUOTES);
        $vars['support'] = OUS_Words::get('mail.from_email');
        BH_Mail::send(['to' => $to, 'subject' => OUS_Words::get("account.mail_{$which}_subject", $vars), 'body' => OUS_Words::get("account.mail_{$which}_body", $vars), 'source' => 'Account details']);
    }

    /* ---------- requests ---------- */

    private static function back(string $param, string $value): void {
        // The message shows in the box they used: "Sign-in details" or "Change password".
        $box = ($_POST['box'] ?? '') === 'password' ? 'password' : 'sign-in';
        wp_safe_redirect(add_query_arg(['bhi_box' => $box, $param => rawurlencode($value)], home_url('/' . BHI_Portal::REWRITE_SLUG . '/profile/')) . '#bhi-' . $box);
        exit;
    }

    public static function handle_save(): void {
        if (!is_user_logged_in()) wp_die(esc_html(OUS_Words::get('admin.public_profile.not_logged')), '', ['response' => 403]);
        check_admin_referer(self::ACTION, 'bhi_details_nonce');
        $user_id = get_current_user_id();
        $cookie = wp_parse_auth_cookie('', 'logged_in');
        $remember = is_array($cookie) && (int) $cookie['expiration'] - time() > 2 * DAY_IN_SECONDS;
        $in = [];
        foreach (['username', 'email', 'new_password', 'current_password'] as $k) {
            $in[$k] = isset($_POST[$k]) && is_string($_POST[$k]) ? wp_unslash($_POST[$k]) : '';
        }
        $result = self::apply($user_id, $in);
        if (is_wp_error($result)) {
            // What they typed comes back with the message (never the passwords).
            OUS_ReliableStore::set('bhi_details_typed_' . $user_id, ['username' => mb_substr(sanitize_text_field($in['username']), 0, BHI_Auth::USERNAME_MAX), 'email' => mb_substr(sanitize_text_field($in['email']), 0, BHI_Auth::EMAIL_MAX)], 5 * MINUTE_IN_SECONDS);
            self::back('bhi_details_error', $result->get_error_message());
        }
        OUS_ReliableStore::delete('bhi_details_typed_' . $user_id);
        // WHY: the sign-in cookie contains the username and part of the password, so either change
        // would sign them out here. Other devices do have to sign in again.
        if (array_intersect(['username', 'password'], $result)) {
            wp_clear_auth_cookie();
            wp_set_auth_cookie($user_id, $remember, is_ssl());
        }
        self::back('bhi_details', $result ? implode('-', $result) : 'none');
    }

    public static function handle_confirm(): void {
        $ok = self::confirm_email(absint($_GET['uid'] ?? 0), isset($_GET['token']) && is_string($_GET['token']) ? wp_unslash($_GET['token']) : '');
        // Signed out (another device): the sign-in page shows the same message as confirming an email.
        if (!is_user_logged_in()) {
            wp_safe_redirect(add_query_arg('bhi_verified', $ok ? '1' : '0', home_url('/' . BHI_Portal::REWRITE_SLUG . '/')));
            exit;
        }
        self::back('bhi_details', $ok ? 'email' : 'badlink');
    }

    /* ---------- the form ---------- */

    private static function notice(string $box): string {
        if ((($_GET['bhi_box'] ?? '') === 'password' ? 'password' : 'sign-in') !== $box) return '';
        if (isset($_GET['bhi_details_error'])) {
            return '<p class="bhi-profile-notice bhi-profile-notice--error" role="alert">' . esc_html(sanitize_text_field(wp_unslash($_GET['bhi_details_error']))) . '</p>';
        }
        $lines = [];
        foreach (explode('-', sanitize_text_field(wp_unslash($_GET['bhi_details'] ?? ''))) as $key) {
            if (in_array($key, ['username', 'password', 'email_pending', 'email', 'badlink', 'none'], true)) $lines[] = OUS_Words::e('account.done_' . $key);
        }
        if (!$lines) return '';
        return '<p class="bhi-profile-notice bhi-profile-notice--' . (isset($_GET['bhi_details']) && $_GET['bhi_details'] === 'badlink' ? 'error' : 'ok') . '" role="status">' . implode('<br>', $lines) . '</p>';
    }

    public static function render(int $user_id): void {
        $user = get_userdata($user_id);
        if (!$user) return;
        $pending = self::pending_email($user_id);
        $typed = isset($_GET['bhi_details_error']) ? OUS_ReliableStore::get('bhi_details_typed_' . $user_id) : null;
        $typed = (is_array($typed) ? array_filter($typed) : []) + ['username' => $user->user_login, 'email' => $user->user_email];
        $field = fn(string $name, string $label, string $type, string $value, string $auto, string $hint = '', string $extra = '', string $label_attr = '') =>
            '<label' . $label_attr . '>' . OUS_Words::e($label) . '<input type="' . $type . '" name="' . $name . '" value="' . esc_attr($value) . '" autocomplete="' . $auto . '" ' . $extra . '>'
            . ($hint !== '' ? '<span class="bhi-current">' . $hint . '</span>' : '') . '</label>';
        $open = function (string $box, string $heading): void {
            echo '<div class="bhi-sign-in-details" id="bhi-' . $box . '"><h2>' . OUS_Words::e($heading) . '</h2>' . self::notice($box);
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '"><input type="hidden" name="action" value="' . self::ACTION . '"><input type="hidden" name="box" value="' . $box . '">';
            wp_nonce_field(self::ACTION, 'bhi_details_nonce', false);
        };
        $close = fn(string $button) => '<button type="submit" class="bhi-btn bhi-btn--primary">' . OUS_Words::e($button) . '</button></form></div>';
        $link = ['link' => '<a href="' . esc_url(wp_lostpassword_url(home_url('/' . BHI_Portal::REWRITE_SLUG . '/'))) . '">' . OUS_Words::e('account.password_link') . '</a>'];

        wp_enqueue_script('bhi-account-details', OUS_URL . 'assets/js/account-details.js', [], OUS_VER, true);
        $open('sign-in', 'account.sign_in_heading');
        echo $field('username', 'account.username', 'text', $typed['username'], 'username', OUS_Words::e('account.username_hint'), 'maxlength="' . BHI_Auth::USERNAME_MAX . '" autocapitalize="none" spellcheck="false"');
        echo $field('email', 'account.email', 'email', $typed['email'], 'email', $pending !== '' ? OUS_Words::e('account.email_waiting', ['email' => $pending]) : OUS_Words::e('account.email_hint'), 'maxlength="' . BHI_Auth::EMAIL_MAX . '" data-bhi-saved-email="' . esc_attr($user->user_email) . '"');
        echo $field('current_password', 'account.current_password', 'password', '', 'current-password', OUS_Words::html('account.email_password_hint', $link), '', ' data-bhi-email-password');
        echo $close('account.save');

        $open('password', 'account.password_heading');
        echo $field('current_password', 'account.current_password', 'password', '', 'current-password', OUS_Words::html('account.current_password_hint', $link), 'required');
        echo $field('new_password', 'account.new_password', 'password', '', 'new-password', OUS_Words::e('account.new_password_hint', ['min' => BHI_Auth::PASSWORD_MIN]), 'required minlength="' . BHI_Auth::PASSWORD_MIN . '"');
        echo $close('account.password_save');
    }
}
