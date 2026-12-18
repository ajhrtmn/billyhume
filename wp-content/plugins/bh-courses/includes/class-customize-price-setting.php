<?php
if (!defined('ABSPATH')) exit;

/**
 * Customize -> Sales Page -> a course -> Price: the course's real one-time price, the same
 * value as the course screen's "Buy-once price". Saving it updates the store product too.
 * Loaded only while Customize builds its controls (WP_Customize_Setting exists then).
 */
class BHC_Customize_Price_Setting extends WP_Customize_Setting {
    public $type = 'bhc_course_price';
    public int $course_id = 0;

    /** Dollars as the box shows them ("49.00"); '' when the course isn't sold on its own. */
    public function value() {
        $cents = BHC_Gate::purchase_price_cents($this->course_id);
        return $cents > 0 ? number_format($cents / 100, 2, '.', '') : '';
    }

    /** While editing, the preview shows the typed price before it's saved. */
    public function preview() {
        if ($this->is_previewed) return true;
        $value = $this->post_value();
        if ($value === null) return false;
        $course_id = $this->course_id;
        $cents = BHC_Gate::price_to_cents((string) $value);
        add_filter('get_post_metadata', static function ($check, $object_id, $key) use ($course_id, $cents) {
            return ((int) $object_id === $course_id && $key === '_bhc_purchase_price_cents') ? [$cents] : $check;
        }, 10, 3);
        $this->is_previewed = true;
        return true;
    }

    protected function update($value) {
        BHC_Gate::set_purchase_price($this->course_id, BHC_Gate::price_to_cents((string) $value));
        return true;
    }
}
