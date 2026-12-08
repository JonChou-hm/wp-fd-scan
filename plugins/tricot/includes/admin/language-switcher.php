<?php
if (!defined('ABSPATH')) {
    exit;
}

class Tricot_Admin_Language_Switcher
{
    private $switcher_options;


    public function __construct()
    {
        $this->switcher_options = $this->normalize_switcher_options(get_option('tricot_language_switcher_options', array()));

    }

    private function get_default_floating_options()
    {
        return array(
            'enabled' => false,
            'position' => 'bottom-right',
            'offset_x' => 20,
            'offset_y' => 20,
            'display_style' => 'flag_code',
            'hide_current' => false,
            'show_arrow' => true,
            'flag_shape' => 'rounded',
            'flag_size' => 'medium',
            'hide_on_desktop' => false,
            'hide_on_mobile' => false,
            'mobile_breakpoint' => 768,
            'shadow' => true,
            'background_color' => '#ffffff',
            'text_color' => '#232323',
            'border_color' => '#d7deea',
            'hover_background' => '#f3f6fb',
            'active_color' => '#424242',
            'font_size' => 15,
            'border_radius' => 12,
            'padding_vertical' => 11,
            'padding_horizontal' => 14,
        );
    }

    private function get_default_options()
    {
        return array(
            'menu_locations' => array(),
            'auto_placement_enabled' => false,
            'position' => 'end',
            'display_style' => 'code',
            'hide_current' => true,
            'use_theme_styles' => false,
            'integration_mode' => 'standard',
            'elementor_selector' => '.elementor-nav-menu',
            'divi_selector' => '.et-menu',
            'custom_selector' => '',
            'hide_on_desktop' => false,
            'hide_on_mobile' => false,
            'menu_breakpoint' => 768,
            'style_options' => array(
                'background_color' => '',
                'text_color' => '',
                'hover_background' => '',
                'hover_text_color' => '',
                'font_size' => '15',
                'border_radius' => '4',
                'padding_vertical' => '15',
                'padding_horizontal' => '10',
                'custom_class' => ''
            ),
            'floating_options' => $this->get_default_floating_options(),
        );
    }

    private function normalize_switcher_options($options)
    {
        $defaults = $this->get_default_options();
        $options = wp_parse_args(is_array($options) ? $options : array(), $defaults);
        $options['style_options'] = wp_parse_args(
            isset($options['style_options']) && is_array($options['style_options']) ? $options['style_options'] : array(),
            $defaults['style_options']
        );
        $options['floating_options'] = wp_parse_args(
            isset($options['floating_options']) && is_array($options['floating_options']) ? $options['floating_options'] : array(),
            $this->get_default_floating_options()
        );

        return $options;
    }

