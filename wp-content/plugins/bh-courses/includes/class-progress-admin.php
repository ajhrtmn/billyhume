<?php
if (!defined('ABSPATH')) exit;

/**
 * Student Progress admin page, a submenu under the Courses menu.
 * WHY: gated on `bhcore_manage_students` (so instructors needn't be admins), falling back to
 * `edit_posts` on an older core; an unregistered cap would lock everyone out.
 */
class BHC_ProgressAdmin {
    const CAP = 'bhcore_manage_students';

    public static function init(): void {
        add_action('admin_menu', [self::class, 'add_menu']);
    }

    private static function required_cap(): string {
        return class_exists('OUS_Roles') ? self::CAP : 'edit_posts';
    }

    public static function add_menu(): void {
        add_submenu_page(
            BHC_PostTypes::MENU_PARENT, 'Student Progress', 'Student Progress',
            self::required_cap(), 'bhc-progress', [self::class, 'render']
        );
    }

    public static function render(): void {
        if (!current_user_can(self::required_cap())) wp_die('Not allowed.', '', ['back_link' => true]);
        self::maybe_handle_override(); // queues a settings_errors() notice before any output

        $courses = get_posts(['post_type' => 'bh_course', 'numberposts' => -1, 'post_status' => ['publish', 'draft']]);
        $selected_id = isset($_GET['course_id']) ? (int) $_GET['course_id'] : ($courses[0]->ID ?? 0);
        // The override form posts its course_id so a submission stays on the same course.
        if (isset($_POST['course_id'])) $selected_id = (int) $_POST['course_id'];

        echo ('<div class="wrap"><h1>' . BHC_Words::get('admin.progress_admin.student_progress') . '</h1>');
        settings_errors('bhc_progress_admin');

        if (!$courses) { echo ('<p>' . BHC_Words::get('admin.progress_admin.no_courses_yet') . '</p></div>'); return; }

        echo '<form method="get" style="margin:16px 0;"><input type="hidden" name="post_type" value="bh_course"><input type="hidden" name="page" value="bhc-progress">';
        echo '<select name="course_id" onchange="this.form.submit()">';
        foreach ($courses as $c) {
            echo '<option value="' . (int) $c->ID . '"' . selected($selected_id, $c->ID, false) . '>' . esc_html($c->post_title) . '</option>';
        }
        echo '</select></form>';

        if (!$selected_id) { echo '</div>'; return; }
        // One batched query for the whole page.
        $matrix = BHC_Progress::course_progress_matrix($selected_id);
        $completed_user_ids = BHC_Progress::completed_user_ids($selected_id, $matrix['user_ids']);
        self::render_override_form($selected_id, $matrix['user_ids']);
        self::render_summary($selected_id, $matrix, $completed_user_ids);
        self::render_course_table($selected_id, $matrix, $completed_user_ids);
        echo '</div>';
    }

    // Stalled = has activity, hasn't finished, and idle for this many days.
    const STALLED_DAYS = 14;

    /* ---------------- aggregate summary ----------------
       Per-lesson completion rate, avg quiz score, stalled-student count, rolled up
       from the same matrix as the per-student table. */
    /**
     * @param array<string, mixed> $matrix
     * @param array<int, int> $completed_user_ids
     */
    private static function render_summary(int $course_id, array $matrix, array $completed_user_ids): void {
        $lesson_ids = BHC_PostTypes::lesson_order($course_id);
        $students = $matrix['user_ids'];
        if (!$lesson_ids || !$students) return;

        $stalled_cutoff = current_time('timestamp') - (self::STALLED_DAYS * DAY_IN_SECONDS);
        $stalled = 0;
        foreach ($students as $user_id) {
            if (isset($completed_user_ids[$user_id])) continue;
            $last = $matrix['last_activity'][$user_id] ?? null;
            if ($last && strtotime($last) < $stalled_cutoff) $stalled++;
        }

        echo '<div class="bhy-card">';
        echo '<h2>At a glance</h2>';
        if ($stalled > 0) {
            echo '<p><strong style="color:#b32d2e;">' . (int) $stalled . ' student' . ($stalled === 1 ? '' : 's') . '</strong> active before but quiet for ' . self::STALLED_DAYS . '+ days and not yet finished — flagged &#9888; in the table below.</p>';
        } else {
            echo ('<p class="description">' . BHC_Words::get('admin.progress_admin.no_stalled_students_right_now') . ' ') . self::STALLED_DAYS . (BHC_Words::get('admin.progress_admin.days_without_finishing') . '</p>');
        }

        echo ('<div class="bhy-table-wrap" style="max-width:720px;"><table class="widefat striped"><thead><tr><th>' . BHC_Words::get('admin.post_types.lesson') . '</th><th>' . BHC_Words::get('admin.progress_admin.completion_rate') . '</th><th>' . BHC_Words::get('admin.crm_integration.avg_quiz_score') . '</th></tr></thead><tbody>');
        foreach ($lesson_ids as $lesson_id) {
            $step_count = BHC_Steps::count($lesson_id);
            $finished = 0;
            foreach ($students as $user_id) {
                $done = count($matrix['completed'][$user_id][$lesson_id] ?? []);
                if ($step_count && $done >= $step_count) $finished++;
            }
            $rate = count($students) ? round(($finished / count($students)) * 100) : 0;
            $quiz_avg = self::lesson_avg_quiz_score($lesson_id, $matrix);

            echo '<tr><td>' . esc_html(get_the_title($lesson_id)) . '</td>';
            echo '<td>' . (int) $rate . '% (' . (int) $finished . '/' . count($students) . ')</td>';
            echo '<td>' . ($quiz_avg === null ? '&#8212;' : (int) round($quiz_avg) . '%') . '</td></tr>';
        }
        echo '</tbody></table></div></div>';
    }

