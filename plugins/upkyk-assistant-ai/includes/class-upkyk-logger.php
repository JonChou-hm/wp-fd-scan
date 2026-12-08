<?php
/**
 * Logger utility class for Upkyk AssistantAI
 *
 * @link       https://upkyk.com
 * @since      1.0.0
 *
 * @package    Upkyk_Assistant_AI
 * @subpackage Upkyk_Assistant_AI/includes
 */

class Upkyk_Logger {
    /**
     * Log levels
     */
    const ERROR = 'error';
    const WARNING = 'warning';
    const INFO = 'info';
    const DEBUG = 'debug';

    /**
     * The log file path
     */
    private static $log_file;

    /**
     * Initialize the logger
     */
    public static function init() {
        $upload_dir = wp_upload_dir();
        self::$log_file = $upload_dir['basedir'] . '/upkyk-assistant-ai/logs/debug.log';

        // Create log directory if it doesn't exist
        $log_dir = dirname(self::$log_file);
        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
        }

        // Create .htaccess to prevent direct access
        $htaccess_file = $log_dir . '/.htaccess';
        if (!file_exists($htaccess_file)) {
            file_put_contents($htaccess_file, 'Deny from all');
        }
    }

    /**
     * Log a message
     *
     * @param string $message The message to log
     * @param string $level The log level
     * @param array $context Additional context data
     */
    public static function log($message, $level = self::INFO, $context = array()) {
        if (!self::$log_file) {
            self::init();
        }
        
        // Add log rotation before writing to the log
        self::maybe_rotate_log();
        
        $timestamp = current_time('mysql');
        $user_id = get_current_user_id();
        
        $log_entry = sprintf(
            "[%s] [%s] [User:%d] %s %s\n",
            $timestamp,
            strtoupper($level),
            $user_id,
            $message,
            !empty($context) ? json_encode($context) : ''
        );

        // Use file_put_contents instead of error_log for WordPress.org compatibility
        // This avoids the WordPress.PHP.DevelopmentFunctions.error_log_error_log warning
        file_put_contents(self::$log_file, $log_entry, FILE_APPEND);
    }

    /**
     * Check log file size and rotate if necessary
     */
    private static function maybe_rotate_log() {
        // If file doesn't exist yet, no need to rotate
        if (!file_exists(self::$log_file)) {
            return;
        }
        
        // Check log file size
        $max_size = 5 * 1024 * 1024; // 5MB max log size
        if (filesize(self::$log_file) > $max_size) {
            // Create backup of old log
            $backup_file = self::$log_file . '.' . current_time('Y-m-d-H-i-s') . '.bak';
            // Use WP_Filesystem for better compatibility across server environments
            require_once(ABSPATH . 'wp-admin/includes/file.php');
            WP_Filesystem();
            global $wp_filesystem;
            $wp_filesystem->move(self::$log_file, $backup_file);
            
            // Clean up old backups (keep only 3 most recent)
            $log_dir = dirname(self::$log_file);
            $backup_files = glob($log_dir . '/*.bak');
            if ($backup_files) {
                usort($backup_files, function($a, $b) {
                    return filemtime($b) - filemtime($a);
                });
                
                foreach (array_slice($backup_files, 3) as $old_backup) {
                    // Use WP_Filesystem for better compatibility across server environments
                    if (!isset($wp_filesystem)) {
                        require_once(ABSPATH . 'wp-admin/includes/file.php');
                        WP_Filesystem();
                        global $wp_filesystem;
                    }
                    $wp_filesystem->delete($old_backup);
                }
            }
        }
    }

    /**
     * Log an error message
     *
     * @param string $message The error message
     * @param array $context Additional context data
     */
    public static function error($message, $context = array()) {
        self::log($message, self::ERROR, $context);
    }

    /**
     * Log a warning message
     *
     * @param string $message The warning message
     * @param array $context Additional context data
     */
    public static function warning($message, $context = array()) {
        self::log($message, self::WARNING, $context);
    }

    /**
     * Log an info message
     *
     * @param string $message The info message
     * @param array $context Additional context data
     */
    public static function info($message, $context = array()) {
        self::log($message, self::INFO, $context);
    }

    /**
     * Log a debug message
     *
     * @param string $message The debug message
     * @param array $context Additional context data
     */
    public static function debug($message, $context = array()) {
        // Check both WP_DEBUG and the plugin's debug setting
        $plugin_debug_enabled = get_option('upkyk_assistant_ai_debug_mode', false);
        if ((defined('WP_DEBUG') && WP_DEBUG) || $plugin_debug_enabled) {
            self::log($message, self::DEBUG, $context);
        }
    }

    /**
     * Get the log file contents
     *
     * @param int $lines Number of lines to return (0 for all)
     * @return string The log contents
     */
    public static function get_log_contents($lines = 100) {
        if (!self::$log_file) {
            self::init();
        }
        
        if (!file_exists(self::$log_file)) {
            return '';
        }

        if ($lines === 0) {
            return file_get_contents(self::$log_file);
        }

        $file = new SplFileObject(self::$log_file, 'r');
        $file->seek(PHP_INT_MAX);
        $total_lines = $file->key();

        $start_line = max(0, $total_lines - $lines);
        $log_lines = array();

        $file->seek($start_line);
        while (!$file->eof()) {
            $log_lines[] = $file->current();
            $file->next();
        }

        return implode('', $log_lines);
    }

    /**
     * Clear the log file
     */
    public static function clear_log() {
        if (!self::$log_file) {
            self::init();
        }
        
        if (file_exists(self::$log_file)) {
            file_put_contents(self::$log_file, '');
        }
    }
} 