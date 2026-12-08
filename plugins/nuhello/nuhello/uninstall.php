<?php

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

require_once __DIR__ . '/nuhello.php';

const NUHELLO_UNINSTALL_OPTION_PREFIXES = array(
	'nuhello_',
	'_transient_nuhello_',
	'_transient_timeout_nuhello_',
);

function nuhello_uninstall_store_key() {
	if ( ! nuhello_is_connected() ) {
		nuhello_forget_store_key();
		return;
	}

	nuhello_revoke_store_access();
}

function nuhello_uninstall_options() {
	global $wpdb;

	foreach ( NUHELLO_UNINSTALL_OPTION_PREFIXES as $prefix ) {
		$wpdb->query(
			$wpdb->prepare(
				"DELETE FROM `$wpdb->options` WHERE `option_name` LIKE %s",
				$wpdb->esc_like( $prefix ) . '%'
			)
		);
	}

	nuhello_forget_options_cache();
}

function nuhello_uninstall_site() {
	nuhello_uninstall_store_key();
	nuhello_revoke_remote_connection();
	nuhello_uninstall_options();
}

function nuhello_uninstall() {
	if ( ! is_multisite() ) {
		nuhello_uninstall_site();
		return;
	}

	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $site_id ) {
		switch_to_blog( $site_id );
		nuhello_uninstall_site();
		restore_current_blog();
	}
}

nuhello_uninstall();
