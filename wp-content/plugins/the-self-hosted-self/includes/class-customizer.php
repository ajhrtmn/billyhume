<?php
if (!defined('ABSPATH')) exit;

/**
 * Design Suite controls in the native Customizer, previewed via postMessage and saved to
 * the same bhy_style_settings option. Covers component tokens, sliders, fonts and custom
 * CSS; global scheme editing stays on the Design Suite page.
 */
class BHY_Customizer {
    public static function init(): void {
        add_action('customize_register', [__CLASS__, 'register']);
        add_action('customize_preview_init', [__CLASS__, 'enqueue_preview_script']);
        add_action('customize_controls_enqueue_scripts', [__CLASS__, 'enqueue_controls_script']);
    }

    /** @param \WP_Customize_Manager $wp_customize */
    public static function register($wp_customize): void {
        if (!class_exists('BHY_Style') || !class_exists('WP_Customize_Control')) return;
        require_once __DIR__ . '/class-customize-range-control.php';
        require_once __DIR__ . '/class-customize-list-control.php';
        require_once __DIR__ . '/class-customize-richtext-control.php';

        $wp_customize->add_panel('bhy_live_design', [
            'title'       => OUS_Words::get('admin.customizer.design_suite_live'),
            'description' => OUS_Words::get('admin.customizer.same_granular_tokens_as_settings')
                . "\n\n" . OUS_Words::get('admin.customizer.click_any_styled_element_preview'),
            'priority'    => 30,
        ]);

        // One top-level panel per page area ("Lesson page"…), so a section sits under the page it changes.
        $priority = 20;
        foreach (self::areas() as $area => $adef) {
            $wp_customize->add_panel('bhy_area_' . $area, [
                'title'       => (string) ($adef['label'] ?? $area),
                'description' => (string) ($adef['description'] ?? ''),
                'priority'    => (int) ($adef['priority'] ?? $priority++),
            ]);
        }

        $components = BHY_Style::component_tokens();
        foreach ($components as $group => $def) {
            $safe_group = sanitize_key($group);
            $section_id = 'bhy_live_component_' . $safe_group;
            $wp_customize->add_section($section_id, [
                'title'       => $def['label'] ?? ucwords(str_replace('_', ' ', $group)),
                'panel'       => self::panel_for($def),
                'description' => (string) ($def['description'] ?? ''),
                'priority'    => (int) ($def['priority'] ?? 160),
            ]);
        }

        // Plugin sliders/fonts join their component's section when they name one ('section' => group).
        $sliders = BHY_Style::custom_sliders();
        $fonts   = BHY_Style::custom_fonts();
        $loose_sliders = array_filter($sliders, fn($def) => !isset($components[$def['section'] ?? '']));
        $loose_fonts   = array_filter($fonts, fn($def) => !isset($components[$def['section'] ?? '']));
        if ($loose_sliders || $loose_fonts) {
            $wp_customize->add_section('bhy_live_plugin_adjustments', [
                'title' => OUS_Words::get('admin.customizer.plugin_adjustments'),
                'panel' => 'bhy_live_design',
            ]);
        }
        foreach ($sliders as $key => $def) {
            $section = isset($components[$def['section'] ?? '']) ? 'bhy_live_component_' . sanitize_key($def['section']) : 'bhy_live_plugin_adjustments';
            self::add_size_control($wp_customize, $section, 'bhy_style_settings[custom][' . $key . ']', $def);
        }
        foreach ($fonts as $key => $def) {
            $section = isset($components[$def['section'] ?? '']) ? 'bhy_live_component_' . sanitize_key($def['section']) : 'bhy_live_plugin_adjustments';
            self::add_font_control($wp_customize, $section, 'bhy_style_settings[custom_fonts][' . $key . ']', $def);
        }

        // Counterpart of the Design Suite page's Custom CSS section.
        $wp_customize->add_section('bhy_live_custom_css', [
            'title'       => OUS_Words::get('admin.customizer.custom_css'),
            'panel'       => 'bhy_live_design',
            'description' => OUS_Words::get('admin.customizer.anything_component_sections_above_don'),
        ]);

        // Same visual rule editor as the Design Suite page; both write
        // custom_css_rules through BHY_Style::sanitize_custom_css_rules().
        require_once __DIR__ . '/class-customize-css-rules-control.php';
        $wp_customize->add_setting('bhy_style_settings[custom_css_rules]', [
            'type'              => 'option',
            'default'           => BHY_Style::get()['custom_css_rules'] ?? [],
            'sanitize_callback' => ['BHY_Style', 'sanitize_custom_css_rules'],
            'transport'         => 'postMessage',
        ]);
        $wp_customize->add_control(new \BHY_Customize_Css_Rules_Control($wp_customize, 'bhy_style_settings[custom_css_rules]', [
            'section'  => 'bhy_live_custom_css',
            'settings' => 'bhy_style_settings[custom_css_rules]',
            'priority' => 5,
        ]));

        // Raw-CSS escape hatch using WP core's Code Editor control; the
        // preview script swaps the <style> tag via postMessage.
        if (class_exists('WP_Customize_Code_Editor_Control')) {
            $wp_customize->add_setting('bhy_style_settings[custom_css]', [
                'type'              => 'option',
                'default'           => '',
                'sanitize_callback' => function ($val) {
                    return substr(str_ireplace(['</style', '<script'], ['<\/style', '<\/script'], (string) $val), 0, 20000);
                },
                'transport' => 'postMessage',
            ]);
            $wp_customize->add_control(new \WP_Customize_Code_Editor_Control($wp_customize, 'bhy_style_settings[custom_css]', [
                'label'     => 'Advanced / raw CSS',
                'section'   => 'bhy_live_custom_css',
                'settings'  => 'bhy_style_settings[custom_css]',
                'code_type' => 'text/css',
                'priority'  => 20,
            ]));
        }

        foreach ($components as $group => $def) {
            $safe_group = sanitize_key($group);
            $section_id = 'bhy_live_component_' . $safe_group;
            foreach (($def['tokens'] ?? []) as $key => $tdef) {
                $id   = 'bhy_style_settings[components][' . $safe_group . '][' . sanitize_key($key) . ']';
                $type = $tdef['type'] ?? 'size';
                if ($type === 'color') {
                    self::add_color_control($wp_customize, $section_id, $id, $tdef);
                } elseif ($type === 'font') {
                    self::add_font_control($wp_customize, $section_id, $id, $tdef);
                } elseif ($type === 'toggle') {
                    self::add_toggle_control($wp_customize, $section_id, $id, $tdef);
                } else {
                    self::add_size_control($wp_customize, $section_id, $id, $tdef);
                }
            }
            foreach (self::words_for($def) as $prop => $wdef) {
                self::add_words_control($wp_customize, $section_id, $prop, $wdef);
            }
        }
    }

