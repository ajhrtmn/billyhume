<?php
if (!defined('ABSPATH')) exit;

/**
 * Clears the page cache (WP Super Cache on the live site) when something changes that a cache
 * plugin can't see: our settings, colors, wording and plugin updates. Posts and pages are its own job.
 */
class OUS_PageCache {
    /** Settings that change what visitors see. Other plugins can add theirs with the 'bh_page_cache_options' filter. */
    const OPTIONS = ['bhc_sales', 'bhy_style_settings', 'automatic_css_settings', 'etch_styles', 'etch_loops', 'blogname', 'blogdescription', 'page_on_front'];

    private static bool $pending = false;

    public static function init(): void {
        foreach (['updated_option', 'added_option', 'deleted_option'] as $hook) add_action($hook, [self::class, 'option_changed']);
        foreach (['bh_props_changed', 'upgrader_process_complete', 'customize_save_after', 'switch_theme', 'activated_plugin', 'deactivated_plugin'] as $hook) {
            add_action($hook, [self::class, 'clear'], 10, 0);
        }
        // One clear per request, after everything is saved.
        add_action('shutdown', [self::class, 'run'], 5);
    }

    /** @param mixed $option */
    public static function option_changed($option): void {
        if (in_array($option, (array) apply_filters('bh_page_cache_options', self::OPTIONS), true)) self::clear();
    }

    public static function clear(): void {
        self::$pending = true;
    }

    public static function run(): void {
        if (!self::$pending) return;
        self::$pending = false;
        if (function_exists('wp_cache_clear_cache')) wp_cache_clear_cache();
    }

    /** @return array<int, mixed> */
    public static function run_tests(): array {
        $before = self::$pending;
        self::$pending = false;
        self::option_changed('some_unrelated_option');
        $ignored = self::$pending;
        self::option_changed('bhc_sales');
        $noticed = self::$pending;
        self::$pending = $before;
        return [OUS_TestRunner::assert_same([false, true], [$ignored, $noticed], 'Page cache: a Sales Page change clears saved pages, an unrelated setting doesn\'t')];
    }
}
