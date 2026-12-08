<?php
/**
 * Uninstall Creator Assistant Hub.
 *
 * Removes all plugin data: WordPress options, cached transients, and the
 * Qdrant post_chunk and post_summary collections.
 *
 * Called by WordPress when the user clicks "Delete" in the plugin list —
 * not on deactivation.
 *
 * Hub itself is NOT active when this file runs (WordPress requires deactivation
 * before deletion), so its autoloader and Composer dependencies must be
 * bootstrapped manually before any Hub class can be referenced.
 *
 * @package CreatorAssistantHub
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-plugin.php';
require_once __DIR__ . '/vendor/autoload.php';

use CreatorAssistantHub\Clients\OpenAi_Client;
use CreatorAssistantHub\Clients\Qdrant_Client;
use CreatorAssistantHub\Features\Post_Vectorizer\Post_Chunk;
use CreatorAssistantHub\Features\Post_Vectorizer\Post_Summary;
use CreatorAssistantHub\Features\Settings;
use CreatorAssistantHub\Integrations\Google\Connection;
use CreatorAssistantHub\Utils\Collection_Names;

CreatorAssistantHub\Plugin::autoload_register( 'CreatorAssistantHub', __FILE__ );

// Wrapped in a function so the credentials below stay function-scoped rather
// than leaking into the global namespace.
( function () {
	// Initialise the Qdrant client from the credentials still stored in wp_options
	// so we can delete the remote collections before wiping local settings.
	$qdrant_api_key  = Settings::get( Settings::QDRANT_API_KEY_FIELD );
	$qdrant_endpoint = Settings::get( Settings::QDRANT_ENDPOINT_FIELD );

	if ( $qdrant_api_key && $qdrant_endpoint ) {
		Qdrant_Client::init( $qdrant_api_key, $qdrant_endpoint );
		// Only this install's collections: another WordPress may share the
		// cluster, and the collections of an install that never ran Migration
		// (they carry the old, unnamespaced names) are not necessarily ours.
		Qdrant_Client::delete_collection( Post_Chunk::get_collection_name() );
		Qdrant_Client::delete_collection( Post_Summary::get_collection_name() );
	}

	// Remove the cached payload-index hashes for the deleted collections.
	delete_option( 'creator_assistant_hub_payload_idx_' . Post_Chunk::get_collection_name() );
	delete_option( 'creator_assistant_hub_payload_idx_' . Post_Summary::get_collection_name() );
	delete_option( 'cah_payload_idx_post_chunk' );
	delete_option( 'cah_payload_idx_post_summary' );
	// Hashes of the intermediate collection names: Migration deletes them, but
	// a site may never have completed it, or completed it before it did.
	delete_option( 'creator_assistant_hub_payload_idx_creator_assistant_hub_post_chunk' );
	delete_option( 'creator_assistant_hub_payload_idx_creator_assistant_hub_post_summary' );
	delete_option( 'creator_assistant_hub_prefix_migrated' );
	delete_option( Collection_Names::ID_OPTION );
	delete_transient( 'creator_assistant_hub_prefix_migration_retry' );
	delete_transient( 'creator_assistant_hub_payload_idx_retry' );
	delete_transient( 'creator_assistant_hub_payload_idx_retry_' . Post_Chunk::get_collection_name() );
	delete_transient( 'creator_assistant_hub_payload_idx_retry_' . Post_Summary::get_collection_name() );

	// Before the options go: the transient name depends on the credentials.
	Settings::forget_service_status();

	// Delete the main WordPress option.
	Settings::uninstall_plugin(); // Deletes the creator_assistant_hub_options option.

	// Delete the Google connection (encrypted refresh_token) and its cached access_token.
	Connection::disconnect();

	// Delete the wp_ca_hub_clusters table and its version option, left over
	// from a Hub version prior to the /clusters route becoming a plain
	// dispatcher (Cluster_Store no longer exists — clustering data now lives
	// entirely in creator-assistant-planner's own tables).
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- table name is a hardcoded constant, never user input.
	$wpdb->query( "DROP TABLE IF EXISTS {$wpdb->prefix}ca_hub_clusters" );
	delete_option( 'ca_hub_clusters_db_version' );

	// Flush all OpenAI response-cache transients.
	// The cache group name is derived from the fully-qualified class name:
	// CreatorAssistantHub\Clients\OpenAi_Client → creatorassistanthub_clients_openai_client.
	OpenAi_Client::flush_group();
} )();
