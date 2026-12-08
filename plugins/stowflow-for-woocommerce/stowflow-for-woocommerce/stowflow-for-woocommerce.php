<?php
/**
 * Plugin Name:       StowFlow for WooCommerce
 * Description:       Connects your shop to StowFlow, the warehouse and inventory system: new orders appear on your team's pick list by themselves.
 * Version:           1.0.0
 * Requires at least: 6.5
 * Requires PHP:      7.4
 * Requires Plugins:  woocommerce
 * Author:            StowFlow
 * Author URI:        https://stowflow.ae/
 * License:           GPL-2.0-or-later
 * License URI:       https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain:       stowflow-for-woocommerce
 * WC requires at least: 8.0
 * WC tested up to:   11.3
 *
 * This plugin adds one page to the shop's admin (WooCommerce → StowFlow). The
 * page says whether the shop is connected to StowFlow and, when it is not,
 * opens StowFlow with the shop's address filled in. The connection itself is
 * WooCommerce's own: the shop's administrator approves StowFlow on
 * WooCommerce's approval page, and WooCommerce makes the key.
 *
 * The plugin stores nothing, sends nothing and loads nothing from outside the
 * shop. See readme.txt, "External services".
 *
 * @package StowFlowForWooCommerce
 */

defined( 'ABSPATH' ) || exit;

define( 'STOWFLOW_WC_VERSION', '1.0.0' );

/** StowFlow's console. The shop's address is added after "#connect-woocommerce=". */
define( 'STOWFLOW_WC_APP', 'https://stowflow.ae/app.html' );

/**
 * This plugin reads and writes no orders, so it works the same with
 * WooCommerce's order tables (HPOS) as without them.
 */
function stowflow_wc_declare_compatibility() {
	if ( class_exists( '\Automattic\WooCommerce\Utilities\FeaturesUtil' ) ) {
		\Automattic\WooCommerce\Utilities\FeaturesUtil::declare_compatibility( 'custom_order_tables', __FILE__, true );
	}
}
add_action( 'before_woocommerce_init', 'stowflow_wc_declare_compatibility' );

/**
 * This shop's address as StowFlow asks for it: no "https://" and no slash at
 * the end ("shop.com", or "site.com/shop" when WordPress is in a folder).
 *
 * @return string
 */
function stowflow_wc_site() {
	$parts = wp_parse_url( home_url() );
	$host  = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';
	$path  = isset( $parts['path'] ) ? rtrim( (string) $parts['path'], '/' ) : '';
	return $host . $path;
}

/**
 * What stands in the way of connecting this shop, in words for its owner.
 * Empty when nothing does.
 *
 * @return string[]
 */
function stowflow_wc_problems() {
	$problems = array();
	$parts    = wp_parse_url( home_url() );
	$host     = isset( $parts['host'] ) ? strtolower( (string) $parts['host'] ) : '';

	// A name with no dot, a name kept for test sites, or an address made of numbers: not a shop on the internet.
	if ( false === strpos( $host, '.' ) || preg_match( '/\.(local|localhost|test|example|invalid|internal|lan)$/', $host ) || false !== filter_var( trim( $host, '[]' ), FILTER_VALIDATE_IP ) ) {
		$problems[] = __( 'This looks like a test site on your own computer or network. StowFlow can only connect to a shop that is on the internet.', 'stowflow-for-woocommerce' );
	}
	if ( ! isset( $parts['scheme'] ) || 'https' !== strtolower( (string) $parts['scheme'] ) ) {
		$problems[] = __( 'StowFlow connects only to shops on a secure address, one that starts with https. Ask your host to switch on SSL, then change your site address to https in Settings → General.', 'stowflow-for-woocommerce' );
	}
	if ( ! empty( $parts['port'] ) ) {
		$problems[] = __( 'Your site address includes a port number. StowFlow connects only to shops on the usual address, without one.', 'stowflow-for-woocommerce' );
	}
	if ( '' === (string) get_option( 'permalink_structure', '' ) ) {
		$problems[] = __( 'Your permalinks are set to Plain. WooCommerce needs another setting to let other systems connect: choose any other in Settings → Permalinks.', 'stowflow-for-woocommerce' );
	}
	return $problems;
}

