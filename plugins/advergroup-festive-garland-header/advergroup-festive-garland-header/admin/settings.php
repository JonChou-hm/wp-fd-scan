<?php
/**
 * Admin settings page for WebsiteHolidayDecorations plugin
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}

/**
 * Add the menu page under Appearance.
 */
if (!function_exists('webhd_settings_init')) {
    function webhd_settings_init() {
        // Use add_theme_page to move under Appearance menu
        add_theme_page(
            'Website Holiday Decorations Settings',         // Page title
            'Website Holiday Decorations',                  // Menu title
            'manage_options',              // Capability
            'websiteholidaydecorations-settings',         // Menu slug
            'webhd_settings_page_content'    // Callback function
        );

        // Register settings
        add_action('admin_init', 'webhd_register_settings');
    }
    add_action('admin_menu', 'webhd_settings_init');
}


/**
 * Register the settings fields and sections.
 */
if (!function_exists('webhd_register_settings')) {
    function webhd_register_settings() {
        register_setting(
            'webhd_options_group',      // Option group
            'webhd_settings',           // Option name
            array(
                'type'              => 'array',
                'sanitize_callback' => 'webhd_settings_sanitize',
                'default'           => array(),
            )
        );

        // Add settings section for Appearance
        add_settings_section(
            'webhd_appearance_section',      // ID
            'Header Appearance Settings',  // Title
            'webhd_appearance_section_callback',     // Callback
            'websiteholidaydecorations-settings'      // Page
        );

        // Add settings section for Animation/Positioning
        add_settings_section(
            'webhd_animation_section',       // ID
            'Animation and Positioning',  // Title
            'webhd_animation_section_callback',     // Callback
            'websiteholidaydecorations-settings'      // Page
        );

        // Appearance Fields
        add_settings_field('header_style', '1. Decoration Style', 'webhd_style_field_callback', 'websiteholidaydecorations-settings', 'webhd_appearance_section');
        add_settings_field('light_option', '2. Light Color', 'webhd_light_color_field_callback', 'websiteholidaydecorations-settings', 'webhd_appearance_section');
        add_settings_field('light_style', '3. Light Bulb Style', 'webhd_bulb_style_field_callback', 'websiteholidaydecorations-settings', 'webhd_appearance_section');
        add_settings_field('light_state', '4. Light State / Animation', 'webhd_light_state_field_callback', 'websiteholidaydecorations-settings', 'webhd_appearance_section');

        // Animation/Positioning Fields
        add_settings_field('motion', '5. Background Motion', 'webhd_motion_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('position', '6. Header Position', 'webhd_position_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('background_fill', '7. Background Fill Color', 'webhd_background_fill_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('overlay_pull', '8. Pull-Up Overlay (px)', 'webhd_overlay_pull_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('z_index', '9. Z-Index Layer', 'webhd_z_index_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('height', '10. Header Height (px)', 'webhd_height_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('height_mobile', '11. Mobile Header Height (px)', 'webhd_height_mobile_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('overlay_pull_mobile', '12. Mobile Pull-Up Overlay (px)', 'webhd_overlay_pull_mobile_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('offset', '13. Extra Offset (px, minus = pull up)', 'webhd_offset_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
        add_settings_field('offset_mobile', '14. Mobile Extra Offset (px, minus = pull up)', 'webhd_offset_mobile_field_callback', 'websiteholidaydecorations-settings', 'webhd_animation_section'); 
    }
}

/**
 * Sanitize the settings.
 */
if (!function_exists('webhd_sanitize_color')) {
    /**
     * Allow only a safe CSS color: transparent, #hex, rgb()/rgba()/hsl()/hsla() or a plain color name.
     */
    function webhd_sanitize_color($value) {
        $value = trim((string) $value);
        if ('' === $value || 'transparent' === strtolower($value)) {
            return 'transparent';
        }
        $hex = sanitize_hex_color($value);
        if ($hex) {
            return $hex;
        }
        if (preg_match('/^(rgb|hsl)a?\(\s*[0-9.%\s,\/-]+\)$/i', $value)) {
            return $value;
        }
        if (preg_match('/^[a-z]{3,20}$/i', $value)) {
            return strtolower($value);
        }
        return 'transparent';
    }
}

if (!function_exists('webhd_settings_sanitize')) {
    function webhd_settings_sanitize($input) {
        $input = is_array($input) ? $input : array();

        // Whitelist-validate a choice field.
        $pick = function ($key, $valid, $default) use ($input) {
            $value = isset($input[$key]) ? sanitize_text_field($input[$key]) : $default;
            return in_array($value, $valid, true) ? $value : $default;
        };

        $sanitized = array();

        $sanitized['header_style'] = $pick('header_style', array('style-1', 'style-2', 'style-3'), 'style-1');
        $sanitized['light_option'] = $pick('light_option', array('no-lights', 'color-lights', 'white-lights'), 'no-lights');
        $sanitized['light_style']  = $pick('light_style', array('string-small', 'large-bulbs'), 'string-small');
        $sanitized['light_state']  = $pick('light_state', array('blinking', 'on'), 'on');
        $sanitized['motion']       = $pick('motion', array('scroll', 'static'), 'scroll');

        // Position is now fixed.
        $sanitized['position'] = 'fixed';

        // Sanitize numerical fields
        $sanitized['overlay_pull']        = isset($input['overlay_pull']) ? absint($input['overlay_pull']) : 150;
        $sanitized['overlay_pull_mobile'] = isset($input['overlay_pull_mobile']) ? absint($input['overlay_pull_mobile']) : 90;
        $sanitized['offset']              = isset($input['offset']) ? intval($input['offset']) : 0;
        $sanitized['offset_mobile']       = isset($input['offset_mobile']) ? intval($input['offset_mobile']) : 0;
        $sanitized['z_index']             = isset($input['z_index']) ? intval($input['z_index']) : 10000;
        $sanitized['height']              = isset($input['height']) ? absint($input['height']) : 150;
        $sanitized['height_mobile']       = isset($input['height_mobile']) ? absint($input['height_mobile']) : 90;

        // Sanitize color field
        $sanitized['background_fill'] = webhd_sanitize_color(isset($input['background_fill']) ? $input['background_fill'] : 'transparent');

        return $sanitized;
    }
}

/**
 * Section content callbacks.
 */
if (!function_exists('webhd_appearance_section_callback')) {
    function webhd_appearance_section_callback() {
        echo '<p>Configure the holiday header\'s appearance (decoration and lights).</p>';
    }
}
if (!function_exists('webhd_animation_section_callback')) {
    function webhd_animation_section_callback() {
        echo '<p>Control the header\'s motion and overlap with your existing theme header.</p>';
    }
}

/**
 * Field callbacks.
 */
if (!function_exists('webhd_style_field_callback')) {
    function webhd_style_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['header_style'] ?? 'style-1';
        
        // Retrieve the plugin URL to construct the image paths
        $plugin_url = defined('WEBHD_URL') ? WEBHD_URL : plugin_dir_url(dirname(__FILE__));

        $styles = [
            'style-1' => '1. Style 1 (Uses Style-1.webp)',
            'style-2' => '2. Style 2 (Uses Style-2.webp)',
            'style-3' => '3. Style 3 (Uses Style-3.webp)'
        ];

        foreach ($styles as $value => $label) {
            $image_url = $plugin_url . 'assets/images/' . str_replace(' ', '-', substr($label, 3, 7)) . '.webp';
            ?>
            <div style="margin-bottom: 15px; border: 1px solid #ccc; padding: 10px; border-radius: 4px; display: flex; flex-wrap: wrap; align-items: center; gap: 10px; max-width: 100%; box-sizing: border-box;">
                <label style="flex: 1 1 200px; min-width: 0;">
                    <input type="radio" name="webhd_settings[header_style]" value="<?php echo esc_attr($value); ?>" <?php checked($current, $value, true); ?> />
                    <?php echo esc_html($label); ?>
                </label>
                <img src="<?php echo esc_url($image_url); ?>" alt="<?php echo esc_attr($label); ?> Preview" style="width: 150px; max-width: 100%; height: 30px; border: 1px solid #ddd; object-fit: cover;">
            </div>
            <?php
        }
        echo '<p class="description"><strong>Note:</strong> Previews require the images to be uploaded to the <code>assets/images/</code> directory.</p>';
    }
}

if (!function_exists('webhd_light_color_field_callback')) {
    function webhd_light_color_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['light_option'] ?? 'no-lights';

        $light_options = [
            'no-lights' => '1. No Lights',
            'color-lights' => '2. Color Lights (Red, Green, Blue, Yellow)',
            'white-lights' => '3. White Lights (Warm White)'
        ];
        foreach ($light_options as $value => $label) {
            echo '<label><input type="radio" name="webhd_settings[light_option]" value="' . esc_attr($value) . '" ' . checked($current, $value, false) . ' /> ' . esc_html($label) . '</label><br>';
        }
    }
}

if (!function_exists('webhd_bulb_style_field_callback')) {
    function webhd_bulb_style_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['light_style'] ?? 'string-small';

        $bulb_styles = [
            'string-small' => '1. String Small Bulbs',
            'large-bulbs' => '2. Large Bulbs (C9 Style)',
        ];
        foreach ($bulb_styles as $value => $label) {
            echo '<label><input type="radio" name="webhd_settings[light_style]" value="' . esc_attr($value) . '" ' . checked($current, $value, false) . ' /> ' . esc_html($label) . '</label><br>';
        }
    }
}

if (!function_exists('webhd_light_state_field_callback')) {
    function webhd_light_state_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['light_state'] ?? 'on';

        $light_states = [
            'blinking' => '1. Blinking Light',
            'on' => '2. Lights On (Static)',
        ];
        foreach ($light_states as $value => $label) {
            echo '<label><input type="radio" name="webhd_settings[light_state]" value="' . esc_attr($value) . '" ' . checked($current, $value, false) . ' /> ' . esc_html($label) . '</label><br>';
        }
    }
}

if (!function_exists('webhd_motion_field_callback')) {
    function webhd_motion_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['motion'] ?? 'scroll';

        $motions = [
            'scroll' => '1. Subtle Scrolling Motion',
            'static' => '2. No Movement (Static Background)',
        ];
        echo '<p>Controls the scrolling animation of the holiday background image.</p>';
        foreach ($motions as $value => $label) {
            echo '<label><input type="radio" name="webhd_settings[motion]" value="' . esc_attr($value) . '" ' . checked($current, $value, false) . ' /> ' . esc_html($label) . '</label><br>';
        }
    }
}

