<?php
/**
 * Plugin Name:       PrintIntegrator Product Design Connector
 * Description:       Connect WooCommerce to an Odoo Design Studio backend for product sync, multi-store management, and interactive product customization.
 * Version:           1.8.6
 * Author:            printintegrator
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       printintegrator-sync
 * Domain Path:       /languages
 * Requires at least: 6.0
 * Requires PHP:      7.4
 * WC requires at least: 7.0
 * WC tested up to:   9.0
 */

defined( 'ABSPATH' ) || exit;

add_action( 'admin_menu', 'storecanvas_register_sidebar_menu', 1 );
add_action( 'admin_menu', 'storecanvas_remove_product_info_menu', 999 );
add_action( 'admin_bar_menu', 'storecanvas_admin_bar', 80 );
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'storecanvas_action_links' );

/**
 * Allow safe redirects to the configured Design Studio host.
 *
 * @param string[] $hosts Allowed redirect hosts.
 * @return string[]
 */
function storecanvas_allowed_redirect_hosts( $hosts ) {
	$opts = get_option( 'storecanvas_settings', array() );
	$url  = isset( $opts['odoo_url'] ) ? (string) $opts['odoo_url'] : '';
	if ( $url ) {
		$parsed = wp_parse_url( $url );
		if ( ! empty( $parsed['host'] ) ) {
			$hosts[] = $parsed['host'];
		}
	}
	$hosts[] = 'checkout.stripe.com';
	return $hosts;
}
add_filter( 'allowed_redirect_hosts', 'storecanvas_allowed_redirect_hosts' );


/**
 * Admin parent slug for StoreCanvas pages (top-level sidebar menu).
 *
 * @return string
 */
function storecanvas_admin_parent_slug() {
	return 'storecanvas-store-setup';
}

/**
 * Admin URL for the setup screen.
 *
 * @return string
 */
function storecanvas_get_setup_url() {
	return admin_url( 'admin.php?page=storecanvas-store-setup' );
}

/**
 * Register a dedicated left-sidebar menu.
 */
function storecanvas_register_sidebar_menu() {
	add_menu_page(
		__( 'PrintIntegrator', 'printintegrator-sync' ),
		__( 'PrintIntegrator', 'printintegrator-sync' ),
		'manage_options',
		'storecanvas-store-setup',
		'storecanvas_render_setup_page',
		'dashicons-store',
		56
	);
	add_submenu_page(
		'storecanvas-store-setup',
		__( 'Store Setup', 'printintegrator-sync' ),
		__( 'Store Setup', 'printintegrator-sync' ),
		'manage_options',
		'storecanvas-store-setup',
		'storecanvas_render_setup_page'
	);
	// Legacy slug used by older Design Studio "Dashboard" links.
	add_submenu_page(
		null,
		__( 'Store Setup', 'printintegrator-sync' ),
		__( 'Store Setup', 'printintegrator-sync' ),
		'manage_options',
		'odoo-store-setup',
		'storecanvas_redirect_legacy_setup'
	);
}

/**
 * Redirect bookmarks/links that still use page=odoo-store-setup.
 */
function storecanvas_redirect_legacy_setup() {
	if ( ! current_user_can( 'manage_options' ) ) {
		wp_die( esc_html__( 'Sorry, you are not allowed to access this page.', 'printintegrator-sync' ) );
	}
	wp_safe_redirect( storecanvas_get_setup_url() );
	exit;
}

/**
 * Remove legacy submenu slug if present.
 */
function storecanvas_remove_product_info_menu() {
	remove_submenu_page( storecanvas_admin_parent_slug(), 'odoo-product-info' );
}

/**
 * Render the store setup page.
 */
function storecanvas_render_setup_page() {
	if ( class_exists( 'StoreCanvas_Store_Setup' ) ) {
		StoreCanvas_Store_Setup::get_instance()->render_page();
		return;
	}
	echo '<div class="wrap"><h1>' . esc_html__( 'PrintIntegrator', 'printintegrator-sync' ) . '</h1>';
	echo '<p>' . esc_html__( 'Plugin files are incomplete. Reinstall from the zip.', 'printintegrator-sync' ) . '</p></div>';
}

