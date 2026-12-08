<?php
/**
 * Puts the popup runtime on the storefront (docs/baglanti-sozlesmesi.md §5.2).
 *
 * The runtime is the Shopify theme extension's popups-runtime.js (copied by
 * bin/sync-runtime); assets/js/woocommerce.js fills its platform hooks: API
 * calls go through this plugin's REST routes, cart attributes live in the
 * WooCommerce session, coupons and set products go through wc-ajax.
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Storefront assets, config and the cart actions the runtime calls.
 */
class Kairopop_Storefront {

	const PENDING_COUPON = 'kairopop_coupon';
	const COUPON_PARAM   = 'kairopop_coupon';

	/**
	 * Nonce of the cart actions and the coupon link, sent as a query arg (the body
	 * is JSON). WordPress gives every guest the same nonce; WooCommerce ties the
	 * ones whose action starts with "woocommerce" to the guest's session, so one
	 * visitor's nonce is not valid for another. It is not printed in the page (the
	 * session may not exist yet, and pages are cached): the runtime asks
	 * ajax_nonce() for it before its first cart action.
	 */
	const NONCE_ACTION = 'woocommerce-kairopop-storefront';
	const NONCE_PARAM  = 'kairopop_nonce';

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		if ( ! Kairopop_Connection::is_connected() ) {
			return;
		}
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue' ) );
		add_action( 'wc_ajax_kairopop_nonce', array( __CLASS__, 'ajax_nonce' ) );
		add_action( 'wc_ajax_kairopop_stamp', array( __CLASS__, 'ajax_stamp' ) );
		add_action( 'wc_ajax_kairopop_add_to_cart', array( __CLASS__, 'ajax_add_to_cart' ) );
		add_action( 'template_redirect', array( __CLASS__, 'take_coupon_link' ) );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'apply_pending_coupon' ), 20 );
	}

	/**
	 * Runtime, its stylesheet and the page's config.
	 *
	 * @return void
	 */
	public static function enqueue() {
		if ( is_admin() || wp_doing_ajax() ) {
			return;
		}
		$base = plugins_url( 'assets/', KAIROPOP_FILE );
		wp_enqueue_style( 'kairopop-runtime', $base . 'runtime/popups-runtime.css', array(), KAIROPOP_VERSION );
		wp_enqueue_script( 'kairopop-woocommerce', $base . 'js/woocommerce.js', array(), KAIROPOP_VERSION, array( 'in_footer' => true ) );
		wp_enqueue_script( 'kairopop-runtime', $base . 'runtime/popups-runtime.js', array( 'kairopop-woocommerce' ), KAIROPOP_VERSION, array( 'in_footer' => true ) );
		wp_add_inline_script( 'kairopop-woocommerce', 'window.__AI_POPUPS__ = ' . wp_json_encode( self::config() ) . ';', 'before' );
	}

	/**
	 * What the runtime reads from window.__AI_POPUPS__ (same keys as the Shopify embed block).
	 *
	 * @return array
	 */
	public static function config() {
		$customer_orders = null;
		if ( is_user_logged_in() ) {
			$customer_orders = (int) wc_get_customer_order_count( get_current_user_id() );
		}
		$country = WC()->customer ? WC()->customer->get_billing_country() : '';
		if ( '' === $country ) {
			// Local database only: no third-party lookup on every page view.
			$location = WC_Geolocation::geolocate_ip( '', true, false );
			$country  = isset( $location['country'] ) ? $location['country'] : '';
		}
		$privacy = get_privacy_policy_url();

		return array(
			'shop'           => (string) wp_parse_url( home_url(), PHP_URL_HOST ),
			'proxyBase'      => rest_url( Kairopop_Rest::NAMESPACE_V1 . '/storefront' ),
			'customerOrders' => $customer_orders,
			'pageType'       => self::page_type(),
			'country'        => $country ? $country : null,
			'cartCount'      => WC()->cart ? (int) WC()->cart->get_cart_contents_count() : 0,
			'shopName'       => get_bloginfo( 'name' ),
			'privacyUrl'     => $privacy ? $privacy : null,
			'locale'         => str_replace( '_', '-', determine_locale() ),
			// REST nonce of the storefront proxy's POST routes (Kairopop_Rest::storefront_permission()).
			'restNonce'      => wp_create_nonce( 'wp_rest' ),
			'woocommerce'    => array(
				'nonceParam'  => self::NONCE_PARAM,
				'homeUrl'     => home_url( '/' ),
				'ajaxUrl'     => WC_AJAX::get_endpoint( '%%endpoint%%' ),
				'cartUrl'     => rest_url( 'wc/store/v1/cart' ),
				'couponParam' => self::COUPON_PARAM,
			),
		);
	}

	/**
	 * Page kind with Shopify's request.page_type names, for the runtime's page targeting.
	 *
	 * @return string|null
	 */
	private static function page_type() {
		if ( is_front_page() ) {
			return 'index';
		}
		if ( is_product() ) {
			return 'product';
		}
		if ( is_shop() || is_product_taxonomy() ) {
			return 'collection';
		}
		if ( is_cart() ) {
			return 'cart';
		}
		if ( is_checkout() ) {
			return 'checkout';
		}
		return null;
	}

	/**
	 * Session for a shopper who may not have one yet; the cookie keeps it across pages.
	 *
	 * @return WC_Session|null
	 */
	private static function session() {
		if ( ! WC()->session ) {
			return null;
		}
		if ( ! WC()->session->has_session() ) {
			WC()->session->set_customer_session_cookie( true );
		}
		return WC()->session;
	}

	/**
	 * POST ?wc-ajax=kairopop_nonce: starts the shopper's session and answers with
	 * the nonce tied to it. Reads no input and changes nothing else; another site
	 * can send the request but cannot read the answer.
	 *
	 * @return void
	 */
	public static function ajax_nonce() {
		if ( ! self::session() ) {
			wp_send_json( array( 'ok' => false ), 503 );
		}
		wc_nocache_headers();
		wp_send_json(
			array(
				'ok'    => true,
				'nonce' => wp_create_nonce( self::NONCE_ACTION ),
			)
		);
	}

	/**
	 * Nonce check of the wc-ajax actions. They act on the shopper's own cart and
	 * session, like WooCommerce's add to cart, so there is no capability to check.
	 *
	 * @return void
	 */
	private static function guard() {
		if ( ! check_ajax_referer( self::NONCE_ACTION, self::NONCE_PARAM, false ) ) {
			wp_send_json(
				array(
					'ok'   => false,
					'code' => 'invalid_nonce',
				),
				403
			);
		}
	}

	/**
	 * POST ?wc-ajax=kairopop_stamp {"attributes": {...}}: the Shopify cart attributes, kept in the session.
	 *
	 * @return void
	 */
	public static function ajax_stamp() {
		self::guard();
		$body    = json_decode( (string) file_get_contents( 'php://input' ), true );
		$patch   = is_array( $body ) && isset( $body['attributes'] ) && is_array( $body['attributes'] ) ? $body['attributes'] : array();
		$session = self::session();
		if ( ! $session ) {
			wp_send_json( array( 'ok' => false ), 503 );
		}
		$current = $session->get( Kairopop_Orders::SESSION_KEY );
		$current = is_array( $current ) ? $current : array();
		foreach ( $patch as $name => $value ) {
			$name = (string) $name;
			if ( preg_match( '/^aip_[a-z0-9_\-]{1,64}$/', $name ) && is_scalar( $value ) ) {
				$current[ $name ] = substr( sanitize_text_field( (string) $value ), 0, 128 );
			}
		}
		// Bounded: one campaign id, one visitor id and a few lift tests.
		$session->set( Kairopop_Orders::SESSION_KEY, array_slice( $current, -20, null, true ) );
		wp_send_json( array( 'ok' => true ) );
	}

	/**
	 * POST ?wc-ajax=kairopop_add_to_cart {"id": 12}: a set offer's product or its only variation.
	 *
	 * @return void
	 */
	public static function ajax_add_to_cart() {
		self::guard();
		$body    = json_decode( (string) file_get_contents( 'php://input' ), true );
		$id      = is_array( $body ) && isset( $body['id'] ) ? absint( $body['id'] ) : 0;
		$product = $id ? wc_get_product( $id ) : null;
		if ( ! $product || ! $product->is_purchasable() || ! $product->is_in_stock() || ! WC()->cart ) {
			wp_send_json( array( 'ok' => false ), 422 );
		}
		self::session();
		if ( $product->is_type( 'variation' ) ) {
			$added = WC()->cart->add_to_cart( $product->get_parent_id(), 1, $product->get_id(), $product->get_variation_attributes() );
		} else {
			$added = WC()->cart->add_to_cart( $product->get_id(), 1 );
		}
		wc_clear_notices();
		wp_send_json( array( 'ok' => (bool) $added ), $added ? 200 : 422 );
	}

	/**
	 * ?kairopop_coupon=CODE&redirect=/path&kairopop_nonce=N: Shopify's /discount/<code>
	 * link. The code is applied now when the cart allows it, else when the shopper adds
	 * to the cart. It acts on the shopper's own cart, like the wc-ajax actions, so the
	 * nonce is the check; a link without a valid one only redirects.
	 *
	 * @return void
	 */
	public static function take_coupon_link() {
		if ( ! isset( $_GET[ self::COUPON_PARAM ] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- only detects the link; the nonce is checked below before anything is read or stored.
			return;
		}
		$nonce    = isset( $_GET[ self::NONCE_PARAM ] ) ? sanitize_text_field( wp_unslash( $_GET[ self::NONCE_PARAM ] ) ) : '';
		$valid    = (bool) wp_verify_nonce( $nonce, self::NONCE_ACTION );
		$fallback = remove_query_arg( array( self::COUPON_PARAM, 'redirect', self::NONCE_PARAM ) );
		if ( ! $valid ) {
			wp_safe_redirect( $fallback );
			exit;
		}
		$code     = wc_format_coupon_code( sanitize_text_field( wp_unslash( $_GET[ self::COUPON_PARAM ] ) ) );
		$redirect = isset( $_GET['redirect'] ) ? esc_url_raw( wp_unslash( $_GET['redirect'] ) ) : '';

		$session = self::session();
		if ( '' !== $code && $session ) {
			$session->set( self::PENDING_COUPON, $code );
			self::apply_pending_coupon();
		}
		// The runtime sends a path on this site, as window.location gives it.
		wp_safe_redirect( '' !== $redirect && '/' === $redirect[0] && '/' !== substr( $redirect, 1, 1 ) ? $redirect : $fallback );
		exit;
	}

	/**
	 * Applies the code a popup handed out once the cart has something it can apply to.
	 *
	 * @return void
	 */
	public static function apply_pending_coupon() {
		if ( ! WC()->session || ! WC()->cart ) {
			return;
		}
		$code = (string) WC()->session->get( self::PENDING_COUPON );
		if ( '' === $code ) {
			return;
		}
		if ( WC()->cart->has_discount( $code ) ) {
			WC()->session->set( self::PENDING_COUPON, null );
			return;
		}
		if ( WC()->cart->is_empty() ) {
			return;
		}
		$coupon = new WC_Coupon( $code );
		if ( ! $coupon->get_id() ) {
			WC()->session->set( self::PENDING_COUPON, null );
			return;
		}
		$discounts = new WC_Discounts( WC()->cart );
		if ( is_wp_error( $discounts->is_coupon_valid( $coupon ) ) ) {
			// Minimum spend and the like: try again as the cart grows.
			return;
		}
		if ( WC()->cart->apply_coupon( $code ) ) {
			WC()->session->set( self::PENDING_COUPON, null );
		}
	}
}
