<?php
/**
 * The storefront: embed.js on every page, and on WooCommerce the Try on buttons and the cart script.
 *
 * @package MirrorTry
 */

defined( 'ABSPATH' ) || exit;

final class Mirrortry_Plugin {

	/** The platform: the MIRRORTRY_API constant (wp-config.php, local development) or production. */
	public static function api() {
		return Mirrortry_Settings::api( defined( 'MIRRORTRY_API' ) ? MIRRORTRY_API : null );
	}

	public static function register() {
		add_action( 'init', array( __CLASS__, 'init' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'script_loader_tag', array( __CLASS__, 'tag' ), 10, 2 );
		add_filter( 'plugin_action_links_' . plugin_basename( MIRRORTRY_FILE ), array( __CLASS__, 'links' ) );
	}

	public static function init() {
		if ( '' === Mirrortry_Settings::get()['key'] || ! class_exists( 'WooCommerce' ) ) {
			return;
		}
		$s = Mirrortry_Settings::get();
		if ( $s['product_pages'] ) {
			add_action( 'woocommerce_after_add_to_cart_button', array( 'Mirrortry_Woo', 'product_page' ) );
		}
		if ( $s['grids'] ) {
			add_action( 'woocommerce_after_shop_loop_item', array( 'Mirrortry_Woo', 'grid_item' ), 20 );
		}
	}

	/** Nothing goes on the page until a key is set. */
	public static function enqueue() {
		$s = Mirrortry_Settings::get();
		if ( '' === $s['key'] ) {
			return;
		}
		wp_enqueue_script( 'mirrortry-embed', self::api() . '/embed.js', array(), null, array( 'in_footer' => true, 'strategy' => 'async' ) ); // phpcs:ignore WordPress.WP.EnqueuedResourceParameters.MissingVersion -- the platform versions embed.js itself
		if ( class_exists( 'WooCommerce' ) && ( $s['product_pages'] || $s['grids'] ) && ( is_woocommerce() || is_cart() ) ) {
			wp_enqueue_script( 'mirrortry-woo', plugins_url( 'assets/mirror-try-woo.js', MIRRORTRY_FILE ), array(), MIRRORTRY_VERSION, array( 'in_footer' => true ) );
			// A little room between the theme's Add to cart and our Try on.
			wp_register_style( 'mirrortry-woo', false, array(), MIRRORTRY_VERSION );
			wp_enqueue_style( 'mirrortry-woo' );
			wp_add_inline_style( 'mirrortry-woo', '.single_add_to_cart_button+.mirrortry-trigger,.products .mirrortry-trigger{margin-left:8px;vertical-align:middle}' );
			wp_add_inline_script( 'mirrortry-woo', 'window.mirrortryWoo = ' . wp_json_encode( array( 'storeApi' => esc_url_raw( rest_url( 'wc/store/v1/' ) ) ) ) . ';', 'before' );
		}
	}

	/** embed.js reads its key (and platform) from its own tag, so they go on that tag. */
	public static function tag( $html, $handle ) {
		if ( 'mirrortry-embed' !== $handle ) {
			return $html;
		}
		$attrs = sprintf( ' data-key="%s" data-api="%s"', esc_attr( Mirrortry_Settings::get()['key'] ), esc_attr( self::api() ) );
		return preg_replace( '/<script\b/', '<script' . $attrs, $html, 1 );
	}

	public static function links( $links ) {
		array_unshift( $links, '<a href="' . esc_url( admin_url( 'options-general.php?page=mirror-try' ) ) . '">' . esc_html__( 'Settings', 'mirror-try' ) . '</a>' );
		return $links;
	}
}
