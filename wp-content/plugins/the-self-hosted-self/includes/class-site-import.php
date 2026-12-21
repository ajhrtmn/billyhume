<?php
if (!defined('ABSPATH')) exit;

/**
 * Bring this site up to match a Local export (Debug Tools -> Match a Local export): upload the
 * zip from Local's Export, tick what to bring over (Design Suite, wording, Sales Page boxes,
 * Automatic.css, Etch styles, pages, Etch templates and components), apply, Undo if needed.
 * Only those parts are read from the zip's database dump: accounts, orders and progress never are.
 */
class OUS_Site_Import {
    const JOB = 'ous_site_import_job';
    const BACKUP = 'ous_site_import_backup';
    const DIR = 'bh-site-import';
    const CHUNK = 4 * 1024 * 1024;
    const MAX_ZIP = 4 * 1024 * 1024 * 1024;
    const MAX_FILE = 1024 * 1024 * 1024;
    const META_KEYS = ['_wp_page_template', 'footnotes', 'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_robots', 'etch_component_html_key', 'etch_component_properties'];

    public static function init(): void {
        add_filter('ous_debug_tools', [self::class, 'register_debug_section']);
        add_action('rest_api_init', [self::class, 'register_routes']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue']);
        add_action('ous_site_import_cleanup', [self::class, 'cleanup_stale']);
    }

    /* ---------------- what can travel ---------------- */

    /**
     * Settings that travel: every one-option source of Copy settings between sites (same cleaning,
     * picture and course-name rules), plus Automatic.css and Etch's styles.
     * @return array<string, array<string, mixed>>
     */
    public static function option_sources(): array {
        $out = [];
        if (class_exists('OUS_Settings_Transfer')) {
            foreach (OUS_Settings_Transfer::sources() as $key => $src) {
                if (!empty($src['option'])) $out[(string) $key] = $src;
            }
        }
        $css = [self::class, 'clean_css_values'];
        $out['acss'] = ['label' => OUS_Words::get('admin.site_import.acss'), 'option' => 'automatic_css_settings', 'sanitize' => $css, 'save' => [self::class, 'save_acss']];
        $out['etch_styles'] = ['label' => OUS_Words::get('admin.site_import.etch_styles'), 'option' => 'etch_styles', 'sanitize' => $css];
        $out['etch_stylesheets'] = ['label' => OUS_Words::get('admin.site_import.etch_stylesheets'), 'option' => 'etch_global_stylesheets', 'sanitize' => $css];
        $out['etch_loops'] = ['label' => OUS_Words::get('admin.site_import.etch_loops'), 'option' => 'etch_loops', 'sanitize' => $css];
        $out = apply_filters('ous_site_import_options', $out);
        return is_array($out) ? $out : [];
    }

    /**
     * Post types that travel, in the order they're brought over. Plugins add theirs through
     * ous_site_import_post_types: 'meta' (keys to copy), 'map' (fn(array $meta, OUS_Site_Import_Ids): array
     * to swap ids for this site's), 'files' (fn(array $meta): int[] attachment ids to bring),
     * 'parent' (meta key whose post must exist here or be ticked), 'after' (fn(int $id): void).
     * @return array<string, array<string, mixed>>
     */
    public static function post_types(): array {
        $types = [
            'wp_block'         => ['label' => OUS_Words::get('admin.site_import.group_components')],
            'wp_template_part' => ['label' => OUS_Words::get('admin.site_import.group_parts')],
            'wp_template'      => ['label' => OUS_Words::get('admin.site_import.group_templates')],
            'page'             => ['label' => OUS_Words::get('admin.site_import.group_pages')],
        ];
        $more = apply_filters('ous_site_import_post_types', []);
        foreach (is_array($more) ? $more : [] as $type => $def) {
            if (is_array($def) && !isset($types[$type])) $types[(string) $type] = $def + ['label' => (string) $type];
        }
        return $types;
    }

    /** @return string[] every meta key to read from the dump */
    private static function meta_keys(): array {
        $keys = self::META_KEYS;
        foreach (self::post_types() as $def) $keys = array_merge($keys, (array) ($def['meta'] ?? []));
        return array_values(array_unique(array_merge($keys, ['_wp_attached_file'])));
    }

    /* ---------------- storage ---------------- */

    /** @return array<string, mixed>|null */
    public static function job(): ?array {
        $job = get_option(self::JOB, null);
        return is_array($job) && !empty($job['token']) ? $job : null;
    }

    private static function dir(string $token): string {
        return wp_get_upload_dir()['basedir'] . '/' . self::DIR . '/' . $token;
    }

    /** @param array<string, mixed> $job */
    private static function zip_path(array $job): string {
        return self::dir((string) $job['token']) . '/export.zip';
    }

    /** @param array<string, mixed> $job */
    private static function manifest_path(array $job): string {
        return self::dir((string) $job['token']) . '/contents.dat';
    }

    /** Deletes the uploaded zip and what was read from it (it holds customer data). */
    public static function discard(): void {
        $job = self::job();
        if ($job) self::delete_dir(self::dir((string) $job['token']));
        delete_option(self::JOB);
        wp_clear_scheduled_hook('ous_site_import_cleanup');
    }

    public static function cleanup_stale(): void {
        $job = self::job();
        if ($job && (time() - (int) ($job['created'] ?? 0)) > DAY_IN_SECONDS) self::discard();
    }

    private static function delete_dir(string $dir): void {
        $root = wp_get_upload_dir()['basedir'] . '/' . self::DIR . '/';
        if (strpos(wp_normalize_path($dir), wp_normalize_path($root)) !== 0 || !is_dir($dir)) return;
        foreach ((array) glob($dir . '/{,.}*', GLOB_BRACE) as $f) {
            if (is_string($f) && is_file($f)) wp_delete_file($f);
        }
        @rmdir($dir); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- best effort; the cron tries again.
    }

    /* ---------------- upload (REST, in pieces) ---------------- */

    public static function register_routes(): void {
        $can = fn() => current_user_can('manage_options');
        register_rest_route('ous/v1', '/site-import/start', ['methods' => 'POST', 'callback' => [self::class, 'rest_start'], 'permission_callback' => $can]);
        register_rest_route('ous/v1', '/site-import/chunk', ['methods' => 'POST', 'callback' => [self::class, 'rest_chunk'], 'permission_callback' => $can]);
        register_rest_route('ous/v1', '/site-import/finish', ['methods' => 'POST', 'callback' => [self::class, 'rest_finish'], 'permission_callback' => $can]);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public static function rest_start(\WP_REST_Request $req) {
        $size = (int) $req->get_param('size');
        $name = sanitize_file_name((string) $req->get_param('name'));
        if ($size <= 0 || $size > self::MAX_ZIP || !preg_match('/\.zip$/i', $name)) {
            return new WP_Error('bh_import_file', OUS_Words::get('admin.site_import.not_zip'), ['status' => 400]);
        }
        self::discard();
        $token = bin2hex(random_bytes(16));
        $dir = self::dir($token);
        if (!wp_mkdir_p($dir)) return new WP_Error('bh_import_dir', OUS_Words::get('admin.site_import.no_space'), ['status' => 500]);
        // WHY: the zip holds every account; Apache never serves this folder, and the name is unguessable.
        file_put_contents(dirname($dir) . '/.htaccess', "Require all denied\nDeny from all\n");
        file_put_contents(dirname($dir) . '/index.php', "<?php\n// Silence.\n");
        file_put_contents($dir . '/index.php', "<?php\n// Silence.\n");
        touch($dir . '/export.zip');
        update_option(self::JOB, ['token' => $token, 'name' => $name, 'size' => $size, 'created' => time(), 'status' => 'uploading', 'user' => get_current_user_id()], false);
        wp_schedule_single_event(time() + DAY_IN_SECONDS + 60, 'ous_site_import_cleanup');
        return new \WP_REST_Response(['token' => $token, 'chunk' => self::CHUNK], 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public static function rest_chunk(\WP_REST_Request $req) {
        $job = self::job();
        if (!$job || $job['token'] !== (string) $req->get_param('token') || $job['status'] !== 'uploading') {
            return new WP_Error('bh_import_job', OUS_Words::get('admin.site_import.start_again'), ['status' => 409]);
        }
        $path = self::zip_path($job);
        clearstatcache(true, $path);
        $have = (int) filesize($path);
        $offset = (int) $req->get_param('offset');
        $body = (string) $req->get_body();
        // A repeated piece (a retry after a dropped connection) is accepted without writing it twice.
        if ($offset + strlen($body) <= $have) return new \WP_REST_Response(['received' => $have], 200);
        if ($offset !== $have || strlen($body) > self::CHUNK || $have + strlen($body) > (int) $job['size']) {
            return new WP_Error('bh_import_chunk', OUS_Words::get('admin.site_import.start_again'), ['status' => 409, 'received' => $have]);
        }
        file_put_contents($path, $body, FILE_APPEND | LOCK_EX);
        return new \WP_REST_Response(['received' => $have + strlen($body)], 200);
    }

    /** @return \WP_REST_Response|\WP_Error */
    public static function rest_finish(\WP_REST_Request $req) {
        $job = self::job();
        if (!$job || $job['token'] !== (string) $req->get_param('token')) {
            return new WP_Error('bh_import_job', OUS_Words::get('admin.site_import.start_again'), ['status' => 409]);
        }
        clearstatcache();
        if ((int) filesize(self::zip_path($job)) !== (int) $job['size']) {
            return new WP_Error('bh_import_size', OUS_Words::get('admin.site_import.start_again'), ['status' => 409]);
        }
        $result = self::scan($job);
        if (is_wp_error($result)) {
            self::discard();
            return new WP_Error($result->get_error_code(), $result->get_error_message(), ['status' => 400]);
        }
        $job['status'] = 'ready';
        update_option(self::JOB, $job, false);
        return new \WP_REST_Response(['ok' => true], 200);
    }

    /* ---------------- reading the zip ---------------- */

    /**
     * Reads the parts that can travel out of the zip's database dump into a small file.
     * @param array<string, mixed> $job
     * @return true|\WP_Error
     */
    public static function scan(array $job) {
        if (!class_exists('ZipArchive')) return new WP_Error('bh_import_zip', OUS_Words::get('admin.site_import.no_zip_support'));
        @set_time_limit(300); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed on every host.
        $zip = new ZipArchive();
        if ($zip->open(self::zip_path($job)) !== true) return new WP_Error('bh_import_zip', OUS_Words::get('admin.site_import.not_local'));
        $sql = '';
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = (string) $zip->getNameIndex($i);
            if (preg_match('#(^|/)app/sql/[^/]+\.sql$#', $name)) { $sql = $name; break; }
        }
        if ($sql === '') { $zip->close(); return new WP_Error('bh_import_zip', OUS_Words::get('admin.site_import.not_local')); }
        $stream = $zip->getStream($sql);
        if (!$stream) { $zip->close(); return new WP_Error('bh_import_zip', OUS_Words::get('admin.site_import.not_local')); }

        $options = ['siteurl', 'home', 'stylesheet'];
        foreach (self::option_sources() as $src) $options[] = (string) $src['option'];
        $data = self::parse_dump($stream, $options, array_values(array_unique(array_merge(array_keys(self::post_types()), ['attachment', 'bh_course']))), self::meta_keys());
        fclose($stream);
        $zip->close();
        if (empty($data['options']['siteurl']) && empty($data['posts'])) return new WP_Error('bh_import_zip', OUS_Words::get('admin.site_import.not_local'));
        $data['root'] = substr($sql, 0, (int) strpos($sql, 'app/sql/'));
        file_put_contents(self::manifest_path($job), serialize($data));
        return true;
    }

    /**
     * Reads a mysqldump line by line, keeping only the wanted options, posts of the wanted types
     * (with the wanted meta) and attachment file paths. Never runs any SQL from the file.
     * @param resource $fh
     * @param string[] $option_names
     * @param string[] $post_types
     * @param string[] $meta_keys
     * @return array{prefix: string, options: array<string, string>, posts: array<int, array<string, mixed>>, files: array<int, string>}
     */
    public static function parse_dump($fh, array $option_names, array $post_types, array $meta_keys): array {
        $out = ['prefix' => '', 'options' => [], 'posts' => [], 'files' => []];
        $columns = [];
        $creating = '';
        $meta = [];
        $meta_re = '';
        while (($line = fgets($fh)) !== false) {
            if ($creating !== '') {
                if (preg_match('/^\s+`([^`]+)`\s/', $line, $m)) $columns[$creating][] = $m[1];
                elseif ($line[0] === ')') $creating = '';
                continue;
            }
            if (strncmp($line, 'CREATE TABLE `', 14) === 0) {
                $table = substr($line, 14, (int) strpos($line, '`', 14) - 14);
                if (preg_match('/^(\w*?)options$/', $table, $m) && ($out['prefix'] === '' || strlen($m[1]) < strlen($out['prefix']))) {
                    $out['prefix'] = $m[1];
                    $meta_re = '/^INSERT INTO `' . preg_quote($m[1] . 'postmeta', '/') . '` VALUES \(\d+,\d+,\'(?:' . implode('|', array_map(fn($k) => preg_quote($k, '/'), $meta_keys)) . ')\'/';
                }
                $creating = $table;
                $columns[$table] = [];
                continue;
            }
            if (strncmp($line, 'INSERT INTO `', 13) !== 0 || $out['prefix'] === '') continue;
            $table = substr($line, 13, (int) strpos($line, '`', 13) - 13);
            $short = substr($table, strlen($out['prefix']));
            if (strpos($table, $out['prefix']) !== 0 || !in_array($short, ['options', 'posts', 'postmeta'], true)) continue;
            if ($short === 'postmeta' && !preg_match($meta_re, $line)) continue;
            $cols = $columns[$table] ?? [];
            foreach (self::parse_values($line, (int) strpos($line, ' VALUES ') + 8) as $values) {
                if (count($values) !== count($cols)) continue;
                $row = array_combine($cols, $values);
                if ($short === 'options') {
                    if (in_array($row['option_name'], $option_names, true)) $out['options'][(string) $row['option_name']] = (string) $row['option_value'];
                } elseif ($short === 'postmeta') {
                    // One line can hold several rows; the quick line check only saw the first.
                    if (in_array($row['meta_key'], $meta_keys, true)) $meta[(int) $row['post_id']][(string) $row['meta_key']] = (string) $row['meta_value'];
                } elseif (in_array($row['post_type'], $post_types, true) && !in_array($row['post_status'], ['auto-draft', 'trash'], true)
                    && ($row['post_type'] === 'attachment' || $row['post_status'] !== 'inherit')) {
                    $out['posts'][(int) $row['ID']] = [
                        'type' => (string) $row['post_type'], 'name' => (string) $row['post_name'], 'title' => (string) $row['post_title'],
                        'content' => (string) $row['post_content'], 'excerpt' => (string) $row['post_excerpt'], 'status' => (string) $row['post_status'],
                    ];
                }
            }
        }
        foreach ($out['posts'] as $id => $p) {
            if ($p['type'] === 'attachment') {
                if (!empty($meta[$id]['_wp_attached_file'])) $out['files'][$id] = (string) $meta[$id]['_wp_attached_file'];
                unset($out['posts'][$id]);
            } else {
                $out['posts'][$id]['meta'] = array_diff_key($meta[$id] ?? [], ['_wp_attached_file' => 1]);
            }
        }
        return $out;
    }

    /**
     * The value tuples of one INSERT line: strings unescaped the mysqldump way, NULL as null.
     * @return array<int, array<int, string|null>>
     */
    public static function parse_values(string $s, int $i): array {
        $rows = [];
        $len = strlen($s);
        $escapes = ['0' => "\0", 'n' => "\n", 'r' => "\r", 't' => "\t", 'Z' => "\x1a", 'b' => "\x08"];
        while ($i < $len) {
            $open = strpos($s, '(', $i);
            if ($open === false) break;
            $i = $open + 1;
            $row = [];
            while ($i < $len) {
                if ($s[$i] === "'") {
                    $i++;
                    $buf = '';
                    while ($i < $len) {
                        $run = strcspn($s, "'\\", $i);
                        $buf .= substr($s, $i, $run);
                        $i += $run;
                        if ($i >= $len) break;
                        if ($s[$i] === "'") {
                            if (($s[$i + 1] ?? '') === "'") { $buf .= "'"; $i += 2; continue; }
                            $i++;
                            break;
                        }
                        $next = $s[$i + 1] ?? '';
                        $buf .= $escapes[$next] ?? $next;
                        $i += 2;
                    }
                    $row[] = $buf;
                } else {
                    $run = strcspn($s, ',)', $i);
                    $token = trim(substr($s, $i, $run));
                    $i += $run;
                    $row[] = strcasecmp($token, 'NULL') === 0 ? null : $token;
                }
                $sep = $s[$i] ?? '';
                $i++;
                if ($sep !== ',') break;
            }
            $rows[] = $row;
        }
        return $rows;
    }

    /**
     * @param array<string, mixed> $job
     * @return array<string, mixed>|null
     */
    private static function manifest(array $job): ?array {
        $path = self::manifest_path($job);
        if (!is_readable($path)) return null;
        $data = unserialize((string) file_get_contents($path), ['allowed_classes' => false]);
        return is_array($data) ? $data : null;
    }

    /* ---------------- addresses and ids ---------------- */

    /**
     * The other site's address(es) swapped for this one, inside text and inside saved arrays.
     * @param mixed $value
     * @return mixed
     */
    public static function swap_urls($value, string $from, string $to) {
        $from = untrailingslashit($from);
        $to = untrailingslashit($to);
        if ($from === '' || $from === $to) return $value;
        $host = (string) preg_replace('#^https?://#', '', $from);
        $pairs = [];
        foreach (['https://', 'http://'] as $scheme) {
            $pairs[$scheme . $host] = $to;
            $pairs[str_replace('/', '\\/', $scheme . $host)] = str_replace('/', '\\/', $to);
        }
        if (is_string($value)) {
            // WHY: the site was once copied from a host staging folder; addresses like
            // <site>/staging/9240/wp-content still sit in Etch's font settings and break fonts.
            $value = (string) preg_replace('#(https?:(?:\\\\?/){2}' . preg_quote($host, '#') . ')(\\\\?/)staging\2\d+(?![\w-])#', '$1', $value);
            return strtr($value, $pairs);
        }
        if (is_array($value)) {
            foreach ($value as $k => $v) $value[$k] = self::swap_urls($v, $from, $to);
        }
        return $value;
    }

    /**
     * Ids inside page and template markup swapped for this site's: components ("ref") and pictures
     * (mediaId, wp-image-N, an image block's "id").
     * @param array<int, int> $refs
     * @param array<int, int> $media
     */
    public static function remap_ids(string $content, array $refs, array $media): string {
        $content = (string) preg_replace_callback('/"ref":(\d+)/', fn($m) => '"ref":' . ($refs[(int) $m[1]] ?? (int) $m[1]), $content);
        $content = (string) preg_replace_callback('/"mediaId":"?(\d+)"?/', function ($m) use ($media) {
            $id = $media[(int) $m[1]] ?? (int) $m[1];
            return strpos($m[0], '"', 10) !== false ? '"mediaId":"' . $id . '"' : '"mediaId":' . $id;
        }, $content);
        $content = (string) preg_replace_callback('/wp-image-(\d+)/', fn($m) => 'wp-image-' . ($media[(int) $m[1]] ?? (int) $m[1]), $content);
        return (string) preg_replace_callback('/(<!-- wp:image \{[^}]*?"id":)(\d+)/', fn($m) => $m[1] . ($media[(int) $m[2]] ?? (int) $m[2]), $content);
    }

    /** @param array<string, mixed> $p */
    public static function find_live(array $p): int {
        global $wpdb;
        // WHY: straight from the table; WP_Query hides drafts from a request that isn't signed in.
        $sql = "SELECT p.ID FROM {$wpdb->posts} p";
        $args = [];
        if (in_array($p['type'], ['wp_template', 'wp_template_part'], true)) {
            $sql .= " JOIN {$wpdb->term_relationships} r ON r.object_id = p.ID JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = r.term_taxonomy_id AND tt.taxonomy = 'wp_theme' JOIN {$wpdb->terms} t ON t.term_id = tt.term_id AND t.slug = %s";
            $args[] = get_stylesheet();
        }
        $sql .= " WHERE p.post_type = %s AND p.post_name = %s AND p.post_status NOT IN ('trash', 'auto-draft', 'inherit') ORDER BY p.ID LIMIT 1";
        $args[] = (string) $p['type'];
        $args[] = (string) $p['name'];
        return (int) $wpdb->get_var($wpdb->prepare($sql, $args)); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- built from fixed parts and placeholders.
    }

    /**
     * Other site's picture id => this site's, by file path (only pictures already here).
     * @param array<int, string> $files
     * @return array<int, int>
     */
    private static function existing_media(array $files): array {
        global $wpdb;
        if (!$files) return [];
        $by_path = [];
        foreach (array_chunk(array_unique(array_values($files)), 200) as $chunk) {
            $in = implode(',', array_fill(0, count($chunk), '%s'));
            // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- $in is only %s placeholders.
            $rows = $wpdb->get_results($wpdb->prepare("SELECT post_id, meta_value FROM {$wpdb->postmeta} WHERE meta_key = '_wp_attached_file' AND meta_value IN ($in)", $chunk));
            foreach ((array) $rows as $r) $by_path[(string) $r->meta_value] = (int) $r->post_id;
        }
        $map = [];
        foreach ($files as $old => $path) {
            if (isset($by_path[$path])) $map[(int) $old] = $by_path[$path];
        }
        return $map;
    }

    /* ---------------- the pick list ---------------- */

    /**
     * Everything in the zip that could be brought over, each marked new / changed / same.
     * @param array<string, mixed> $data
     * @return array<string, array<int, array<string, mixed>>> group label => items
     */
    public static function items(array $data): array {
        $from = (string) ($data['options']['home'] ?? $data['options']['siteurl'] ?? '');
        $to = home_url();
        $groups = [];
        $settings_label = OUS_Words::get('admin.site_import.group_settings');
        foreach (self::option_sources() as $key => $src) {
            $raw = $data['options'][(string) $src['option']] ?? null;
            if ($raw === null) continue;
            $value = self::swap_urls(self::unser($raw), $from, $to);
            $live = get_option((string) $src['option'], null);
            $groups[$settings_label][] = ['id' => 'opt:' . $key, 'label' => (string) $src['label'], 'status' => $live === null ? 'new' : (self::same($value, $live) ? 'same' : 'changed')];
        }
        $refs = self::ref_map($data);
        $media = self::existing_media((array) ($data['files'] ?? []));
        $same_theme = (string) ($data['options']['stylesheet'] ?? '') === get_stylesheet();
        $ids = new OUS_Site_Import_Ids($data, $media);
        foreach (self::post_types() as $type => $def) {
            foreach ((array) ($data['posts'] ?? []) as $p) {
                if ($p['type'] !== $type || $p['name'] === '') continue;
                if (in_array($type, ['wp_template', 'wp_template_part'], true) && !$same_theme) continue;
                $live_id = self::find_live($p);
                $content = self::remap_ids((string) self::swap_urls((string) $p['content'], $from, $to), $refs, $media);
                $same = $live_id && $content === (string) get_post_field('post_content', $live_id, 'raw') && (string) $p['title'] === get_post_field('post_title', $live_id, 'raw');
                // Courses and lessons keep most of what matters (steps, order, price) in their settings.
                if ($same && is_callable($def['map'] ?? null)) {
                    foreach (self::post_meta($p, $def, $ids, $from, $to) as $k => $v) {
                        if (!self::same($v, metadata_exists('post', $live_id, $k) ? get_post_meta($live_id, $k, true) : null)) { $same = false; break; }
                    }
                }
                $status = !$live_id ? 'new' : ($same ? 'same' : 'changed');
                $groups[(string) $def['label']][] = ['id' => 'post:' . $type . ':' . $p['name'], 'label' => (string) ($p['title'] !== '' ? $p['title'] : $p['name']), 'status' => $status];
            }
        }
        // Lessons "1 - …" to "12 - …" in number order, pages alphabetical.
        foreach ($groups as $label => $items) {
            if ($label !== $settings_label) usort($groups[$label], fn($a, $b) => strnatcasecmp((string) $a['label'], (string) $b['label']));
        }
        return $groups;
    }

    /**
     * A post's settings from the zip as they should be saved here: addresses swapped, and ids
     * swapped by the post type's own map when it has one.
     * @param array<string, mixed> $p
     * @param array<string, mixed> $def
     * @return array<string, mixed>
     */
    private static function post_meta(array $p, array $def, OUS_Site_Import_Ids $ids, string $from, string $to): array {
        $meta = [];
        $keys = array_merge(self::META_KEYS, (array) ($def['meta'] ?? []));
        foreach ((array) ($p['meta'] ?? []) as $k => $v) {
            if (in_array($k, $keys, true)) $meta[(string) $k] = self::swap_urls(self::unser((string) $v), $from, $to);
        }
        if (is_callable($def['map'] ?? null)) $meta = (array) call_user_func($def['map'], $meta, $ids);
        return $meta;
    }

    /**
     * @param mixed $a
     * @param mixed $b
     */
    private static function same($a, $b): bool {
        return self::canonical($a) === self::canonical($b);
    }

    /**
     * A value as it means, not as it's stored: named keys in a fixed order (list order still
     * counts, like lesson order), and 16, "16" and 16.0 alike.
     * @param mixed $v
     * @return mixed
     */
    private static function canonical($v) {
        if (is_array($v)) {
            $out = array_map([self::class, 'canonical'], $v);
            if (array_keys($out) !== range(0, count($out) - 1)) ksort($out, SORT_STRING);
            return $out;
        }
        if (is_object($v)) return serialize($v);
        if (is_bool($v)) return $v ? '1' : '';
        if (is_float($v) && floor($v) === $v) return (string) (int) $v;
        return $v === null ? null : (string) $v;
    }

    /**
     * Other site's component id => this site's, for components that exist here (by address name).
     * @param array<string, mixed> $data
     * @return array<int, int>
     */
    private static function ref_map(array $data): array {
        $map = [];
        foreach ((array) ($data['posts'] ?? []) as $id => $p) {
            if ($p['type'] !== 'wp_block' || $p['name'] === '') continue;
            $live = self::find_live($p);
            if ($live) $map[(int) $id] = $live;
        }
        return $map;
    }

    /* ---------------- apply and undo ---------------- */

    /**
     * Brings over the ticked items. Values replaced here are kept so one Undo puts them back.
     * @param string[] $ids item ids from items()
     */
    public static function apply(array $ids): string {
        $job = self::job();
        $data = $job ? self::manifest($job) : null;
        if (!$job || !$data) return OUS_Words::get('admin.site_import.start_again');
        if (!$ids) return OUS_Words::get('admin.site_import.none_ticked');
        @set_time_limit(300); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- not allowed on every host.
        $from = (string) ($data['options']['home'] ?? $data['options']['siteurl'] ?? '');
        $to = home_url();
        $backup = ['saved' => time(), 'options' => [], 'posts' => [], 'created' => []];
        $done = [];
        $notes = [];

        $types = self::post_types();
        $posts = [];
        foreach ((array) $data['posts'] as $old => $p) {
            if (isset($types[$p['type']]) && in_array('post:' . $p['type'] . ':' . $p['name'], $ids, true)) $posts[(int) $old] = $p;
        }
        // A lesson needs its course: here already, or ticked too.
        foreach ($posts as $old => $p) {
            $key = (string) ($types[$p['type']]['parent'] ?? '');
            if ($key === '') continue;
            $parent = (int) ($p['meta'][$key] ?? 0);
            $pp = $data['posts'][$parent] ?? null;
            if ($parent && !isset($posts[$parent]) && (!$pp || !self::find_live($pp))) {
                $notes[] = OUS_Words::get('admin.site_import.needs_parent', ['name' => (string) $p['title'], 'parent' => (string) ($pp['title'] ?? '')]);
                unset($posts[$old]);
            }
        }
        $sources = self::option_sources();
        $chosen = [];
        foreach ($sources as $key => $src) {
            if (in_array('opt:' . $key, $ids, true) && isset($data['options'][(string) $src['option']])) $chosen[$key] = $src;
        }

        // Pictures first: every upload the chosen items point at, copied from the zip if missing here.
        $text = (string) wp_json_encode([array_values($posts), array_map(fn($s) => $data['options'][(string) $s['option']], $chosen)], JSON_UNESCAPED_SLASHES);
        // Files (downloads, PDFs, step pictures) a course or lesson points at by id.
        $file_ids = [];
        foreach ($posts as $p) {
            $def = $types[$p['type']];
            if (!is_callable($def['files'] ?? null)) continue;
            $meta = [];
            foreach ((array) $p['meta'] as $k => $v) $meta[(string) $k] = self::unser((string) $v);
            $file_ids = array_merge($file_ids, array_map('intval', (array) call_user_func($def['files'], $meta)));
        }
        $media = self::bring_files($job, $data, $text, $chosen, $file_ids);

        // Every post first (components before the pages that use them), then their settings, so
        // a lesson can point at a course, and a course at its lessons, whichever is new.
        $refs = self::ref_map($data);
        $order = array_flip(array_keys($types));
        uasort($posts, fn($a, $b) => $order[$a['type']] <=> $order[$b['type']]);
        $saved = [];
        foreach ($posts as $old => $p) {
            $content = self::remap_ids((string) self::swap_urls((string) $p['content'], $from, $to), $refs, $media);
            $live_id = self::find_live($p);
            $fields = ['post_title' => (string) $p['title'], 'post_content' => $content, 'post_excerpt' => (string) $p['excerpt']];
            if ($live_id) {
                $before = get_post($live_id);
                if (!$before) continue;
                $backup['posts'][$live_id] = ['post_title' => $before->post_title, 'post_content' => $before->post_content, 'post_excerpt' => $before->post_excerpt, 'meta' => []];
                // WHY: before saving: saving a lesson's text rebuilds its steps, so later is too late.
                foreach (array_merge(self::META_KEYS, (array) ($types[$p['type']]['meta'] ?? [])) as $k) {
                    if (array_key_exists($k, (array) $p['meta'])) $backup['posts'][$live_id]['meta'][$k] = metadata_exists('post', $live_id, $k) ? get_post_meta($live_id, $k, true) : null;
                }
                $result = wp_update_post(wp_slash(['ID' => $live_id] + $fields), true);
            } else {
                $status = in_array($p['status'], ['publish', 'draft', 'private', 'pending', 'future'], true) ? $p['status'] : 'publish';
                $result = wp_insert_post(wp_slash($fields + ['post_type' => (string) $p['type'], 'post_name' => (string) $p['name'], 'post_status' => $status]), true);
                if (!is_wp_error($result) && in_array($p['type'], ['wp_template', 'wp_template_part'], true)) wp_set_object_terms((int) $result, get_stylesheet(), 'wp_theme');
                if (!is_wp_error($result)) {
                    $backup['created'][] = (int) $result;
                    if ($p['type'] === 'wp_block') $refs[(int) $old] = (int) $result;
                }
            }
            if (is_wp_error($result)) { $notes[] = OUS_Words::get('admin.site_import.failed', ['name' => (string) $p['title']]); continue; }
            $saved[(int) $old] = (int) $result;
            $done[] = (string) ($p['title'] !== '' ? $p['title'] : $p['name']);
        }
        $id_map = new OUS_Site_Import_Ids($data, $media);
        foreach ($saved as $old => $new_id) {
            $p = $posts[$old];
            $def = $types[$p['type']];
            foreach (self::post_meta($p, $def, $id_map, $from, $to) as $k => $v) {
                if (isset($backup['posts'][$new_id]) && !array_key_exists($k, $backup['posts'][$new_id]['meta'])) {
                    $backup['posts'][$new_id]['meta'][$k] = metadata_exists('post', $new_id, $k) ? get_post_meta($new_id, $k, true) : null;
                }
                update_post_meta($new_id, $k, wp_slash($v));
            }
            if (is_callable($def['after'] ?? null)) call_user_func($def['after'], $new_id);
        }
        // A page brought over before a new component it uses got that component's id: fix it now.
        foreach ($backup['created'] as $new_id) {
            $c = (string) get_post_field('post_content', $new_id, 'raw');
            $fixed = self::remap_ids($c, $refs, []);
            if ($fixed !== $c) wp_update_post(wp_slash(['ID' => $new_id, 'post_content' => $fixed]));
        }

        foreach ($chosen as $src) {
            $option = (string) $src['option'];
            $value = self::swap_urls(self::unser((string) $data['options'][$option]), $from, $to);
            if (is_array($value)) {
                $value = is_callable($src['sanitize'] ?? null) ? (array) call_user_func($src['sanitize'], $value) : OUS_Settings_Transfer::clean($value);
                if (is_callable($src['export_map'] ?? null)) $value = (array) call_user_func($src['export_map'], $value, self::name_resolver($data));
                $value = OUS_Settings_Transfer::remap_image_ids($value, (array) ($src['image_paths'] ?? []), $media);
                if (is_callable($src['import_map'] ?? null)) {
                    [$value, $mapped] = array_pad((array) call_user_func($src['import_map'], $value), 2, []);
                    $notes = array_merge($notes, array_map('strval', (array) $mapped));
                }
            }
            $backup['options'][$option] = get_option($option, null);
            if (is_callable($src['save'] ?? null)) call_user_func($src['save'], $value);
            else update_option($option, $value);
            $done[] = (string) $src['label'];
        }

        update_option(self::BACKUP, $backup, false);
        if (class_exists('OUS_Audit')) OUS_Audit::log('site_import_applied', 'settings', 0, ['from' => $from, 'items' => $done]);
        do_action('bh_props_changed', '*', '*');
        // The zip holds every account: gone as soon as it has been used.
        self::discard();
        $summary = OUS_Words::get('admin.site_import.applied', ['count' => count($done), 'items' => implode(', ', $done)]);
        return $notes ? $summary . ' ' . implode(' ', array_unique($notes)) : $summary;
    }

    /**
     * @param array<string, mixed> $data
     * @return callable(int): string other site's course id => its address name
     */
    private static function name_resolver(array $data): callable {
        $names = [];
        foreach ((array) ($data['posts'] ?? []) as $id => $p) $names[(int) $id] = (string) $p['name'];
        return fn(int $id): string => $names[$id] ?? '';
    }

    /**
     * Copies the pictures the chosen items use from the zip when this site lacks them, with a
     * Media Library entry for each original. Returns other site's picture id => this site's.
     * @param array<string, mixed> $job
     * @param array<string, mixed> $data
     * @param array<string, array<string, mixed>> $chosen
     * @param int[] $file_ids other site's attachment ids to bring whatever their kind (course downloads)
     * @return array<int, int>
     */
    private static function bring_files(array $job, array $data, string $text, array $chosen, array $file_ids = []): array {
        $files = (array) ($data['files'] ?? []);
        $wanted = [];
        $ext = implode('|', array_keys(self::mimes()));
        preg_match_all('#/wp-content/uploads/([A-Za-z0-9_\-./]+?\.(?:' . $ext . '))(?![A-Za-z0-9])#i', $text, $m);
        foreach ($m[1] as $rel) $wanted[(string) $rel] = true;
        // Files referred to by id (mediaId, wp-image-N, image_paths, course settings) need copying too.
        preg_match_all('/"mediaId":"?(\d+)|wp-image-(\d+)/', $text, $ids);
        $id_list = array_merge(array_filter(array_map('intval', array_merge($ids[1], $ids[2]))), $file_ids);
        foreach ($chosen as $src) {
            $value = self::unser((string) $data['options'][(string) $src['option']]);
            if (is_array($value)) $id_list = array_merge($id_list, OUS_Settings_Transfer::image_ids_at($value, (array) ($src['image_paths'] ?? [])));
        }
        foreach ($id_list as $id) {
            if (isset($files[$id])) $wanted[(string) $files[$id]] = true;
        }
        $base = wp_get_upload_dir()['basedir'];
        $zip = new ZipArchive();
        if ($wanted && $zip->open(self::zip_path($job)) === true) {
            require_once ABSPATH . 'wp-admin/includes/image.php';
            $root = (string) ($data['root'] ?? '') . 'app/public/wp-content/uploads/';
            foreach (array_keys($wanted) as $rel) {
                $rel = (string) $rel;
                if (strpos($rel, '..') !== false || !preg_match('#^[A-Za-z0-9_\-./]+\.(?:' . $ext . ')$#i', $rel)) continue;
                $path = $base . '/' . $rel;
                if (file_exists($path)) continue;
                $stat = $zip->statName($root . $rel);
                if (!$stat || $stat['size'] > self::MAX_FILE || !wp_mkdir_p(dirname($path))) continue;
                // WHY: copied in a stream, so a big download or video doesn't fill the server's memory.
                $in = $zip->getStream($root . $rel);
                $out = $in ? fopen($path, 'wb') : false;
                if (!$in || !$out) continue;
                stream_copy_to_stream($in, $out);
                fclose($in);
                fclose($out);
                $check = wp_check_filetype_and_ext($path, wp_basename($path), self::mimes());
                if (!$check['type']) { wp_delete_file($path); continue; }
                if (preg_match('#-\d+x\d+\.[a-z]+$#i', $rel)) continue;
                $id = wp_insert_attachment(['post_mime_type' => $check['type'], 'post_title' => pathinfo($path, PATHINFO_FILENAME), 'post_status' => 'inherit'], $path);
                if ($id && strpos((string) $check['type'], 'image/') === 0 && strpos((string) $check['type'], 'image/svg') !== 0) wp_update_attachment_metadata($id, wp_generate_attachment_metadata($id, $path));
            }
            $zip->close();
        }
        return self::existing_media($files);
    }

    /**
     * File kinds that may be copied: what WordPress lets an admin upload, plus SVG and icons.
     * @return array<string, string>
     */
    private static function mimes(): array {
        $wp = get_allowed_mime_types();
        unset($wp['exe'], $wp['htm|html'], $wp['js'], $wp['swf'], $wp['class']);
        return $wp + ['svg' => 'image/svg+xml', 'ico' => 'image/x-icon'];
    }

    public static function undo(): string {
        $backup = get_option(self::BACKUP, null);
        if (!is_array($backup) || !isset($backup['saved'])) return OUS_Words::get('admin.site_import.no_backup');
        foreach ((array) ($backup['options'] ?? []) as $option => $value) {
            if ($value === null) delete_option((string) $option);
            elseif ($option === 'automatic_css_settings') self::save_acss($value);
            else update_option((string) $option, $value);
        }
        foreach ((array) ($backup['posts'] ?? []) as $id => $p) {
            wp_update_post(wp_slash(['ID' => (int) $id, 'post_title' => $p['post_title'], 'post_content' => $p['post_content'], 'post_excerpt' => $p['post_excerpt']]));
            foreach ((array) ($p['meta'] ?? []) as $k => $v) {
                if ($v === null) delete_post_meta((int) $id, (string) $k);
                else update_post_meta((int) $id, (string) $k, wp_slash($v));
            }
        }
        foreach ((array) ($backup['created'] ?? []) as $id) wp_delete_post((int) $id, true);
        do_action('ous_site_import_undone', array_map('intval', array_keys((array) ($backup['posts'] ?? []))));
        delete_option(self::BACKUP);
        do_action('bh_props_changed', '*', '*');
        return OUS_Words::get('admin.site_import.undone');
    }

    /* ---------------- per-option save and cleaning ---------------- */

    /**
     * Automatic.css saved through its own code, so its stylesheet is rebuilt.
     * @param mixed $value
     */
    public static function save_acss($value): void {
        $db = '\\Automatic_CSS\\Model\\Database_Settings';
        if (is_array($value) && class_exists($db)) {
            try {
                $db::get_instance()->save_settings($value, true);
                return;
            } catch (\Throwable $e) {
                if (class_exists('OUS_DebugLog')) OUS_DebugLog::log('warning', 'Match a Local export: Automatic.css refused its settings; saved them directly.', ['error' => $e->getMessage()]);
            }
        }
        update_option('automatic_css_settings', $value);
    }

    /**
     * CSS-carrying settings keep their > and quotes; only a way out of a style tag is defused.
     * @param array<mixed> $value
     * @return array<mixed>
     */
    public static function clean_css_values(array $value): array {
        foreach ($value as $k => $v) {
            if (is_array($v)) $value[$k] = self::clean_css_values($v);
            elseif (is_string($v)) $value[$k] = str_ireplace(['</style', '<script'], ['<\\/style', '<\\/script'], $v);
        }
        return $value;
    }

    /* ---------------- Debug Tools section ---------------- */

    /**
     * @param array<string, mixed> $tools
     * @return array<string, mixed>
     */
    public static function register_debug_section($tools): array {
        $tools['site-import'] = [
            'label' => OUS_Words::get('admin.site_import.label'), 'render' => [self::class, 'render'],
            'handle' => [self::class, 'handle'], 'reset' => null, 'safe_in_production' => true, 'group' => OUS_Debug::GROUP_MONITORING,
        ];
        return $tools;
    }

    public static function enqueue(string $hook): void {
        if (strpos($hook, 'ous-debug') === false) return;
        wp_enqueue_script('ous-site-import', OUS_URL . 'assets/js/site-import.js', [], OUS_VER, true);
        wp_localize_script('ous-site-import', 'bhSiteImport', [
            'rest'  => esc_url_raw(rest_url('ous/v1/site-import/')),
            'nonce' => wp_create_nonce('wp_rest'),
            'words' => [
                'uploading' => OUS_Words::get('admin.site_import.uploading'),
                'reading'   => OUS_Words::get('admin.site_import.reading'),
                'failed'    => OUS_Words::get('admin.site_import.upload_failed'),
                'choose'    => OUS_Words::get('admin.site_import.choose_zip'),
            ],
        ]);
    }

    /** @param array<string, mixed> $post */
    public static function handle(string $action, array $post): string {
        if ($action === 'discard') { self::discard(); return OUS_Words::get('admin.site_import.discarded'); }
        if ($action === 'undo') return self::undo();
        if ($action === 'apply') {
            $ids = array_map('sanitize_text_field', array_map('strval', (array) ($post['bh_import_items'] ?? [])));
            return self::apply(array_map('wp_unslash', $ids));
        }
        return '';
    }

    public static function render(): void {
        echo '<p>' . OUS_Words::e('admin.site_import.intro') . '</p>';
        $job = self::job();
        $data = ($job && $job['status'] === 'ready') ? self::manifest($job) : null;

        if (!$data) {
            echo '<p class="description">' . OUS_Words::e('admin.site_import.how') . '</p>';
            echo '<div data-bh-site-import-upload><input type="file" accept=".zip,application/zip" data-bh-site-import-file> ';
            echo '<button type="button" class="button button-primary" data-bh-site-import-start>' . OUS_Words::e('admin.site_import.upload') . '</button>';
            echo '<p data-bh-site-import-status aria-live="polite"></p><progress max="100" value="0" hidden data-bh-site-import-progress></progress></div>';
        } else {
            $groups = self::items($data);
            echo '<p>' . OUS_Words::e('admin.site_import.ready', ['name' => (string) $job['name'], 'site' => (string) ($data['options']['home'] ?? '')]) . '</p>';
            echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '" data-bh-site-import-form data-confirm="' . esc_attr(OUS_Words::get('admin.site_import.confirm')) . '">';
            echo '<input type="hidden" name="action" value="ous_debug_action"><input type="hidden" name="ous_plugin" value="site-import"><input type="hidden" name="ous_debug_action" value="apply">';
            wp_nonce_field('ous_debug_site-import');
            echo '<p><button type="button" class="button" data-bh-site-import-tick>' . OUS_Words::e('admin.site_import.tick_changed') . '</button></p>';
            $badges = ['new' => ['admin.site_import.status_new', 'success'], 'changed' => ['admin.site_import.status_changed', 'warning'], 'same' => ['admin.site_import.status_same', 'neutral']];
            foreach ($groups as $label => $items) {
                echo '<fieldset class="bhy-card"><legend><strong>' . esc_html($label) . '</strong></legend>';
                foreach ($items as $it) {
                    [$word, $variant] = $badges[$it['status']];
                    echo '<p><label><input type="checkbox" name="bh_import_items[]" value="' . esc_attr((string) $it['id']) . '" data-status="' . esc_attr((string) $it['status']) . '"> ';
                    echo esc_html((string) $it['label']) . ' ' . BHY_UI::badge(OUS_Words::get($word), ['variant' => $variant]) . '</label></p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- badge() escapes.
                }
                echo '</fieldset>';
            }
            echo '<p class="description">' . OUS_Words::e('admin.site_import.not_included') . '</p>';
            echo '<p><button class="button button-primary">' . OUS_Words::e('admin.site_import.apply') . '</button></p></form>';
            OUS_Debug::button('site-import', 'discard', OUS_Words::get('admin.site_import.discard'), '', '', false);
        }

        $backup = get_option(self::BACKUP, null);
        if (is_array($backup) && !empty($backup['saved'])) {
            echo '<h3>' . OUS_Words::e('admin.site_import.undo_title') . '</h3>';
            echo '<p class="description">' . OUS_Words::e('admin.site_import.undo_desc', ['when' => wp_date(get_option('date_format') . ' ' . get_option('time_format'), (int) $backup['saved'])]) . '</p>';
            OUS_Debug::button('site-import', 'undo', OUS_Words::get('admin.site_import.undo'), '', OUS_Words::get('admin.site_import.undo_confirm'), false);
        }
    }

    /**
     * maybe_unserialize without ever building objects from the file.
     * @return mixed
     */
    public static function unser(string $value) {
        if (!is_serialized($value)) return $value;
        $out = @unserialize(trim($value), ['allowed_classes' => false]); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a broken value stays text.
        return $out === false && $value !== 'b:0;' ? $value : $out;
    }
}

/**
 * Turns the other site's ids into this site's, for post types that point at each other or at
 * files: by address name for posts (including ones just brought over), by file path for files.
 */
final class OUS_Site_Import_Ids {
    /** @var array<int, array<string, mixed>> */
    private $posts;
    /** @var array<int, int> */
    private $media;
    /** @var array<int, int> */
    private $found = [];

    /**
     * @param array<string, mixed> $data
     * @param array<int, int> $media
     */
    public function __construct(array $data, array $media) {
        $this->posts = (array) ($data['posts'] ?? []);
        $this->media = $media;
    }

    /** This site's id for the other site's post, or 0 if it isn't here. */
    public function post(int $old): int {
        if (isset($this->found[$old])) return $this->found[$old];
        $p = $this->posts[$old] ?? null;
        $id = $p ? OUS_Site_Import::find_live($p) : 0;
        if ($id) $this->found[$old] = $id;
        return $id;
    }

    /** This site's id for the other site's file, or 0 if it isn't here. */
    public function media(int $old): int {
        return $this->media[$old] ?? 0;
    }
}
