<?php
if (!defined('ABSPATH')) exit;

/**
 * Private per-lesson notes, optionally pinned to a moment in one of the lesson's videos.
 * Stored as one user-meta list per lesson; only the owner ever reads or writes them.
 * WHY: markup keys on data-* only, because Etch blanks class="" on the_content output.
 */
class BHC_Notes {
    const META_PREFIX = '_bhc_notes_';
    const MAX_PER_LESSON = 200;
    const MAX_LENGTH = 2000;

    public static function init(): void {
        add_action('wp_ajax_bhc_add_note', [self::class, 'ajax_add']);
        add_action('wp_ajax_bhc_delete_note', [self::class, 'ajax_delete']);
        // Account page -> My Notes: every note in one place (core's portal, when active).
        add_filter('bhi_portal_panels', [self::class, 'register_panel']);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_panel_style']);
        add_action('template_redirect', [self::class, 'maybe_serve_pdf']);
    }

    /** The "Download as PDF" link on the My Notes tab (only the signed-in person's own notes). */
    public static function pdf_url(): string {
        return add_query_arg(['bhc_notes_pdf' => 1, '_wpnonce' => wp_create_nonce('bhc_notes_pdf')], self::panel_url() ?: home_url('/'));
    }

    public static function maybe_serve_pdf(): void {
        if (!isset($_GET['bhc_notes_pdf'])) return;
        $user_id = get_current_user_id();
        if (!$user_id) {
            wp_safe_redirect(wp_login_url(self::panel_url() ?: home_url('/')));
            exit;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'] ?? '')), 'bhc_notes_pdf')) {
            wp_die(esc_html(BHC_Words::get('notes.pdf_expired')), '', ['response' => 403, 'back_link' => true]);
        }
        if (!class_exists('FPDF')) {
            $fpdf = OUS_PATH . 'vendor/fpdf/fpdf.php';
            if (!file_exists($fpdf)) wp_die(esc_html(BHC_Words::get('notes.pdf_unavailable')), '', ['response' => 500, 'back_link' => true]);
            require_once $fpdf;
        }
        self::stream_pdf($user_id);
        exit;
    }

    /** FPDF's built-in fonts are Windows-1252: keep curly quotes and dashes, drop what can't print. */
    private static function pdf_text(string $text): string {
        $converted = @iconv('UTF-8', 'CP1252//TRANSLIT//IGNORE', $text);
        return $converted !== false ? $converted : (string) preg_replace('/[^\x20-\x7E\n]/', '', $text);
    }

    private static function stream_pdf(int $user_id): void {
        $user = get_userdata($user_id);
        $name = $user ? ($user->display_name ?: $user->user_login) : '';
        $pdf = new FPDF('P', 'mm', 'A4');
        $pdf->SetMargins(18, 18, 18);
        $pdf->SetAutoPageBreak(true, 18);
        $pdf->AddPage();
        $pdf->SetFont('Helvetica', 'B', 20);
        $pdf->Cell(0, 10, self::pdf_text(BHC_Words::get('notes.panel_heading')), 0, 1);
        $pdf->SetFont('Helvetica', '', 10);
        $pdf->SetTextColor(110, 110, 110);
        $pdf->Cell(0, 6, self::pdf_text(get_bloginfo('name') . ($name !== '' ? ' - ' . $name : '') . ' - ' . wp_date(get_option('date_format'))), 0, 1);
        $pdf->Ln(4);

        $all = self::all_for_user($user_id);
        if (!$all) {
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Helvetica', '', 12);
            $pdf->MultiCell(0, 6, self::pdf_text(BHC_Words::get('notes.panel_none')));
        }
        foreach ($all as $course_id => $lessons) {
            $pdf->SetTextColor(0, 0, 0);
            $pdf->SetFont('Helvetica', 'B', 15);
            $pdf->Ln(2);
            $pdf->Cell(0, 9, self::pdf_text($course_id ? html_entity_decode(get_the_title((int) $course_id), ENT_QUOTES, 'UTF-8') : BHC_Words::get('notes.panel_other')), 0, 1);
            foreach ($lessons as $lesson_id => $notes) {
                $pdf->SetFont('Helvetica', 'B', 12);
                $pdf->SetTextColor(60, 110, 75);
                $pdf->MultiCell(0, 7, self::pdf_text(html_entity_decode(get_the_title($lesson_id), ENT_QUOTES, 'UTF-8')));
                foreach ($notes as $n) {
                    $pdf->SetTextColor(0, 0, 0);
                    $pdf->SetFont('Helvetica', '', 11);
                    $time = $n['step'] >= 0 ? '[' . self::format_time((int) $n['t']) . ']  ' : '';
                    $pdf->MultiCell(0, 6, self::pdf_text($time . $n['body']));
                    $pdf->SetFont('Helvetica', '', 8);
                    $pdf->SetTextColor(130, 130, 130);
                    $pdf->Cell(0, 5, self::pdf_text(wp_date(get_option('date_format'), (int) $n['at'])), 0, 1);
                    $pdf->Ln(1);
                }
                $pdf->Ln(2);
            }
        }

        while (ob_get_level()) ob_end_clean(); // buffered output ahead of the PDF would corrupt it
        $pdf->Output('D', 'my-notes-' . wp_date('Y-m-d') . '.pdf');
    }

