<?php
if (!defined('ABSPATH')) exit;

/**
 * Hooks WordPress's Export/Erase Personal Data tools for contest votes. Erasing blanks the
 * internet address and device ID but keeps the vote itself.
 */
class BH_Privacy {
    public static function init(): void {
        add_filter('wp_privacy_personal_data_exporters', [self::class, 'register_exporter']);
        add_filter('wp_privacy_personal_data_erasers', [self::class, 'register_eraser']);
    }

    /**
     * @param array<string, mixed> $exporters
     * @return array<string, mixed>
     */
    public static function register_exporter($exporters): array {
        $exporters['bh-contest-votes'] = [
            'exporter_friendly_name' => BHCON_Words::get('admin.privacy.contest_votes'),
            'callback' => [self::class, 'export'],
        ];
        return $exporters;
    }

    /**
     * @param array<string, mixed> $erasers
     * @return array<string, mixed>
     */
    public static function register_eraser($erasers): array {
        $erasers['bh-contest-votes'] = [
            'eraser_friendly_name' => BHCON_Words::get('admin.privacy.contest_votes'),
            'callback' => [self::class, 'erase'],
        ];
        return $erasers;
    }

    /** @return array{data: array<int, mixed>, done: bool} */
    public static function export(string $email, int $page = 1): array {
        global $wpdb;
        $user = get_user_by('email', $email);
        if (!$user) return ['data' => [], 'done' => true];

        $data = [];
        $rows = $wpdb->get_results($wpdb->prepare(
            'SELECT id, contest_id, submission_id, ip_address, voter_fp, created_at FROM ' . BHCON_Tables::votes() . ' WHERE user_id = %d', $user->ID
        ), ARRAY_A);
        foreach ($rows as $row) {
            $data[] = [
                'group_id' => 'bh-contest-votes',
                'group_label' => BHCON_Words::get('admin.privacy.contest_votes'),
                'item_id' => 'vote-' . $row['id'],
                'data' => [
                    ['name' => 'contest', 'value' => get_the_title((int) $row['contest_id'])],
                    ['name' => 'song', 'value' => get_the_title((int) $row['submission_id'])],
                    ['name' => 'ip_address', 'value' => (string) $row['ip_address']],
                    ['name' => 'device_id', 'value' => (string) $row['voter_fp']],
                    ['name' => 'created_at', 'value' => (string) $row['created_at']],
                ],
            ];
        }
        return ['data' => $data, 'done' => true];
    }

    /** @return array{items_removed: bool, items_retained: bool, messages: array<int, string>, done: bool} */
    public static function erase(string $email, int $page = 1): array {
        global $wpdb;
        $user = get_user_by('email', $email);
        if (!$user) return ['items_removed' => false, 'items_retained' => false, 'messages' => [], 'done' => true];

        $table = BHCON_Tables::votes();
        // WHY not deleted: removing the votes would change a contest's result.
        $blanked = $wpdb->query($wpdb->prepare("UPDATE $table SET ip_address = '', voter_fp = '' WHERE user_id = %d", $user->ID));
        $votes = (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM $table WHERE user_id = %d", $user->ID));
        $entries = get_posts(['post_type' => 'bh_submission', 'post_status' => 'any', 'author' => $user->ID, 'fields' => 'ids', 'numberposts' => 1]);

        $messages = [];
        if ($votes) $messages[] = BHCON_Words::get('admin.privacy.votes_kept');
        // Songs are public and may have won, so whether to remove them is a person's decision.
        if ($entries) $messages[] = BHCON_Words::get('admin.privacy.entries_kept');
        return ['items_removed' => (bool) $blanked, 'items_retained' => (bool) $messages, 'messages' => $messages, 'done' => true];
    }
}
