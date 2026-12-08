<?php
/**
 * Plugin Name:       Destinely Experiences Widget
 * Plugin URI:        https://www.destinely.com/integration#wordpress
 * Description:       Show nearby local experiences to hotel guests after they complete a booking. Simple setup with Hotel ID and Hotel Name.
 * Version:           3.0.15
 * Requires at least: 5.8
 * Tested up to:      7.0
 * Requires PHP:      7.4
 * Author:            Destinely
 * Author URI:        https://www.destinely.com/about
 * License:           GPLv2 or later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       destinely-experiences-widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'DESTINELY_WIDGET_VERSION', '3.0.15' );
define( 'DESTINELY_WIDGET_FILE', __FILE__ );
define( 'DESTINELY_WIDGET_PATH', plugin_dir_path( __FILE__ ) );
define( 'DESTINELY_WIDGET_URL', plugin_dir_url( __FILE__ ) );

require_once DESTINELY_WIDGET_PATH . 'includes/class-destinely-widget-plugin.php';

/**
 * Initialize the plugin.
 *
 * @return Destinely_Widget_Plugin
 */
function destinely_experiences_widget() {
	return Destinely_Widget_Plugin::get_instance();
}

destinely_experiences_widget();
