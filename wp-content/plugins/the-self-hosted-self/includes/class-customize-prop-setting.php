<?php
if (!defined('ABSPATH')) exit;

/**
 * A Customizer setting backed by one BH_Props text property (e.g. words.courses:notes.heading),
 * so wording can be edited next to the Design Suite sliders. Reads and saves only through
 * BH_Props, so the audit log, placeholder check and `wp bh list --changed` all still apply.
 */
class BHY_Customize_Prop_Setting extends WP_Customize_Setting {
    /** @var string */
    public $type = 'bh_prop';
    /** @var string property id, "<provider>:<key>" */
    public $prop = '';

    /** @return string */
    public function value() {
        $row = BH_Props::get($this->prop);
        return is_wp_error($row) ? '' : (string) $row['value'];
    }

    /** Shows the unsaved text in the preview by layering it over the stored overrides. */
    public function preview() {
        if ($this->is_previewed) return true;
        $value = $this->post_value();
        $parsed = BH_Props::parse($this->prop);
        if ($value === null || is_wp_error($parsed)) return false;
        [$provider, $key] = $parsed;
        $inject = static function ($all) use ($provider, $key, $value) {
            $all = is_array($all) ? $all : [];
            $all[$provider][$key] = ['value' => (string) $value, 'by' => 0, 'at' => 0];
            return $all;
        };
        add_filter('option_' . BH_Props::OPTION, $inject);
        add_filter('default_option_' . BH_Props::OPTION, $inject);
        // WHY: the *_Words classes cache their text and empty that cache on this action.
        do_action('bh_props_changed', $provider, $key);
        $this->is_previewed = true;
        return true;
    }

    /**
     * @param mixed $value
     * @return bool
     */
    protected function update($value) {
        return !is_wp_error(BH_Props::set($this->prop, (string) $value));
    }
}