    /**
     * Page areas via bhy_style_areas: [key => [label, description, priority, preview_url]].
     * preview_url may be a callable, resolved only when the Customizer opens.
     * @return array<string, array<string, mixed>>
     */
    public static function areas(): array {
        $areas = apply_filters('bhy_style_areas', []);
        return is_array($areas) ? $areas : [];
    }

    /** @param array<string, mixed> $def a component's definition */
    private static function panel_for(array $def): string {
        $area = (string) ($def['area'] ?? '');
        return ($area !== '' && isset(self::areas()[$area])) ? 'bhy_area_' . sanitize_key($area) : 'bhy_live_design';
    }

    /**
     * A component's wording boxes: 'words' => [prop id => [label, selector, attr, multiline]].
     * Only text properties that BH_Props knows (a typo'd id is skipped, not fatal).
     * @param array<string, mixed> $def
     * @return array<string, array<string, mixed>>
     */
    private static function words_for(array $def): array {
        if (!class_exists('BH_Props') || empty($def['words']) || !is_array($def['words'])) return [];
        $out = [];
        foreach ($def['words'] as $prop => $wdef) {
            if (!is_wp_error(BH_Props::parse((string) $prop))) $out[(string) $prop] = is_array($wdef) ? $wdef : ['label' => (string) $wdef];
        }
        return $out;
    }

    /** Customizer setting id for a property; only [a-z0-9_] because the control's DOM id is built from it. */
    public static function prop_setting_id(string $prop): string {
        return 'bh_prop_' . preg_replace('/[^a-z0-9_]/', '_', strtolower($prop));
    }

