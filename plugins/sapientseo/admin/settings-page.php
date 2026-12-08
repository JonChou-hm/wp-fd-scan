<?php
if (!defined('ABSPATH')) {
    exit;
}

add_action('admin_menu', function () {
    add_menu_page(
        'SapientSEO API Settings',    // Page title
        'SapientSEO',                 // Menu title
        'manage_options',             // Capability
        'sapientseo-settings',        // Menu slug
        'sapientseo_settings_page',   // Callback
        'dashicons-welcome-add-page', // Icon (WP Dashicons)
        80                            // Position
    );
});

add_action('admin_enqueue_scripts', function () {
    wp_enqueue_style(
        'sapientseo-admin-css',
        plugin_dir_url(dirname(__FILE__)) . '/assets/sapientseo-admin.css',
        [],
        time()
    );
    
    wp_enqueue_script(
        'sapientseo-admin-js',
        plugin_dir_url(dirname(__FILE__)) . '/assets/sapientseo-admin.js',
        [],
        time(),
        false
    );
});

function sapientseo_settings_page() {
    $secret = get_option('sapientseo_secret_header');
    $logo_url = plugin_dir_url(__FILE__) . '../assets/logo.png';
    ?>
    <div class="wrap sapientseo-admin-wrapper">
        <img src="<?php echo esc_url($logo_url); ?>" alt="SapientSEO Logo" class="sapientseo-logo" />

        <h1 class="sapientseo-admin-title">SapientSEO API Settings</h1>
        <p>
            <strong>Note:</strong> A valid <a href="https://sapientseo.ai" target="_blank">SapientSEO</a> account is required to use this plugin.
        </p>

        <p>
            Don’t have an account yet?
            <a href="https://app.sapientseo.ai/signup" target="_blank" class="sapientseo-signup-btn">
                Sign Up for SapientSEO
            </a>
        </p>

        <p>
            Once you have an account, copy this key and paste it into the <strong>WordPress API Key</strong> field on your
            <a href="https://app.sapientseo.ai/config" target="_blank">SapientSEO Company Configuration</a> page.
        </p>

        <div class="sapientseo-api-key-container">
            <input type="password" id="sapientseo-admin-secret" value="<?php echo esc_attr($secret); ?>" readonly class="sapientseo-secret-input" />
            <button type="button" id="sapientseo-admin-toggle-secret" class="sapientseo-toggle-btn">
                <span class="dashicons dashicons-visibility"></span>
            </button>
            <button type="button" id="sapientseo-admin-copy-secret" class="sapientseo-copy-btn">
                <span class="dashicons dashicons-admin-page"></span>
            </button>
        </div>
    </div>
    <?php
}