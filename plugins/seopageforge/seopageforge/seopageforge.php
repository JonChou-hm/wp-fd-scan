<?php
/**
 * Plugin Name: SeoPageForge - AI-Powered SEO Content Automation
 * Plugin URI: https://seopageforge.com/wordpress-plugin
 * Description: Connect your WordPress site to SeoPageForge for automatic AI-powered article publishing.
 * Version: 1.1.3
 * Author: SeoPageForge
 * Author URI: https://seopageforge.com
 * License: GPL v2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: seopageforge
 * Domain Path: /languages
 * Requires at least: 5.6
 * Requires PHP: 7.4
 */

if (!defined('ABSPATH')) {
    exit;
}

/*
 * Another copy of this plugin is already loaded, typically an older version
 * installed from a self-hosted zip under a different folder name. Loading this
 * file as well would redeclare the class and cause a fatal error, so stay
 * inactive in this request and ask the administrator to deactivate the other
 * copy. This plugin never activates or deactivates other plugins itself.
 * Settings are stored in the database and are shared, so nothing is lost.
 */
if (class_exists('SeoPageForgeConnector', false)) {
    $seopageforge_other_file = (new ReflectionClass('SeoPageForgeConnector'))->getFileName();
    $seopageforge_other_basename = plugin_basename($seopageforge_other_file);

    $seopageforge_duplicate_notice = function () use ($seopageforge_other_basename) {
        if (!current_user_can('activate_plugins')) {
            return;
        }
        printf(
            '<div class="notice notice-warning"><p>%s</p></div>',
            esc_html(sprintf(
                /* translators: %s: plugin file path of the other copy, e.g. seopageforge-wp-plugin/seopageforge-seo.php */
                __('Another copy of SeoPageForge is active (%s), so this version is not running yet. Deactivate the other copy on the Plugins page to switch to this version. Your settings are kept.', 'seopageforge'),
                $seopageforge_other_basename
            ))
        );
    };
    add_action('admin_notices', $seopageforge_duplicate_notice);
    add_action('network_admin_notices', $seopageforge_duplicate_notice);

    unset($seopageforge_other_file, $seopageforge_duplicate_notice);
    return;
}

