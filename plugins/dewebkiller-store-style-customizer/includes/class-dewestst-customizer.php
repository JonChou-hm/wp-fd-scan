<?php
if (!defined('ABSPATH')) {
    exit;
}

class DEWESTST_Customizer
{

    public function __construct()
    {
        add_action('customize_register', array($this, 'register_customize_settings'));
        add_action('customize_preview_init', array($this, 'enqueue_customizer_scripts'));
        add_action('wp_enqueue_scripts', array($this, 'maybe_apply_customizer_overrides'), 999);
        add_action('customize_save_after', array($this, 'sync_customizer_to_options'));
    }

    public function register_customize_settings($wp_customize)
    {
        $this->add_section($wp_customize);
        $this->add_preset_control($wp_customize);
        $this->add_color_control($wp_customize);
        $this->add_radius_control($wp_customize);
        $this->add_font_control($wp_customize);
    }

    private function add_section($wp_customize)
    {
        $wp_customize->add_section('dewestst_style_switcher', array(
            'title' => __('WooCommerce Style Switcher', 'dewebkiller-store-style-customizer'),
            'priority' => 160,
        ));
    }

    private function add_preset_control($wp_customize)
    {
        require_once DEWESTST_PLUGIN_DIR . 'includes/class-dewestst-presets.php';

        $presets = DEWESTST_Presets::get_presets();

        $choices = array();
        $choices['custom'] = __('Custom (No Preset)', 'dewebkiller-store-style-customizer');
        foreach ($presets as $key => $preset) {
            $choices[$key] = $preset['label'];
        }

        $wp_customize->add_setting('dewestst_selected_preset', array(
            'default' => 'default',
            'transport' => 'refresh',
            'sanitize_callback' => array($this, 'sanitize_preset'),
        ));

        $wp_customize->add_control('dewestst_selected_preset', array(
            'label' => __('Select Preset Theme', 'dewebkiller-store-style-customizer'),
            'section' => 'dewestst_style_switcher',
            'type' => 'select',
            'choices' => $choices,
        ));
    }

    private function add_color_control($wp_customize)
    {
        $wp_customize->add_setting('dewestst_primary_color', array(
            'default' => '#800080',
            'transport' => 'refresh',
            'sanitize_callback' => 'sanitize_hex_color',
        ));

        $wp_customize->add_control(new WP_Customize_Color_Control($wp_customize, 'dewestst_primary_color', array(
            'label' => __('Primary Color', 'dewebkiller-store-style-customizer'),
            'section' => 'dewestst_style_switcher',
        )));
    }

    private function add_radius_control($wp_customize)
    {
        $wp_customize->add_setting('dewestst_button_radius', array(
            'default' => 4,
            'transport' => 'refresh',
            'sanitize_callback' => array($this, 'sanitize_button_radius'),
        ));

        $wp_customize->add_control('dewestst_button_radius', array(
            'label' => __('Button Border Radius (px)', 'dewebkiller-store-style-customizer'),
            'section' => 'dewestst_style_switcher',
            'type' => 'number',
            'input_attrs' => array('min' => 0, 'max' => 50),
        ));
    }

    private function add_font_control($wp_customize)
    {
        $wp_customize->add_setting('dewestst_font_family', array(
            'default' => '"Open Sans", sans-serif',
            'transport' => 'refresh',
            'sanitize_callback' => array($this, 'sanitize_font_family'),
        ));

        $wp_customize->add_control('dewestst_font_family', array(
            'label' => __('Font Family', 'dewebkiller-store-style-customizer'),
            'section' => 'dewestst_style_switcher',
            'type' => 'text',
        ));
    }

    public function sanitize_preset($input)
    {
        require_once DEWESTST_PLUGIN_DIR . 'includes/class-dewestst-presets.php';
        $presets = DEWESTST_Presets::get_presets();
        return ($input === 'custom' || array_key_exists($input, $presets)) ? $input : 'default';
    }

    public function sanitize_button_radius($input)
    {
        $val = absint($input);
        return ($val >= 0 && $val <= 50) ? $val : 4;
    }

    public function sanitize_font_family($input)
    {
        if (function_exists('dewestst_sanitize_font_family')) {
            return dewestst_sanitize_font_family($input);
        }
        $sanitized = preg_replace('/[^a-zA-Z0-9\s,\-\'"]/', '', $input);
        return sanitize_text_field($sanitized);
    }

    public function enqueue_customizer_scripts()
    {
        wp_enqueue_script('dewestst-customizer-preview', DEWESTST_PLUGIN_URL . 'assets/js/customizer-preview.js', array('jquery', 'customize-preview'), DEWESTST_VERSION, true);
    }

    public function maybe_apply_customizer_overrides()
    {
        if (is_customize_preview()) {
            add_filter('dewestst_get_use_preset', function () {
                $preset = get_theme_mod('dewestst_selected_preset', 'default');
                return ($preset === 'custom') ? 'no' : 'yes';
            });

            add_filter('dewestst_get_style_preset', function () {
                return get_theme_mod('dewestst_selected_preset', 'default');
            });

            add_filter('dewestst_get_primary_color', function () {
                return get_theme_mod('dewestst_primary_color', '#800080');
            });

            add_filter('dewestst_get_button_radius', function () {
                return absint(get_theme_mod('dewestst_button_radius', 4));
            });

            add_filter('dewestst_get_font_family', function () {
                return $this->sanitize_font_family(get_theme_mod('dewestst_font_family', '"Open Sans", sans-serif'));
            });
        }
    }

    public function sync_customizer_to_options()
    {
        $selected_preset = get_theme_mod('dewestst_selected_preset', 'default');
        if ($selected_preset === 'custom') {
            update_option('dewestst_use_preset', 'no');
        } else {
            update_option('dewestst_use_preset', 'yes');
            update_option('dewestst_style_preset', $selected_preset);
        }

        update_option('dewestst_primary_color', get_theme_mod('dewestst_primary_color', '#800080'));
        update_option('dewestst_button_radius', get_theme_mod('dewestst_button_radius', 4));
        update_option('dewestst_font_family', get_theme_mod('dewestst_font_family', '"Open Sans", sans-serif'));
    }
}