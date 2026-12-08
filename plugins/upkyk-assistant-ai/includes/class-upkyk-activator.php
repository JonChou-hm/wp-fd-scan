<?php

/**
 * Fired during plugin activation.
 *
 * @since      1.0.0
 * @package    Upkyk_Assistant_AI
 */
class Upkyk_Assistant_AI_Activator {

    /**
     * Plugin activation tasks.
     *
     * @since    1.0.0
     */
    public static function activate() {
        // Create required database tables
        self::create_tables();
        
        // Check for required PHP extensions
        self::check_requirements();
        
        // Set default options
        self::set_default_options();
    }
    
    /**
     * Check if all requirements are met
     */
    private static function check_requirements() {
        // Check PHP version
        if (version_compare(PHP_VERSION, '7.0', '<')) {
            deactivate_plugins(plugin_basename(__FILE__));
            wp_die('Upkyk AssistantAI requires PHP 7.0 or higher.');
        }
        
        // Check for cURL extension
        if (!function_exists('curl_version')) {
            deactivate_plugins(plugin_basename(__FILE__));
            wp_die('Upkyk AssistantAI requires the cURL PHP extension.');
        }
    }
    
    /**
     * Set default options
     */
    private static function set_default_options() {
        // AssistantAI basic settings
        add_option('upkyk_assistant_ai_enabled', '1');
        add_option('upkyk_assistant_ai_welcome_message', 'Hi there! How can I help you today?');
        
        // Appearance settings
        add_option('upkyk_assistant_ai_primary_color', '#39CCCC');
        add_option('upkyk_assistant_ai_button_position', 'right');
        add_option('upkyk_assistant_ai_font_size', 'medium');
        
        // Other default options
    }

    /**
     * Create database tables for the chatbot
     */
    public static function create_tables() {
        global $wpdb;
        $charset_collate = $wpdb->get_charset_collate();
        
        // Table for custom phrases
        $phrases_table = $wpdb->prefix . 'upkyk_custom_phrases';
        $phrases_sql = "CREATE TABLE $phrases_table (
            id mediumint(9) NOT NULL AUTO_INCREMENT,
            question text NOT NULL,
            answer text NOT NULL,
            category varchar(100) DEFAULT NULL,
            created_at datetime NOT NULL,
            PRIMARY KEY  (id)
        ) $charset_collate;";
  
        require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
        dbDelta($phrases_sql);
    }
} 