if (!function_exists('webhd_position_field_callback')) {
    function webhd_position_field_callback() {
        $current = 'fixed';
        $positions = [
            'fixed' => '1. Fixed at Top (Stays visible at the very top of the window)',
        ];

        foreach ($positions as $value => $label) {
            echo '<label><input type="radio" name="webhd_settings[position]" value="' . esc_attr($value) . '" ' . checked($current, $value, false) . ' disabled/> ' . esc_html($label) . '</label><br>';
        }
        echo '<p class="description">The header is always fixed to the top for maximum compatibility.</p>';
    }
}

if (!function_exists('webhd_background_fill_field_callback')) {
    function webhd_background_fill_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['background_fill'] ?? 'transparent';
        
        echo '<input type="text" name="webhd_settings[background_fill]" value="' . esc_attr($current) . '" />';
        echo '<p class="description">Enter a color code (e.g., <code>#000000</code>, <code>red</code>, <code>rgba(0,0,0,0.5)</code>) or simply type <code>transparent</code>. This controls the fill color of the header container itself to hide gaps.</p>';
    }
}

if (!function_exists('webhd_overlay_pull_field_callback')) {
    function webhd_overlay_pull_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['overlay_pull'] ?? 150;
        
        echo '<input type="number" name="webhd_settings[overlay_pull]" value="' . esc_attr($current) . '" min="0" />';
        echo '<p class="description">How many pixels of the header overlay (sit on top of) the next section on desktop/tablet. Set it equal to or higher than the Header Height for a full overlay with <strong>no white gap</strong> (the header takes up no space). Use a smaller number, e.g. 100 on a 150 header, to leave 50px of space below the decorations. Use 0 to push content down by the full header height.</p>';
    }
}

