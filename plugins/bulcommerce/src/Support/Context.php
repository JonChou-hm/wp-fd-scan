<?php
/**
 * Request context helpers.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Support;

final class Context {

	/** Whether the current request is a WooCommerce Store API (block cart/checkout) call. */
	public static function is_store_api_request(): bool {
		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return false;
		}
		$route = (string) ( $GLOBALS['wp']->query_vars['rest_route'] ?? '' );
		if ( '' === $route ) {
			$route = (string) wp_unslash( $_SERVER['REQUEST_URI'] ?? '' ); // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized
		}
		return str_contains( $route, 'wc/store' );
	}

	/**
	 * Whether shipping is being calculated for the block cart / checkout:
	 * a Store API call, or the block page itself preloading cart data
	 * (which calls the Store API internally, without REST_REQUEST).
	 */
	public static function is_block_cart_context(): bool {
		if ( self::is_store_api_request() ) {
			return true;
		}
		if ( wp_doing_ajax() || ! function_exists( 'is_checkout' ) || ! did_action( 'wp' ) ) {
			return false;
		}
		return is_singular() && ( has_block( 'woocommerce/checkout' ) || has_block( 'woocommerce/cart' ) );
	}
}
