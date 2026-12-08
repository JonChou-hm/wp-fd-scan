<?php
/**
 * Uninstall: remove every option and transient, then tell Falco the site is
 * gone (best effort). Published articles are left untouched: they belong to
 * the site. On a multisite network every site is cleaned before any call.
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

if ( ! defined( 'FALCO_API_URL' ) ) {
	define( 'FALCO_API_URL', 'https://app.askfalco.com/api' );
}

/** Cleans the current site. Returns the site key it had, or ''. */
function falco_uninstall_site() {
	$key = (string) get_option( 'falco_site_key', '' );
	delete_option( 'falco_content_key_hash' );
	delete_option( 'falco_site_key' );
	delete_option( 'falco_agent' );
	delete_option( 'falco_llms_enabled' );
	delete_transient( 'falco_pending_connect' );
	delete_transient( 'falco_status_cache' );
	return $key;
}

$falco_keys = array();
if ( is_multisite() ) {
	foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $falco_blog_id ) {
		switch_to_blog( (int) $falco_blog_id );
		$falco_keys[] = falco_uninstall_site();
		restore_current_blog();
	}
} else {
	$falco_keys[] = falco_uninstall_site();
}

// Every site is clean: now tell Falco, about ten seconds in all.
$falco_stop = time() + 10;
foreach ( array_filter( $falco_keys ) as $falco_key ) {
	if ( time() >= $falco_stop ) {
		break;
	}
	wp_remote_request( FALCO_API_URL . '/wp/connection', array(
		'method'  => 'DELETE',
		'timeout' => 4,
		'headers' => array( 'X-Falco-Site-Key' => $falco_key ),
	) );
}