if (!function_exists('webhd_overlay_pull_mobile_field_callback')) {
    function webhd_overlay_pull_mobile_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['overlay_pull_mobile'] ?? 90;
        
        echo '<input type="number" name="webhd_settings[overlay_pull_mobile]" value="' . esc_attr($current) . '" min="0" />';
        echo '<p class="description">Same as above, for phones and small screens (768px wide and under). Set it equal to or higher than the Mobile Header Height for a full overlay.</p>';
    }
}

if (!function_exists('webhd_offset_field_callback')) {
    function webhd_offset_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['offset'] ?? 0;
        
        echo '<input type="number" name="webhd_settings[offset]" value="' . esc_attr($current) . '" />';
        echo '<p class="description">Fine-tune on top of the Pull-Up Overlay (desktop/tablet). Use <strong>minus</strong> values (e.g. -30) to pull the next section <strong>further up under the transparent PNG</strong>, even past the top of the header. Use positive values (e.g. 30) to push it down and add a gap. Default 0.</p>';
    }
}

if (!function_exists('webhd_offset_mobile_field_callback')) {
    function webhd_offset_mobile_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['offset_mobile'] ?? 0;
        
        echo '<input type="number" name="webhd_settings[offset_mobile]" value="' . esc_attr($current) . '" />';
        echo '<p class="description">Same as above, for phones and small screens (768px wide and under). Minus values pull up under the PNG; positive values add a gap. Default 0.</p>';
    }
}

