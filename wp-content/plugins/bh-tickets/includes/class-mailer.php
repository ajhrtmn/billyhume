<?php
if (!defined('ABSPATH')) exit;

/**
 * Ticket emails. The team's copy goes to the site's support address (the same one the Support box uses),
 * not to each administrator's login email, and replying to it writes straight to the customer.
 */
class BHT_Mailer {
    /** A message as plain text, for an email. */
    public static function plain(string $body): string {
        $body = (string) preg_replace('/<br\s*\/?>\R?/i', "\n", $body);
        $body = (string) preg_replace('/<\/p>\s*/i', "\n\n", $body);
        return trim(html_entity_decode(wp_strip_all_tags($body), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    // Letters, digits and spaces only: the name goes into a mail header.
    private static function reply_to(string $name, string $email): string {
        return 'Reply-To: ' . trim((string) preg_replace('/[^\p{L}\p{N} ]+/u', ' ', $name)) . ' <' . $email . '>';
    }

    private static function support_address(): string {
        return class_exists('OUS_SupportBox') ? OUS_SupportBox::address() : '';
    }

    /** A customer wrote. False when there is no support address or the email failed: the caller then emails staff. */
    public static function to_team(string $subject, string $name, string $email, string $body, int $ticket_id = 0): bool {
        $to = self::support_address();
        if ($to === '' || !is_email($email) || !class_exists('BH_Mail')) return false;
        $text = BHT_Words::get('email.team_wrote', ['name' => $name, 'email' => $email]) . "\n\n" . self::plain($body) . "\n\n---\n" . BHT_Words::get('email.team_reply', ['name' => $name]);
        if ($ticket_id) $text .= "\n\n" . BHT_Words::get('email.team_ticket') . "\n" . admin_url('admin.php?page=bh-tickets&ticket_id=' . $ticket_id);
        return BH_Mail::send([
            'to' => $to, 'subject' => $subject, 'body' => $text,
            'headers' => [self::reply_to($name, $email)], 'source' => BHT_Words::get('admin.replies.bh_tickets'),
        ]);
    }

    /** The team answered: the answer itself, not just a note that there is one. */
    public static function to_customer(int $user_id, string $subject, string $body, string $url): bool {
        if (!class_exists('BH_Mail') || !OUS_Notifications::user_wants_email($user_id, 'ticket_reply')) return false;
        $to = self::support_address();
        return BH_Mail::send([
            'user_id' => $user_id, 'subject' => BHT_Words::get('email.customer_subject', ['subject' => $subject]),
            'body' => self::plain($body) . "\n\n---\n" . BHT_Words::get('email.customer_more') . "\n" . $url,
            'headers' => $to !== '' ? [self::reply_to(BHT_Words::get('portal.staff_name'), $to)] : [],
            'source' => BHT_Words::get('admin.replies.bh_tickets'),
        ]);
    }

    /**
     * On-site notice for everyone who handles tickets, except whoever wrote. $email only as the fallback.
     */
    public static function notify_staff(int $except, string $type, string $title, string $body, string $url, bool $email): void {
        if (!class_exists('OUS_Notifications')) return;
        foreach (get_users(['capability' => 'bhcore_manage_tickets', 'fields' => 'ID']) as $id) {
            if ((int) $id !== $except) OUS_Notifications::notify((int) $id, $type, $title, $body, $url, BHT_Words::get('admin.replies.bh_tickets'), $email);
        }
    }
}
