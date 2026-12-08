<?php
/**
 * Plugin bootstrap shared by the free and the premium edition.
 *
 * Expects $ifw_main_file and $ifw_plugin_version from the main plugin file.
 *
 * @package Invoice_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

// Another copy (free or premium) is already loaded.
if ( defined( 'IFW_FILE' ) ) {
	return;
}

$ifw_is_premium = file_exists( __DIR__ . '/premium/class-ifw-premium.php' );

// The premium edition must not load next to an older free version (2.x / 3.0.0) - they define the same
// functions and classes without guards. Let the old version run for this request and deactivate it.
if ( $ifw_is_premium ) {
	$ifw_old_free = array();
	foreach ( (array) get_option( 'active_plugins', array() ) as $ifw_plugin ) {
		$ifw_dir = WP_PLUGIN_DIR . '/' . dirname( $ifw_plugin );
		if ( plugin_basename( $ifw_main_file ) !== $ifw_plugin && '.' !== dirname( $ifw_plugin )
			&& 'invoice-for-woocommerce.php' === basename( $ifw_plugin )
			&& ! file_exists( $ifw_dir . '/includes/bootstrap.php' )
			&& ( file_exists( $ifw_dir . '/inc/meta-box-invoice.php' ) || file_exists( $ifw_dir . '/includes/class-ifw-pdf.php' ) ) ) {
			$ifw_old_free[] = $ifw_plugin;
		}
	}
	if ( $ifw_old_free ) {
		add_action(
			'admin_init',
			function () use ( $ifw_old_free ) {
				if ( ! current_user_can( 'activate_plugins' ) ) {
					return;
				}
				if ( ! function_exists( 'deactivate_plugins' ) ) {
					require_once ABSPATH . 'wp-admin/includes/plugin.php';
				}
				deactivate_plugins( $ifw_old_free, true );
				set_transient( 'ifw_free_deactivated', 1, MINUTE_IN_SECONDS );
				wp_safe_redirect( admin_url( 'plugins.php' ) );
				exit;
			},
			1
		);
		return;
	}
}

// The free edition steps aside when the premium edition is active (premium deactivates it on the next admin request).
if ( ! $ifw_is_premium ) {
	$ifw_active = (array) get_option( 'active_plugins', array() );
	if ( is_multisite() ) {
		$ifw_active = array_merge( $ifw_active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
	}
	foreach ( $ifw_active as $ifw_plugin ) {
		if ( plugin_basename( $ifw_main_file ) !== $ifw_plugin && file_exists( WP_PLUGIN_DIR . '/' . dirname( $ifw_plugin ) . '/includes/premium/class-ifw-premium.php' ) ) {
			return;
		}
	}
}

define( 'IFW_FILE', $ifw_main_file );
define( 'IFW_VERSION', $ifw_plugin_version );
define( 'IFW_DB_VERSION', '3.0.1' );
define( 'IFW_DIR', plugin_dir_path( IFW_FILE ) );
define( 'IFW_URL', plugin_dir_url( IFW_FILE ) );
define( 'IFW_PREMIUM', $ifw_is_premium );

require_once IFW_DIR . 'includes/functions.php';
require_once IFW_DIR . 'includes/class-ifw-install.php';

register_activation_hook( IFW_FILE, array( 'IFW_Install', 'activate' ) );
register_deactivation_hook( IFW_FILE, array( 'IFW_Install', 'deactivate' ) );

/**
 * Declare compatibility with WooCommerce features (HPOS and Cart/Checkout blocks).
 */
add_action(
	'before_woocommerce_init',
	function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', IFW_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', IFW_FILE, true );
		}
	}
);

/**
 * Boot once all plugins are loaded, so WooCommerce can be detected reliably.
 */
add_action(
	'plugins_loaded',
	function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			add_action( 'admin_notices', 'invoice_for_woocommerce_missing_wc_notice' );
			return;
		}

		require_once IFW_DIR . 'includes/class-ifw-order.php';
		require_once IFW_DIR . 'includes/class-ifw-vies.php';
		require_once IFW_DIR . 'includes/class-ifw-pdf.php';
		require_once IFW_DIR . 'includes/class-ifw-settings.php';
		require_once IFW_DIR . 'includes/class-ifw-admin-order.php';
		require_once IFW_DIR . 'includes/class-ifw-vat.php';

		IFW_Install::init();
		IFW_Settings::init();
		IFW_Admin_Order::init();
		IFW_Vat::init();

		if ( IFW_PREMIUM ) {
			require_once IFW_DIR . 'includes/premium/class-ifw-premium.php';
			IFW_Premium::init();
		}

		do_action( 'ifw_loaded' );
	},
	20
);

add_action(
	'init',
	function () {
		load_plugin_textdomain( 'invoice-for-woocommerce', false, dirname( plugin_basename( IFW_FILE ) ) . '/languages' );
	}
);
