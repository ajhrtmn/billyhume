<?php
if (!defined('ABSPATH')) exit;

/**
 * Course and lesson TEXT for Debug Tools -> Copy settings between sites: course titles,
 * descriptions, excerpts and text fields, and the text inside lesson steps. Matched by slug,
 * so it works when the two sites number their posts differently. Files, pictures and videos
 * are never touched: a lesson whose steps differ between the sites is skipped, not merged.
 */
class BHC_Text_Transfer {
    // Course text fields kept in post meta (Course Details / Sales page boxes).
    const COURSE_META = ['_bhc_duration_note', '_bhc_menu_label', '_bhc_credits', '_bhc_landing_tagline', '_bhc_landing_testimonials', '_bhc_landing_faq', '_bhc_certificate_signature'];

    // Per step type, the attributes that are text. Everything else (file ids, video ids) stays.
    const STEP_TEXT = [
        'bhc/text'          => ['content'],
        'bhc/image'         => ['caption'],
        'bhc/video'         => ['caption', 'chapters'],
        'bhc/resource'      => ['label', 'description'],
        'bhc/callout'       => ['content', 'variant'],
        'bhc/checklist'     => ['title', 'items'],
        'bhc/chord-chart'   => ['title', 'content'],
        'bhc/audio-compare' => ['label_a', 'label_b', 'caption'],
        'bhc/quiz'          => ['passing_score', 'max_attempts', 'shuffle_questions', 'shuffle_choices'],
        'bhc/quiz-question' => ['question', 'choices', 'correct_index'],
    ];

    // WHY: pictures in a description point at this site's address; the other site swaps in its own.
    const SITE_TOKEN = '{{bh-site}}';

    public static function init(): void {
        add_filter('bh_settings_transfer', [self::class, 'transfer_source']);
    }

    /**
     * @param array<string, array<string, mixed>> $sources
     * @return array<string, array<string, mixed>>
     */
    public static function transfer_source($sources): array {
        $sources = is_array($sources) ? $sources : [];
        $sources['course_text'] = [
            'label' => BHC_Words::get('admin.text_transfer.label'),
            'export' => [self::class, 'export'], 'import' => [self::class, 'import'], 'restore' => [self::class, 'restore'],
        ];
        return $sources;
    }

    /** @return array<string, array<string, mixed>> */
    public static function export(): array {
        $site = untrailingslashit(home_url());
        $out = ['courses' => [], 'lessons' => []];
        foreach (self::posts('bh_course') as $p) {
            $meta = [];
            foreach (self::COURSE_META as $k) $meta[$k] = (string) get_post_meta($p->ID, $k, true);
            $out['courses'][$p->post_name] = [
                'title' => $p->post_title, 'excerpt' => $p->post_excerpt,
                'content' => str_replace($site, self::SITE_TOKEN, $p->post_content), 'meta' => $meta,
            ];
        }
        foreach (self::posts('bh_lesson') as $p) {
            $out['lessons'][$p->post_name] = [
                'title' => $p->post_title, 'excerpt' => $p->post_excerpt,
                'steps' => self::lesson_text($p->post_content),
            ];
        }
        return $out;
    }

