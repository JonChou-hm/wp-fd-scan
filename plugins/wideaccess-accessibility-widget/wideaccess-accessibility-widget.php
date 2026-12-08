<?php
/**
 * The plugin bootstrap file
 *
 * This file is read by WordPress to generate the plugin information in the plugin
 * admin area. This file also includes all of the dependencies used by the plugin,
 * registers the activation and deactivation functions, and defines a function
 * that starts the plugin.
 *
 * @link              https://wideaccess.ca
 * @since             1.0.0
 * @package           WideAccess_Web_Accessibility_Widget
 *
 * @wordpress-plugin
 * Plugin Name:       WideAccess Accessibility Widget
 * Description:       WideAccess Accessibility Widget makes websites more accessible and more compliant with WCAG and ADA. It offers 23 tools + 5 ready-to-use profiles, full customization, and supports over 40 languages.
 * Version:           1.1.0
 * Author:            WideAccess
 * Author URI:        https://wideaccess.ca
 * License:           GPLv3
 * License URI:       https://www.gnu.org/licenses/gpl-3.0.html
 * Text Domain:       wideaccess-accessibility-widget
 */

 // Exit if accessed directly
if ( ! defined( 'ABSPATH' ) ) {
    exit; 
}

/**
 * Currently plugin version.
 * Start at version 1.0.0 and use SemVer - https://semver.org
 * Rename this for your plugin and update it as you release new versions.
 */
define( 'WIDEACCESS_VERSION', '1.1.0' );
define( 'WIDEACCESS_PLUGIN_FILE', __FILE__ );
define( 'WIDEACCESS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'WIDEACCESS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );




require_once WIDEACCESS_PLUGIN_DIR . 'includes/api.php';
require_once WIDEACCESS_PLUGIN_DIR . 'includes/license.php';
require_once WIDEACCESS_PLUGIN_DIR . 'includes/deactivation.php';

// Register activation and deactivation hooks
register_activation_hook(__FILE__, 'wideaccess_schedule_license_check');
register_deactivation_hook(__FILE__, 'wideaccess_plugin_deactivation');