    private function validate_switcher_options($input)
    {
        $validated = array();
        $defaults = $this->get_default_options();

        $validated['position'] = isset($input['position']) && in_array($input['position'], array('start', 'end'))
            ? sanitize_text_field($input['position']) : 'end';

        $validated['display_style'] = isset($input['display_style']) && in_array($input['display_style'], array('code', 'name'))
            ? sanitize_text_field($input['display_style']) : 'code';

        $validated['hide_current'] = isset($input['hide_current']);

        $validated['hide_on_desktop'] = isset($input['hide_on_desktop']);
        $validated['hide_on_mobile'] = isset($input['hide_on_mobile']);
        $validated['menu_breakpoint'] = max(320, min(1600, isset($input['menu_breakpoint']) ? intval($input['menu_breakpoint']) : 768));

        $validated['use_theme_styles'] = isset($input['use_theme_styles']);

        $validated['integration_mode'] = isset($input['integration_mode']) &&
        in_array($input['integration_mode'], array('standard', 'location', 'advanced', 'both'))
            ? sanitize_text_field($input['integration_mode']) : 'standard';

        // When the automatic placement toggle is off, force an empty menu_locations
        // list so the selector is not injected anywhere, regardless of what boxes
        // happened to be checked in the (now hidden) settings panel.
        $validated['auto_placement_enabled'] = !empty($input['auto_placement_enabled']);
        $validated['menu_locations'] = array();

        if ($validated['auto_placement_enabled']) {
            $source_key = $validated['integration_mode'] === 'standard' ? 'menus' : 'menu_locations';
            if (isset($input[$source_key]) && is_array($input[$source_key])) {
                foreach ($input[$source_key] as $menu) {
                    $validated['menu_locations'][] = sanitize_text_field($menu);
                }
            }
        }

        $validated['elementor_selector'] = isset($input['elementor_selector'])
            ? sanitize_text_field($input['elementor_selector']) : '.elementor-nav-menu';

        $validated['divi_selector'] = isset($input['divi_selector'])
            ? sanitize_text_field($input['divi_selector']) : '.et-menu';

        $validated['custom_selector'] = isset($input['custom_selector'])
            ? sanitize_text_field($input['custom_selector']) : '';

        $validated['style_options'] = array();

        $style_input = isset($input['style_options']) && is_array($input['style_options']) ? $input['style_options'] : array();

        $validated['style_options']['background_color'] = isset($style_input['background_color'])
            ? (($style_input['background_color'] === '') ? 'transparent' : sanitize_hex_color($style_input['background_color'])) : '';

        $validated['style_options']['text_color'] = isset($style_input['text_color'])
            ? sanitize_hex_color($style_input['text_color']) : '#000000';

        $validated['style_options']['hover_background'] = isset($style_input['hover_background'])
            ? sanitize_hex_color($style_input['hover_background']) : '#888888';

        $validated['style_options']['hover_text_color'] = isset($style_input['hover_text_color'])
            ? sanitize_hex_color($style_input['hover_text_color']) : '#FFFFFF';

        $font_size = isset($style_input['font_size']) ? intval($style_input['font_size']) : 14;
        $validated['style_options']['font_size'] = max(8, min(24, $font_size));

        $border_radius = isset($style_input['border_radius']) ? intval($style_input['border_radius']) : 4;
        $validated['style_options']['border_radius'] = max(0, min(20, $border_radius));

        $padding_vertical = isset($style_input['padding_vertical']) ? intval($style_input['padding_vertical']) : 5;
        $validated['style_options']['padding_vertical'] = max(0, min(20, $padding_vertical));

        $padding_horizontal = isset($style_input['padding_horizontal']) ? intval($style_input['padding_horizontal']) : 10;
        $validated['style_options']['padding_horizontal'] = max(0, min(30, $padding_horizontal));

        $validated['style_options']['custom_class'] = isset($style_input['custom_class'])
            ? sanitize_textarea_field(preg_replace('/[^a-zA-Z0-9\s_-]/', '', $style_input['custom_class'])) : '';

        $floating_input = isset($input['floating_options']) && is_array($input['floating_options']) ? $input['floating_options'] : array();
        $validated['floating_options'] = array();
        $validated['floating_options']['enabled'] = isset($floating_input['enabled']);
        $validated['floating_options']['position'] = isset($floating_input['position']) && in_array($floating_input['position'], array('top-left', 'top-right', 'bottom-left', 'bottom-right'), true)
            ? sanitize_text_field($floating_input['position']) : $defaults['floating_options']['position'];
        $validated['floating_options']['display_style'] = isset($floating_input['display_style']) && in_array($floating_input['display_style'], array('flag_only', 'flag_code', 'flag_name', 'code', 'name'), true)
            ? sanitize_text_field($floating_input['display_style']) : $defaults['floating_options']['display_style'];
        $validated['floating_options']['hide_current'] = isset($floating_input['hide_current']);
        $validated['floating_options']['show_arrow'] = isset($floating_input['show_arrow']);
        $validated['floating_options']['flag_shape'] = isset($floating_input['flag_shape']) && in_array($floating_input['flag_shape'], array('rounded', 'circle', 'square'), true)
            ? sanitize_text_field($floating_input['flag_shape']) : $defaults['floating_options']['flag_shape'];
        $validated['floating_options']['flag_size'] = isset($floating_input['flag_size']) && in_array($floating_input['flag_size'], array('small', 'medium', 'large'), true)
            ? sanitize_text_field($floating_input['flag_size']) : $defaults['floating_options']['flag_size'];
        $validated['floating_options']['hide_on_desktop'] = isset($floating_input['hide_on_desktop']);
        $validated['floating_options']['hide_on_mobile'] = isset($floating_input['hide_on_mobile']);
        $validated['floating_options']['shadow'] = isset($floating_input['shadow']);

        $validated['floating_options']['offset_x'] = max(0, min(200, isset($floating_input['offset_x']) ? intval($floating_input['offset_x']) : $defaults['floating_options']['offset_x']));
        $validated['floating_options']['offset_y'] = max(0, min(200, isset($floating_input['offset_y']) ? intval($floating_input['offset_y']) : $defaults['floating_options']['offset_y']));
        $validated['floating_options']['mobile_breakpoint'] = max(320, min(1600, isset($floating_input['mobile_breakpoint']) ? intval($floating_input['mobile_breakpoint']) : $defaults['floating_options']['mobile_breakpoint']));
        $validated['floating_options']['font_size'] = max(10, min(24, isset($floating_input['font_size']) ? intval($floating_input['font_size']) : $defaults['floating_options']['font_size']));
        $validated['floating_options']['border_radius'] = max(0, min(32, isset($floating_input['border_radius']) ? intval($floating_input['border_radius']) : $defaults['floating_options']['border_radius']));
        $validated['floating_options']['padding_vertical'] = max(6, min(24, isset($floating_input['padding_vertical']) ? intval($floating_input['padding_vertical']) : $defaults['floating_options']['padding_vertical']));
        $validated['floating_options']['padding_horizontal'] = max(8, min(32, isset($floating_input['padding_horizontal']) ? intval($floating_input['padding_horizontal']) : $defaults['floating_options']['padding_horizontal']));

        $validated['floating_options']['background_color'] = isset($floating_input['background_color']) ? sanitize_hex_color($floating_input['background_color']) : $defaults['floating_options']['background_color'];
        $validated['floating_options']['text_color'] = isset($floating_input['text_color']) ? sanitize_hex_color($floating_input['text_color']) : $defaults['floating_options']['text_color'];
        $validated['floating_options']['border_color'] = isset($floating_input['border_color']) ? sanitize_hex_color($floating_input['border_color']) : $defaults['floating_options']['border_color'];
        $validated['floating_options']['hover_background'] = isset($floating_input['hover_background']) ? sanitize_hex_color($floating_input['hover_background']) : $defaults['floating_options']['hover_background'];
        $validated['floating_options']['active_color'] = isset($floating_input['active_color']) ? sanitize_hex_color($floating_input['active_color']) : $defaults['floating_options']['active_color'];

        foreach (array('background_color', 'text_color', 'border_color', 'hover_background', 'active_color') as $color_key) {
            if (empty($validated['floating_options'][$color_key])) {
                $validated['floating_options'][$color_key] = $defaults['floating_options'][$color_key];
            }
        }

        return $validated;
    }


