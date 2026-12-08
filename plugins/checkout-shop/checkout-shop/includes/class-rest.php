<?php

defined( 'ABSPATH' ) || exit;

class Checkout_Shop_Rest {

	const ROUTE_NAMESPACE   = 'checkout-shop/v1';
	const ROUTE_PREFIX      = 'checkout-shop/';
	const WOOCOMMERCE_ROUTE = 'wc/';
	const STORE_API_ROUTE   = 'wc/store';

	public static function register() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'woocommerce_rest_is_request_to_rest_api', array( __CLASS__, 'is_request_to_rest_api' ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/status',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
			)
		);

		register_rest_route(
			self::ROUTE_NAMESPACE,
			'/disconnect',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'disconnect' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'args'                => array(
					'apiKeyId' => array(
						'required' => true,
						'type'     => 'integer',
						'minimum'  => 1,
					),
				),
			)
		);
	}

	public static function can_manage() {
		return current_user_can( Checkout_Shop_Connection::CAPABILITY );
	}

	public static function status() {
		return rest_ensure_response(
			array(
				'pluginVersion'      => CHECKOUT_SHOP_VERSION,
				'woocommerceVersion' => Checkout_Shop_Connection::woocommerce_version(),
				'wordpressVersion'   => (string) get_bloginfo( 'version' ),
				'php'                => PHP_MAJOR_VERSION . '.' . PHP_MINOR_VERSION,
				'checkoutKind'       => Checkout_Shop_Connection::checkout_kind(),
				'hpos'               => self::hpos_enabled(),
				'cacheCompat'        => Checkout_Shop_Cache_Compat::active_plugins(),
				'clicksWritten30d'   => Checkout_Shop_Click::written_recently(),
			)
		);
	}

	public static function disconnect( $request ) {
		return rest_ensure_response(
			array( 'revoked' => Checkout_Shop_Connection::revoke_key( (int) $request->get_param( 'apiKeyId' ) ) )
		);
	}

	public static function hpos_enabled() {
		$order_util = '\Automattic\WooCommerce\Utilities\OrderUtil';

		if ( ! class_exists( $order_util ) || ! method_exists( $order_util, 'custom_orders_table_usage_is_enabled' ) ) {
			return false;
		}

		return (bool) call_user_func( array( $order_util, 'custom_orders_table_usage_is_enabled' ) );
	}

	public static function is_request_to_rest_api( $is_request ) {
		if ( $is_request ) {
			return $is_request;
		}

		$route = strtolower( trim( urldecode( self::requested_route() ), '/' ) );

		if ( 0 === strpos( $route, self::ROUTE_PREFIX ) ) {
			return true;
		}

		$store_api = self::STORE_API_ROUTE === $route || 0 === strpos( $route, self::STORE_API_ROUTE . '/' );

		return 0 === strpos( $route, self::WOOCOMMERCE_ROUTE ) && ! $store_api;
	}

	public static function requested_route() {
		global $wp;

		if ( is_object( $wp ) && isset( $wp->query_vars['rest_route'] ) && is_string( $wp->query_vars['rest_route'] ) ) {
			return ltrim( $wp->query_vars['rest_route'], '/' );
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the REST route of the current request.
		if ( isset( $_GET['rest_route'] ) && is_string( $_GET['rest_route'] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only check of the REST route of the current request.
			return self::is_rest_dispatch() ? ltrim( sanitize_text_field( wp_unslash( $_GET['rest_route'] ) ), '/' ) : '';
		}

		$request_uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';
		$path        = (string) wp_parse_url( $request_uri, PHP_URL_PATH );
		$prefix      = '/' . trailingslashit( rest_get_url_prefix() );
		$start       = strpos( $path, $prefix );

		return false === $start ? '' : substr( $path, $start + strlen( $prefix ) );
	}

	private static function is_rest_dispatch() {
		if ( function_exists( 'wp_is_rest_endpoint' ) ) {
			return wp_is_rest_endpoint();
		}

		return defined( 'REST_REQUEST' ) && REST_REQUEST;
	}
}
