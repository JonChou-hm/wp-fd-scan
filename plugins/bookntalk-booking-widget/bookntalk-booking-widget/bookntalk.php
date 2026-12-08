<?php
/**
 * Plugin Name:       BooknTalk – Booking Widget
 * Description:       Let visitors book your BooknTalk sessions without leaving your site: an inline calendar, a floating button or your own button that opens a booking popup.
 * Version:           1.0.0
 * Requires at least: 6.3
 * Requires PHP:      7.4
 * Author:            BooknTalk
 * Author URI:        https://bookntalk.com/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       bookntalk-booking-widget
 *
 * @package BooknTalk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'BOOKNTALK_VERSION', '1.0.0' );
define( 'BOOKNTALK_FILE', __FILE__ );
define( 'BOOKNTALK_DIR', plugin_dir_path( __FILE__ ) );
define( 'BOOKNTALK_URL', plugin_dir_url( __FILE__ ) );

require_once BOOKNTALK_DIR . 'includes/class-bookntalk-widget.php';
require_once BOOKNTALK_DIR . 'includes/class-bookntalk-settings.php';
require_once BOOKNTALK_DIR . 'includes/class-bookntalk-block.php';
require_once BOOKNTALK_DIR . 'includes/class-bookntalk-events.php';

BooknTalk_Settings::init();
BooknTalk_Block::init();
BooknTalk_Events::init();
add_shortcode( 'bookntalk', array( 'BooknTalk_Widget', 'shortcode' ) );
add_action( 'wp_enqueue_scripts', array( 'BooknTalk_Widget', 'register_script' ) );

add_filter(
	'plugin_action_links_' . plugin_basename( __FILE__ ),
	function ( $links ) {
		$settings = sprintf(
			'<a href="%s">%s</a>',
			esc_url( admin_url( 'options-general.php?page=bookntalk' ) ),
			esc_html__( 'Settings', 'bookntalk-booking-widget' )
		);
		array_unshift( $links, $settings );
		return $links;
	}
);
