<?php
/** Notify the central install registry when Postora is removed. */
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

wp_clear_scheduled_hook( 'postora_weekly_install_heartbeat' );

$state = get_option( 'postora_usage_state', array() );
$version = ( is_array( $state ) && ! empty( $state['version'] ) ) ? (string) $state['version'] : '2.0.8';
global $wp_version;
wp_remote_post(
	'https://shopifywpplugins.online/wp-json/pih/v1/ping',
	array(
		'timeout' => 3,
		'body'    => array(
			'product'     => 'postora-export-for-docx',
			'event'       => 'uninstall',
			'site_url'    => home_url(),
			'version'     => $version,
			'wp_version'  => isset( $wp_version ) ? $wp_version : '',
			'php_version' => PHP_VERSION,
			'locale'      => get_locale(),
		),
	)
);

delete_option( 'postora_usage_sharing' ); // Remove the legacy opt-in setting.
delete_option( 'postora_usage_state' );
delete_option( 'postora_usage_last_result' );
delete_transient( 'postora_usage_backoff' );