/**
 * Admin bar shortcut.
 *
 * @param WP_Admin_Bar $wp_admin_bar Admin bar instance.
 */
function storecanvas_admin_bar( $wp_admin_bar ) {
	if ( ! is_admin_bar_showing() || ! current_user_can( 'manage_options' ) ) {
		return;
	}
	$wp_admin_bar->add_node(
		array(
			'id'    => 'printintegrator-sync',
			'title' => esc_html__( 'PrintIntegrator', 'printintegrator-sync' ),
			'href'  => storecanvas_get_setup_url(),
		)
	);
}

/**
 * Plugin action links.
 *
 * @param string[] $links Existing links.
 * @return string[]
 */
function storecanvas_action_links( $links ) {
	array_unshift(
		$links,
		'<a href="' . esc_url( storecanvas_get_setup_url() ) . '"><strong>' . esc_html__( 'Open Setup', 'printintegrator-sync' ) . '</strong></a>'
	);
	return $links;
}

define( 'STORECANVAS_VERSION', '1.8.6' );
define( 'STORECANVAS_PLUGIN_FILE', __FILE__ );
define( 'STORECANVAS_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'STORECANVAS_PLUGIN_URL', plugin_dir_url( __FILE__ ) );
define( 'STORECANVAS_LOG_TABLE', 'storecanvas_sync_log' );

/**
 * Migrate legacy option keys from earlier plugin slugs.
 */
function storecanvas_maybe_migrate_options() {
	if ( get_option( 'storecanvas_migrated_v16' ) ) {
		return;
	}

	$legacy_settings = get_option( 'odoo_wc_sync_settings', false );
	if ( false !== $legacy_settings && false === get_option( 'storecanvas_settings', false ) ) {
		update_option( 'storecanvas_settings', $legacy_settings );
	}

	$legacy_store = get_option( 'odoo_store_id', false );
	if ( false !== $legacy_store && false === get_option( 'storecanvas_store_id', false ) ) {
		update_option( 'storecanvas_store_id', $legacy_store );
	}

	$legacy_log_ver = get_option( 'odoo_wc_sync_log_db_version', false );
	if ( false !== $legacy_log_ver && false === get_option( 'storecanvas_log_db_version', false ) ) {
		update_option( 'storecanvas_log_db_version', $legacy_log_ver );
	}

	update_option( 'storecanvas_migrated_v16', 1 );
}
add_action( 'plugins_loaded', 'storecanvas_maybe_migrate_options', 5 );

/**
 * Active store id option helper (with legacy fallback).
 *
 * @return int
 */
function storecanvas_get_store_id() {
	$id = absint( get_option( 'storecanvas_store_id', 0 ) );
	if ( ! $id ) {
		$id = absint( get_option( 'odoo_store_id', 0 ) );
	}
	return $id;
}

require_once STORECANVAS_PLUGIN_DIR . 'includes/class-auto-config.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-odoo-api.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-store-auth.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-sync-logger.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-product-sync.php';
require_once STORECANVAS_PLUGIN_DIR . 'class-store-setup.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-cart-sync.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-design-preview.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-stripe-api.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-stripe-gateway.php';
require_once STORECANVAS_PLUGIN_DIR . 'includes/class-stripe-webhook.php';
require_once STORECANVAS_PLUGIN_DIR . 'admin/class-admin-settings.php';

/**
 * Bootstrap plugin services.
 */
function storecanvas_init() {
	load_plugin_textdomain( 'printintegrator-sync', false, dirname( plugin_basename( STORECANVAS_PLUGIN_FILE ) ) . '/languages' );

	$woocommerce_ready = class_exists( 'WooCommerce' );
	if ( ! $woocommerce_ready ) {
		add_action( 'admin_notices', 'storecanvas_woocommerce_missing_notice' );
	}

	if ( is_admin() ) {
		if ( class_exists( 'StoreCanvas_Store_Setup' ) ) {
			StoreCanvas_Store_Setup::get_instance();
		}
		if ( class_exists( 'StoreCanvas_Admin_Settings' ) ) {
			StoreCanvas_Admin_Settings::get_instance();
		}
	}

	if ( ! $woocommerce_ready ) {
		return;
	}

	StoreCanvas_Product_Sync::get_instance();
	StoreCanvas_Cart_Sync::get_instance();
}
add_action( 'plugins_loaded', 'storecanvas_init', 20 );

/**
 * WooCommerce dependency notice (plugin screens only).
 */
function storecanvas_woocommerce_missing_notice() {
	$screen = function_exists( 'get_current_screen' ) ? get_current_screen() : null;
	if ( ! $screen ) {
		return;
	}
	$allowed = array( 'plugins', 'dashboard' );
	if ( false === strpos( (string) $screen->id, 'storecanvas' ) && ! in_array( $screen->id, $allowed, true ) ) {
		return;
	}
	echo '<div class="notice notice-error"><p><strong>' . esc_html__( 'PrintIntegrator', 'printintegrator-sync' ) . '</strong> ';
	echo esc_html__( 'requires WooCommerce to be installed and active.', 'printintegrator-sync' ) . '</p></div>';
}

add_action(
	'before_woocommerce_init',
	static function () {
		if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', STORECANVAS_PLUGIN_FILE, true );
			\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'cart_checkout_blocks', STORECANVAS_PLUGIN_FILE, true );
		}
	}
);

