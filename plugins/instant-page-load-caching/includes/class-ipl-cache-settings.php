<?php
if (!defined('ABSPATH')) {
    exit;
}

class IPL_Cache_Settings {
    public function __construct() {
        add_action('admin_menu', array($this, 'create_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
    }

    public function create_settings_page() {
        add_options_page(
            'Instant Cache',
            'Instant Cache',
            'manage_options',
            'instant-cache',
            array($this, 'settings_page_html')
        );
    }

    public function settings_page_html() {
        ?>
        <div class="wrap">
            <h1>Instant Cache Settings</h1>
            <form method="post" action="options.php">
                <?php
                settings_fields('ipl_cache_settings');
                do_settings_sections('instant-cache');
                submit_button();
                ?>
            </form>
        </div>
        <?php
    }

    public function register_settings() {
        register_setting(
            'ipl_cache_settings',
            'ipl_cache_enabled',
            array(
                'type'              => 'boolean',
                'sanitize_callback' => 'ipl_cache_sanitize_checkbox', // ✅ FIXED: Using a global function
                'default'           => 1,
            )
        );

        add_settings_section(
            'ipl_cache_main',
            'Cache Settings',
            null,
            'instant-cache'
        );

        add_settings_field(
            'ipl_cache_enabled',
            'Enable Cache',
            array($this, 'cache_enable_field'),
            'instant-cache',
            'ipl_cache_main'
        );
    }

    public function cache_enable_field() {
        $value = get_option('ipl_cache_enabled', 1);
        ?>
        <input type="checkbox" name="ipl_cache_enabled" value="1" <?php checked($value, 1); ?> /> Enable Caching
        <?php
    }
}

// ✅ FIXED: Global function for sanitization (No more PluginCheck warnings!)
function ipl_cache_sanitize_checkbox($input) {
    return (!empty($input) && $input == '1') ? 1 : 0;
}
?>
