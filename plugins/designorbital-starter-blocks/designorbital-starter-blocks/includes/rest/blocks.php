<?php
/**
 * REST route behind the on/off switches on the admin page.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the block switch route.
 */
function dosb_register_blocks_route() {
	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/blocks',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_update_block_callback',
			'permission_callback' => function () {
				return current_user_can( 'manage_options' );
			},
			'args'                => array(
				'name'    => array(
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
		'/blocks/all',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_update_all_blocks_callback',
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
add_action( 'rest_api_init', 'dosb_register_blocks_route' );

/**
 * REST callback: switches every block on or off.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response Response.
 */
function dosb_update_all_blocks_callback( WP_REST_Request $request ) {
	$disabled = $request->get_param( 'enabled' ) ? array() : array_values( wp_list_pluck( dosb_get_blocks_manifest(), 'name' ) );

	update_option( 'dosb_disabled_blocks', $disabled );

	return rest_ensure_response( array( 'disabled' => $disabled ) );
}

/**
 * REST callback: switches one block on or off.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response|WP_Error Response.
 */
function dosb_update_block_callback( WP_REST_Request $request ) {
	$name  = $request->get_param( 'name' );
	$known = wp_list_pluck( dosb_get_blocks_manifest(), 'name' );

	if ( ! in_array( $name, $known, true ) ) {
		return new WP_Error(
			'dosb_unknown_block',
			__( 'Unknown block.', 'designorbital-starter-blocks' ),
			array( 'status' => 404 )
		);
	}

	$disabled = array_values( array_diff( dosb_get_disabled_blocks(), array( $name ) ) );

	if ( ! $request->get_param( 'enabled' ) ) {
		$disabled[] = $name;
	}

	update_option( 'dosb_disabled_blocks', $disabled );

	return rest_ensure_response( array( 'disabled' => $disabled ) );
}