register_activation_hook( __FILE__, 'storecanvas_activate' );

/**
 * Plugin activation callback.
 */
function storecanvas_activate() {
	StoreCanvas_Logger::create_table();

	if ( ! wp_next_scheduled( 'storecanvas_cron_hook' ) ) {
		wp_schedule_event( time(), 'hourly', 'storecanvas_cron_hook' );
	}

	flush_rewrite_rules();
}

register_deactivation_hook( __FILE__, 'storecanvas_deactivate' );

/**
 * Plugin deactivation callback.
 */
function storecanvas_deactivate() {
	$timestamp = wp_next_scheduled( 'storecanvas_cron_hook' );
	if ( $timestamp ) {
		wp_unschedule_event( $timestamp, 'storecanvas_cron_hook' );
	}
}

add_action(
	'storecanvas_cron_hook',
	static function () {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$sync = StoreCanvas_Product_Sync::get_instance();
		$opts = get_option( 'storecanvas_settings', array() );
		if ( empty( $opts['sync_enabled'] ) || '1' !== $opts['sync_enabled'] ) {
			return;
		}
		if ( empty( $opts['odoo_url'] ) || empty( $opts['odoo_db'] ) ) {
			return;
		}
		$sync->sync_all_products( 'cron' );
	}
);

/**
 * Design Studio button shortcode.
 *
 * @param array<string,mixed> $atts Shortcode attributes.
 * @return string
 */
function storecanvas_design_studio_button_shortcode( $atts ) {
	global $product;

	$atts = shortcode_atts(
		array(
			'product_id' => 0,
		),
		$atts,
		'storecanvas_design_button'
	);

	$woo_product_id = absint( $atts['product_id'] );
	if ( ! $woo_product_id && $product instanceof WC_Product ) {
		$woo_product_id = $product->get_id();
	}

	if ( ! $woo_product_id ) {
		return '';
	}

	$opts          = get_option( 'storecanvas_settings', array() );
	$odoo_base_url = rtrim( (string) ( $opts['odoo_url'] ?? '' ), '/' );
	$store_id      = storecanvas_get_store_id();

	if ( ! $odoo_base_url || ! $store_id ) {
		return '';
	}

	$design_url = add_query_arg(
		array(
			'store_id'       => $store_id,
			'woo_product_id' => $woo_product_id,
			'return_url'     => get_permalink( $woo_product_id ),
		),
		trailingslashit( $odoo_base_url ) . 'wordpress/designer'
	);

	return sprintf(
		'<a href="%1$s" class="button alt pi-design-button">%2$s</a>',
		esc_url( $design_url ),
		esc_html__( 'Customize in Design Studio', 'printintegrator-sync' )
	);
}
add_shortcode( 'storecanvas_design_button', 'storecanvas_design_studio_button_shortcode' );

