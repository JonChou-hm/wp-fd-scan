<?php
/**
 * Removes the plugin's settings and cached file when it's deleted.
 *
 * @package LLMsLedger
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// A connected site tells LLMs Ledger to forget its token, like the Disconnect button (best effort, never blocks).
$llms_ledger_connection = get_option( 'llms_ledger_connection', array() );
if ( is_array( $llms_ledger_connection ) && ! empty( $llms_ledger_connection['token'] ) ) {
	wp_remote_request(
		untrailingslashit( (string) apply_filters( 'llms_ledger_service_url', 'https://llmsledger.com' ) ) . '/api/v1/plugin/connection',
		array(
			'method'   => 'DELETE',
			'timeout'  => 3,
			'blocking' => false,
			'headers'  => array( 'Authorization' => 'Bearer ' . $llms_ledger_connection['token'] ),
		)
	);
}

delete_option( 'llms_ledger_settings' );
delete_transient( 'llms_ledger_txt' );
delete_transient( 'llms_ledger_activation_redirect' );
delete_transient( 'llms_ledger_served_by' );
delete_transient( 'llms_ledger_robots' );
delete_option( 'llms_ledger_connection' );
delete_option( 'llms_ledger_crawlers' );
delete_option( 'llms_ledger_bot_visits' );
wp_clear_scheduled_hook( 'llms_ledger_refresh_status' );