    /**
     * @param array<string, mixed> $data
     * @return array{backup: array<string, mixed>, notes: string[]}
     */
    public static function import(array $data): array {
        $site = untrailingslashit(home_url());
        $backup = [];
        $skipped = [];
        foreach ((array) ($data['courses'] ?? []) as $slug => $c) {
            $post = self::find('bh_course', (string) $slug);
            if (!$post || !is_array($c)) { $skipped[] = BHC_Words::get('admin.text_transfer.not_here', ['name' => (string) ($c['title'] ?? $slug)]); continue; }
            $content = str_replace(self::SITE_TOKEN, $site, (string) ($c['content'] ?? ''));
            $fields = [
                'post_title' => sanitize_text_field((string) ($c['title'] ?? $post->post_title)),
                'post_excerpt' => sanitize_textarea_field((string) ($c['excerpt'] ?? '')),
                'post_content' => current_user_can('unfiltered_html') ? $content : wp_kses_post($content),
            ];
            $meta = [];
            foreach (self::COURSE_META as $k) {
                if (isset($c['meta'][$k])) $meta[$k] = sanitize_textarea_field((string) $c['meta'][$k]);
            }
            $before = self::snapshot($post, true);
            if (!self::changed($post, $fields) && !array_diff_assoc($meta, (array) $before['meta'])) continue;
            $backup[$post->ID] = $before;
            wp_update_post(wp_slash(['ID' => $post->ID] + $fields));
            foreach ($meta as $k => $v) update_post_meta($post->ID, $k, $v);
        }
        foreach ((array) ($data['lessons'] ?? []) as $slug => $l) {
            $post = self::find('bh_lesson', (string) $slug);
            if (!$post || !is_array($l)) { $skipped[] = BHC_Words::get('admin.text_transfer.not_here', ['name' => (string) ($l['title'] ?? $slug)]); continue; }
            $content = self::overlay($post->post_content, (array) ($l['steps'] ?? []));
            if ($content === null) $skipped[] = BHC_Words::get('admin.text_transfer.steps_differ', ['lesson' => (string) ($l['title'] ?? $slug)]);
            $fields = ['post_title' => sanitize_text_field((string) ($l['title'] ?? $post->post_title)), 'post_excerpt' => sanitize_textarea_field((string) ($l['excerpt'] ?? ''))];
            if ($content !== null) $fields['post_content'] = $content;
            if (!self::changed($post, $fields)) continue;
            $backup[$post->ID] = self::snapshot($post, false);
            // Saving re-derives the lesson's steps from post_content (BHC_ContentBridge).
            wp_update_post(wp_slash(['ID' => $post->ID] + $fields));
        }
        $notes = [BHC_Words::get('admin.text_transfer.changed', ['count' => count($backup)])];
        if ($skipped) $notes[] = BHC_Words::get('admin.text_transfer.skipped', ['items' => implode('; ', $skipped)]);
        return ['backup' => $backup, 'notes' => $notes];
    }

    /** @param mixed $backup post id => what it held before the import */
    public static function restore($backup): void {
        foreach ((array) $backup as $id => $b) {
            if (!is_array($b) || !get_post((int) $id)) continue;
            wp_update_post(wp_slash(['ID' => (int) $id, 'post_title' => (string) $b['title'], 'post_excerpt' => (string) $b['excerpt'], 'post_content' => (string) $b['content']]));
            foreach ((array) ($b['meta'] ?? []) as $k => $v) update_post_meta((int) $id, (string) $k, $v);
        }
    }

    /* ---------------- helpers ---------------- */

    /** @return \WP_Post[] */
    private static function posts(string $type): array {
        return get_posts(['post_type' => $type, 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'numberposts' => -1]);
    }

    private static function find(string $type, string $slug): ?\WP_Post {
        $found = get_posts(['post_type' => $type, 'name' => $slug, 'post_status' => ['publish', 'draft', 'pending', 'private', 'future'], 'numberposts' => 1]);
        return $found ? $found[0] : null;
    }

    /** @param array<string, string> $fields */
    private static function changed(\WP_Post $post, array $fields): bool {
        foreach ($fields as $k => $v) if ((string) $post->$k !== $v) return true;
        return false;
    }

    /** @return array<string, mixed> */
    private static function snapshot(\WP_Post $post, bool $with_meta): array {
        $b = ['title' => $post->post_title, 'excerpt' => $post->post_excerpt, 'content' => $post->post_content];
        if ($with_meta) foreach (self::COURSE_META as $k) $b['meta'][$k] = (string) get_post_meta($post->ID, $k, true);
        return $b;
    }

    /**
     * A lesson's text, as export() writes it.
     * @return array<int, array<string, mixed>>
     */
    public static function lesson_text(string $content): array {
        return self::text_tree(self::blocks($content));
    }

