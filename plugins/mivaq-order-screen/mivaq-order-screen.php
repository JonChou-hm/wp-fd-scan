<?php
/**
 * Plugin Name:          Mivaq Order Screen
 * Plugin URI:           https://mivaq.com/
 * Description:          A live order screen for your shop. New WooCommerce orders appear instantly on a tablet or computer, with an alarm that keeps ringing until a staff member accepts the order.
 * Version:              1.0.0
 * Author:               Monirul
 * Author URI:           https://mivaq.com/about/
 * License:              GPL-2.0-or-later
 * License URI:          https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:          mivaq-order-screen
 * Requires at least:    6.2
 * Requires PHP:         7.4
 * Requires Plugins:     woocommerce
 * WC requires at least: 8.0
 * WC tested up to:      11.3
 *
 * @package Mivaq_Order_Screen
 */

defined( 'ABSPATH' ) || exit;

define( 'MIVAQ_OS_VERSION', '1.0.0' );
define( 'MIVAQ_OS_FILE', __FILE__ );
define( 'MIVAQ_OS_DIR', plugin_dir_path( __FILE__ ) );
define( 'MIVAQ_OS_CAP', 'mivaq_view_order_screen' );
define( 'MIVAQ_OS_ROLE', 'mivaq_order_staff' );
define( 'MIVAQ_OS_OPTION', 'mivaq_os_settings' );
define( 'MIVAQ_OS_QUERY_VAR', 'mivaq_order_screen' );
define( 'MIVAQ_OS_SLUG', 'order-screen' );

require_once MIVAQ_OS_DIR . 'includes/class-mivaq-os-roles.php';
require_once MIVAQ_OS_DIR . 'includes/class-mivaq-os-screen.php';
require_once MIVAQ_OS_DIR . 'includes/class-mivaq-os-rest.php';
require_once MIVAQ_OS_DIR . 'includes/class-mivaq-os-admin.php';

/**
 * Declare compatibility with WooCommerce features (HPOS and block checkout).
 */
add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', MIVAQ_OS_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', MIVAQ_OS_FILE, true );
		}
	}
);

/**
 * Activation: create the staff role, grant the capability and register the screen URL.
 */
function mivaq_os_activate() {
	Mivaq_OS_Roles::install();
	Mivaq_OS_Screen::add_rewrite_rule();
	flush_rewrite_rules();
}
register_activation_hook( __FILE__, 'mivaq_os_activate' );

/**
 * Deactivation: drop our rewrite rule. The role is kept until the plugin is deleted.
 */
function mivaq_os_deactivate() {
	delete_option( 'rewrite_rules' );
}
register_deactivation_hook( __FILE__, 'mivaq_os_deactivate' );

/**
 * Default settings.
 *
 * @return array
 */
function mivaq_os_defaults() {
	return array(
		// General.
		'late_minutes'     => 10,
		'poll_seconds'     => 10,
		'show_on_hold'     => 0,
		// Appearance.
		'layout'           => 'standalone',
		'screen_title'     => '',
		'logo_id'          => 0,
		'theme'            => 'dark',
		'brand_color'      => '',
		'accent_color'     => '#22c55e',
		'late_color'       => '#ef4444',
		'card_size'        => 'medium',
		'font_size'        => 'normal',
		// Alarm.
		'alarm_sound'      => 'classic',
		'alarm_volume'     => 80,
		'alarm_repeat'     => 1,
		'notifications'    => 1,
		// Workflow and features.
		'use_preparing'    => 1,
		'confirm_complete' => 1,
		'show_address'     => 1,
		'show_phone'       => 1,
		'show_payment'     => 1,
		'show_note'        => 1,
		'show_images'      => 1,
		'show_stats'       => 1,
		'show_print'       => 1,
		'show_fullscreen'  => 1,
		'accept_label'     => '',
		'complete_label'   => '',
		// Credit link (off by default, as WordPress.org requires).
		'show_credit'      => 0,
	);
}

/**
 * All settings merged with defaults.
 *
 * @return array
 */
function mivaq_os_settings() {
	$settings = get_option( MIVAQ_OS_OPTION, array() );
	$settings = is_array( $settings ) ? wp_parse_args( $settings, mivaq_os_defaults() ) : mivaq_os_defaults();
	// Older card size names.
	$legacy = array(
		'comfortable' => 'medium',
		'compact'     => 'small',
	);
	if ( isset( $legacy[ $settings['card_size'] ] ) ) {
		$settings['card_size'] = $legacy[ $settings['card_size'] ];
	}
	return $settings;
}

/**
 * Get a plugin setting.
 *
 * @param string $key Setting key.
 * @return mixed
 */
function mivaq_os_get_setting( $key ) {
	$settings = mivaq_os_settings();
	return isset( $settings[ $key ] ) ? $settings[ $key ] : null;
}

/**
 * Boot the plugin once all plugins are loaded.
 */
function mivaq_os_boot() {
	// Staff access rules apply even if WooCommerce is temporarily inactive.
	Mivaq_OS_Roles::init();

	if ( ! class_exists( 'WooCommerce' ) ) {
		add_action(
			'admin_notices',
			static function () {
				if ( current_user_can( 'activate_plugins' ) ) {
					echo '<div class="notice notice-error"><p>' . esc_html__( 'Mivaq Order Screen needs WooCommerce to be installed and active.', 'mivaq-order-screen' ) . '</p></div>';
				}
			}
		);
		return;
	}

	Mivaq_OS_Screen::init();
	Mivaq_OS_Rest::init();
	Mivaq_OS_Admin::init();
}
add_action( 'plugins_loaded', 'mivaq_os_boot' );
