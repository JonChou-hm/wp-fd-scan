<?php

/**
 * Multilingual — Translation job and backup persistence
 *
 * @package Fluentor
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Record a translation job row.
 *
 * @param array $job Job payload.
 * @return int
 */
function fluentor_insert_translation_job(array $job)
{
    global $wpdb;

    $defaults = [
        'created_at' => current_time('mysql', 1),
        'updated_at' => current_time('mysql', 1),
        'user_id' => get_current_user_id(),
        'source_post_id' => 0,
        'target_post_id' => null,
        'source_language' => '',
        'target_language' => '',
        'provider' => fluentor_get_multilingual_settings()['provider'],
        'status' => 'pending',
        'translation_mode' => 'draft',
        'diff_summary' => null,
        'error_message' => null,
        'source_signature' => null,
    ];

    $job = wp_parse_args($job, $defaults);

    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Direct insert into the plugin-owned translation-jobs table; job writes are not cacheable.
    $wpdb->insert(
        fluentor_get_translation_jobs_table_name(),
        $job,
        ['%s', '%s', '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%s', '%s', '%s', '%s']
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery

    return (int) $wpdb->insert_id;
}


/**
 * Update a translation job row.
 *
 * @param int   $job_id Job ID.
 * @param array $data Update data.
 * @return bool
 */
function fluentor_update_translation_job($job_id, array $data)
{
    global $wpdb;
    $data['updated_at'] = current_time('mysql', 1);

    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Direct update of a plugin-owned translation-job row; writes are not cacheable.
    return false !== $wpdb->update(
        fluentor_get_translation_jobs_table_name(),
        $data,
        ['id' => (int) $job_id]
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery
}


/**
 * Store a target backup payload before overwrite.
 *
 * @param int    $source_post_id Source post ID.
 * @param int    $target_post_id Target post ID.
 * @param string $target_language Target language.
 * @param array  $payload Target payload.
 * @return int
 */
function fluentor_store_translation_backup($source_post_id, $target_post_id, $target_language, array $payload)
{
    global $wpdb;

    // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Direct insert of a translation-backup payload into the plugin-owned table; write-once, not cacheable.
    $wpdb->insert(
        fluentor_get_translation_backups_table_name(),
        [
            'created_at' => current_time('mysql', 1),
            'user_id' => get_current_user_id(),
            'source_post_id' => (int) $source_post_id,
            'target_post_id' => (int) $target_post_id,
            'target_language' => sanitize_key($target_language),
            'payload' => wp_json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ],
        ['%s', '%d', '%d', '%d', '%s', '%s']
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery

    return (int) $wpdb->insert_id;
}


/**
 * Fetch recent translation jobs.
 *
 * @param int $limit Number of rows.
 * @return array
 */
function fluentor_get_recent_translation_jobs($limit = 20)
{
    global $wpdb;
    $limit = max(1, (int) $limit);
    // Table name is a plugin-controlled identifier; identifiers cannot be prepare() placeholders.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
    $jobs = $wpdb->get_results(
        $wpdb->prepare(
            'SELECT * FROM ' . fluentor_get_translation_jobs_table_name() . ' ORDER BY created_at DESC LIMIT %d',
            $limit
        ),
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
    return $jobs;
}


/**
 * Fetch one translation job row by ID.
 *
 * @param int $job_id Job ID.
 * @return array|null
 */
function fluentor_get_translation_job($job_id)
{
    global $wpdb;
    $job_id = absint($job_id);
    if ($job_id <= 0) {
        return null;
    }

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
    $job = $wpdb->get_row(
        $wpdb->prepare(
            'SELECT * FROM ' . fluentor_get_translation_jobs_table_name() . ' WHERE id = %d LIMIT 1',
            $job_id
        ),
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
    return is_array($job) ? $job : null;
}


/**
 * Fetch translation jobs that were left incomplete (pending/running) so a batch
 * can be resumed after a page reload or tab close.
 *
 * @param int $limit Max rows.
 * @return array
 */
function fluentor_get_incomplete_translation_jobs($limit = 100)
{
    global $wpdb;
    $limit = max(1, min(500, (int) $limit));

    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
    $jobs = $wpdb->get_results(
        $wpdb->prepare(
            'SELECT * FROM ' . fluentor_get_translation_jobs_table_name()
                . " WHERE status IN ('pending','running') ORDER BY id ASC LIMIT %d",
            $limit
        ),
        ARRAY_A
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared
    return is_array($jobs) ? $jobs : [];
}


/**
 * Get the maximum number of translation job rows to retain.
 *
 * @return int
 */
function fluentor_get_translation_jobs_retention_limit()
{
    $default = (int) apply_filters('fluentor_default_translation_jobs_retention', 1000);

    return fluentor_get_integer_limit_option('fluentor_translation_jobs_retention_limit', $default);
}


/**
 * Delete translation job rows beyond the configured retention limit.
 *
 * Keeps the newest $limit rows (ordered by created_at with id as a tiebreaker)
 * and removes older rows in a single prepared DELETE.
 *
 * @return int Number of rows deleted.
 */
function fluentor_prune_translation_jobs()
{
    global $wpdb;

    $table_name = fluentor_get_translation_jobs_table_name();
    if (!fluentor_table_exists($table_name)) {
        return 0;
    }

    $limit = fluentor_get_translation_jobs_retention_limit();

    // Table name is a plugin-controlled identifier; identifiers cannot be prepare() placeholders.
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    $deleted = (int) $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$table_name} WHERE id NOT IN (
                SELECT id FROM (
                    SELECT id FROM {$table_name} ORDER BY created_at DESC, id DESC LIMIT %d
                ) retained_rows
            )",
            $limit
        )
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared

    return $deleted;
}


/**
 * WP-Cron callback: prune the translation jobs table.
 *
 * @return void
 */
function fluentor_run_translation_jobs_cron()
{
    $deleted = fluentor_prune_translation_jobs();

    if (function_exists('fluentor_add_debug_log')) {
        fluentor_add_debug_log('Pruned translation jobs table via cron.', 'INFO', ['deleted' => $deleted]);
    }
}
add_action('fluentor_prune_translation_jobs_cron', 'fluentor_run_translation_jobs_cron');


/**
 * Lightweight probabilistic prune of the translation jobs table.
 *
 * Runs on admin requests with a 5% roll so the table does not grow unbounded
 * on sites where WP-Cron never fires; returns early without work most of the time.
 *
 * @return void
 */
function fluentor_maybe_prune_translation_jobs_opportunistic()
{
    if (!is_admin() || wp_rand(1, 100) > 5) {
        return;
    }

    fluentor_prune_translation_jobs();
}
add_action('admin_init', 'fluentor_maybe_prune_translation_jobs_opportunistic', 5);