function wideaccess_wp_widget_enqueue_assets() {
    // CSS URL: always load from local assets/css directory
    // Note: CSS is NOT enqueued via wp_enqueue_style because the widget JS
    // fetches and injects CSS into Shadow DOM. We provide the URL via WPWidgetConfig.
    $wideaccess_local_css_path = WIDEACCESS_PLUGIN_DIR . 'assets/css/wideaccess-widget.css';
    $wideaccess_local_css_url = WIDEACCESS_PLUGIN_URL . 'assets/css/wideaccess-widget.css';
    
    // Check if local CSS file exists
    if (file_exists($wideaccess_local_css_path)) {
        // Get file modification time for cache busting
        $wideaccess_css_version = filemtime($wideaccess_local_css_path);
        
        wp_enqueue_style(
            'wideaccess-widget-style',
            $wideaccess_local_css_url,
            array(),
            $wideaccess_css_version,
            'all'
        );
    }

    // Get enabled modules and convert to widget option IDs
    $wideaccess_enabled_options = wideaccess_get_enabled_widget_options();
    
    // Get icon settings (always use built-in icons)
    $wideaccess_icon_setting = wideaccess_get_setting('wideaccess_icon', 'accessibility-icon-1');
    
    // Check if license is activated
    $wideaccess_is_license_activated = wideaccess_get_setting('wideaccess_license_enabled', '0') === '1';
    
    // Build settings object exposed to the script
    $wideaccess_settings = [
        'pluginUrl' => WIDEACCESS_PLUGIN_URL,
        'apiUrl' => site_url(),
        'iconsUrl' => WIDEACCESS_PLUGIN_URL . 'assets/svg/widget/',
        'cssUrl' => file_exists($wideaccess_local_css_path) ? $wideaccess_local_css_url : '', // CSS URL for JS to fetch and inject into Shadow DOM
        'licenseKey' => get_option('wideaccess_license_key', ''),
        'enabledOptions' => $wideaccess_enabled_options,
        'isPremium' => $wideaccess_is_license_activated,
        'iconColor' => wideaccess_get_setting('wideaccess_icon_color', '#0048ff'),
        'iconSize' => wideaccess_get_setting('wideaccess_icon_size', '50'),
        // Icon configuration is fixed to built-in set; front-end derives URL from iconsUrl and name
        'icon' => [
            'type' => 'default',
            'name' => $wideaccess_icon_setting,
        ],
        // Auto-detect language is premium-only: if not premium, coerce away from 'auto'
        'defaultLanguage' => ($wideaccess_is_license_activated)
            ? wideaccess_get_setting('wideaccess_widget_language', 'en')
            : (wideaccess_get_setting('wideaccess_widget_language', 'en') === 'auto' ? 'en' : wideaccess_get_setting('wideaccess_widget_language', 'en')),
        'position' => [
            'desktop' => [
                'position' => wideaccess_get_setting('wideaccess_desktop_position', 'bottom-right'),
                'verticalOffset' => wideaccess_get_setting('wideaccess_desktop_vertical_offset', '20'),
                'horizontalOffset' => wideaccess_get_setting('wideaccess_desktop_horizontal_offset', '20'),
                'hide' => wideaccess_get_setting('wideaccess_hide_desktop', '0') === '1'
            ],
            'tablet' => [
                'position' => wideaccess_get_setting('wideaccess_tablet_position', 'bottom-right'),
                'verticalOffset' => wideaccess_get_setting('wideaccess_tablet_vertical_offset', '20'),
                'horizontalOffset' => wideaccess_get_setting('wideaccess_tablet_horizontal_offset', '20'),
                'hide' => wideaccess_get_setting('wideaccess_hide_tablet', '0') === '1'
            ],
            'mobile' => [
                'position' => wideaccess_get_setting('wideaccess_mobile_position', 'bottom-right'),
                'verticalOffset' => wideaccess_get_setting('wideaccess_mobile_vertical_offset', '20'),
                'horizontalOffset' => wideaccess_get_setting('wideaccess_mobile_horizontal_offset', '20'),
                'hide' => wideaccess_get_setting('wideaccess_hide_mobile', '0') === '1'
            ]
        ],
        'accessibilityStatement' => (function() {
            $is_enabled = wideaccess_get_setting('wideaccess_show_statement', '0') === '1';
            return [
                'enabled' => $is_enabled,
                'mode' => wideaccess_get_setting('wideaccess_statement_mode', 'generated'),
                'link' => wideaccess_get_setting('wideaccess_statement_link', ''),
                'text' => wideaccess_get_setting('wideaccess_statement_content', ''),
                'companyName' => wideaccess_get_setting('wideaccess_company_name', $is_enabled ? 'Example Company' : ''),
                'companyWebsite' => wideaccess_get_setting('wideaccess_company_website', $is_enabled ? 'www.example.com' : ''),
                'businessEmail' => wideaccess_get_setting('wideaccess_business_email', $is_enabled ? 'contact@example.com' : '')
            ];
        })(),
        // Hide branding is premium-only
        'hidePoweredBy' => $wideaccess_is_license_activated && (wideaccess_get_setting('wideaccess_hide_logo', '0') === '1'),
        // Accessibility Profiles is premium-only and must be enabled in modules
        'profilesEnabled' => $wideaccess_is_license_activated && (wideaccess_get_setting('wideaccess_profiles_enabled', '0') === '1')
    ];
    
    // Always use local JS file (even when license is activated).
    // Original CDN-based loading is kept below as commented-out reference.
    $wideaccess_local_js_path = WIDEACCESS_PLUGIN_DIR . 'assets/js/wideaccess-widget.js';
    $wideaccess_local_js_url = WIDEACCESS_PLUGIN_URL . 'assets/js/wideaccess-widget.js';
    
    // Check if local file exists
    if (file_exists($wideaccess_local_js_path)) {
        // Use plugin version for cache-busting so updates to the built JS are reflected after plugin update
        $wideaccess_js_version = WIDEACCESS_VERSION;
        
        // Enqueue local script
        wp_enqueue_script(
            'wideaccess-widget',
            $wideaccess_local_js_url,
            array(),
            $wideaccess_js_version,
            true
        );
        
        // Add config before the script
        wp_add_inline_script('wideaccess-widget', 'window.WPWidgetConfig = ' . wp_json_encode($wideaccess_settings) . ';', 'before');
    }

    // --- Original behavior (commented out): use CDN when license is activated ---
    // if ($wideaccess_is_license_activated) {
    //     // License is activated: use CDN
    //     // Register a tiny handle to attach inline config and loader
    //     $handle = 'wideaccess-cdn-loader';
    //     wp_register_script($handle, false, [], WIDEACCESS_VERSION, true);
    //     wp_enqueue_script($handle);
    //     // Config must be defined before the CDN script executes
    //     wp_add_inline_script($handle, 'window.WPWidgetConfig = ' . wp_json_encode($wideaccess_settings) . ';', 'before');
    //     // Loader: wait until document is fully loaded, then append CDN script.
    //     // Add a cache-busting query param so updates to the widget JS are not stuck behind browser/CDN cache.
    //     $cdn_url = 'https://cdn-wp-widget.wideaccess.ca/v' . WIDEACCESS_VERSION . '/wideaccess-widget.js?cb=' . time();
    //     $loader_js = 'document.onreadystatechange = function() { if (document.readyState === "complete") { var s = document.createElement("script"); s.setAttribute("src", "' . esc_js($cdn_url) . '"); document.body.appendChild(s); } };';
    //     wp_add_inline_script($handle, $loader_js, 'after');
    // }
}
add_action('wp_enqueue_scripts', 'wideaccess_wp_widget_enqueue_assets');

