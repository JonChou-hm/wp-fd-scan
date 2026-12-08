<?php

/**
 * General Helper Functions
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

if (!defined('FLUENTOR_DEFAULT_MAX_BACKUPS')) {
    define('FLUENTOR_DEFAULT_MAX_BACKUPS', 5);
}

if (!defined('FLUENTOR_DEFAULT_DEBUG_LOG_RETENTION')) {
    define('FLUENTOR_DEFAULT_DEBUG_LOG_RETENTION', 5000);
}

if (!defined('FLUENTOR_DEFAULT_HISTORY_LOG_RETENTION')) {
    define('FLUENTOR_DEFAULT_HISTORY_LOG_RETENTION', 5000);
}


/**
 * Functions — Debug logging, replacement logging, and cache clearing
 *
 * @package Fluentor
 */

/**
 * Clear Elementor caches for a specific post.
 *
 * @param int $post_id The post ID.
 * @return bool True if the cache clear routine ran without exception, false otherwise.
 */
function fluentor_clear_elementor_cache_for_post($post_id)
{
    if (!class_exists('Elementor\Plugin')) {
        return false;
    }

    try {
        $elementor = Elementor\Plugin::$instance;

        if (isset($elementor->files_manager) && method_exists($elementor->files_manager, 'clear_cache')) {
            $elementor->files_manager->clear_cache();
        }

        if (isset($elementor->posts_css_manager)) {
            if (method_exists($elementor->posts_css_manager, 'clear_cache_for_post')) {
                $elementor->posts_css_manager->clear_cache_for_post($post_id);
            } elseif (class_exists('\Elementor\Core\Files\CSS\Post') && method_exists('\Elementor\Core\Files\CSS\Post', 'create')) {
                $css_file = \Elementor\Core\Files\CSS\Post::create($post_id);
                if (method_exists($css_file, 'delete')) {
                    $css_file->delete();
                }
            }
        }

        if (function_exists('fluentor_clear_elementor_theme_builder_conditions_cache')) {
            fluentor_clear_elementor_theme_builder_conditions_cache('elementor_cache_clear_for_post', (int) $post_id);
        }

        return true;
    } catch (Exception $e) {
        fluentor_add_debug_log('Error clearing Elementor cache.', 'WARN', ['post_id' => $post_id, 'error' => $e->getMessage()]);
        error_log('Fluentor Cache Clear Warning: ' . $e->getMessage()); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
        return false;
    }
}


/**
 * Checks if a given string is a valid PHP PCRE regex pattern.
 *
 * @param string $pattern The pattern to check (should NOT include delimiters like /.../).
 * @return bool True if valid, false otherwise.
 */
function fluentor_is_valid_regex($pattern)
{
    // An empty pattern is not considered a valid pattern for searching
    if ($pattern === null || $pattern === '') {
        return false;
    }

    return @preg_match(fluentor_build_regex_pattern($pattern), '') !== false;
}


/**
 * Logs a replacement action to the custom history table.
 *
 * @param int    $user_id       ID of the user performing the action.
 * @param int    $post_id       ID of the post being modified.
 * @param string $post_title    Title of the post.
 * @param string $search        The search term used.
 * @param string $replace       The replacement term used.
 * @param string $search_mode   The search mode used ('partial', 'exact', 'regex').
 * @param int    $changes_made  Number of instances replaced in this operation for this post.
 * @param bool   $is_bulk       Whether this was part of a bulk operation.
 */
