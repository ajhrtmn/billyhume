<?php
if (!defined('ABSPATH')) exit;

/**
 * The [bh_course] shortcode / single course detail view: header, description,
 * enrollment CTA, lesson list or locked syllabus preview, completion and orientation screens.
 * render_continue_cta() is public because BHC_Render_Catalog's cards need the same decision.
 */
class BHC_Render_Course {
    private static function render_course_header(int $course_id, int $uid, bool $locked): string {
        $instructor = BHC_PostTypes::instructor($course_id);
        $categories = get_the_terms($course_id, 'bhc_course_category');
        $topics = get_the_terms($course_id, 'bhc_course_topic');

        $has_cover = has_post_thumbnail($course_id);
        // A course with its own logo shows that instead of the cover photo (the photo stays saved).
        $logo = class_exists('BHC_Sales_Page') ? BHC_Sales_Page::logo_img($course_id) : '';

        ob_start();
        echo '<div class="bhc-course-header">';
        if ($logo !== '') {
            echo '<div class="bhc-course-hero bhc-course-hero-logo"><h1 class="bhc-course-title">' . $logo . '</h1></div>';
        } else {
            // Every course gets the hero; no cover means the catalog's gradient placeholder.
            echo '<div class="bhc-course-hero' . ($has_cover ? '' : ' bhc-course-hero-placeholder') . '">';
            if ($has_cover) echo get_the_post_thumbnail($course_id, 'large');
            echo '<div class="bhc-course-hero-scrim"><div class="bhc-course-hero-content">';
            echo '<h1 class="bhc-course-title">' . esc_html(get_the_title($course_id)) . '</h1>';
            echo '</div></div>';
            echo '</div>';
        }

        // Instructor row, only when there is one.
        if ($instructor) {
            $inst_name = $instructor->display_name ?: $instructor->user_login;
            echo '<div class="bhc-course-instructor-row">' . self::instructor_avatar($instructor, $inst_name)
                . '<div><span class="bhc-course-instructor-label">' . BHC_Words::e('course.taught_by') . '</span><span class="bhc-course-instructor-name">' . esc_html($inst_name) . '</span></div></div>';
        }

        // Billy's call: no lesson count or duration note under the course logo; the star rating stays.
        if (class_exists('BHC_Reviews') && BHC_Reviews::enabled_for($course_id)) {
            $rating = BHC_Reviews::average_rating($course_id);
            if ($rating['count'] > 0) {
                echo '<div class="bhc-course-meta"><span class="bhc-course-rating">' . self::render_stars($rating['average']) . ' <span class="bhc-rating-number">' . esc_html((string) $rating['average']) . '</span> <span class="bhc-rating-count">(' . BHC_Words::e($rating['count'] === 1 ? 'reviews.count_one' : 'reviews.count', ['count' => (int) $rating['count']]) . ')</span></span></div>';
            }
        }

        if (!empty($categories) && !is_wp_error($categories)) {
            echo '<div class="bhc-course-terms">';
            foreach ($categories as $t) echo '<span class="bhc-term bhc-term-category">' . esc_html($t->name) . '</span>';
            if (!empty($topics) && !is_wp_error($topics)) {
                foreach ($topics as $t) echo '<span class="bhc-term bhc-term-topic">' . esc_html($t->name) . '</span>';
            }
            echo '</div>';
        }

        $content = get_post_field('post_content', $course_id);
        if ($content) echo '<div class="bhc-course-description" data-bhc-course-description>' . self::mark_alignment(apply_filters('the_content', $content)) . '</div>';
        echo '</div>';
        return ob_get_clean();
    }

    /**
     * Copies the editor's alignleft/alignright/aligncenter onto data-bhc-align (picture, its link, or its caption box). WHY: Etch blanks class="" on the live site, so the align class is lost.
     */
    private static function mark_alignment(string $html): string {
        // A captioned picture: WordPress puts the align class on the <figure> box around it.
        $html = (string) preg_replace_callback(
            '/<(figure|div)\b([^>]*\bclass="[^"]*\bwp-caption\b[^"]*\balign(left|right|center)\b[^>]*)>/i',
            static fn(array $m): string => '<' . $m[1] . ' data-bhc-align="' . strtolower($m[3]) . '"' . $m[2] . '>',
            $html
        );
        $html = (string) preg_replace_callback(
            '/<a\b([^>]*)>(\s*<img\b[^>]*\bclass="[^"]*\balign(left|right|center)\b)/i',
            static fn(array $m): string => '<a' . $m[1] . ' data-bhc-align="' . strtolower($m[3]) . '">' . $m[2],
            $html
        );
        return (string) preg_replace_callback(
            '/<img\b([^>]*\bclass="[^"]*\balign(left|right|center)\b[^>]*)>/i',
            static fn(array $m): string => '<img data-bhc-align="' . strtolower($m[2]) . '"' . $m[1] . '>',
            $html
        );
    }