    /** @param array<string, mixed> $def */
    private static function add_words_control(\WP_Customize_Manager $wp_customize, string $section, string $prop, array $def): void {
        require_once __DIR__ . '/class-customize-prop-setting.php';
        $id = self::prop_setting_id($prop);
        $row = BH_Props::get($prop);
        $default = is_wp_error($row) ? '' : (string) $row['default'];
        $wp_customize->add_setting(new \BHY_Customize_Prop_Setting($wp_customize, $id, [
            'prop'              => $prop,
            'capability'        => 'manage_options',
            'default'           => $default,
            // A WP_Error here shows under the box and blocks Publish (e.g. a dropped {placeholder}).
            'sanitize_callback' => fn($val) => BH_Props::validate($prop, (string) $val),
            'transport'         => !empty($def['selector']) ? 'postMessage' : 'refresh',
        ]));
        $wp_customize->add_control($id, [
            'label'       => (string) ($def['label'] ?? $prop),
            // WHY: WP prints control descriptions unescaped.
            'description' => esc_html(OUS_Words::get('admin.customizer.original_text', ['text' => wp_strip_all_tags($default)])),
            'section'     => $section,
            'settings'    => $id,
            'type'        => !empty($def['multiline']) ? 'textarea' : 'text',
            'priority'    => 100,
        ]);
    }

    /** @param array<string, mixed> $def */
    private static function add_size_control(\WP_Customize_Manager $wp_customize, string $section, string $id, array $def): void {
        $min = $def['min'] ?? 0;
        $max = $def['max'] ?? 999999;
        $default = $def['default'] ?? 0;
        $wp_customize->add_setting($id, [
            'type'              => 'option',
            'default'           => $default,
            'sanitize_callback' => function ($val) use ($min, $max, $default) {
                return BHY_Style::safe_number($val, $min, $max, $default);
            },
            'transport' => 'postMessage',
        ]);
        $wp_customize->add_control(new BHY_Customize_Range_Control($wp_customize, $id, [
            'label'       => $def['label'] ?? $id,
            'section'     => $section,
            'settings'    => $id,
            'input_attrs' => ['min' => $min, 'max' => $max, 'step' => $def['step'] ?? 1],
            'unit'        => $def['unit'] ?? 'px',
        ]));
    }

    /** @param array<string, mixed> $def */
    private static function add_color_control(\WP_Customize_Manager $wp_customize, string $section, string $id, array $def): void {
        $wp_customize->add_setting($id, [
            'type'              => 'option',
            'default'           => $def['default'] ?? '#000000',
            'sanitize_callback' => ['BHY_Style', 'safe_color'],
            'transport'         => 'postMessage',
        ]);
        $wp_customize->add_control(new \WP_Customize_Color_Control($wp_customize, $id, [
            'label'    => $def['label'] ?? $id,
            'section'  => $section,
            'settings' => $id,
        ]));
    }

    /** @param array<string, mixed> $def */
    private static function add_font_control(\WP_Customize_Manager $wp_customize, string $section, string $id, array $def): void {
        $default = $def['default'] ?? '';
        $wp_customize->add_setting($id, [
            'type'              => 'option',
            'default'           => $default,
            'sanitize_callback' => function ($val) use ($default) {
                $val = sanitize_text_field($val);
                return $val !== '' ? $val : $default;
            },
            'transport' => 'postMessage',
        ]);
        $wp_customize->add_control($id, [
            'label'       => ($def['label'] ?? $id) . ' (any Google Font name)',
            'section'     => $section,
            'settings'    => $id,
            'type'        => 'text',
        ]);
    }

    /** @param array<string, mixed> $def */
    private static function add_toggle_control(\WP_Customize_Manager $wp_customize, string $section, string $id, array $def): void {
        $default = !empty($def['default']);
        $wp_customize->add_setting($id, [
            'type'              => 'option',
            'default'           => $default,
            'sanitize_callback' => function ($val) {
                return !empty($val) && $val !== '0';
            },
            'transport' => 'postMessage',
        ]);
        $wp_customize->add_control($id, [
            'label'    => $def['label'] ?? $id,
            'section'  => $section,
            'settings' => $id,
            'type'     => 'checkbox',
        ]);
    }

