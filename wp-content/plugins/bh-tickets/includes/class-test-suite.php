<?php
if (!defined('ABSPATH')) exit;

/** OUS_TestRunner suite, registered via bhcore_test_suites. */
class BHT_TestSuite {
    public static function init(): void {
        add_filter('bhcore_test_suites', [self::class, 'register']);
    }

    /**
     * @param array<string, mixed> $suites
     * @return array<string, mixed>
     */
    public static function register(array $suites): array {
        $suites['bh-tickets'] = ['label' => 'BH Tickets', 'callback' => [self::class, 'run_tests']];
        return $suites;
    }

    /**
     * Who is emailed, and what the email says. Mail is caught here, never sent.
     *
     * @return array<int, array<string, mixed>>
     */
    private static function run_email_tests(int $requester, int $staff): array {
        global $wpdb;
        $rows = [];
        $sent = [];
        $catch = function ($short, $atts) use (&$sent) { $sent[] = $atts; return true; };
        /** @return array<string, mixed> */
        $first = function () use (&$sent): array { return $sent[0] ?? []; };
        add_filter('pre_wp_mail', $catch, 10, 2);
        delete_user_meta($requester, 'bhcore_notifications_email_optout');
        $to = OUS_SupportBox::address();
        $customer = get_userdata($requester);
        $has = fn(array $m, string $text): bool => strpos((string) ($m['message'] ?? ''), $text) !== false;
        $replies_to = fn(array $m, string $email): bool => strpos(implode("\n", (array) ($m['headers'] ?? [])), '<' . $email . '>') !== false;

        $id = (int) BHT_Tickets::create($requester, 'Suite: email', "It won't play\n\nHelp");
        $m = $first();
        $rows[] = OUS_TestRunner::assert_same([1, $to, true, true, true], [count($sent), $m['to'] ?? '', $has($m, "It won't play\n\nHelp"), $has($m, 'ticket_id=' . $id), $replies_to($m, $customer->user_email)], 'A new ticket sends one email to the support address, with the whole message; replying to it writes to the customer');

        $sent = [];
        BHT_Replies::add($id, $requester, 'Still broken', false);
        $rows[] = OUS_TestRunner::assert_same([1, $to, true], [count($sent), $first()['to'] ?? '', $has($first(), 'Still broken')], 'A customer\'s reply is emailed to the support address even when nobody is assigned');

        $sent = [];
        BHT_Replies::add($id, $staff, "You're all set.\n\nThanks", true);
        $m = $first();
        $rows[] = OUS_TestRunner::assert_same([1, $customer->user_email, true, true], [count($sent), $m['to'] ?? '', $has($m, "You're all set.\n\nThanks"), $replies_to($m, $to)], 'Our answer reaches the customer in full, and replying to it reaches support');

        $sent = [];
        update_user_meta($requester, 'bhcore_notifications_email_optout', 1);
        BHT_Replies::add($id, $staff, 'Quiet', true);
        delete_user_meta($requester, 'bhcore_notifications_email_optout');
        $rows[] = OUS_TestRunner::assert_same(0, count($sent), 'A customer who turned emails off is not emailed');
        $rows[] = OUS_TestRunner::assert_same("Tom & \"Jo\"\nHi", BHT_Mailer::plain(nl2br(esc_html("Tom & \"Jo\"\nHi"))), 'Messages read normally in an email, without web codes');

        remove_filter('pre_wp_mail', $catch, 10);
        $wpdb->delete(BHT_Tables::replies(), ['ticket_id' => $id]);
        $wpdb->delete(BHT_Tables::tickets(), ['id' => $id]);
        $wpdb->delete(OUS_Tables::notifications(), ['user_id' => $requester, 'type' => 'ticket_reply']);
        return $rows;
    }