    /**
     * Lesson post_content with $steps' text laid over it: the same string when nothing
     * changed, null when the steps differ between the sites.
     * @param array<int, array<string, mixed>> $steps
     */
    public static function overlay(string $content, array $steps): ?string {
        $changed = false;
        $merged = self::merge(parse_blocks($content), $steps, $changed);
        if ($merged === null) return null;
        return $changed ? serialize_blocks($merged) : $content;
    }

    /**
     * The lesson's step blocks (parse_blocks() also returns the blank space between them).
     * @return array<int, array<string, mixed>>
     */
    private static function blocks(string $content): array {
        return array_values(array_filter(parse_blocks($content), fn($b) => strpos((string) ($b['blockName'] ?? ''), 'bhc/') === 0));
    }

    /**
     * Just the step types and their text, in order.
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    private static function text_tree(array $blocks): array {
        $out = [];
        foreach ($blocks as $b) {
            $type = (string) ($b['blockName'] ?? '');
            $text = array_intersect_key((array) ($b['attrs'] ?? []), array_flip(self::STEP_TEXT[$type] ?? []));
            $out[] = ['type' => $type, 'text' => $text, 'children' => self::text_tree(self::step_blocks((array) ($b['innerBlocks'] ?? [])))];
        }
        return $out;
    }

    /**
     * @param array<int, array<string, mixed>> $blocks
     * @return array<int, array<string, mixed>>
     */
    private static function step_blocks(array $blocks): array {
        return array_values(array_filter($blocks, fn($b) => strpos((string) ($b['blockName'] ?? ''), 'bhc/') === 0));
    }

    /**
     * This site's parsed blocks with the other site's text laid over their text attributes only
     * (video ids, files and anything else stay exactly as they are), or null when the two
     * lessons don't have the same steps in the same order (then nothing is guessed).
     * @param array<int, array<string, mixed>> $blocks parse_blocks() output, blank space included
     * @param array<int, array<string, mixed>> $text
     * @return array<int, array<string, mixed>>|null
     */
    private static function merge(array $blocks, array $text, bool &$changed): ?array {
        $steps = array_keys(array_filter($blocks, fn($b) => strpos((string) ($b['blockName'] ?? ''), 'bhc/') === 0));
        if (count($steps) !== count($text)) return null;
        foreach ($steps as $n => $i) {
            $type = (string) $blocks[$i]['blockName'];
            if (!is_array($text[$n] ?? null) || ($text[$n]['type'] ?? '') !== $type) return null;
            $attrs = (array) ($blocks[$i]['attrs'] ?? []);
            foreach (self::STEP_TEXT[$type] ?? [] as $attr) {
                $new = (array) ($text[$n]['text'] ?? []);
                if (array_key_exists($attr, $new)) {
                    $value = self::clean($new[$attr]);
                    if (($attrs[$attr] ?? null) !== $value) { $attrs[$attr] = $value; $changed = true; }
                } elseif (array_key_exists($attr, $attrs)) {
                    unset($attrs[$attr]);
                    $changed = true;
                }
            }
            $blocks[$i]['attrs'] = $attrs;
            $inner = self::merge((array) ($blocks[$i]['innerBlocks'] ?? []), (array) ($text[$n]['children'] ?? []), $changed);
            if ($inner === null) return null;
            $blocks[$i]['innerBlocks'] = $inner;
        }
        return $blocks;
    }

    /**
     * @param mixed $v
     * @return mixed
     */
    private static function clean($v) {
        if (is_array($v)) return array_map([self::class, 'clean'], $v);
        // WHY: kses turns "&" into "&amp;", so text would look changed on every copy; admins who
        // may post raw HTML anyway get it as written.
        if (is_string($v)) return current_user_can('unfiltered_html') ? $v : wp_kses_post($v);
        return is_scalar($v) ? $v : null;
    }
}