add_action(
	'woocommerce_single_product_summary',
	static function () {
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- shortcode returns escaped HTML.
		echo storecanvas_design_studio_button_shortcode( array() );
	},
	35
);

add_action(
	'init',
	static function () {
		add_rewrite_rule( '^design-studio/?$', 'index.php?storecanvas_design_studio=1', 'top' );
	}
);

add_filter(
	'query_vars',
	static function ( $vars ) {
		$vars[] = 'storecanvas_design_studio';
		return $vars;
	}
);

add_action(
	'template_redirect',
	static function () {
		if ( ! get_query_var( 'storecanvas_design_studio' ) ) {
			return;
		}

		if ( ! is_user_logged_in() ) {
			wp_safe_redirect( wp_login_url( home_url( '/design-studio/' ) ) );
			exit;
		}

		$iframe_src = get_user_meta( get_current_user_id(), 'storecanvas_store_iframe_src', true );
		if ( ! $iframe_src ) {
			$iframe_src = get_user_meta( get_current_user_id(), 'odoo_store_iframe_src', true );
		}
		if ( ! $iframe_src ) {
			wp_safe_redirect( storecanvas_get_setup_url() );
			exit;
		}

		wp_enqueue_style(
			'storecanvas-design-studio',
			STORECANVAS_PLUGIN_URL . 'assets/css/storecanvas-design-studio.css',
			array(),
			STORECANVAS_VERSION
		);
		?>
		<!DOCTYPE html>
		<html <?php language_attributes(); ?>>
		<head>
			<meta charset="<?php bloginfo( 'charset' ); ?>">
			<meta name="viewport" content="width=device-width, initial-scale=1.0">
			<title><?php esc_html_e( 'Design Studio', 'printintegrator-sync' ); ?></title>
			<?php wp_print_styles( 'storecanvas-design-studio' ); ?>
		</head>
		<body>
			<iframe src="<?php echo esc_url( $iframe_src ); ?>" title="<?php esc_attr_e( 'Design Studio', 'printintegrator-sync' ); ?>" allowfullscreen></iframe>
		</body>
		</html>
		<?php
		exit;
	}
);

/**
 * Shop iframe shortcode.
 *
 * @return string
 */
function storecanvas_shop_iframe_shortcode() {
	$opts          = get_option( 'storecanvas_settings', array() );
	$odoo_base_url = rtrim( (string) ( $opts['odoo_url'] ?? '' ), '/' );
	$store_id      = storecanvas_get_store_id();

	if ( ! $odoo_base_url || ! $store_id ) {
		return '<p>' . esc_html__( 'Please connect your store first.', 'printintegrator-sync' ) . '</p>';
	}

	wp_enqueue_style(
		'storecanvas-shop-iframe',
		STORECANVAS_PLUGIN_URL . 'assets/css/storecanvas-storefront.css',
		array(),
		STORECANVAS_VERSION
	);

	$shop_url = add_query_arg( 'store_id', $store_id, trailingslashit( $odoo_base_url ) . 'wordpress/shop' );

	return sprintf(
		'<div class="storecanvas-shop-iframe-wrap"><iframe src="%1$s" class="storecanvas-shop-iframe" title="%2$s" loading="lazy" style="width:100%%;min-height:100vh;height:1200px;border:0;display:block;"></iframe></div>',
		esc_url( $shop_url ),
		esc_attr__( 'PrintIntegrator Shop', 'printintegrator-sync' )
	);
}
add_shortcode( 'storecanvas_shop_iframe', 'storecanvas_shop_iframe_shortcode' );
