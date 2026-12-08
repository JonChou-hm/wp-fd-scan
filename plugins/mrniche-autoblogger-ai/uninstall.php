<?php
/**
 * Uninstall cleanup for MrNiche Autoblogger AI.
 *
 * Runs only on full plugin DELETE (not deactivate). Removes the log table
 * and every option the plugin created. Generated posts and their provenance
 * post-meta (_oaib_generated, _oaib_version, _oaib_lite, _oaib_schemas,
 * _oaib_featured_image) are deliberately KEPT — they are the user's content;
 * deleting a plugin should never delete articles.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) { exit; }

global $wpdb;

// Fixed table identifier (constant + WP-managed prefix) — cannot use a
// placeholder; schema-change query at uninstall time needs no caching.
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.SchemaChange,WordPress.DB.PreparedSQL.InterpolatedNotPrepared
$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}oaib_logs" );

$oaib_options = [
    'oaib_openai_api_key',
    'oaib_openai_gpt_model',
    'oaib_openai_selected_author',
    'oaib_openai_system_prompt',
    'oaib_openai_title_prompt',
    'oaib_openai_article_generation_prompt',
    'oaib_openai_image_prompt',
    'oaib_image_generation_api',
    'oaib_publish_mode',
    'oaib_lite_counter',
];

foreach ( $oaib_options as $oaib_opt ) {
    delete_option( $oaib_opt );
}
