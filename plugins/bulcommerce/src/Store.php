<?php
/**
 * Which shop this plugin is serving.
 *
 * BulCommerce was written for WooCommerce and most of it still is. FluentCart is a second shop that
 * can be under it: its own tables, its own orders, its own checkout. The two can be installed side by
 * side, so "is WooCommerce here" is no longer the same question as "which shop do I set up and sell
 * through", and everything that has to choose asks here rather than guessing on its own.
 *
 * The choice is remembered once a shop is set up, so installing the other one later never moves a
 * working shop out from under the merchant.
 *
 * @package BulCommerce
 */

namespace BulCommerce;

final class Store {

	public const WOO    = 'woocommerce';
	public const FLUENT = 'fluentcart';

	/** Where the merchant's answer is kept once there is one. */
	private const OPTION = 'bulcom_store';

	public static function has_woo(): bool {
		return class_exists( 'WooCommerce' );
	}

	/**
	 * FluentCart, loaded and past its own bootstrap. The constant is defined by its main file, so it is
	 * there from the moment the plugin is included; its classes arrive a little later.
	 */
	public static function has_fluent(): bool {
		return defined( 'FLUENTCART_VERSION' );
	}

	/** Whether there is a shop at all for the plugin to serve. */
	public static function any(): bool {
		return self::has_woo() || self::has_fluent();
	}

	public static function both(): bool {
		return self::has_woo() && self::has_fluent();
	}

	/**
	 * The shop the plugin sets up and sells through.
	 *
	 * One shop installed answers the question by itself. With both, the merchant's saved answer decides,
	 * and until there is one the newcomer does not take over a WooCommerce shop that is already selling:
	 * a shop with WooCommerce orders keeps WooCommerce, and a fresh WooCommerce with FluentCart beside it
	 * is taken for a shop that is moving, which is what installing FluentCart on an empty shop means.
	 */
	public static function primary(): string {
		if ( ! self::has_fluent() ) {
			return self::WOO;
		}
		if ( ! self::has_woo() ) {
			return self::FLUENT;
		}
		$saved = (string) get_option( self::OPTION, '' );
		if ( self::WOO === $saved || self::FLUENT === $saved ) {
			return $saved;
		}
		return self::woo_has_orders() ? self::WOO : self::FLUENT;
	}

	public static function is( string $store ): bool {
		return self::primary() === $store;
	}

	/** The merchant said which shop this is: the setup screen, or the add-on's own card. */
	public static function choose( string $store ): void {
		if ( self::WOO === $store || self::FLUENT === $store ) {
			update_option( self::OPTION, $store, true );
		}
	}

	/** Whether anything has ever been sold through WooCommerce here. One order is enough to say yes. */
	private static function woo_has_orders(): bool {
		if ( ! self::has_woo() || ! function_exists( 'wc_get_orders' ) ) {
			return false;
		}
		$orders = wc_get_orders( array( 'limit' => 1, 'return' => 'ids', 'type' => 'shop_order' ) );
		return is_array( $orders ) && $orders;
	}

	/**
	 * The shop's own currency.
	 *
	 * WooCommerce's when it is here, because a shop with both sells in one currency and WooCommerce is
	 * the one that was set up first. Otherwise whatever the shop under us says it sells in, answered
	 * through a filter: nothing outside its own folder knows which plugin that is.
	 */
	public static function currency(): string {
		// Worked out once per request, and per blog on a network: a report converts every row and the
		// answer cannot change between two of them, while the shop under us may rebuild its whole
		// settings array to answer the question.
		static $known = array();
		$blog = function_exists( 'get_current_blog_id' ) ? (int) get_current_blog_id() : 0;
		if ( isset( $known[ $blog ] ) ) {
			return $known[ $blog ];
		}
		if ( function_exists( 'get_woocommerce_currency' ) ) {
			$known[ $blog ] = (string) get_woocommerce_currency();
			return $known[ $blog ];
		}
		$currency       = strtoupper( trim( (string) apply_filters( 'bulcommerce_shop_currency', '' ) ) );
		$known[ $blog ] = '' !== $currency ? $currency : 'EUR';
		return $known[ $blog ];
	}

	/**
	 * An amount in minor units, written the way the shop writes money.
	 *
	 * WooCommerce formats it when it is here; otherwise the shop under us does, through a filter. The
	 * last resort is plain digits and the currency code, which is readable even if it is not pretty -
	 * an admin screen must never fail over the formatting of a number.
	 *
	 * @param string $currency the currency the amount is in; the shop's own when it is not said. A sum
	 *                         of the shop's own money says nothing; an amount read off one order says
	 *                         that order's currency, or it would be shown with somebody else's sign.
	 */
	public static function money( int $minor, string $currency = '' ): string {
		$currency = strtoupper( trim( $currency ) );
		if ( function_exists( 'wc_price' ) ) {
			$args = '' !== $currency ? array( 'currency' => $currency ) : array();
			return trim( html_entity_decode( wp_strip_all_tags( wc_price( $minor / 100, $args ) ), ENT_QUOTES, 'UTF-8' ) );
		}
		$plain     = number_format_i18n( $minor / 100, 2 ) . ' ' . ( '' !== $currency ? $currency : self::currency() );
		$formatted = (string) apply_filters( 'bulcommerce_format_money', '', $minor, $currency );
		return '' !== trim( $formatted ) ? trim( html_entity_decode( wp_strip_all_tags( $formatted ), ENT_QUOTES, 'UTF-8' ) ) : $plain;
	}

	/** The name to put in a sentence. */
	public static function label( string $store = '' ): string {
		return self::FLUENT === ( '' !== $store ? $store : self::primary() ) ? 'FluentCart' : 'WooCommerce';
	}
}
