<?php

declare(strict_types=1);

/**
 * Plugin Name: StarRestGate
 * Description: A lightweight, modern Swagger UI seamless integration for the WordPress REST API. Securely test and document your endpoints in real-time.
 * Version:     0.6.0
 * Author:      GumPress
 * License:     GPL v2 or later
 * Text Domain: star-rest-gate
 *
 * This program is free software; you can redistribute it and/or modify it
 * under the terms of the GNU General Public License as published by the Free
 * Software Foundation; either version 2 of the License, or (at your option)
 * any later version.
 *
 * This program is distributed in the hope that it will be useful, but WITHOUT
 * ANY WARRANTY; without even the implied warranty of MERCHANTABILITY or
 * FITNESS FOR A PARTICULAR PURPOSE. See the GNU General Public License for
 * more details.
 */

namespace StarRestGate;

defined( 'ABSPATH' ) || exit;

if ( ! is_admin() ) {
	return;
}

define( 'STAR_REST_GATE_VER', '0.6.0' );
define( 'STAR_REST_GATE_DIR', plugin_dir_path( __FILE__ ) );
define( 'STAR_REST_GATE_URL', plugin_dir_url ( __FILE__ ) );

require_once STAR_REST_GATE_DIR . 'pages/rest-endpoints/index.php';
require_once STAR_REST_GATE_DIR . 'pages/rest-scratchpad/index.php';

add_action( 'admin_menu', function () {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	add_menu_page(
		'StarRestGate',
		'StarRestGate',
		'manage_options',
		'star-rest-gate-root',
		null,
		'dashicons-rest-api',
		80
	);
	 
	add_submenu_page(
		'star-rest-gate-root',
		'REST Endpoints',
		'REST Endpoints',
		'manage_options',
		'star-rest-gate-rest-endpoints',
		__NAMESPACE__ . '\\page_rest_endpoints_render'
	);

	add_submenu_page(
		'star-rest-gate-root',
		'REST Scratchpad',
		'REST Scratchpad',
		'manage_options',
		'star-rest-gate-rest-scratchpad',
		__NAMESPACE__ . '\\page_rest_scratchpad_render'
	);

} );

add_action( 'admin_init', function() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	remove_submenu_page( 'star-rest-gate-root', 'star-rest-gate-root' );

});

add_action( 'admin_enqueue_scripts', function ( $hook ) {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$pages_map = array(
		'starrestgate_page_star-rest-gate-rest-endpoints'  => 'page_rest_endpoints_enqueue_scripts',
		'starrestgate_page_star-rest-gate-rest-scratchpad' => 'page_rest_scratchpad_enqueue_scripts',
	);

	if ( isset( $pages_map[ $hook ] ) ) {
		$func = __NAMESPACE__ . '\\' . $pages_map[ $hook ];
		if ( function_exists( $func ) ) {
			$func();
		}
	}

} );
