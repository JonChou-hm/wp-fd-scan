<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

const NUHELLO_OPTION_WIDGET_ENABLED = 'nuhello_widget_enabled';
const NUHELLO_REST_WIDGET_ROUTE = '/widget';
const NUHELLO_OPTION_EMBED = 'nuhello_embed';
const NUHELLO_SITE_KEY_PREFIX = 'pk_';
const NUHELLO_DEFAULT_WIDGET_HOST = 'pulse-sdk.nuhello.com';
const NUHELLO_WIDGET_SCRIPT_HANDLE = 'nuhello-widget';
const NUHELLO_WIDGET_SCRIPT_ARGS = array(
	'in_footer' => true,
	'strategy'  => 'async',
);

function nuhello_widget_rest_url() {
	return rest_url( NUHELLO_REST_NAMESPACE . NUHELLO_REST_WIDGET_ROUTE );
}

function nuhello_is_widget_enabled() {
	return '1' === (string) get_option( NUHELLO_OPTION_WIDGET_ENABLED, '' );
}

function nuhello_is_valid_embed( $embed ) {
	if ( ! is_array( $embed ) || ! isset( $embed['siteKey'], $embed['scriptUrl'] ) ) {
		return false;
	}

	$is_site_key = str_starts_with( (string) $embed['siteKey'], NUHELLO_SITE_KEY_PREFIX );

	return $is_site_key && nuhello_is_trusted_widget_url( (string) $embed['scriptUrl'] );
}

function nuhello_widget_host() {
	if ( ! defined( 'NUHELLO_WIDGET_HOST' ) ) {
		return NUHELLO_DEFAULT_WIDGET_HOST;
	}

	$host       = strtolower( (string) constant( 'NUHELLO_WIDGET_HOST' ) );
	$is_allowed = '' !== $host && ( ! nuhello_is_production_site() || nuhello_is_nuhello_host( $host ) );
	return $is_allowed ? $host : NUHELLO_DEFAULT_WIDGET_HOST;
}

function nuhello_is_trusted_widget_url( $script_url ) {
	if ( null !== wp_parse_url( $script_url, PHP_URL_PORT ) ) {
		return false;
	}

	return nuhello_widget_host() === nuhello_https_host( $script_url );
}

function nuhello_fetch_embed( $bot_id ) {
	return nuhello_api_request(
		array(
			'method' => 'GET',
			'path'   => '/wordpress/chatbots/' . rawurlencode( $bot_id ) . '/embed',
		)
	);
}

function nuhello_store_embed() {
	$bot_id = nuhello_selected_bot();
	if ( '' === $bot_id ) {
		return;
	}

	$embed = nuhello_fetch_embed( $bot_id );
	if ( ! nuhello_is_valid_embed( $embed ) ) {
		nuhello_forget_embed();
		return;
	}

	update_option(
		NUHELLO_OPTION_EMBED,
		array(
			'siteKey'   => sanitize_text_field( (string) $embed['siteKey'] ),
			'scriptUrl' => esc_url_raw( (string) $embed['scriptUrl'], array( NUHELLO_HTTPS_SCHEME ) ),
			'botId'     => $bot_id,
		)
	);
}

function nuhello_stored_embed() {
	$embed = get_option( NUHELLO_OPTION_EMBED, null );
	return nuhello_is_valid_embed( $embed ) ? $embed : null;
}

function nuhello_forget_embed() {
	delete_option( NUHELLO_OPTION_EMBED );
}

function nuhello_backfill_embed() {
	if ( null !== nuhello_stored_embed() || ! nuhello_is_connected() ) {
		return;
	}

	nuhello_store_embed();
}
add_action( 'load-toplevel_page_' . NUHELLO_MENU_SLUG, 'nuhello_backfill_embed' );

function nuhello_enqueue_widget_script() {
	if ( ! nuhello_is_widget_enabled() ) {
		return;
	}

	$embed = nuhello_stored_embed();
	if ( null === $embed ) {
		return;
	}

	wp_enqueue_script( NUHELLO_WIDGET_SCRIPT_HANDLE, $embed['scriptUrl'], array(), null, NUHELLO_WIDGET_SCRIPT_ARGS );
}
add_action( 'wp_enqueue_scripts', 'nuhello_enqueue_widget_script' );

function nuhello_tag_widget_script( $tag, $handle ) {
	if ( NUHELLO_WIDGET_SCRIPT_HANDLE !== $handle ) {
		return $tag;
	}

	$embed = nuhello_stored_embed();
	if ( null === $embed ) {
		return $tag;
	}

	$attribute = sprintf( '<script data-nuhello-site="%s" ', esc_attr( $embed['siteKey'] ) );
	return str_replace( '<script ', $attribute, $tag );
}
add_filter( 'script_loader_tag', 'nuhello_tag_widget_script', 10, 2 );

function nuhello_register_widget_route() {
	register_rest_route(
		NUHELLO_REST_NAMESPACE,
		NUHELLO_REST_WIDGET_ROUTE,
		array(
			'methods'             => 'POST',
			'callback'            => 'nuhello_save_widget_state',
			'permission_callback' => 'nuhello_can_manage_rest',
			'args'                => array(
				'isEnabled' => array(
					'required' => true,
					'type'     => 'boolean',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'nuhello_register_widget_route' );

function nuhello_save_widget_state( $request ) {
	$is_enabled = (bool) $request->get_param( 'isEnabled' );
	update_option( NUHELLO_OPTION_WIDGET_ENABLED, $is_enabled ? '1' : '0' );

	return array( 'isEnabled' => nuhello_is_widget_enabled() );
}
