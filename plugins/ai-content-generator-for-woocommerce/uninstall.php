<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) exit;
delete_option( 'wtofe_chatgpt_api_key' );
delete_option( 'wtofe_ai_debug_mode' );
delete_option( 'wtofe_ai_setup_completed' );
delete_option( 'wtofe_ai_title_tokens_raised' );

/**
 * Features list
 * Add/remove feature keys as needed
 */
$wtofe_features = array(
	'title',
	'description',
	'short_description',
	'tags',
	'brands',
	'chatbot',
);

/**
 * Delete feature-based options
 */
foreach ( $wtofe_features as $wtofe_feature_key ) {

	$wtofe_tokens_option = 'wtofe_ai_max_tokens_' . $wtofe_feature_key;
	$wtofe_temp_option   = 'wtofe_ai_temperature_' . $wtofe_feature_key;

	delete_option( $wtofe_tokens_option );
	delete_option( $wtofe_temp_option );
}

// Chatbot cleanup.
require_once plugin_dir_path( __FILE__ ) . 'includes/chatbot/class-ai-content-generator-chatbot-db.php';
AI_Content_Generator_Chatbot_DB::drop_table();

delete_option( 'wtofe_chatbot_enabled' );
delete_option( 'wtofe_chatbot_name' );
delete_option( 'wtofe_chatbot_avatar_url' );
delete_option( 'wtofe_chatbot_primary_color' );
delete_option( 'wtofe_chatbot_bubble_color' );
delete_option( 'wtofe_chatbot_text_color' );
delete_option( 'wtofe_chatbot_welcome_message' );
delete_option( 'wtofe_chatbot_placeholder' );
delete_option( 'wtofe_chatbot_model' );
delete_option( 'wtofe_chatbot_pages' );
delete_option( 'wtofe_chatbot_max_history_days' );
delete_option( 'wtofe_chatbot_allow_guests' );
delete_option( 'wtofe_chatbot_admin_bubble' );

delete_option( 'wtofe_review_summary_enabled' );
delete_option( 'wtofe_review_summary_min_reviews' );
delete_option( 'wtofe_review_summary_regen_interval' );
delete_option( 'wtofe_review_summary_max_reviews' );
delete_option( 'wtofe_review_summary_max_words' );
delete_option( 'wtofe_ai_model_review_summary' );

// Bulk actions: per-user batch lists and stop reasons.
delete_metadata( 'user', 0, '_wtofe_bulk_batches', '', true );
global $wpdb;
// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- one-off cleanup of dynamically named options.
$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s", $wpdb->esc_like( 'wtofe_bulk_abort_' ) . '%' ) );