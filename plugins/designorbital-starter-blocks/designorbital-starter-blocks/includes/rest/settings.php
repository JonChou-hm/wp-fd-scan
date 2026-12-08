<?php
/**
 * REST routes behind the Settings screen.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the settings routes.
 */
function dosb_register_settings_routes() {
	$can_manage = function () {
		return current_user_can( 'manage_options' );
	};

	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/settings',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_update_settings_callback',
			'permission_callback' => $can_manage,
			'args'                => array(
				'showToolbarButton' => array(
					'required' => true,
					'type'     => 'boolean',
				),
			),
		)
	);

	$width = array(
		'required' => true,
		'type'     => 'integer',
		'minimum'  => DOSB_BREAKPOINT_MIN,
		'maximum'  => DOSB_BREAKPOINT_MAX,
	);

	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/settings/breakpoints',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_update_breakpoints_callback',
			'permission_callback' => $can_manage,
			'args'                => array(
				'breakpoints' => array(
					'required'             => true,
					'type'                 => 'object',
					'properties'           => array_fill_keys( array_keys( dosb_get_default_breakpoints() ), $width ),
					'additionalProperties' => false,
				),
			),
		)
	);

	register_rest_route(
		DOSB_REST_NAMESPACE,
		'/library/clear-cache',
		array(
			'methods'             => 'POST',
			'callback'            => 'dosb_clear_cache_callback',
			'permission_callback' => $can_manage,
		)
	);
}
add_action( 'rest_api_init', 'dosb_register_settings_routes' );

/**
 * REST callback: saves the settings.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response Response.
 */
function dosb_update_settings_callback( WP_REST_Request $request ) {
	// Stored as 1 or 0: update_option() does not save `false` for a new option.
	update_option( 'dosb_show_toolbar_button', $request->get_param( 'showToolbarButton' ) ? 1 : 0 );

	return rest_ensure_response( dosb_get_settings() );
}

/**
 * REST callback: saves the breakpoint widths.
 *
 * @param WP_REST_Request $request Incoming request.
 * @return WP_REST_Response|WP_Error Response.
 */
function dosb_update_breakpoints_callback( WP_REST_Request $request ) {
	$widths   = $request->get_param( 'breakpoints' );
	$clean    = array();
	$previous = 0;

	foreach ( array_keys( dosb_get_default_breakpoints() ) as $name ) {
		$clean[ $name ] = (int) $widths[ $name ];

		if ( $clean[ $name ] <= $previous ) {
			return new WP_Error(
				'dosb_invalid_breakpoints',
				__( 'Each breakpoint must be larger than the one before it.', 'designorbital-starter-blocks' ),
				array( 'status' => 400 )
			);
		}

		$previous = $clean[ $name ];
	}

	update_option( 'dosb_breakpoints', $clean );

	return rest_ensure_response( dosb_get_settings() );
}

/**
 * REST callback: clears the library cache.
 *
 * @return WP_REST_Response Response.
 */
function dosb_clear_cache_callback() {
	dosb_clear_library_cache();

	return rest_ensure_response( array( 'cleared' => true ) );
}