    /* ---------------- Account page: all my notes ---------------- */

    /**
     * @param array<int, array<string, mixed>> $panels
     * @return array<int, array<string, mixed>>
     */
    public static function register_panel($panels): array {
        $panels = is_array($panels) ? $panels : [];
        $panels[] = ['id' => 'notes', 'label' => BHC_Words::get('notes.panel_tab'), 'icon' => 'dashicons-edit', 'render' => [self::class, 'render_panel'], 'priority' => 35];
        return $panels;
    }

    public static function enqueue_panel_style(): void {
        if (class_exists('BHI_Portal') && BHI_Portal::is_portal_context()) {
            wp_enqueue_style('bhc-notes-panel', BHC_URL . 'assets/css/notes-panel.css', [], BHC_VER);
        }
    }

    /** Where the Account page's My Notes tab lives; the lesson notes box links to it. */
    public static function panel_url(): string {
        return class_exists('BHI_Portal') ? home_url('/' . BHI_Portal::REWRITE_SLUG . '/notes/') : '';
    }

    /**
     * Every lesson this person has notes on, grouped by course in course order.
     * @return array<int, array<int, array<int, array{id:string, step:int, t:int, body:string, at:int}>>> course => lesson => notes
     */
    public static function all_for_user(int $user_id): array {
        $by_lesson = [];
        foreach ((array) get_user_meta($user_id) as $key => $values) {
            if (strpos((string) $key, self::META_PREFIX) !== 0) continue;
            $lesson_id = (int) substr((string) $key, strlen(self::META_PREFIX));
            if ($lesson_id && get_post_status($lesson_id) === 'publish') {
                $notes = self::get($user_id, $lesson_id);
                if ($notes) $by_lesson[$lesson_id] = $notes;
            }
        }
        $out = [];
        foreach ($by_lesson as $lesson_id => $notes) {
            $out[BHC_PostTypes::course_for_lesson($lesson_id)][$lesson_id] = $notes;
        }
        // Lessons in the course's own order; unknown positions last.
        foreach ($out as $course_id => $lessons) {
            $order = array_flip(BHC_PostTypes::lesson_order((int) $course_id));
            uksort($lessons, fn($a, $b) => ($order[$a] ?? PHP_INT_MAX) <=> ($order[$b] ?? PHP_INT_MAX));
            $out[$course_id] = $lessons;
        }
        return $out;
    }

