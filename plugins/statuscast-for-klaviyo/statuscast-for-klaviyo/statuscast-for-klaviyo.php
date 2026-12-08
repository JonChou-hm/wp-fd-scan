<?php
/**
 * Plugin Name:       StatusCast for Klaviyo
 * Plugin URI:        https://plugins.koryntis.com/statuscast/
 * Description:       Sends the WooCommerce order statuses you choose, custom statuses included, to Klaviyo as events, using the connection of the official Klaviyo plugin.
 * Version:           1.0.1
 * Author:            Koryntis Inc
 * Author URI:        https://koryntis.com
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       statuscast-for-klaviyo
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce, klaviyo
 * WC requires at least: 8.2
 * WC tested up to:   11.3
 */

defined( 'ABSPATH' ) || exit;

define( 'SCFK_VERSION', '1.0.1' );
define( 'SCFK_PLUGIN_FILE', __FILE__ );
define( 'SCFK_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );

// Orders are read and annotated through the WC_Order API only, so both order storages work.
add_action( 'before_woocommerce_init', function () {
	if ( class_exists( \Automattic\WooCommerce\Utilities\FeaturesUtil::class ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
} );

require_once SCFK_PLUGIN_DIR . 'includes/class-scfk-settings.php';
require_once SCFK_PLUGIN_DIR . 'includes/class-scfk-klaviyo.php';
require_once SCFK_PLUGIN_DIR . 'includes/class-scfk-relay.php';
require_once SCFK_PLUGIN_DIR . 'includes/class-scfk-admin.php';
require_once SCFK_PLUGIN_DIR . 'includes/class-scfk-docs.php';

/**
 * Starts the plugin once WooCommerce and Klaviyo have loaded.
 *
 * "Requires Plugins" already blocks activation without them, but either one
 * can still be removed by hand or by a failed update, so check again.
 */
function scfk_init() {
	$missing = SCFK_Klaviyo::missing_dependencies();
	if ( $missing ) {
		add_action( 'admin_notices', function () use ( $missing ) {
			$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
			if ( ! current_user_can( 'activate_plugins' ) || ! $screen || 'plugins' !== $screen->id ) {
				return;
			}
			printf(
				'<div class="notice notice-error"><p>%s</p></div>',
				esc_html(
					sprintf(
						/* translators: %s: comma-separated plugin names, e.g. "WooCommerce, Klaviyo". */
						__( 'StatusCast for Klaviyo is paused: it needs these plugins to be active: %s.', 'statuscast-for-klaviyo' ),
						implode( ', ', $missing )
					)
				)
			);
		} );
		return;
	}

	SCFK_Relay::init();
	if ( is_admin() ) {
		SCFK_Admin::init();
	}
}
add_action( 'plugins_loaded', 'scfk_init', 20 );

// Queued events would fail with "no callback" while the plugin is off, so drop them.
register_deactivation_hook( __FILE__, function () {
	if ( function_exists( 'as_unschedule_all_actions' ) ) {
		as_unschedule_all_actions( '', array(), SCFK_Relay::GROUP );
	}
} );
