<?php
/**
 * Plugin Name:       Skeduvo Booking
 * Plugin URI:        https://skeduvo.com
 * Description:       Embed your Skeduvo booking page on any WordPress site and review incoming bookings from the dashboard.
 * Version:           0.1.1
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            Skeduvo
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       skeduvo-booking
 *
 * @package Skeduvo_Booking
 */

// Block direct access.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'SKEDUVO_BOOKING_VERSION', '0.1.1' );
define( 'SKEDUVO_BOOKING_FILE', __FILE__ );
define( 'SKEDUVO_BOOKING_PATH', plugin_dir_path( __FILE__ ) );
define( 'SKEDUVO_BOOKING_URL', plugin_dir_url( __FILE__ ) );
define( 'SKEDUVO_BOOKING_OPTION', 'skeduvo_booking_settings' );

require_once SKEDUVO_BOOKING_PATH . 'includes/class-skeduvo-api.php';
require_once SKEDUVO_BOOKING_PATH . 'includes/class-skeduvo-settings.php';
require_once SKEDUVO_BOOKING_PATH . 'includes/class-skeduvo-status.php';
require_once SKEDUVO_BOOKING_PATH . 'includes/class-skeduvo-bookings.php';
require_once SKEDUVO_BOOKING_PATH . 'includes/class-skeduvo-shortcode.php';
require_once SKEDUVO_BOOKING_PATH . 'includes/class-skeduvo-setup.php';
require_once SKEDUVO_BOOKING_PATH . 'includes/class-skeduvo-block.php';

/**
 * Boot the admin-side components, the front-end shortcode and the block.
 */
function skeduvo_booking_bootstrap() {
	Skeduvo_Settings::instance()->hooks();
	Skeduvo_Status::instance()->hooks();
	Skeduvo_Bookings::instance()->hooks();
	Skeduvo_Shortcode::instance()->hooks();
	Skeduvo_Setup::instance()->hooks();
	Skeduvo_Block::instance()->hooks();
}
add_action( 'plugins_loaded', 'skeduvo_booking_bootstrap' );

/**
 * Seed defaults on activation. Existing values are preserved.
 *
 * A flag is stored so the next admin request can show the welcome screen once.
 */
function skeduvo_booking_activate() {
	$defaults = array(
		'api_base' => 'https://app.skeduvo.com',
		'api_key'  => '',
		'slug'     => '',
	);

	$current = get_option( SKEDUVO_BOOKING_OPTION, array() );
	if ( ! is_array( $current ) ) {
		$current = array();
	}

	update_option( SKEDUVO_BOOKING_OPTION, wp_parse_args( $current, $defaults ) );

	// Show the welcome screen once. Cleared by Skeduvo_Setup::maybe_redirect().
	update_option( Skeduvo_Setup::REDIRECT_FLAG, 1 );
}
register_activation_hook( __FILE__, 'skeduvo_booking_activate' );

/**
 * Add a settings link on the plugins list screen.
 *
 * @param array $links Existing action links.
 * @return array
 */
function skeduvo_booking_action_links( $links ) {
	$url = add_query_arg( 'page', 'skeduvo-booking', admin_url( 'admin.php' ) );
	array_unshift( $links, '<a href="' . esc_url( $url ) . '">' . esc_html__( 'Settings', 'skeduvo-booking' ) . '</a>' );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'skeduvo_booking_action_links' );
