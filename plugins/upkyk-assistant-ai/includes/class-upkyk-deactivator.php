<?php

/**
 * Fired during plugin deactivation.
 *
 * @since      1.0.0
 * @package    Upkyk_Assistant_AI
 */
class Upkyk_Assistant_AI_Deactivator {

    /**
     * Plugin deactivation tasks.
     *
     * @since    1.0.0
     */
    public static function deactivate() {
        // Clear any scheduled events
        wp_clear_scheduled_hook('upkyk_assistant_ai_daily_maintenance');
        
        // Clear transients
        delete_transient('upkyk_assistant_ai_usage_data');
        
        // Any other cleanup tasks
    }
} 