    // Mean of per-quiz-step means, so a heavily attempted easy quiz can't dominate.
    // Null when the lesson has no quizzes.
    /** @param array<string, mixed> $matrix */
    private static function lesson_avg_quiz_score(int $lesson_id, array $matrix): ?float {
        $steps = BHC_Steps::for_students($lesson_id);
        $quiz_indexes = [];
        foreach ($steps as $i => $step) if (($step['type'] ?? '') === 'quiz') $quiz_indexes[] = $i;
        if (!$quiz_indexes) return null;

        $sums = [];
        foreach ($quiz_indexes as $i) {
            $scores = $matrix['quiz_scores'][$lesson_id][$i] ?? [];
            if ($scores) $sums[] = array_sum($scores) / count($scores);
        }
        return $sums ? array_sum($sums) / count($sums) : null;
    }

    /* ---------------- manual override ---------------- */

    // Force-completes a student's remaining steps (one lesson or the whole course) via
    // mark_step_complete(), so completion fires normally. Only lists students who already
    // have progress; granting access is an entitlement's job.
    private static function maybe_handle_override(): void {
        if (!isset($_POST['bhc_override_action'])) return;
        if (!current_user_can(self::required_cap())) return;
        if (!isset($_POST['bhc_override_nonce']) || !wp_verify_nonce($_POST['bhc_override_nonce'], 'bhc_override')) return;

        $course_id = (int) ($_POST['course_id'] ?? 0);
        $student_id = (int) ($_POST['student_user_id'] ?? 0);
        $lesson_id = (int) ($_POST['lesson_id'] ?? 0); // 0 = whole course

        if (!$course_id || !$student_id) {
            add_settings_error('bhc_progress_admin', 'bhc_override_missing', BHC_Words::get('admin.progress_admin.pick_student_mark_complete'), 'error');
            return;
        }

        $lesson_ids = $lesson_id ? [$lesson_id] : BHC_PostTypes::lesson_order($course_id);
        $touched = 0;
        foreach ($lesson_ids as $lid) {
            $touched += self::force_complete_lesson($student_id, $lid);
        }

        $student = get_userdata($student_id);
        $name = $student ? ($student->display_name ?: $student->user_login) : "User #$student_id";
        add_settings_error('bhc_progress_admin', 'bhc_override_done',
            $touched ? "Marked $touched step(s) complete for $name." : "Nothing to do — $name was already complete there.",
            'success');
    }

    // Returns how many steps were force-marked. Quiz steps get 100/passed so they read as done.
    private static function force_complete_lesson(int $user_id, int $lesson_id): int {
        $steps = BHC_Steps::for_students($lesson_id);
        $count = 0;
        foreach ($steps as $i => $step) {
            if (BHC_Progress::is_step_complete($user_id, $lesson_id, $i)) continue;
            if (($step['type'] ?? '') === 'quiz') {
                BHC_Progress::mark_step_complete($user_id, $lesson_id, $i, 100, true);
            } else {
                BHC_Progress::mark_step_complete($user_id, $lesson_id, $i);
            }
            $count++;
        }
        return $count;
    }