    /** @return array<int, array<string, mixed>> */
    public static function run_tests(): array {
        if (!class_exists('OUS_Debug') || !class_exists('OUS_TestRunner')) {
            return [['name' => 'OUS_Debug/OUS_TestRunner not loaded', 'pass' => false, 'message' => 'Skipped.']];
        }
        global $wpdb;
        $rows = [];

        $requester = OUS_Debug::get_or_create_test_user('bht_suite_requester', false);
        $staff = OUS_Debug::get_or_create_test_user('bht_suite_staff', false);

        $ticket_id = BHT_Tickets::create($requester, 'Suite: cannot access course', 'Opening message.', 'account', 'high');
        $rows[] = OUS_TestRunner::assert_true(is_int($ticket_id) && $ticket_id > 0, 'create() returns a new ticket id');

        $ticket = BHT_Tickets::get($ticket_id);
        $rows[] = OUS_TestRunner::assert_same('open', $ticket['status'] ?? null, 'A new ticket starts as open');
        $rows[] = OUS_TestRunner::assert_same('high', $ticket['priority'] ?? null, 'Priority is stored as given');

        $replies = BHT_Replies::for_ticket($ticket_id);
        $rows[] = OUS_TestRunner::assert_same(1, count($replies), 'The opening message is stored as the first reply');
        $rows[] = OUS_TestRunner::assert_same(0, (int) ($replies[0]['is_staff'] ?? 1), 'The opening message is not a staff reply');

        $reply_id = BHT_Replies::add($ticket_id, $staff, 'We are looking into it.', true);
        $rows[] = OUS_TestRunner::assert_true(is_int($reply_id) && $reply_id > 0, 'A staff reply is saved');

        $after_reply = BHT_Tickets::get($ticket_id);
        $rows[] = OUS_TestRunner::assert_true($after_reply['updated_at'] >= $ticket['updated_at'], 'A new reply bumps updated_at');

        $set = BHT_Tickets::set_status($ticket_id, 'resolved');
        $rows[] = OUS_TestRunner::assert_true($set, 'set_status() to a valid status succeeds');
        $rows[] = OUS_TestRunner::assert_same('resolved', BHT_Tickets::get($ticket_id)['status'], 'Status actually persisted');

        $bad_status = BHT_Tickets::set_status($ticket_id, 'not_a_real_status');
        $rows[] = OUS_TestRunner::assert_true($bad_status === false, 'set_status() rejects an unknown status');

        $assigned = BHT_Tickets::assign($ticket_id, $staff);
        $rows[] = OUS_TestRunner::assert_true($assigned, 'assign() succeeds');
        $rows[] = OUS_TestRunner::assert_same($staff, (int) BHT_Tickets::get($ticket_id)['assigned_to'], 'Assignment persisted');

        $for_user = BHT_Tickets::for_user($requester);
        $rows[] = OUS_TestRunner::assert_true(in_array($ticket_id, array_column($for_user, 'id'), true), 'for_user() includes the requester\'s own ticket');

        if (class_exists('BHCRM_Links')) {
            $links = BHCRM_Links::for_from('ticket', $ticket_id);
            $rows[] = OUS_TestRunner::assert_true(count($links) > 0, 'A ticket links to its requester via BHCRM_Links when bh-crm is active');
        }

        $rows = array_merge($rows, self::run_email_tests($requester, $staff));

        // Export/Erase Personal Data: only the requester's tickets, with their replies.
        $other = OUS_Debug::get_or_create_test_user('bht_suite_other', false);
        $other_ticket = BHT_Tickets::create($other, 'Suite: someone else', 'Keep me.');
        $email = (string) get_userdata($requester)->user_email;
        $rows[] = OUS_TestRunner::assert_same(1, count(BHT_Privacy::export($email)['data']), 'Export Personal Data includes the person\'s ticket');
        $rows[] = OUS_TestRunner::assert_true(BHT_Privacy::erase($email)['items_removed'], 'Erase Personal Data reports the ticket as removed');
        $rows[] = OUS_TestRunner::assert_same(null, BHT_Tickets::get($ticket_id), 'The erased ticket is gone');
        $rows[] = OUS_TestRunner::assert_same(0, count(BHT_Replies::for_ticket($ticket_id)), 'Its messages are gone too');
        $rows[] = OUS_TestRunner::assert_same(1, count(BHT_Replies::for_ticket((int) $other_ticket)), 'Another person\'s ticket is untouched');
        $wpdb->delete(BHT_Tables::replies(), ['ticket_id' => $other_ticket]);
        $wpdb->delete(BHT_Tables::tickets(), ['id' => $other_ticket]);

        // Cleanup.
        $wpdb->delete(BHT_Tables::replies(), ['ticket_id' => $ticket_id]);
        $wpdb->delete(BHT_Tables::tickets(), ['id' => $ticket_id]);

        return $rows;
    }
}
