<?php
/**
 * Product reviews from Inboxy on the WooCommerce product page (REV, 2026-11-20).
 *
 * Shoppers rate their order on Inboxy's review page (stars, text, photos). The
 * merchant publishes the good ones in Inboxy and switches «Show on the store»
 * on. This class puts them on the product page with Inboxy's reviews widget:
 *
 *  - automatically under the product summary (WooCommerce's own reviews tab is
 *    untouched), plus a star badge under the title, once Inboxy says the
 *    store is on — filter `inboxy_reviews_auto_place` returns false to stop it;
 *  - anywhere with the shortcode `[inboxy_reviews]` (optional `product_id`).
 *
 * Like the chat widget, everything is configured in Inboxy, not here: the
 * plugin only caches the store's public reviews key. The key is fetched in the
 * admin (at most every six hours, never on a shopper's page load) and reads
 * published reviews only, so printing it in the page is safe.
 *
 * Nothing is printed when the plugin has no key, Inboxy says the store is off,
 * or the page is not a product. The widget itself prints nothing for a product
 * with no published review.
 *
 * @package Inboxy_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Inboxy product reviews on the storefront.
 */
class Inboxy_Reviews {

	/**
	 * Cached `{ enabled, key }` from Inboxy.
	 */
	const OPTION = 'inboxy_reviews';

	/**
	 * Throttle for the admin refresh.
	 */
	const REFRESH_TRANSIENT = 'inboxy_reviews_refresh';

	/**
	 * Script handle.
	 */
	const HANDLE = 'inboxy-reviews-widget';

	/**
	 * Where the widget lives.
	 */
	const WIDGET_URL = INBOXY_API_URL . '/reviews-widget.js';

	/**
	 * Register the shortcode and the product page hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_shortcode( 'inboxy_reviews', array( __CLASS__, 'shortcode' ) );
		add_action( 'admin_init', array( __CLASS__, 'maybe_refresh' ) );
		add_action( 'woocommerce_after_single_product_summary', array( __CLASS__, 'auto_reviews' ), 14 );
		add_action( 'woocommerce_single_product_summary', array( __CLASS__, 'auto_stars' ), 6 );
	}

	/**
	 * The cached config, shape-checked.
	 *
	 * @return array `enabled` (bool) and `key` (string, '' when none).
	 */
	public static function config() {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		$key    = isset( $stored['key'] ) && is_string( $stored['key'] ) ? $stored['key'] : '';
		if ( ! preg_match( '/^[A-Za-z0-9_-]{22,64}$/', $key ) ) {
			$key = '';
		}
		return array(
			'enabled' => ! empty( $stored['enabled'] ) && '' !== $key,
			'key'     => $key,
		);
	}

	/**
	 * Ask Inboxy for the reviews config, at most every six hours, from the admin.
	 *
	 * @param bool $force Skip the throttle (connect, tests).
	 * @return array|WP_Error The stored config, or why it could not be read.
	 */
	public static function maybe_refresh( $force = false ) {
		if ( ! $force ) {
			// `admin_init` also runs for admin-ajax.php, which themes call from the
			// storefront (cart fragments, quick view). Only a store manager's own
			// admin page view may wait on Inboxy.
			if ( ( function_exists( 'wp_doing_ajax' ) && wp_doing_ajax() ) || ! current_user_can( 'manage_woocommerce' ) ) {
				return self::config();
			}
			if ( get_transient( self::REFRESH_TRANSIENT ) ) {
				return self::config();
			}
		}

		$security = new Inboxy_Security();
		$token    = $security->get_api_token();
		if ( ! $token ) {
			return new WP_Error( 'inboxy_not_connected', __( 'Connect the plugin to Inboxy first.', 'inboxy-for-woocommerce' ) );
		}

		$api      = new Inboxy_API( $token );
		$response = $api->get_reviews_config();
		if ( is_wp_error( $response ) ) {
			// A 404 means reviews are off for this account (or an older Inboxy):
			// forget any old key so nothing stale stays on the storefront. Any
			// other failure keeps the cached key and is retried on the next admin
			// page view (the throttle is only set after an answer).
			$err = $response->get_error_data();
			if ( is_array( $err ) && isset( $err['status_code'] ) && 404 === (int) $err['status_code'] ) {
				update_option(
					self::OPTION,
					array(
						'enabled' => false,
						'key'     => '',
					),
					false
				);
				set_transient( self::REFRESH_TRANSIENT, 1, 6 * HOUR_IN_SECONDS );
			}
			return $response;
		}
		set_transient( self::REFRESH_TRANSIENT, 1, 6 * HOUR_IN_SECONDS );

		$data = isset( $response['data'] ) && is_array( $response['data'] ) ? $response['data'] : $response;
		update_option(
			self::OPTION,
			array(
				'enabled' => ! empty( $data['enabled'] ),
				'key'     => isset( $data['key'] ) && is_string( $data['key'] ) ? $data['key'] : '',
			),
			false
		);
		return self::config();
	}

