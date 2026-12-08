<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

function wtym_rest_init() {
	add_action( 'rest_api_init', 'wtym_register_rest_routes' );
}

function wtym_register_rest_routes() {
	register_rest_route( 'wtym/v1', '/mp', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array(
			'postcode' => array(
				'required'          => true,
				'sanitize_callback' => 'sanitize_text_field',
			),
		),
		'callback'            => 'wtym_rest_lookup',
	) );

	register_rest_route( 'wtym/v1', '/campaign', array(
		'methods'             => 'GET',
		'permission_callback' => '__return_true',
		'args'                => array(
			'slug' => array( 'sanitize_callback' => 'sanitize_title' ),
			'id'   => array( 'sanitize_callback' => 'absint' ),
		),
		'callback'            => 'wtym_rest_campaign',
	) );
}

function wtym_rest_lookup( WP_REST_Request $request ) {
	return new WP_REST_Response( wtym_lookup_mp_data( $request->get_param( 'postcode' ) ), 200 );
}

function wtym_rest_campaign( WP_REST_Request $request ) {
	$post = wtym_resolve_campaign( $request->get_param( 'slug' ), $request->get_param( 'id' ) );
	if ( ! $post ) {
		return new WP_REST_Response( array( 'error' => 'not_found' ), 404 );
	}
	return new WP_REST_Response( wtym_campaign_payload( $post ), 200 );
}
