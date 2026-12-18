<?php
if (!defined('ABSPATH')) exit;

/**
 * "My Courses" panel for BHI_Portal (`bhi_portal_panels`): every course the user is
 * enrolled in, with completion percent and a link to continue.
 */
class BHC_PortalPanel {
    public static function init(): void {
        add_filter('bhi_portal_panels', [self::class, 'register_panel']);
        add_filter('bhi_user_bar_links', [self::class, 'register_user_bar_link']);
        add_filter('bhi_portal_default_panel', [self::class, 'default_panel_for_students'], 10, 2);
        // Both hooks come from bh-monetization-woo; they never fire when it's inactive.
        add_action('bhm_entitlement_granted', [self::class, 'enroll_on_purchase'], 10, 4);
        add_filter('bhm_post_purchase_redirect', [self::class, 'redirect_after_course_purchase'], 10, 2);
        add_filter('bhm_send_entitlement_notice', [self::class, 'skip_generic_purchase_notice'], 10, 4);
    }

    /** A course purchase already gets the "Enrolled" notice, so the generic one would repeat it. */
    public static function skip_generic_purchase_notice(bool $send, int $user_id, string $type, string $scope): bool {
        return ($type === 'purchase' && $scope === 'course') ? false : $send;
    }

    /** Anyone enrolled in a course opens /account/ on My Courses. */
    public static function default_panel_for_students(string $default, int $user_id): string {
        return $user_id && self::enrolled_course_ids($user_id) ? 'courses' : $default;
    }

    /**
     * WHY: My Courses lists enrollments, which otherwise only start on a first visit, so a
     * buyer would land on an empty tab right after paying.
     */
    public static function enroll_on_purchase(int $user_id, string $type, string $scope, int $object_id): void {
        if ($type !== 'purchase' || $scope !== 'course' || get_post_type($object_id) !== 'bh_course') return;
        if (class_exists('BHC_Progress')) BHC_Progress::enroll_if_needed($user_id, $object_id);
    }

    /** @param array<string, array<int, int>> $purchased post type => object ids */
    public static function redirect_after_course_purchase(string $target, array $purchased): string {
        if ($target !== '' || empty($purchased['bh_course']) || !class_exists('BHI_Portal')) return $target;
        return home_url('/' . BHI_Portal::REWRITE_SLUG . '/courses/');
    }

    // User-bar quick link only when there's a course in progress: the most recently
    // enrolled, incomplete one.
    /**
     * @param array<int, array<string, mixed>> $links
     * @return array<int, array<string, mixed>>
     */
    public static function register_user_bar_link($links): array {
        $user_id = get_current_user_id();
        if (!$user_id || !class_exists('BHC_Progress')) return $links;

        foreach (self::enrolled_course_ids($user_id) as $course_id) {
            $course = get_post($course_id);
            if (!$course || $course->post_status !== 'publish') continue;
            if (BHC_Progress::is_course_completed($user_id, $course_id)) continue;
            // WHY: enrollment outlives tier access, so check access before linking into a paywall.
            if (!class_exists('BHC_Gate') || !BHC_Gate::user_can_access_course($user_id, $course_id)) continue;

            $percent = BHC_Progress::course_percent($user_id, $course_id);
            $next_lesson = BHC_Progress::first_incomplete_lesson($user_id, $course_id);
            $links[] = [
                'label' => BHC_Words::get('admin.portal_panel.continue') . ' ' . $course->post_title,
                'url' => $next_lesson ? get_permalink($next_lesson) : get_permalink($course_id),
                'meta' => $percent . '%',
                'key' => 'bhc-course-' . $course_id, // courses.ts updates the percent as steps are done

            ];
            break; // one link only
        }
        return $links;
    }

    /**
     * @param array<int, array<string, mixed>> $panels
     * @return array<int, array<string, mixed>>
     */
    public static function register_panel($panels): array {
        $panels[] = [
            'id' => 'courses',
            'label' => BHC_Words::get('portal.tab'),
            'icon' => 'dashicons-welcome-learn-more',
            'render' => [self::class, 'render'],
            'priority' => 30,
        ];
        return $panels;
    }

    // Achievement badges; nothing rendered until one is earned.
    private static function render_achievements(int $user_id): void {
        if (!class_exists('BHC_Achievements')) return;
        $earned = BHC_Achievements::all_for_user($user_id);
        if (!$earned) return;

        echo '<h3 class="bhi-portal-achievements-heading">' . BHC_Words::e('portal.achievements') . '</h3>';
        echo '<div class="bhi-portal-achievements">';
        foreach ($earned as $row) {
            $meta = BHC_Achievements::LABELS[$row['achievement_key']] ?? null;
            if (!$meta) continue;
            echo '<span class="bhi-achievement-badge" title="' . esc_attr($meta['description']) . '">'
               . '<span class="dashicons dashicons-awards"></span> ' . esc_html($meta['label'])
               . '</span>';
        }
        echo '</div>';
    }

