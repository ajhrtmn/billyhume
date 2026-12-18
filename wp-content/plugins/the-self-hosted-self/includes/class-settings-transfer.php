<?php
if (!defined('ABSPATH')) exit;

/**
 * Copy settings between sites (Debug Tools -> Copy settings between sites): exports the
 * settings that live in the database, not the code (wording changes, Design Suite, the Sales
 * Page...), with the images they use, to one file; importing it on another site restores them.
 * Plugins add their own options through the bh_settings_transfer filter.
 */
class OUS_Settings_Transfer {
    const FORMAT = 'bh-settings/1';
    const BACKUP = 'ous_settings_transfer_backup';
    const MAX_BYTES = 40 * 1024 * 1024;

    public static function init(): void {
        add_filter('ous_debug_tools', [self::class, 'register_debug_section']);
        add_filter('bh_settings_transfer', [self::class, 'core_sources'], 5);
    }

    /**
     * @param mixed $sources
     * @return array<string, array<string, mixed>>
     */
    public static function core_sources($sources): array {
        $sources = is_array($sources) ? $sources : [];
        $sources['words'] = ['label' => OUS_Words::get('admin.settings_transfer.words'), 'option' => BH_Props::OPTION];
        $sources['design'] = ['label' => OUS_Words::get('admin.settings_transfer.design'), 'option' => 'bhy_style_settings', 'sanitize' => [self::class, 'clean_design'], 'image_paths' => ['brand_logo_id']];
        return $sources;
    }

    /**
     * Each source: label, option (name), image_paths (dot paths to attachment ids; * matches any key),
     * optional sanitize (callable(array): array; default: every string through wp_kses_post),
     * optional export_map / import_map (callable(array): array; import_map returns [value, notes]) to swap
     * this site's post ids for something both sites share, such as the post's address name.
     * Or, for data that isn't one option: export (callable(): array), import (callable(array):
     * array{backup:mixed, notes:string[]}) and restore (callable(mixed): void) for Undo.
     * @return array<string, array<string, mixed>>
     */
    public static function sources(): array {
        $s = apply_filters('bh_settings_transfer', []);
        return is_array($s) ? $s : [];
    }

    /* ---------------- export ---------------- */

    /** @return array<string, mixed> */
    public static function build_export(): array {
        $options = [];
        $images = [];
        foreach (self::sources() as $key => $src) {
            if (is_callable($src['export'] ?? null)) {
                $options[$key] = (array) call_user_func($src['export']);
                continue;
            }
            $value = get_option((string) $src['option'], null);
            if ($value === null || $value === false) continue;
            if (is_array($value) && is_callable($src['export_map'] ?? null)) $value = (array) call_user_func($src['export_map'], $value);
            $options[$key] = $value;
            if (!is_array($value)) continue;
            foreach (self::image_ids($value, (array) ($src['image_paths'] ?? [])) as $id) {
                if (isset($images[$id])) continue;
                $file = get_attached_file($id);
                if (!$file || !is_readable($file)) continue;
                $images[$id] = [
                    'filename' => wp_basename($file),
                    'mime'     => (string) get_post_mime_type($id),
                    'title'    => get_the_title($id),
                    'data'     => base64_encode((string) file_get_contents($file)),
                ];
            }
        }
        return ['format' => self::FORMAT, 'site' => home_url(), 'exported' => gmdate('c'), 'options' => $options, 'images' => $images, 'files' => self::upload_files($options)];
    }

    private static function send_export(): void {
        $json = (string) wp_json_encode(self::build_export());
        nocache_headers();
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="billyhume-settings-' . gmdate('Y-m-d') . '.json"');
        header('Content-Length: ' . strlen($json));
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- a JSON file download, not HTML.
        exit;
    }

    /* ---------------- import ---------------- */