function fluentor_log_replacement($user_id, $post_id, $post_title, $search, $replace, $search_mode, $changes_made, $is_bulk = false)
{
    global $wpdb;
    $table_name = fluentor_get_history_table_name();

    // Basic validation: Ensure essential data is present and changes were made
    if (empty($user_id) || empty($post_id) || $changes_made <= 0) {
        $log_msg = sprintf(
            /* translators: 1: User ID, 2: Post ID, 3: Changes Made */
            esc_html__('History Log Skipped: Missing data or zero changes. User: %1$s, Post: %2$s, Changes: %3$d', 'fluentor'),
            esc_html($user_id),
            esc_html($post_id),
            intval($changes_made)
        );
        fluentor_add_debug_log($log_msg, 'WARN', [
            'user_id' => $user_id,
            'post_id' => $post_id,
            'changes_made' => $changes_made
        ]);
        error_log('Fluentor Log Error: ' . $log_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
        return; // Don't log if no changes were made or data is missing
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Direct insert into the plugin-owned history-log table; log writes are not cacheable.
    $result = $wpdb->insert(
        $table_name,
        [
            'timestamp'      => current_time('mysql', 1), // Use GMT time for consistency
            'user_id'        => $user_id,
            'post_id'        => $post_id,
            'post_title'     => $post_title,
            'search_term'    => $search,       // Store potentially long terms
            'replace_term'   => $replace,     // Store potentially long terms
            'search_mode'    => $search_mode,
            'bulk_operation' => $is_bulk ? 1 : 0,
            'changes_made'   => $changes_made
        ],
        [ // Specify data formats for security/correctness
            '%s', // timestamp (string)
            '%d', // user_id (integer)
            '%d', // post_id (integer)
            '%s', // post_title (string)
            '%s', // search_term (string)
            '%s', // replace_term (string)
            '%s', // search_mode (string)
            '%d', // bulk_operation (integer)
            '%d'  // changes_made (integer)
        ]
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery

    if ($result === false) {
        $db_error = $wpdb->last_error;
        $error_msg = sprintf(
            /* translators: %s: Database error message */
            esc_html__('History Log Error: Failed to insert record into DB. Error: %s', 'fluentor'),
            esc_html($db_error)
        );
        fluentor_add_debug_log($error_msg, 'ERROR', ['db_error' => $db_error]);
        error_log('Fluentor Log Error: ' . $error_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
    } else {
        $log_msg = sprintf(
            /* translators: 1: Post ID, 2: Changes Made */
            esc_html__('History Log Success: Record added for Post ID %1$s. Changes: %2$d', 'fluentor'),
            esc_html($post_id),
            intval($changes_made)
        );
        fluentor_add_debug_log($log_msg, 'INFO', ['post_id' => $post_id, 'changes' => $changes_made]);
        fluentor_prune_log_table($table_name, fluentor_get_history_log_retention_limit());
    }
}


/**
 * Adds a message to the persistent debug log table if logging is enabled.
 *
 * @param string $message The log message.
 * @param string $level   The log level (e.g., 'DEBUG', 'INFO', 'WARN', 'ERROR').
 * @param mixed  $context Optional context data (e.g., post ID, action, relevant variables). Will be JSON encoded.
 */
function fluentor_add_debug_log($message, $level = 'INFO', $context = null)
{
    $logging_enabled = get_option('fluentor_enable_persistent_debug_log', false);
    $write_php_debug_log = defined('WP_DEBUG_LOG') && WP_DEBUG_LOG;

    if (!$logging_enabled && !$write_php_debug_log) {
        return;
    }

    $allowed_levels = ['DEBUG', 'INFO', 'WARN', 'ERROR', 'CRITICAL'];
    $log_level = in_array(strtoupper($level), $allowed_levels) ? strtoupper($level) : 'INFO';
    $context_json = ($context !== null) ? wp_json_encode($context, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE) : null;
    $fingerprint = md5($log_level . '|' . (string) $message . '|' . (string) $context_json);
    if (!isset($GLOBALS['fluentor_request_log_fingerprints']) || !is_array($GLOBALS['fluentor_request_log_fingerprints'])) {
        $GLOBALS['fluentor_request_log_fingerprints'] = [];
    }
    if (isset($GLOBALS['fluentor_request_log_fingerprints'][$fingerprint])) {
        return;
    }
    $GLOBALS['fluentor_request_log_fingerprints'][$fingerprint] = true;

    $php_log_line = $message . ($context_json ? ' ' . $context_json : '');

    if ($write_php_debug_log) {
        error_log($php_log_line); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Verbose PHP debug log writes are gated behind WP_DEBUG_LOG.
    }

    if (!$logging_enabled) {
        return;
    }

    global $wpdb;
    $table_name = fluentor_get_debug_log_table_name();
    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Direct insert into the plugin-owned debug-log table; log writes are not cacheable.
    $inserted = $wpdb->insert(
        $table_name,
        [
            'timestamp' => current_time('mysql', 1),
            'log_level' => $log_level,
            'message'   => $message,
            'context'   => $context_json,
        ],
        [
            '%s',
            '%s',
            '%s',
            '%s',
        ]
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery

    if ($inserted !== false) {
        fluentor_prune_log_table($table_name, fluentor_get_debug_log_retention_limit());
    }
}


/**
 * Build a safe PCRE pattern from a user-supplied regex body.
 *
 * @param string $pattern_body Regex body without delimiters.
 * @param string $flags Optional PCRE flags.
 * @return string
 */
function fluentor_build_regex_pattern($pattern_body, $flags = '')
{
    $pattern_body = (string) $pattern_body;
    $flags = preg_replace('/[^a-zA-Z]/', '', (string) $flags);
    $candidate_delimiters = ['~', '#', '%', '!', ';', '`', '@'];
    $delimiter = '~';

    foreach ($candidate_delimiters as $candidate_delimiter) {
        if (strpos($pattern_body, $candidate_delimiter) === false) {
            $delimiter = $candidate_delimiter;
            break;
        }
    }

    if (strpos($pattern_body, $delimiter) !== false) {
        $pattern_body = str_replace($delimiter, '\\' . $delimiter, $pattern_body);
    }

    return $delimiter . $pattern_body . $delimiter . $flags;
}


/**
 * Prune a plugin-owned log table to the latest retained rows.
 *
 * @param string $table_name Table name.
 * @param int    $limit Maximum rows to keep.
 * @return void
 */
function fluentor_prune_log_table($table_name, $limit)
{
    global $wpdb;

    $limit = max(1, (int) $limit);
    if (!preg_match('/^[A-Za-z0-9_]+$/', (string) $table_name)) {
        return;
    }

    // $table_name is a plugin-owned identifier validated against /^[A-Za-z0-9_]+$/ above;
    // table identifiers cannot be passed through $wpdb->prepare() (WP < 6.2).
    // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
    $total_rows = (int) $wpdb->get_var("SELECT COUNT(id) FROM {$table_name}");
    if ($total_rows <= $limit) {
        return;
    }

    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$table_name} WHERE id NOT IN (
                SELECT id FROM (
                    SELECT id FROM {$table_name} ORDER BY id DESC LIMIT %d
                ) retained_rows
            )",
            $limit
        )
    );
    // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter
}