    /**
     * Sets BH_SEO page data for a course.
     * WHY: render_course() runs during the_content, after wp_head, so bh-courses.php also
     * calls this from template_redirect for the course's own page.
     */
    public static function set_seo_data(int $course_id): void {
        if (!class_exists('BH_SEO')) return;
        $instructor = BHC_PostTypes::instructor($course_id);
        BH_SEO::set_page_data([
            'title' => get_the_title($course_id) . ' — ' . get_bloginfo('name'),
            'description' => wp_strip_all_tags(get_post_field('post_content', $course_id)) ?: (get_the_title($course_id) . ', a course on ' . get_bloginfo('name')),
            'url' => get_permalink($course_id),
            'image' => has_post_thumbnail($course_id) ? get_the_post_thumbnail_url($course_id, 'large') : null,
            'type' => 'website',
            'schema' => [
                '@context' => 'https://schema.org',
                '@type' => 'Course',
                'name' => get_the_title($course_id),
                'description' => wp_strip_all_tags(get_post_field('post_content', $course_id)) ?: null,
                'url' => get_permalink($course_id),
                'image' => has_post_thumbnail($course_id) ? get_the_post_thumbnail_url($course_id, 'large') : null,
                'provider' => [
                    '@type' => 'Organization',
                    'name' => get_bloginfo('name'),
                    'sameAs' => home_url(),
                ],
                'hasCourseInstance' => $instructor ? [
                    '@type' => 'CourseInstance',
                    'courseMode' => 'online',
                    'instructor' => [
                        '@type' => 'Person',
                        'name' => $instructor->display_name ?: $instructor->user_login,
                    ],
                ] : null,
            ],
        ]);
    }

