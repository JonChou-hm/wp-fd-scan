<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_CONNECT_ACTION = 'nuhello_connect';
const NUHELLO_DISCONNECT_ACTION = 'nuhello_disconnect';
const NUHELLO_CALLBACK_ACTION = 'nuhello_connect_callback';
const NUHELLO_OPTION_CONNECT_KEY = 'nuhello_connect_key';
const NUHELLO_OPTION_CONNECT_STARTED = 'nuhello_connect_started_at';
const NUHELLO_CONNECT_KEY_LENGTH = 20;
const NUHELLO_CONNECT_TTL = 900;
const NUHELLO_CAPABILITY = 'manage_options';
const NUHELLO_CONNECT_STATUS_BUSY = 'busy';

function nuhello_admin_page_url() {
	return admin_url( 'admin.php?page=' . NUHELLO_MENU_SLUG );
}

function nuhello_action_url( $action ) {
	return add_query_arg(
		array(
			'action'   => $action,
			'_wpnonce' => wp_create_nonce( $action ),
		),
		admin_url( 'admin-post.php' )
	);
}

function nuhello_callback_url() {
	return add_query_arg( '_wpnonce', wp_create_nonce( NUHELLO_CALLBACK_ACTION ), nuhello_admin_page_url() );
}

function nuhello_connect_status() {
	if ( ! isset( $_GET['_wpnonce'], $_GET['connect'] ) ) {
		return '';
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), NUHELLO_CALLBACK_ACTION ) ) {
		return '';
	}

	return sanitize_key( wp_unslash( $_GET['connect'] ) );
}

function nuhello_authorize_url( $key ) {
	return add_query_arg(
		array(
			'wpKey'    => rawurlencode( $key ),
			'callback' => rawurlencode( nuhello_callback_url() ),
			'site'     => rawurlencode( get_site_url() ),
			'wpEmail'  => rawurlencode( wp_get_current_user()->user_email ),
		),
		nuhello_app_base() . '/connect'
	);
}

function nuhello_start_connect() {
	nuhello_assert_can_manage();
	check_admin_referer( NUHELLO_CONNECT_ACTION );

	$key = wp_generate_password( NUHELLO_CONNECT_KEY_LENGTH, false );
	update_option( NUHELLO_OPTION_CONNECT_KEY, $key, false );
	update_option( NUHELLO_OPTION_CONNECT_STARTED, time(), false );

	add_filter( 'allowed_redirect_hosts', 'nuhello_allow_app_redirect' );
	wp_safe_redirect( nuhello_authorize_url( $key ) );
	exit;
}

function nuhello_allow_app_redirect( $hosts ) {
	$hosts[] = wp_parse_url( nuhello_app_base(), PHP_URL_HOST );
	return $hosts;
}
add_action( 'admin_post_' . NUHELLO_CONNECT_ACTION, 'nuhello_start_connect' );

function nuhello_finish_connect() {
	$identifier = nuhello_read_identifier();
	if ( '' === $identifier ) {
		return;
	}

	$session = nuhello_decode_identifier( $identifier );
	if ( null === $session ) {
		nuhello_redirect_with_status( 'expired' );
	}

	$result = nuhello_api_request(
		array(
			'method' => 'POST',
			'path'   => '/wordpress-plugin/validate-session',
			'body'   => array(
				'email' => $session['email'],
				'key'   => $session['key'],
			),
		)
	);

	if ( empty( $result['accessToken'] ) || empty( $result['refreshToken'] ) ) {
		nuhello_fail_connect( 'failed' );
	}

	nuhello_store_session( $result );
	nuhello_redirect_with_status( 'connected' );
}
add_action( 'admin_init', 'nuhello_finish_connect' );

function nuhello_fail_connect( $status ) {
	nuhello_forget_pending_connect();
	nuhello_redirect_with_status( $status );
}

function nuhello_disconnect() {
	nuhello_assert_can_manage();
	check_admin_referer( NUHELLO_DISCONNECT_ACTION );

	$lock = nuhello_claim_store_lock();
	if ( null === $lock ) {
		nuhello_redirect_with_status( NUHELLO_CONNECT_STATUS_BUSY );
	}

	nuhello_revoke_remote_connection();
	nuhello_clear_session();
	nuhello_release_store_lock( $lock );
	nuhello_redirect_with_status( 'disconnected' );
}
add_action( 'admin_post_' . NUHELLO_DISCONNECT_ACTION, 'nuhello_disconnect' );

