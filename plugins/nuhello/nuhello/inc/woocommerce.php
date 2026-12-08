<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_REST_STORE_ROUTE = '/store';
const NUHELLO_OPTION_STORE_KEY_ID = 'nuhello_store_key_id';
const NUHELLO_STORE_KEY_DESCRIPTION = 'nuhello (read only)';
const NUHELLO_STORE_KEY_PERMISSIONS = 'read';
const NUHELLO_STORE_SCOPES = array( 'orders' );
const NUHELLO_TRUNCATED_KEY_LENGTH = -7;
const NUHELLO_OPTION_STORE_LOCK = 'nuhello_store_lock';
const NUHELLO_MAX_API_ATTEMPTS_PER_CALL = 3;
const NUHELLO_STORE_LOCK_SLACK = 15;
const NUHELLO_STORE_LOCK_TTL = NUHELLO_MAX_API_ATTEMPTS_PER_CALL * NUHELLO_REQUEST_TIMEOUT + NUHELLO_STORE_LOCK_SLACK;
const NUHELLO_STORE_LOCK_TOKEN_LENGTH = 20;
const NUHELLO_LOCK_CLAIMED = 1;
const NUHELLO_OPTIONS_CACHE_GROUP = 'options';
const NUHELLO_STATUS_CONFLICT = 409;
const NUHELLO_NO_STORE_KEY = 0;

function nuhello_store_rest_url() {
	return rest_url( NUHELLO_REST_NAMESPACE . NUHELLO_REST_STORE_ROUTE );
}

function nuhello_is_woocommerce_active() {
	return class_exists( 'WooCommerce' );
}

function nuhello_store_key_id() {
	return (int) get_option( NUHELLO_OPTION_STORE_KEY_ID, 0 );
}

function nuhello_api_keys_table() {
	global $wpdb;
	return $wpdb->prefix . 'woocommerce_api_keys';
}

function nuhello_issue_store_key() {
	global $wpdb;

	$consumer_key    = 'ck_' . wc_rand_hash();
	$consumer_secret = 'cs_' . wc_rand_hash();

	$inserted = $wpdb->insert(
		nuhello_api_keys_table(),
		array(
			'user_id'         => get_current_user_id(),
			'description'     => NUHELLO_STORE_KEY_DESCRIPTION,
			'permissions'     => NUHELLO_STORE_KEY_PERMISSIONS,
			'consumer_key'    => wc_api_hash( $consumer_key ),
			'consumer_secret' => $consumer_secret,
			'truncated_key'   => substr( $consumer_key, NUHELLO_TRUNCATED_KEY_LENGTH ),
		),
		array( '%d', '%s', '%s', '%s', '%s', '%s' )
	);

	if ( false === $inserted ) {
		return null;
	}

	return array(
		'keyId'          => (int) $wpdb->insert_id,
		'consumerKey'    => $consumer_key,
		'consumerSecret' => $consumer_secret,
	);
}

function nuhello_delete_store_key( $key_id ) {
	global $wpdb;

	if ( NUHELLO_NO_STORE_KEY >= $key_id ) {
		return;
	}

	$wpdb->delete( nuhello_api_keys_table(), array( 'key_id' => $key_id ), array( '%d' ) );
}

function nuhello_forget_store_key() {
	nuhello_delete_store_key( nuhello_store_key_id() );
	delete_option( NUHELLO_OPTION_STORE_KEY_ID );
}

function nuhello_forget_options_cache() {
	wp_cache_delete( NUHELLO_OPTION_STORE_LOCK, NUHELLO_OPTIONS_CACHE_GROUP );
	wp_cache_delete( 'alloptions', NUHELLO_OPTIONS_CACHE_GROUP );
}

function nuhello_insert_store_lock( $handle ) {
	global $wpdb;

	$wpdb->query(
		$wpdb->prepare(
			"INSERT IGNORE INTO `$wpdb->options` ( `option_name`, `option_value`, `autoload` ) VALUES ( %s, %s, 'no' )",
			NUHELLO_OPTION_STORE_LOCK,
			$handle
		)
	);

	if ( NUHELLO_LOCK_CLAIMED !== $wpdb->rows_affected ) {
		return null;
	}

	nuhello_forget_options_cache();
	return $handle;
}

function nuhello_claim_store_lock() {
	$handle  = time() . ':' . wp_generate_password( NUHELLO_STORE_LOCK_TOKEN_LENGTH, false );
	$claimed = nuhello_insert_store_lock( $handle );

	if ( null !== $claimed ) {
		return $claimed;
	}

	return nuhello_steal_stale_store_lock( $handle );
}

function nuhello_held_store_lock() {
	global $wpdb;

	return $wpdb->get_var(
		$wpdb->prepare(
			"SELECT `option_value` FROM `$wpdb->options` WHERE `option_name` = %s",
			NUHELLO_OPTION_STORE_LOCK
		)
	);
}

function nuhello_is_stale_lock( $held ) {
	$claimed_at = (int) strtok( (string) $held, ':' );
	return time() - $claimed_at >= NUHELLO_STORE_LOCK_TTL;
}

function nuhello_steal_stale_store_lock( $handle ) {
	global $wpdb;

	$held = nuhello_held_store_lock();
	if ( null === $held ) {
		return nuhello_insert_store_lock( $handle );
	}

	if ( ! nuhello_is_stale_lock( $held ) ) {
		return null;
	}

	$wpdb->query(
		$wpdb->prepare(
			"UPDATE `$wpdb->options` SET `option_value` = %s WHERE `option_name` = %s AND `option_value` = %s",
			$handle,
			NUHELLO_OPTION_STORE_LOCK,
			$held
		)
	);

	if ( NUHELLO_LOCK_CLAIMED !== $wpdb->rows_affected ) {
		return null;
	}

	nuhello_forget_options_cache();
	return $handle;
}