    /** @param mixed $atts */
    public static function render_course($atts): string {
        $course_id = (int) ($atts['id'] ?? get_the_ID());
        if (!$course_id || get_post_type($course_id) !== 'bh_course') return '';

        self::set_seo_data($course_id);

        $uid = get_current_user_id();
        // Login and tier are separate checks, so the locked view shows the right message.
        // Tier checks pass vacuously when no tier is set.
        $requires_login = !$uid && !OUS_Visibility::is_public($course_id);
        $locked = $requires_login || !BHC_Gate::user_can_access_course($uid, $course_id);
        $lesson_ids = BHC_PostTypes::lesson_order($course_id);

        // Start the drip clock once access is confirmed. $just_enrolled is true only on
        // the first-ever enrollment, for the one-time orientation screen.
        $just_enrolled = false;
        if ($uid && !$locked) $just_enrolled = BHC_Progress::enroll_if_needed($uid, $course_id);

        if (!$locked && BHC_Downloads::is_requested()) return BHC_Downloads::render($course_id, $uid);

        ob_start();
        echo '<div class="bhc-course-view">';
        // Detail-page header wraps the lesson-list output below.
        echo self::render_course_header($course_id, $uid, $locked);
        if ($locked) {
            if ($requires_login) {
                echo OUS_Visibility::render_login_notice(BHC_Words::get('course.login_required'));
                // Say what it takes to get in, not just "log in", when the course is paid or tiered.
                if (BHC_Gate::required_tier($course_id) || BHC_Gate::has_purchase_option($course_id)) echo BHC_Gate::render_paywall_notice($course_id);
            } else {
                echo BHC_Gate::render_paywall_notice($course_id);
            }
            // Locked: a syllabus of lesson titles only (no content or permalinks).
            if ($lesson_ids) {
                echo '<div class="bhc-syllabus-preview"><h4>' . BHC_Words::e('course.syllabus_heading') . '</h4><ol class="bhc-lesson-list bhc-lesson-list-preview">';
                foreach ($lesson_ids as $lesson_id) {
                    if (get_post_status($lesson_id) !== 'publish') continue;
                    echo '<li><span>' . esc_html(get_the_title($lesson_id)) . '</span>' . self::lesson_description($lesson_id) . '</li>';
                }
                echo '</ol></div>';
            }
        } else {
            // First-ever enrollment shows the orientation screen instead of the usual view.
            if ($just_enrolled) echo self::render_orientation_screen($uid, $course_id, $lesson_ids);

            // Completion screen sits above the progress bar once the course is done.
            if ($uid) echo self::render_completion_screen($uid, $course_id);

            // Skipped on the orientation screen, which already shows the syllabus and a Start CTA.
            if (!$just_enrolled) {
                echo '<h2 class="bhc-course-lessons-heading">' . BHC_Words::e('course.lessons_heading') . '</h2>';
                if ($uid) {
                    $percent = BHC_Progress::course_percent($uid, $course_id);
                    echo '<div class="bhc-progress-bar bhc-progress-bar-large"><div class="bhc-progress-fill" style="width:' . (int) $percent . '%"></div></div><p class="bhc-progress-label"><span class="bhc-progress-pct">' . (int) $percent . '%</span> ' . BHC_Words::e('progress.complete') . '</p>';
                    // Only shown once a quiz has been scored (null until then).
                    $quiz_average = BHC_Progress::course_quiz_average($uid, $course_id);
                    if ($quiz_average !== null) {
                        echo '<p class="bhc-mastery-label">' . BHC_Words::e('progress.mastery', ['pct' => (int) $quiz_average]) . '</p>';
                    }
                }
                echo self::render_grouped_lesson_list($course_id, $uid, null, false);
                // Billy's call: Downloads sits under the lessons list.
                $downloads = $uid ? BHC_Downloads::render_link($course_id, 'bhc-btn', false) : '';
                if ($downloads) echo '<div class="bhc-course-downloads-cta" data-bhc-downloads-cta>' . $downloads . '</div>';
            }
        }
        if (!$locked && class_exists('BHC_Leaderboard')) echo BHC_Leaderboard::render($course_id);
        if (!$locked && class_exists('BHC_Reviews') && BHC_Reviews::enabled_for($course_id)) echo self::render_reviews_section($course_id, $uid);
        if (!$locked) echo BHC_Feedback::render_form($course_id, $uid);
        $credits = (string) get_post_meta($course_id, '_bhc_credits', true);
        if (trim(wp_strip_all_tags($credits)) !== '') {
            echo '<div class="bhc-course-credits"><h2>' . BHC_Words::e('course.credits_heading') . '</h2>' . wpautop(wp_kses_post($credits)) . '</div>';
        }
        echo '</div>';
        return ob_get_clean();
    }

    // Whole stars rounded to the nearest; no half-star glyph.
    private static function render_stars(float $rating): string {
        $full = (int) round($rating);
        $full = max(0, min(5, $full));
        return '<span class="bhc-stars" aria-hidden="true">' . str_repeat('&#9733;', $full) . str_repeat('&#9734;', 5 - $full) . '</span>';
    }