define('SEOPAGEFORGE_CONNECTOR_VERSION', '1.1.3');
define('SEOPAGEFORGE_CONNECTOR_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('SEOPAGEFORGE_CONNECTOR_PLUGIN_URL', plugin_dir_url(__FILE__));

// Declared conditionally so PHP does not bind the class at compile time,
// which would bypass the duplicate-copy guard above.
if (!class_exists('SeoPageForgeConnector', false)) :

class SeoPageForgeConnector {
    
    private $option_name = 'seopageforge_api_key';
    private $nonce_action = 'seopageforge_connector_nonce';
    
    public function __construct() {
        add_action('admin_menu', array($this, 'add_settings_page'));
        add_action('admin_init', array($this, 'register_settings'));
        add_action('admin_init', array($this, 'handle_regenerate_key'));
        add_action('admin_init', array($this, 'handle_save_author'));
        add_action('admin_init', array($this, 'handle_save_category'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('rest_api_init', array($this, 'register_rest_routes'));
        add_action('wp_head', array($this, 'output_meta_description'), 1);
        add_action('parse_request', array($this, 'serve_indexnow_key'), 0);

        register_activation_hook(__FILE__, array($this, 'activate'));
    }

    /**
     * Render <meta name="description"> on singular post/page views when no
     * supported SEO plugin is active. Yoast, Rank Math, and AIOSEO each
     * output their own tag, so we bail out to avoid duplicates.
     */
    public function output_meta_description() {
        if (!is_singular()) {
            return;
        }

        if (defined('WPSEO_VERSION') || defined('RANK_MATH_VERSION') || defined('AIOSEO_VERSION')) {
            return;
        }

        $post_id = get_queried_object_id();
        if (!$post_id) {
            return;
        }

        $description = '';
        foreach (array('_yoast_wpseo_metadesc', 'rank_math_description', '_aioseo_description') as $key) {
            $value = get_post_meta($post_id, $key, true);
            if (!empty($value)) {
                $description = $value;
                break;
            }
        }

        if ('' === $description) {
            return;
        }

        echo '<meta name="description" content="' . esc_attr($description) . '" />' . "\n";
    }
    
    /**
     * Enqueue admin CSS and JS on plugin settings page only
     */
    public function enqueue_admin_assets($hook) {
        if ('toplevel_page_seopageforge-seo' !== $hook) {
            return;
        }
        
        $css = '
            .seopageforge-wrap {
                max-width: 720px;
                margin: 0 auto;
                padding: 0 0 40px;
                font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, Oxygen-Sans, Ubuntu, Cantarell, "Helvetica Neue", sans-serif;
            }
            .seopageforge-wrap * {
                box-sizing: border-box;
            }

            /* Header */
            .seopageforge-header {
                background: linear-gradient(135deg, #A78BFA 0%, #8B5CF6 100%);
                border-radius: 16px;
                padding: 32px 36px;
                margin-bottom: 28px;
                display: flex;
                align-items: center;
                gap: 24px;
                box-shadow: 0 4px 24px rgba(167,139,250,.22);
            }
            .seopageforge-header img {
                width: 64px;
                height: 64px;
                border-radius: 14px;
                flex-shrink: 0;
            }
            .seopageforge-header-fallback {
                width: 64px;
                height: 64px;
                background: rgba(255,255,255,.15);
                border-radius: 14px;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .seopageforge-header-fallback span {
                color: #fff;
                font-size: 28px;
                font-weight: 700;
            }
            .seopageforge-header-text h1 {
                font-size: 22px;
                font-weight: 700;
                color: #fff;
                margin: 0 0 4px;
                padding: 0;
                letter-spacing: -0.3px;
            }
            .seopageforge-header-text p {
                color: rgba(255,255,255,.75);
                font-size: 14px;
                margin: 0;
            }
            .seopageforge-header-badge {
                margin-left: auto;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                padding: 6px 14px;
                background: rgba(255,255,255,.15);
                border: 1px solid rgba(255,255,255,.2);
                border-radius: 20px;
                color: #fff;
                font-size: 13px;
                font-weight: 500;
                flex-shrink: 0;
            }
            .seopageforge-header-badge-dot {
                width: 8px;
                height: 8px;
                background: #4ade80;
                border-radius: 50%;
                animation: seopageforge-pulse 2s ease-in-out infinite;
            }
            @keyframes seopageforge-pulse {
                0%, 100% { opacity: 1; }
                50% { opacity: .5; }
            }

            /* Cards */
            .seopageforge-card {
                background: #fff;
                border: 1px solid #e8e8ec;
                border-radius: 14px;
                padding: 24px 28px;
                margin-bottom: 16px;
                box-shadow: 0 1px 3px rgba(0,0,0,.04), 0 1px 2px rgba(0,0,0,.02);
                transition: box-shadow .15s ease;
            }
            .seopageforge-card:hover {
                box-shadow: 0 2px 8px rgba(0,0,0,.06), 0 1px 3px rgba(0,0,0,.04);
            }
            .seopageforge-card-header {
                font-size: 14px;
                font-weight: 600;
                color: #1a1a2e;
                margin: 0 0 16px;
                display: flex;
                align-items: center;
                gap: 10px;
            }
            .seopageforge-card-header .seopageforge-icon {
                width: 32px;
                height: 32px;
                background: #f5f3ff;
                border-radius: 8px;
                display: flex;
                align-items: center;
                justify-content: center;
                flex-shrink: 0;
            }
            .seopageforge-card-header .seopageforge-icon svg {
                width: 16px;
                height: 16px;
                color: #8B5CF6;
            }
            .seopageforge-card-desc {
                color: #6b7280;
                font-size: 13px;
                margin: 0 0 14px;
                line-height: 1.5;
            }

            /* Two-column grid */
            .seopageforge-grid {
                display: grid;
                grid-template-columns: 1fr 1fr;
                gap: 16px;
                margin-bottom: 16px;
            }
            .seopageforge-grid .seopageforge-card {
                margin-bottom: 0;
            }
            @media (max-width: 680px) {
                .seopageforge-grid {
                    grid-template-columns: 1fr;
                }
            }

            /* API key */
            .seopageforge-key-container {
                position: relative;
            }
            .seopageforge-key {
                width: 100%;
                background: #f8f7fa;
                border: 1px solid #e8e8ec;
                border-radius: 10px;
                padding: 14px 110px 14px 16px;
                font-family: "SF Mono", Monaco, "Cascadia Code", "Fira Code", monospace;
                font-size: 12.5px;
                color: #374151;
                word-break: break-all;
                line-height: 1.6;
            }
            .seopageforge-copy-btn {
                position: absolute;
                right: 8px;
                top: 50%;
                transform: translateY(-50%);
                background: #8B5CF6;
                color: #fff;
                border: none;
                border-radius: 8px;
                padding: 8px 16px;
                font-size: 13px;
                font-weight: 500;
                cursor: pointer;
                transition: all 0.2s ease;
                display: inline-flex;
                align-items: center;
                gap: 6px;
                box-shadow: 0 1px 3px rgba(139,92,246,.3);
            }
            .seopageforge-copy-btn:hover {
                background: #7C3AED;
                box-shadow: 0 2px 6px rgba(139,92,246,.4);
            }
            .seopageforge-copy-btn:active {
                transform: translateY(-50%) scale(.97);
            }
            .seopageforge-copy-btn.copied {
                background: #059669;
                box-shadow: 0 1px 3px rgba(5,150,105,.3);
            }

            /* Steps */
            .seopageforge-steps {
                list-style: none;
                padding: 0;
                margin: 0;
            }
            .seopageforge-steps li {
                display: flex;
                align-items: flex-start;
                gap: 14px;
                padding: 12px 0;
                color: #4b5563;
                font-size: 14px;
                line-height: 1.5;
                border-bottom: 1px solid #f3f4f6;
            }
            .seopageforge-steps li:last-child {
                border-bottom: none;
                padding-bottom: 0;
            }
            .seopageforge-step-num {
                width: 24px;
                height: 24px;
                background: linear-gradient(135deg, #8B5CF6, #7C3AED);
                color: #fff;
                border-radius: 50%;
                display: flex;
                align-items: center;
                justify-content: center;
                font-size: 12px;
                font-weight: 600;
                flex-shrink: 0;
                margin-top: 1px;
            }
            .seopageforge-steps strong {
                color: #1a1a2e;
            }

            /* Form controls */
            .seopageforge-select {
                flex: 1;
                padding: 10px 14px;
                border: 1px solid #e8e8ec;
                border-radius: 10px;
                font-size: 14px;
                background: #fff;
                color: #374151;
                transition: border-color .15s ease, box-shadow .15s ease;
                appearance: none;
                background-image: url("data:image/svg+xml,%3Csvg xmlns=\'http://www.w3.org/2000/svg\' width=\'12\' height=\'12\' fill=\'%236b7280\' viewBox=\'0 0 16 16\'%3E%3Cpath d=\'M8 11L3 6h10l-5 5z\'/%3E%3C/svg%3E");
                background-repeat: no-repeat;
                background-position: right 12px center;
                padding-right: 34px;
            }
            .seopageforge-select:focus {
                outline: none;
                border-color: #8B5CF6;
                box-shadow: 0 0 0 3px rgba(139,92,246,.1);
            }
            .seopageforge-save-btn {
                background: #8B5CF6;
                color: #fff;
                border: none;
                border-radius: 10px;
                padding: 10px 20px;
                font-size: 13px;
                font-weight: 500;
                cursor: pointer;
                white-space: nowrap;
                transition: all .2s ease;
                box-shadow: 0 1px 3px rgba(139,92,246,.3);
            }
            .seopageforge-save-btn:hover {
                background: #7C3AED;
                box-shadow: 0 2px 6px rgba(139,92,246,.4);
            }
            .seopageforge-save-btn:active {
                transform: scale(.97);
            }

            /* Bottom row */
            .seopageforge-bottom-row {
                display: flex;
                gap: 16px;
                align-items: stretch;
                margin-bottom: 16px;
            }
            .seopageforge-bottom-row .seopageforge-card {
                margin-bottom: 0;
                flex: 1;
            }
            @media (max-width: 680px) {
                .seopageforge-bottom-row {
                    flex-direction: column;
                }
            }

            /* Regen form (inside API key card) */
            .seopageforge-regen-form {
                display: flex;
                align-items: center;
                gap: 12px;
                margin: 14px 0 0;
                flex-wrap: wrap;
            }
            .seopageforge-regen-hint {
                color: #6b7280;
                font-size: 13px;
            }

            /* Regen button */
            .seopageforge-regen-btn {
                background: #fff;
                border: 1px solid #fecaca;
                color: #dc2626;
                border-radius: 10px;
                padding: 10px 18px;
                font-size: 13px;
                font-weight: 500;
                cursor: pointer;
                transition: all 0.2s ease;
                display: inline-flex;
                align-items: center;
                gap: 6px;
            }
            .seopageforge-regen-btn:hover {
                background: #fef2f2;
                border-color: #f87171;
            }
            .seopageforge-regen-btn:active {
                transform: scale(.97);
            }
            .seopageforge-regen-btn svg {
                width: 14px;
                height: 14px;
            }

            /* Footer */
            .seopageforge-footer {
                text-align: center;
                padding: 20px 16px;
                color: #9ca3af;
                font-size: 13px;
            }
            .seopageforge-footer a {
                color: #8B5CF6;
                text-decoration: none;
                font-weight: 500;
            }
            .seopageforge-footer a:hover {
                text-decoration: underline;
            }
            .seopageforge-footer .seopageforge-version {
                display: inline-block;
                margin-left: 8px;
                padding: 2px 8px;
                background: #f5f3ff;
                border-radius: 4px;
                font-size: 11px;
                color: #8B5CF6;
            }
        ';
        
        wp_register_style('seopageforge-admin', false, array(), SEOPAGEFORGE_CONNECTOR_VERSION);
        wp_enqueue_style('seopageforge-admin');
        wp_add_inline_style('seopageforge-admin', $css);
        
        wp_register_script('seopageforge-admin', false, array(), SEOPAGEFORGE_CONNECTOR_VERSION, true);
        wp_enqueue_script('seopageforge-admin');
        
        $js = '
            function seopageforgeCopyKey() {
                var keyEl = document.getElementById("seopageforge-api-key");
                var btn = document.getElementById("seopageforge-copy-btn");
                if (!keyEl || !btn) return;
                
                var key = keyEl.innerText.trim();
                var copiedText = btn.getAttribute("data-copied-text");
                var copyText = btn.getAttribute("data-copy-text");
                
                if (navigator.clipboard && navigator.clipboard.writeText) {
                    navigator.clipboard.writeText(key).then(function() {
                        btn.classList.add("copied");
                        btn.innerText = copiedText;
                        setTimeout(function() {
                            btn.classList.remove("copied");
                            btn.innerText = copyText;
                        }, 2000);
                    });
                } else {
                    var textArea = document.createElement("textarea");
                    textArea.value = key;
                    textArea.style.position = "fixed";
                    textArea.style.left = "-9999px";
                    document.body.appendChild(textArea);
                    textArea.select();
                    try {
                        document.execCommand("copy");
                        btn.classList.add("copied");
                        btn.innerText = copiedText;
                        setTimeout(function() {
                            btn.classList.remove("copied");
                            btn.innerText = copyText;
                        }, 2000);
                    } catch (e) {}
                    document.body.removeChild(textArea);
                }
            }
        ';
        
        wp_add_inline_script('seopageforge-admin', $js);
    }
    
    /**
     * Plugin activation - generate API key
     */
    public function activate() {
        if (!get_option($this->option_name)) {
            $api_key = $this->generate_api_key();
            update_option($this->option_name, $api_key);
        }
    }
    
    /**
     * Generate a secure API key
     */
    private function generate_api_key() {
        return 'seopageforge_' . bin2hex(random_bytes(32));
    }
    
    /**
     * Add top-level admin menu page
     */
    public function add_settings_page() {
        add_menu_page(
            __('SeoPageForge', 'seopageforge'),
            __('SeoPageForge', 'seopageforge'),
            'manage_options',
            'seopageforge-seo',
            array($this, 'render_settings_page'),
            'dashicons-chart-line',
            58
        );
    }
    
    /**
     * Register settings
     */
    public function register_settings() {
        register_setting('seopageforge_settings', $this->option_name, array(
            'type' => 'string',
            'sanitize_callback' => 'sanitize_text_field',
            'default' => '',
        ));
    }
    
    /**
     * Handle API key regeneration securely
     */
    public function handle_regenerate_key() {
        if (!isset($_POST['seopageforge_regenerate'])) {
            return;
        }
        
        if (!isset($_POST['seopageforge_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['seopageforge_nonce'])), $this->nonce_action)) {
            add_settings_error('seopageforge_messages', 'seopageforge_error', __('Security check failed.', 'seopageforge'), 'error');
            return;
        }
        
        if (!current_user_can('manage_options')) {
            add_settings_error('seopageforge_messages', 'seopageforge_error', __('You do not have permission to do this.', 'seopageforge'), 'error');
            return;
        }
        
        $new_key = $this->generate_api_key();
        update_option($this->option_name, $new_key);
        
        add_settings_error('seopageforge_messages', 'seopageforge_success', __('API key regenerated successfully.', 'seopageforge'), 'success');
    }
    
    /**
     * Handle post author save
     */
    public function handle_save_author() {
        if (!isset($_POST['seopageforge_save_author'])) {
            return;
        }
        
        if (!isset($_POST['seopageforge_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['seopageforge_nonce'])), $this->nonce_action)) {
            add_settings_error('seopageforge_messages', 'seopageforge_error', __('Security check failed.', 'seopageforge'), 'error');
            return;
        }
        
        if (!current_user_can('manage_options')) {
            add_settings_error('seopageforge_messages', 'seopageforge_error', __('You do not have permission to do this.', 'seopageforge'), 'error');
            return;
        }
        
        $author_id = isset($_POST['seopageforge_post_author']) ? absint($_POST['seopageforge_post_author']) : 0;
        update_option('seopageforge_post_author', $author_id);
        
        add_settings_error('seopageforge_messages', 'seopageforge_success', __('Post author updated.', 'seopageforge'), 'success');
    }
    
    /**
     * Handle post category save
     */
    public function handle_save_category() {
        if (!isset($_POST['seopageforge_save_category'])) {
            return;
        }
        
        if (!isset($_POST['seopageforge_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['seopageforge_nonce'])), $this->nonce_action)) {
            add_settings_error('seopageforge_messages', 'seopageforge_error', __('Security check failed.', 'seopageforge'), 'error');
            return;
        }
        
        if (!current_user_can('manage_options')) {
            add_settings_error('seopageforge_messages', 'seopageforge_error', __('You do not have permission to do this.', 'seopageforge'), 'error');
            return;
        }
        
        $category_id = isset($_POST['seopageforge_post_category']) ? absint($_POST['seopageforge_post_category']) : 0;
        update_option('seopageforge_post_category', $category_id);
        
        add_settings_error('seopageforge_messages', 'seopageforge_success', __('Post category updated.', 'seopageforge'), 'success');
    }
    
    /**
     * Render settings page
     */
    public function render_settings_page() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'seopageforge'));
        }
        
        $api_key = get_option($this->option_name);
        
        if (!$api_key) {
            $api_key = $this->generate_api_key();
            update_option($this->option_name, $api_key);
        }
        
        settings_errors('seopageforge_messages');
        
        ?>
        <div class="wrap">
            <div class="seopageforge-wrap">

                <!-- Header -->
                <div class="seopageforge-header">
                    <?php
                    $mascot_url = SEOPAGEFORGE_CONNECTOR_PLUGIN_URL . 'assets/seopageforge-logo.png';
                    if (file_exists(SEOPAGEFORGE_CONNECTOR_PLUGIN_DIR . 'assets/seopageforge-logo.png')):
                    ?>
                        <img src="<?php echo esc_url($mascot_url); ?>" alt="SeoPageForge">
                    <?php else: ?>
                        <div class="seopageforge-header-fallback">
                            <span>S</span>
                        </div>
                    <?php endif; ?>
                    <div class="seopageforge-header-text">
                        <h1><?php esc_html_e('SeoPageForge', 'seopageforge'); ?></h1>
                        <p><?php esc_html_e('AI-powered SEO content automation', 'seopageforge'); ?></p>
                    </div>
                    <span class="seopageforge-header-badge">
                        <span class="seopageforge-header-badge-dot"></span>
                        <?php esc_html_e('Ready', 'seopageforge'); ?>
                    </span>
                </div>

                <!-- Quick Setup -->
                <div class="seopageforge-card">
                    <div class="seopageforge-card-header">
                        <span class="seopageforge-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 6.75h12M8.25 12h12m-12 5.25h12M3.75 6.75h.007v.008H3.75V6.75zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zM3.75 12h.007v.008H3.75V12zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0zm-.375 5.25h.007v.008H3.75v-.008zm.375 0a.375.375 0 11-.75 0 .375.375 0 01.75 0z" />
                            </svg>
                        </span>
                        <?php esc_html_e('Quick Setup', 'seopageforge'); ?>
                    </div>
                    <ol class="seopageforge-steps">
                        <li>
                            <span class="seopageforge-step-num">1</span>
                            <span><?php esc_html_e('Copy your API key below', 'seopageforge'); ?></span>
                        </li>
                        <li>
                            <span class="seopageforge-step-num">2</span>
                            <?php /* translators: %s: SeoPageForge domain */ ?>
                            <span><?php printf(esc_html__('In %s, add a website', 'seopageforge'), '<strong>seopageforge.com</strong>'); ?></span>
                        </li>
                        <li>
                            <span class="seopageforge-step-num">3</span>
                            <?php /* translators: 1: Integrations page, 2: Connect button, 3: WordPress integration */ ?>
                            <span><?php printf(esc_html__('On the %1$s page, click %2$s on the %3$s integration', 'seopageforge'), '<strong>Integrations</strong>', '<strong>Connect</strong>', '<strong>WordPress</strong>'); ?></span>
                        </li>
                        <li>
                            <span class="seopageforge-step-num">4</span>
                            <span><?php esc_html_e('Enter your site details and paste the API key', 'seopageforge'); ?></span>
                        </li>
                    </ol>
                </div>

                <!-- API Key -->
                <div class="seopageforge-card">
                    <div class="seopageforge-card-header">
                        <span class="seopageforge-icon">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 5.25a3 3 0 013 3m3 0a6 6 0 01-7.029 5.912c-.563-.097-1.159.026-1.563.43L10.5 17.25H8.25v2.25H6v2.25H2.25v-2.818c0-.597.237-1.17.659-1.591l6.499-6.499c.404-.404.527-1 .43-1.563A6 6 0 1121.75 8.25z" />
                            </svg>
                        </span>
                        <?php esc_html_e('API Key', 'seopageforge'); ?>
                    </div>
                    <div class="seopageforge-key-container">
                        <div class="seopageforge-key" id="seopageforge-api-key"><?php echo esc_html($api_key); ?></div>
                        <button type="button" class="seopageforge-copy-btn" id="seopageforge-copy-btn" onclick="seopageforgeCopyKey()" data-copy-text="<?php echo esc_attr__('Copy', 'seopageforge'); ?>" data-copied-text="<?php echo esc_attr__('Copied!', 'seopageforge'); ?>">
                            <?php esc_html_e('Copy', 'seopageforge'); ?>
                        </button>
                    </div>
                    <form method="post" action="" class="seopageforge-regen-form">
                        <?php wp_nonce_field($this->nonce_action, 'seopageforge_nonce'); ?>
                        <button type="submit" name="seopageforge_regenerate" class="seopageforge-regen-btn" onclick="return confirm('<?php echo esc_js(__('This will invalidate your current key. Continue?', 'seopageforge')); ?>');">
                            <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M16.023 9.348h4.992v-.001M2.985 19.644v-4.992m0 0h4.992m-4.993 0l3.181 3.183a8.25 8.25 0 0013.803-3.7M4.031 9.865a8.25 8.25 0 0113.803-3.7l3.181 3.182m0-4.991v4.99" />
                            </svg>
                            <?php esc_html_e('Regenerate Key', 'seopageforge'); ?>
                        </button>
                        <span class="seopageforge-regen-hint"><?php esc_html_e('Generate a new key if the current one has been compromised.', 'seopageforge'); ?></span>
                    </form>
                </div>

                <!-- Post Author & Category (two-column) -->
                <div class="seopageforge-grid">
                    <div class="seopageforge-card">
                        <div class="seopageforge-card-header">
                            <span class="seopageforge-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 11-7.5 0 3.75 3.75 0 017.5 0zM4.501 20.118a7.5 7.5 0 0114.998 0A17.933 17.933 0 0112 21.75c-2.676 0-5.216-.584-7.499-1.632z" />
                                </svg>
                            </span>
                            <?php esc_html_e('Post Author', 'seopageforge'); ?>
                        </div>
                        <p class="seopageforge-card-desc"><?php esc_html_e('Author for published articles.', 'seopageforge'); ?></p>
                        <form method="post" action="">
                            <?php wp_nonce_field($this->nonce_action, 'seopageforge_nonce'); ?>
                            <?php
                            $saved_author = get_option('seopageforge_post_author', 0);
                            $users = get_users(array(
                                'capability' => array('edit_posts'),
                                'orderby' => 'display_name',
                                'order' => 'ASC',
                            ));
                            ?>
                            <div style="display:flex;gap:8px;align-items:center;">
                                <select name="seopageforge_post_author" class="seopageforge-select">
                                    <option value="0"><?php esc_html_e('Default (site admin)', 'seopageforge'); ?></option>
                                    <?php foreach ($users as $user) : ?>
                                        <option value="<?php echo esc_attr($user->ID); ?>" <?php selected($saved_author, $user->ID); ?>>
                                            <?php echo esc_html($user->display_name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" name="seopageforge_save_author" class="seopageforge-save-btn">
                                    <?php esc_html_e('Save', 'seopageforge'); ?>
                                </button>
                            </div>
                        </form>
                    </div>

                    <div class="seopageforge-card">
                        <div class="seopageforge-card-header">
                            <span class="seopageforge-icon">
                                <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="2" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M9.568 3H5.25A2.25 2.25 0 003 5.25v4.318c0 .597.237 1.17.659 1.591l9.581 9.581c.699.699 1.78.872 2.607.33a18.095 18.095 0 005.223-5.223c.542-.827.369-1.908-.33-2.607L11.16 3.66A2.25 2.25 0 009.568 3z" />
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 6h.008v.008H6V6z" />
                                </svg>
                            </span>
                            <?php esc_html_e('Post Category', 'seopageforge'); ?>
                        </div>
                        <p class="seopageforge-card-desc"><?php esc_html_e('Default category for articles.', 'seopageforge'); ?></p>
                        <form method="post" action="">
                            <?php wp_nonce_field($this->nonce_action, 'seopageforge_nonce'); ?>
                            <?php
                            $saved_category = get_option('seopageforge_post_category', 0);
                            $categories = get_categories(array(
                                'hide_empty' => false,
                                'orderby' => 'name',
                                'order' => 'ASC',
                            ));
                            ?>
                            <div style="display:flex;gap:8px;align-items:center;">
                                <select name="seopageforge_post_category" class="seopageforge-select">
                                    <option value="0"><?php esc_html_e('Default (Uncategorized)', 'seopageforge'); ?></option>
                                    <?php foreach ($categories as $cat) : ?>
                                        <option value="<?php echo esc_attr($cat->term_id); ?>" <?php selected($saved_category, $cat->term_id); ?>>
                                            <?php echo esc_html($cat->name); ?>
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                                <button type="submit" name="seopageforge_save_category" class="seopageforge-save-btn">
                                    <?php esc_html_e('Save', 'seopageforge'); ?>
                                </button>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="seopageforge-footer">
                    <a href="https://seopageforge.com" target="_blank" rel="noopener">seopageforge.com</a>
                    <span class="seopageforge-version">v<?php echo esc_html(SEOPAGEFORGE_CONNECTOR_VERSION); ?></span>
                </div>
            </div>
        </div>
        <?php
    }
    
    /**
     * Register REST API routes
     */
    public function register_rest_routes() {
        register_rest_route('seopageforge/v1', '/publish', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_publish'),
            'permission_callback' => array($this, 'verify_api_key'),
        ));
        
        register_rest_route('seopageforge/v1', '/verify', array(
            'methods' => 'GET',
            'callback' => array($this, 'handle_verify'),
            'permission_callback' => array($this, 'verify_api_key'),
        ));

        register_rest_route('seopageforge/v1', '/version', array(
            'methods' => 'GET',
            'callback' => array($this, 'handle_version'),
            'permission_callback' => array($this, 'verify_api_key'),
        ));

        register_rest_route('seopageforge/v1', '/repair-links', array(
            'methods' => 'POST',
            'callback' => array($this, 'handle_repair_links'),
            'permission_callback' => array($this, 'verify_api_key'),
        ));
        
        register_rest_route('seopageforge/v1', '/setup-indexnow', array(
            'methods' => 'POST',
            'callback' => array($this, 'setup_indexnow'),
            'permission_callback' => array($this, 'verify_api_key'),
        ));
        
        register_rest_route('seopageforge/v1', '/indexnow-status', array(
            'methods' => 'GET',
            'callback' => array($this, 'get_indexnow_status'),
            'permission_callback' => array($this, 'verify_api_key'),
        ));
    }
    
    /**
     * Verify API key from request - timing-safe comparison
     */
    public function verify_api_key($request) {
        $auth_header = $request->get_header('X-SeoPageForge-Key');
        
        if (!$auth_header) {
            $auth_header = $request->get_header('Authorization');
            if ($auth_header && strpos($auth_header, 'Bearer ') === 0) {
                $auth_header = substr($auth_header, 7);
            }
        }
        
        if (!$auth_header) {
            return false;
        }
        
        $stored_key = get_option($this->option_name);
        
        if (!$stored_key) {
            return false;
        }
        
        return hash_equals($stored_key, $auth_header);
    }
    
    /**
     * Handle verify endpoint
     */
    public function handle_verify($request) {
        return new WP_REST_Response(array(
            'success' => true,
            'site_name' => get_bloginfo('name'),
            'site_url' => get_site_url(),
            'version' => SEOPAGEFORGE_CONNECTOR_VERSION,
            'permalink_structure' => (string) get_option('permalink_structure', ''),
            'permalink_settings_url' => admin_url('options-permalink.php'),
            'capabilities' => array('link_repair'),
        ), 200);
    }

    /**
     * Return the connector version and machine-readable capabilities.
     */
    public function handle_version($request) {
        return new WP_REST_Response(array(
            'plugin' => 'seopageforge',
            'version' => SEOPAGEFORGE_CONNECTOR_VERSION,
            'api_version' => 'v1',
            'capabilities' => array('link_repair'),
        ), 200);
    }

    /**
     * Preview or apply WordPress permalink repairs requested by SeoPageForge.
     *
     * The endpoint never changes permalink settings. It resolves the current
     * permalink for each SeoPageForge article and, on apply, updates only exact
     * anchor href targets in the latest live post content.
     */
    public function handle_repair_links($request) {
        $params = $request->get_json_params();
        if (!is_array($params)) {
            return new WP_Error(
                'invalid_request',
                __('A JSON request body is required.', 'seopageforge'),
                array('status' => 400)
            );
        }

        $mode = isset($params['mode']) ? sanitize_text_field($params['mode']) : '';
        if (!in_array($mode, array('preview', 'apply'), true)) {
            return new WP_Error(
                'invalid_mode',
                __('Mode must be either preview or apply.', 'seopageforge'),
                array('status' => 400)
            );
        }

        if (!isset($params['articles']) || !is_array($params['articles'])) {
            return new WP_Error(
                'invalid_articles',
                __('Articles must be provided as an array.', 'seopageforge'),
                array('status' => 400)
            );
        }

        $scan = $this->inspect_repair_articles($params['articles']);

        if ('preview' === $mode) {
            $counted = $this->add_repair_reference_counts($scan['changes']);
            $scan['changes'] = $counted['changes'];

            return new WP_REST_Response(array(
                'success' => true,
                'mode' => 'preview',
                'revision' => $scan['revision'],
                'permalink_structure' => (string) get_option('permalink_structure', ''),
                'permalink_settings_url' => admin_url('options-permalink.php'),
                'changes' => $scan['changes'],
                'unchanged' => $scan['unchanged'],
                'issues' => $scan['issues'],
                'summary' => array(
                    'articles_received' => count($params['articles']),
                    'changed' => count($scan['changes']),
                    'unchanged' => count($scan['unchanged']),
                    'issues' => count($scan['issues']),
                    'affected_posts' => $counted['affected_posts'],
                    'affected_references' => $counted['affected_references'],
                ),
            ), 200);
        }

        $provided_revision = isset($params['revision']) && is_string($params['revision'])
            ? trim($params['revision'])
            : '';
        if ('' === $provided_revision) {
            return new WP_Error(
                'missing_revision',
                __('A preview revision is required before applying repairs.', 'seopageforge'),
                array('status' => 400)
            );
        }

        if (!hash_equals($scan['revision'], $provided_revision)) {
            return new WP_Error(
                'stale_revision',
                __('WordPress URL state changed after the preview. Scan again before repairing links.', 'seopageforge'),
                array('status' => 409)
            );
        }

        if (!isset($params['selected_article_ids']) || !is_array($params['selected_article_ids'])) {
            return new WP_Error(
                'invalid_selection',
                __('Selected article IDs must be provided as an array.', 'seopageforge'),
                array('status' => 400)
            );
        }

        $changes_by_article = array();
        foreach ($scan['changes'] as $change) {
            $changes_by_article[$change['article_id']] = $change;
        }

        $selected = array();
        foreach ($params['selected_article_ids'] as $article_id) {
            if (!is_scalar($article_id)) {
                return new WP_Error(
                    'invalid_selection',
                    __('Every selected article ID must be a string.', 'seopageforge'),
                    array('status' => 400)
                );
            }

            $article_id = sanitize_text_field((string) $article_id);
            if ('' === $article_id || !isset($changes_by_article[$article_id])) {
                return new WP_Error(
                    'invalid_selection',
                    __('The selection contains an article that is not repairable in this revision.', 'seopageforge'),
                    array('status' => 400)
                );
            }

            $selected[$article_id] = $changes_by_article[$article_id];
        }

        $counted = $this->add_repair_reference_counts(array_values($selected));
        $selected_changes = $counted['changes'];
        $mappings = array();
        foreach ($selected_changes as $change) {
            $mappings[$change['recorded_url']] = $change['current_url'];
        }

        $posts_updated = 0;
        $references_updated = 0;
        $failures = array();

        if (!empty($mappings)) {
            foreach ($this->get_managed_published_posts() as $post) {
                $rewritten = $this->rewrite_anchor_hrefs($post->post_content, $mappings, true);
                if (!$rewritten['changed']) {
                    continue;
                }

                $result = $this->update_post_content_preserving_html($post->ID, $rewritten['content']);
                if (is_wp_error($result)) {
                    $failures[] = array(
                        'post_id' => (int) $post->ID,
                        'code' => 'update_failed',
                        'message' => $result->get_error_message(),
                    );
                    continue;
                }

                $posts_updated++;
                $references_updated += array_sum($rewritten['counts']);
            }
        }

        $success = empty($failures);
        return new WP_REST_Response(array(
            'success' => $success,
            'mode' => 'apply',
            'revision' => $scan['revision'],
            'applied' => $selected_changes,
            'failures' => $failures,
            'summary' => array(
                'selected_mappings' => count($selected_changes),
                'wordpress_posts_updated' => $posts_updated,
                'wordpress_references_updated' => $references_updated,
                'wordpress_posts_failed' => count($failures),
            ),
        ), $success ? 200 : 207);
    }

    /**
     * Resolve requested SeoPageForge articles to their current WordPress URLs.
     */
    private function inspect_repair_articles($articles) {
        $prepared = array();
        $article_id_counts = array();

        foreach ($articles as $article) {
            $row = array(
                'article_id' => '',
                'post_id' => 0,
                'recorded_url' => '',
                'validation_code' => '',
                'validation_message' => '',
            );

            if (!is_array($article)) {
                $row['validation_code'] = 'invalid_article';
                $row['validation_message'] = __('Each article must be an object.', 'seopageforge');
                $prepared[] = $row;
                continue;
            }

            if (isset($article['article_id']) && is_scalar($article['article_id'])) {
                $row['article_id'] = sanitize_text_field((string) $article['article_id']);
            }
            if ('' === $row['article_id']) {
                $row['validation_code'] = 'missing_article_id';
                $row['validation_message'] = __('Article ID is required.', 'seopageforge');
            } else {
                if (!isset($article_id_counts[$row['article_id']])) {
                    $article_id_counts[$row['article_id']] = 0;
                }
                $article_id_counts[$row['article_id']]++;
            }

            if (isset($article['post_id']) && null !== $article['post_id'] && '' !== $article['post_id']) {
                $post_id = filter_var($article['post_id'], FILTER_VALIDATE_INT, array(
                    'options' => array('min_range' => 1),
                ));
                if (false === $post_id) {
                    if ('' === $row['validation_code']) {
                        $row['validation_code'] = 'invalid_post_id';
                        $row['validation_message'] = __('Post ID must be a positive integer.', 'seopageforge');
                    }
                } else {
                    $row['post_id'] = (int) $post_id;
                }
            }

            if (isset($article['recorded_url']) && is_scalar($article['recorded_url'])) {
                $row['recorded_url'] = trim((string) $article['recorded_url']);
            }
            $validated_url = $this->validate_repair_url($row['recorded_url']);
            if (is_wp_error($validated_url)) {
                if ('' === $row['validation_code']) {
                    $row['validation_code'] = $validated_url->get_error_code();
                    $row['validation_message'] = $validated_url->get_error_message();
                }
                $row['recorded_url'] = sanitize_text_field($row['recorded_url']);
            } else {
                $row['recorded_url'] = $validated_url;
            }

            $prepared[] = $row;
        }

        $resolved_rows = array();
        $issues = array();

        foreach ($prepared as $row) {
            if ('' !== $row['validation_code']) {
                $issues[] = $this->make_repair_issue(
                    $row,
                    $row['validation_code'],
                    $row['validation_message'],
                    $row['post_id']
                );
                continue;
            }

            if ($article_id_counts[$row['article_id']] > 1) {
                $issues[] = $this->make_repair_issue(
                    $row,
                    'duplicate_article_id',
                    __('The request contains the same article ID more than once.', 'seopageforge'),
                    $row['post_id']
                );
                continue;
            }

            $resolved = $this->resolve_repair_post($row['article_id'], $row['post_id']);
            if (isset($resolved['code'])) {
                $issues[] = $this->make_repair_issue(
                    $row,
                    $resolved['code'],
                    $resolved['message'],
                    isset($resolved['post_id']) ? $resolved['post_id'] : $row['post_id']
                );
                continue;
            }

            $post = $resolved['post'];
            $current_url = esc_url_raw(get_permalink($post->ID));
            if ('' === $current_url) {
                $issues[] = $this->make_repair_issue(
                    $row,
                    'permalink_unavailable',
                    __('WordPress could not determine the current permalink for this post.', 'seopageforge'),
                    $post->ID
                );
                continue;
            }

            $title = html_entity_decode(
                wp_strip_all_tags(get_the_title($post)),
                ENT_QUOTES | ENT_HTML5,
                get_bloginfo('charset') ? get_bloginfo('charset') : 'UTF-8'
            );
            $resolved_rows[] = array(
                'article_id' => $row['article_id'],
                'post_id' => (int) $post->ID,
                'title' => $title,
                'recorded_url' => $row['recorded_url'],
                'current_url' => $current_url,
                'changed' => $row['recorded_url'] !== $current_url,
            );
        }

        // A recorded URL must identify exactly one article. Otherwise an href
        // replacement would be ambiguous even if two destinations happen to
        // be the same today.
        $recorded_url_counts = array();
        foreach ($resolved_rows as $resolved) {
            if (!isset($recorded_url_counts[$resolved['recorded_url']])) {
                $recorded_url_counts[$resolved['recorded_url']] = 0;
            }
            $recorded_url_counts[$resolved['recorded_url']]++;
        }

        $changes = array();
        $unchanged = array();
        foreach ($resolved_rows as $resolved) {
            if ($recorded_url_counts[$resolved['recorded_url']] > 1) {
                $issues[] = array(
                    'article_id' => $resolved['article_id'],
                    'post_id' => $resolved['post_id'],
                    'recorded_url' => $resolved['recorded_url'],
                    'code' => 'duplicate_recorded_url',
                    'message' => __('More than one article has this recorded URL, so it cannot be replaced safely.', 'seopageforge'),
                );
                continue;
            }

            unset($resolved['changed']);
            if ($resolved['recorded_url'] !== $resolved['current_url']) {
                $changes[] = $resolved;
            } else {
                $unchanged[] = $resolved;
            }
        }

        $revision_items = array();
        foreach ($changes as $change) {
            $revision_items[] = array(
                'state' => 'changed',
                'article_id' => $change['article_id'],
                'post_id' => $change['post_id'],
                'recorded_url' => $change['recorded_url'],
                'current_url' => $change['current_url'],
            );
        }
        foreach ($unchanged as $item) {
            $revision_items[] = array(
                'state' => 'unchanged',
                'article_id' => $item['article_id'],
                'post_id' => $item['post_id'],
                'recorded_url' => $item['recorded_url'],
                'current_url' => $item['current_url'],
            );
        }
        foreach ($issues as $issue) {
            $revision_items[] = array(
                'state' => 'issue',
                'article_id' => $issue['article_id'],
                'post_id' => $issue['post_id'],
                'recorded_url' => $issue['recorded_url'],
                'code' => $issue['code'],
            );
        }
        usort($revision_items, array($this, 'compare_revision_items'));

        $revision_payload = array(
            'site_url' => get_site_url(),
            'permalink_structure' => (string) get_option('permalink_structure', ''),
            'items' => $revision_items,
        );

        return array(
            'revision' => hash('sha256', wp_json_encode($revision_payload, JSON_UNESCAPED_SLASHES)),
            'changes' => $changes,
            'unchanged' => $unchanged,
            'issues' => $issues,
        );
    }

    /**
     * Validate a recorded article URL without applying SSRF-oriented checks.
     * Local and private hosts are valid WordPress sites in development.
     */
    private function validate_repair_url($url) {
        if ('' === $url) {
            return new WP_Error(
                'missing_recorded_url',
                __('Recorded URL is required.', 'seopageforge')
            );
        }

        $url = esc_url_raw($url);
        $parts = wp_parse_url($url);
        if (
            '' === $url ||
            false === $parts ||
            empty($parts['scheme']) ||
            !in_array(strtolower($parts['scheme']), array('http', 'https'), true) ||
            empty($parts['host']) ||
            isset($parts['fragment'])
        ) {
            return new WP_Error(
                'invalid_recorded_url',
                __('Recorded URL must be an absolute HTTP URL without a fragment.', 'seopageforge')
            );
        }

        return $url;
    }

    /**
     * Find the published standard post belonging to a SeoPageForge article.
     */
    private function resolve_repair_post($article_id, $stored_post_id) {
        $matching_ids = get_posts(array(
            'post_type' => 'any',
            'post_status' => 'any',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'orderby' => 'ID',
            'order' => 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Lookup by our own article ID meta; runs only on an authenticated repair request.
            'meta_key' => '_seopageforge_article_id',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value -- See above.
            'meta_value' => $article_id,
            'no_found_rows' => true,
        ));

        if (count($matching_ids) > 1) {
            return array(
                'code' => 'duplicate_article_identity',
                'message' => __('Multiple WordPress posts claim this SeoPageForge article ID.', 'seopageforge'),
                'post_id' => null,
            );
        }

        if (1 === count($matching_ids)) {
            $post = get_post($matching_ids[0]);
            return $this->validate_repair_post($post, $article_id, false);
        }

        if (!$stored_post_id) {
            return array(
                'code' => 'post_not_found',
                'message' => __('No matching WordPress post was found.', 'seopageforge'),
                'post_id' => null,
            );
        }

        $post = get_post($stored_post_id);
        if (!$post) {
            return array(
                'code' => 'post_not_found',
                'message' => __('The recorded WordPress post no longer exists.', 'seopageforge'),
                'post_id' => $stored_post_id,
            );
        }

        return $this->validate_repair_post($post, $article_id, true);
    }

    /**
     * Validate type, publication state, and ownership of a repair candidate.
     */
    private function validate_repair_post($post, $article_id, $legacy_fallback) {
        if (!$post) {
            return array(
                'code' => 'post_not_found',
                'message' => __('The WordPress post no longer exists.', 'seopageforge'),
                'post_id' => null,
            );
        }

        if ('post' !== $post->post_type) {
            return array(
                'code' => 'not_standard_post',
                'message' => __('Only standard WordPress posts can be repaired.', 'seopageforge'),
                'post_id' => (int) $post->ID,
            );
        }

        if ('publish' !== $post->post_status) {
            return array(
                'code' => 'not_published',
                'message' => __('Only published WordPress posts can be repaired.', 'seopageforge'),
                'post_id' => (int) $post->ID,
            );
        }

        $post_article_id = (string) get_post_meta($post->ID, '_seopageforge_article_id', true);
        if ('' !== $post_article_id && $post_article_id !== $article_id) {
            return array(
                'code' => 'identity_mismatch',
                'message' => __('The WordPress post belongs to a different SeoPageForge article.', 'seopageforge'),
                'post_id' => (int) $post->ID,
            );
        }

        if ($legacy_fallback && '' === (string) get_post_meta($post->ID, '_seopageforge_published_at', true)) {
            return array(
                'code' => 'not_seopageforge_post',
                'message' => __('The WordPress post is not marked as created by SeoPageForge.', 'seopageforge'),
                'post_id' => (int) $post->ID,
            );
        }

        return array('post' => $post);
    }

    /**
     * Build a stable issue response row.
     */
    private function make_repair_issue($row, $code, $message, $post_id = 0) {
        return array(
            'article_id' => $row['article_id'],
            'post_id' => $post_id ? (int) $post_id : null,
            'recorded_url' => $row['recorded_url'],
            'code' => $code,
            'message' => $message,
        );
    }

    /**
     * Stable sort used before hashing URL state into a preview revision.
     */
    private function compare_revision_items($left, $right) {
        return strcmp(
            wp_json_encode($left, JSON_UNESCAPED_SLASHES),
            wp_json_encode($right, JSON_UNESCAPED_SLASHES)
        );
    }

    /**
     * Add per-mapping counts without returning any WordPress post bodies.
     */
    private function add_repair_reference_counts($changes) {
        $mappings = array();
        $stats = array();
        foreach ($changes as $change) {
            $mappings[$change['recorded_url']] = $change['current_url'];
            $stats[$change['recorded_url']] = array(
                'posts' => array(),
                'references' => 0,
            );
        }

        $all_affected_posts = array();
        if (!empty($mappings)) {
            foreach ($this->get_managed_published_posts() as $post) {
                $scanned = $this->rewrite_anchor_hrefs($post->post_content, $mappings, false);
                $post_was_affected = false;
                foreach ($scanned['counts'] as $recorded_url => $count) {
                    if ($count < 1) {
                        continue;
                    }
                    $stats[$recorded_url]['posts'][$post->ID] = true;
                    $stats[$recorded_url]['references'] += $count;
                    $post_was_affected = true;
                }
                if ($post_was_affected) {
                    $all_affected_posts[$post->ID] = true;
                }
            }
        }

        $affected_references = 0;
        foreach ($changes as &$change) {
            $change['affected_posts'] = count($stats[$change['recorded_url']]['posts']);
            $change['affected_references'] = $stats[$change['recorded_url']]['references'];
            $affected_references += $change['affected_references'];
        }
        unset($change);

        return array(
            'changes' => $changes,
            'affected_posts' => count($all_affected_posts),
            'affected_references' => $affected_references,
        );
    }

    /**
     * Return only published, standard posts managed by SeoPageForge.
     */
    private function get_managed_published_posts() {
        $posts = get_posts(array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'orderby' => 'ID',
            'order' => 'ASC',
            'ignore_sticky_posts' => true,
            'no_found_rows' => true,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Limits repair to SeoPageForge posts; runs only on an authenticated repair request.
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'key' => '_seopageforge_article_id',
                    'compare' => 'EXISTS',
                ),
                array(
                    'key' => '_seopageforge_published_at',
                    'compare' => 'EXISTS',
                ),
            ),
        ));

        return array_values(array_filter($posts, function ($post) {
            $article_id = (string) get_post_meta($post->ID, '_seopageforge_article_id', true);
            $published_at = (string) get_post_meta($post->ID, '_seopageforge_published_at', true);
            return '' !== $article_id || '' !== $published_at;
        }));
    }

    /**
     * Count or replace exact anchor href destinations in an HTML fragment.
     *
     * The lightweight scanner skips raw-text elements and comments, and
     * preserves every byte outside matching href attribute values.
     */
    private function rewrite_anchor_hrefs($content, $mappings, $replace) {
        $counts = array();
        foreach ($mappings as $recorded_url => $current_url) {
            $counts[$recorded_url] = 0;
        }

        $output = '';
        $position = 0;
        $length = strlen($content);

        while ($position < $length) {
            $tag_start = strpos($content, '<', $position);
            if (false === $tag_start) {
                $output .= substr($content, $position);
                break;
            }

            $output .= substr($content, $position, $tag_start - $position);

            if (0 === substr_compare($content, '<!--', $tag_start, 4)) {
                $comment_end = strpos($content, '-->', $tag_start + 4);
                if (false === $comment_end) {
                    $output .= substr($content, $tag_start);
                    break;
                }
                $comment_end += 3;
                $output .= substr($content, $tag_start, $comment_end - $tag_start);
                $position = $comment_end;
                continue;
            }

            if (0 === substr_compare($content, '<![CDATA[', $tag_start, 9)) {
                $cdata_end = strpos($content, ']]>', $tag_start + 9);
                if (false === $cdata_end) {
                    $output .= substr($content, $tag_start);
                    break;
                }
                $cdata_end += 3;
                $output .= substr($content, $tag_start, $cdata_end - $tag_start);
                $position = $cdata_end;
                continue;
            }

            $prefix = substr($content, $tag_start, 32);
            if (preg_match('/^<\s*(script|style|textarea|title)\b/i', $prefix, $raw_match)) {
                $opening_end = $this->find_html_tag_end($content, $tag_start);
                if (false === $opening_end) {
                    $output .= substr($content, $tag_start);
                    break;
                }

                $closing_start = stripos($content, '</' . $raw_match[1], $opening_end + 1);
                if (false === $closing_start) {
                    $output .= substr($content, $tag_start);
                    break;
                }

                $closing_end = $this->find_html_tag_end($content, $closing_start);
                if (false === $closing_end) {
                    $output .= substr($content, $tag_start);
                    break;
                }

                $closing_end++;
                $output .= substr($content, $tag_start, $closing_end - $tag_start);
                $position = $closing_end;
                continue;
            }

            $tag_end = $this->find_html_tag_end($content, $tag_start);
            if (false === $tag_end) {
                $output .= substr($content, $tag_start);
                break;
            }

            $tag = substr($content, $tag_start, $tag_end - $tag_start + 1);
            if (preg_match('/^<\s*a(?:\s|\/?>)/i', $tag)) {
                $tag = $this->rewrite_anchor_tag($tag, $mappings, $replace, $counts);
            }

            $output .= $tag;
            $position = $tag_end + 1;
        }

        return array(
            'content' => $output,
            'counts' => $counts,
            'changed' => $replace && $output !== $content,
        );
    }

    /**
     * Rewrite the first href attribute in one anchor opening tag.
     */
    private function rewrite_anchor_tag($tag, $mappings, $replace, &$counts) {
        $rewritten = preg_replace_callback(
            '~(\s+href\s*=\s*)(?:(["\'])(.*?)\2|([^\s>]+))~is',
            function ($matches) use ($mappings, $replace, &$counts) {
                $quote = isset($matches[2]) ? $matches[2] : '';
                $raw_value = '' !== $quote
                    ? (isset($matches[3]) ? $matches[3] : '')
                    : (isset($matches[4]) ? $matches[4] : '');
                $decoded = html_entity_decode(
                    $raw_value,
                    ENT_QUOTES | ENT_HTML5,
                    get_bloginfo('charset') ? get_bloginfo('charset') : 'UTF-8'
                );

                $fragment = '';
                $fragment_position = strpos($decoded, '#');
                if (false !== $fragment_position) {
                    $fragment = substr($decoded, $fragment_position);
                    $decoded = substr($decoded, 0, $fragment_position);
                }

                if (!isset($mappings[$decoded])) {
                    return $matches[0];
                }

                $counts[$decoded]++;
                if (!$replace) {
                    return $matches[0];
                }

                $new_value = esc_attr($mappings[$decoded] . $fragment);
                if ('' !== $quote) {
                    return $matches[1] . $quote . $new_value . $quote;
                }
                return $matches[1] . $new_value;
            },
            $tag,
            1
        );

        return null === $rewritten ? $tag : $rewritten;
    }

    /**
     * Find a tag's closing bracket without treating a bracket inside quotes
     * as the end of the tag.
     */
    private function find_html_tag_end($html, $start) {
        $quote = '';
        $length = strlen($html);
        for ($index = $start + 1; $index < $length; $index++) {
            $character = $html[$index];
            if ('' !== $quote) {
                if ($character === $quote) {
                    $quote = '';
                }
                continue;
            }

            if ('"' === $character || "'" === $character) {
                $quote = $character;
                continue;
            }

            if ('>' === $character) {
                return $index;
            }
        }

        return false;
    }

    /**
     * Update a live post while preserving valid custom HTML already stored in
     * WordPress. The content is slashed because wp_update_post unslashes input.
     */
    private function update_post_content_preserving_html($post_id, $content) {
        $post = get_post($post_id);
        if (
            !$post ||
            'post' !== $post->post_type ||
            'publish' !== $post->post_status ||
            (
                '' === (string) get_post_meta($post_id, '_seopageforge_article_id', true) &&
                '' === (string) get_post_meta($post_id, '_seopageforge_published_at', true)
            )
        ) {
            return new WP_Error(
                'post_state_changed',
                __('The post is no longer an eligible published SeoPageForge post.', 'seopageforge')
            );
        }

        $can_restore_kses = function_exists('kses_remove_filters') && function_exists('kses_init_filters');
        if ($can_restore_kses) {
            kses_remove_filters();
        }

        try {
            $result = wp_update_post(array(
                'ID' => $post_id,
                'post_content' => wp_slash($content),
            ), true);
        } finally {
            if ($can_restore_kses) {
                kses_init_filters();
            }
        }

        return $result;
    }
    
    /**
     * Handle publish endpoint
     */
    public function handle_publish($request) {
        $params = $request->get_json_params();

        // Update existing post (content and/or featured image only — used by
        // internal link injection and featured-image recovery). Triggered when
        // post_id is given but title is omitted.
        if (!empty($params['post_id']) && empty($params['title'])) {
            $existing = get_post(absint($params['post_id']));
            if (!$existing || $existing->post_type !== 'post') {
                return new WP_REST_Response(array(
                    'success' => false,
                    'error' => __('Post not found', 'seopageforge'),
                ), 404);
            }
            if (!empty($params['content'])) {
                $result = wp_update_post(array(
                    'ID' => $existing->ID,
                    'post_content' => wp_kses_post($params['content']),
                ), true);
                if (is_wp_error($result)) {
                    return new WP_REST_Response(array(
                        'success' => false,
                        'error' => $result->get_error_message(),
                    ), 500);
                }
            }
            $featured_image_id = null;
            if (!empty($params['featured_image_url'])) {
                $featured_image_id = $this->attach_featured_image(
                    $existing->ID,
                    $params['featured_image_url'],
                    $existing->post_title
                );
            }
            return new WP_REST_Response(array(
                'success' => true,
                'post_id' => $existing->ID,
                'post_url' => get_permalink($existing->ID),
                'featured_image_id' => $featured_image_id,
            ), 200);
        }

        if (empty($params['title']) || empty($params['content'])) {
            return new WP_REST_Response(array(
                'success' => false,
                'error' => __('Title and content are required', 'seopageforge'),
            ), 400);
        }
        
        $allowed_statuses = array('draft', 'publish', 'pending', 'private');
        $status = isset($params['status']) ? sanitize_text_field($params['status']) : 'draft';
        if (!in_array($status, $allowed_statuses, true)) {
            $status = 'draft';
        }
        
        // Build meta_input so SEO meta is set DURING wp_insert_post, before
        // Yoast/RankMath/AIOSEO fire their save_post hooks to build indexables.
        // Previously we used update_post_meta after wp_insert_post, which meant
        // Yoast would build its indexable without the focus keyword, causing
        // the SEO score to not appear until the user re-entered the keyphrase.
        $meta_input = array(
            '_seopageforge_published_at' => current_time('mysql'),
        );
        
        if (!empty($params['meta_description'])) {
            $meta_desc = sanitize_textarea_field($params['meta_description']);
            $meta_input['_yoast_wpseo_metadesc'] = $meta_desc;
            $meta_input['rank_math_description'] = $meta_desc;
            $meta_input['_aioseo_description'] = $meta_desc;
        }
        
        if (!empty($params['focus_keyword'])) {
            $focus_kw = sanitize_text_field($params['focus_keyword']);
            $meta_input['_yoast_wpseo_focuskw'] = $focus_kw;
            $meta_input['rank_math_focus_keyword'] = $focus_kw;
            $meta_input['_aioseo_focus_keyword'] = $focus_kw;
        }
        
        if (!empty($params['seopageforge_article_id'])) {
            $meta_input['_seopageforge_article_id'] = sanitize_text_field($params['seopageforge_article_id']);
        }
        
        $post_data = array(
            'post_title'   => sanitize_text_field($params['title']),
            'post_content' => wp_kses_post($params['content']),
            'post_status'  => $status,
            'post_type'    => 'post',
            'meta_input'   => $meta_input,
        );
        
        $post_author = get_option('seopageforge_post_author');
        if ($post_author) {
            $post_data['post_author'] = absint($post_author);
        }
        
        if (!empty($params['slug'])) {
            $post_data['post_name'] = sanitize_title($params['slug']);
        }
        
        if (!empty($params['excerpt'])) {
            $post_data['post_excerpt'] = sanitize_textarea_field($params['excerpt']);
        }
        
        if (!empty($params['category'])) {
            $category = get_cat_ID(sanitize_text_field($params['category']));
            if ($category) {
                $post_data['post_category'] = array($category);
            }
        }
        
        // Fallback to plugin-saved category if none was set by the API request
        if (empty($post_data['post_category'])) {
            $saved_category = get_option('seopageforge_post_category');
            if ($saved_category) {
                $post_data['post_category'] = array(absint($saved_category));
            }
        }
        
        $post_id = wp_insert_post($post_data, true);
        
        if (is_wp_error($post_id)) {
            return new WP_REST_Response(array(
                'success' => false,
                'error' => $post_id->get_error_message(),
            ), 500);
        }
        
        // Trigger Yoast indexable rebuild as a safety net.
        // Even though meta_input sets the data before save_post fires,
        // some Yoast versions may need an explicit rebuild to pick up
        // the focus keyword in their indexables table.
        $this->rebuild_yoast_indexable($post_id);
        
        $featured_image_id = null;
        if (!empty($params['featured_image_url'])) {
            $featured_image_id = $this->attach_featured_image($post_id, $params['featured_image_url'], $params['title']);

        }

        return new WP_REST_Response(array(
            'success' => true,
            'post_id' => $post_id,
            'post_url' => get_permalink($post_id),
            'edit_url' => get_edit_post_link($post_id, 'raw'),
            'featured_image_id' => $featured_image_id,
        ), 201);
    }
    
    /**
     * Attach featured image to post
     */
    private function attach_featured_image($post_id, $image_url, $title) {
        require_once(ABSPATH . 'wp-admin/includes/media.php');
        require_once(ABSPATH . 'wp-admin/includes/file.php');
        require_once(ABSPATH . 'wp-admin/includes/image.php');
        
        $image_url = esc_url_raw($image_url);
        if (empty($image_url)) {
            return null;
        }
        
        $parsed_url = wp_parse_url($image_url);
        if (!isset($parsed_url['scheme']) || !in_array($parsed_url['scheme'], array('http', 'https'), true)) {
            return null;
        }
        
        // Fetch with WordPress SSRF protection by default. Local development
        // setups whose image URLs use internal Docker hostnames can opt out by
        // defining SEOPAGEFORGE_ALLOW_INTERNAL_IMAGE_HOSTS as true in wp-config.php
        // or via the 'seopageforge_allow_internal_image_hosts' filter.
        $allow_internal = defined('SEOPAGEFORGE_ALLOW_INTERNAL_IMAGE_HOSTS') && SEOPAGEFORGE_ALLOW_INTERNAL_IMAGE_HOSTS;
        $allow_internal = (bool) apply_filters('seopageforge_allow_internal_image_hosts', $allow_internal, $image_url);
        if ($allow_internal) {
            $response = wp_remote_get($image_url, array('timeout' => 30));
        } else {
            $response = wp_safe_remote_get($image_url, array('timeout' => 30));
        }
        if (is_wp_error($response) || wp_remote_retrieve_response_code($response) !== 200) {
            return null;
        }
        $tmp_file = wp_tempnam($image_url);
        file_put_contents($tmp_file, wp_remote_retrieve_body($response));
        if (filesize($tmp_file) === 0) {
            wp_delete_file($tmp_file);
            return null;
        }
        
        // Get mime type with fallbacks for hosts without fileinfo extension
        $actual_mime = $this->get_file_mime_type($tmp_file, $image_url);
        
        $image_mimes = array('image/jpeg', 'image/png', 'image/gif', 'image/webp');
        if (!in_array($actual_mime, $image_mimes, true)) {
            wp_delete_file($tmp_file);
            return null;
        }
        
        $mime_to_ext = array(
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/gif' => 'gif',
            'image/webp' => 'webp',
        );
        $file_ext = isset($mime_to_ext[$actual_mime]) ? $mime_to_ext[$actual_mime] : 'png';
        
        $filename = sanitize_file_name(substr(sanitize_title($title), 0, 50)) . '-featured.' . $file_ext;
        
        $file_array = array(
            'name'     => $filename,
            'tmp_name' => $tmp_file,
        );
        
        $attachment_id = media_handle_sideload($file_array, $post_id, sanitize_text_field($title));
        
        if (file_exists($tmp_file)) {
            wp_delete_file($tmp_file);
        }
        
        if (is_wp_error($attachment_id)) {
            return null;
        }
        
        set_post_thumbnail($post_id, $attachment_id);
        update_post_meta($attachment_id, '_wp_attachment_image_alt', sanitize_text_field($title));
        update_post_meta($attachment_id, '_seopageforge_featured_image', '1');
        
        return $attachment_id;
    }
    
    /**
     * Get file mime type with fallbacks for hosts without fileinfo extension
     */
    private function get_file_mime_type($file_path, $url = '') {
        // Try mime_content_type first (requires fileinfo extension)
        if (function_exists('mime_content_type')) {
            $mime = mime_content_type($file_path);
            if ($mime) {
                return $mime;
            }
        }
        
        // Try finfo_file (another fileinfo method)
        if (function_exists('finfo_open')) {
            $finfo = finfo_open(FILEINFO_MIME_TYPE);
            if ($finfo) {
                $mime = finfo_file($finfo, $file_path);
                finfo_close($finfo);
                if ($mime) {
                    return $mime;
                }
            }
        }
        
        // Fallback: detect from URL extension
        if ($url) {
            $path = wp_parse_url($url, PHP_URL_PATH);
            if ($path) {
                $ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
                $ext_to_mime = array(
                    'jpg'  => 'image/jpeg',
                    'jpeg' => 'image/jpeg',
                    'png'  => 'image/png',
                    'gif'  => 'image/gif',
                    'webp' => 'image/webp',
                );
                if (isset($ext_to_mime[$ext])) {
                    return $ext_to_mime[$ext];
                }
            }
        }
        
        // Last resort: inspect the image header via WordPress core
        $mime = wp_get_image_mime($file_path);
        if ($mime) {
            return $mime;
        }
        
        // Could not determine mime type
        return 'application/octet-stream';
    }
    
    /**
     * Rebuild Yoast SEO indexable for a post so the focus keyword and meta
     * description are properly reflected in Yoast's internal index/scores.
     */
    private function rebuild_yoast_indexable($post_id) {
        // Method 1: Use Yoast's DI container (Yoast SEO 14.0+)
        if (function_exists('YoastSEO')) {
            try {
                $container = YoastSEO()->classes;
                $repository = $container->get('Yoast\WP\SEO\Repositories\Indexable_Repository');
                $builder = $container->get('Yoast\WP\SEO\Builders\Indexable_Builder');
                
                $indexable = $repository->find_by_id_and_type($post_id, 'post');
                if ($indexable) {
                    $builder->build_for_id_and_type($post_id, 'post', $indexable);
                    $indexable->save();
                }
                return;
            } catch (\Exception $e) {
                // Fall through to method 2
            }
        }
        
        // Method 2: Fire wpseo_save_indexable action (older Yoast versions)
        if (class_exists('WPSEO_Meta')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Intentionally fires Yoast SEO's own hook so it re-indexes the post.
            do_action('wpseo_save_indexable', $post_id, get_post($post_id));
        }
    }
    
    /**
     * Public URL of the IndexNow key for this site.
     *
     * The key is not written to disk. It is served by serve_indexnow_key()
     * at the root of the site's public address, so it is correct for
     * subdirectory installs and for every site of a multisite network.
     */
    private function get_indexnow_key_url($key) {
        return home_url('/' . $key . '.txt');
    }

    /**
     * Answer requests for <home>/<key>.txt with the stored IndexNow key.
     */
    public function serve_indexnow_key() {
        $key = get_option('seopageforge_indexnow_key');
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/', $key)) {
            return;
        }

        if (!isset($_SERVER['REQUEST_URI'])) {
            return;
        }
        $request_uri = esc_url_raw(wp_unslash($_SERVER['REQUEST_URI']));
        $request_path = wp_parse_url($request_uri, PHP_URL_PATH);
        $expected_path = wp_parse_url($this->get_indexnow_key_url($key), PHP_URL_PATH);

        if (!is_string($request_path) || !is_string($expected_path) || !hash_equals($expected_path, $request_path)) {
            return;
        }

        status_header(200);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo esc_html($key);
        exit;
    }

    /**
     * Setup IndexNow for instant Bing/search engine indexing
     */
    public function setup_indexnow($request) {
        // Generate a unique IndexNow key (32 char hex). Saving it is enough:
        // serve_indexnow_key() publishes it and the previous key stops
        // being served.
        $key = bin2hex(random_bytes(16));
        update_option('seopageforge_indexnow_key', $key);

        return new WP_REST_Response(array(
            'success' => true,
            'key' => $key,
            'key_location' => $this->get_indexnow_key_url($key),
            'host' => wp_parse_url(home_url(), PHP_URL_HOST),
        ), 200);
    }
    
    /**
     * Get IndexNow status/key if already set up
     */
    public function get_indexnow_status($request) {
        $key = get_option('seopageforge_indexnow_key');
        $configured = is_string($key) && preg_match('/^[a-f0-9]{32}$/', $key);

        return new WP_REST_Response(array(
            'success' => true,
            'configured' => (bool) $configured,
            'key' => $configured ? $key : null,
            'key_location' => $configured ? $this->get_indexnow_key_url($key) : null,
            'host' => wp_parse_url(home_url(), PHP_URL_HOST),
        ), 200);
    }
}

endif;

new SeoPageForgeConnector();