    /**
     * Applies an export: new copies of its images, their ids swapped into the settings, then
     * the settings saved. The values replaced are kept so one Undo puts them back.
     * @param array<string, mixed> $data
     * @return string|\WP_Error summary
     */
    public static function apply_import(array $data) {
        if (($data['format'] ?? '') !== self::FORMAT || !is_array($data['options'] ?? null)) {
            return new WP_Error('bh_transfer_format', OUS_Words::get('admin.settings_transfer.bad_file'));
        }
        $sources = self::sources();
        $map = self::import_images(is_array($data['images'] ?? null) ? $data['images'] : []);
        $file_count = self::import_upload_files(is_array($data['files'] ?? null) ? $data['files'] : []);

        $backup = ['saved' => time(), 'options' => [], 'custom' => []];
        $done = [];
        $notes = [];
        foreach ($data['options'] as $key => $value) {
            if (!isset($sources[$key]) || !is_array($value)) continue;
            $src = $sources[$key];
            if (is_callable($src['import'] ?? null)) {
                $result = (array) call_user_func($src['import'], $value);
                $backup['custom'][$key] = $result['backup'] ?? null;
                $notes = array_merge($notes, array_map('strval', (array) ($result['notes'] ?? [])));
                $done[] = (string) $src['label'];
                continue;
            }
            $value = is_callable($src['sanitize'] ?? null) ? (array) call_user_func($src['sanitize'], $value) : self::clean($value);
            $value = self::remap_images($value, (array) ($src['image_paths'] ?? []), $map);
            if (is_callable($src['import_map'] ?? null)) {
                [$value, $mapped_notes] = array_pad((array) call_user_func($src['import_map'], $value), 2, []);
                $value = (array) $value;
                $notes = array_merge($notes, array_map('strval', (array) $mapped_notes));
            }
            $backup['options'][(string) $src['option']] = get_option((string) $src['option'], null);
            update_option((string) $src['option'], $value);
            $done[] = (string) $src['label'];
        }
        if (!$done) return new WP_Error('bh_transfer_empty', OUS_Words::get('admin.settings_transfer.nothing'));
        update_option(self::BACKUP, $backup, false);
        if (class_exists('BHC_Words')) do_action('bh_props_changed', '*', '*');
        if (class_exists('OUS_Audit')) OUS_Audit::log('settings_imported', 'settings', 0, ['from' => (string) ($data['site'] ?? ''), 'parts' => $done, 'images' => count($map) + $file_count]);
        $summary = OUS_Words::get('admin.settings_transfer.imported', ['parts' => implode(', ', $done), 'images' => count($map) + $file_count]);
        return $notes ? $summary . ' ' . implode(' ', $notes) : $summary;
    }

