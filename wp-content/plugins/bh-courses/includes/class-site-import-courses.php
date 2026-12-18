<?php
if (!defined('ABSPATH')) exit;

/**
 * Courses and lessons in core's "Match a Local export": which of their settings travel, and how
 * the ids inside them (lessons, course page, downloads, step files) become the live site's.
 * Selling links (store product, tiers) and the instructor stay as the live site has them.
 */
class BHC_Site_Import {
    const COURSE_META = [
        '_bhc_lesson_order', '_bhc_page_id', '_bhc_downloads', '_thumbnail_id', '_bhc_purchase_price_cents',
        '_bhc_certificate_enabled', '_bhc_certificate_signature', '_bhc_comments_enabled', '_bhc_reviews_enabled',
        '_bhc_leaderboard_enabled', '_bhc_credits', '_bhc_difficulty', '_bhc_duration_note', '_bhc_share_card_style',
        '_bhc_show_in_menu', '_bhc_menu_label', '_bhc_landing_faq', '_bhc_landing_tagline', '_bhc_landing_testimonials', '_bhc_landing_video',
    ];
    const LESSON_META = ['_bhc_course_id', '_bhc_steps', '_bhc_module_title', '_bhc_available_after_days', '_bhc_available_on_date', '_bhc_instructor_note', '_thumbnail_id'];

    public static function init(): void {
        add_filter('ous_site_import_post_types', [self::class, 'register']);
        add_action('ous_site_import_undone', [self::class, 'resync_prices']);
    }

    /**
     * @param mixed $types
     * @return array<string, array<string, mixed>>
     */
    public static function register($types): array {
        $types = is_array($types) ? $types : [];
        $types['bh_course'] = [
            'label' => BHC_Words::get('admin.site_import.group_courses'),
            'meta'  => self::COURSE_META,
            'map'   => [self::class, 'map_course'],
            'files' => [self::class, 'course_files'],
            'after' => [self::class, 'sync_price'],
        ];
        $types['bh_lesson'] = [
            'label'  => BHC_Words::get('admin.site_import.group_lessons'),
            'meta'   => self::LESSON_META,
            'map'    => [self::class, 'map_lesson'],
            'files'  => [self::class, 'lesson_files'],
            'parent' => '_bhc_course_id',
        ];
        return $types;
    }

    /**
     * @param array<string, mixed> $meta
     * @param OUS_Site_Import_Ids $ids
     * @return array<string, mixed>
     */
    public static function map_course(array $meta, $ids): array {
        if (isset($meta['_bhc_lesson_order']) && is_array($meta['_bhc_lesson_order'])) {
            $meta['_bhc_lesson_order'] = array_values(array_filter(array_map(fn($id) => $ids->post((int) $id), $meta['_bhc_lesson_order'])));
        }
        // WHY: a 0 here can just mean the price was typed elsewhere; it must never stop live selling the course.
        if (isset($meta['_bhc_purchase_price_cents']) && (int) $meta['_bhc_purchase_price_cents'] <= 0) unset($meta['_bhc_purchase_price_cents']);
        self::map_one($meta, '_bhc_page_id', [$ids, 'post']);
        self::map_one($meta, '_thumbnail_id', [$ids, 'media']);
        if (isset($meta['_bhc_downloads']) && is_array($meta['_bhc_downloads'])) {
            $rows = [];
            foreach ($meta['_bhc_downloads'] as $row) {
                if (!is_array($row)) continue;
                $file = $ids->media((int) ($row['attachment_id'] ?? 0));
                if (!$file) continue;
                $row['attachment_id'] = $file;
                if (!empty($row['lesson_id'])) $row['lesson_id'] = $ids->post((int) $row['lesson_id']);
                $rows[] = $row;
            }
            $meta['_bhc_downloads'] = $rows;
        }
        return $meta;
    }

    /**
     * @param array<string, mixed> $meta
     * @param OUS_Site_Import_Ids $ids
     * @return array<string, mixed>
     */
    public static function map_lesson(array $meta, $ids): array {
        if (isset($meta['_bhc_course_id'])) $meta['_bhc_course_id'] = (string) $ids->post((int) $meta['_bhc_course_id']);
        self::map_one($meta, '_thumbnail_id', [$ids, 'media']);
        if (isset($meta['_bhc_steps']) && is_array($meta['_bhc_steps'])) {
            $meta['_bhc_steps'] = array_map(fn($step) => is_array($step) ? self::map_step_files($step, [$ids, 'media']) : $step, $meta['_bhc_steps']);
        }
        return $meta;
    }

    /**
     * One id setting swapped for this site's; left out (live keeps its own) when there's no match.
     * @param array<string, mixed> $meta
     */
    private static function map_one(array &$meta, string $key, callable $map): void {
        if (!isset($meta[$key])) return;
        $id = (int) $map((int) $meta[$key]);
        if ($id) $meta[$key] = (string) $id;
        else unset($meta[$key]);
    }

    /**
     * Every file id in a step (picture, resource, uploaded video, before/after audio) run through $map.
     * @param array<string, mixed> $step
     * @return array<string, mixed>
     */
    public static function map_step_files(array $step, callable $map): array {
        foreach ($step as $k => $v) {
            if (in_array($k, ['attachment_id', 'attachment_id_a', 'attachment_id_b'], true)) $step[$k] = (int) $map((int) $v);
            elseif ($k === 'attachment_ids' && is_array($v)) $step[$k] = array_values(array_filter(array_map(fn($id) => (int) $map((int) $id), $v)));
        }
        return $step;
    }

    /**
     * @param array<string, mixed> $meta
     * @return int[]
     */
    public static function course_files(array $meta): array {
        $ids = [(int) ($meta['_thumbnail_id'] ?? 0)];
        foreach ((array) ($meta['_bhc_downloads'] ?? []) as $row) $ids[] = (int) (is_array($row) ? ($row['attachment_id'] ?? 0) : 0);
        return array_values(array_filter($ids));
    }

    /**
     * @param array<string, mixed> $meta
     * @return int[]
     */
    public static function lesson_files(array $meta): array {
        $ids = [(int) ($meta['_thumbnail_id'] ?? 0)];
        foreach ((array) ($meta['_bhc_steps'] ?? []) as $step) {
            if (!is_array($step)) continue;
            self::map_step_files($step, function (int $id) use (&$ids): int { $ids[] = $id; return $id; });
        }
        return array_values(array_filter($ids));
    }

    /** The course's store product follows the price that came over (same path as the course screen). */
    public static function sync_price(int $course_id): void {
        if (get_post_type($course_id) !== 'bh_course' || !class_exists('BHC_Gate')) return;
        $cents = BHC_Gate::purchase_price_cents($course_id);
        if ($cents > 0) BHC_Gate::set_purchase_price($course_id, $cents);
    }

    /** @param int[] $ids posts Undo put back */
    public static function resync_prices($ids): void {
        foreach ((array) $ids as $id) self::sync_price((int) $id);
    }
}
