<?php
/**
 * The chat on the shop: the bundled loader and the basket bridge, printed
 * when the switch allows it and never on the basket or checkout.
 *
 * @package MenoBridge_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Prints the loader (E1) and the cart bridge. Reads only the plugin's own
 * options, so a page load never calls MenoBridge, except for the owner's
 * preview token (D50). For everyone, the loader is told where the basket is,
 * so the chat waits for a product MenoBridge lists (shop chat D3).
 */
final class MenoBridge_WC_Storefront {

	const LOADER = 'menobridge-wc-loader';
	const BRIDGE = 'menobridge-wc-cart-bridge';

	/**
	 * The loader's data- attributes for this page, empty when it is not printed.
	 *
	 * @var array
	 */
	private static $attributes = array();

	/**
	 * Hooks the scripts and the loader's attributes.
	 */
	public static function boot() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_filter( 'wp_script_attributes', array( __CLASS__, 'script_attributes' ) );
	}

	/**
	 * Everyone needs the terms accepted (decision 4, A1) and a shop that
	 * sells only to its own country (E17, D11).
	 *
	 * @param array $settings The settings.
	 * @return bool
	 */
	public static function everyone_allowed( array $settings ) {
		return ! empty( $settings['terms_accepted'] ) && empty( $settings['multi_country'] );
	}

	/**
	 * What the switch means today: off unless the shop is connected and
	 * served; Everyone that is no longer allowed falls back to Only me.
	 *
	 * @param array $settings The settings.
	 * @return string off, owner or everyone.
	 */
	public static function effective_mode( array $settings ) {
		if ( '' === $settings['store_id'] || ! in_array( $settings['status'], array( 'active', 'needs_reconnect' ), true ) ) {
			return 'off';
		}
		if ( 'everyone' === $settings['chat_mode'] ) {
			return self::everyone_allowed( $settings ) ? 'everyone' : 'owner';
		}
		return 'owner' === $settings['chat_mode'] ? 'owner' : 'off';
	}

	/**
	 * Enqueues the bridge and the loader where the switch allows.
	 */
	public static function enqueue() {
		if ( is_admin() || is_cart() || is_checkout() ) {
			return;
		}
		$settings = MenoBridge_WC_Connection::settings();
		$mode     = self::effective_mode( $settings );
		if ( 'off' === $mode ) {
			return;
		}
		$attributes = array(
			'data-store'  => $settings['store_id'],
			'data-origin' => MenoBridge_WC_Connection::service_url(),
			'data-cart'   => 'events',
			'data-locale' => str_replace( '_', '-', get_locale() ),
		);
		if ( 'everyone' === $mode ) {
			/* The Store API's cart as a path on this site, query kept, so plain permalinks' /?rest_route= works too. The owner's preview keeps its launcher. */
			$cart                        = wp_parse_url( rest_url( 'wc/store/v1/cart' ) );
			$attributes['data-basket']   = 'woocommerce';
			$attributes['data-cart-url'] = ( isset( $cart['path'] ) ? $cart['path'] : '/' ) . ( isset( $cart['query'] ) ? '?' . $cart['query'] : '' );
		}
		if ( 'owner' === $mode ) {
			if ( ! current_user_can( 'manage_woocommerce' ) ) {
				return;
			}
			/* The owner's page carries their preview token: no page cache may keep it for a guest (hazard log, HZ-37). */
			if ( ! defined( 'DONOTCACHEPAGE' ) ) {
				define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- the constant page caches read.
			}
			$token = MenoBridge_WC_Connection::preview_token();
			if ( '' !== $token ) {
				$attributes['data-preview']       = 'owner';
				$attributes['data-preview-token'] = $token;
			}
		}
		self::$attributes = $attributes;
		wp_enqueue_script(
			self::BRIDGE,
			plugins_url( 'assets/js/cart-bridge.js', MENOBRIDGE_WC_FILE ),
			array(),
			MENOBRIDGE_WC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_add_inline_script(
			self::BRIDGE,
			'window.menobridgeWcCart = ' . wp_json_encode(
				array(
					'cartUrl' => rest_url( 'wc/store/v1/cart' ),
					'addUrl'  => rest_url( 'wc/store/v1/cart/add-item' ),
				)
			) . ';',
			'before'
		);
		if ( ! wp_is_block_theme() ) {
			wp_enqueue_script( 'wc-cart-fragments' );
		}
		wp_enqueue_script(
			self::LOADER,
			plugins_url( 'assets/js/widget.js', MENOBRIDGE_WC_FILE ),
			array(),
			MENOBRIDGE_WC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
	}

	/**
	 * Adds the loader's data- attributes to its own tag (WordPress 6.4+
	 * prints enqueued scripts through wp_get_script_tag, which applies this
	 * filter). The loader reads them from document.currentScript.
	 *
	 * @param array $attributes The tag's attributes.
	 * @return array
	 */
	public static function script_attributes( $attributes ) {
		if ( is_array( $attributes ) && isset( $attributes['id'] ) && self::LOADER . '-js' === $attributes['id'] && array() !== self::$attributes ) {
			return array_merge( $attributes, self::$attributes );
		}
		return $attributes;
	}
}