    public static function render_panel(): void {
        $user_id = get_current_user_id();
        $all = self::all_for_user($user_id);
        echo '<h1>' . BHC_Words::e('notes.panel_heading') . '</h1>';
        echo '<p class="bhc-notes-panel-intro">' . BHC_Words::e('notes.panel_intro') . '</p>';
        if ($all) echo '<p class="bhc-notes-pdf"><a class="button" href="' . esc_url(self::pdf_url()) . '">' . BHC_Words::e('notes.pdf') . '</a></p>';
        if (!$all) {
            echo '<div class="bhi-portal-empty"><span class="dashicons dashicons-edit"></span><p>' . BHC_Words::e('notes.panel_none') . '</p></div>';
            return;
        }
        echo '<div class="bhc-notes-panel">';
        foreach ($all as $course_id => $lessons) {
            // The course's logo stands in for its name when it has one (alt text keeps the name).
            $logo = ($course_id && class_exists('BHC_Sales_Page')) ? BHC_Sales_Page::logo_img((int) $course_id, 'nav') : '';
            echo '<div class="bhc-notes-course">' . ($logo !== ''
                ? '<h2 class="bhc-notes-course-logo">' . $logo . '</h2>'
                : '<h2>' . esc_html($course_id ? get_the_title((int) $course_id) : BHC_Words::get('notes.panel_other')) . '</h2>');
            foreach ($lessons as $lesson_id => $notes) {
                $url = (string) get_permalink($lesson_id);
                echo '<div class="bhc-notes-lesson"><h3><a href="' . esc_url($url) . '">' . esc_html(get_the_title($lesson_id)) . '</a></h3><ol>';
                foreach ($notes as $n) {
                    // A bookmarked note opens the lesson at that moment (courses.ts reads bhc_seek).
                    $moment = $n['step'] >= 0
                        ? '<a class="bhc-notes-time" href="' . esc_url(add_query_arg('bhc_seek', (int) $n['step'] . '-' . (int) $n['t'], $url)) . '">' . esc_html(self::format_time((int) $n['t'])) . '</a>'
                        : '';
                    echo '<li>' . $moment . '<p>' . nl2br(esc_html($n['body'])) . '</p>'
                        . '<span class="bhc-notes-date">' . esc_html(wp_date(get_option('date_format'), (int) $n['at'])) . '</span></li>';
                }
                echo '</ol></div>';
            }
            echo '</div>';
        }
        echo '</div>';
    }

    /** @return array<int, array{id:string, step:int, t:int, body:string, at:int}> oldest first */
    public static function get(int $user_id, int $lesson_id): array {
        $notes = get_user_meta($user_id, self::META_PREFIX . $lesson_id, true);
        return is_array($notes) ? array_values($notes) : [];
    }

    /**
     * $step and $t are -1 for a plain note with no video moment.
     * @return array{id:string, step:int, t:int, body:string, at:int}|\WP_Error
     */
    public static function add(int $user_id, int $lesson_id, int $step, int $t, string $body) {
        $body = trim(mb_substr(sanitize_textarea_field($body), 0, self::MAX_LENGTH));
        if ($body === '') return new WP_Error('empty', BHC_Words::get('notes.empty'));
        $notes = self::get($user_id, $lesson_id);
        if (count($notes) >= self::MAX_PER_LESSON) return new WP_Error('full', BHC_Words::get('notes.full'));
        $note = ['id' => wp_generate_password(12, false, false), 'step' => $step, 't' => $step >= 0 ? max(0, $t) : -1, 'body' => $body, 'at' => time()];
        $notes[] = $note;
        update_user_meta($user_id, self::META_PREFIX . $lesson_id, $notes);
        return $note;
    }

    public static function delete(int $user_id, int $lesson_id, string $note_id): bool {
        $notes = self::get($user_id, $lesson_id);
        $kept = array_values(array_filter($notes, fn($n) => $n['id'] !== $note_id));
        if (count($kept) === count($notes)) return false;
        $kept ? update_user_meta($user_id, self::META_PREFIX . $lesson_id, $kept) : delete_user_meta($user_id, self::META_PREFIX . $lesson_id);
        return true;
    }