function nuhello_read_identifier() {
	if ( ! current_user_can( NUHELLO_CAPABILITY ) ) {
		return '';
	}

	if ( ! isset( $_GET['_wpnonce'], $_GET['page'], $_GET['identifier'] ) ) {
		return '';
	}

	if ( ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), NUHELLO_CALLBACK_ACTION ) ) {
		return '';
	}

	if ( NUHELLO_MENU_SLUG !== sanitize_key( wp_unslash( $_GET['page'] ) ) ) {
		return '';
	}

	return sanitize_text_field( wp_unslash( $_GET['identifier'] ) );
}

function nuhello_decode_identifier( $identifier ) {
	$decoded = json_decode( (string) base64_decode( $identifier, true ), true );
	$email   = isset( $decoded['email'] ) ? sanitize_email( $decoded['email'] ) : '';
	$key     = isset( $decoded['key'] ) ? sanitize_text_field( $decoded['key'] ) : '';

	if ( '' === $email || ! nuhello_is_pending_key( $key ) ) {
		return null;
	}

	return array(
		'email' => $email,
		'key'   => $key,
	);
}

function nuhello_is_pending_key( $key ) {
	$pending = (string) get_option( NUHELLO_OPTION_CONNECT_KEY, '' );
	$started = (int) get_option( NUHELLO_OPTION_CONNECT_STARTED, 0 );

	if ( '' === $key || '' === $pending || ! hash_equals( $pending, $key ) ) {
		return false;
	}

	return time() - $started < NUHELLO_CONNECT_TTL;
}

function nuhello_store_session( $result ) {
	$user = nuhello_map_user( $result['user'] ?? array() );

	if ( ! nuhello_is_connected_account( $user['email'] ) ) {
		nuhello_forget_chatbot_choice();
	}

	update_option( NUHELLO_OPTION_TOKEN, sanitize_text_field( $result['accessToken'] ), false );
	update_option( NUHELLO_OPTION_REFRESH_TOKEN, sanitize_text_field( $result['refreshToken'] ?? '' ), false );
	update_option( NUHELLO_OPTION_USER, $user, false );
	nuhello_forget_pending_connect();
}

function nuhello_is_connected_account( $email ) {
	$connected = nuhello_connected_user();
	if ( null === $connected ) {
		return false;
	}

	return $connected['email'] === $email;
}

function nuhello_forget_pending_connect() {
	delete_option( NUHELLO_OPTION_CONNECT_KEY );
	delete_option( NUHELLO_OPTION_CONNECT_STARTED );
}

function nuhello_map_user( $user ) {
	return array(
		'email'    => sanitize_email( $user['email'] ?? '' ),
		'fullName' => sanitize_text_field( $user['fullName'] ?? '' ),
		'picture'  => esc_url_raw( $user['picture'] ?? '' ),
	);
}

function nuhello_connected_user() {
	$user = get_option( NUHELLO_OPTION_USER, array() );
	return is_array( $user ) && ! empty( $user['email'] ) ? $user : null;
}

function nuhello_revoke_remote_connection() {
	if ( ! nuhello_is_connected() ) {
		return;
	}

	nuhello_api_request(
		array(
			'method' => 'POST',
			'path'   => '/wordpress-plugin/disconnect',
			'body'   => array( 'website' => get_site_url() ),
		)
	);
}

function nuhello_clear_session() {
	nuhello_forget_store_key();
	delete_option( NUHELLO_OPTION_TOKEN );
	delete_option( NUHELLO_OPTION_REFRESH_TOKEN );
	delete_option( NUHELLO_OPTION_USER );
	delete_option( NUHELLO_OPTION_WIDGET_ENABLED );
	nuhello_forget_embed();
	nuhello_forget_chatbot_choice();
	nuhello_forget_pending_connect();
}

function nuhello_assert_can_manage() {
	if ( current_user_can( NUHELLO_CAPABILITY ) ) {
		return;
	}
	wp_die( esc_html__( 'You are not allowed to manage the nuhello connection.', 'nuhello' ), esc_html__( 'Forbidden', 'nuhello' ), array( 'response' => 403 ) );
}

function nuhello_redirect_with_status( $status ) {
	wp_safe_redirect( add_query_arg( 'connect', $status, nuhello_callback_url() ) );
	exit;
}
