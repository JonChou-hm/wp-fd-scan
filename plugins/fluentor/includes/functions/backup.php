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
 * Functions — Elementor backup, restore, encode/decode, and download
 *
 * @package Fluentor
 */

/**
 * Creates a backup of the Elementor data for a specific post.
 * Stores backups in post meta, keeping the configured retention count.
 *
 * @param int $post_id The ID of the post.
 * @param array $data The Elementor data array to back up.
 * @return bool True on success, false on failure.
 */
function fluentor_create_elementor_backup($post_id, $data)
{
    // Basic validation
    if (!$post_id || !is_array($data)) {
        $error_msg = sprintf(
            /* translators: 1: Post ID, 2: Data type */
            esc_html__('Backup Error: Invalid Post ID (%1$s) or Data type (%2$s) for backup.', 'fluentor'),
            esc_html($post_id),
            esc_html(gettype($data))
        );
        fluentor_add_debug_log($error_msg, 'ERROR', ['post_id' => $post_id, 'data_type' => gettype($data)]);
        error_log('Fluentor ' . $error_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
        return false;
    }

    $backups = get_post_meta($post_id, fluentor_get_backup_meta_key(), true);
    if (!is_array($backups)) {
        $backups = [];
    }

    // Add timestamp and data to the backup entry
    $backup = [
        'timestamp' => current_time('mysql', 1), // Store as GMT timestamp string
        'data'      => $data // Store the raw PHP array
    ];

    // Add the new backup to the beginning of the array
    array_unshift($backups, $backup);

    // Keep only the configured number of backups.
    $backups = array_slice($backups, 0, fluentor_get_backup_retention_limit());

    // Update the post meta. update_post_meta handles serialization automatically.
    // It returns meta_id on success, true if value unchanged, false on failure.
    $result = update_post_meta($post_id, fluentor_get_backup_meta_key(), $backups);

    if ($result === false) {
        $error_msg = sprintf(
            /* translators: %s: Post ID */
            esc_html__('Backup Error: update_post_meta failed for Post ID %s.', 'fluentor'),
            esc_html($post_id)
        );
        fluentor_add_debug_log($error_msg, 'ERROR', ['post_id' => $post_id]);
        error_log('Fluentor ' . $error_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
    }

    return $result !== false;
}


/**
 * Retrieves all stored backups for a specific post from post meta.
 *
 * @param int $post_id The ID of the post.
 * @return array An array of backups (each an array with 'timestamp' and 'data'), or an empty array if none found.
 */
function fluentor_get_elementor_backups($post_id)
{
    $backups = get_post_meta($post_id, fluentor_get_backup_meta_key(), true);
    // Ensure it's an array before returning
    return is_array($backups) ? $backups : [];
}


/**
 * Returns the number of stored backups for a post.
 *
 * @param int $post_id The post ID.
 * @return int
 */
function fluentor_get_post_backup_count($post_id)
{
    return count(fluentor_get_elementor_backups($post_id));
}


/**
 * Decode Elementor JSON into a PHP array.
 *
 * @param mixed $raw_meta Raw meta value from the database.
 * @return array|null
 */
function fluentor_decode_elementor_data($raw_meta)
{
    if (!is_string($raw_meta) || $raw_meta === '' || $raw_meta === '[]') {
        return null;
    }

    $data = json_decode($raw_meta, true);
    if (is_string($data)) {
        $data = json_decode($data, true);
    }

    return is_array($data) ? $data : null;
}


/**
 * Encode Elementor data safely for storage or export.
 *
 * @param mixed $data Data to encode.
 * @param array $log_context Optional debug context.
 * @return string|false
 */
function fluentor_encode_elementor_data($data, $log_context = [])
{
    $encoded = wp_json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_IGNORE);

    if ($encoded === false) {
        $error_message = sprintf(
            /* translators: %s: JSON error message */
            __('JSON encoding failed: %s', 'fluentor'),
            function_exists('json_last_error_msg') ? json_last_error_msg() : __('Unknown JSON error', 'fluentor')
        );
        fluentor_add_debug_log($error_message, 'ERROR', $log_context);
        error_log('Fluentor ' . $error_message); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
        return false;
    }

    return $encoded;
}


/**
 * Restores Elementor data from a specific backup version.
 *
 * @param int $post_id The ID of the post.
 * @param int $backup_index The index of the backup to restore (0 is the latest).
 * @return bool True on success, false on failure.
 */
function fluentor_restore_elementor_backup($post_id, $backup_index = 0)
{
    $backups = fluentor_get_elementor_backups($post_id);

    // Check if the requested backup index exists
    if (isset($backups[$backup_index]) && isset($backups[$backup_index]['data'])) {
        $backup_data = $backups[$backup_index]['data'];

        // Ensure backup data is actually an array before proceeding
        if (!is_array($backup_data)) {
            $error_msg = sprintf(
                /* translators: 1: Post ID, 2: Backup Index */
                esc_html__('Restore Error: Invalid backup data format (not an array) for Post ID %1$s, Index %2$s.', 'fluentor'),
                esc_html($post_id),
                esc_html($backup_index)
            );
            fluentor_add_debug_log($error_msg, 'ERROR', ['post_id' => $post_id, 'index' => $backup_index]);
            error_log('Fluentor ' . $error_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
            return false;
        }

        // Update the main Elementor data post meta
        // json_encode converts the PHP array back to a JSON string suitable for Elementor
        // wp_slash handles potential slashes before DB insertion
        $encoded_backup_data = fluentor_encode_elementor_data($backup_data, ['post_id' => $post_id, 'operation' => 'restore_backup']);
        if ($encoded_backup_data === false) {
            return false;
        }

        $update_result = update_post_meta($post_id, '_elementor_data', wp_slash($encoded_backup_data));

        if ($update_result === false) {
            $db_error = $GLOBALS['wpdb']->last_error;
            $error_msg = sprintf(
                /* translators: 1: Post ID, 2: Database Error */
                esc_html__('Restore Error: Failed to update post meta for Post ID %1$s. DB Error: %2$s', 'fluentor'),
                esc_html($post_id),
                esc_html($db_error)
            );
            fluentor_add_debug_log($error_msg, 'ERROR', ['post_id' => $post_id, 'db_error' => $db_error]);
            error_log('Fluentor ' . $error_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
            return false;
        }

        // Clear Elementor Cache after successful restore
        if (fluentor_clear_elementor_cache_for_post($post_id)) {
            $log_msg = sprintf(
                /* translators: %s: Post ID */
                esc_html__('Elementor cache cleared after restore for Post ID %s.', 'fluentor'),
                esc_html($post_id)
            );
            fluentor_add_debug_log($log_msg, 'INFO', ['post_id' => $post_id]);
            error_log('Fluentor Restore Info: ' . $log_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
        }
        return true; // Restore successful
    } else {
        $error_msg = sprintf(
            /* translators: 1: Backup Index, 2: Post ID */
            esc_html__('Restore Error: Backup index %1$s not found or invalid for Post ID %2$s.', 'fluentor'),
            esc_html($backup_index),
            esc_html($post_id)
        );
        fluentor_add_debug_log($error_msg, 'ERROR', ['post_id' => $post_id, 'index' => $backup_index]);
        error_log('Fluentor ' . $error_msg); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Fallback logging; primary logging goes through fluentor_add_debug_log().
    }

    return false; // Backup index not found or other failure
}



/**
 * Handles the backup download request early in the WP load.
 */
function fluentor_handle_backup_download()
{
    // Check if the download action is triggered and nonce is set
    if (! isset($_GET['action']) || $_GET['action'] !== 'download_backup' || ! isset($_GET['fluentor_download_nonce'])) {
        return; // Not our action
    }

    // Verify nonce
    if (! wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['fluentor_download_nonce'])), 'fluentor_download_backup_action')) {
        fluentor_add_debug_log("Backup Download Error: Nonce verification failed on admin_init.", 'ERROR');
        // Optionally add a wp_die() here or redirect with an error message, but returning might be less disruptive
        // wp_die( __( 'Security check failed.', 'fluentor' ), __( 'Nonce Error', 'fluentor' ), 403 );
        return;
    }

    // Check capability
    if (! current_user_can('manage_options')) {
        fluentor_add_debug_log("Backup Download Error: Permission denied on admin_init.", 'ERROR', ['user_id' => get_current_user_id()]);
        wp_die(esc_html__('You do not have sufficient permissions to access this feature.', 'fluentor'), esc_html__('Permission Denied', 'fluentor'), 403);
        exit; // Exit is redundant after wp_die but good practice
    }

    fluentor_add_debug_log("Initiating Backup Download (via admin_init)...", 'INFO');

    // --- Gather Data (Same logic as before) ---
    // phpcs:disable WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Backup export scans every post carrying the plugin's backup meta key; a meta lookup is required.
    $posts_with_backup = get_posts([
        'post_type'      => 'any',
        'post_status'    => 'any',
        'posts_per_page' => -1,
        'meta_query'     => [[
            'key'     => fluentor_get_backup_meta_key(),
            'compare' => 'EXISTS'
        ]],
        'fields'         => 'ids'
    ]);
    // phpcs:enable WordPress.DB.SlowDBQuery.slow_db_query_meta_query

    $export_data = [];
    $processed_count = 0;

    foreach ($posts_with_backup as $post_id) {
        $post = get_post($post_id);
        if (! $post) {
            fluentor_add_debug_log("Backup Download: Skipped Post - Post not found.", 'WARN', ['post_id' => $post_id]);
            continue;
        }

        $backups = fluentor_get_elementor_backups($post_id);
        if (! empty($backups) && is_array($backups)) {
            $export_data[] = [
                'post_id'    => $post_id,
                'post_title' => $post->post_title,
                'post_type'  => $post->post_type,
                'backups'    => $backups
            ];
            $processed_count++;
        } else {
            fluentor_add_debug_log("Backup Download: No valid backup meta found for Post.", 'DEBUG', ['post_id' => $post_id]);
        }
    }

    // --- Prepare and Send File ---
    if (empty($export_data)) {
        fluentor_add_debug_log("Backup Download: No data to export (checked on admin_init).", 'INFO');
        // Redirect back with an error message instead of trying to output headers
        $redirect_url = add_query_arg(['page' => 'fluentor', 'fluentor_notice' => 'no_backup_data'], admin_url('admin.php'));
        wp_safe_redirect(esc_url_raw($redirect_url));
        exit;
    } else {
        $filename = 'elementor-text-replacer-backups-' . gmdate('Ymd-His') . '.json';
        fluentor_add_debug_log("Backup Download: Exporting posts (via admin_init).", 'INFO', ['count' => $processed_count, 'filename' => $filename]);

        // Set headers to force download
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Pragma: no-cache');
        header('Expires: 0');

        $json_export = fluentor_encode_elementor_data($export_data, ['operation' => 'backup_export', 'count' => $processed_count]);
        if ($json_export === false) {
            wp_die(esc_html__('Unable to generate the backup export file because JSON encoding failed.', 'fluentor'), esc_html__('Export Error', 'fluentor'), 500);
        }

        // Output the JSON data (deliberately unescaped: it is a JSON file download, HTML-escaping would corrupt it).
        echo $json_export; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON download payload must not be HTML-escaped.
        exit; // IMPORTANT: Stop script execution after sending the file
    }
}
