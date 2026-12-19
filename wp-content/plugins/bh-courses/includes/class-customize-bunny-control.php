<?php
if (!defined('ABSPATH')) exit;

/**
 * Customize -> Sales Page -> a course -> Video: pick from the Bunny library (the same list
 * lessons use), or paste an ID, link or embed code. The setting holds what was picked or
 * pasted; BHC_Sales_Page::bunny_id() cleans it. Loaded only while Customize builds its controls.
 */
class BHC_Customize_Bunny_Control extends WP_Customize_Control {
    public $type = 'bhc_bunny_video';

    public function render_content() {
        $can_browse = class_exists('BHY_MediaToken') && BHY_MediaToken::bunny_api_configured();
        $words = [];
        foreach (['choose', 'change', 'remove', 'none', 'title', 'search', 'loading', 'empty', 'error', 'processing', 'in_lesson', 'more', 'close'] as $k) {
            $words[$k] = BHC_Words::get('admin.sales_video.' . $k);
        }
        $input_id = '_customize-input-' . $this->id;
        ?>
        <div data-bhc-bunny-picker data-setting-id="<?php echo esc_attr($this->id); ?>" data-browse="<?php echo $can_browse ? '1' : ''; ?>"
            data-lessons="<?php echo esc_attr((string) wp_json_encode(self::lesson_video_ids())); ?>"
            data-words="<?php echo esc_attr((string) wp_json_encode($words)); ?>">
            <span class="customize-control-title"><?php echo esc_html($this->label); ?></span>
            <span class="description customize-control-description"><?php echo esc_html($this->description); ?></span>
            <div data-bhc-picker-ui></div>
            <details<?php echo $can_browse ? '' : ' open'; ?>>
                <summary><?php echo BHC_Words::e('admin.sales_video.paste'); ?></summary>
                <label class="screen-reader-text" for="<?php echo esc_attr($input_id); ?>"><?php echo BHC_Words::e('admin.sales_video.paste'); ?></label>
                <input type="text" id="<?php echo esc_attr($input_id); ?>" value="<?php echo esc_attr((string) $this->value()); ?>" <?php $this->link(); ?>>
            </details>
        </div>
        <?php
    }

    /** @return string[] IDs of the videos lessons use, so the list can mark them */
    private static function lesson_video_ids(): array {
        $ids = [];
        foreach (get_posts(['post_type' => 'bh_lesson', 'post_status' => 'any', 'numberposts' => -1, 'fields' => 'ids']) as $lesson_id) {
            foreach ((array) get_post_meta((int) $lesson_id, '_bhc_steps', true) as $step) {
                if (is_array($step) && !empty($step['bunny_guid'])) $ids[] = strtolower((string) $step['bunny_guid']);
            }
        }
        return array_values(array_unique($ids));
    }

    public function enqueue(): void {
        wp_enqueue_style('bhc-customize-video', BHC_URL . 'assets/css/customize-video.css', [], BHC_VER);
        wp_enqueue_script('bhc-customize-video', BHC_URL . 'assets/js/customize-video.js', ['customize-controls', 'wp-api-fetch'], BHC_VER, true);
    }
}
