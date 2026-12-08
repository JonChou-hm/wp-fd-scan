<?php
/**
 * Uninstall cleanup.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/includes/class-myobserver-network-identifiers.php';

delete_option( 'myobserver_network_settings_initialized' );
delete_option( 'myobserver_network_vektor_settings' );
delete_option( 'myobserver_network_management_api_key' );
delete_option( 'myobserver_network_embeddings_provider' );
delete_option( 'myobserver_network_chat_provider' );
delete_option( 'myobserver_network_openai_api_key' );
delete_option( 'myobserver_network_claude_api_key' );
delete_option( 'myobserver_network_claude_embeddings_url' );
delete_option( 'myobserver_network_use_separate_llm_keys' );
delete_option( 'myobserver_network_llm_chat_provider' );
delete_option( 'myobserver_network_llm_chat_model' );
delete_option( 'myobserver_network_llm_chat_api_key' );
delete_option( 'myobserver_network_embedding_api_key' );
delete_option( 'myobserver_network_agent_settings' );
delete_option( 'myobserver_network_openai_embedding_model' );
delete_option( 'myobserver_network_claude_chat_model' );
delete_option( 'myobserver_network_claude_embedding_model' );

$myobserver_network_legacy_option_keys = array(
	'settings_initialized',
	'vektor_settings',
	'management_api_key',
	'embeddings_provider',
	'chat_provider',
	'openai_api_key',
	'claude_api_key',
	'claude_embeddings_url',
	'use_separate_llm_keys',
	'llm_chat_provider',
	'llm_chat_model',
	'llm_chat_api_key',
	'embedding_api_key',
	'agent_settings',
	'openai_embedding_model',
	'claude_chat_model',
	'claude_embedding_model',
);

foreach ( $myobserver_network_legacy_option_keys as $myobserver_network_legacy_option_key ) {
	$myobserver_network_legacy_option_name = MyObserver_Network_Identifiers::legacy_option_name( $myobserver_network_legacy_option_key );
	if ( '' !== $myobserver_network_legacy_option_name ) {
		delete_option( $myobserver_network_legacy_option_name );
	}
}

$myobserver_network_upload = wp_upload_dir();
if ( ! empty( $myobserver_network_upload['basedir'] ) ) {
	$myobserver_network_dir = trailingslashit( $myobserver_network_upload['basedir'] ) . 'myobserver-network';
	if ( file_exists( $myobserver_network_dir ) ) {
		$myobserver_network_files = array(
			trailingslashit( $myobserver_network_dir ) . 'log-buffer.jsonl',
			trailingslashit( $myobserver_network_dir ) . 'network-archive.jsonl',
			trailingslashit( $myobserver_network_dir ) . 'analysis-index.json',
		);
		foreach ( $myobserver_network_files as $myobserver_network_file ) {
			if ( file_exists( $myobserver_network_file ) ) {
				wp_delete_file( $myobserver_network_file );
			}
		}
	}
}
