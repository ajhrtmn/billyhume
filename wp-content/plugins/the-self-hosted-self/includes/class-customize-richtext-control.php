<?php
if (!defined('ABSPATH')) exit;

/**
 * A small word-processor box in the Customizer (bold, italic, text size, color, lists,
 * links), using WordPress's own editor. Sanitize with wp_kses_post. Required lazily.
 */
class BHY_Customize_Richtext_Control extends WP_Customize_Control {
    public $type = 'bhy_richtext';

    private static bool $script_enqueued = false;

    public function render_content() {
        $editor_id = 'bhy-rt-' . preg_replace('/[^a-z0-9_-]/i', '-', $this->id);
        ?>
        <div class="bhy-cz-richtext" data-setting-id="<?php echo esc_attr($this->id); ?>"
            data-words="<?php echo esc_attr((string) wp_json_encode([
                'lineSpacing' => OUS_Words::get('admin.customize_richtext.line_spacing'),
                'tight' => OUS_Words::get('admin.customize_richtext.tight'),
                'normal' => OUS_Words::get('admin.customize_richtext.normal'),
                'relaxed' => OUS_Words::get('admin.customize_richtext.relaxed'),
                'double' => OUS_Words::get('admin.customize_richtext.double'),
            ])); ?>">
            <?php if ($this->label) : ?>
                <span class="customize-control-title"><?php echo esc_html($this->label); ?></span>
            <?php endif; ?>
            <?php if ($this->description) : ?>
                <span class="description customize-control-description"><?php echo esc_html($this->description); ?></span>
            <?php endif; ?>
            <textarea id="<?php echo esc_attr($editor_id); ?>" class="bhy-cz-richtext-area" rows="10"><?php echo esc_textarea((string) $this->value()); ?></textarea>
        </div>
        <?php
    }

    public function enqueue(): void {
        if (self::$script_enqueued) return;
        self::$script_enqueued = true;
        wp_enqueue_editor();
        // WHY: wp_enqueue_editor() prints TinyMCE on admin_print_footer_scripts, which the
        // Customizer never fires; hook the same printers onto the Customizer's own footer.
        if (class_exists('_WP_Editors')) {
            add_action('customize_controls_print_footer_scripts', ['_WP_Editors', 'force_uncompressed_tinymce'], 1);
            add_action('customize_controls_print_footer_scripts', ['_WP_Editors', 'print_default_editor_scripts'], 45);
        }
        wp_enqueue_style('bhy-customizer-controls-ui', OUS_URL . 'assets/css/customizer-controls-ui.css', [], OUS_VER);
        wp_enqueue_script('bhy-customizer-richtext-control', OUS_URL . 'assets/js/customizer-richtext-control.js', ['customize-controls', 'editor'], OUS_VER, true);
    }
}