    /**
     * In-progress courses first (most recently worked on), then not started, then finished,
     * so "Continue" means the course the student was actually in.
     * @return array<int, int>
     */
    private static function enrolled_course_ids(int $user_id): array {
        global $wpdb;
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT e.course_id, e.enrolled_at, MAX(p.completed_at) AS last_activity
             FROM " . BHC_Tables::enrollments() . " e
             LEFT JOIN {$wpdb->postmeta} pm ON pm.meta_key = '_bhc_course_id' AND pm.meta_value = e.course_id
             LEFT JOIN " . BHC_Tables::progress() . " p ON p.lesson_id = pm.post_id AND p.user_id = e.user_id
             WHERE e.user_id = %d
             GROUP BY e.course_id, e.enrolled_at",
            $user_id
        ), ARRAY_A);
        $rank = function (array $r) use ($user_id): int {
            if (!$r['last_activity']) return 1;
            return class_exists('BHC_Progress') && BHC_Progress::is_course_completed($user_id, (int) $r['course_id']) ? 2 : 0;
        };
        usort($rows, function ($a, $b) use ($rank) {
            return [$rank($a), $b['last_activity'] ?: $b['enrolled_at']] <=> [$rank($b), $a['last_activity'] ?: $a['enrolled_at']];
        });
        return array_map(fn($r) => (int) $r['course_id'], $rows);
    }

    public static function render(): void {
        $user_id = get_current_user_id();
        echo '<h1>' . BHC_Words::e('portal.heading') . '</h1>';

        if (!class_exists('BHC_Progress')) {
            echo '<p>' . BHC_Words::e('portal.unavailable') . '</p>';
            return;
        }

        self::render_achievements($user_id);

        $course_ids = self::enrolled_course_ids($user_id);
        if (!$course_ids) {
            echo '<div class="bhi-portal-empty">'
               . '<span class="dashicons dashicons-welcome-learn-more"></span>'
               . '<p>' . BHC_Words::e('portal.none') . '</p>'
               . '<a class="button" href="' . esc_url(home_url('/courses/')) . '">' . BHC_Words::e('portal.browse') . '</a>'
               . '</div>';
            return;
        }

        echo '<div class="bhi-portal-course-list">';
        foreach ($course_ids as $course_id) {
            $course = get_post($course_id);
            if (!$course || $course->post_status !== 'publish') continue;

            $percent = BHC_Progress::course_percent($user_id, $course_id);
            $completed = BHC_Progress::is_course_completed($user_id, $course_id);
            // Enrollment outlives tier access, so show locked framing instead of a dead-end Continue.
            $accessible = !class_exists('BHC_Gate') || BHC_Gate::user_can_access_course($user_id, $course_id);

            echo '<div class="bhi-portal-course-card">';
            // The course logo when it has one (course-logo-<slug>-card.png if made, else the main
            // logo); its alt text carries the name, so no title under it. Else photo + title.
            $logo = class_exists('BHC_Sales_Page') ? BHC_Sales_Page::logo_img((int) $course_id, 'card') : '';
            if ($logo !== '') {
                echo '<div class="bhi-portal-course-thumb" data-bhc-card-logo>' . $logo . '</div>';
            } elseif (has_post_thumbnail($course_id)) {
                echo '<div class="bhi-portal-course-thumb">' . get_the_post_thumbnail($course_id, 'medium') . '</div>';
            } else {
                echo '<div class="bhi-portal-course-thumb bhi-portal-course-thumb-placeholder" aria-hidden="true"></div>';
            }
            if ($logo === '') echo '<h3>' . esc_html($course->post_title) . '</h3>';
            // The % is a designed .bhi-datum figure at the end of the track.
            echo '<div class="bhi-progress-row">';
            echo '<div class="bhi-portal-progress-bar"><div class="bhi-portal-progress-fill" style="width:' . (int) $percent . '%;"></div></div>';
            echo '<span class="bhi-datum bhi-progress-figure"><span class="bhi-datum-value">' . (int) $percent . '%</span>'
                . '<span class="bhi-datum-label">' . BHC_Words::e($completed ? 'portal.complete' : 'portal.done') . '</span></span>';
            echo '</div>';
            if (!$accessible) {
                echo '<p class="bhi-portal-course-locked">&#128274; ' . BHC_Words::html('portal.lapsed', ['link' => '<a href="' . esc_url((string) get_permalink($course_id)) . '">' . BHC_Words::e('portal.lapsed_link') . '</a>']) . '</p>';
            } else {
                // Same Start / Continue / Review rule as the catalog card.
                $cta = class_exists('BHC_Render_Course') ? BHC_Render_Course::render_continue_cta($user_id, $course_id, (int) $percent) : '';
                // Billy's call: no Downloads link here; it's in every lesson's sidebar and on the course page.
                echo '<p class="bhi-portal-course-actions">' . ($cta !== '' ? $cta : '<a class="bhc-btn bhc-continue-btn" href="' . esc_url((string) get_permalink($course_id)) . '">' . BHC_Words::e('portal.view_course') . '</a>') . '</p>';
            }
            echo '</div>';
        }
        echo '</div>';
    }
}
