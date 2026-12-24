<?php
if (!defined('ABSPATH')) exit;

/** BHT_Replies — a flat, append-only thread per ticket. The opening message (BHT_Tickets::create()) is reply #1. */
class BHT_Replies {
    private static function table(): string {
        return BHT_Tables::replies();
    }

    /** @return int|\WP_Error */
    public static function add(int $ticket_id, int $user_id, string $body, bool $is_staff = false, bool $notify = true) {
        global $wpdb;
        $body = wp_kses_post($body);
        if (trim(wp_strip_all_tags($body)) === '') return new WP_Error('empty', BHT_Words::get('admin.replies.reply_needs_body'));

        $wpdb->insert(self::table(), [
            'ticket_id' => $ticket_id,
            'user_id' => $user_id,
            'is_staff' => $is_staff ? 1 : 0,
            'body' => $body,
            'created_at' => current_time('mysql'),
        ]);
        $reply_id = (int) $wpdb->insert_id;
        if (!$reply_id) return new WP_Error('db_error', BHT_Words::get('admin.replies.could_not_save_reply'));

        if (class_exists('BHT_Tickets')) BHT_Tickets::touch($ticket_id);

        if (class_exists('BH_Event')) {
            BH_Event::emit('bht/reply_added', [
                'user_id' => $user_id, 'subject_type' => 'bht_ticket', 'subject_id' => $ticket_id,
                'payload' => ['is_staff' => $is_staff],
            ]);
        }

        if ($notify) self::notify($ticket_id, $user_id, $body, $is_staff);

        return $reply_id;
    }

    /** @return array<int, array<string, mixed>> */
    public static function for_ticket(int $ticket_id): array {
        global $wpdb;
        return $wpdb->get_results($wpdb->prepare(
            'SELECT * FROM ' . self::table() . ' WHERE ticket_id = %d ORDER BY created_at ASC, id ASC', $ticket_id
        ), ARRAY_A);
    }

    /** Our answer goes to the customer; the customer's goes to the support address and the people who handle tickets. */
    private static function notify(int $ticket_id, int $actor_id, string $body, bool $is_staff): void {
        if (!class_exists('OUS_Notifications') || !class_exists('BHT_Tickets')) return;
        $ticket = BHT_Tickets::get($ticket_id);
        if (!$ticket) return;

        if ($is_staff) {
            if ((int) $ticket['user_id'] === $actor_id) return;
            $url = home_url('/account/?panel=tickets&ticket_id=' . $ticket_id);
            OUS_Notifications::notify(
                (int) $ticket['user_id'], 'ticket_reply',
                BHT_Words::get('admin.replies.new_reply_ticket') . ' ' . $ticket['subject'],
                wpautop($body), $url, BHT_Words::get('admin.replies.bh_tickets'), false
            );
            BHT_Mailer::to_customer((int) $ticket['user_id'], (string) $ticket['subject'], $body, $url);
            return;
        }

        $person = get_userdata($actor_id);
        $title = BHT_Words::get('admin.replies.new_reply_assigned_ticket') . ' ' . $ticket['subject'];
        $emailed = $person && BHT_Mailer::to_team($title, $person->display_name, $person->user_email, $body, $ticket_id);
        BHT_Mailer::notify_staff($actor_id, 'ticket_reply', $title, $body, admin_url('admin.php?page=bh-tickets&ticket_id=' . $ticket_id), !$emailed);
    }
}
