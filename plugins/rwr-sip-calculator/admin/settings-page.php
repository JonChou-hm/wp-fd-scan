<?php

// Add settings page to the admin menu
function rwr_sip_calculator_admin_menu() {
    add_menu_page(
        'SIP Calculator Settings',
        'SIP Settings',
        'manage_options',
        'rwr-sip-settings',
        'rwr_sip_calculator_settings_page',
        'dashicons-calculator',
        25
    );
}
add_action('admin_menu', 'rwr_sip_calculator_admin_menu');

// Settings page layout
function rwr_sip_calculator_settings_page() {
    ?>
    <div class="wrap">
        <h1>SIP Calculator Settings</h1>

        <?php
$reset_status = filter_input(INPUT_GET, 'reset', FILTER_SANITIZE_STRING);

if ($reset_status === 'success') : ?>
    <div class="updated notice is-dismissible">
        <p><?php esc_html_e('Settings have been reset to default values.', 'rwr-sip-calculator'); ?></p>
    </div>
<?php endif; ?>



        <form method="post" action="options.php">
            <?php
            settings_fields('rwr_sip_settings_group');
            do_settings_sections('rwr-sip-settings');
            submit_button();
            ?>
        </form>

        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="rwr_sip_reset_settings">
            <?php wp_nonce_field('rwr_sip_reset_settings_nonce', 'rwr_sip_reset_settings_nonce'); ?>
            <input type="submit" class="button button-secondary" value="Reset to Default">
        </form>
    </div>
    <?php
}

// Reset settings to default values
function rwr_sip_reset_settings() {
    // Verify nonce for security
    if (
        !isset($_POST['rwr_sip_reset_settings_nonce']) ||
        !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['rwr_sip_reset_settings_nonce'])), 'rwr_sip_reset_settings_nonce')
    ) {
        wp_die(esc_html__('Security check failed', 'rwr-sip-calculator'));
    }

    // Check if the user has the right permissions
    if (!current_user_can('manage_options')) {
        wp_die(esc_html__('Insufficient permissions', 'rwr-sip-calculator'));
    }

    // Reset the plugin settings by deleting the stored option
    delete_option('rwr_sip_settings');

    // Define default values
    $default_values = [
        'rwr_sip_calculator_title' => 'SIP calculator',
        'rwr_sip_calculator_title_color' => '#000000',
        'rwr_sip_range_color' => '#0073aa',
        'rwr_sip_button_color' => '#000000',
    ];

    // Update options with default values
    foreach ($default_values as $key => $value) {
        update_option($key, $value);
    }

    // Redirect back to the settings page with a success message
    wp_redirect(admin_url('admin.php?page=rwr-sip-settings&reset=success'));
    exit;
}
add_action('admin_post_rwr_sip_reset_settings', 'rwr_sip_reset_settings');
