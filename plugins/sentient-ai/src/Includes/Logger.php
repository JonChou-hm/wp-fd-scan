<?php
namespace SentientAi;

defined('ABSPATH') || exit;

class Logger {

    public static function init() {
        add_action('init', [__CLASS__, 'ensure_tables_exist']);
    }

    public static function ensure_tables_exist() {
        $cache_key = 'sentient_ai_logs_table_v3';
        if (get_transient($cache_key)) {
            return;
        }
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $table_exists = $wpdb->get_var($wpdb->prepare("SHOW TABLES LIKE %s", $table_name)) === $table_name;
        if (!$table_exists) {
            self::create_log_table();
        } else {
            // Table exists — ensure new columns are added for upgrades
            self::ensure_tracking_columns();
        }
        set_transient($cache_key, true, HOUR_IN_SECONDS);
    }

    public static function create_log_table() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            query TEXT NOT NULL,
            response_type VARCHAR(20) NOT NULL,
            language VARCHAR(10) DEFAULT '',
            response TEXT,
            faq_id BIGINT(20),
            tokens_used INT(11) DEFAULT 0,
            provider VARCHAR(30) DEFAULT '',
            model VARCHAR(50) DEFAULT '',
            latency_ms INT(11) DEFAULT 0,
            estimated_cost DECIMAL(10,6) DEFAULT 0,
            created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            KEY idx_provider (provider),
            KEY idx_created_at (created_at)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta($sql);

