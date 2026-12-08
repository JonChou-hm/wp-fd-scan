<?php

defined( 'ABSPATH' ) || exit;

class Checkout_Shop_Click {

	const META_KEY       = '_checkout_shop_click';
	const COOKIE_NAME    = 'checkout_cko';
	const QUERY_ARG      = 'cko';
	const MAX_AGE        = 2592000;
	const PATTERN        = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/i';
	const SCRIPT_HANDLE  = 'checkout-shop-click';
	const COUNTER_PREFIX = 'checkout_shop_clicks_written_';
	const COUNTER_DAYS   = 30;

	const STORE_API_HOOK          = 'woocommerce_store_api_checkout_update_order_from_request';
	const BLOCKS_HOOK             = 'woocommerce_blocks_checkout_update_order_from_request';
	const EXPERIMENTAL_BLOCKS_HOOK = '__experimental_woocommerce_blocks_checkout_update_order_from_request';

	public static function register() {
		add_action( 'template_redirect', array( __CLASS__, 'remember_from_link' ) );
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'enqueue_script' ) );
		add_action( 'woocommerce_checkout_create_order', array( __CLASS__, 'write_on_checkout' ), 10, 1 );
		add_action( self::STORE_API_HOOK, array( __CLASS__, 'write_on_checkout' ), 10, 1 );

		$legacy_hook = self::legacy_blocks_hook( self::blocks_version() );

		if ( null !== $legacy_hook ) {
			add_action( $legacy_hook, array( __CLASS__, 'write_on_checkout' ), 10, 1 );
		}

		add_action( 'woocommerce_new_order', array( __CLASS__, 'write_on_new_order' ), 10, 2 );
	}

	public static function normalize( $value ) {
		if ( ! is_string( $value ) ) {
			return null;
		}

		$value = trim( $value );

		return preg_match( self::PATTERN, $value ) ? strtolower( $value ) : null;
	}

	public static function current() {
		return isset( $_COOKIE[ self::COOKIE_NAME ] ) ? self::normalize( sanitize_key( wp_unslash( $_COOKIE[ self::COOKIE_NAME ] ) ) ) : null;
	}

	public static function remember_from_link() {
		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public link parameter, no action on behalf of a user.
		$click = isset( $_GET[ self::QUERY_ARG ] ) ? self::normalize( sanitize_key( wp_unslash( $_GET[ self::QUERY_ARG ] ) ) ) : null;

		if ( null === $click ) {
			return;
		}

		self::send_cookie( $click, time() + self::MAX_AGE, is_ssl() );
		$_COOKIE[ self::COOKIE_NAME ] = $click;
	}

	public static function send_cookie( $value, $expires, $secure, $php_version = PHP_VERSION_ID ) {
		return self::write_cookie( self::COOKIE_NAME, $value, $expires, $secure, $php_version );
	}

	public static function write_cookie( $name, $value, $expires, $secure, $php_version = PHP_VERSION_ID ) {
		if ( headers_sent() ) {
			return false;
		}

		if ( $php_version >= 70300 ) {
			return setcookie(
				$name,
				$value,
				array(
					'expires'  => $expires,
					'path'     => '/',
					'secure'   => $secure,
					'httponly' => false,
					'samesite' => 'Lax',
				)
			);
		}

		return setcookie( $name, $value, $expires, '/; samesite=Lax', '', $secure, false );
	}

	public static function enqueue_script() {
		wp_enqueue_script(
			self::SCRIPT_HANDLE,
			plugins_url( 'assets/click.js', CHECKOUT_SHOP_FILE ),
			array(),
			CHECKOUT_SHOP_VERSION,
			true
		);
	}

	public static function write_on_checkout( $order ) {
		self::write( $order );
	}

	public static function write_on_new_order( $order_id, $order = null ) {
		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		if ( ! is_object( $order ) ) {
			$order = wc_get_order( $order_id );
		}

		if ( ! is_object( $order ) || '' !== (string) $order->get_meta( self::META_KEY ) ) {
			return;
		}

		if ( self::write( $order ) ) {
			$order->save_meta_data();
		}
	}

	public static function write( $order ) {
		if ( ! is_object( $order ) || ! method_exists( $order, 'update_meta_data' ) ) {
			return false;
		}

		$click = self::current();

		if ( null === $click || $click === $order->get_meta( self::META_KEY ) ) {
			return false;
		}

		$order->update_meta_data( self::META_KEY, $click );
		self::count_written();

		return true;
	}

	public static function count_written() {
		global $wpdb;

		$name = self::counter_name( time() );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic increment of the daily counter across concurrent orders, which the Options API cannot do.
		$affected = $wpdb->query(
			$wpdb->prepare(
				"INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'no') ON DUPLICATE KEY UPDATE option_value = option_value + 1",
				$name
			)
		);

		self::forget_cached( $name );

		if ( 1 === (int) $affected ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Removes the old daily counters by prefix.
			$wpdb->query(
				$wpdb->prepare(
					"DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name < %s",
					$wpdb->esc_like( self::COUNTER_PREFIX ) . '%',
					self::counter_name( self::oldest_counted_day() )
				)
			);
		}
	}

	public static function written_recently() {
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Sums the daily counters by range.
		return (int) $wpdb->get_var(
			$wpdb->prepare(
				"SELECT SUM(CAST(option_value AS UNSIGNED)) FROM {$wpdb->options} WHERE option_name BETWEEN %s AND %s",
				self::counter_name( self::oldest_counted_day() ),
				self::counter_name( time() )
			)
		);
	}

	public static function counter_name( $timestamp ) {
		return self::COUNTER_PREFIX . gmdate( 'Y-m-d', $timestamp );
	}

	public static function legacy_blocks_hook( $blocks_version ) {
		if ( ! is_string( $blocks_version ) || '' === $blocks_version || version_compare( $blocks_version, '7.2.0', '>=' ) ) {
			return null;
		}

		return version_compare( $blocks_version, '6.3.0', '>=' ) ? self::BLOCKS_HOOK : self::EXPERIMENTAL_BLOCKS_HOOK;
	}

	public static function blocks_version() {
		$package = '\Automattic\WooCommerce\Blocks\Package';

		if ( ! class_exists( $package ) || ! method_exists( $package, 'get_version' ) ) {
			return '';
		}

		return (string) call_user_func( array( $package, 'get_version' ) );
	}

	private static function oldest_counted_day() {
		return time() - ( self::COUNTER_DAYS - 1 ) * DAY_IN_SECONDS;
	}

	private static function forget_cached( $name ) {
		wp_cache_delete( $name, 'options' );

		$missing = wp_cache_get( 'notoptions', 'options' );

		if ( is_array( $missing ) && isset( $missing[ $name ] ) ) {
			unset( $missing[ $name ] );
			wp_cache_set( 'notoptions', $missing, 'options' );
		}
	}
}
