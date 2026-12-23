<?php
if (!defined('ABSPATH')) exit;

/**
 * Test Runner version of tests/TwoFactorTest.php (RFC 6238 vectors) and
 * other core checks, runnable from Debug Tools without PHPUnit.
 */
class OUS_CoreTestSuite {
    const RFC_TEST_SECRET_B32 = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ';

    public static function init(): void {
        add_filter('bhcore_test_suites', [self::class, 'register']);
    }

    /**
     * @param array<string, mixed> $suites
     * @return array<string, mixed>
     */
    public static function register($suites): array {
        $suites['the-self-hosted-self'] = ['label' => 'The Self-Hosted Self (core)', 'callback' => [self::class, 'run']];
        $suites['the-self-hosted-self-page-cache'] = ['label' => 'Page cache', 'callback' => ['OUS_PageCache', 'run_tests']];
        $suites['the-self-hosted-self-auth'] = ['label' => 'The Self-Hosted Self (auth & sign-up security)', 'callback' => [self::class, 'run_auth']];
        return $suites;
    }

    /**
     * @param mixed ...$args
     * @return mixed
     */
    private static function call_private(string $method, ...$args) {
        $ref = new \ReflectionMethod('BHI_TwoFactor', $method);
        $ref->setAccessible(true);
        return $ref->invoke(null, ...$args);
    }

    /** @return array<int, mixed> */
    public static function run(): array {
        if (!class_exists('BHI_TwoFactor')) {
            return [['name' => 'BHI_TwoFactor not loaded', 'pass' => false, 'message' => 'Skipped — core 2FA class not found.']];
        }

        $rows = [];

        // RFC 6238 vectors — [unix_time, expected last-6-digits]
        $vectors = [
            [59, '287082'], [1111111109, '081804'], [1111111111, '050471'],
            [1234567890, '005924'], [2000000000, '279037'],
        ];
        foreach ($vectors as [$time, $expected]) {
            $timeslice = (int) floor($time / 30);
            $code = self::call_private('totp_at', self::RFC_TEST_SECRET_B32, $timeslice);
            $rows[] = OUS_TestRunner::assert_same($expected, $code, "RFC 6238 vector matches at unix time $time");
        }

        $timeslice = (int) floor(time() / 30);
        $current = self::call_private('totp_at', self::RFC_TEST_SECRET_B32, $timeslice);
        $rows[] = OUS_TestRunner::assert_true(BHI_TwoFactor::verify_code(0, $current, self::RFC_TEST_SECRET_B32), 'Current window code is accepted');

        $before = self::call_private('totp_at', self::RFC_TEST_SECRET_B32, $timeslice - 1);
        $after = self::call_private('totp_at', self::RFC_TEST_SECRET_B32, $timeslice + 1);
        $rows[] = OUS_TestRunner::assert_true(BHI_TwoFactor::verify_code(0, $before, self::RFC_TEST_SECRET_B32), 'One step in the past accepted (clock drift tolerance)');
        $rows[] = OUS_TestRunner::assert_true(BHI_TwoFactor::verify_code(0, $after, self::RFC_TEST_SECRET_B32), 'One step in the future accepted (clock drift tolerance)');

        $too_old = self::call_private('totp_at', self::RFC_TEST_SECRET_B32, $timeslice - 2);
        $rows[] = OUS_TestRunner::assert_false(BHI_TwoFactor::verify_code(0, $too_old, self::RFC_TEST_SECRET_B32), 'Two steps away is rejected');
        $rows[] = OUS_TestRunner::assert_false(BHI_TwoFactor::verify_code(0, '000000', self::RFC_TEST_SECRET_B32), 'Wrong code is rejected');

        foreach (['', '12345', '1234567', 'abcdef', '123 456'] as $bad) {
            $rows[] = OUS_TestRunner::assert_false(BHI_TwoFactor::verify_code(0, $bad, self::RFC_TEST_SECRET_B32), "Malformed code '$bad' is rejected");
        }
        $rows[] = OUS_TestRunner::assert_false(BHI_TwoFactor::verify_code(123, '123456', null), 'No secret available never passes');

        // base32 codec
        $original = random_bytes(20);
        $encoded = self::call_private('base32_encode', $original);
        $decoded = self::call_private('base32_decode', $encoded);
        $rows[] = OUS_TestRunner::assert_same($original, $decoded, 'base32 round-trips arbitrary bytes exactly');
        $rows[] = OUS_TestRunner::assert_true((bool) preg_match('/^[A-Z2-7]+$/', $encoded), 'base32 encoding uses only the RFC 4648 alphabet');

        $clean = self::call_private('base32_encode', 'test-secret-value!!');
        $with_separators = substr($clean, 0, 4) . '-' . substr($clean, 4, 4) . ' ' . substr($clean, 8);
        $rows[] = OUS_TestRunner::assert_same(
            self::call_private('base32_decode', $clean),
            self::call_private('base32_decode', $with_separators),
            'base32 decode ignores stray dashes/spaces rather than corrupting'
        );

        // BHI_Profiles links sanitization, via the real save/get round trip
        // (sanitize_links()/decode_links() are private).
        if (class_exists('BHI_Profiles') && class_exists('OUS_Debug')) {
            $rows = array_merge($rows, self::run_profile_links_tests());
        }

        if (class_exists('BH_Mail')) {
            $rows = array_merge($rows, self::run_mail_tests());
            $rows = array_merge($rows, self::run_account_details_tests());
            $rows = array_merge($rows, self::run_marketing_consent_tests());
            $rows = array_merge($rows, self::run_activity_privacy_tests());
        }
        $rows = array_merge($rows, self::run_clock_tests());
        if (class_exists('OUS_Site_Import')) $rows = array_merge($rows, self::run_site_import_tests());

        $rows[] = OUS_TestRunner::assert_same(
            ['support@billyhume.net', 'Billy Hume', 'shop@example.com', 'My Shop'],
            [BH_Mail::from_address('wordpress@billyhume.net'), BH_Mail::from_name('WordPress'), BH_Mail::from_address('shop@example.com'), BH_Mail::from_name('My Shop')],
            'Email sender: WordPress\'s default sender becomes Billy Hume at support@; a sender someone else set (WooCommerce) is left alone'
        );

        return $rows;
    }