    // Approved reviews plus the submission/edit form for enrolled students.
    // The caller already hides this when locked.
    private static function render_reviews_section(int $course_id, int $uid): string {
        ob_start();
        echo '<div class="bhc-reviews-section" id="bhc-reviews">';
        echo '<h2>' . BHC_Words::e('reviews.heading') . '</h2>';

        $reviews = BHC_Reviews::reviews_for_course($course_id, 'approved');
        if (!$reviews) {
            echo '<p class="description">' . BHC_Words::e('reviews.none') . '</p>';
        } else {
            echo '<div class="bhc-review-list">';
            foreach ($reviews as $review) {
                $reviewer = get_userdata((int) $review['user_id']);
                $name = $reviewer ? ($reviewer->display_name ?: $reviewer->user_login) : BHC_Words::get('reviews.anonymous');
                echo '<div class="bhc-review">';
                echo '<div class="bhc-review-head">' . self::render_stars((int) $review['rating']) . ' <strong>' . esc_html($name) . '</strong>';
                echo $review['completed_at_review']
                    ? ' <span class="bh-badge bhc-review-badge bhc-review-badge-completed">' . BHC_Words::e('reviews.badge_completed') . '</span>'
                    : ' <span class="bh-badge bhc-review-badge bhc-review-badge-enrolled">' . BHC_Words::e('reviews.badge_enrolled') . '</span>';
                echo '</div>';
                if ($review['body']) echo '<p class="bhc-review-body">' . esc_html($review['body']) . '</p>';
                echo '<p class="bhc-review-date">' . esc_html(date_i18n(get_option('date_format'), strtotime($review['created_at']))) . '</p>';
                echo '</div>';
            }
            echo '</div>';
        }

        if ($uid && BHC_Progress::enrolled_at($uid, $course_id)) {
            $mine = BHC_Reviews::user_review($uid, $course_id);
            echo '<div class="bhc-review-form-wrap">';
            if ($mine) {
                if ($mine['status'] === 'pending') {
                    echo '<p class="bhc-review-status-note">' . BHC_Words::e('reviews.pending') . '</p>';
                } elseif ($mine['status'] === 'rejected') {
                    echo '<p class="bhc-review-status-note bhc-review-status-rejected">' . BHC_Words::e('reviews.rejected') . '</p>';
                } else {
                    echo '<p class="bhc-review-status-note">' . BHC_Words::e('reviews.live') . '</p>';
                }
            }
            echo '<form class="bhc-review-form" data-course-id="' . (int) $course_id . '">';
            echo '<fieldset><legend>' . BHC_Words::e($mine ? 'reviews.edit_heading' : 'reviews.leave_heading') . '</legend>';
            echo '<div class="bhc-review-star-picker" role="radiogroup" aria-label="Rating">';
            for ($i = 5; $i >= 1; $i--) {
                $checked = $mine && (int) $mine['rating'] === $i;
                echo '<label class="bhc-review-star-choice"><input type="radio" name="rating" value="' . $i . '"' . ($checked ? ' checked' : '') . ' required> <span aria-hidden="true">&#9733;</span><span class="screen-reader-text">' . BHC_Words::e($i === 1 ? 'reviews.stars_one' : 'reviews.stars', ['count' => $i]) . '</span></label>';
            }
            echo '</div>';
            echo '<textarea class="bhc-review-textarea" placeholder="' . esc_attr(BHC_Words::get('reviews.placeholder')) . '" rows="3">' . esc_textarea($mine['body'] ?? '') . '</textarea>';
            echo '<button type="submit" class="bhc-btn bhc-btn-secondary bhc-review-submit">' . BHC_Words::e($mine ? 'reviews.update' : 'reviews.submit') . '</button>';
            echo '<div class="bhc-review-form-result" role="status" aria-live="polite"></div>';
            echo '</fieldset></form>';
            echo '</div>';
        }

        echo '</div>';
        return ob_get_clean();
    }

    // Lesson list + progress, shared by the course page and the lesson view.
    // $current_lesson_id highlights the open lesson; null on the course page.
    public static function render_lesson_sidebar(int $course_id, int $uid, ?int $current_lesson_id = null): string {
        $lesson_ids = BHC_PostTypes::lesson_order($course_id);
        if (!$lesson_ids) return '';
        $percent = $uid ? BHC_Progress::course_percent($uid, $course_id) : 0;

        ob_start();
        echo '<nav class="bhc-course-sidebar" aria-label="Course lessons">';
        // The way back to the course is the link above the sidebar; this is just a label.
        echo '<p class="bhc-sidebar-heading" data-bhc-sidebar-heading>' . BHC_Words::e('lesson.sidebar_heading') . '</p>';
        if ($uid) {
            echo '<div class="bhc-progress-bar"><div class="bhc-progress-fill" style="width:' . (int) $percent . '%"></div></div><p class="bhc-progress-label"><span class="bhc-progress-pct">' . (int) $percent . '%</span> ' . BHC_Words::e('progress.complete') . '</p>';
        }
        echo self::render_grouped_lesson_list($course_id, $uid, $current_lesson_id, true);
        echo BHC_Downloads::render_link($course_id, 'bhc-btn bhc-sidebar-downloads', true, (int) $current_lesson_id);
        echo '</nav>';
        return ob_get_clean();
    }

