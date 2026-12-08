<?php
/**
 * Logger Class
 *
 * @package RuxoSEO\Includes
 * @since 16.1.0
 */

namespace RuxoSEO\Includes;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Logger class
 *
 * Handles writing logs to a file for debugging purposes.
 */
class Logger
{
    /**
     * Log file path
     *
     * @var string
     */
    private $log_file;

    /**
     * Singleton instance
     *
     * @var Logger
     */
    private static $instance = null;

    /**
     * Constructor
     */
    private function __construct()
    {
        $upload_dir = wp_upload_dir();
        // Create a dedicated directory for logs to keep it clean
        $log_dir = $upload_dir['basedir'] . '/ruxoseo-logs';

        if (!file_exists($log_dir)) {
            wp_mkdir_p($log_dir);
            // Secure the directory
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing local index/.htaccess guard files in the plugin log dir.
            file_put_contents($log_dir . '/index.php', '<?php // Silence is golden');
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Writing local index/.htaccess guard files in the plugin log dir.
            file_put_contents($log_dir . '/.htaccess', 'deny from all');
        }

        $this->log_file = $log_dir . '/debug.log';
    }

    /**
     * Get instance
     *
     * @return Logger
     */
    public static function instance()
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    /**
     * Log a message
     *
     * @param string $level Log level (INFO, WARN, ERROR, DEBUG)
     * @param string $message Message to log
     * @param array $context Additional context data
     * @return void
     */
    public function log($level, $message, $context = [])
    {
        if (!is_string($message)) {
            $message = json_encode($message);
        }

        // Add context to message if provided
        if (!empty($context)) {
            $message .= ' | Context: ' . json_encode($context);
        }

        $timestamp = gmdate('Y-m-d H:i:s');
        $formatted_message = "[{$timestamp}] [{$level}] {$message}" . PHP_EOL;

        // Append to log file
        // Using FILE_APPEND | LOCK_EX to prevent race conditions
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- High-frequency append to internal log file; WP_Filesystem is impractical for per-event logging.
        file_put_contents($this->log_file, $formatted_message, FILE_APPEND | LOCK_EX);

        // Also log to database
        $this->log_to_db($level, $message, $context);
    }

    /**
     * Log to Database
     *
     * @param string $level
     * @param string $message
     * @param array $context
     */
    private function log_to_db($level, $message, $context = [])
    {
        global $wpdb;
        $table_name = $wpdb->prefix . 'ruxoseo_logs';

        // Context to JSON
        $context_json = !empty($context) ? json_encode($context) : null;

        // Ensure message is string (already handled in log(), but safe check)
        if (!is_string($message)) {
            $message = json_encode($message);
        }

        // Use wp_insert but check table exists first to avoid errors on fresh install before db created
        // Actually, db should exist if plugin is active. But to be safe:
        // We just insert. If error, we catch it? No, wpdb handles it silently usually or prints error if DEBUG on.
        // We will suppress errors for logging to avoid infinite loops if DB is broken.

        $wpdb->suppress_errors();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table_name,
            [
                'level' => $level,
                'message' => substr($message, 0, 60000), // Limit size for TEXT column
                'context' => $context_json,
                'created_at' => current_time('mysql')
            ],
            [
                '%s',
                '%s',
                '%s',
                '%s'
            ]
        );
        $wpdb->suppress_errors(false);
    }

    /**
     * Log Info
     */
    public static function info($message, $context = [])
    {
        self::instance()->log('INFO', $message, $context);
    }

    /**
     * Log Error
     */
    public static function error($message, $context = [])
    {
        self::instance()->log('ERROR', $message, $context);
    }

    /**
     * Log Debug
     */
    public static function debug($message, $context = [])
    {
        self::instance()->log('DEBUG', $message, $context);
    }

    /**
     * Get log content
     *
     * @param int $lines Number of lines to retrieve
     * @return string Log content
     */
    public function get_logs($lines = 100)
    {
        if (!file_exists($this->log_file)) {
            return 'Log file is empty or does not exist yet.';
        }

        // Efficiently read last N lines
        $file = new \SplFileObject($this->log_file, 'r');
        $file->seek(PHP_INT_MAX);
        $last_line = $file->key();

        $content = '';
        $start = max(0, $last_line - $lines);

        $file->seek($start);
        while (!$file->eof()) {
            $content .= $file->current();
            $file->next();
        }

        return $content;
    }

    /**
     * Clear logs
     *
     * @return bool
     */
    public function clear_logs()
    {
        if (file_exists($this->log_file)) {
            // file_put_contents returns the number of bytes written (0 for an
            // empty string), so compare against false explicitly — otherwise a
            // successful clear (0 bytes) would be misread as a failure.
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Truncating internal log file.
            $result = file_put_contents($this->log_file, '');
            return $result !== false;
        }
        return true;
    }

    /**
     * Get log file path
     */
    public function get_log_path()
    {
        return $this->log_file;
    }
}
