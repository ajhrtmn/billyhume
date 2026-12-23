<?php
/**
 * Plugin Name: BH Courses
 * Description: Courses for Billy Hume's site: lessons with video, text, quizzes and downloads, student progress, notes, sales pages and certificates. Sold through BH Monetization when it is active.
 * Version:     0.38.30
 * Requires PHP: 8.2
 * Requires Plugins: the-self-hosted-self
 */
if (!defined('ABSPATH')) exit;

// Version history: see this plugin's CHANGELOG.md (and git log).

define('BHC_VER',  '0.38.30');

define('BHC_PATH', plugin_dir_path(__FILE__));
define('BHC_URL',  plugin_dir_url(__FILE__));

/**
 * A peer plugin depending only on the-self-hosted-self. bh-monetization-woo is optional
 * (class_exists() at init) and enables tier-gating; without it courses are open.
 */
foreach (['words', 'tables', 'post-types', 'activator', 'admin', 'steps', 'progress', 'achievements', 'leaderboard', 'progress-admin', 'instructor-notes', 'video-settings', 'nudges', 'drip-nudges', 'gate', 'render-catalog', 'render-course', 'render-lesson', 'render-landing', 'sales-page', 'course-editor', 'render', 'style-surface', 'crm-integration', 'debug', 'test-suite', 'content-bridge', 'portal-panel', 'comments', 'certificates', 'share-cards', 'blocks', 'bunny', 'reviews', 'downloads', 'feedback', 'notes', 'privacy', 'sessions', 'sessions-admin', 'sessions-portal', 'text-transfer', 'site-import-courses'] as $f) {
    require_once BHC_PATH . "includes/class-$f.php";
}

register_activation_hook(__FILE__, ['BHC_Activator', 'activate']);
register_activation_hook(__FILE__, ['BHC_Sessions', 'activate']);
add_action('plugins_loaded', ['BHC_Activator', 'maybe_upgrade']);
add_action('plugins_loaded', ['BHC_Activator', 'maybe_migrate_content']);
add_action('plugins_loaded', ['BHC_Sessions', 'maybe_upgrade']);

