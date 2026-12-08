<?php
/**
 * Removes every option and transient this plugin created.
 *
 * @package Cookie_Consent_Hub
 */

defined( 'WP_UNINSTALL_PLUGIN' ) || exit;

$cchub_options = array(
	'cchub_api_key',
	'cchub_domain_id',
	'cchub_encrypted_data_id',
	'cchub_script_url',
	'cchub_popup_enabled',
	'cchub_popup_region',
	'cchub_popup_side',
	'cchub_script_blocking',
	'cchub_blocking_mode',
	'cchub_connected',
	'cchub_last_synced',
	'cchub_db_version',
	'cchub_setup_complete',
	'cchub_sub_status',
	'cchub_sub_plan',
	'cchub_sub_ends_at',

	// Pre-1.0.0 option names, in case the migration never ran.
	'cch_api_key',
	'cch_domain_id',
	'cch_encrypted_data_id',
	'cch_script_url',
	'cch_popup_enabled',
	'cch_popup_region',
	'cch_popup_side',
	'cch_script_blocking',
	'cch_blocking_mode',
	'cch_connected',
	'cch_last_synced',
);

foreach ( $cchub_options as $cchub_option ) {
	delete_option( $cchub_option );
}

$cchub_transients = array(
	'cchub_api_validation',
	'cchub_settings_cache',
	'cchub_subscription_cache',
	'cchub_activation_redirect',

	'cch_api_validation',
	'cch_settings_cache',
	'cch_subscription_cache',
	'cch_update_check',
);

foreach ( $cchub_transients as $cchub_transient ) {
	delete_transient( $cchub_transient );
}

// Per-user dismissal of the setup notice.
delete_metadata( 'user', 0, 'cchub_setup_notice_dismissed', '', true );
