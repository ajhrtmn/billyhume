<?php
if (!defined('ABSPATH')) exit;

/**
 * Hooks WordPress's Export/Erase Personal Data tools for support tickets. Erasing deletes the
 * person's own tickets with the whole conversation, including staff replies in it.
 */
class BHT_Privacy {
    public static function init(): void {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'register_eraser']);
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public static function register_exporter($exporters): array {
        $exporters['bh-tickets'] = [
            'exporter_friendly_name' => BHT_Words::get('admin.privacy.support_messages'),
            'callback' => [self::class, 'export'],
        ];
        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public static function register_eraser($erasers): array {
        $erasers['bh-tickets'] = [
            'eraser_friendly_name' => BHT_Words::get('admin.privacy.support_messages'),
            'callback' => [self::class, 'erase'],
        ];
        return $erasers;
    }

    /** @return array{data: array<int, mixed>, done: bool} */
    public static function export(string $email, int $page = 1): array {
        $user = get_user_by('email', $email);
        if (!$user) return ['data' => [], 'done' => true];

        $data = [];
        foreach (BHT_Tickets::for_user($user->ID) as $ticket) {
            $props = [
                ['name' => 'subject', 'value' => (string) $ticket['subject']],
                ['name' => 'category', 'value' => (string) $ticket['category']],
                ['name' => 'created_at', 'value' => (string) $ticket['created_at']],
            ];
            foreach (BHT_Replies::for_ticket((int) $ticket['id']) as $reply) {
                $props[] = ['name' => $reply['is_staff'] ? 'staff_reply' : 'message', 'value' => (string) $reply['body']];
            }
            $data[] = [
                'group_id' => 'bh-tickets',
                'group_label' => BHT_Words::get('admin.privacy.support_messages'),
                'item_id' => 'ticket-' . $ticket['id'],
                'data' => $props,
            ];
        }
        return ['data' => $data, 'done' => true];
    }

    /** @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool} */
    public static function erase(string $email, int $page = 1): array {
        global $wpdb;
        $result = ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];
        $user = get_user_by('email', $email);
        if (!$user) return $result;

        foreach (BHT_Tickets::for_user($user->ID) as $ticket) {
            $id = (int) $ticket['id'];
            // WHY replies first: if it fails, the ticket stays findable and the erase can be run again.
            if ($wpdb->delete(BHT_Tables::replies(), ['ticket_id' => $id]) === false
                || $wpdb->delete(BHT_Tables::tickets(), ['id' => $id]) === false) {
                $result['items_retained'] = true;
                $result['messages'][] = BHT_Words::get('admin.privacy.not_all_removed');
                break;
            }
            $result['items_removed'] = true;
        }
        return $result;
    }
}
