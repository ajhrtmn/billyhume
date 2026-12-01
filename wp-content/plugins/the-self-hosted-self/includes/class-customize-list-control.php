<?php
if (!defined('ABSPATH')) exit;

/**
 * An editable list in the Customizer (table of contents, testimonials, FAQ): rows with
 * Add / Remove / Move up / Move down. The setting holds the list as a JSON string; sanitize
 * it with BHY_Customize_List_Control::sanitize(). Required lazily, like the other controls.
 */
class BHY_Customize_List_Control extends WP_Customize_Control {
    public $type = 'bhy_list';
    /** @var array<int, array{key: string, label: string, type?: string}> each row's fields; type text|textarea */
    public $fields = [];
    /** @var string label for the Add button */
    public $add_label = '';

    private static bool $script_enqueued = false;

    public function render_content() {
        ?>
        <div class="bhy-cz-list" data-setting-id="<?php echo esc_attr($this->id); ?>"
            data-fields="<?php echo esc_attr((string) wp_json_encode($this->fields)); ?>"
            data-words="<?php echo esc_attr((string) wp_json_encode([
                'add' => $this->add_label !== '' ? $this->add_label : OUS_Words::get('admin.customize_list.add'),
                'remove' => OUS_Words::get('admin.customize_list.remove'),
                'up' => OUS_Words::get('admin.customize_list.up'),
                'down' => OUS_Words::get('admin.customize_list.down'),
                'empty' => OUS_Words::get('admin.customize_list.untitled'),
            ])); ?>">
            <?php if ($this->label) : ?>
                <span class="customize-control-title"><?php echo esc_html($this->label); ?></span>
            <?php endif; ?>
            <?php if ($this->description) : ?>
                <span class="description customize-control-description"><?php echo esc_html($this->description); ?></span>
            <?php endif; ?>
            <div class="bhy-cz-list-rows"></div>
        </div>
        <?php
    }

    public function enqueue(): void {
        if (self::$script_enqueued) return;
        self::$script_enqueued = true;
        wp_enqueue_style('bhy-customizer-controls-ui', OUS_URL . 'assets/css/customizer-controls-ui.css', [], OUS_VER);
        wp_enqueue_script('bhy-customizer-list-control', OUS_URL . 'assets/js/customizer-list-control.js', ['customize-controls'], OUS_VER, true);
    }

    /**
     * Cleans a list setting: known fields only, plain text, empty rows dropped.
     * @param mixed $value JSON string (or array)
     * @param array<int, array{key: string, type?: string}> $fields
     */
    public static function sanitize($value, array $fields): string {
        $rows = is_array($value) ? $value : json_decode((string) $value, true);
        if (!is_array($rows)) return '[]';
        $out = [];
        foreach (array_slice($rows, 0, 100) as $row) {
            if (!is_array($row)) continue;
            $clean = [];
            foreach ($fields as $f) {
                $v = (string) ($row[$f['key']] ?? '');
                $clean[$f['key']] = ($f['type'] ?? 'text') === 'textarea' ? sanitize_textarea_field($v) : sanitize_text_field($v);
            }
            if (implode('', $clean) !== '') $out[] = $clean;
        }
        return (string) wp_json_encode($out);
    }
}