function nuhello_release_store_lock( $handle ) {
	global $wpdb;

	$wpdb->query(
		$wpdb->prepare(
			"DELETE FROM `$wpdb->options` WHERE `option_name` = %s AND `option_value` = %s",
			NUHELLO_OPTION_STORE_LOCK,
			$handle
		)
	);

	nuhello_forget_options_cache();
}

function nuhello_store_access_path() {
	return '/woocommerce/store-access?website=' . rawurlencode( get_site_url() );
}

function nuhello_read_store_access() {
	return nuhello_api_request(
		array(
			'method' => 'GET',
			'path'   => nuhello_store_access_path(),
		)
	);
}

function nuhello_send_store_key( $key ) {
	return nuhello_api_request(
		array(
			'method' => 'POST',
			'path'   => '/woocommerce/store-access',
			'body'   => array(
				'website'        => get_site_url(),
				'consumerKey'    => $key['consumerKey'],
				'consumerSecret' => $key['consumerSecret'],
				'grantedScopes'  => NUHELLO_STORE_SCOPES,
			),
		)
	);
}

function nuhello_store_key_exists() {
	global $wpdb;

	$key_id = nuhello_store_key_id();
	if ( NUHELLO_NO_STORE_KEY >= $key_id ) {
		return false;
	}

	$table = nuhello_api_keys_table();

	return null !== $wpdb->get_var(
		$wpdb->prepare( "SELECT `key_id` FROM %i WHERE `key_id` = %d", $table, $key_id )
	);
}

function nuhello_store_state( $access ) {
	$is_granted = is_array( $access ) && ! empty( $access['hasStoredKey'] ) && nuhello_store_key_exists();

	return array(
		'isWooCommerceActive' => nuhello_is_woocommerce_active(),
		'hasStoredKey'        => $is_granted,
		'grantedScopes'       => $is_granted ? ( $access['grantedScopes'] ?? array() ) : array(),
		'lastSyncedAt'        => $is_granted ? ( $access['lastSyncedAt'] ?? null ) : null,
	);
}

function nuhello_register_store_route() {
	register_rest_route(
		NUHELLO_REST_NAMESPACE,
		NUHELLO_REST_STORE_ROUTE,
		array(
			array(
				'methods'             => 'GET',
				'callback'            => 'nuhello_get_store_state',
				'permission_callback' => 'nuhello_can_manage_rest',
			),
			array(
				'methods'             => 'POST',
				'callback'            => 'nuhello_connect_store',
				'permission_callback' => 'nuhello_can_manage_rest',
			),
			array(
				'methods'             => 'DELETE',
				'callback'            => 'nuhello_disconnect_store',
				'permission_callback' => 'nuhello_can_manage_rest',
			),
		)
	);
}
add_action( 'rest_api_init', 'nuhello_register_store_route' );

function nuhello_get_store_state() {
	if ( ! nuhello_is_woocommerce_active() || ! nuhello_is_connected() ) {
		return nuhello_store_state( null );
	}

	return nuhello_store_state( nuhello_read_store_access() );
}

function nuhello_connect_store() {
	if ( ! nuhello_is_woocommerce_active() ) {
		return new WP_Error( 'nuhello_no_woocommerce', __( 'WooCommerce is not active on this site.', 'nuhello' ), array( 'status' => NUHELLO_STATUS_BAD_REQUEST ) );
	}

	$lock = nuhello_claim_store_lock();
	if ( null === $lock ) {
		return nuhello_store_busy_error();
	}

	$state = nuhello_replace_store_key();
	nuhello_release_store_lock( $lock );

	return $state;
}

function nuhello_store_busy_error() {
	return new WP_Error(
		'nuhello_store_busy',
		__( 'Another store change is already in progress on this site.', 'nuhello' ),
		array( 'status' => NUHELLO_STATUS_CONFLICT )
	);
}

function nuhello_replace_store_key() {
	$replaced_key_id = nuhello_store_key_id();

	$key = nuhello_issue_store_key();
	if ( null === $key ) {
		return new WP_Error( 'nuhello_store_key_failed', __( 'Could not create a WooCommerce key on this site.', 'nuhello' ), array( 'status' => NUHELLO_STATUS_BAD_REQUEST ) );
	}

	$access = nuhello_send_store_key( $key );
	if ( ! is_array( $access ) ) {
		nuhello_delete_store_key( $key['keyId'] );
		return new WP_Error( 'nuhello_store_connect_failed', __( 'nuhello could not read this store with the new key.', 'nuhello' ), array( 'status' => NUHELLO_STATUS_BAD_REQUEST ) );
	}

	update_option( NUHELLO_OPTION_STORE_KEY_ID, $key['keyId'], false );
	nuhello_delete_store_key( $replaced_key_id );

	return nuhello_store_state( $access );
}

function nuhello_disconnect_store() {
	$lock = nuhello_claim_store_lock();
	if ( null === $lock ) {
		return nuhello_store_busy_error();
	}

	$state = nuhello_revoke_store_access();
	nuhello_release_store_lock( $lock );

	return $state;
}

function nuhello_revoke_store_access() {
	nuhello_forget_store_key();

	$access = nuhello_api_request(
		array(
			'method' => 'POST',
			'path'   => '/woocommerce/store-access/revoke',
			'body'   => array( 'website' => get_site_url() ),
		)
	);

	return nuhello_store_state( $access );
}