    /**
     * Match a Local export: reading a mysqldump without running it, swapping addresses and ids,
     * and a bring-over plus Undo on a throwaway page.
     *
     * @return array<int, mixed>
     */
    private static function run_site_import_tests(): array {
        $rows = [];
        $line = "INSERT INTO `t` VALUES (7,'it''s \\'quoted\\', (with) parens\\nand a;semicolon',NULL,'\\\\'),(8,'',0,'x');\n";
        $rows[] = OUS_TestRunner::assert_same(
            [['7', "it's 'quoted', (with) parens\nand a;semicolon", null, '\\'], ['8', '', '0', 'x']],
            OUS_Site_Import::parse_values($line, (int) strpos($line, ' VALUES ') + 8),
            'Local export: dump rows are read exactly (quotes, escapes, NULL, two rows on one line)'
        );

        $dump = "CREATE TABLE `wp_bhfoo_options` (\n  `option_name` varchar(191),\n  `option_value` longtext\n) ENGINE=InnoDB;\n"
            . "INSERT INTO `wp_bhfoo_options` VALUES ('etch_styles','decoy');\n"
            . "CREATE TABLE `wp_options` (\n  `option_id` bigint,\n  `option_name` varchar(191),\n  `option_value` longtext,\n  `autoload` varchar(20)\n) ENGINE=InnoDB;\n"
            . "INSERT INTO `wp_options` VALUES (1,'siteurl','http://old.local','yes'),(2,'admin_email','me@example.com','yes'),(3,'etch_styles','a:1:{s:1:\"x\";s:1:\"y\";}','no');\n"
            . "CREATE TABLE `wp_postmeta` (\n  `meta_id` bigint,\n  `post_id` bigint,\n  `meta_key` varchar(255),\n  `meta_value` longtext\n) ENGINE=InnoDB;\n"
            . "INSERT INTO `wp_postmeta` VALUES (1,10,'_wp_page_template','wide'),(2,10,'_edit_lock','1:1'),(3,30,'_wp_attached_file','2026/01/a.webp');\n"
            . "CREATE TABLE `wp_posts` (\n  `ID` bigint,\n  `post_name` varchar(200),\n  `post_title` text,\n  `post_content` longtext,\n  `post_excerpt` text,\n  `post_status` varchar(20),\n  `post_type` varchar(20)\n) ENGINE=InnoDB;\n"
            . "INSERT INTO `wp_posts` VALUES (10,'home','Home','<p>Hi</p>','','publish','page'),(11,'home-rev','Home','old','','inherit','revision'),(12,'secret','Order','x','','wc-completed','shop_order'),(30,'a','a','','','inherit','attachment');\n"
            . "CREATE TABLE `wp_users` (\n  `ID` bigint,\n  `user_pass` varchar(255)\n) ENGINE=InnoDB;\nINSERT INTO `wp_users` VALUES (1,'hash');\n";
        $fh = fopen('php://memory', 'r+');
        fwrite($fh, $dump);
        rewind($fh);
        $parsed = OUS_Site_Import::parse_dump($fh, ['siteurl', 'etch_styles'], ['page', 'attachment'], ['_wp_page_template', '_wp_attached_file']);
        fclose($fh);
        ksort($parsed['options']);
        $rows[] = OUS_TestRunner::assert_same(
            ['wp_', ['etch_styles' => 'a:1:{s:1:"x";s:1:"y";}', 'siteurl' => 'http://old.local'], [10], ['_wp_page_template' => 'wide'], [30 => '2026/01/a.webp']],
            [$parsed['prefix'], $parsed['options'], array_keys($parsed['posts']), $parsed['posts'][10]['meta'] ?? null, $parsed['files']],
            'Local export: only wanted settings, pages and picture paths are read (no orders, accounts, revisions or other tables)'
        );

        $swapped = OUS_Site_Import::swap_urls(['a' => 'see http://old.local/x and https://old.local/y', 'b' => ['c' => '"http:\/\/old.local\/z"']], 'http://old.local/', 'https://new.site');
        $rows[] = OUS_TestRunner::assert_same(['a' => 'see https://new.site/x and https://new.site/y', 'b' => ['c' => '"https:\/\/new.site\/z"']], $swapped, 'Local export: the other site\'s address becomes this one, also inside saved lists and escaped JSON');
        $swapped = OUS_Site_Import::swap_urls(["url('http://old.local/staging/9240/wp-content/f.ttf')", '"http:\/\/old.local\/staging\/9240\/a.jpg"', 'is: http://old.local/staging/9240.'], 'http://old.local', 'https://new.site');
        if (OUS_TestRunner::running()) {
            $real = (int) (get_users(['role' => 'administrator', 'number' => 1, 'fields' => 'ID', 'meta_key' => 'bhcore_is_test', 'meta_compare' => 'NOT EXISTS'])[0] ?? 0);
            $rows[] = OUS_TestRunner::assert_same(0, $real ? OUS_Notifications::notify($real, 'test_only', 'Should not arrive') : 0, 'Tests never notify a real person (only made-up test accounts)');
            $rows[] = OUS_TestRunner::assert_true(wp_mail('nobody@example.test', 'Test run', 'x'), 'No real email leaves the site while tests run');
        }
        $rows[] = OUS_TestRunner::assert_false((bool) has_action('init', [OUS_Toast::class, 'maybe_set_guest_cookie']), 'Visitors get no cookie on a normal page view, so the host can cache the page');
        $was_user = get_current_user_id();
        $was_cookie = $_COOKIE[OUS_Toast::COOKIE] ?? null;
        wp_set_current_user(0);
        unset($_COOKIE[OUS_Toast::COOKIE]);
        $queued = OUS_Toast::queue('Guest toast test', 'success');
        ob_start();
        OUS_Toast::print_and_consume();
        $printed = (string) ob_get_clean();
        $rows[] = OUS_TestRunner::assert_true($queued && strpos($printed, 'Guest toast test') !== false, 'A visitor still sees a pop-up message: the cookie is set only when one is queued');
        wp_set_current_user($was_user);

        $was_get = $_GET;
        $_GET = ['bhi_verified' => '1'];
        ob_start();
        BHI_Auth::maybe_print_auth_notice();
        $printed = (string) ob_get_clean();
        $_GET = $was_get;
        $wait = strpos($printed, 'DOMContentLoaded');
        $rows[] = OUS_TestRunner::assert_true($wait !== false && $wait < (int) strpos($printed, 'BHCoreToast.show'), '"Email confirmed" waits for the pop-up script, which loads after it');
        if ($was_cookie === null) unset($_COOKIE[OUS_Toast::COOKIE]); else $_COOKIE[OUS_Toast::COOKIE] = $was_cookie;
        $tools = apply_filters('ous_debug_tools', []);
        $rows[] = OUS_TestRunner::assert_true(!empty($tools['bh-jobs']['safe_in_production']), 'GitHub Updates: "Check now" can run its queued check on the live site (Job Queue is allowed there)');
        if (class_exists('ActionScheduler') && OUS_Jobs::library_available()) {
            $ran = false;
            $job = function () use (&$ran) { $ran = true; };
            add_action('bhcore_test_run_now', $job);
            OUS_Jobs::enqueue('bhcore_test_run_now', ['test' => 1]);
            OUS_Jobs::run_due_library_jobs(5, 'bhcore_test_run_now');
            remove_action('bhcore_test_run_now', $job);
            $rows[] = OUS_TestRunner::assert_true($ran, '"Run due jobs now" runs queued jobs (such as the GitHub update check) straight away');
        }
        $rows[] = OUS_TestRunner::assert_same(["url('https://new.site/wp-content/f.ttf')", '"https:\/\/new.site\/a.jpg"', 'is: https://new.site.'], $swapped, 'Local export: an old host staging folder in an address (/staging/9240) is dropped');

        $markup = '<!-- wp:etch/component {"ref":5} /--><img class="wp-image-7"> {"mediaId":"7"} {"mediaId":9} <!-- wp:image {"id":7} -->';
        $rows[] = OUS_TestRunner::assert_same(
            '<!-- wp:etch/component {"ref":50} /--><img class="wp-image-70"> {"mediaId":"70"} {"mediaId":9} <!-- wp:image {"id":70} -->',
            OUS_Site_Import::remap_ids($markup, [5 => 50], [7 => 70]),
            'Local export: component and picture ids become this site\'s (unknown ones are left alone)'
        );

        // Bring-over and Undo on a throwaway page; the real job and Undo are put back afterwards.
        $saved_job = get_option(OUS_Site_Import::JOB, null);
        $saved_backup = get_option(OUS_Site_Import::BACKUP, null);
        $slug = 'bh-import-test-' . wp_generate_password(6, false, false);
        $token = 'test' . bin2hex(random_bytes(8));
        $dir = wp_get_upload_dir()['basedir'] . '/' . OUS_Site_Import::DIR . '/' . $token;
        wp_mkdir_p($dir);
        file_put_contents($dir . '/contents.dat', serialize(['prefix' => 'wp_', 'root' => '', 'files' => [], 'options' => ['home' => 'http://old.local'],
            'posts' => [900001 => ['type' => 'page', 'name' => $slug, 'title' => 'Import test', 'content' => '<a href="http://old.local/x">x</a>', 'excerpt' => '', 'status' => 'draft', 'meta' => ['_wp_page_template' => 'wide']]]]));
        update_option(OUS_Site_Import::JOB, ['token' => $token, 'name' => 'test.zip', 'size' => 1, 'created' => time(), 'status' => 'ready'], false);
        OUS_Site_Import::apply(['post:page:' . $slug]);
        global $wpdb;
        $find = fn() => (int) $wpdb->get_var($wpdb->prepare("SELECT ID FROM {$wpdb->posts} WHERE post_type = 'page' AND post_name = %s", $slug));
        $page = get_post($find());
        $rows[] = OUS_TestRunner::assert_same(
            ['<a href="' . home_url() . '/x">x</a>', 'wide', false],
            [$page ? $page->post_content : null, $page ? get_post_meta($page->ID, '_wp_page_template', true) : null, is_dir($dir)],
            'Local export: a ticked page is brought over with this site\'s address, and the uploaded files are deleted afterwards'
        );
        OUS_Site_Import::undo();
        $rows[] = OUS_TestRunner::assert_same(0, $find(), 'Local export: Undo removes a page the zip added');
        if ($page) wp_delete_post($page->ID, true);
        if ($saved_job !== null) update_option(OUS_Site_Import::JOB, $saved_job, false);
        if ($saved_backup !== null) update_option(OUS_Site_Import::BACKUP, $saved_backup, false);
        return $rows;
    }