add_action('plugins_loaded', function () {
    if (!defined('BHCORE_LOADED')) {
        add_action('admin_notices', function () {
            echo '<div class="notice notice-error"><p><strong>BH Courses</strong> requires <strong>The Self-Hosted Self</strong> plugin to be installed and active.</p></div>';
        });
        return;
    }

    add_action('init', ['BHC_PostTypes', 'register']);
    add_action('init', ['BHC_Render', 'init']);

    // Opt course surfaces into the ecosystem's standalone chrome (OUS_MenuSync).
    add_filter('bh_standalone_surface', function ($is) {
        if ($is) return true;
        $catalog = (int) get_option('bhc_catalog_page_id', 0);
        return ($catalog && is_page($catalog)) || is_singular(['bh_course', 'bh_lesson']);
    });
    // Hooked at 'init' rather than called at plugins_loaded.
    add_action('init',          ['BHC_Blocks', 'init']);
    add_action('init',          ['BHC_Bunny', 'init']);
    add_action('init', ['BHC_Progress', 'init']);
    add_action('init', ['BHC_Achievements', 'init']);
    add_action('init', ['BHC_Privacy', 'init']);
    add_action('init', ['BHC_Feedback', 'init']);
    add_action('init', ['BHC_Notes', 'init']);
    add_action('init', ['BHC_Downloads', 'init']);
    add_action('init', ['BHC_Render_Landing', 'init']);
    add_action('init', ['BHC_Sales_Page', 'init']);
    add_action('init', ['BHC_Text_Transfer', 'init']);
    add_action('init', ['BHC_Site_Import', 'init']);
    add_action('init', ['BHC_Course_Editor', 'init']);
    add_action('init', ['BHC_Debug', 'init']);
    add_action('init', ['BHC_StyleSurface', 'init']);
    // Design Suite tokens for the lesson screen, via BHY_Style's extension points.
    // Consumed in courses.css as var(--bh-custom-<key>[, fallback]).
    if (class_exists('BHY_Style')) {
        // 'section' places each one in that component's Customizer section (see lesson_video below).
        add_filter('bhy_style_custom_sliders', function ($sliders) {
            $sliders['course_sidebar_width'] = ['label' => BHC_Words::get('admin.design.sidebar_width'), 'section' => 'course_sidebar', 'min' => 200, 'max' => 380, 'step' => 10, 'unit' => 'px', 'default' => 240];
            $sliders['course_video_width']   = ['label' => BHC_Words::get('admin.design.video_width'), 'section' => 'lesson_video', 'min' => 480, 'max' => 1200, 'step' => 10, 'unit' => 'px', 'default' => 820];
            $sliders['course_caption_size']  = ['label' => BHC_Words::get('admin.design.caption_size'), 'section' => 'lesson_video', 'min' => 12, 'max' => 22, 'step' => 1, 'unit' => 'px', 'default' => 14];
            return $sliders;
        });
        add_filter('bhy_style_custom_fonts', function ($fonts) {
            $fonts['course_caption'] = ['label' => BHC_Words::get('admin.design.caption_font'), 'section' => 'lesson_video', 'default' => 'Inter', 'fallback' => 'sans-serif'];
            return $fonts;
        });
        // The Customizer's "Lesson page" panel; opening it shows the first lesson of a course.
        add_filter('bhy_style_areas', function ($areas) {
            $areas['sales'] = [
                'label'       => BHC_Words::get('admin.design.sales_area'),
                'description' => BHC_Words::get('admin.design.sales_area_desc'),
                'priority'    => 24,
                'preview_url' => function () {
                    $page = (int) get_option('bhc_catalog_page_id', 0);
                    return $page ? (string) get_permalink($page) : '';
                },
            ];
            $areas['lesson'] = [
                'label'       => BHC_Words::get('admin.design.lesson_area'),
                'description' => BHC_Words::get('admin.design.lesson_area_desc'),
                'priority'    => 25,
                'preview_url' => function () {
                    $courses = get_posts(['post_type' => 'bh_course', 'post_status' => 'publish', 'numberposts' => 5, 'fields' => 'ids']);
                    foreach ($courses as $course_id) {
                        $lessons = BHC_PostTypes::lesson_order((int) $course_id);
                        if ($lessons) return (string) get_permalink((int) $lessons[0]);
                    }
                    return '';
                },
            ];
            return $areas;
        });
        // WHY: only title font tokens here. Card radius/padding come from core's global
        // sliders, since catalog.css's .ous-catalog-card loads later and wins.
        add_filter('bhy_style_component_tokens', function ($components) {
            $components['course_card'] = [
                'label' => 'Course card',
                'selector' => '.bhc-course-card',
                'tokens' => [
                    'title_font_size'   => ['label' => 'Title text size', 'type' => 'size', 'min' => 13, 'max' => 24, 'step' => 1, 'unit' => 'px', 'default' => 17],
                    'title_font'        => ['label' => 'Title font', 'type' => 'font', 'default' => 'Inter', 'fallback' => 'sans-serif'],
                    // Toggle: checked = hidden.
                    'hide_author'       => ['label' => 'Hide instructor byline', 'type' => 'toggle', 'on' => 'none', 'off' => 'flex', 'default' => false],
                ],
            ];
            // Sales Page: the top bar (core's) moves under it, plus the look shared by every course box.
            if (isset($components['eco_nav'])) $components['eco_nav'] += ['area' => 'sales', 'priority' => 10];
            $components['sales_course'] = [
                'label' => BHC_Words::get('admin.design.sales_boxes'),
                'description' => BHC_Words::get('admin.design.sales_boxes_desc'),
                'area' => 'sales', 'priority' => 20,
                'selector' => '.bhc-sales-course',
                'tokens' => [
                    'page_width'      => ['label' => BHC_Words::get('admin.design.sales_page_width'), 'type' => 'size', 'min' => 1000, 'max' => 1600, 'step' => 20, 'unit' => 'px', 'default' => 1600],
                    'title_font_size' => ['label' => BHC_Words::get('admin.design.sales_title_size'), 'type' => 'size', 'min' => 20, 'max' => 72, 'step' => 1, 'unit' => 'px', 'default' => 40],
                    'title_logo_width' => ['label' => BHC_Words::get('admin.design.sales_title_logo_width'), 'type' => 'size', 'min' => 200, 'max' => 600, 'step' => 10, 'unit' => 'px', 'default' => 420],
                    'radius'          => ['label' => 'Corner radius', 'type' => 'size', 'min' => 0, 'max' => 32, 'step' => 1, 'unit' => 'px', 'default' => 16],
                    'glow'            => ['label' => BHC_Words::get('admin.design.sales_glow'), 'type' => 'size', 'min' => 0, 'max' => 60, 'step' => 1, 'unit' => '%', 'default' => 25],
                    'buy_bg'          => ['label' => BHC_Words::get('admin.design.sales_buy_bg'), 'type' => 'color', 'default' => '#5d986b'],
                    'buy_text'        => ['label' => BHC_Words::get('admin.design.sales_buy_text'), 'type' => 'color', 'default' => '#0a090c'],
                    'price_color'     => ['label' => BHC_Words::get('admin.design.sales_price_color'), 'type' => 'color', 'default' => '#5d986b'],
                    'feature_icon_size' => ['label' => BHC_Words::get('admin.design.sales_feature_icon_size'), 'type' => 'size', 'min' => 32, 'max' => 160, 'step' => 2, 'unit' => 'px', 'default' => 64],
                    'testi_bg'        => ['label' => BHC_Words::get('admin.design.sales_testi_bg'), 'type' => 'color', 'default' => '#1e1924'],
                    'testi_border'    => ['label' => BHC_Words::get('admin.design.sales_testi_border'), 'type' => 'color', 'default' => '#41704d'],
                    'testi_text'      => ['label' => BHC_Words::get('admin.design.sales_testi_text'), 'type' => 'color', 'default' => '#f3eef7'],
                    'testimonial_speed' => ['label' => BHC_Words::get('admin.design.sales_testi_speed'), 'type' => 'size', 'min' => 3, 'max' => 20, 'step' => 1, 'unit' => 's', 'default' => 8],
                    'price_size'      => ['label' => BHC_Words::get('admin.design.sales_price_size'), 'type' => 'size', 'min' => 18, 'max' => 72, 'step' => 1, 'unit' => 'px', 'default' => 40],
                ],
                'words' => [
                    'words.courses:sales.buy_now'  => ['label' => BHC_Words::get('admin.design.sales_w_buy'), 'selector' => '.bhc-sales-buy'],
                    'words.courses:sales.contents' => ['label' => BHC_Words::get('admin.design.sales_w_contents')],
                ],
            ];
            // Lesson page sections, in the order they appear in the Customizer.
            $components['course_sidebar'] = [
                'label' => BHC_Words::get('admin.design.sidebar'),
                'description' => BHC_Words::get('admin.design.sidebar_desc'),
                'area' => 'lesson', 'priority' => 10,
                'selector' => '.bhc-course-sidebar',
                'tokens' => [
                    'radius'         => ['label' => 'Corner radius', 'type' => 'size', 'min' => 0, 'max' => 24, 'step' => 1, 'unit' => 'px', 'default' => 10],
                    'padding'        => ['label' => 'Padding',       'type' => 'size', 'min' => 0, 'max' => 32, 'step' => 1, 'unit' => 'px', 'default' => 16],
                    'item_font_size' => ['label' => 'Lesson row text size', 'type' => 'size', 'min' => 11, 'max' => 18, 'step' => 1, 'unit' => 'px', 'default' => 13],
                    'current_highlight' => ['label' => BHC_Words::get('admin.design.current_highlight'), 'type' => 'size', 'min' => 0, 'max' => 30, 'step' => 1, 'unit' => '%', 'default' => 12],
                    'done_highlight' => ['label' => BHC_Words::get('admin.design.done_highlight'), 'type' => 'size', 'min' => 0, 'max' => 20, 'step' => 1, 'unit' => '%', 'default' => 6],
                ],
            ];
            $components['lesson_video'] = [
                'label' => BHC_Words::get('admin.design.video'),
                'description' => BHC_Words::get('admin.design.video_desc'),
                'area' => 'lesson', 'priority' => 20,
                'selector' => '.bhc-video-wrap, .bhc-step-caption',
                'tokens' => [], // its sliders are the custom ones above
            ];
            // data-* selectors: Etch blanks classes on lesson markup.
            $components['lesson_notes'] = [
                'label' => BHC_Words::get('admin.design.notes'),
                'description' => BHC_Words::get('admin.design.notes_desc'),
                'area' => 'lesson', 'priority' => 30,
                'selector' => '[data-bhc-notes]',
                'tokens' => [
                    'heading_font_size' => ['label' => BHC_Words::get('admin.design.notes_heading_size'), 'type' => 'size', 'min' => 12, 'max' => 32, 'step' => 1, 'unit' => 'px', 'default' => 18],
                    'hint_font_size'    => ['label' => BHC_Words::get('admin.design.notes_hint_size'), 'type' => 'size', 'min' => 11, 'max' => 22, 'step' => 1, 'unit' => 'px', 'default' => 13],
                    'body_font_size'    => ['label' => BHC_Words::get('admin.design.notes_body_size'), 'type' => 'size', 'min' => 70, 'max' => 140, 'step' => 5, 'unit' => '%', 'default' => 100],
                    'note_font_size'    => ['label' => BHC_Words::get('admin.design.notes_note_size'), 'type' => 'size', 'min' => 70, 'max' => 140, 'step' => 5, 'unit' => '%', 'default' => 100],
                    'radius'            => ['label' => 'Corner radius', 'type' => 'size', 'min' => 0, 'max' => 24, 'step' => 1, 'unit' => 'px', 'default' => 10],
                    'padding'           => ['label' => 'Padding', 'type' => 'size', 'min' => 8, 'max' => 40, 'step' => 1, 'unit' => 'px', 'default' => 20],
                ],
                'words' => [
                    'words.courses:notes.heading'       => ['label' => BHC_Words::get('admin.design.notes_w_heading'), 'selector' => '[data-bhc-notes] > h2'],
                    'words.courses:notes.instructions'  => ['label' => BHC_Words::get('admin.design.notes_w_instructions'), 'selector' => '[data-bhc-notes-hint]', 'multiline' => true],
                    'words.courses:notes.placeholder'   => ['label' => BHC_Words::get('admin.design.notes_w_placeholder'), 'selector' => '[data-bhc-note-form] textarea', 'attr' => 'placeholder'],
                    'words.courses:notes.bookmark'      => ['label' => BHC_Words::get('admin.design.notes_w_bookmark'), 'selector' => '[data-bhc-note-bookmark-label]'],
                    'words.courses:notes.save'          => ['label' => BHC_Words::get('admin.design.notes_w_save'), 'selector' => '[data-bhc-note-form] [type="submit"]'],
                ],
            ];
            $components['progress_bar'] = [
                'label' => BHC_Words::get('admin.design.progress'),
                'description' => BHC_Words::get('admin.design.progress_desc'),
                'area' => 'lesson', 'priority' => 40,
                'selector' => '.bhc-progress-bar',
                'tokens' => [
                    'height' => ['label' => 'Bar height', 'type' => 'size', 'min' => 4, 'max' => 16, 'step' => 1, 'unit' => 'px', 'default' => 6],
                    'radius' => ['label' => 'Bar corner radius', 'type' => 'size', 'min' => 0, 'max' => 999, 'step' => 1, 'unit' => 'px', 'default' => 999],
                ],
            ];
            // The single-course page's "Taught by" row (separate from the card byline).
            $components['course_page'] = [
                'label' => 'Course page',
                'selector' => '.bhc-course-instructor-row',
                'tokens' => [
                    'hide_author' => ['label' => 'Hide "Taught by" instructor row', 'type' => 'toggle', 'on' => 'none', 'off' => 'flex', 'default' => false],
                ],
            ];
            return $components;
        }, 20); // WHY: after core's filter, so core's eco_nav exists to be moved under Sales Page.
        // Default "Open Live Editor" destination: the course catalog.
        add_filter('bhy_customizer_default_preview_url', function ($url) {
            $catalog = (int) get_option('bhc_catalog_page_id', 0);
            return $catalog ? get_permalink($catalog) : $url;
        });
    }
    add_action('init', ['BHC_CrmIntegration', 'init']);
    add_action('init', ['BHC_ProgressAdmin', 'init']);
    add_action('init', ['BHC_InstructorNotes', 'init']);
    add_action('init', ['BHC_VideoSettings', 'init']);
    add_action('admin_notices', ['BHC_VideoSettings', 'maybe_show_notice']);
    add_action('init', ['BHC_Nudges', 'init']);
    add_action('init', ['BHC_DripNudges', 'init']);
    if (class_exists('OUS_TestRunner')) add_action('init', ['BHC_TestSuite', 'init']);
    if (class_exists('BH_Content')) add_action('init', ['BHC_ContentBridge', 'init']);
    add_action('init', ['BHC_PortalPanel', 'init']);
    add_action('init', ['BHC_Comments', 'init']);
    add_action('init', ['BHC_Certificates', 'init']);
    add_action('init', ['BHC_ShareCards', 'init']);
    add_action('init', ['BHC_Reviews', 'init']);
    add_action('init', ['BHC_Gate', 'init']);
    add_action('init', ['BHC_SessionsAdmin', 'init']);
    add_action('init', ['BHC_SessionsPortal', 'init']);
    add_action('init', function () {
        if (class_exists('BH_Event')) {
            BH_Event::register_event_type('bhc/session_booked', ['starts_at' => 'string', 'instructor_id' => 'int']);
        }
    }, 20);
    // WHY: PHP_INT_MAX so the step-walker markup is appended after the theme's (Etch's)
    // own the_content pass, which otherwise strips the step wrappers' classes.
    add_filter('the_content', function ($content) {
        if (get_post_type() === 'bh_lesson' && is_singular('bh_lesson') && in_the_loop() && is_main_query()) {
            return $content . BHC_Render_Lesson::render_lesson_steps(get_the_ID());
        }
        // Course permalink renders the full course view. WHY: static reentrancy guard,
        // since render_course_header() applies the_content to the description.
        static $rendering_course = false;
        if (!$rendering_course && get_post_type() === 'bh_course' && is_singular('bh_course') && in_the_loop() && is_main_query()) {
            $rendering_course = true;
            $out = BHC_Render_Course::render_course(['id' => get_the_ID()]);
            $rendering_course = false;
            return $out;
        }
        return $content;
    }, PHP_INT_MAX);

    // WHY: BH_SEO echoes at wp_head, before the_content, so set course SEO here.
    add_action('template_redirect', function () {
        if (is_singular('bh_course') && class_exists('BHC_Render_Course')) {
            BHC_Render_Course::set_seo_data(get_queried_object_id());
        }
    });

    // Never page-cache lesson/course views: they're per-student, and video steps embed
    // signed URLs that expire (~4h) before a typical page cache does.
    add_action('template_redirect', function () {
        if (!is_singular(['bh_lesson', 'bh_course'])) return;
        if (!defined('DONOTCACHEPAGE')) define('DONOTCACHEPAGE', true);
        if (!defined('DONOTCACHEOBJECT')) define('DONOTCACHEOBJECT', true);
        nocache_headers();
    });

    add_action('add_meta_boxes', ['BHC_Admin', 'add_meta_boxes']);
    // Courses use the classic editor: post_content is only the description, and the
    // Course Details metabox is the real builder.
    add_filter('use_block_editor_for_post_type', function ($use, $post_type) {
        return $post_type === 'bh_course' ? false : $use;
    }, 10, 2);
    add_action('init', ['BHC_Admin', 'register_lesson_meta']);
    add_action('rest_after_insert_bh_lesson', function ($post) { BHC_Admin::reconcile_lesson_placement($post->ID); });
    add_filter('views_edit-bh_course', ['BHC_Admin', 'add_catalog_view_link']);
    add_action('admin_init', ['BHC_Activator', 'ensure_catalog_page']);
    add_action('admin_init', ['BHC_Activator', 'maybe_flush_after_archive_removal'], 11);
    add_action('admin_init', ['BHC_Activator', 'maybe_backfill_lesson_course_ids'], 12);
    add_action('restrict_manage_posts', ['BHC_Admin', 'lesson_course_filter']);
    add_action('pre_get_posts', ['BHC_Admin', 'apply_lesson_course_filter']);
    add_filter('post_row_actions', ['BHC_Admin', 'course_lessons_row_action'], 10, 2);
    add_action('add_meta_boxes_page', ['BHC_Admin', 'add_page_backlink_meta_box']);
    add_action('save_post_bh_course', ['BHC_Admin', 'save_course']);
    add_action('save_post_bh_course', ['BHC_Admin', 'save_catalog_details']);
    add_action('save_post_bh_course', ['BHC_Admin', 'save_site_menu_settings']);
    add_action('admin_post_bhc_create_page', ['BHC_Admin', 'create_course_page_action']);
    add_action('wp_trash_post', ['BHC_Admin', 'maybe_resync_menu_for_post']);
    add_action('untrash_post', ['BHC_Admin', 'maybe_resync_menu_for_post']);
    add_action('before_delete_post', ['BHC_Admin', 'maybe_resync_menu_for_post']);
    add_action('save_post_bh_lesson', ['BHC_Admin', 'save_lesson']);
    add_action('admin_enqueue_scripts', ['BHC_Admin', 'enqueue_admin_assets']);
    OUS_ListTable::register('bh_course', ['bhc_lessons' => 'Lessons', 'bhc_gate' => 'Access'], ['BHC_Admin', 'course_column_content']);
    OUS_ListTable::register('bh_lesson', ['bhc_course' => 'Course'], ['BHC_Admin', 'lesson_column_content']);
    add_filter('post_row_actions', ['BHC_Admin', 'lesson_row_actions'], 10, 2);
    add_filter('post_row_actions', ['BHC_Admin', 'course_row_actions'], 10, 2);
    add_action('admin_post_bhc_duplicate_lesson', ['BHC_Admin', 'handle_duplicate_lesson']);
    add_action('admin_post_bhc_unassign_lesson', ['BHC_Admin', 'handle_unassign_lesson']);
    add_action('admin_post_bhc_duplicate_course', ['BHC_Admin', 'handle_duplicate_course']);
    add_action('admin_post_bhc_restore_course_revision', ['BHC_Admin', 'handle_restore_course_revision']);
    add_action('before_delete_post', ['BHC_Admin', 'cleanup_deleted_course']);
    add_action('before_delete_post', ['BHC_Admin', 'cleanup_deleted_lesson']);

    add_action('wp_ajax_bhc_submit_quiz', ['BHC_Progress', 'ajax_submit_quiz']);
    add_action('wp_ajax_bhc_mark_complete', ['BHC_Progress', 'ajax_mark_complete']);
    add_action('wp_ajax_bhc_update_watch_progress', ['BHC_Progress', 'ajax_update_watch_progress']);
    add_action('wp_ajax_bhc_save_video_position', ['BHC_Progress', 'ajax_save_video_position']);
    add_action('wp_ajax_bhc_mark_annotation', ['BHC_Progress', 'ajax_mark_annotation']);
    add_action('wp_ajax_bhc_bunny_preview', ['BHC_Bunny', 'ajax_preview']);
    add_action('wp_ajax_bhc_submit_review', ['BHC_Reviews', 'ajax_submit_review']);
});

// Debug Tools section — same shared page every other plugin uses.
add_filter('ous_debug_tools', function ($tools) {
    $tools['bh-courses'] = [
        'label'  => 'BH Courses',
        'render' => ['BHC_Debug', 'render_section'],
        'handle' => ['BHC_Debug', 'handle_action'],
        'reset'  => ['BHC_Debug', 'reset'],
        'group'  => OUS_Debug::GROUP_SEED_RESET,
    ];
    return $tools;
});