/**
 * Enqueue admin scripts and styles
 */
add_action('admin_enqueue_scripts', 'wideaccess_admin_enqueue_scripts');
function wideaccess_admin_enqueue_scripts($hook) {
    // Register menu icon CSS style handle (needed for all admin pages)
    wp_register_style(
        'wideaccess-menu-icon-style',
        false,
        [],
        WIDEACCESS_VERSION
    );
    
    // Add custom menu icon CSS (needed on all admin pages)
    $wideaccess_icon_url = esc_url(WIDEACCESS_PLUGIN_URL . 'assets/svg/widget/accessibility-icon-1.svg');
    $wideaccess_menu_icon_css = "
        #toplevel_page_wideaccess-accessibility-widget .wp-menu-image {
            background-image: url('{$wideaccess_icon_url}') !important;
            background-size: 20px 20px !important;
            background-position: center !important;
            background-repeat: no-repeat !important;
        }
        #toplevel_page_wideaccess-accessibility-widget .wp-menu-image img {
            display: none !important;
        }
        #toplevel_page_wideaccess-accessibility-widget .wp-menu-image:before {
            display: none !important;
        }
    ";
    wp_add_inline_style('wideaccess-menu-icon-style', $wideaccess_menu_icon_css);
    wp_enqueue_style('wideaccess-menu-icon-style');
    
    // Only load page-specific assets on our admin page
    if ($hook !== 'toplevel_page_wideaccess-accessibility-widget') {
        return;
    }

    // Get file modification time for cache busting
    $wideaccess_css_version = filemtime(WIDEACCESS_PLUGIN_DIR . 'assets/css/admin-styles.css');
    $wideaccess_js_version = filemtime(WIDEACCESS_PLUGIN_DIR . 'assets/js/admin-script.js');

    // Enqueue admin CSS
    wp_enqueue_style(
        'wideaccess-admin-style',
        WIDEACCESS_PLUGIN_URL . 'assets/css/admin-styles.css',
        [],
        $wideaccess_css_version
    );

    // Enqueue admin JavaScript
    wp_enqueue_script(
        'wideaccess-admin-script',
        WIDEACCESS_PLUGIN_URL . 'assets/js/admin-script.js',
        ['jquery'],
        $wideaccess_js_version,
        true
    );

    // Localize script with AJAX URL
    wp_localize_script('wideaccess-admin-script', 'wideaccess_ajax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('wideaccess_save_settings'),
        'css_version' => $wideaccess_css_version,
        'js_version' => $wideaccess_js_version,
        'plugin_url' => WIDEACCESS_PLUGIN_URL,
        'api_host' => (defined('WIDEACCESS_API_HOST') ? WIDEACCESS_API_HOST : 'https://api.wideaccess.ca'),
        'is_premium' => (wideaccess_get_setting('wideaccess_license_enabled', '0') === '1')
    ]);
    
    // Also set ajaxurl for jQuery AJAX
    wp_add_inline_script('wideaccess-admin-script', 'var ajaxurl = "' . esc_js(admin_url('admin-ajax.php')) . '";', 'before');
    
    // Add dismiss alert script if license has failed
    $wideaccess_license_failed = wideaccess_get_setting('wideaccess_license_failed', '0') === '1';
    if ($wideaccess_license_failed) {
        $wideaccess_dismiss_alert_nonce = wp_create_nonce('wideaccess_save_settings');
        $wideaccess_dismiss_alert_script = "
            (function(){
                var btn = document.getElementById('wideaccess-dismiss-alert');
                if(btn){
                    btn.addEventListener('click', function(){
                        btn.disabled = true;
                        fetch(ajaxurl, {
                            method: 'POST',
                            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                            body: 'action=wideaccess_clear_license_alert&nonce=' + encodeURIComponent('" . esc_js($wideaccess_dismiss_alert_nonce) . "')
                        }).then(function(){
                            var bar = document.querySelector('.wideaccess-license-alert');
                            if (bar) { bar.parentNode.removeChild(bar); }
                        }).catch(function(){ btn.disabled = false; });
                    });
                }
            })();
        ";
        wp_add_inline_script('wideaccess-admin-script', $wideaccess_dismiss_alert_script, 'after');
    }
}