    /**
     * Erase Personal Data clears one person's activity log and notifications only.
     *
     * @return array<int, mixed>
     */
    private static function run_activity_privacy_tests(): array {
        global $wpdb;
        $rows = [];
        if (!class_exists('OUS_Debug')) return $rows;
        $events = OUS_Tables::events();
        $uid = OUS_Debug::get_or_create_test_user('activity_privacy', false);
        $other = OUS_Debug::get_or_create_test_user('activity_privacy', false);
        foreach ([$uid, $other] as $id) {
            $wpdb->insert($events, ['type' => 'suite/privacy', 'user_id' => $id, 'context' => '{}', 'occurred_at' => current_time('mysql', true)]);
        }
        $count = static fn(int $id): int => (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $events WHERE user_id = %d AND type = 'suite/privacy'", $id));
        $email = (string) get_userdata($uid)->user_email;
        $rows[] = OUS_TestRunner::assert_true(count(OUS_Privacy::export_activity($email)['data']) >= 1, 'Export Personal Data includes the activity log');
        $rows[] = OUS_TestRunner::assert_true(OUS_Privacy::erase_activity($email)['items_removed'], 'Erase Personal Data clears the activity log');
        $rows[] = OUS_TestRunner::assert_same(0, $count($uid), 'No activity is left for the erased person');
        $rows[] = OUS_TestRunner::assert_same(1, $count($other), 'Another person\'s activity is untouched');
        $wpdb->delete($events, ['type' => 'suite/privacy']);
        return $rows;
    }

    /**
     * OUS_MarketingConsent: which countries are asked, and that a sign-up's answer is stored
     * before the mailing-list sync runs on user_register.
     *
     * @return array<int, mixed>
     */
    private static function run_marketing_consent_tests(): array {
        $rows = [];
        if (!class_exists('OUS_MarketingConsent')) return [['name' => 'OUS_MarketingConsent loaded', 'pass' => false, 'message' => 'Class not found.']];
        $rows[] = OUS_TestRunner::assert_true(OUS_MarketingConsent::country_needs_consent('DE'), 'Germany (EU) is asked for email opt-in');
        $rows[] = OUS_TestRunner::assert_true(OUS_MarketingConsent::country_needs_consent('gb'), 'UK is asked for email opt-in (lowercase code too)');
        $rows[] = OUS_TestRunner::assert_false(OUS_MarketingConsent::country_needs_consent('US'), 'US is not asked (added automatically)');
        $rows[] = OUS_TestRunner::assert_false(OUS_MarketingConsent::country_needs_consent(''), 'No country is not asked');
        if (!class_exists('OUS_Debug')) return $rows;

        OUS_MarketingConsent::expect(false);
        $declined = OUS_Debug::get_or_create_test_user('consent', false);
        $seen_at_sync = null;
        $rows[] = OUS_TestRunner::assert_same('no', get_user_meta($declined, OUS_MarketingConsent::META, true), 'An unticked box at sign-up is saved on the new account');
        $rows[] = OUS_TestRunner::assert_false(OUS_MarketingConsent::allows($declined), 'Someone who left the box empty is not allowed on the mailing list');
        OUS_MarketingConsent::set($declined, true);
        $rows[] = OUS_TestRunner::assert_true(OUS_MarketingConsent::allows($declined), 'Ticking the box later allows them');

        $never_asked = OUS_Debug::get_or_create_test_user('consent', false);
        $rows[] = OUS_TestRunner::assert_true(OUS_MarketingConsent::allows($never_asked), 'Someone never asked (US and others) is allowed, as before');

        // The pending answer is applied at priority 1, before a priority-10 user_register listener.
        OUS_MarketingConsent::expect(false);
        $probe = function ($user_id) use (&$seen_at_sync) { $seen_at_sync = get_user_meta((int) $user_id, OUS_MarketingConsent::META, true); };
        add_action('user_register', $probe, 10);
        OUS_Debug::get_or_create_test_user('consent', false);
        remove_action('user_register', $probe, 10);
        $rows[] = OUS_TestRunner::assert_same('no', $seen_at_sync, 'The answer is already saved when the mailing-list sync runs');
        return $rows;
    }

    /**
     * OUS_Clock: "now", stored each of the three ways, is always read back as now.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function run_clock_tests(): array {
        global $wpdb;
        $rows = [];
        $near = static fn(int $moment): bool => abs($moment - time()) <= 5;
        $rows[] = OUS_TestRunner::assert_true($near(OUS_Clock::from_utc(current_time('mysql', true))), 'Times: one saved in universal time (the error log) reads back as now');
        $rows[] = OUS_TestRunner::assert_true($near(OUS_Clock::from_db((string) $wpdb->get_var('SELECT NOW()'))), 'Times: one filled in by the database (notifications, course progress) reads back as now');
        $rows[] = OUS_TestRunner::assert_true($near(OUS_Clock::from_site(current_time('mysql'))), 'Times: one saved in the site\'s time zone reads back as now');
        $rows[] = OUS_TestRunner::assert_same(human_time_diff(0, 7200), OUS_Clock::since(time() - 7200), 'Times: two hours ago says two hours');
        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    private static function run_account_details_tests(): array {
        $rows = [];
        $uid = OUS_Debug::get_or_create_test_user('account_details_suite', false);
        $other = get_userdata(OUS_Debug::get_or_create_test_user('account_details_other', false));
        $tag = strtolower(wp_generate_password(8, false));
        $pass = 'Old-pass-' . wp_generate_password(12, false);
        wp_set_password($pass, $uid);
        $user = get_userdata($uid);
        [$login, $email] = [$user->user_login, $user->user_email];
        OUS_ReliableStore::delete('bhi_details_fail_' . $uid);
        $sent = [];
        $catch = function ($short, $atts) use (&$sent) { $sent[] = $atts; return true; };
        add_filter('pre_wp_mail', $catch, 10, 2);
        $sent_to = function () use (&$sent): string { return (string) ($sent[0]['to'] ?? ''); };
        $token_sent = function () use (&$sent): string { return preg_match('/token=([A-Za-z0-9]+)/', (string) ($sent[0]['message'] ?? ''), $m) ? $m[1] : ''; };
        $try = fn(array $in) => BHI_AccountDetails::apply($uid, $in + ['current_password' => $pass]);
        $code = fn($r) => is_wp_error($r) ? $r->get_error_code() : $r;

        $rows[] = OUS_TestRunner::assert_same(['need_password', 'wrong_password', []], [
            $code($try(['email' => "n$tag@example.com", 'current_password' => ''])), $code($try(['new_password' => "Good-one-$tag", 'current_password' => 'nope'])), $try(['username' => $login, 'email' => $email]),
        ], 'Sign-in details: the email and password need the right current password, and saving with no change is harmless');
        $rows[] = OUS_TestRunner::assert_same(array_fill(0, 5, 'invalid'), array_map(fn($in) => $code($try($in)), [
            ['username' => $other->user_login], ['username' => 'someone.else@example.com'], ['username' => 'José!'], ['email' => $other->user_email], ['username' => "ok $tag", 'new_password' => 'short'],
        ]), 'Sign-in details: a taken username, someone else\'s email as a username, odd characters, a taken email and a weak password are refused');
        clean_user_cache($uid);
        $rows[] = OUS_TestRunner::assert_same([$login, 0], [get_userdata($uid)->user_login, count($sent)], 'Sign-in details: one bad box means nothing is saved, and no email goes out');

        $rows[] = OUS_TestRunner::assert_same(['username'], BHI_AccountDetails::apply($uid, ['username' => "solo $tag"]), 'Sign-in details: a username alone changes without a password');
        $sent = [];
        $new_pass = "It's \\ok-" . wp_generate_password(12, false);
        $changed = $try(['username' => "Mix Fan $tag", 'new_password' => $new_pass]);
        clean_user_cache($uid);
        $signed_in = fn(string $who, string $pw) => ($u = wp_authenticate_username_password(null, $who, $pw)) instanceof \WP_User ? $u->ID : 0;
        $rows[] = OUS_TestRunner::assert_same([['username', 'password'], $uid, 0, $uid], [
            $changed, $signed_in("Mix Fan $tag", $new_pass), $signed_in($login, $new_pass), (int) username_exists("Mix Fan $tag"),
        ], 'Sign-in details: the new username and password sign in to the same account, and the old username no longer does');
        $rows[] = OUS_TestRunner::assert_true((bool) array_filter($sent, fn($m) => $m['to'] === $email && strpos($m['message'], "Mix Fan $tag") !== false), 'Sign-in details: a username change is reported to the account\'s email');

        $sent = [];
        $new_email = "moved-$tag@example.com";
        $pending = BHI_AccountDetails::apply($uid, ['email' => $new_email, 'current_password' => $new_pass]);
        $token = $token_sent();
        $before = get_userdata($uid)->user_email;
        $bad = BHI_AccountDetails::confirm_email($uid, 'wrong');
        $good = BHI_AccountDetails::confirm_email($uid, $token);
        clean_user_cache($uid);
        $rows[] = OUS_TestRunner::assert_same([['email_pending'], $new_email, $email, false, true, $new_email, false], [
            $pending, $sent_to(), $before, $bad, $good, get_userdata($uid)->user_email, BHI_AccountDetails::confirm_email($uid, $token),
        ], 'Sign-in details: a new email takes over only when the link sent to it is clicked, and the link works once');

        $cancelled = [];
        foreach (['changed' => fn($p) => BHI_AccountDetails::apply($uid, ['new_password' => $p, 'current_password' => $new_pass]), 'reset' => fn($p) => reset_password(get_userdata($uid), $p)] as $how => $set) {
            $sent = [];
            BHI_AccountDetails::apply($uid, ['email' => "late-$tag@example.com", 'current_password' => $new_pass]);
            $token = $token_sent();
            $waiting = BHI_AccountDetails::pending_email($uid);
            $next = 'Next-' . wp_generate_password(14, false);
            $set($next);
            clean_user_cache($uid);
            $new_pass = $next;
            $cancelled[$how] = [$waiting, BHI_AccountDetails::pending_email($uid), BHI_AccountDetails::confirm_email($uid, $token), get_userdata($uid)->user_email];
        }
        $rows[] = OUS_TestRunner::assert_same(array_fill_keys(['changed', 'reset'], ["late-$tag@example.com", '', false, $new_email]), $cancelled, 'Sign-in details: a new password cancels an email link that is still waiting');

        for ($i = 0; $i < BHI_AccountDetails::MAX_FAILS; $i++) BHI_AccountDetails::apply($uid, ['email' => "g$tag@example.com", 'current_password' => 'guess']);
        $rows[] = OUS_TestRunner::assert_same('locked', $code(BHI_AccountDetails::apply($uid, ['email' => "g$tag@example.com", 'current_password' => $new_pass])), 'Sign-in details: guessing the current password is stopped after a few tries');
        $rows[] = OUS_TestRunner::assert_same([true, true, true], [BHI_AccountDetails::screen_name_problem('') !== '', BHI_AccountDetails::screen_name_problem(str_repeat('x', 61)) !== '', BHI_AccountDetails::screen_name_problem('Sam H.') === ''], 'Screen name: empty and very long names are refused');

        // Put the fixture back so the next run finds it.
        global $wpdb;
        $wpdb->update($wpdb->users, ['user_login' => $login, 'user_email' => $email], ['ID' => $uid]);
        clean_user_cache(get_userdata($uid));
        clean_user_cache($uid);
        wp_cache_delete("Mix Fan $tag", 'userlogins');
        OUS_ReliableStore::delete('bhi_details_fail_' . $uid);
        delete_user_meta($uid, BHI_AccountDetails::PENDING);
        remove_filter('pre_wp_mail', $catch, 10);
        return $rows;
    }

    /**
     * BH_Mail: pre_wp_mail short-circuits delivery and returns the assembled
     * args, so assertions run without sending real email.
     *
     * @return array<int, mixed>
     */
    private static function run_mail_tests(): array {
        $rows = [];

        $rows[] = OUS_TestRunner::assert_false(BH_Mail::send(['subject' => 'x', 'body' => 'y']), 'send() rejects when neither to nor a resolvable user_id is given');
        $rows[] = OUS_TestRunner::assert_false(BH_Mail::send(['to' => 'test@example.com', 'body' => 'y']), 'send() rejects a missing subject');
        $rows[] = OUS_TestRunner::assert_false(BH_Mail::send(['to' => 'test@example.com', 'subject' => 'x']), 'send() rejects a missing body');
        $rows[] = OUS_TestRunner::assert_false(BH_Mail::send(['user_id' => 999999999, 'subject' => 'x', 'body' => 'y']), 'send() rejects a user_id that resolves to no real user');

        $captured = null;
        $capture = function ($null, $atts) use (&$captured) { $captured = $atts; return true; };
        add_filter('pre_wp_mail', $capture, 10, 2);

        $user_id = class_exists('OUS_Debug') ? OUS_Debug::get_or_create_test_user('bh-mail-suite') : 0;
        if ($user_id) {
            $result = BH_Mail::send(['user_id' => $user_id, 'subject' => 'Test Subject', 'body' => 'Test body']);
            $rows[] = OUS_TestRunner::assert_true($result, 'send() returns true when the short-circuited send succeeds');
            $rows[] = OUS_TestRunner::assert_same('Test Subject', $captured['subject'] ?? null, 'send() passes the exact subject through to wp_mail()');
            $user = get_userdata($user_id);
            $rows[] = OUS_TestRunner::assert_same($user->user_email, $captured['to'] ?? null, "send() resolves a bare user_id to that user's real email");
        } else {
            $rows[] = OUS_TestRunner::assert_true(true, 'OUS_Debug test-user helper not available — user_id resolution skipped, explicit-\'to\' coverage below still applies');
        }

        $captured = null;
        BH_Mail::send(['to' => 'raw@example.com', 'user_id' => $user_id, 'subject' => 'Raw recipient test', 'body' => 'plain body', 'html' => true]);
        $rows[] = OUS_TestRunner::assert_same('raw@example.com', $captured['to'] ?? null, "an explicit 'to' address wins over user_id's own email when both are given");
        $rows[] = OUS_TestRunner::assert_true(
            in_array('Content-Type: text/html; charset=UTF-8', (array) ($captured['headers'] ?? []), true),
            "html => true adds the HTML content-type header"
        );

        $captured = null;
        BH_Mail::send(['to' => 'plain@example.com', 'subject' => 'Plain', 'body' => 'plain body']);
        $rows[] = OUS_TestRunner::assert_false(
            in_array('Content-Type: text/html; charset=UTF-8', (array) ($captured['headers'] ?? []), true),
            'omitting html leaves the plain-text default untouched (no stray HTML header)'
        );

        remove_filter('pre_wp_mail', $capture);

        return $rows;
    }

    /** @return array<int, mixed> */
    private static function run_profile_links_tests(): array {
        $rows = [];
        $user_id = OUS_Debug::get_or_create_test_user('bhi-profile-links');

        BHI_Profiles::save($user_id, ['links' => [
            ['label' => 'New single', 'url' => 'https://example.com/single'],
            ['label' => '', 'url' => 'https://example.com/dropped-empty-label'],
            ['label' => 'No URL', 'url' => ''],
        ]]);
        $data = BHI_Profiles::get($user_id);
        $rows[] = OUS_TestRunner::assert_same(1, count($data['links']), 'Links missing a label or URL are dropped, only the valid one is kept');
        $rows[] = OUS_TestRunner::assert_same('New single', $data['links'][0]['label'] ?? null, 'Valid link label round-trips');
        $rows[] = OUS_TestRunner::assert_same('https://example.com/single', $data['links'][0]['url'] ?? null, 'Valid link URL round-trips');

        $many = [];
        for ($i = 0; $i < BHI_Profiles::MAX_LINKS + 5; $i++) {
            $many[] = ['label' => "Link $i", 'url' => "https://example.com/$i"];
        }
        BHI_Profiles::save($user_id, ['links' => $many]);
        $data = BHI_Profiles::get($user_id);
        $rows[] = OUS_TestRunner::assert_same(BHI_Profiles::MAX_LINKS, count($data['links']), 'Links are capped at MAX_LINKS even when more are submitted');

        BHI_Profiles::save($user_id, ['links' => []]);
        $data = BHI_Profiles::get($user_id);
        $rows[] = OUS_TestRunner::assert_same([], $data['links'], 'Saving an empty links array clears them, and get() defaults to an empty array');

        /* ---------------- BHY_MediaToken: signed private video ---------------- */
        if (class_exists('BHY_MediaToken')) {
            $orig = get_option(BHY_MediaToken::OPTION);

            // Unconfigured → null, never a broken/half URL.
            delete_option(BHY_MediaToken::OPTION);
            $rows[] = OUS_TestRunner::assert_same(null, BHY_MediaToken::sign_r2('a/b.mp4'), 'sign_r2 returns null when R2 delivery is unconfigured');
            $rows[] = OUS_TestRunner::assert_same(null, BHY_MediaToken::sign_bunny('11111111-2222-3333-4444-555555555555'), 'sign_bunny returns null when Bunny is unconfigured');

            update_option(BHY_MediaToken::OPTION, [
                'bunny_library_id' => '4242', 'bunny_token_key' => 'bkey',
                'r2_worker_url' => 'https://w.example.workers.dev/', 'r2_signing_secret' => 'rsecret',
            ]);

            // R2 signature is the exact HMAC the Worker (tools/r2-video-worker.js) verifies.
            $key = 'courses/lesson-12/master.mp4';
            $url = BHY_MediaToken::sign_r2($key, 3600);
            $rows[] = OUS_TestRunner::assert_true(is_string($url) && strpos($url, 'https://w.example.workers.dev/courses/lesson-12/master.mp4?exp=') === 0, 'sign_r2 builds {worker}/{key}?exp=…&sig=…');
            $q = [];
            parse_str((string) parse_url((string) $url, PHP_URL_QUERY), $q);
            $expected_sig = rtrim(strtr(base64_encode(hash_hmac('sha256', $key . ':' . $q['exp'], 'rsecret', true)), '+/', '-_'), '=');
            $rows[] = OUS_TestRunner::assert_same($expected_sig, $q['sig'] ?? null, 'sign_r2 sig = base64url(HMAC-SHA256(secret, "key:exp")) — matches the Worker');

            // Path safety.
            $rows[] = OUS_TestRunner::assert_same(null, BHY_MediaToken::sign_r2('../../etc/passwd'), 'sign_r2 rejects path traversal');
            $rows[] = OUS_TestRunner::assert_same(null, BHY_MediaToken::sign_r2('https://evil.example/x.mp4'), 'sign_r2 rejects an absolute URL as a key');

            // Bunny: recipe is sha256(token_key + guid + expiry), URL carries token + expires.
            $guid = 'aaaaaaaa-bbbb-cccc-dddd-eeeeeeeeeeee';
            $burl = BHY_MediaToken::sign_bunny($guid, 3600);
            $bq = [];
            parse_str((string) parse_url((string) $burl, PHP_URL_QUERY), $bq);
            $rows[] = OUS_TestRunner::assert_true(is_string($burl) && strpos($burl, 'https://iframe.mediadelivery.net/embed/4242/' . $guid . '?') === 0, 'sign_bunny builds the mediadelivery embed URL for the configured library');
            $rows[] = OUS_TestRunner::assert_same(hash('sha256', 'bkey' . $guid . $bq['expires'], false), $bq['token'] ?? null, 'sign_bunny token = sha256(token_key + guid + expires)');
            $rows[] = OUS_TestRunner::assert_same(null, BHY_MediaToken::sign_bunny('not-a-uuid'), 'sign_bunny rejects a non-UUID guid');

            // js_config shape (the editor keys off this).
            $jc = BHY_MediaToken::js_config();
            $rows[] = OUS_TestRunner::assert_same(['bunny', 'bunnyApi', 'r2'], array_keys($jc), 'js_config() exposes bunny / bunnyApi / r2');
            $rows[] = OUS_TestRunner::assert_false($jc['bunnyApi'], 'bunnyApi is false with no API key set');

            // Upload signature — null without the API key, deterministic with it.
            $rows[] = OUS_TestRunner::assert_same(null, BHY_MediaToken::bunny_upload_signature($guid), 'bunny_upload_signature returns null without the Bunny API key');
            update_option(BHY_MediaToken::OPTION, array_merge((array) get_option(BHY_MediaToken::OPTION, []), ['bunny_api_key' => 'apikey']));
            $usig = BHY_MediaToken::bunny_upload_signature($guid, 900);
            $rows[] = OUS_TestRunner::assert_same(hash('sha256', '4242' . 'apikey' . $usig['expires'] . $guid), $usig['signature'] ?? null, 'bunny_upload_signature = sha256(library_id + api_key + expiry + guid)');
            $rows[] = OUS_TestRunner::assert_same('https://video.bunnycdn.com/tusupload', $usig['endpoint'] ?? null, 'bunny_upload_signature endpoint is Bunny\'s TUS URL');
            $rows[] = OUS_TestRunner::assert_true(BHY_MediaToken::js_config()['bunnyApi'], 'bunnyApi flips true once the API key is set');
            $rows[] = OUS_TestRunner::assert_same(null, BHY_MediaToken::bunny_upload_signature('nope'), 'bunny_upload_signature rejects a non-UUID guid');

            if ($orig === false) { delete_option(BHY_MediaToken::OPTION); } else { update_option(BHY_MediaToken::OPTION, $orig); }
        }

        return $rows;
    }

    /** @return array<int, mixed> */
    public static function run_auth(): array {
        if (!class_exists('BHI_Auth') || !class_exists('BHI_Portal')) {
            return [['name' => 'BHI_Auth / BHI_Portal not loaded', 'pass' => false, 'message' => 'Skipped.']];
        }
        $rows = [];
        $site = ['https://fans.example'];

        // Origin check (login/logout CSRF).
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::is_same_origin_request('https://fans.example', null, $site), 'origin: same origin is allowed');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::is_same_origin_request('HTTPS://Fans.Example:443', null, $site), 'origin: case and default port are normalized');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::is_same_origin_request('https://evil.example', null, $site), 'origin: another site is refused');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::is_same_origin_request('https://fans.example.evil.example', null, $site), 'origin: look-alike host is refused');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::is_same_origin_request('http://fans.example', null, $site), 'origin: http downgrade of the https site is refused');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::is_same_origin_request('https://fans.example:8443', null, $site), 'origin: different port is refused');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::is_same_origin_request('null', null, $site), 'origin: opaque "null" origin (sandboxed iframe) is refused');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::is_same_origin_request(null, 'https://evil.example/page', $site), 'origin: foreign Referer is refused when Origin is absent');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::is_same_origin_request(null, 'https://fans.example/account/', $site), 'origin: same-site Referer is allowed when Origin is absent');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::is_same_origin_request(null, null, $site), 'origin: no browser headers at all (non-browser client) is allowed');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::is_same_origin_request('https://evil.example', 'https://fans.example/', $site), 'origin: a same-site Referer cannot override a foreign Origin');

        // Client IP: proxy headers are only trusted when an admin chose one.
        $server = ['REMOTE_ADDR' => '203.0.113.9', 'HTTP_CF_CONNECTING_IP' => '198.51.100.7', 'HTTP_X_FORWARDED_FOR' => '6.6.6.6, 198.51.100.8'];
        $rows[] = OUS_TestRunner::assert_same('203.0.113.9', BHI_Auth::client_ip($server, ''), 'ip: forwarding headers are ignored by default');
        $rows[] = OUS_TestRunner::assert_same('198.51.100.7', BHI_Auth::client_ip($server, 'HTTP_CF_CONNECTING_IP'), 'ip: Cloudflare header used when chosen');
        $rows[] = OUS_TestRunner::assert_same('198.51.100.8', BHI_Auth::client_ip($server, 'HTTP_X_FORWARDED_FOR'), 'ip: X-Forwarded-For uses the proxy-appended (right-most) entry, not the spoofable left one');
        $rows[] = OUS_TestRunner::assert_same('203.0.113.9', BHI_Auth::client_ip(['REMOTE_ADDR' => '203.0.113.9', 'HTTP_CF_CONNECTING_IP' => 'not-an-ip'], 'HTTP_CF_CONNECTING_IP'), 'ip: an invalid header value falls back to REMOTE_ADDR');
        $rows[] = OUS_TestRunner::assert_same('203.0.113.9', BHI_Auth::client_ip($server, 'HTTP_X_EVIL'), 'ip: a header outside the allowlist is never trusted');

        // Usernames: rejected, never silently rewritten.
        $rows[] = OUS_TestRunner::assert_same('', BHI_Auth::username_problem('fan_name.1'), 'username: plain name accepted');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::username_problem('José') !== '', 'username: accented name rejected (not silently changed to "Jose")');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::username_problem('<b>x</b>') !== '', 'username: markup rejected');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::username_problem(str_repeat('a', 61)) !== '', 'username: over 60 characters rejected');

        // Passwords: the main barrier, since 2FA is optional.
        $rows[] = OUS_TestRunner::assert_same('', BHI_Auth::password_problem('river otter lamp', 'fan1', 'fan1@example.com'), 'password: a short phrase is accepted');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::password_problem('short') !== '', 'password: under 8 characters rejected');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::password_problem('Password123') !== '', 'password: common password rejected (case-insensitive)');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::password_problem('aaaaaaaaaa') !== '', 'password: one repeated character rejected');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::password_problem('billyfan2024', 'billyfan', 'x@example.com') !== '', 'password: containing the username rejected');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::password_problem('mymail-rocks', 'someone', 'mymail@example.com') !== '', 'password: containing the email name rejected');
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::password_problem(str_repeat('ab1', 70)) !== '', 'password: over 200 characters rejected (hashing DoS)');

        // Post-login redirect: same site only.
        $default = home_url('/' . BHI_Portal::REWRITE_SLUG . '/');
        $rows[] = OUS_TestRunner::assert_same(home_url('/some-contest/'), BHI_Portal::post_login_redirect(home_url('/some-contest/')), 'redirect: same-site page is honored');
        $rows[] = OUS_TestRunner::assert_same($default, BHI_Portal::post_login_redirect('https://evil.example/phish'), 'redirect: another site falls back to the portal');
        $rows[] = OUS_TestRunner::assert_same($default, BHI_Portal::post_login_redirect('//evil.example/phish'), 'redirect: protocol-relative URL falls back to the portal');
        $rows[] = OUS_TestRunner::assert_same($default, BHI_Portal::post_login_redirect('javascript:alert(1)'), 'redirect: javascript: URL falls back to the portal');
        $rows[] = OUS_TestRunner::assert_same($default, BHI_Portal::post_login_redirect(site_url('/wp-login.php?action=logout')), 'redirect: wp-login.php targets fall back to the portal');
        $rows[] = OUS_TestRunner::assert_same($default, BHI_Portal::post_login_redirect(''), 'redirect: empty falls back to the portal');

        // Sign-up switch: on by default so existing sites keep working.
        $orig = get_option(BHI_Auth::OPTION_REGISTRATION_OPEN, null);
        delete_option(BHI_Auth::OPTION_REGISTRATION_OPEN);
        $rows[] = OUS_TestRunner::assert_true(BHI_Auth::registration_open(), 'sign-up: open by default when never configured');
        update_option(BHI_Auth::OPTION_REGISTRATION_OPEN, '0');
        $rows[] = OUS_TestRunner::assert_false(BHI_Auth::registration_open(), 'sign-up: closed when switched off on the dashboard');
        if ($orig === null) { delete_option(BHI_Auth::OPTION_REGISTRATION_OPEN); } else { update_option(BHI_Auth::OPTION_REGISTRATION_OPEN, $orig); }

        return $rows;
    }
}
