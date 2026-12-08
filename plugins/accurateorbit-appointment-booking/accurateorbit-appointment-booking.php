<?php
/**
 * Plugin Name: AccurateOrbit Appointment Booking
 * Description: Accept appointments online with customizable booking forms, live availability, and customer self-service. Manage services, staff, schedules, orders, and email notifications from one dashboard.
 * Version: 2.1
 * Requires at least: 6.6
 * Requires PHP: 8.0
 * Text Domain: accurateorbit-appointment-booking
 * Domain Path: /languages
 * License: GPL-3.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-3.0.html
 *
 * @package accurateorbitab
 */

defined( 'ABSPATH' ) || exit;

define( 'ACCURATEORBITAB_VERSION', '2.1' );
add_filter( 'accurateorbitab_interval_conflicts_supported', '__return_true' );
// Extensions can price each slot: staff is known before accurateorbitab_booking_price, slots pass accurateorbitab_available_slots.
add_filter( 'accurateorbitab_slot_prices_supported', '__return_true' );
// Extensions can lengthen a booking (accurateorbitab_booking_minutes) and add a booking form step.
add_filter( 'accurateorbitab_booking_minutes_supported', '__return_true' );
// Extensions can save several appointments in one checkout (accurateorbitab_pre_public_booking and the save hooks).
add_filter( 'accurateorbitab_group_booking_supported', '__return_true' );
// Orders record the amount paid (accurateorbitab_paid_amount), so extensions that mark orders paid can fill it in.
add_filter( 'accurateorbitab_paid_amount_supported', '__return_true' );
define( 'ACCURATEORBITAB_PLUGIN_FILE', __FILE__ );
define( 'ACCURATEORBITAB_PLUGIN_PATH', plugin_dir_path( __FILE__ ) );
define( 'ACCURATEORBITAB_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

require_once ACCURATEORBITAB_PLUGIN_PATH . 'src/class-accurateorbitab-plugin.php';

register_activation_hook( __FILE__, array( 'accurateorbitab_Plugin', 'accurateorbitab_activate' ) );
register_deactivation_hook( __FILE__, array( 'accurateorbitab_Plugin', 'accurateorbitab_deactivate' ) );
add_action( 'plugins_loaded', array( 'accurateorbitab_Plugin', 'accurateorbitab_boot' ) );
// Multisite: set up sites created while the plugin is network active, and drop its tables with a deleted site.
add_action( 'wp_initialize_site', array( 'accurateorbitab_Plugin', 'accurateorbitab_initialize_site' ), 200 );
add_filter( 'wpmu_drop_tables', array( 'accurateorbitab_Plugin', 'accurateorbitab_drop_site_tables' ), 10, 2 );