	/**
	 * The widget mount for one product.
	 *
	 * @param string $type       `reviews` or `stars`.
	 * @param int    $product_id WooCommerce product (post) id.
	 * @return string HTML, or '' when there is nothing to show.
	 */
	public static function markup( $type, $product_id ) {
		$config     = self::config();
		$product_id = absint( $product_id );
		if ( ! $config['enabled'] || ! $product_id ) {
			return '';
		}
		wp_enqueue_script(
			self::HANDLE,
			self::WIDGET_URL,
			array(),
			INBOXY_WC_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'async',
			)
		);

		$attr = 'stars' === $type ? 'data-inboxy-stars' : 'data-inboxy-reviews';
		$tag  = 'stars' === $type ? 'span' : 'div';
		$lang = function_exists( 'determine_locale' ) ? determine_locale() : get_locale();
		return sprintf(
			'<%1$s %2$s data-key="%3$s" data-product-id="%4$s" data-lang="%5$s"></%1$s>',
			$tag,
			$attr,
			esc_attr( $config['key'] ),
			esc_attr( (string) $product_id ),
			esc_attr( substr( (string) $lang, 0, 2 ) )
		);
	}

	/**
	 * `[inboxy_reviews]` or `[inboxy_reviews product_id="123" type="stars"]`.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string HTML.
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'product_id' => 0,
				'type'       => 'reviews',
			),
			is_array( $atts ) ? $atts : array(),
			'inboxy_reviews'
		);
		$id   = absint( $atts['product_id'] );
		if ( ! $id && function_exists( 'get_the_ID' ) ) {
			$id = absint( get_the_ID() );
		}
		return self::markup( 'stars' === $atts['type'] ? 'stars' : 'reviews', $id );
	}

	/**
	 * Whether the automatic placement is on: Inboxy says the store is on and
	 * no filter turned it off.
	 *
	 * @return bool
	 */
	private static function auto_on() {
		$config = self::config();
		/**
		 * Filters automatic placement of review widgets on product pages.
		 *
		 * @since 2.1.0
		 * @param bool $enabled Whether to place the widgets automatically.
		 */
		return $config['enabled'] && (bool) apply_filters( 'inboxy_reviews_auto_place', true );
	}

	/**
	 * Under the product summary.
	 *
	 * @return void
	 */
	public static function auto_reviews() {
		if ( ! self::auto_on() || ! function_exists( 'get_the_ID' ) ) {
			return;
		}
		echo self::markup( 'reviews', get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in markup().
	}

	/**
	 * The star badge under the product title.
	 *
	 * @return void
	 */
	public static function auto_stars() {
		if ( ! self::auto_on() || ! function_exists( 'get_the_ID' ) ) {
			return;
		}
		echo self::markup( 'stars', get_the_ID() ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts in markup().
	}
}