    /**
     * @param array<string, mixed> $images exported id => file
     * @return array<int, int> old id => new id
     */
    private static function import_images(array $images): array {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $map = [];
        foreach ($images as $old_id => $img) {
            if (!is_array($img) || empty($img['data']) || empty($img['filename'])) continue;
            $name = sanitize_file_name((string) $img['filename']);
            $bytes = base64_decode((string) $img['data'], true);
            if ($bytes === false) continue;
            // Only real images, by extension and by content.
            $type = wp_check_filetype($name);
            if (strpos((string) $type['type'], 'image/') !== 0) continue;
            $upload = wp_upload_bits($name, null, $bytes);
            if (!empty($upload['error'])) continue;
            $check = wp_check_filetype_and_ext($upload['file'], $name);
            if (!$check['type'] || strpos((string) $check['type'], 'image/') !== 0) {
                wp_delete_file($upload['file']);
                continue;
            }
            $id = wp_insert_attachment([
                'post_mime_type' => $check['type'],
                'post_title'     => sanitize_text_field((string) ($img['title'] ?? pathinfo($name, PATHINFO_FILENAME))),
                'post_status'    => 'inherit',
            ], $upload['file']);
            if (!$id) continue;
            wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $upload['file']));
            $map[(int) $old_id] = (int) $id;
        }
        return $map;
    }

    /**
     * Pictures that text points at by address (a picture inside a course description), as
     * uploads-relative path => base64. Settings that store picture ids use image_paths instead.
     * @param array<string, mixed> $options
     * @return array<string, string>
     */
    private static function upload_files(array $options): array {
        $text = (string) wp_json_encode($options, JSON_UNESCAPED_SLASHES);
        $base = wp_get_upload_dir()['basedir'];
        preg_match_all('#/wp-content/uploads/([A-Za-z0-9_\-./]+?\.(?:jpe?g|png|gif|webp|avif))#i', $text, $m);
        $files = [];
        $total = 0;
        foreach (array_unique($m[1]) as $rel) {
            if (strpos($rel, '..') !== false) continue;
            $path = $base . '/' . $rel;
            if (!is_readable($path) || ($total += (int) filesize($path)) > self::MAX_BYTES / 2) continue;
            $files[$rel] = base64_encode((string) file_get_contents($path));
        }
        return $files;
    }

    /**
     * Writes those pictures to the same place in this site's uploads, skipping any already there.
     * Originals (no -800x600 size suffix) also get a Media Library entry with its resized copies.
     * @param array<string, mixed> $files
     */
    private static function import_upload_files(array $files): int {
        require_once ABSPATH . 'wp-admin/includes/image.php';
        $base = wp_get_upload_dir()['basedir'];
        $n = 0;
        foreach ($files as $rel => $data) {
            $rel = (string) $rel;
            if (strpos($rel, '..') !== false || !preg_match('#^[A-Za-z0-9_\-./]+\.(?:jpe?g|png|gif|webp|avif)$#i', $rel)) continue;
            $path = $base . '/' . $rel;
            if (file_exists($path)) continue;
            $bytes = base64_decode((string) $data, true);
            if ($bytes === false || !wp_mkdir_p(dirname($path))) continue;
            file_put_contents($path, $bytes);
            $check = wp_check_filetype_and_ext($path, wp_basename($path));
            if (!$check['type'] || strpos((string) $check['type'], 'image/') !== 0) {
                wp_delete_file($path);
                continue;
            }
            $n++;
            if (preg_match('#-\d+x\d+\.[a-z]+$#i', $rel)) continue;
            $id = wp_insert_attachment(['post_mime_type' => $check['type'], 'post_title' => pathinfo($path, PATHINFO_FILENAME), 'post_status' => 'inherit'], $path);
            if ($id) wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $path));
        }
        return $n;
    }

    public static function undo(): string {
        $backup = get_option(self::BACKUP, null);
        if (!is_array($backup) || (empty($backup['options']) && empty($backup['custom']))) return OUS_Words::get('admin.settings_transfer.no_backup');
        foreach ((array) ($backup['options'] ?? []) as $option => $value) {
            if ($value === null) delete_option((string) $option);
            else update_option((string) $option, $value);
        }
        $sources = self::sources();
        foreach ((array) ($backup['custom'] ?? []) as $key => $saved) {
            if (is_callable($sources[$key]['restore'] ?? null)) call_user_func($sources[$key]['restore'], $saved);
        }
        delete_option(self::BACKUP);
        if (class_exists('BHC_Words')) do_action('bh_props_changed', '*', '*');
        return OUS_Words::get('admin.settings_transfer.undone');
    }

    /* ---------------- helpers ---------------- */

    /**
     * Design Suite: raw Custom CSS keeps its > and quotes (the Customizer's own rules apply
     * instead); everything else as clean().
     * @param array<mixed> $value
     * @return array<mixed>
     */
    public static function clean_design(array $value): array {
        $css = isset($value['custom_css']) ? (string) $value['custom_css'] : null;
        $rules = $value['custom_css_rules'] ?? null;
        unset($value['custom_css'], $value['custom_css_rules']);
        $value = self::clean($value);
        if ($css !== null) $value['custom_css'] = substr(str_ireplace(['</style', '<script'], ['<\\/style', '<\\/script'], $css), 0, 20000);
        if ($rules !== null && class_exists('BHY_Style')) $value['custom_css_rules'] = BHY_Style::sanitize_custom_css_rules($rules);
        return $value;
    }

    /**
     * Strings pass through wp_kses_post (they can hold the editor's simple HTML); other scalars stay.
     * @param array<mixed> $value
     * @return array<mixed>
     */
    public static function clean(array $value): array {
        $out = [];
        foreach ($value as $k => $v) {
            $k = is_int($k) ? $k : sanitize_text_field((string) $k);
            if (is_array($v)) $out[$k] = self::clean($v);
            elseif (is_string($v)) $out[$k] = wp_kses_post($v);
            elseif (is_bool($v) || is_int($v) || is_float($v) || $v === null) $out[$k] = $v;
        }
        return $out;
    }

    /**
     * For Match a Local export: picture ids at the dot paths, and swapping them for this site's.
     * @param array<mixed> $value
     * @param string[] $paths
     * @return int[]
     */
    public static function image_ids_at(array $value, array $paths): array {
        return self::image_ids($value, $paths);
    }

    /**
     * @param array<mixed> $value
     * @param string[] $paths
     * @param array<int, int> $map
     * @return array<mixed>
     */
    public static function remap_image_ids(array $value, array $paths, array $map): array {
        return self::remap_images($value, $paths, $map);
    }

    /**
     * Every value at the given dot paths (* = any key).
     * @param array<mixed> $value
     * @param string[] $paths
     * @return int[]
     */
    private static function image_ids(array $value, array $paths): array {
        $ids = [];
        foreach ($paths as $path) {
            self::walk($value, explode('.', (string) $path), function ($v) use (&$ids) {
                if ((int) $v > 0) $ids[] = (int) $v;
                return $v;
            });
        }
        return array_values(array_unique($ids));
    }

    /**
     * @param array<mixed> $value
     * @param string[] $paths
     * @param array<int, int> $map
     * @return array<mixed>
     */
    private static function remap_images(array $value, array $paths, array $map): array {
        foreach ($paths as $path) {
            // An image that didn't come across is cleared rather than left pointing at some other picture.
            $value = self::walk($value, explode('.', (string) $path), fn($v) => (int) $v > 0 ? ($map[(int) $v] ?? 0) : $v);
        }
        return $value;
    }

    /**
     * @param array<mixed> $value
     * @param string[] $parts
     * @return array<mixed>
     */
    private static function walk(array $value, array $parts, callable $fn): array {
        $part = array_shift($parts);
        if ($part === null) return $value;
        $keys = $part === '*' ? array_keys($value) : (array_key_exists($part, $value) ? [$part] : []);
        foreach ($keys as $k) {
            if (!$parts) $value[$k] = $fn($value[$k]);
            elseif (is_array($value[$k])) $value[$k] = self::walk($value[$k], $parts, $fn);
        }
        return $value;
    }

    /* ---------------- Debug Tools section ---------------- */

    /**
     * @param array<string, mixed> $tools
     * @return array<string, mixed>
     */
    public static function register_debug_section($tools): array {
        // Monitoring group: shown without developer mode, and safe on the live site.
        $tools['settings-transfer'] = [
            'label' => OUS_Words::get('admin.settings_transfer.label'), 'render' => [self::class, 'render'],
            'handle' => [self::class, 'handle'], 'reset' => null, 'safe_in_production' => true, 'group' => OUS_Debug::GROUP_MONITORING,
        ];
        return $tools;
    }

    /** @param array<string, mixed> $post */
    public static function handle(string $action, array $post): string {
        if ($action === 'export') self::send_export();
        if ($action === 'undo') return self::undo();
        if ($action === 'import') {
            $file = $_FILES['bh_settings_file'] ?? null;
            if (!is_array($file) || ($file['error'] ?? 1) !== UPLOAD_ERR_OK || !is_uploaded_file((string) $file['tmp_name'])) {
                return OUS_Words::get('admin.settings_transfer.no_file');
            }
            if ((int) $file['size'] > self::MAX_BYTES) return OUS_Words::get('admin.settings_transfer.too_big');
            $data = json_decode((string) file_get_contents((string) $file['tmp_name']), true);
            $result = is_array($data) ? self::apply_import($data) : new WP_Error('bh_transfer_format', OUS_Words::get('admin.settings_transfer.bad_file'));
            return is_wp_error($result) ? $result->get_error_message() : $result;
        }
        return '';
    }

    public static function render(): void {
        $labels = array_map(fn($s) => (string) $s['label'], self::sources());
        echo '<p>' . OUS_Words::e('admin.settings_transfer.intro') . '</p>';
        echo '<p class="description">' . OUS_Words::e('admin.settings_transfer.includes', ['parts' => implode(', ', $labels)]) . '</p>';

        echo '<h3>' . OUS_Words::e('admin.settings_transfer.step1') . '</h3>';
        OUS_Debug::button('settings-transfer', 'export', OUS_Words::get('admin.settings_transfer.export'));

        echo '<h3>' . OUS_Words::e('admin.settings_transfer.step2') . '</h3>';
        echo '<form method="post" enctype="multipart/form-data" action="' . esc_url(admin_url('admin-post.php')) . '" onsubmit="return confirm(\'' . esc_js(OUS_Words::get('admin.settings_transfer.confirm')) . '\')">';
        echo '<input type="hidden" name="action" value="ous_debug_action"><input type="hidden" name="ous_plugin" value="settings-transfer">';
        echo '<input type="hidden" name="ous_debug_action" value="import"><input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('ous_debug_settings-transfer')) . '">';
        echo '<input type="file" name="bh_settings_file" accept=".json,application/json" required> ';
        echo '<button class="button button-primary">' . OUS_Words::e('admin.settings_transfer.import') . '</button></form>';

        $backup = get_option(self::BACKUP, null);
        if (is_array($backup) && !empty($backup['saved'])) {
            echo '<h3>' . OUS_Words::e('admin.settings_transfer.undo_title') . '</h3>';
            echo '<p class="description">' . OUS_Words::e('admin.settings_transfer.undo_desc', ['when' => wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $backup['saved'])]) . '</p>';
            OUS_Debug::button('settings-transfer', 'undo', OUS_Words::get('admin.settings_transfer.undo'), '', OUS_Words::get('admin.settings_transfer.undo_confirm'), false);
        }
    }
}
