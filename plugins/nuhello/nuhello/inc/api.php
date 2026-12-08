<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_OPTION_TOKEN = 'nuhello_auth_token';
const NUHELLO_OPTION_REFRESH_TOKEN = 'nuhello_refresh_token';
const NUHELLO_OPTION_USER = 'nuhello_user';
const NUHELLO_OPTION_ORGANIZATION = 'nuhello_organization_id';
const NUHELLO_OPTION_BOT = 'nuhello_selected_bot';

const NUHELLO_DEFAULT_API_BASE = 'https://core-api.nuhello.com/api/v1';
const NUHELLO_DEFAULT_APP_BASE = 'https://dashboard.nuhello.com';
const NUHELLO_TRUSTED_DOMAIN = 'nuhello.com';
const NUHELLO_PRODUCTION_ENVIRONMENT = 'production';
const NUHELLO_HTTPS_SCHEME = 'https';
const NUHELLO_REQUEST_TIMEOUT = 15;
const NUHELLO_STATUS_OK = 200;
const NUHELLO_STATUS_REDIRECT = 300;
const NUHELLO_STATUS_UNAUTHORIZED = 401;

function nuhello_api_base() {
	return nuhello_configured_endpoint( 'NUHELLO_API_BASE', NUHELLO_DEFAULT_API_BASE );
}

function nuhello_app_base() {
	return nuhello_configured_endpoint( 'NUHELLO_APP_BASE', NUHELLO_DEFAULT_APP_BASE );
}

function nuhello_configured_endpoint( $constant_name, $fallback ) {
	if ( ! defined( $constant_name ) ) {
		return $fallback;
	}

	$endpoint = untrailingslashit( (string) constant( $constant_name ) );
	return nuhello_is_trusted_endpoint( $endpoint ) ? $endpoint : $fallback;
}

function nuhello_is_trusted_endpoint( $url ) {
	if ( ! nuhello_is_production_site() ) {
		return '' !== $url;
	}

	return nuhello_is_nuhello_host( nuhello_https_host( $url ) );
}

function nuhello_is_production_site() {
	return NUHELLO_PRODUCTION_ENVIRONMENT === wp_get_environment_type();
}

function nuhello_https_host( $url ) {
	$parts = wp_parse_url( $url );
	if ( ! is_array( $parts ) || str_contains( $url, '\\' ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
		return '';
	}

	$is_https = NUHELLO_HTTPS_SCHEME === ( $parts['scheme'] ?? '' );
	return $is_https && isset( $parts['host'] ) ? strtolower( $parts['host'] ) : '';
}

function nuhello_is_nuhello_host( $host ) {
	return NUHELLO_TRUSTED_DOMAIN === $host || str_ends_with( $host, '.' . NUHELLO_TRUSTED_DOMAIN );
}

function nuhello_auth_token() {
	return (string) get_option( NUHELLO_OPTION_TOKEN, '' );
}

function nuhello_refresh_token() {
	return (string) get_option( NUHELLO_OPTION_REFRESH_TOKEN, '' );
}

function nuhello_organization_id() {
	return (string) get_option( NUHELLO_OPTION_ORGANIZATION, '' );
}

function nuhello_selected_bot() {
	return (string) get_option( NUHELLO_OPTION_BOT, '' );
}

function nuhello_forget_chatbot_choice() {
	delete_option( NUHELLO_OPTION_ORGANIZATION );
	delete_option( NUHELLO_OPTION_BOT );
}

function nuhello_is_connected() {
	return '' !== nuhello_auth_token();
}

function nuhello_request_headers() {
	$headers = array( 'Content-Type' => 'application/json; charset=utf-8' );

	$token = nuhello_auth_token();
	if ( '' !== $token ) {
		$headers['Authorization'] = 'Bearer ' . $token;
	}

	$organization_id = nuhello_organization_id();
	if ( '' !== $organization_id ) {
		$headers['x-organization-id'] = $organization_id;
	}

	return $headers;
}

function nuhello_send_request( $payload ) {
	$args = array(
		'method'  => $payload['method'],
		'headers' => nuhello_request_headers(),
		'timeout' => NUHELLO_REQUEST_TIMEOUT,
	);

	if ( isset( $payload['body'] ) ) {
		$args['body']        = wp_json_encode( $payload['body'] );
		$args['data_format'] = 'body';
	}

	return wp_remote_request( nuhello_api_base() . $payload['path'], $args );
}

function nuhello_api_request( $payload ) {
	$response  = nuhello_send_request( $payload );
	$can_retry = ! isset( $payload['allow_retry'] ) || true === $payload['allow_retry'];

	if ( $can_retry && nuhello_is_unauthorized( $response ) && nuhello_refresh_session() ) {
		$payload['allow_retry'] = false;
		$response               = nuhello_send_request( $payload );
	}

	return nuhello_read_payload( $response );
}

function nuhello_is_unauthorized( $response ) {
	if ( is_wp_error( $response ) ) {
		return false;
	}

	return NUHELLO_STATUS_UNAUTHORIZED === (int) wp_remote_retrieve_response_code( $response );
}

function nuhello_expire_session() {
	delete_option( NUHELLO_OPTION_TOKEN );
	delete_option( NUHELLO_OPTION_REFRESH_TOKEN );
	delete_option( NUHELLO_OPTION_USER );
	nuhello_forget_chatbot_choice();
}

function nuhello_refresh_session() {
	$refresh_token = nuhello_refresh_token();
	if ( '' === $refresh_token ) {
		nuhello_expire_session();
		return false;
	}

	$response = wp_remote_post(
		nuhello_api_base() . '/auth/session/refresh',
		array(
			'headers'     => array( 'Content-Type' => 'application/json; charset=utf-8' ),
			'timeout'     => NUHELLO_REQUEST_TIMEOUT,
			'body'        => wp_json_encode( array( 'refreshToken' => $refresh_token ) ),
			'data_format' => 'body',
		)
	);

	$payload = nuhello_read_payload( $response );
	if ( ! is_array( $payload ) || empty( $payload['token'] ) ) {
		nuhello_expire_session();
		return false;
	}

	update_option( NUHELLO_OPTION_TOKEN, sanitize_text_field( $payload['token'] ), false );
	if ( ! empty( $payload['refreshToken'] ) ) {
		update_option( NUHELLO_OPTION_REFRESH_TOKEN, sanitize_text_field( $payload['refreshToken'] ), false );
	}

	return true;
}

function nuhello_read_payload( $response ) {
	if ( is_wp_error( $response ) ) {
		return null;
	}

	$status = (int) wp_remote_retrieve_response_code( $response );
	if ( $status < NUHELLO_STATUS_OK || $status >= NUHELLO_STATUS_REDIRECT ) {
		return null;
	}

	$body = json_decode( wp_remote_retrieve_body( $response ), true );
	return $body['payload'] ?? null;
}
