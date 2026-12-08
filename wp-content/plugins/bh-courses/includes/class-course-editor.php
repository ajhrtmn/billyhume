<?php
if (!defined('ABSPATH')) exit;

/**
 * Course edit screen: adds Font, Size and Line spacing menus to the description editor
 * (the same lists as the Customize text boxes, from core), and loads the fonts used on
 * the course page. Other editors (lessons, pages, posts) are left alone.
 */
class BHC_Course_Editor {
    public static function init(): void {
        if (!class_exists('BHY_Style') || !method_exists('BHY_Style', 'editor_size_menu')) return;
        add_filter('mce_buttons', [self::class, 'buttons'], 10, 2);
        add_filter('tiny_mce_before_init', [self::class, 'settings'], 10, 2);
        add_action('wp_enqueue_scripts', [self::class, 'enqueue_fonts']);
        add_action('admin_enqueue_scripts', [self::class, 'enqueue_admin']);
    }

    /** Only the main description box on a course's edit screen. */
    private static function is_course_editor(string $editor_id): bool {
        if ($editor_id !== 'content' || !function_exists('get_current_screen')) return false;
        $screen = get_current_screen();
        return $screen && $screen->base === 'post' && $screen->post_type === 'bh_course';
    }

    /**
     * @param string[] $buttons
     * @return string[]
     */
    public static function buttons(array $buttons, string $editor_id = ''): array {
        if (!self::is_course_editor($editor_id)) return $buttons;
        $at = array_search('formatselect', $buttons, true);
        $add = ['fontselect', 'fontsizeselect', 'styleselect'];
        if ($at === false) return array_merge($add, $buttons);
        array_splice($buttons, (int) $at + 1, 0, $add);
        return $buttons;
    }

    /**
     * @param array<string, mixed> $init
     * @return array<string, mixed>
     */
    public static function settings(array $init, string $editor_id = ''): array {
        if (!self::is_course_editor($editor_id)) return $init;
        $fonts = [];
        foreach (BHY_Style::editor_font_menu() as $label => $family) $fonts[] = $label . '=' . $family;
        $init['font_formats'] = implode(';', $fonts);
        $sizes = [];
        // WHY: TinyMCE splits this list on spaces, so labels use no-break spaces.
        foreach (BHY_Style::editor_size_menu() as $label => $em) $sizes[] = str_replace(' ', "\u{00a0}", $label) . '=' . $em;
        $init['fontsize_formats'] = implode(' ', $sizes);
        $init['style_formats'] = (string) wp_json_encode([['title' => OUS_Words::get('admin.customize_richtext.line_spacing'), 'items' => BHY_Style::editor_line_spacing()]]);
        // The box loads every font in its menu; WHY: content_css is comma-separated.
        $css = str_replace(',', '%2C', BHY_Style::preview_all_fonts_url());
        // Font/Size menus say "Site font" / "Normal" on unstyled text (core's editor-menu-labels.js).
        $init['bhy_labels'] = true;
        $init['bhy_label_font'] = OUS_Words::get('admin.customize_richtext.site_font');
        $init['bhy_label_size'] = OUS_Words::get('admin.customize_richtext.size_normal');
        $init['content_css'] = trim(((string) ($init['content_css'] ?? '')) . ',' . $css, ',');
        return $init;
    }

    public static function enqueue_admin(string $hook): void {
        if (($hook !== 'post.php' && $hook !== 'post-new.php') || get_post_type() !== 'bh_course' || !defined('OUS_URL')) return;
        wp_enqueue_script('bhy-editor-menu-labels', OUS_URL . 'assets/js/editor-menu-labels.js', [], OUS_VER, true);
    }

    /** On a course page, the fonts its description uses. */
    public static function enqueue_fonts(): void {
        if (!is_singular('bh_course')) return;
        $url = BHY_Style::fonts_url_for_text((string) get_post_field('post_content', (int) get_queried_object_id()));
        if ($url !== '') wp_enqueue_style('bhc-course-fonts', $url, [], null);
    }
}