if (!function_exists('webhd_z_index_field_callback')) {
    function webhd_z_index_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['z_index'] ?? 10000;
        
        echo '<input type="number" name="webhd_settings[z_index]" value="' . esc_attr($current) . '" />';
        echo '<p class="description">Sets the stacking order. Must be higher than your theme\'s header z-index to show on top. Mobile uses a low stacking order so your mobile menu stays on top.</p>';
    }
}

if (!function_exists('webhd_height_field_callback')) {
    function webhd_height_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['height'] ?? 150;
        
        echo '<input type="number" name="webhd_settings[height]" value="' . esc_attr($current) . '" />';
        echo '<p class="description">Sets the overall height of the holiday header element in pixels (e.g., 150). Shrinking this will push the decoration image up and reduce the element\'s footprint.</p>';
    }
}

if (!function_exists('webhd_height_mobile_field_callback')) {
    function webhd_height_mobile_field_callback() {
        $options = get_option('webhd_settings');
        $current = $options['height_mobile'] ?? 90;
        
        echo '<input type="number" name="webhd_settings[height_mobile]" value="' . esc_attr($current) . '" min="0" />';
        echo '<p class="description">Header height in pixels on phones and small screens (768px wide and under). Defaults to 90. It will never be taller than the desktop height above.</p>';
    }
}

/**
 * Top-level settings page display.
 */
if (!function_exists('webhd_settings_page_content')) {
    function webhd_settings_page_content() {
        if (!current_user_can('manage_options')) {
            return;
        }

        // WordPress adds the "Settings saved." notice itself after options.php redirects back.
        settings_errors();
        ?>
        <style>
            /* Keep the settings form usable on phones/tablets */
            .webhd-wrap input[type="text"], .webhd-wrap input[type="number"] { max-width: 100%; box-sizing: border-box; }
            .webhd-wrap .description { max-width: 100%; overflow-wrap: anywhere; }
            .webhd-wrap code { white-space: normal; overflow-wrap: anywhere; }
            @media (max-width: 782px) {
                .webhd-wrap .form-table td input[type="text"],
                .webhd-wrap .form-table td input[type="number"] { width: 100%; max-width: 100%; }
                .webhd-wrap .form-table td label { display: inline-block; padding: 4px 0; }
            }
        </style>
        <div class="wrap webhd-wrap">
            <h1><?php echo esc_html(get_admin_page_title()); ?></h1>
            <form action="options.php" method="post">
                <?php
                settings_fields('webhd_options_group');
                do_settings_sections('websiteholidaydecorations-settings');
                submit_button('Save Holiday Header Settings');
                ?>
            </form>
            <hr>
            <h2>Image Asset Instructions</h2>
            <p>To ensure realism, please upload your seamless, repeating <strong>WEBP</strong> images (with transparent backgrounds) into the plugin folder: <code>/wp-content/plugins/websiteholidaydecorations/assets/images/</code> using the exact filenames: <strong>Style-1.webp, Style-2.webp, and Style-3.webp</strong>.</p>
            <p style="color: darkred; font-weight: bold;">CRITICAL: The images must NOT contain lights, as the lights are generated by the plugin\'s CSS layer.</p>
        </div>
        <?php
    }
}
