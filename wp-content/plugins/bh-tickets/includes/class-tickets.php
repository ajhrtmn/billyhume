<?php
if (!defined('ABSPATH')) exit;

/**
 * Ticket CRUD; also this plugin's OUS_Integration built-in default.
 * Every ticket belongs to a wp_user; linked to the requester via BHCRM_Links when bh-crm is active.
 */
class BHT_Tickets {
    const STATUSES = ['open' => 'Open', 'pending' => 'Pending', 'resolved' => 'Resolved', 'closed' => 'Closed'];
    const PRIORITIES = ['low' => 'Low', 'normal' => 'Normal', 'high' => 'High'];

    private static function table(): string {
        return BHT_Tables::tickets();
    }

    /** @return int|\WP_Error */
    public static function create(int $user_id, string $subject, string $body, string $category = '', string $priority = 'normal') {
        global $wpdb;
        $subject = sanitize_text_field($subject);
        if (!$user_id || $subject === '') return new WP_Error('invalid', BHT_Words::get('admin.tickets.ticket_needs_real_account_subject'));

        $priority = isset(self::PRIORITIES[$priority]) ? $priority : 'normal';

        $wpdb->insert(self::table(), [
            'user_id' => $user_id,
            'subject' => $subject,
            'category' => sanitize_text_field($category),
            'priority' => $priority,
            'status' => 'open',
            'created_at' => current_time('mysql'),
            'updated_at' => current_time('mysql'),
        ]);
        $ticket_id = (int) $wpdb->insert_id;
        if (!$ticket_id) return new WP_Error('db_error', BHT_Words::get('admin.tickets.could_not_create_ticket'));

        // The opening message is the first reply; there is no separate body field.
        if (class_exists('BHT_Replies')) {
            BHT_Replies::add($ticket_id, $user_id, $body, false, false);
        }

        if (class_exists('BHCRM_Links')) {
            BHCRM_Links::link('ticket', $ticket_id, 'person', $user_id, 'requester');
        }

        if (class_exists('BH_Event')) {
            BH_Event::emit('bht/ticket_created', [
                'user_id' => $user_id, 'subject_type' => 'bht_ticket', 'subject_id' => $ticket_id,
                'payload' => ['subject' => $subject, 'category' => $category, 'priority' => $priority],
            ]);
        }

        self::notify_staff_new_ticket($ticket_id, $user_id, $subject, wp_kses_post($body));

        return $ticket_id;
    }

    // One email to the support address, whoever wrote (an administrator's own test included), and an on-site
    // notice for the other people who handle tickets.
    private static function notify_staff_new_ticket(int $ticket_id, int $creator_id, string $subject, string $body): void {
        $person = get_userdata($creator_id);
        $title = BHT_Words::get('admin.tickets.new_support_ticket') . ' ' . $subject;
        $emailed = $person && BHT_Mailer::to_team($title, $person->display_name, $person->user_email, $body, $ticket_id);
        BHT_Mailer::notify_staff($creator_id, 'ticket_created', $title, $body, admin_url('admin.php?page=bh-tickets&ticket_id=' . $ticket_id), !$emailed);
    }

    /**
     * WHY: $wpdb returns ids as strings; cast here so strict id comparisons match.
     *
     * @param array<string, mixed> $row
     * @return array<string, mixed>
     */
    private static function normalise(array $row): array {
        foreach (['id', 'user_id', 'assigned_to', 'ticket_id'] as $col) {
            if (isset($row[$col])) $row[$col] = (int) $row[$col];
        }
        return $row;
    }

    /** @return array<string, mixed>|null */
    public static function get(int $ticket_id): ?array {
        global $wpdb;
        $row = $wpdb->get_row($wpdb->prepare('SELECT * FROM ' . self::table() . ' WHERE id = %d', $ticket_id), ARRAY_A);
        return is_array($row) ? self::normalise($row) : null;
    }

    /**
     * Every ticket a given user opened, newest first.
     * @return array<int, array<string, mixed>>
     */
    public static function for_user(int $user_id): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE user_id = %d ORDER BY updated_at DESC', $user_id
        ), ARRAY_A);
        return array_map([self::class, 'normalise'], is_array($rows) ? $rows : []);
    }

    /**
     * The staff-facing list — optionally filtered by status.
     * @return array<int, array<string, mixed>>
     */
    public static function all(string $status = ''): array {
        global $wpdb;
        if ($status && isset(self::STATUSES[$status])) {
            $rows = $wpdb->get_results($wpdb->prepare(
                'SELECT * FROM ' . self::table() . ' WHERE status = %s ORDER BY updated_at DESC', $status
            ), ARRAY_A);
            return array_map([self::class, 'normalise'], is_array($rows) ? $rows : []);
        }
        $rows = $wpdb->get_results('SELECT * FROM ' . self::table() . ' ORDER BY updated_at DESC', ARRAY_A);
        return array_map([self::class, 'normalise'], is_array($rows) ? $rows : []);
    }

    public static function set_status(int $ticket_id, string $status): bool {
        global $wpdb;
        if (!isset(self::STATUSES[$status])) return false;
        $ticket = self::get($ticket_id);
        if (!$ticket) return false;

        $wpdb->update(self::table(), ['status' => $status, 'updated_at' => current_time('mysql')], ['id' => $ticket_id]);

        if (class_exists('BH_Event')) {
            BH_Event::emit('bht/status_changed', [
                'user_id' => (int) $ticket['user_id'], 'subject_type' => 'bht_ticket', 'subject_id' => $ticket_id,
                'payload' => ['status' => $status],
            ]);
        }
        return true;
    }

    public static function assign(int $ticket_id, int $staff_user_id): bool {
        global $wpdb;
        return $wpdb->update(self::table(), [
            'assigned_to' => $staff_user_id, 'updated_at' => current_time('mysql'),
        ], ['id' => $ticket_id]) !== false;
    }

    public static function touch(int $ticket_id): void {
        global $wpdb;
        $wpdb->update(self::table(), ['updated_at' => current_time('mysql')], ['id' => $ticket_id]);
    }

    /**
     * bh_crm_activity_summary section for bh-crm's person view.
     * @param array<int, array<string, mixed>> $sections
     * @return array<int, array<string, mixed>>
     */
    public static function register_crm_activity(array $sections, int $user_id): array {
        $tickets = self::for_user($user_id);
        if (!$tickets) return $sections;
        $open = count(array_filter($tickets, fn($t) => in_array($t['status'], ['open', 'pending'], true)));
        $sections[] = [
            'plugin' => BHT_Words::get('admin.replies.bh_tickets'),
            'summary' => count($tickets) . ' ticket' . (count($tickets) === 1 ? '' : 's') . ($open ? ", $open open" : ''),
            'render' => function () use ($tickets) {
                echo ('<table class="widefat striped"><thead><tr><th>' . BHT_Words::get('admin.admin.subject') . '</th><th>' . BHT_Words::get('admin.admin.status') . '</th><th>' . BHT_Words::get('admin.admin.updated') . '</th></tr></thead><tbody>');
                foreach ($tickets as $t) {
                    $url = admin_url('admin.php?page=bh-tickets&ticket_id=' . (int) $t['id']);
                    echo '<tr><td><a href="' . esc_url($url) . '">' . esc_html($t['subject']) . '</a></td>'
                       . '<td>' . esc_html(self::STATUSES[$t['status']] ?? $t['status']) . '</td>'
                       . '<td>' . esc_html($t['updated_at']) . '</td></tr>';
                }
                echo '</tbody></table>';
            },
        ];
        return $sections;
    }
}