    /**
     * The real profile avatar when the instructor set one, otherwise a monogram
     * (never WordPress's grey mystery-person).
     */
    private static function instructor_avatar(\WP_User $user, string $name): string {
        $has_real = class_exists('BHI_Profiles') && (int) (BHI_Profiles::get($user->ID)['avatar_id'] ?? 0) > 0;
        if ($has_real) {
            return get_avatar($user->ID, 48, '', $name, ['class' => 'bhc-course-instructor-avatar']);
        }
        $initial = function_exists('mb_substr') ? mb_substr(trim($name), 0, 1) : substr(trim($name), 0, 1);
        return '<span class="bhc-course-instructor-avatar bhc-instructor-monogram" aria-hidden="true">' . esc_html(mb_strtoupper($initial)) . '</span>';
    }

    // Hand-written excerpts only; WordPress's auto-excerpt would be step text.
    private static function lesson_description(int $lesson_id): string {
        if (!has_excerpt($lesson_id)) return '';
        return '<p class="bhc-lesson-desc">' . esc_html(get_the_excerpt($lesson_id)) . '</p>';
    }

    /** @return array{html:string, complete:bool, is_current:bool} */
    private static function render_lesson_li(int $lesson_id, int $uid, ?int $current_lesson_id, bool $is_sidebar): array {
        $open = BHC_Gate::lesson_is_open($uid, $lesson_id);
        $step_count = BHC_Steps::count($lesson_id);
        $done_count = $uid ? count(BHC_Progress::completed_steps($uid, $lesson_id)) : 0;
        $complete = $step_count > 0 && $done_count >= $step_count;
        $is_current = $is_sidebar && $current_lesson_id && (int) $lesson_id === (int) $current_lesson_id;
        $classes = trim(($complete ? 'bhc-lesson-done' : '') . (!$open ? ' bhc-lesson-locked' : '') . ($is_current ? ' bhc-lesson-current' : ''));

        $html = '<li class="' . $classes . '">';
        if ($open && $step_count === 0) {
            // Nothing to open yet: no dead-end link.
            $html .= '<span>' . esc_html(get_the_title($lesson_id)) . '</span> <span class="bhc-drip-notice">' . BHC_Words::e('lesson.coming_soon_short') . '</span>';
        } elseif ($open) {
            $html .= '<a href="' . esc_url(get_permalink($lesson_id)) . '"' . ($is_current ? ' aria-current="page"' : '') . '>' . esc_html(get_the_title($lesson_id)) . '</a>';
        } else {
            $html .= '<span>' . esc_html(get_the_title($lesson_id)) . '</span> <span class="bhc-drip-notice">&#128274;'
                . ($is_sidebar ? '' : ' ' . BHC_Gate::drip_notice($uid, $lesson_id)) . '</span>';
        }
        // Step ratio for in-progress lessons; finished lessons show the check instead.
        if (!$is_sidebar && $open && $uid && $step_count && !$complete) {
            $html .= ' <span class="bhc-lesson-progress"><b>' . (int) $done_count . '</b>/' . (int) $step_count . '</span>';
        }
        if ($complete) $html .= ' <span class="bhc-check" aria-label="' . esc_attr(BHC_Words::get('lesson.complete_title')) . '">&#10003;</span>';
        // Sidebar: a small, approximate "how much I've watched" bar on started, unfinished lessons.
        if ($is_sidebar && $open && $uid && !$complete && $step_count) {
            $watched = BHC_Progress::lesson_watched_percent($uid, $lesson_id);
            if ($watched >= 1) $html .= self::lesson_watch_bar($watched);
        }
        if (!$is_sidebar) $html .= self::lesson_description($lesson_id);
        $html .= '</li>';
        return ['html' => $html, 'complete' => $complete, 'is_current' => $is_current];
    }

    /** The sidebar's per-lesson watch bar. data-* only: Etch blanks classes on lesson markup. */
    public static function lesson_watch_bar(int $percent): string {
        $percent = max(0, min(100, $percent));
        return '<span data-bhc-lesson-watch role="img" aria-label="' . esc_attr(BHC_Words::get('lesson.watched_about', ['pct' => $percent])) . '">'
            . '<span data-bhc-lesson-watch-fill style="width:' . $percent . '%"></span></span>';
    }