        // Ensure columns exist for upgrades from older versions
        self::ensure_tracking_columns();
    }

    /**
     * Add tracking columns if they don't exist (for upgrades).
     */
    private static function ensure_tracking_columns() {
        global $wpdb;

        $table_name = $wpdb->prefix . 'sentient_ai_logs';
        $columns = $wpdb->get_col("DESCRIBE {$table_name}", 0);

        $new_columns = [
            'language'      => "ADD COLUMN language VARCHAR(10) DEFAULT '' AFTER response_type",
            'tokens_used'   => "ADD COLUMN tokens_used INT(11) DEFAULT 0 AFTER faq_id",
            'provider'      => "ADD COLUMN provider VARCHAR(30) DEFAULT '' AFTER tokens_used",
            'model'         => "ADD COLUMN model VARCHAR(50) DEFAULT '' AFTER provider",
            'latency_ms'    => "ADD COLUMN latency_ms INT(11) DEFAULT 0 AFTER model",
            'estimated_cost'=> "ADD COLUMN estimated_cost DECIMAL(10,6) DEFAULT 0 AFTER latency_ms",
        ];

        foreach ($new_columns as $col => $sql) {
            if (!in_array($col, $columns, true)) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
                $wpdb->query("ALTER TABLE {$table_name} {$sql}");
            }
        }

        // Add indexes if missing
        $indexes = $wpdb->get_results("SHOW INDEX FROM {$table_name}", OBJECT);
        $index_names = array_column($indexes, 'Key_name');

        if (!in_array('idx_provider', $index_names, true)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->query("ALTER TABLE {$table_name} ADD KEY idx_provider (provider)");
        }
        if (!in_array('idx_created_at', $index_names, true)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
            $wpdb->query("ALTER TABLE {$table_name} ADD KEY idx_created_at (created_at)");
        }
    }

    public static function log_query($query, $response_type, $response = '', $faq_id = null, $meta = []) {
        global $wpdb;

        $normalized_type = in_array($response_type, ['faq', 'ai', 'semantic'], true) ? $response_type : 'other';

        $data = [
            'query'           => wp_strip_all_tags($query),
            'response_type'   => $normalized_type,
            'response'        => wp_kses_post($response),
            'created_at'      => current_time('mysql'),
        ];

        $format = ['%s', '%s', '%s', '%s'];

        if (!empty($meta['language'])) {
            $data['language'] = sanitize_text_field($meta['language']);
            $format[] = '%s';
        }

        if ($faq_id !== null) {
            $data['faq_id'] = intval($faq_id);
            $format[] = '%d';
        }

        // Token tracking metadata
        if (!empty($meta['tokens_used'])) {
            $data['tokens_used'] = intval($meta['tokens_used']);
            $format[] = '%d';
        }
        if (!empty($meta['provider'])) {
            $data['provider'] = sanitize_text_field($meta['provider']);
            $format[] = '%s';
        }
        if (!empty($meta['model'])) {
            $data['model'] = sanitize_text_field($meta['model']);
            $format[] = '%s';
        }
        if (!empty($meta['latency_ms'])) {
            $data['latency_ms'] = intval($meta['latency_ms']);
            $format[] = '%d';
        }
        if (isset($meta['estimated_cost']) && $meta['estimated_cost'] > 0) {
            $data['estimated_cost'] = floatval($meta['estimated_cost']);
            $format[] = '%f';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $wpdb->prefix . 'sentient_ai_logs',
            $data,
            $format
        );

        return $wpdb->insert_id;
    }

    public static function log_to_file($message) {
        if (!get_option('sentient_ai_enable_file_logging')) {
            return;
        }

        $log_file = self::get_log_file_path();
        $timestamp = current_time('mysql');
        $entry = '[' . $timestamp . "] " . self::stringify_message($message) . PHP_EOL;

        // Use fopen append mode for atomic writes (avoids read-modify-write race)
        $handle = @fopen($log_file, 'a');
        if ($handle) {
            fwrite($handle, $entry);
            fclose($handle);
        }
    }

    public static function debug($message, $context = null) {
        self::log($message, $context);
    }

    public static function debug_log($message, $context = null) {
        self::log($message, $context);
    }

    public static function log($message, $context = null) {
        $composed = self::compose_message($message, $context);
        if (defined('WP_DEBUG') && WP_DEBUG && WP_DEBUG_LOG) {
            error_log($composed);
        }
        self::log_to_file($composed);
    }

    private static function compose_message($message, $context) {
        if (null === $context) {
            return self::stringify_message($message);
        }

        $encoded_context = is_scalar($context)
            ? (string) $context
            : wp_json_encode($context);

        return self::stringify_message($message) . ' | ' . $encoded_context;
    }

    private static function stringify_message($message) {
        if (is_array($message) || is_object($message)) {
            return wp_json_encode($message);
        }

        return (string) $message;
    }

    public static function get_log_file_path() {
        $upload_dir = wp_upload_dir();
        $log_dir = trailingslashit($upload_dir['basedir']) . 'sentientai-logs';

        // Use WP_Filesystem API
        global $wp_filesystem;
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        if ( ! $wp_filesystem->exists( $log_dir ) && wp_is_writable( $upload_dir['basedir'] ) ) {
            wp_mkdir_p($log_dir);

            // Secure the directory
            $wp_filesystem->put_contents( $log_dir . '/index.php', '<?php // Silence is golden', FS_CHMOD_FILE );
            $wp_filesystem->put_contents( $log_dir . '/.htaccess', 'Order deny,allow' . PHP_EOL . 'Deny from all', FS_CHMOD_FILE );
        }

        return trailingslashit($log_dir) . 'debug.log';
    }

    public static function read_log_file() {
        global $wp_filesystem;
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        $file = self::get_log_file_path();
        return $wp_filesystem->exists( $file ) ? esc_html( $wp_filesystem->get_contents( $file ) ) : '';
    }

    public static function clear_log_file() {
        global $wp_filesystem;
        if ( ! function_exists( 'WP_Filesystem' ) ) {
            require_once ABSPATH . 'wp-admin/includes/file.php';
        }
        WP_Filesystem();

        $file = self::get_log_file_path();
        if ( $wp_filesystem->exists( $file ) ) {
            $wp_filesystem->put_contents( $file, '', FS_CHMOD_FILE );
        }
    }

    // ============================================================
    // Token & Cost Tracking Methods
    // ============================================================

    /**
     * Get total tokens used across all AI requests.
     *
     * @param string $period Optional period filter: 'today', 'week', 'month', or '' for all.
     * @return int Total tokens.
     */
    public static function get_total_tokens($period = '') {
        global $wpdb;

        $where = self::get_period_where($period);
        $sql = "SELECT COALESCE(SUM(tokens_used), 0) FROM {$wpdb->prefix}sentient_ai_logs WHERE response_type = 'ai' {$where}";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return (int) $wpdb->get_var($sql);
    }

    /**
     * Get total estimated cost across all AI requests.
     *
     * @param string $period Optional period filter.
     * @return float Total cost.
     */
    public static function get_total_cost($period = '') {
        global $wpdb;

        $where = self::get_period_where($period);
        $sql = "SELECT COALESCE(SUM(estimated_cost), 0) FROM {$wpdb->prefix}sentient_ai_logs WHERE response_type = 'ai' {$where}";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return (float) $wpdb->get_var($sql);
    }

    /**
     * Get token usage breakdown by provider.
     *
     * @param string $period Optional period filter.
     * @return array Associative array of provider => ['tokens' => int, 'cost' => float, 'requests' => int].
     */
    public static function get_usage_by_provider($period = '') {
        global $wpdb;

        $where = self::get_period_where($period);
        $sql = "SELECT provider,
                       SUM(tokens_used) as total_tokens,
                       SUM(estimated_cost) as total_cost,
                       COUNT(*) as request_count
                FROM {$wpdb->prefix}sentient_ai_logs
                WHERE response_type = 'ai' AND provider != ''
                {$where}
                GROUP BY provider
                ORDER BY total_tokens DESC";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $results = $wpdb->get_results($sql, ARRAY_A);

        $providers = [];
        foreach ($results as $row) {
            $providers[$row['provider']] = [
                'tokens'   => (int) $row['total_tokens'],
                'cost'     => (float) $row['total_cost'],
                'requests' => (int) $row['request_count'],
            ];
        }

        return $providers;
    }

    /**
     * Get token usage breakdown by model (per provider).
     *
     * @param string $period Optional period filter.
     * @return array Array of ['provider' => string, 'model' => string, 'tokens' => int, 'cost' => float, 'requests' => int].
     */
    public static function get_usage_by_model($period = '') {
        global $wpdb;

        $where = self::get_period_where($period);
        $sql = "SELECT provider, model,
                       SUM(tokens_used) as total_tokens,
                       SUM(estimated_cost) as total_cost,
                       COUNT(*) as request_count
                FROM {$wpdb->prefix}sentient_ai_logs
                WHERE response_type = 'ai' AND provider != '' AND model != ''
                {$where}
                GROUP BY provider, model
                ORDER BY provider, total_tokens DESC";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return $wpdb->get_results($sql, ARRAY_A);
    }

    /**
     * Get average latency in milliseconds.
     *
     * @param string $period Optional period filter.
     * @return float Average latency.
     */
    public static function get_avg_latency($period = '') {
        global $wpdb;

        $where = self::get_period_where($period);
        $sql = "SELECT COALESCE(AVG(latency_ms), 0) FROM {$wpdb->prefix}sentient_ai_logs WHERE latency_ms > 0 {$where}";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return (float) $wpdb->get_var($sql);
    }

    /**
     * Get daily usage stats for charting.
     *
     * @param int $days Number of days to look back.
     * @return array Array of ['date' => string, 'tokens' => int, 'cost' => float, 'requests' => int].
     */
    public static function get_daily_usage($days = 30) {
        global $wpdb;

        $sql = "SELECT DATE(created_at) as date,
                       SUM(tokens_used) as tokens,
                       SUM(estimated_cost) as cost,
                       COUNT(*) as requests
                FROM {$wpdb->prefix}sentient_ai_logs
                WHERE response_type = 'ai'
                  AND created_at >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
                GROUP BY DATE(created_at)
                ORDER BY date ASC";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return $wpdb->get_results($wpdb->prepare($sql, $days), ARRAY_A);
    }

    /**
     * Get the distribution of visitor languages over a period.
     *
     * @param int $days Number of days to look back.
     * @return array Array of ['language' => code, 'count' => int].
     */
    public static function get_language_distribution($days = 30) {
        global $wpdb;

        $days = max(1, intval($days));
        $table = $wpdb->prefix . 'sentient_ai_logs';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return $wpdb->get_results(
            $wpdb->prepare(
                "SELECT language, COUNT(*) as count
                 FROM {$table}
                 WHERE language != ''
                   AND created_at >= DATE_SUB(CURDATE(), INTERVAL %d DAY)
                 GROUP BY language
                 ORDER BY count DESC",
                $days
            ),
            ARRAY_A
        ) ?: [];
    }

    /**
     * Get log entries with token data for admin table.
     *
     * @param int    $page  Page number.
     * @param int    $per_page Items per page.
     * @param string $period Optional period filter.
     * @return array Array of log entries.
     */
    public static function get_logs_with_usage($page = 1, $per_page = 20, $period = '') {
        global $wpdb;

        $where = self::get_period_where($period);
        $offset = ($page - 1) * $per_page;

        $sql = "SELECT * FROM {$wpdb->prefix}sentient_ai_logs
                WHERE 1=1 {$where}
                ORDER BY created_at DESC
                LIMIT %d OFFSET %d";

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return $wpdb->get_results($wpdb->prepare($sql, $per_page, $offset), ARRAY_A);
    }

    /**
     * Purge logs older than retention period.
     *
     * @param int $days Retention period in days.
     * @return int Number of rows deleted.
     */
    public static function purge_old_logs($days = 90) {
        global $wpdb;

        $sql = $wpdb->prepare(
            "DELETE FROM {$wpdb->prefix}sentient_ai_logs WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)",
            $days
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->query($sql);
    }

    /**
     * Get total log count.
     *
     * @return int Total logs.
     */
    public static function get_total_log_count() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}sentient_ai_logs");
    }

    /**
     * Build WHERE clause for period filtering.
     *
     * @param string $period Period filter.
     * @return string SQL WHERE fragment.
     */
    private static function get_period_where($period) {
        switch ($period) {
            case 'today':
                return "AND DATE(created_at) = CURDATE()";
            case 'week':
                return "AND created_at >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)";
            case 'month':
                return "AND created_at >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)";
            default:
                return '';
        }
    }
}