    /** Removes every note a user has; used by the privacy eraser. */
    public static function erase_all(int $user_id): int {
        global $wpdb;
        $removed = (int) $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key LIKE %s",
            $user_id, $wpdb->esc_like(self::META_PREFIX) . '%'
        ));
        wp_cache_delete($user_id, 'user_meta'); // the raw DELETE bypasses the meta cache
        return $removed;
    }

    /** @return array{0:int, 1:int} */
    private static function guard(): array {
        check_ajax_referer('bhc_progress', 'nonce');
        $user_id = get_current_user_id();
        if (!$user_id) wp_send_json_error(['message' => BHC_Words::get('notes.login_required')], 401);
        $lesson_id = (int) ($_POST['lesson_id'] ?? 0);
        if (get_post_type($lesson_id) !== 'bh_lesson' || !BHC_Gate::user_can_access_lesson($user_id, $lesson_id)) {
            wp_send_json_error(['message' => BHC_Words::get('notes.access_required')], 403);
        }
        return [$user_id, $lesson_id];
    }

    public static function ajax_add(): void {
        [$user_id, $lesson_id] = self::guard();
        $step = (int) ($_POST['step_index'] ?? -1);
        // A moment only counts against a real video step of this lesson.
        if ($step >= 0) {
            $s = BHC_Steps::get_step($lesson_id, $step);
            if (!$s || $s['type'] !== 'video') $step = -1;
        }
        $note = self::add($user_id, $lesson_id, $step, (int) ($_POST['t'] ?? -1), wp_unslash((string) ($_POST['body'] ?? '')));
        if (is_wp_error($note)) wp_send_json_error(['message' => $note->get_error_message()], 400);
        wp_send_json_success(['note' => $note]);
    }

    public static function ajax_delete(): void {
        [$user_id, $lesson_id] = self::guard();
        $deleted = self::delete($user_id, $lesson_id, preg_replace('/[^A-Za-z0-9]/', '', (string) ($_POST['note_id'] ?? '')));
        $deleted ? wp_send_json_success() : wp_send_json_error(['message' => BHC_Words::get('notes.not_found')], 404);
    }

    public static function format_time(int $t): string {
        $h = intdiv($t, 3600);
        $m = intdiv($t % 3600, 60);
        $s = $t % 60;
        return $h ? sprintf('%d:%02d:%02d', $h, $m, $s) : sprintf('%d:%02d', $m, $s);
    }

    /** @param array{id:string, step:int, t:int, body:string, at:int} $note */
    public static function render_note(array $note): string {
        $moment = $note['step'] >= 0
            ? '<button type="button" data-bhc-note-seek data-step="' . (int) $note['step'] . '" data-t="' . (int) $note['t'] . '">' . esc_html(self::format_time((int) $note['t'])) . '</button>'
            : '';
        return '<li data-bhc-note="' . esc_attr($note['id']) . '">' . $moment
            . '<p>' . nl2br(esc_html($note['body'])) . '</p>'
            . '<button type="button" data-bhc-note-delete aria-label="' . esc_attr(BHC_Words::get('notes.delete')) . '">&times;</button></li>';
    }

    public static function render(int $user_id, int $lesson_id, bool $has_video): string {
        if (!$user_id) return '';
        $notes = self::get($user_id, $lesson_id);
        ob_start();
        echo '<div data-bhc-notes data-lesson-id="' . (int) $lesson_id . '">';
        echo '<h2>' . BHC_Words::e('notes.heading') . '</h2>';
        echo '<p data-bhc-notes-hint>' . BHC_Words::e('notes.instructions') . '</p>';
        echo '<form data-bhc-note-form>';
        echo '<label for="bhc-note-body-' . (int) $lesson_id . '" class="screen-reader-text">' . BHC_Words::e('notes.new') . '</label>';
        echo '<textarea id="bhc-note-body-' . (int) $lesson_id . '" name="body" rows="3" maxlength="' . self::MAX_LENGTH . '" placeholder="' . esc_attr(BHC_Words::get('notes.placeholder')) . '" required></textarea>';
        echo '<div data-bhc-note-actions>';
        if ($has_video) echo '<label><input type="checkbox" name="stamp" checked> <span data-bhc-note-bookmark-label>' . BHC_Words::e('notes.bookmark') . '</span></label>';
        echo '<button type="submit" class="bhc-btn bhc-btn-secondary">' . BHC_Words::e('notes.save') . '</button>';
        echo '</div><p data-bhc-note-error role="alert" hidden></p></form>';
        echo '<ol data-bhc-note-list>';
        foreach ($notes as $note) echo self::render_note($note);
        echo '</ol>';
        $all = self::panel_url();
        if ($all !== '') echo '<p data-bhc-notes-all><a href="' . esc_url($all) . '">' . BHC_Words::e('notes.see_all') . '</a></p>';
        echo '</div>';
        return (string) ob_get_clean();
    }
}