    // Module groups render as <details>, open unless complete and not holding the current
    // lesson. Untitled groups render bare <li>s.
    private static function render_grouped_lesson_list(int $course_id, int $uid, ?int $current_lesson_id, bool $is_sidebar): string {
        $list_class = $is_sidebar ? 'bhc-lesson-list bhc-sidebar-lesson-list' : 'bhc-lesson-list';
        $out = '<ol class="' . $list_class . '">';
        foreach (BHC_PostTypes::grouped_lesson_order($course_id) as $group) {
            $items = '';
            $group_complete = true;
            $group_has_current = false;
            foreach ($group['lesson_ids'] as $lesson_id) {
                if (get_post_status($lesson_id) !== 'publish') continue;
                $li = self::render_lesson_li($lesson_id, $uid, $current_lesson_id, $is_sidebar);
                $items .= $li['html'];
                if (!$li['complete']) $group_complete = false;
                if ($li['is_current']) $group_has_current = true;
            }
            if ($items === '') continue;
            if ($group['title'] === '') {
                $out .= $items;
            } else {
                $open_attr = (!$group_complete || $group_has_current) ? ' open' : '';
                $out .= '<li class="bhc-module-group"><details' . $open_attr . '><summary class="bhc-module-title">' . esc_html($group['title']) . '</summary><ol class="bhc-lesson-list bhc-module-lesson-list">' . $items . '</ol></details></li>';
            }
        }
        $out .= '</ol>';
        return $out;
    }

    // "Where should this student go next", shared with the catalog card.
    public static function render_continue_cta(int $uid, int $course_id, int $percent): string {
        // WHY: "Continue" as soon as any video was watched, not only after a whole lesson is finished.
        $watched = BHC_Progress::last_watched_lesson($uid, $course_id);
        $target_lesson = $watched ?? BHC_Progress::first_incomplete_lesson($uid, $course_id);
        if ($target_lesson) {
            return '<a class="bhc-btn bhc-continue-btn" href="' . esc_url(get_permalink($target_lesson)) . '">' . BHC_Words::e($percent > 0 || $watched ? 'course.continue' : 'course.start') . '</a>';
        }
        // Nothing to resume: only offer "Review" when actually complete.
        if ($percent >= 100) {
            $lesson_ids = BHC_PostTypes::lesson_order($course_id);
            if ($lesson_ids) {
                return '<a class="bhc-btn bhc-btn-secondary bhc-continue-btn" href="' . esc_url(get_permalink($lesson_ids[0])) . '">' . BHC_Words::e('course.review') . '</a>';
            }
        }
        return '';
    }

