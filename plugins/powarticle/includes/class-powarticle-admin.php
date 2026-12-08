<?php
/**
 * Admin interface class
 */

if (!defined('ABSPATH')) {
    exit;
}

class PowArticle_Admin {
    
    /**
     * Constructor
     */
    public function __construct() {
        // Constructor logic here if needed
    }
    
    /**
     * Add admin menu items
     */
    public function add_admin_menu() {
        // Main menu item
        add_menu_page(
            __('PowArticle', 'powarticle'),
            __('PowArticle', 'powarticle'),
            'manage_options',
            'powarticle',
            array($this, 'render_dashboard'),
            'dashicons-edit-page',
            30
        );
        
        // Dashboard submenu (same as main)
        add_submenu_page(
            'powarticle',
            __('Dashboard', 'powarticle'),
            __('Dashboard', 'powarticle'),
            'manage_options',
            'powarticle',
            array($this, 'render_dashboard')
        );
        
        // Performance submenu
        add_submenu_page(
            'powarticle',
            __('Performance', 'powarticle'),
            __('Performance', 'powarticle'),
            'manage_options',
            'powarticle-performance',
            array($this, 'render_performance')
        );
        
        // Article Generator submenu
        add_submenu_page(
            'powarticle',
            __('Article Generator', 'powarticle'),
            __('Article Generator', 'powarticle'),
            'manage_options',
            'powarticle-generator',
            array($this, 'render_generator')
        );
        
        // History submenu
// Settings submenu
        add_submenu_page(
            'powarticle',
            __('Settings', 'powarticle'),
            __('Settings', 'powarticle'),
            'manage_options',
            'powarticle-settings',
            array($this, 'render_settings')
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_admin_assets($hook) {
        // Only load on our plugin pages
        if (strpos($hook, 'powarticle') === false) {
            return;
        }
        
        // Enqueue styles
        wp_enqueue_style(
            'powarticle-admin',
            POWARTICLE_PLUGIN_URL . 'admin/css/admin-style.css',
            array(),
            POWARTICLE_VERSION . '.' . filemtime(POWARTICLE_PLUGIN_DIR . 'admin/css/admin-style.css')
        );
        
        if (strpos($hook, 'powarticle-pricing') !== false) {
            wp_enqueue_style(
                'powarticle-pricing',
                POWARTICLE_PLUGIN_URL . 'admin/css/pricing.css',
                array(),
                POWARTICLE_VERSION . '.' . filemtime(POWARTICLE_PLUGIN_DIR . 'admin/css/pricing.css')
            );
        }

        // Enqueue scripts
        wp_enqueue_script(
            'powarticle-admin',
            POWARTICLE_PLUGIN_URL . 'admin/js/admin-script.js',
            array('jquery', 'wp-util'),
            POWARTICLE_VERSION . '.' . filemtime(POWARTICLE_PLUGIN_DIR . 'admin/js/admin-script.js'),
            true
        );
        
        // Localize script with ajax URL and nonce
        wp_localize_script('powarticle-admin', 'powarticle_ajax', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('powarticle_ajax_nonce'),
            'plugin_url' => POWARTICLE_PLUGIN_URL,
            'i18n' => array(
                'activity_required'     => __('Please fill in the Activity/Sector field', 'powarticle'),
                'ajax_config_missing'   => __('Error: AJAX configuration missing. Please reload the page.', 'powarticle'),
                'error_generating_ideas' => __('Error generating ideas:', 'powarticle'),
                'error_generating_article' => __('Error generating article:', 'powarticle'),
                'testing_connection'    => __('Testing…', 'powarticle'),
                /* translators: 1: quality label (good/average/weak), 2: score out of 100 */
                'seo_analysis'          => __('SEO analysis — %1$s (%2$d/100)', 'powarticle'),
                'seo_good'              => __('Good', 'powarticle'),
                'open_in_editor'        => __('Open in the editor', 'powarticle'),
                'no_link'               => __('No link yet', 'powarticle'),
                /* translators: %d: number of internal links */
                'links_count'           => __('%d link(s) added', 'powarticle'),
                'seo_average'           => __('Average', 'powarticle'),
                'seo_weak'              => __('Weak', 'powarticle'),
                /* translators: 1: passed checks, 2: warnings, 3: failed checks */
                'seo_details'           => __('%1$d green • %2$d orange • %3$d red', 'powarticle'),
                'network_error'         => __('Network error. Please try again.', 'powarticle'),
                'network_error_properties' => __('Network error while loading properties.', 'powarticle'),
                /* translators: %s: article title */
                'title_prefix'          => __('Title: %s', 'powarticle'),
                /* translators: %s: tone label */
                'tone_prefix'           => __('Tone: %s', 'powarticle'),
                'copy'                  => __('Copy', 'powarticle'),
                'copied'                => __('Copied!', 'powarticle'),
                'article_published'     => __('Article published successfully!', 'powarticle'),
                'draft_saved'           => __('Draft saved successfully!', 'powarticle'),
                'publish_error'         => __('Error while publishing:', 'powarticle'),
                'difficulty_easy'       => __('Easy', 'powarticle'),
                'difficulty_medium'     => __('Medium', 'powarticle'),
                'difficulty_hard'       => __('Hard', 'powarticle'),
                'intent_informational'  => __('Informational', 'powarticle'),
                'intent_commercial'     => __('Commercial', 'powarticle'),
                'intent_transactional'  => __('Transactional', 'powarticle'),
                'no_properties'         => __('No properties found', 'powarticle'),
                'fetching_data'         => __('Fetching data…', 'powarticle'),
                /* translators: 1: clicks, 2: impressions, 3: cached rows */
                'gsc_summary'           => __('%1$s clicks · %2$s impressions · %3$s rows cached', 'powarticle')
            )
        ));
    }
    
    /**
     * Render dashboard page
     */
    public function render_dashboard() {
        // Check user capabilities
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Get some stats for the dashboard
        global $wpdb;
        $history_table = $wpdb->prefix . 'powarticle_history';
        $total_articles = $wpdb->get_var("SELECT COUNT(*) FROM $history_table");
        $recent_articles = $wpdb->get_results(
            "SELECT * FROM $history_table ORDER BY generated_at DESC LIMIT 5"
        );
        
        include POWARTICLE_PLUGIN_DIR . 'admin/views/dashboard.php';
    }
    
    /**
     * Render performance page
     */
    public function render_performance() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Get performance data
        global $wpdb;
        $history_table = $wpdb->prefix . 'powarticle_history';
        
        // Get article statistics
        $total_articles = $wpdb->get_var("SELECT COUNT(*) FROM $history_table");
        $this_month = $wpdb->get_var(
            "SELECT COUNT(*) FROM $history_table 
             WHERE generated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)"
        );
        $this_week = $wpdb->get_var(
            "SELECT COUNT(*) FROM $history_table 
             WHERE generated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)"
        );
        
        include POWARTICLE_PLUGIN_DIR . 'admin/views/performance.php';
    }
    
    /**
     * Render article generator page
     */
    public function render_generator() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        include POWARTICLE_PLUGIN_DIR . 'admin/views/generator.php';
    }
    
