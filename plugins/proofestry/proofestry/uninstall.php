<?php
/**
 * Remove the plugin's data when it is deleted: its options and the per-file records. The files themselves are never touched.
 *
 * @package Proofestry
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

foreach ( array( 'api_key', 'clean_uploads', 'scan_uploads', 'block_high_risk', 'provider_name', 'system_name', 'system_version', 'default_profile', 'privacy_media', 'check_provenance', 'check_redactions', 'timestamp_uploads', 'snapshot_links', 'show_badge', 'ledger_id', 'ledger_token', 'queue', 'log', 'pause_until', 'key_problem' ) as $proofestry_option ) {
	delete_option( 'proofestry_' . $proofestry_option );
}
delete_post_meta_by_key( '_proofestry_clean' );
delete_post_meta_by_key( '_proofestry_scan' );
delete_post_meta_by_key( '_proofestry_mark' );
foreach ( array( '_proofestry_privacy', '_proofestry_prov', '_proofestry_redact', '_proofestry_ts', '_proofestry_snapshots' ) as $proofestry_meta ) {
	delete_post_meta_by_key( $proofestry_meta );
}
foreach ( array( 'clean', 'mark', 'scan_file', 'redactions', 'provenance', 'privacy', 'timestamp' ) as $proofestry_kind ) {
	delete_post_meta_by_key( '_proofestry_job_' . $proofestry_kind );
	delete_post_meta_by_key( '_proofestry_failed_' . $proofestry_kind );
}
wp_clear_scheduled_hook( 'proofestry_tick' );
