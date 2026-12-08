<?php
if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

global $wpdb;

$patterns = array(
	'zerocookiepc\\_%',
	'_transient_zerocookiepc\\_%',
	'_transient_timeout_zerocookiepc\\_%',
);

foreach ( $patterns as $pattern ) {
	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s ESCAPE '\\\\'",
			$pattern
		)
	);
}

delete_option( 'api_base_url' );
delete_option( 'scan_api_base_url' );

$legacy = array(
	'zc_key',
	'zc_billing_secret',
	'zc_plan',
	'zc_remote_state',
	'zc_scan_status',
	'zc_scan_result',
	'zc_last_scan',
	'zc_plugin_options',
);

foreach ( $legacy as $name ) {
	delete_option( $name );
	delete_transient( $name );
}

if ( is_multisite() ) {
	$site_patterns = array(
		'zerocookiepc\\_%',
		'_site_transient_zerocookiepc\\_%',
		'_site_transient_timeout_zerocookiepc\\_%',
	);

	foreach ( $site_patterns as $pattern ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM {$wpdb->sitemeta} WHERE meta_key LIKE %s ESCAPE '\\\\'",
				$pattern
			)
		);
	}

	delete_site_option( 'api_base_url' );
	delete_site_option( 'scan_api_base_url' );
}