    public function render()
    {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'tricot'));
        }
        $this->get_html();
    }

    private function get_flag_country_code($lang_code)
    {
        $flags = array(
            'fr' => 'fr',
            'en' => 'gb',
            'es' => 'es',
            'de' => 'de',
            'it' => 'it',
            'pt' => 'pt',
            'nl' => 'nl',
            'pl' => 'pl',
            'ru' => 'ru',
            'ja' => 'jp',
            'zh' => 'cn',
            'ko' => 'kr',
            'ar' => 'sa',
            'tr' => 'tr',
            'sv' => 'se',
            'da' => 'dk',
            'no' => 'no',
            'fi' => 'fi',
            'uk' => 'ua',
        );

        $code = strtolower(substr($lang_code, 0, 2));
        return isset($flags[$code]) ? $flags[$code] : 'gb';
    }

    private function get_flag_image_url($lang_code, $width = 48)
    {
        $code = strtolower(substr($lang_code, 0, 2));
        $relative_path = 'assets/images/flags/' . $code . '.png';
        $absolute_path = TRICOT_PATH . $relative_path;

        if (!file_exists($absolute_path)) {
            $relative_path = 'assets/images/flags/en.png';
        }

        return TRICOT_URL . $relative_path;
    }

    private function get_flag_image_html($lang_code)
    {
        return sprintf('<img src="%s" alt="" loading="lazy" decoding="async">', esc_url($this->get_flag_image_url($lang_code)));
    }

    private function get_preview_language_label($lang_code, $lang_name, $display_style)
    {
        if (in_array($display_style, array('code', 'flag_code'), true)) {
            return strtoupper($lang_code);
        }

        return $lang_name;
    }

    private function get_html()
    {
        global $tricot;
        $has_updated = false;

        $this->switcher_options = $this->normalize_switcher_options($this->switcher_options);

        wp_enqueue_style('wp-color-picker');
        wp_enqueue_script('wp-color-picker');
        wp_add_inline_script('wp-color-picker', '
            jQuery(document).ready(function($){
                $(".color-picker").wpColorPicker({
                    change: function(event, ui) {
                        $(this).trigger("color-change");
                    }
                });
            });
        ');


        $succes = "";
        if (isset($_POST['tricot_language_switcher_submit']) && check_admin_referer('tricot_languages_switcher_nonce', 'tricot_languages_switcher_nonce')) {
            // phpcs:ignore
            if (isset($_POST['language_switcher_options'])) {
                //Sanitized inside function
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.MissingUnslash, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
                $this->switcher_options = $this->validate_switcher_options($_POST["language_switcher_options"]);
                update_option('tricot_language_switcher_options', $this->switcher_options);
            }

            $has_updated = true;
        }
        //var_dump($this->switcher_options);
        $active_languages = $tricot->langues_actives(true);
        ?>


        <form method="post" action="">
        <?php wp_nonce_field('tricot_languages_switcher_nonce', 'tricot_languages_switcher_nonce'); ?>
        <div class="tricot-dashboard tricot-wrap">
            <div class="tricot-header-admin">
                <img src="<?php echo esc_url(TRICOT_URL) ?>assets/images/tricot-logo.svg" class="trico-logo"/>
                <h1><?php esc_html_e('Language selector', 'tricot'); ?></h1>
                <div class="right">
                    <input type="submit" name="tricot_language_switcher_submit" class="tricot-button primary"
                           value="<?php esc_html_e('Save settings', 'tricot'); ?>">
                </div>
            </div>

            <div class="tricot-header-fill"></div>

            <?php if ($has_updated) { ?>
                <div class="notice notice-success"><p><?php esc_html_e('Settings saved.', 'tricot'); ?></p></div>
            <?php } ?>

            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- SECTION 1 : Sélecteur flottant                        -->
            <!-- ═══════════════════════════════════════════════════════ -->
            <div class="language-switcher-card tricot-settings-box">
                <div class="language-switcher-card-content">
                    <h2><?php echo esc_html__('Floating selector', 'tricot'); ?></h2>

                    <div class="option-group" style="margin-bottom: 20px;">
                        <label class="tricot-switch">
                            <input type="checkbox"
                                   id="floating-switcher-enabled"
                                   name="language_switcher_options[floating_options][enabled]"
                                   value="1"
                                <?php checked(!empty($this->switcher_options['floating_options']['enabled']), true); ?>>
                            <span class="slider round"></span>
                        </label>
                        <span class="text"><?php esc_html_e('Enable floating language switcher', 'tricot'); ?></span>
                    </div>

                    <div id="floating-switcher-settings-panel" <?php echo empty($this->switcher_options['floating_options']['enabled']) ? 'style="display:none;"' : ''; ?>>
                        <div class="tricot-switcher-grid">
                            <div class="tricot-switcher-grid__options">
                                <div class="flex-content options-section floating-options-grid">
                                    <div class="col-content">
                                        <h3><?php echo esc_html__('Placement', 'tricot'); ?></h3>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][position]" value="top-left" <?php checked($this->switcher_options['floating_options']['position'], 'top-left'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Top left', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][position]" value="top-right" <?php checked($this->switcher_options['floating_options']['position'], 'top-right'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Top right', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][position]" value="bottom-left" <?php checked($this->switcher_options['floating_options']['position'], 'bottom-left'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Bottom left', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][position]" value="bottom-right" <?php checked($this->switcher_options['floating_options']['position'], 'bottom-right'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Bottom right', 'tricot'); ?></span>
                                        </div>
                                        <table class="form-table style-options-table compact-table">
                                            <tr>
                                                <th><?php echo esc_html__('Horizontal offset (px)', 'tricot'); ?></th>
                                                <td><input type="number" class="small-text" name="language_switcher_options[floating_options][offset_x]" min="0" max="200" value="<?php echo esc_attr($this->switcher_options['floating_options']['offset_x']); ?>"></td>
                                            </tr>
                                            <tr>
                                                <th><?php echo esc_html__('Vertical offset (px)', 'tricot'); ?></th>
                                                <td><input type="number" class="small-text" name="language_switcher_options[floating_options][offset_y]" min="0" max="200" value="<?php echo esc_attr($this->switcher_options['floating_options']['offset_y']); ?>"></td>
                                            </tr>
                                        </table>
                                    </div>

                                    <div class="col-content">
                                        <h3><?php echo esc_html__('Content', 'tricot'); ?></h3>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][display_style]" value="flag_only" <?php checked($this->switcher_options['floating_options']['display_style'], 'flag_only'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Flag only', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][display_style]" value="flag_code" <?php checked($this->switcher_options['floating_options']['display_style'], 'flag_code'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Flag + code', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][display_style]" value="flag_name" <?php checked($this->switcher_options['floating_options']['display_style'], 'flag_name'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Flag + name', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][display_style]" value="code" <?php checked($this->switcher_options['floating_options']['display_style'], 'code'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Code only', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="radio" name="language_switcher_options[floating_options][display_style]" value="name" <?php checked($this->switcher_options['floating_options']['display_style'], 'name'); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Name only', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="checkbox" name="language_switcher_options[floating_options][hide_current]" value="1" <?php checked(!empty($this->switcher_options['floating_options']['hide_current']), true); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Hide current language in dropdown', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="checkbox" name="language_switcher_options[floating_options][show_arrow]" value="1" <?php checked(!empty($this->switcher_options['floating_options']['show_arrow']), true); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php esc_html_e('Show arrow icon', 'tricot'); ?></span>
                                        </div>
                                    </div>
                                </div>

                                <div class="flex-content options-section floating-options-grid">
                                    <div class="col-content">
                                        <h3><?php echo esc_html__('Flags and visibility', 'tricot'); ?></h3>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="radio" name="language_switcher_options[floating_options][flag_shape]" value="rounded" <?php checked($this->switcher_options['floating_options']['flag_shape'], 'rounded'); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Rounded flag', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="radio" name="language_switcher_options[floating_options][flag_shape]" value="circle" <?php checked($this->switcher_options['floating_options']['flag_shape'], 'circle'); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Circular flag', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="radio" name="language_switcher_options[floating_options][flag_shape]" value="square" <?php checked($this->switcher_options['floating_options']['flag_shape'], 'square'); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Square flag', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="radio" name="language_switcher_options[floating_options][flag_size]" value="small" <?php checked($this->switcher_options['floating_options']['flag_size'], 'small'); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Small flag', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="radio" name="language_switcher_options[floating_options][flag_size]" value="medium" <?php checked($this->switcher_options['floating_options']['flag_size'], 'medium'); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Medium flag', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="radio" name="language_switcher_options[floating_options][flag_size]" value="large" <?php checked($this->switcher_options['floating_options']['flag_size'], 'large'); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Large flag', 'tricot'); ?></span>
                                        </div>
                                    </div>

                                    <div class="col-content">
                                        <h3><?php echo esc_html__('Visibility and effects', 'tricot'); ?></h3>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="checkbox" name="language_switcher_options[floating_options][shadow]" value="1" <?php checked(!empty($this->switcher_options['floating_options']['shadow']), true); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Enable shadow', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="checkbox" name="language_switcher_options[floating_options][hide_on_mobile]" value="1" <?php checked(!empty($this->switcher_options['floating_options']['hide_on_mobile']), true); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Hide on mobile', 'tricot'); ?></span>
                                        </div>
                                        <div class="option-group">
                                            <label class="tricot-switch"><input type="checkbox" name="language_switcher_options[floating_options][hide_on_desktop]" value="1" <?php checked(!empty($this->switcher_options['floating_options']['hide_on_desktop']), true); ?>><span class="slider round"></span></label>
                                            <span class="text"><?php esc_html_e('Hide on desktop', 'tricot'); ?></span>
                                        </div>
                                        <table class="form-table style-options-table compact-table">
                                            <tr>
                                                <th><?php echo esc_html__('Mobile breakpoint (px)', 'tricot'); ?></th>
                                                <td><input type="number" class="small-text" name="language_switcher_options[floating_options][mobile_breakpoint]" min="320" max="1600" value="<?php echo esc_attr($this->switcher_options['floating_options']['mobile_breakpoint']); ?>"></td>
                                            </tr>
                                        </table>
                                    </div>

                                    <div class="col-content">
                                        <h3><?php echo esc_html__('Floating style', 'tricot'); ?></h3>
                                        <table class="form-table style-options-table">
                                            <tr><th><?php echo esc_html__('Background color', 'tricot'); ?></th><td><input type="text" class="color-picker" name="language_switcher_options[floating_options][background_color]" value="<?php echo esc_attr($this->switcher_options['floating_options']['background_color']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Text color', 'tricot'); ?></th><td><input type="text" class="color-picker" name="language_switcher_options[floating_options][text_color]" value="<?php echo esc_attr($this->switcher_options['floating_options']['text_color']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Border color', 'tricot'); ?></th><td><input type="text" class="color-picker" name="language_switcher_options[floating_options][border_color]" value="<?php echo esc_attr($this->switcher_options['floating_options']['border_color']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Hover background', 'tricot'); ?></th><td><input type="text" class="color-picker" name="language_switcher_options[floating_options][hover_background]" value="<?php echo esc_attr($this->switcher_options['floating_options']['hover_background']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Accent color', 'tricot'); ?></th><td><input type="text" class="color-picker" name="language_switcher_options[floating_options][active_color]" value="<?php echo esc_attr($this->switcher_options['floating_options']['active_color']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Font size (px)', 'tricot'); ?></th><td><input type="number" class="small-text" name="language_switcher_options[floating_options][font_size]" min="10" max="24" value="<?php echo esc_attr($this->switcher_options['floating_options']['font_size']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Border radius (px)', 'tricot'); ?></th><td><input type="number" class="small-text" name="language_switcher_options[floating_options][border_radius]" min="0" max="32" value="<?php echo esc_attr($this->switcher_options['floating_options']['border_radius']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Vertical padding (px)', 'tricot'); ?></th><td><input type="number" class="small-text" name="language_switcher_options[floating_options][padding_vertical]" min="6" max="24" value="<?php echo esc_attr($this->switcher_options['floating_options']['padding_vertical']); ?>"></td></tr>
                                            <tr><th><?php echo esc_html__('Horizontal padding (px)', 'tricot'); ?></th><td><input type="number" class="small-text" name="language_switcher_options[floating_options][padding_horizontal]" min="8" max="32" value="<?php echo esc_attr($this->switcher_options['floating_options']['padding_horizontal']); ?>"></td></tr>
                                        </table>
                                    </div>
                                </div>
                            </div>

                            <div class="tricot-switcher-grid__preview">
                                <?php
                                $floating_style = $this->switcher_options['floating_options']['display_style'];
                                $show_preview_flag = in_array($floating_style, array('flag_only', 'flag_code', 'flag_name'), true);
                                $show_preview_label = in_array($floating_style, array('code', 'name', 'flag_code', 'flag_name'), true);
                                ?>
                                <div id="floating-preview-section" class="language-switcher-preview">
                                    <h3><?php echo esc_html__('Preview', 'tricot'); ?></h3>
                                    <div class="floating-preview-shell">
                                        <div class="floating-preview-widget">
                                            <button type="button" class="floating-preview-trigger">
                                                <?php
                                                if ($show_preview_flag) {
                                                    echo '<span class="floating-preview-flag">' . $this->get_flag_image_html('fr') . '</span>';
                                                }
                                                if ($show_preview_label) {
                                                    echo '<span class="floating-preview-label">' . esc_html($this->get_preview_language_label('fr', 'Francais', $floating_style)) . '</span>';
                                                }
                                                if (!empty($this->switcher_options['floating_options']['show_arrow'])) {
                                                    echo '<span class="floating-preview-arrow"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="6 9 12 15 18 9"></polyline></svg></span>';
                                                }
                                                ?>
                                            </button>
                                            <div class="floating-preview-dropdown">
                                                <?php
                                                $preview_languages = array('fr' => 'Francais', 'en' => 'English', 'es' => 'Espanol');
                                                foreach ($preview_languages as $lang_code => $lang_name) {
                                                    if (!empty($this->switcher_options['floating_options']['hide_current']) && $lang_code === 'fr') { continue; }
                                                    echo '<div class="floating-preview-item' . ($lang_code === 'fr' ? ' is-current' : '') . '">';
                                                    if ($show_preview_flag) { echo '<span class="floating-preview-flag">' . $this->get_flag_image_html($lang_code) . '</span>'; }
                                                    if ($show_preview_label) { echo '<span class="floating-preview-label">' . esc_html($this->get_preview_language_label($lang_code, $lang_name, $floating_style)) . '</span>'; }
                                                    if ($lang_code === 'fr') { echo '<span class="floating-preview-check"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><polyline points="20 6 9 17 4 12"></polyline></svg></span>'; }
                                                    echo '</div>';
                                                }
                                                ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- SECTION 2 & 3 : Intégration menus + Placement auto    -->
            <!-- ═══════════════════════════════════════════════════════ -->
            <div class="tricot-cards-row">

                <div class="language-switcher-card tricot-settings-box tricot-info-card">
                    <div class="language-switcher-card-content">
                        <h2><i class="material-icons">account_tree</i> <?php echo esc_html__('Integration via WordPress menus', 'tricot'); ?></h2>
                        <p><?php echo esc_html__('Tricot integrates natively with WordPress menus. The language selector appears as a menu item that you can drag and drop into your navigation.', 'tricot'); ?></p>
                        <div class="tricot-info-highlight">
                            <p><?php
                                printf(
                                    esc_html__('Go to %s to add the language selector to your menus.', 'tricot'),
                                    '<a href="' . esc_url(admin_url('nav-menus.php')) . '"><strong>' . esc_html__('Appearance > Menus', 'tricot') . '</strong></a>'
                                );
                            ?></p>
                        </div>
                    </div>
                </div>

                <div class="language-switcher-card tricot-settings-box">
                    <div class="language-switcher-card-content">
                        <h2><i class="material-icons">auto_awesome</i> <?php echo esc_html__('Automatic placement', 'tricot'); ?></h2>
                        <?php
                        // Backward-compat: pre-existing configurations where the explicit flag
                        // was never saved — infer enabled state from the presence of menu_locations.
                        $has_auto_placement = isset($this->switcher_options['auto_placement_enabled'])
                            ? !empty($this->switcher_options['auto_placement_enabled'])
                            : !empty($this->switcher_options['menu_locations']);
                        ?>
                        <div class="option-group" style="margin-bottom: 20px;">
                            <label class="tricot-switch">
                                <input type="checkbox"
                                       id="auto-placement-enabled"
                                       name="language_switcher_options[auto_placement_enabled]"
                                       value="1"
                                    <?php checked($has_auto_placement); ?>>
                                <span class="slider round"></span>
                            </label>
                            <span class="text"><?php esc_html_e('Automatically add language selector to menus', 'tricot'); ?></span>
                        </div>

                        <div id="auto-placement-settings-panel" <?php echo !$has_auto_placement ? 'style="display:none;"' : ''; ?>>
                        <div class="flex-content options-section">
                            <div class="col-content language-switcher-options">
                                <h3><?php echo esc_html__('Integration method', 'tricot'); ?></h3>
                                <div class="option-group">
                                    <label class="tricot-switch">
                                        <input type="radio" name="language_switcher_options[integration_mode]" value="standard"
                                            <?php checked(!isset($this->switcher_options['integration_mode']) || $this->switcher_options['integration_mode'] === 'standard'); ?>>
                                        <span class="slider round"></span>
                                    </label>
                                    <span class="text"><?php esc_html_e('Menus', 'tricot'); ?></span>
                                </div>
                                <div class="option-group">
                                    <label class="tricot-switch">
                                        <input type="radio" name="language_switcher_options[integration_mode]" value="location"
                                            <?php checked(isset($this->switcher_options['integration_mode']) && $this->switcher_options['integration_mode'] === 'location'); ?>>
                                        <span class="slider round"></span>
                                    </label>
                                    <span class="text"><?php esc_html_e('Locations', 'tricot'); ?></span>
                                </div>
                            </div>

                            <div id="standard-integration-options" class="col-content"
                                <?php echo (!isset($this->switcher_options['integration_mode']) || $this->switcher_options['integration_mode'] === 'standard') ? '' : 'style="display:none;"'; ?>>
                                <h3><?php echo esc_html__('Add to menus', 'tricot'); ?></h3>
                                <div class="menu-location-options">
                                    <?php
                                    $menus = wp_get_nav_menus();
                                    if (!empty($menus)) {
                                        foreach ($menus as $location => $description) { ?>
                                            <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="checkbox" name="language_switcher_options[menus][]"
                                                       value="<?php echo esc_attr($description->slug) ?>"
                                                    <?php checked(in_array($description->slug, $this->switcher_options['menu_locations']), true); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php echo esc_html($description->name); ?></span>
                                            </div>
                                        <?php }
                                    } else {
                                        echo '<p class="no-menus">' . esc_html__('No menu found.', 'tricot') . '</p>';
                                    } ?>
                                </div>
                            </div>
                            <div id="location-integration-options" class="col-content"
                                <?php echo (isset($this->switcher_options['integration_mode']) && $this->switcher_options['integration_mode'] === 'location') ? '' : 'style="display:none;"'; ?>>
                                <h3><?php echo esc_html__('Add to locations', 'tricot'); ?></h3>
                                <div class="menu-location-options">
                                    <?php
                                    $menu_locations = get_registered_nav_menus();
                                    if (!empty($menu_locations)) {
                                        foreach ($menu_locations as $location => $description) { ?>
                                            <div class="option-group">
                                            <label class="tricot-switch">
                                                <input type="checkbox" name="language_switcher_options[menu_locations][]"
                                                       value="<?php echo esc_attr($location) ?>"
                                                    <?php checked(in_array($location, $this->switcher_options['menu_locations']), true); ?>>
                                                <span class="slider round"></span>
                                            </label>
                                            <span class="text"><?php echo esc_html($description); ?> <span class="location-id">(<?php echo esc_html($location); ?>)</span></span>
                                            </div>
                                        <?php }
                                    } else {
                                        echo '<p class="no-menus">' . esc_html__('No location found.', 'tricot') . '</p>';
                                    } ?>
                                </div>
                            </div>
                        </div>

                        <div class="flex-content options-section">
                            <div class="col-content">
                                <h3><?php echo esc_html__('Menu position', 'tricot'); ?></h3>
                                <div class="option-group">
                                    <label class="tricot-switch"><input type="radio" name="language_switcher_options[position]" value="start" <?php checked($this->switcher_options['position'], 'start'); ?>><span class="slider round"></span></label>
                                    <span class="text"><?php esc_html_e('Menu start', 'tricot'); ?></span>
                                </div>
                                <div class="option-group">
                                    <label class="tricot-switch"><input type="radio" name="language_switcher_options[position]" value="end" <?php checked($this->switcher_options['position'], 'end'); ?>><span class="slider round"></span></label>
                                    <span class="text"><?php esc_html_e('End of menu', 'tricot'); ?></span>
                                </div>
                            </div>
                            <div class="col-content">
                                <h3><?php echo esc_html__('Display style', 'tricot'); ?></h3>
                                <div class="option-group">
                                    <label class="tricot-switch"><input type="radio" name="language_switcher_options[display_style]" value="code" <?php checked($this->switcher_options['display_style'], 'code'); ?>><span class="slider round"></span></label>
                                    <span class="text"><?php esc_html_e('Language code (EN, FR, etc.)', 'tricot'); ?></span>
                                </div>
                                <div class="option-group">
                                    <label class="tricot-switch"><input type="radio" name="language_switcher_options[display_style]" value="name" <?php checked($this->switcher_options['display_style'], 'name'); ?>><span class="slider round"></span></label>
                                    <span class="text"><?php esc_html_e('Language name (English, French, etc.)', 'tricot'); ?></span>
                                </div>
                            </div>
                        </div>

                        <div class="option-group">
                            <label class="tricot-switch"><input type="checkbox" name="language_switcher_options[hide_current]" value="1" <?php checked($this->switcher_options['hide_current'], true); ?>><span class="slider round"></span></label>
                            <span class="text"><?php esc_html_e('Hide currently selected language', 'tricot'); ?></span>
                        </div>
                        <div class="option-group">
                            <label class="tricot-switch"><input type="checkbox" id="use-theme-styles" name="language_switcher_options[use_theme_styles]" value="1" <?php checked(isset($this->switcher_options['use_theme_styles']) ? $this->switcher_options['use_theme_styles'] : false, true); ?>><span class="slider round"></span></label>
                            <span class="text"><?php esc_html_e('Use theme style (disables customization below)', 'tricot'); ?></span>
                        </div>

                        <div id="style-options-section" class="option-section" <?php echo isset($this->switcher_options['use_theme_styles']) && $this->switcher_options['use_theme_styles'] ? 'style="opacity: 0.5; pointer-events: none;"' : ''; ?>>
                            <h3><?php echo esc_html__('Style options', 'tricot'); ?></h3>
                            <table class="form-table style-options-table">
                                <tr><th><?php echo esc_html__('Background color', 'tricot'); ?></th><td><input type="text" name="language_switcher_options[style_options][background_color]" value="<?php echo esc_attr($this->switcher_options['style_options']['background_color']); ?>" class="color-picker" data-default-color="" data-alpha="true"/><p class="description"><?php echo esc_html__('Leave blank for a transparent background', 'tricot'); ?></p></td></tr>
                                <tr><th><?php echo esc_html__('Text color', 'tricot'); ?></th><td><input type="text" name="language_switcher_options[style_options][text_color]" value="<?php echo esc_attr($this->switcher_options['style_options']['text_color']); ?>" class="color-picker" data-default-color=""/></td></tr>
                                <tr><th><?php echo esc_html__('Hover background color', 'tricot'); ?></th><td><input type="text" name="language_switcher_options[style_options][hover_background]" value="<?php echo esc_attr($this->switcher_options['style_options']['hover_background']); ?>" class="color-picker" data-default-color=""/></td></tr>
                                <tr><th><?php echo esc_html__('Text hover color', 'tricot'); ?></th><td><input type="text" name="language_switcher_options[style_options][hover_text_color]" value="<?php echo esc_attr($this->switcher_options['style_options']['hover_text_color']); ?>" class="color-picker" data-default-color=""/></td></tr>
                                <tr><th><?php echo esc_html__('Font size (px)', 'tricot'); ?></th><td><input type="number" name="language_switcher_options[style_options][font_size]" value="<?php echo esc_attr($this->switcher_options['style_options']['font_size']); ?>" min="8" max="24" step="1" class="small-text"/></td></tr>
                                <tr><th><?php echo esc_html__('Border radius (px)', 'tricot'); ?></th><td><input type="number" name="language_switcher_options[style_options][border_radius]" value="<?php echo esc_attr($this->switcher_options['style_options']['border_radius']); ?>" min="0" max="20" step="1" class="small-text"/></td></tr>
                                <tr><th><?php echo esc_html__('Vertical padding (px)', 'tricot'); ?></th><td><input type="number" name="language_switcher_options[style_options][padding_vertical]" value="<?php echo esc_attr($this->switcher_options['style_options']['padding_vertical']); ?>" min="0" max="20" step="1" class="small-text"/></td></tr>
                                <tr><th><?php echo esc_html__('Horizontal padding (px)', 'tricot'); ?></th><td><input type="number" name="language_switcher_options[style_options][padding_horizontal]" value="<?php echo esc_attr($this->switcher_options['style_options']['padding_horizontal']); ?>" min="0" max="30" step="1" class="small-text"/></td></tr>
                                <tr><th><?php echo esc_html__('Custom CSS class', 'tricot'); ?></th><td><input type="text" name="language_switcher_options[style_options][custom_class]" value="<?php echo esc_attr($this->switcher_options['style_options']['custom_class']); ?>" class="regular-text"/><p class="description"><?php echo esc_html__('Custom CSS class to add to the language selector', 'tricot'); ?></p></td></tr>
                            </table>
                        </div>

                        <div class="flex-content options-section">
                            <div class="col-content">
                                <h3><?php echo esc_html__('Visibility', 'tricot'); ?></h3>
                                <div class="option-group">
                                    <label class="tricot-switch"><input type="checkbox" name="language_switcher_options[hide_on_mobile]" value="1" <?php checked(!empty($this->switcher_options['hide_on_mobile']), true); ?>><span class="slider round"></span></label>
                                    <span class="text"><?php esc_html_e('Hide on mobile', 'tricot'); ?></span>
                                </div>
                                <div class="option-group">
                                    <label class="tricot-switch"><input type="checkbox" name="language_switcher_options[hide_on_desktop]" value="1" <?php checked(!empty($this->switcher_options['hide_on_desktop']), true); ?>><span class="slider round"></span></label>
                                    <span class="text"><?php esc_html_e('Hide on desktop', 'tricot'); ?></span>
                                </div>
                            </div>
                            <div class="col-content">
                                <h3><?php echo esc_html__('Breakpoint', 'tricot'); ?></h3>
                                <table class="form-table style-options-table compact-table">
                                    <tr>
                                        <th><?php echo esc_html__('Mobile breakpoint (px)', 'tricot'); ?></th>
                                        <td><input type="number" class="small-text" name="language_switcher_options[menu_breakpoint]" min="320" max="1600" value="<?php echo esc_attr(isset($this->switcher_options['menu_breakpoint']) ? $this->switcher_options['menu_breakpoint'] : 768); ?>"></td>
                                    </tr>
                                </table>
                                <p class="description"><?php echo esc_html__('This breakpoint is independent from the floating selector.', 'tricot'); ?></p>
                            </div>
                        </div>

                        </div><!-- /#auto-placement-settings-panel -->
                    </div>
                </div>
            </div>

            <!-- ═══════════════════════════════════════════════════════ -->
            <!-- SECTION 4 : Intégration manuelle                      -->
            <!-- ═══════════════════════════════════════════════════════ -->
            <div class="language-switcher-card tricot-settings-box">
                <div class="language-switcher-card-content">
                    <h2><i class="material-icons">code</i> <?php echo esc_html__('Manual integration', 'tricot'); ?></h2>
                    <p><?php echo esc_html__('Use shortcodes or PHP code to place the language selector anywhere in your content or templates.', 'tricot'); ?></p>

                    <div class="tricot-cards-row" style="margin-top: 20px;">
                        <div class="tricot-code-card">
                            <h3><?php esc_html_e('Shortcode', 'tricot'); ?></h3>
                            <p class="tricot-code-subtitle"><?php esc_html_e('Page builders & Gutenberg', 'tricot'); ?></p>
                            <div class="tricot-code-block"><code>[tricot_language_switcher]</code></div>
                            <p class="tricot-code-subtitle" style="margin-top: 15px;"><?php esc_html_e('Simplified selector', 'tricot'); ?></p>
                            <div class="tricot-code-block"><code>[tricot_lang_switcher]</code></div>
                        </div>
                        <div class="tricot-code-card">
                            <h3><?php esc_html_e('PHP Code', 'tricot'); ?></h3>
                            <p class="tricot-code-subtitle"><?php esc_html_e('Theme templates', 'tricot'); ?></p>
                            <div class="tricot-code-block"><code>&lt;?php echo do_shortcode('[tricot_language_switcher]'); ?&gt;</code></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="submit-button">
                <p class="submit">
                    <input type="submit" name="tricot_language_switcher_submit" id="submit" class="tricot-button primary"
                           value="<?php echo esc_attr__('Save settings', 'tricot'); ?>">
                </p>
            </div>
        </div>
        <?php

    }

    public function generate_style_preview()
    {
        $style = ".tricot-lang-switcher .lang-item, .simple-lang-switcher .lang-item {\n";
        $style .= "    background-color: " . esc_attr($this->switcher_options['style_options']['background_color']) . " !important;\n";
        $style .= "    color: " . esc_attr($this->switcher_options['style_options']['text_color']) . " !important;\n";
        $style .= "    font-size: " . esc_attr($this->switcher_options['style_options']['font_size']) . "px !important;\n";
        $style .= "    border-radius: " . esc_attr($this->switcher_options['style_options']['border_radius']) . "px !important;\n";
        $style .= "    padding: " . esc_attr($this->switcher_options['style_options']['padding_vertical']) . "px " .
            esc_attr($this->switcher_options['style_options']['padding_horizontal']) . "px !important;\n";
        $style .= "}\n\n";

        $style .= ".tricot-lang-switcher .lang-item:hover, .simple-lang-switcher .lang-item:hover {\n";
        $style .= "    background-color: " . esc_attr($this->switcher_options['style_options']['hover_background']) . " !important;\n";
        $style .= "    color: " . esc_attr($this->switcher_options['style_options']['hover_text_color']) . " !important;\n";
        $style .= "}";

        return $style;
    }

    public function generate_floating_style_preview()
    {
        $floating = $this->switcher_options['floating_options'];
        $style = ".tricot-floating-switcher__trigger {\n";
        $style .= "    background-color: " . esc_attr($floating['background_color']) . ";\n";
        $style .= "    color: " . esc_attr($floating['text_color']) . ";\n";
        $style .= "    border: 1px solid " . esc_attr($floating['border_color']) . ";\n";
        $style .= "    border-radius: " . intval($floating['border_radius']) . "px;\n";
        $style .= "    padding: " . intval($floating['padding_vertical']) . "px " . intval($floating['padding_horizontal']) . "px;\n";
        $style .= "    font-size: " . intval($floating['font_size']) . "px;\n";
        $style .= "}\n\n";
        $style .= ".tricot-floating-switcher__item:hover,\n";
        $style .= ".tricot-floating-switcher__item.is-current {\n";
        $style .= "    background-color: " . esc_attr($floating['hover_background']) . ";\n";
        $style .= "    color: " . esc_attr($floating['active_color']) . ";\n";
        $style .= "}";

        return $style;
    }

}
