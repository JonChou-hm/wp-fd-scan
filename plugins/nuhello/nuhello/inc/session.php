<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_REST_SESSION_ROUTE = '/session';

function nuhello_session_rest_url() {
	return rest_url( NUHELLO_REST_NAMESPACE . NUHELLO_REST_SESSION_ROUTE );
}

function nuhello_register_session_route() {
	register_rest_route(
		NUHELLO_REST_NAMESPACE,
		NUHELLO_REST_SESSION_ROUTE,
		array(
			'methods'             => 'POST',
			'callback'            => 'nuhello_rotate_session',
			'permission_callback' => 'nuhello_can_manage_rest',
		)
	);
}
add_action( 'rest_api_init', 'nuhello_register_session_route' );

function nuhello_rotate_session() {
	if ( ! nuhello_refresh_session() ) {
		return new WP_Error( 'nuhello_session_expired', __( 'Session could not be renewed.', 'nuhello' ), array( 'status' => 401 ) );
	}

	return array( 'token' => nuhello_auth_token() );
}