    /** @param array<int, int> $students */
    private static function render_override_form(int $course_id, array $students): void {
        $lesson_ids = BHC_PostTypes::lesson_order($course_id);

        echo '<div class="bhy-card" style="max-width:640px;">';
        echo ('<h2>' . BHC_Words::get('admin.progress_admin.manual_override') . '</h2>');
        echo '<p class="description">For support cases where progress didn\'t record correctly — marks steps complete directly (quiz steps as scored/passed), bypassing normal submission. Only students with existing activity in this course are listed; this isn\'t an enrollment or access tool.</p>';

        if (!$students) {
            echo ('<p class="description"><em>' . BHC_Words::get('admin.progress_admin.no_students_with_recorded_activity') . '</em></p></div>');
            return;
        }

        echo '<form method="post">';
        wp_nonce_field('bhc_override', 'bhc_override_nonce');
        echo '<input type="hidden" name="bhc_override_action" value="1">';
        echo '<input type="hidden" name="course_id" value="' . (int) $course_id . '">';

        echo ('<p><label>' . BHC_Words::get('admin.progress_admin.student') . '<br><select name="student_user_id">');
        foreach ($students as $sid) {
            $u = get_userdata($sid);
            echo '<option value="' . (int) $sid . '">' . esc_html($u ? ($u->display_name ?: $u->user_login) : "User #$sid") . '</option>';
        }
        echo '</select></label></p>';

        echo ('<p><label>' . BHC_Words::get('admin.progress_admin.scope') . '<br><select name="lesson_id"><option value="0">' . BHC_Words::get('admin.progress_admin.entire_course') . '</option>');
        foreach ($lesson_ids as $lid) {
            echo '<option value="' . (int) $lid . '">' . esc_html(get_the_title($lid)) . '</option>';
        }
        echo '</select></label></p>';

        submit_button(BHC_Words::get('admin.progress_admin.mark_complete'), 'secondary', 'submit', false);
        echo '</form></div>';
    }

    /**
     * @param array<string, mixed> $matrix
     * @param array<int, int> $completed_user_ids
     */
    private static function render_course_table(int $course_id, array $matrix, array $completed_user_ids): void {
        $lesson_ids = BHC_PostTypes::lesson_order($course_id);
        $lesson_titles = array_map('get_the_title', $lesson_ids);
        // Step counts computed once, not per student.
        $step_counts = [];
        foreach ($lesson_ids as $lesson_id) $step_counts[$lesson_id] = BHC_Steps::count($lesson_id);
        $total_steps = array_sum($step_counts);

        $students = $matrix['user_ids'];

        if (!$students) {
            echo ('<p class="description">' . BHC_Words::get('admin.progress_admin.no_student_activity_recorded_course') . '</p>');
            return;
        }

        // .bhy-table-wrap: one column per lesson makes this genuinely wide; --tall since the
        // table is the page.
        echo ('<div class="bhy-table-wrap bhy-table-wrap--tall"><table class="widefat striped"><thead><tr><th>' . BHC_Words::get('admin.progress_admin.student') . '</th><th>' . BHC_Words::get('admin.crm_integration.progress') . '</th><th>' . BHC_Words::get('admin.crm_integration.completed') . '</th><th>' . BHC_Words::get('admin.progress_admin.last_activity') . '</th>');
        foreach ($lesson_titles as $title) echo '<th>' . esc_html($title) . '</th>';
        echo '</tr></thead><tbody>';

        $stalled_cutoff = current_time('timestamp') - (self::STALLED_DAYS * DAY_IN_SECONDS);

        foreach ($students as $user_id) {
            $done_total = 0;
            foreach ($lesson_ids as $lesson_id) $done_total += count($matrix['completed'][$user_id][$lesson_id] ?? []);
            $percent = $total_steps ? (int) round(($done_total / $total_steps) * 100) : 0;
            $completed = isset($completed_user_ids[$user_id]);
            $last_activity = $matrix['last_activity'][$user_id] ?? null;
            $user = get_userdata($user_id);
            $name = $user ? ($user->display_name ?: $user->user_login) : "User #$user_id";
            $is_stalled = !$completed && $last_activity && strtotime($last_activity) < $stalled_cutoff;

            echo '<tr>';
            echo '<td><strong>' . esc_html($name) . '</strong>' . ($is_stalled ? ' <span title="Quiet ' . self::STALLED_DAYS . '+ days, not finished" style="color:#b32d2e;">&#9888;</span>' : '') . '</td>';
            echo '<td><div class="bhc-admin-progress-bar" style="background:#e0e0e0;border-radius:3px;width:120px;height:8px;display:inline-block;overflow:hidden;vertical-align:middle;"><div style="background:#2271b1;height:100%;width:' . (int) $percent . '%;"></div></div> ' . (int) $percent . '%</td>';
            echo '<td>' . ($completed ? '&#10003; Yes' : '&#8212;') . '</td>';
            echo '<td>' . ($last_activity ? esc_html(human_time_diff(strtotime($last_activity), current_time('timestamp')) . ' ago') : '&#8212;') . '</td>';

            foreach ($lesson_ids as $lesson_id) {
                $done = count($matrix['completed'][$user_id][$lesson_id] ?? []);
                echo '<td>' . (int) $done . '/' . (int) $step_counts[$lesson_id] . '</td>';
            }
            echo '</tr>';
        }
        echo '</tbody></table></div>';
        echo '<p class="description">' . count($students) . ' ' . BHC_Words::get('admin.progress_admin.student_s_with_recorded_activity') . ' ' . (int) $total_steps . (' ' . BHC_Words::get('admin.progress_admin.total_step_s_course') . '</p>');
    }
}
