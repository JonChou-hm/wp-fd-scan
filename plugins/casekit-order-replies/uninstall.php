<?php
/** Best-effort service deletion, then remove all local CaseKit settings. */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

// The pre-release plugin shares classes, options and its service connection.
$casekit_legacy_plugin   = 'casekit-ai-order-replies/casekit-ai-order-replies.php';
$casekit_network_plugins = (array) get_site_option( 'active_sitewide_plugins', array() );
$casekit_legacy_active   = in_array( $casekit_legacy_plugin, (array) get_option( 'active_plugins', array() ), true ) || isset( $casekit_network_plugins[ $casekit_legacy_plugin ] );
$casekit_multisite       = is_multisite();
if ( ! $casekit_multisite && $casekit_legacy_active ) {
	return;
}

if ( ! class_exists( 'CaseKit_Managed', false ) ) {
	require_once __DIR__ . '/includes/class-casekit-managed.php';
}
$casekit_can_disconnect = is_callable( array( 'CaseKit_Managed', 'disconnect' ) );

// Connections and settings belong to each site, even with network activation.
// Preserve a site's data if its active pre-release plugin still relies on it.
$casekit_remove_site_data = static function ( bool $disconnect_remote = true ) use ( $casekit_legacy_plugin, $casekit_can_disconnect ): void {
	if ( in_array( $casekit_legacy_plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
		return;
	}
	if ( $disconnect_remote && $casekit_can_disconnect ) {
		CaseKit_Managed::disconnect();
	}
	delete_option( 'casekit_replies_settings' );
	delete_option( 'casekit_replies_connection' );
	delete_option( 'casekit_replies_ai_settings' );
	delete_transient( 'casekit_replies_plan_state' );
	// Consent is scoped to this site's user options, including on multisite.
	global $wpdb;
	delete_metadata( 'user', 0, $wpdb->get_blog_prefix() . 'casekit_replies_service_consent', '', true );
};

if ( ! $casekit_multisite ) {
	$casekit_remove_site_data();
	return;
}

// Read sites in batches rather than loading the entire network at once.
$casekit_site_offset = 0;
$casekit_connections = array();
do {
	$casekit_sites = get_sites( array(
		'number' => 100,
		'offset' => $casekit_site_offset,
		'orderby' => 'id',
		'order' => 'ASC',
	) );
	foreach ( $casekit_sites as $casekit_site ) {
		$casekit_site_network_plugins = (array) get_network_option( $casekit_site->network_id, 'active_sitewide_plugins', array() );
		if ( isset( $casekit_site_network_plugins[ $casekit_legacy_plugin ] ) ) {
			continue;
		}
		switch_to_blog( (int) $casekit_site->blog_id );
		try {
			if ( in_array( $casekit_legacy_plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
				continue;
			}
			$casekit_connection = get_option( 'casekit_replies_connection', array() );
			if ( is_array( $casekit_connection ) && isset( $casekit_connection['site_id'], $casekit_connection['secret'] ) && is_string( $casekit_connection['site_id'] ) && is_string( $casekit_connection['secret'] ) && preg_match( '/^woo_[a-f0-9]{24}$/', $casekit_connection['site_id'] ) && preg_match( '/^[a-f0-9]{64}$/', $casekit_connection['secret'] ) ) {
				$casekit_connections[] = array(
					'blog_id' => (int) $casekit_site->blog_id,
					'network_id' => (int) $casekit_site->network_id,
					'connection' => array( 'site_id' => $casekit_connection['site_id'], 'secret' => $casekit_connection['secret'] ),
				);
			}
			// Erase every site's local data before a slow service can interrupt cleanup.
			$casekit_remove_site_data( false );
		} finally {
			restore_current_blog();
		}
	}
	$casekit_site_offset += count( $casekit_sites );
} while ( 100 === count( $casekit_sites ) );

// Supply a saved connection in memory only, never restoring deleted secrets
// to the database. Remote account deletion is best effort, as on single sites.
foreach ( $casekit_connections as $casekit_connection_item ) {
	if ( ! $casekit_can_disconnect ) {
		break;
	}
	$casekit_site_network_plugins = (array) get_network_option( $casekit_connection_item['network_id'], 'active_sitewide_plugins', array() );
	if ( isset( $casekit_site_network_plugins[ $casekit_legacy_plugin ] ) ) {
		continue;
	}
	switch_to_blog( $casekit_connection_item['blog_id'] );
	$casekit_provide_connection = static function () use ( $casekit_connection_item ) {
		return $casekit_connection_item['connection'];
	};
	try {
		if ( ! in_array( $casekit_legacy_plugin, (array) get_option( 'active_plugins', array() ), true ) ) {
			add_filter( 'pre_option_casekit_replies_connection', $casekit_provide_connection );
			CaseKit_Managed::disconnect();
		}
	} finally {
		remove_filter( 'pre_option_casekit_replies_connection', $casekit_provide_connection );
		restore_current_blog();
	}
}
unset( $casekit_connections, $casekit_connection_item, $casekit_connection, $casekit_provide_connection );