    /**
     * Completion screen (stats, certificate, share card, next steps); '' unless completed.
     *
     * $assume_complete: for the lesson page's final-step reveal, which is rendered at page
     * load before the completing AJAX write, so is_course_completed() would still be false.
     */
    public static function render_completion_screen(int $uid, int $course_id, bool $assume_complete = false): string {
        if (!$uid || !class_exists('BHC_Progress')) return '';
        if (!$assume_complete && !BHC_Progress::is_course_completed($uid, $course_id)) return '';

        $lesson_count = BHC_PostTypes::lesson_count($course_id);
        $quizzes_passed = BHC_Progress::quizzes_passed_count($uid, $course_id);
        $quiz_average = BHC_Progress::course_quiz_average($uid, $course_id);
        $enrolled_at = BHC_Progress::enrolled_at($uid, $course_id);
        $completed_at = BHC_Progress::course_completed_at($uid, $course_id);
        $has_certificate = class_exists('BHC_Certificates') && BHC_Certificates::course_offers_certificate($course_id);
        $has_share_card = class_exists('BHC_ShareCards');
        $distinction_threshold = (int) apply_filters('bhc_certificate_distinction_threshold', 90);
        $with_distinction = $quiz_average !== null && $quiz_average >= $distinction_threshold;

        ob_start();
        // WHY: '.bhc-completion' is the selector courses.js fires confetti on.
        echo '<div class="bhc-completion">';
        echo '<div class="bhc-completion-badge" aria-hidden="true">&#127942;</div>';
        echo '<h2 class="bhc-completion-title">' . BHC_Words::e($with_distinction ? 'completion.title_distinction' : 'completion.title') . '</h2>';
        echo '<p class="bhc-completion-sub">' . BHC_Words::html('completion.sub', ['course' => '<strong>' . esc_html(get_the_title($course_id)) . '</strong>']) . '</p>';

        echo '<div class="bhc-completion-stats">';
        echo '<div class="bhc-completion-stat"><span class="bhc-completion-stat-num">' . (int) $lesson_count . '</span><span class="bhc-completion-stat-label">' . BHC_Words::e($lesson_count === 1 ? 'completion.lessons_one' : 'completion.lessons') . '</span></div>';
        if ($quizzes_passed > 0) {
            echo '<div class="bhc-completion-stat"><span class="bhc-completion-stat-num">' . (int) $quizzes_passed . '</span><span class="bhc-completion-stat-label">' . BHC_Words::e($quizzes_passed === 1 ? 'completion.quizzes_one' : 'completion.quizzes') . '</span></div>';
        }
        if ($enrolled_at && $completed_at) {
            $days = max(1, (int) round((strtotime($completed_at) - strtotime($enrolled_at)) / DAY_IN_SECONDS));
            echo '<div class="bhc-completion-stat"><span class="bhc-completion-stat-num">' . $days . '</span><span class="bhc-completion-stat-label">' . BHC_Words::e($days === 1 ? 'completion.days_one' : 'completion.days') . '</span></div>';
        }
        echo '</div>';

        if ($has_certificate || $has_share_card) {
            echo '<div class="bhc-completion-actions">';
            if ($has_certificate) {
                echo '<a class="bhc-btn bhc-btn-primary" href="' . esc_url(BHC_Certificates::download_url($course_id)) . '">' . BHC_Words::e($with_distinction ? 'completion.certificate_distinction' : 'completion.certificate') . '</a>';
            }
            if ($has_share_card) {
                // download attribute saves the PNG directly.
                echo '<a class="bhc-btn bhc-btn-secondary" href="' . esc_url(BHC_ShareCards::card_url($uid, $course_id)) . '" target="_blank" rel="noopener" download>' . BHC_Words::e('completion.share_image') . '</a>';
            }
            echo '</div>';
        }
        // Show the share card inline.
        if ($has_share_card) {
            echo '<img class="bhc-completion-share-preview" src="' . esc_url(BHC_ShareCards::card_url($uid, $course_id)) . '" alt="' . esc_attr(get_the_title($course_id)) . ' completion share card" loading="lazy">';
        }

        echo '<div class="bhc-completion-next-steps">';
        $archive_url = get_post_type_archive_link('bh_course');
        if ($archive_url) echo '<a href="' . esc_url($archive_url) . '">' . BHC_Words::e('completion.browse_more') . '</a>';
        echo (class_exists('BHC_Reviews') && BHC_Reviews::enabled_for($course_id))
            ? ' &middot; <a href="#bhc-reviews">' . BHC_Words::e('completion.leave_review') . '</a>'
            : ' &middot; <a href="' . esc_url((string) get_permalink($course_id)) . '#bhc-feedback">' . BHC_Words::e('completion.send_feedback') . '</a>';
        echo '</div>';
        echo '</div>';
        return ob_get_clean();
    }

    /**
     * One-time orientation on first enrollment, showing the real syllabus.
     */
    /** @param array<int, int> $lesson_ids */
    private static function render_orientation_screen(int $uid, int $course_id, array $lesson_ids): string {
        ob_start();
        echo '<div class="bhc-orientation">';
        echo '<p class="bhc-orientation-eyebrow">' . BHC_Words::e('orientation.eyebrow') . '</p>';
        echo '<h2 class="bhc-orientation-title">' . BHC_Words::e('orientation.title') . '</h2>';
        $content = get_post_field('post_content', $course_id);
        if ($content) {
            echo '<div class="bhc-orientation-description">' . wp_kses_post(get_the_excerpt($course_id) ?: wp_trim_words(wp_strip_all_tags($content), 40)) . '</div>';
        }
        if ($lesson_ids) {
            echo '<ol class="bhc-lesson-list bhc-orientation-syllabus">';
            foreach ($lesson_ids as $lesson_id) {
                if (get_post_status($lesson_id) !== 'publish') continue;
                echo '<li><span>' . esc_html(get_the_title($lesson_id)) . '</span></li>';
            }
            echo '</ol>';
        }
        // first_incomplete_lesson() so "Start" never links to a drip-locked lesson.
        $start_lesson = BHC_Progress::first_incomplete_lesson($uid, $course_id);
        if ($start_lesson) {
            echo '<a class="bhc-btn bhc-orientation-start" href="' . esc_url(get_permalink($start_lesson)) . '">' . BHC_Words::e('course.start') . '</a>';
        }
        echo '</div>';
        return ob_get_clean();
    }
}
