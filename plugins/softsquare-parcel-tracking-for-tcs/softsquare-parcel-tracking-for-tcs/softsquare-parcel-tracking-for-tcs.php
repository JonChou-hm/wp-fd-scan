<?php
/**
 * Plugin Name:       SoftSquare Parcel Tracking for TCS
 * Description:       Add a TCS parcel tracking page to your site. Customers enter their TCS consignment number and see a clear status, progress bar and delivery history, pulled live from TCS.
 * Version:           1.0.4
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * Author:            SoftSquare
 * Author URI:        https://softsquare.io/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       softsquare-parcel-tracking-for-tcs
 *
 * SoftSquare Parcel Tracking for TCS
 * Copyright (C) 2026 SoftSquare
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
 *
 * @package SoftSquare_Parcel_Tracking_For_TCS
 */

defined( 'ABSPATH' ) || exit;

define( 'PTFT_VERSION', '1.0.4' );
define( 'PTFT_FILE', __FILE__ );
define( 'PTFT_DIR', plugin_dir_path( __FILE__ ) );
define( 'PTFT_URL', plugin_dir_url( __FILE__ ) );

require_once PTFT_DIR . 'includes/class-ptft-settings.php';
require_once PTFT_DIR . 'includes/class-ptft-status.php';
require_once PTFT_DIR . 'includes/class-ptft-api.php';
require_once PTFT_DIR . 'includes/class-ptft-render.php';
require_once PTFT_DIR . 'includes/class-ptft-frontend.php';

if ( is_admin() ) {
	require_once PTFT_DIR . 'includes/class-ptft-admin.php';
}

add_action( 'plugins_loaded', array( 'PTFT_Frontend', 'init' ) );

if ( is_admin() ) {
	add_action( 'plugins_loaded', array( 'PTFT_Admin', 'init' ) );
}

/**
 * Settings link on the Plugins screen.
 */
add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		array_unshift(
			$links,
			'<a href="' . esc_url( admin_url( 'options-general.php?page=softsquare-parcel-tracking-for-tcs' ) ) . '">' . esc_html__( 'Settings', 'softsquare-parcel-tracking-for-tcs' ) . '</a>'
		);
		return $links;
	}
);
