<?php
/**
 * REST route behind the extension switches on the admin page.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the extension switch route.
 */
function dosb_register_extensions_route() {
	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/extensions',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_update_extension_callback',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'args'                => array(
				'slug'    => array(
					'required' => true,
					'type'     => 'string',
				),
				'enabled' => array(
					'required' => true,
					'type'     => 'boolean',
				),
			),
		)
	);

	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/extensions/all',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_update_all_extensions_callback',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'args'                => array(
				'enabled' => array(
					'required' => true,
					'type'     => 'boolean',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'dosb_register_extensions_route' );

/**
 * REST callback: switches every extension on or off.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response Response.
 */
function dosb_update_all_extensions_callback( WP_REST_Request $request ) {
	$disabled = $request->get_param( 'enabled' ) ? array() : array_keys( dosb_get_extensions() );

	update_option( 'dosb_disabled_extensions', $disabled );

	return rest_ensure_response( array( 'disabled' => $disabled ) );
}

/**
 * REST callback: switches one extension on or off.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response|WP_Error Response.
 */
function dosb_update_extension_callback( WP_REST_Request $request ) {
	$slug = $request->get_param( 'slug' );

	if ( ! array_key_exists( $slug, dosb_get_extensions() ) ) {
		return new WP_Error(
			'dosb_unknown_extension',
			__( 'Unknown extension.', 'designorbital-starter-blocks' ),
			array( 'status' => 404 )
		);
	}

	$disabled = array_values( array_diff( dosb_get_disabled_extensions(), array( $slug ) ) );

	if ( ! $request->get_param( 'enabled' ) ) {
		$disabled[] = $slug;
	}

	update_option( 'dosb_disabled_extensions', $disabled );

	return rest_ensure_response( array( 'disabled' => $disabled ) );
}
