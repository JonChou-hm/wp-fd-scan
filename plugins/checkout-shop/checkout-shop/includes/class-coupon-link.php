<?php

defined( 'ABSPATH' ) || exit;

class Checkout_Shop_Coupon_Link {

	const QUERY_ARG    = 'cko_coupon';
	const COOKIE_NAME  = 'checkout_cko_coupon';
	const SESSION_KEY  = 'checkout_shop_coupon';
	const MAX_LENGTH   = 64;
	const CODE_PATTERN = '/^[a-z0-9]+$/i';

	public static function register() {
		add_action( 'woocommerce_cart_loaded_from_session', array( __CLASS__, 'apply_on_cart_load' ), 20, 1 );
		add_action( 'woocommerce_add_to_cart', array( __CLASS__, 'apply_on_add_to_cart' ), 20, 0 );
		add_action( 'woocommerce_removed_coupon', array( __CLASS__, 'remember_removal' ), 10, 1 );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'forget' ), 10, 0 );
		add_action( Checkout_Shop_Click::STORE_API_HOOK, array( __CLASS__, 'forget' ), 10, 0 );

		$legacy_hook = Checkout_Shop_Click::legacy_blocks_hook( Checkout_Shop_Click::blocks_version() );

		if ( null !== $legacy_hook ) {
			add_action( $legacy_hook, array( __CLASS__, 'forget' ), 10, 0 );
		}
	}

	public static function normalize( $value ) {
		if ( ! is_string( $value ) || strlen( $value ) > self::MAX_LENGTH ) {
			return '';
		}

		$code = (string) wc_format_coupon_code( $value );

		// Check Out only issues codes with letters and digits (COUPON_CODE_PATTERN in the API).
		return 1 === preg_match( self::CODE_PATTERN, $code ) ? $code : '';
	}

	public static function apply_on_cart_load( $cart ) {
		self::remember_from_link();
		self::apply( $cart );
	}

	public static function apply_on_add_to_cart() {
		self::remember_from_link();
		self::apply( WC()->cart );
	}

	public static function remember_from_link() {
		$session = self::session();

		if ( null === $session || ! wc_coupons_enabled() ) {
			return;
		}

		$code = self::code_from_request();
		self::forget_cookie();

		if ( '' === $code ) {
			return;
		}

		$stored = self::stored( $session );

		if ( null !== $stored && $stored['code'] === $code ) {
			return;
		}

		$session->set( self::SESSION_KEY, array( 'code' => $code, 'removed' => false ) );
		self::keep_visitor_session( $session );
	}

	public static function apply( $cart ) {
		$session = self::session();
		$stored  = null === $session ? null : self::stored( $session );

		if ( null === $stored || $stored['removed'] || ! wc_coupons_enabled() || ! is_object( $cart ) || $cart->is_empty() || $cart->has_discount( $stored['code'] ) ) {
			return;
		}

		if ( array() !== $cart->get_applied_coupons() ) {
			$session->set( self::SESSION_KEY, null );
			return;
		}

		$notices = wc_get_notices();

		if ( ! $cart->apply_coupon( $stored['code'] ) ) {
			wc_set_notices( $notices );
			$session->set( self::SESSION_KEY, null );
		}
	}

	public static function remember_removal( $coupon_code ) {
		$session = self::session();
		$stored  = null === $session ? null : self::stored( $session );

		if ( null === $stored || self::normalize( $coupon_code ) !== $stored['code'] ) {
			return;
		}

		$session->set( self::SESSION_KEY, array( 'code' => $stored['code'], 'removed' => true ) );
	}

	public static function forget() {
		$session = self::session();

		if ( null !== $session ) {
			$session->set( self::SESSION_KEY, null );
		}

		self::forget_cookie();
	}

	private static function code_from_request() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public link parameter, no action on behalf of a user.
		if ( isset( $_GET[ self::QUERY_ARG ] ) ) {
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public link parameter, no action on behalf of a user.
			return self::normalize( sanitize_text_field( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) );
		}

		return isset( $_COOKIE[ self::COOKIE_NAME ] ) ? self::normalize( sanitize_text_field( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) ) ) : '';
	}

	private static function forget_cookie() {
		if ( ! isset( $_COOKIE[ self::COOKIE_NAME ] ) ) {
			return;
		}

		if ( Checkout_Shop_Click::write_cookie( self::COOKIE_NAME, '', time() - DAY_IN_SECONDS, is_ssl() ) ) {
			unset( $_COOKIE[ self::COOKIE_NAME ] );
		}
	}

	private static function session() {
		$woocommerce = WC();

		return isset( $woocommerce->session ) && is_object( $woocommerce->session ) ? $woocommerce->session : null;
	}

	private static function stored( $session ) {
		$stored = $session->get( self::SESSION_KEY );

		if ( ! is_array( $stored ) || ! isset( $stored['code'] ) || ! is_string( $stored['code'] ) || '' === $stored['code'] ) {
			return null;
		}

		return array(
			'code'    => $stored['code'],
			'removed' => ! empty( $stored['removed'] ),
		);
	}

	private static function keep_visitor_session( $session ) {
		if ( headers_sent() || ! method_exists( $session, 'has_session' ) || ! method_exists( $session, 'set_customer_session_cookie' ) || $session->has_session() ) {
			return;
		}

		$session->set_customer_session_cookie( true );
	}
}
