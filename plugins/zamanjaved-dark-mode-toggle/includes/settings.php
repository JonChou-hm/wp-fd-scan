<?php

function zjdm_settings_page() {
?>
<div class="wrap">
    <h1><?php echo esc_html('ZJ Dark Mode Settings'); ?></h1>
    <form method="post" action="options.php">
        <?php
        settings_fields('zjdm_group');
        do_settings_sections('zjdm-settings');
        submit_button();
        ?>
    </form>
</div>
<?php
}

function zjdm_register_settings() {

    register_setting('zjdm_group', 'zjdm_enable', [
        'sanitize_callback' => 'sanitize_text_field'
    ]);

    register_setting('zjdm_group', 'zjdm_text_color', [
        'sanitize_callback' => 'sanitize_hex_color'
    ]);

    register_setting('zjdm_group', 'zjdm_bg_color', [
        'sanitize_callback' => 'sanitize_hex_color'
    ]);

    register_setting('zjdm_group', 'zjdm_position', [
        'sanitize_callback' => 'sanitize_text_field'
    ]);

    register_setting('zjdm_group', 'zjdm_mobile', [
        'sanitize_callback' => 'sanitize_text_field'
    ]);

    add_settings_section('zjdm_section', '', null, 'zjdm-settings');

    // Enable
    add_settings_field('zjdm_enable', 'Enable Dark Mode', function() {
        $val = get_option('zjdm_enable');
        ?>
        <input type="checkbox" name="zjdm_enable" <?php checked($val, 'on'); ?> />
        <?php
    }, 'zjdm-settings', 'zjdm_section');

    // Text Color (FIXED ✅)
    add_settings_field('zjdm_text_color', 'Text Color', function() {
        $val = get_option('zjdm_text_color') ?: '#ffffff';
        ?>
        <input type="text" class="zj-color-field" name="zjdm_text_color" value="<?php echo esc_attr($val); ?>" />
        <?php
    }, 'zjdm-settings', 'zjdm_section');

    // Background Color (FIXED ✅)
    add_settings_field('zjdm_bg_color', 'Background Color', function() {
        $val = get_option('zjdm_bg_color') ?: '#121212';
        ?>
        <input type="text" class="zj-color-field" name="zjdm_bg_color" value="<?php echo esc_attr($val); ?>" />
        <?php
    }, 'zjdm-settings', 'zjdm_section');

    // Position
    add_settings_field('zjdm_position', 'Toggle Position', function() {
        $val = get_option('zjdm_position') ?: 'right';
        ?>
        <select name="zjdm_position">
            <option value="right" <?php selected($val, 'right'); ?>>Right</option>
            <option value="left" <?php selected($val, 'left'); ?>>Left</option>
        </select>
        <?php
    }, 'zjdm-settings', 'zjdm_section');

    // Mobile
    add_settings_field('zjdm_mobile', 'Enable on Mobile', function() {
        $val = get_option('zjdm_mobile');
        ?>
        <input type="checkbox" name="zjdm_mobile" <?php checked($val, 'on'); ?> />
        <?php
    }, 'zjdm-settings', 'zjdm_section');
}
add_action('admin_init', 'zjdm_register_settings');


// ✅ FIXED: Color Picker JS (NO inline script)
function zjdm_color_picker_script($hook) {

    if ($hook !== 'toplevel_page_zjdm-settings') return;

    wp_add_inline_script('wp-color-picker', "
        jQuery(document).ready(function($){
            $('.zj-color-field').wpColorPicker();
        });
    ");
}
add_action('admin_enqueue_scripts', 'zjdm_color_picker_script');