// Load admin page functions
require_once WIDEACCESS_PLUGIN_DIR . 'admin-page.php';

/**
 * Map WordPress module settings to widget option IDs
 */
function wideaccess_get_enabled_widget_options() {
    $wideaccess_enabled_options = [];
    
    // Text & Spacing modules
    if (wideaccess_get_setting('module_text_size', '1') === '1') {
        $wideaccess_enabled_options[] = 'increaseTextSize';
        $wideaccess_enabled_options[] = 'decreaseTextSize';
    }
    
    if (wideaccess_get_setting('module_letter_spacing', '1') === '1') {
        $wideaccess_enabled_options[] = 'increaseLetterSpacing';
        $wideaccess_enabled_options[] = 'decreaseLetterSpacing';
    }
    
    if (wideaccess_get_setting('module_line_height', '1') === '1') {
        $wideaccess_enabled_options[] = 'increaseLineHeight';
        $wideaccess_enabled_options[] = 'decreaseLineHeight';
    }
    
    if (wideaccess_get_setting('module_readable_font', '1') === '1') {
        $wideaccess_enabled_options[] = 'readableFont';
    }
    
    if (wideaccess_get_setting('module_text_magnifier', '0') === '1') {
        $wideaccess_enabled_options[] = 'textMagnifier';
    }
    
    if (wideaccess_get_setting('module_aligned_text', '1') === '1') {
        $wideaccess_enabled_options[] = 'textAlignment';
    }
    
    if (wideaccess_get_setting('module_text_to_speech', '0') === '1') {
        $wideaccess_enabled_options[] = 'textToSpeech';
    }
    
    if (wideaccess_get_setting('module_dyslexia_mode', '0') === '1') {
        $wideaccess_enabled_options[] = 'dyslexiaFont';
    }
    
    // Visual Adjustments modules
    if (wideaccess_get_setting('module_high_contrast', '1') === '1') {
        $wideaccess_enabled_options[] = 'highContrast';
    }
    
    if (wideaccess_get_setting('module_grayscale_mode', '1') === '1') {
        $wideaccess_enabled_options[] = 'grayscaleMode';
    }
    
    if (wideaccess_get_setting('module_low_saturation', '1') === '1') {
        $wideaccess_enabled_options[] = 'lowSaturation';
    }
    
    if (wideaccess_get_setting('module_high_saturation', '1') === '1') {
        $wideaccess_enabled_options[] = 'highSaturation';
    }
    
    if (wideaccess_get_setting('module_hide_media', '1') === '1') {
        $wideaccess_enabled_options[] = 'hideImages';
    }
    
    // Navigation & Focus modules
    if (wideaccess_get_setting('module_highlight_links', '1') === '1') {
        $wideaccess_enabled_options[] = 'highlightLinks';
    }
    
    if (wideaccess_get_setting('module_focus_tunnel', '1') === '1') {
        $wideaccess_enabled_options[] = 'focusTunnel';
    }
    
    if (wideaccess_get_setting('module_reading_line', '1') === '1') {
        $wideaccess_enabled_options[] = 'blackReadingLine';
        $wideaccess_enabled_options[] = 'whiteReadingLine';
    }
    
    if (wideaccess_get_setting('module_big_cursor', '1') === '1') {
        $wideaccess_enabled_options[] = 'bigBlackCursor';
        $wideaccess_enabled_options[] = 'bigWhiteCursor';
    }
    
    if (wideaccess_get_setting('module_mute_sounds', '0') === '1') {
        $wideaccess_enabled_options[] = 'muteSounds';
    }
    
    // Always include reset option
    $wideaccess_enabled_options[] = 'resetAllSettings';
    
    return $wideaccess_enabled_options;
}



global $wideaccess_db_version;
$wideaccess_db_version = '1.0';