    public static function enqueue_preview_script(): void {
        if (!class_exists('BHY_Style')) return;
        wp_enqueue_script('bhy-customizer-preview', OUS_URL . 'assets/js/customizer-preview.js', ['customize-preview'], OUS_VER, true);

        $schema = [];
        foreach (BHY_Style::custom_sliders() as $key => $def) {
            $schema[] = [
                'id'   => 'bhy_style_settings[custom][' . $key . ']',
                'var'  => '--bh-custom-' . $key,
                'unit' => $def['unit'] ?? 'px',
            ];
        }
        foreach (BHY_Style::custom_fonts() as $key => $def) {
            $schema[] = [
                'id'       => 'bhy_style_settings[custom_fonts][' . $key . ']',
                'var'      => '--bh-custom-font-' . $key,
                'isFont'   => true,
                'fallback' => preg_replace('/[^a-z-]/', '', strtolower($def['fallback'] ?? 'sans-serif')) ?: 'sans-serif',
            ];
        }
        foreach (BHY_Style::component_tokens() as $group => $def) {
            $safe_group = sanitize_key($group);
            foreach (($def['tokens'] ?? []) as $key => $tdef) {
                $safe_key = sanitize_key($key);
                $type = $tdef['type'] ?? 'size';
                $var = '--bh-comp-' . $safe_group . '-' . $safe_key;
                $id  = 'bhy_style_settings[components][' . $safe_group . '][' . $safe_key . ']';
                if ($type === 'font') {
                    $schema[] = [
                        'id'       => $id,
                        'var'      => $var,
                        'isFont'   => true,
                        'fallback' => preg_replace('/[^a-z-]/', '', strtolower($tdef['fallback'] ?? 'sans-serif')) ?: 'sans-serif',
                    ];
                } elseif ($type === 'color') {
                    $schema[] = ['id' => $id, 'var' => $var, 'unit' => ''];
                } elseif ($type === 'toggle') {
                    $schema[] = [
                        'id'      => $id,
                        'var'     => $var,
                        'isToggle' => true,
                        'onVal'   => BHY_Style::css_safe_string_keyword($tdef['on'] ?? 'none'),
                        'offVal'  => BHY_Style::css_safe_string_keyword($tdef['off'] ?? 'flex'),
                    ];
                } else {
                    $schema[] = ['id' => $id, 'var' => $var, 'unit' => $tdef['unit'] ?? 'px'];
                }
            }
        }
        wp_localize_script('bhy-customizer-preview', 'bhyCustomizerSchema', $schema);

        // Components with a selector are clickable in the preview: click opens the
        // nearest matching section, right-click lists every matching ancestor.
        $selectors = [];
        foreach (BHY_Style::component_tokens() as $group => $def) {
            if (!empty($def['selector'])) {
                $selectors[] = ['group' => sanitize_key($group), 'selector' => (string) $def['selector'], 'label' => $def['label'] ?? $group];
            }
        }
        wp_localize_script('bhy-customizer-preview', 'bhyCustomizerSelectors', $selectors);

        // Wording boxes with a selector update the preview as you type (others reload it).
        $words = [];
        foreach (BHY_Style::component_tokens() as $def) {
            foreach (self::words_for($def) as $prop => $wdef) {
                if (empty($wdef['selector'])) continue;
                $words[] = ['id' => self::prop_setting_id($prop), 'selector' => (string) $wdef['selector'], 'attr' => (string) ($wdef['attr'] ?? '')];
            }
        }
        wp_localize_script('bhy-customizer-preview', 'bhyCustomizerWords', $words);
    }

    public static function enqueue_controls_script(): void {
        wp_enqueue_script('bhy-customizer-controls', OUS_URL . 'assets/js/customizer-controls.js', ['customize-controls'], OUS_VER, true);
        // Opening an area's panel moves the preview to a page that shows it; opening a
        // section outlines the part of the page it changes.
        $areas = [];
        foreach (self::areas() as $area => $adef) {
            $url = $adef['preview_url'] ?? '';
            if (is_callable($url)) $url = call_user_func($url);
            if (is_string($url) && $url !== '') $areas[] = ['panel' => 'bhy_area_' . sanitize_key($area), 'url' => esc_url_raw($url)];
        }
        $sections = [];
        foreach (BHY_Style::component_tokens() as $group => $def) {
            if (!empty($def['selector'])) $sections[] = ['section' => 'bhy_live_component_' . sanitize_key($group), 'selector' => (string) $def['selector']];
        }
        wp_localize_script('bhy-customizer-controls', 'bhyCustomizerControls', ['areas' => $areas, 'sections' => $sections]);
    }

    /**
     * Preview URL for "Open Live Editor"; filterable so a plugin can point
     * it at its own front-end page.
     */
    public static function default_preview_url(): string {
        return apply_filters('bhy_customizer_default_preview_url', home_url('/'));
    }
}