/**
 * How many of StowFlow's order notifications (webhooks) are switched on in
 * this shop, or null when that cannot be read.
 *
 * StowFlow makes them when the shop is connected, names each
 * "StowFlow (<topic>)" and has them delivered to its own
 * ".../connect/woocommerce/webhook/..." address.
 *
 * @return int|null
 */
function stowflow_wc_active_webhooks() {
	if ( ! class_exists( 'WC_Data_Store' ) || ! function_exists( 'wc_get_webhook' ) ) {
		return null;
	}
	try {
		$store = WC_Data_Store::load( 'webhook' );
		$ids   = $store->search_webhooks(
			array(
				'search' => 'StowFlow',
				'status' => 'active',
				'limit'  => -1,
			)
		);
		if ( ! is_array( $ids ) ) {
			return null;
		}
		$count = 0;
		foreach ( $ids as $id ) {
			$webhook = wc_get_webhook( $id );
			if ( ! $webhook ) {
				continue;
			}
			$named     = 0 === strpos( (string) $webhook->get_name(), 'StowFlow (' );
			$delivered = false !== strpos( (string) $webhook->get_delivery_url(), '/connect/woocommerce/webhook/' );
			if ( $named && $delivered ) {
				++$count;
			}
		}
		return $count;
	} catch ( Throwable $e ) {
		return null;
	}
}

/**
 * The page's place in the menu: WooCommerce → StowFlow.
 */
function stowflow_wc_menu() {
	add_submenu_page(
		'woocommerce',
		__( 'StowFlow for WooCommerce', 'stowflow-for-woocommerce' ),
		__( 'StowFlow', 'stowflow-for-woocommerce' ),
		'manage_woocommerce',
		'stowflow-for-woocommerce',
		'stowflow_wc_page'
	);
}
add_action( 'admin_menu', 'stowflow_wc_menu', 60 );

/**
 * A link to the page beside the plugin's name on the Plugins screen.
 *
 * @param string[] $links The links WordPress already shows.
 * @return string[]
 */
function stowflow_wc_action_links( $links ) {
	$open = '<a href="' . esc_url( admin_url( 'admin.php?page=stowflow-for-woocommerce' ) ) . '">' . esc_html__( 'Connect', 'stowflow-for-woocommerce' ) . '</a>';
	array_unshift( $links, $open );
	return $links;
}
add_filter( 'plugin_action_links_' . plugin_basename( __FILE__ ), 'stowflow_wc_action_links' );

/**
 * The page.
 */