/**
 * Create custom table and insert default settings on activation
 */
function wideaccess_activate() {
    global $wpdb, $wideaccess_db_version;

    $table_name = $wpdb->prefix . 'wideaccess_settings';
    $charset_collate = $wpdb->get_charset_collate();

    // Create custom table
    $sql = "CREATE TABLE $table_name (
        id mediumint(9) NOT NULL AUTO_INCREMENT,
        setting_key varchar(191) NOT NULL,
        setting_value longtext NOT NULL,
        PRIMARY KEY  (id),
        UNIQUE KEY setting_key (setting_key)
    ) $charset_collate;";

    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    dbDelta($sql);

    // Insert default settings if not already present
    $defaults = [
        'wideaccess_icon' => 'accessibility-icon-1',
        'wideaccess_icon_size' => '45',
        'wideaccess_custom_size' => '45',
        'wideaccess_icon_color' => '#0048ff',
        'wideaccess_widget_language' => 'en',
        'wideaccess_desktop_position' => 'bottom-right',
        'wideaccess_tablet_position' => 'bottom-right',
        'wideaccess_mobile_position' => 'bottom-right',
        'wideaccess_desktop_vertical_offset' => '20',
        'wideaccess_desktop_horizontal_offset' => '20',
        'wideaccess_tablet_vertical_offset' => '20',
        'wideaccess_tablet_horizontal_offset' => '20',
        'wideaccess_mobile_vertical_offset' => '20',
        'wideaccess_mobile_horizontal_offset' => '20',
        'wideaccess_hide_desktop' => '0',
        'wideaccess_hide_tablet' => '0',
        'wideaccess_hide_mobile' => '0',
        'wideaccess_hide_logo' => '0',
        // Premium/Licensing (PRO enabled by default)
        'wideaccess_license_enabled' => '1', // Premium (enabled by default)
        'wideaccess_premium_status' => '1', // Premium (enabled by default)
        // Module defaults - all free modules enabled by default
        'module_text_size' => '1',
        'module_letter_spacing' => '1',
        'module_line_height' => '1',
        'module_readable_font' => '1',
        'module_text_magnifier' => '1', // Premium (enabled by default)
        'module_aligned_text' => '1',
        'module_text_to_speech' => '1', // Premium (enabled by default)
        'module_dyslexia_mode' => '1', // Premium (enabled by default)
        'module_high_contrast' => '1',
        'module_grayscale_mode' => '1', 
        'module_low_saturation' => '1', 
        'module_high_saturation' => '1',
        'module_hide_media' => '1', 
        'module_highlight_links' => '1',
        'module_focus_tunnel' => '1',
        'module_reading_line' => '1', // Premium (enabled by default)
        'module_big_cursor' => '1',
        'module_mute_sounds' => '1', // Premium (enabled by default)
        // Profiles (premium-only)
        'wideaccess_profiles_enabled' => '1', // Premium (enabled by default)
        // Statement defaults
        'wideaccess_show_statement' => '0',
        'wideaccess_statement_mode' => 'generated',
        'wideaccess_statement_language' => 'en',
        'wideaccess_company_name' => 'Example Company',
        'wideaccess_business_email' => 'contact@example.com',
        'wideaccess_company_website' => 'www.example.com',
        'wideaccess_statement_content' => '',
        'wideaccess_statement_link' => '',
        'wideaccess_statement_confirmed' => '0',
    ];

    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    foreach ($defaults as $key => $value) {
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table names cannot be placeholders
        $exists = $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM " . esc_sql($wideaccess_table_name) . " WHERE setting_key = %s", $key)); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        if (!$exists) {
            $wpdb->insert($wideaccess_table_name, [
                'setting_key'   => $key,
                'setting_value' => $value,
            ]);
            
            // Populate cache after DB insert
            $cache_key = 'wideaccess_setting_' . $key;
            wp_cache_set($cache_key, $value, 'wideaccess_settings', 3600);
        }
    }

    add_option('wideaccess_db_version', $wideaccess_db_version);
}
register_activation_hook(__FILE__, 'wideaccess_activate');

/**
 * Register the menu
 */
add_action('admin_menu', 'wideaccess_add_menu');
function wideaccess_add_menu() {
    add_menu_page(
        'WideAccess Widget',
        'WideAccess',
        'manage_options',
        'wideaccess-accessibility-widget',
        'wideaccess_plugin_welcome_page',
        'dashicons-universal-access-alt',
        99
    );
}

