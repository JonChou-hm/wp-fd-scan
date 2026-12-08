<?php
/**
 * Mozzeno Logger
 * Comprehensive logging system with multiple levels
 *
 * @package Mozzeno_WooCommerce
 */

if (!defined('ABSPATH')) {
    exit;
}

class Mozzeno_Logger {
    
    const LEVEL_DEBUG = 'DEBUG';
    const LEVEL_INFO = 'INFO';
    const LEVEL_WARNING = 'WARNING';
    const LEVEL_ERROR = 'ERROR';
    const LEVEL_CRITICAL = 'CRITICAL';
    
    /**
     * Log debug message
     *
     * @param string $message
     * @param array $context
     */
    public static function debug($message, $context = array()) {
        self::log(self::LEVEL_DEBUG, $message, $context);
    }
    
    /**
     * Log info message
     *
     * @param string $message
     * @param array $context
     */
    public static function info($message, $context = array()) {
        self::log(self::LEVEL_INFO, $message, $context);
    }
    
    /**
     * Log warning message
     *
     * @param string $message
     * @param array $context
     */
    public static function warning($message, $context = array()) {
        self::log(self::LEVEL_WARNING, $message, $context);
    }
    
    /**
     * Log error message
     *
     * @param string $message
     * @param array $context
     */
    public static function error($message, $context = array()) {
        self::log(self::LEVEL_ERROR, $message, $context);
    }
    
    /**
     * Log critical message
     *
     * @param string $message
     * @param array $context
     */
    public static function critical($message, $context = array()) {
        self::log(self::LEVEL_CRITICAL, $message, $context);
    }
    
    /**
     * Log message to database
     *
     * @param string $level
     * @param string $message
     * @param array $context
     */
    private static function log($level, $message, $context = array()) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'mozzeno_log';
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery
        $wpdb->insert(
            $table_name,
            array(
                'level'          => $level,
                'message'        => $message,
                'context'        => !empty($context) ? wp_json_encode($context) : null,
                'id_transaction' => isset($context['transaction_id']) ? $context['transaction_id'] : null,
                'id_cart'        => isset($context['cart_id']) ? $context['cart_id'] : null,
                'id_order'       => isset($context['order_id']) ? $context['order_id'] : null,
                'created_at'     => current_time('mysql'),
            ),
            array('%s', '%s', '%s', '%d', '%d', '%d', '%s')
        );
        
    }
    
    /**
     * Get logs with filters
     *
     * @param array $args
     * @return array
     */
    public static function get_logs($args = array()) {
        global $wpdb;

        $defaults = array(
            'level' => '',
            'limit' => 50,
            'offset' => 0,
            'order' => 'DESC',
        );

        $args = wp_parse_args($args, $defaults);

        // Validate and sanitize order parameter (security)
        $args['order'] = strtoupper($args['order']);
        if (!in_array($args['order'], array('ASC', 'DESC'), true)) {
            $args['order'] = 'DESC';
        }

        // Validate and sanitize limit and offset (security)
        $args['limit'] = absint($args['limit']);
        $args['offset'] = absint($args['offset']);

        // Ensure reasonable limits
        if ($args['limit'] < 1 || $args['limit'] > 1000) {
            $args['limit'] = 50;
        }

        $is_asc = ('ASC' === $args['order']);
        $log_table = $wpdb->prefix . 'mozzeno_log';

        if (!empty($args['level'])) {
            if ($is_asc) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                return $wpdb->get_results(
                    $wpdb->prepare(
                        'SELECT * FROM %i WHERE level = %s ORDER BY created_at ASC LIMIT %d OFFSET %d',
                        $log_table,
                        $args['level'],
                        $args['limit'],
                        $args['offset']
                    )
                );
            }

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE level = %s ORDER BY created_at DESC LIMIT %d OFFSET %d',
                    $log_table,
                    $args['level'],
                    $args['limit'],
                    $args['offset']
                )
            );
        }

        if ($is_asc) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return $wpdb->get_results(
                $wpdb->prepare(
                    'SELECT * FROM %i WHERE 1=1 ORDER BY created_at ASC LIMIT %d OFFSET %d',
                    $log_table,
                    $args['limit'],
                    $args['offset']
                )
            );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $wpdb->get_results(
            $wpdb->prepare(
                'SELECT * FROM %i WHERE 1=1 ORDER BY created_at DESC LIMIT %d OFFSET %d',
                $log_table,
                $args['limit'],
                $args['offset']
            )
        );
    }
    
    /**
     * Get log count
     *
     * @param string $level
     * @return int
     */
    public static function get_log_count($level = '') {
        global $wpdb;

        $log_table = $wpdb->prefix . 'mozzeno_log';

        if (!empty($level)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            return (int) $wpdb->get_var(
                $wpdb->prepare(
                    'SELECT COUNT(*) FROM %i WHERE level = %s',
                    $log_table,
                    $level
                )
            );
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (int) $wpdb->get_var(
            $wpdb->prepare(
                'SELECT COUNT(*) FROM %i',
                $log_table
            )
        );
    }
    
    /**
     * Clear old logs (older than 30 days)
     */
    public static function clear_old_logs() {
        global $wpdb;

        $log_table = $wpdb->prefix . 'mozzeno_log';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM %i WHERE created_at < DATE_SUB(NOW(), INTERVAL %d DAY)',
                $log_table,
                30
            )
        );
    }
    
    /**
     * Clear all logs
     */
    public static function clear_all_logs() {
        global $wpdb;

        $log_table = $wpdb->prefix . 'mozzeno_log';

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query(
            $wpdb->prepare(
                'DELETE FROM %i WHERE id_log >= %d',
                $log_table,
                0
            )
        );
    }
}