function stowflow_wc_page() {
	if ( ! current_user_can( 'manage_woocommerce' ) ) {
		wp_die( esc_html__( 'You do not have permission to open this page.', 'stowflow-for-woocommerce' ) );
	}

	$site      = stowflow_wc_site();
	$problems  = stowflow_wc_problems();
	$webhooks  = stowflow_wc_active_webhooks();
	$connected = is_int( $webhooks ) && $webhooks > 0;
	$connect   = STOWFLOW_WC_APP . '#connect-woocommerce=' . rawurlencode( $site );
	$keys_page = admin_url( 'admin.php?page=wc-settings&tab=advanced&section=keys' );

	echo '<div class="wrap">';
	echo '<h1>' . esc_html__( 'StowFlow for WooCommerce', 'stowflow-for-woocommerce' ) . '</h1>';

	if ( $connected ) {
		echo '<div class="notice notice-success inline"><p><strong>' . esc_html__( 'This shop is connected to StowFlow.', 'stowflow-for-woocommerce' ) . '</strong></p></div>';
		echo '<p>' . esc_html__( 'New orders that need sending appear on your team\'s pick list by themselves. An order cancelled here is marked in StowFlow.', 'stowflow-for-woocommerce' ) . '</p>';
		echo '<p><a class="button button-primary" href="' . esc_url( STOWFLOW_WC_APP ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Open StowFlow', 'stowflow-for-woocommerce' ) . '</a></p>';
		echo '<h2>' . esc_html__( 'To disconnect', 'stowflow-for-woocommerce' ) . '</h2>';
		echo '<p>' . esc_html__( 'In StowFlow, open Settings → Integrations → WooCommerce and press Disconnect. New orders then stop arriving there.', 'stowflow-for-woocommerce' ) . '</p>';
		echo '<p>' . esc_html__( 'To remove StowFlow\'s access completely, also delete its key here:', 'stowflow-for-woocommerce' ) . ' <a href="' . esc_url( $keys_page ) . '">' . esc_html__( 'WooCommerce → Settings → Advanced → REST API', 'stowflow-for-woocommerce' ) . '</a></p>';
	} else {
		if ( null === $webhooks ) {
			echo '<div class="notice notice-warning inline"><p>' . esc_html__( 'WooCommerce did not say whether this shop is connected. You can still connect it below.', 'stowflow-for-woocommerce' ) . '</p></div>';
		}
		foreach ( $problems as $problem ) {
			echo '<div class="notice notice-error inline"><p>' . esc_html( $problem ) . '</p></div>';
		}
		echo '<p>' . esc_html__( 'StowFlow is a warehouse and inventory system. Connect this shop and every new order that needs sending appears on your team\'s pick list, ready to be picked by scanning with a phone.', 'stowflow-for-woocommerce' ) . '</p>';
		if ( $problems ) {
			echo '<p><em>' . esc_html__( 'Put right what is marked above, then open this page again to connect.', 'stowflow-for-woocommerce' ) . '</em></p>';
		} else {
			echo '<h2>' . esc_html__( 'Connect this shop', 'stowflow-for-woocommerce' ) . '</h2>';
			echo '<ol>';
			echo '<li>' . esc_html__( 'Press the button below. StowFlow opens: sign in, or start a free trial.', 'stowflow-for-woocommerce' ) . '</li>';
			echo '<li>' . esc_html__( 'In StowFlow, press Connect WooCommerce. Your shop\'s address is already filled in.', 'stowflow-for-woocommerce' ) . '</li>';
			echo '<li>' . esc_html__( 'Your shop asks you to approve StowFlow. Approve, and new orders start arriving.', 'stowflow-for-woocommerce' ) . '</li>';
			echo '</ol>';
			echo '<p><a class="button button-primary button-hero" href="' . esc_url( $connect ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Connect to StowFlow', 'stowflow-for-woocommerce' ) . '</a></p>';
			/* translators: %s: this shop's web address, for example shop.com */
			echo '<p class="description">' . esc_html( sprintf( __( 'Your shop\'s address, as StowFlow will ask for it: %s', 'stowflow-for-woocommerce' ), $site ) ) . '</p>';
		}
	}

	echo '<h2>' . esc_html__( 'What StowFlow reads', 'stowflow-for-woocommerce' ) . '</h2>';
	echo '<ul class="ul-disc">';
	echo '<li>' . esc_html__( 'Of each order: its number, its status, and its products (SKU, name and quantity). Nothing else.', 'stowflow-for-woocommerce' ) . '</li>';
	echo '<li>' . esc_html__( 'It never keeps your customers\' names, phone numbers or addresses.', 'stowflow-for-woocommerce' ) . '</li>';
	echo '<li>' . esc_html__( 'The key it asks for can read and write, because WooCommerce lets only such a key set up order notifications. StowFlow reads orders and sets up its own notifications. It changes nothing else in your shop.', 'stowflow-for-woocommerce' ) . '</li>';
	echo '</ul>';
	echo '<p>' . esc_html__( 'StowFlow is a paid service with a free trial. This plugin is free and sends nothing anywhere by itself.', 'stowflow-for-woocommerce' ) . '</p>';
	echo '<p>';
	echo '<a href="' . esc_url( 'https://stowflow.ae/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'About StowFlow', 'stowflow-for-woocommerce' ) . '</a> · ';
	echo '<a href="' . esc_url( 'https://stowflow.ae/terms.html' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Terms', 'stowflow-for-woocommerce' ) . '</a> · ';
	echo '<a href="' . esc_url( 'https://stowflow.ae/privacy.html' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Privacy', 'stowflow-for-woocommerce' ) . '</a> · ';
	echo '<a href="' . esc_url( 'mailto:hello@stowflow.ae' ) . '">hello@stowflow.ae</a>';
	echo '</p>';
	echo '</div>';
}