/**
     * Render settings page
     */
    public function render_settings() {
        if (!current_user_can('manage_options')) {
            return;
        }
        
        // Handle form submission
        if (isset($_POST['powarticle_save_settings']) && 
            wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['powarticle_settings_nonce'])), 'powarticle_settings')) {
            
            if (isset($_POST['provider']) && array_key_exists(sanitize_key(wp_unslash($_POST['provider'])), PowArticle_Providers::all())) {
                update_option(PowArticle_Providers::OPTION, sanitize_key(wp_unslash($_POST['provider'])));
            }
            foreach (array('gemini_api_key' => 'powarticle_gemini_api_key', 'mistral_api_key' => 'powarticle_mistral_api_key', 'openai_api_key' => 'powarticle_openai_api_key') as $field => $option) {
                if (!empty($_POST[$field])) {
                    self::save_encrypted_option($option, sanitize_text_field(wp_unslash($_POST[$field])));
                }
            }
            if (!empty($_POST['claude_api_key'])) {
                self::save_encrypted_option('powarticle_claude_api_key', sanitize_text_field(wp_unslash($_POST['claude_api_key'])));
            }
            if (isset($_POST['google_client_id'])) {
                update_option('powarticle_google_client_id', sanitize_text_field(wp_unslash($_POST['google_client_id'])));
            }
            if (!empty($_POST['google_client_secret'])) {
                self::save_encrypted_option('powarticle_google_client_secret', sanitize_text_field(wp_unslash($_POST['google_client_secret'])));
            }

            update_option('powarticle_default_author', isset($_POST['default_author']) ? intval($_POST['default_author']) : 1);
            update_option('powarticle_default_category', isset($_POST['default_category']) ? intval($_POST['default_category']) : 1);
            update_option('powarticle_auto_featured_image', !empty($_POST['auto_featured_image']));
            update_option('powarticle_auto_meta_description', !empty($_POST['auto_meta_description']));
            update_option('powarticle_auto_tags', !empty($_POST['auto_tags']));
            update_option('powarticle_auto_publish', isset($_POST['auto_publish']) ? sanitize_text_field(wp_unslash($_POST['auto_publish'])) : 'draft');
            update_option('powarticle_article_length', isset($_POST['article_length']) ? intval($_POST['article_length']) : 1500);
            update_option('powarticle_tone', isset($_POST['tone']) ? sanitize_text_field(wp_unslash($_POST['tone'])) : 'professional');
            
            echo '<div class="notice notice-success"><p>' . esc_html__('Settings saved successfully!', 'powarticle') . '</p></div>';
        }
        
        include POWARTICLE_PLUGIN_DIR . 'admin/views/settings.php';
    }
    
    /**
     * Save encrypted option
     */
    public static function save_encrypted_option($option_name, $value) {
        global $wpdb;
        $table = $wpdb->prefix . 'powarticle_credentials';
        
        $encrypted = self::encrypt($value);
        
        $wpdb->replace(
            $table,
            array(
                'credential_type' => $option_name,
                'credential_value' => $encrypted
            ),
            array('%s', '%s')
        );
    }
    
    /**
     * Get decrypted option
     */
    public static function get_encrypted_option($option_name) {
        global $wpdb;
        $table = $wpdb->prefix . 'powarticle_credentials';
        
        $encrypted = $wpdb->get_var($wpdb->prepare(
            "SELECT credential_value FROM $table WHERE credential_type = %s",
            $option_name
        ));
        
        if ($encrypted) {
            return self::decrypt($encrypted);
        }
        
        return '';
    }

    /**
     * Encrypt a value with AES-256-CBC using a key derived from WordPress salts.
     */
    private static function encrypt($value) {
        $key = hash('sha256', AUTH_KEY . SECURE_AUTH_KEY, true);
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($value, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return base64_encode($iv . $cipher);
    }

    /**
     * Decrypt a value produced by encrypt(). Returns '' if the payload is invalid.
     */
    private static function decrypt($payload) {
        $raw = base64_decode($payload, true);
        if ($raw === false || strlen($raw) < 17) {
            return '';
        }
        $key = hash('sha256', AUTH_KEY . SECURE_AUTH_KEY, true);
        $iv = substr($raw, 0, 16);
        $cipher = substr($raw, 16);
        $decrypted = openssl_decrypt($cipher, 'aes-256-cbc', $key, OPENSSL_RAW_DATA, $iv);
        return $decrypted === false ? '' : $decrypted;
    }
}