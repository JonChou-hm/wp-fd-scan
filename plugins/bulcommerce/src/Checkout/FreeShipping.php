<?php
/**
 * How far a cart is from free delivery.
 *
 * WooCommerce's own "Free shipping" method can require a minimum order amount, but it says nothing
 * about it until the buyer is at the checkout with an address - by which point the chance to add one
 * more product has passed. This works out the same threshold early, so the cart and the side cart can
 * say "another 30 euro and the delivery is on us".
 *
 * Three things make that promise the same one the checkout will keep:
 *
 * The threshold is the lowest minimum among the enabled free-shipping methods of every zone. Which
 * zone a buyer falls in is not known while they are still browsing (there is no address yet), and a
 * promise that turns out to be the lowest of several is the one that cannot disappoint: a buyer told
 * about a higher threshold who then qualifies earlier is pleased, the other way round is a complaint.
 *
 * A method set to "both" is left out. It wants a free-shipping coupon as well as the amount, so its
 * amount alone earns nothing, and a bar drawn from it would turn green for a delivery still charged.
 *
 * And the money counted is the money WooCommerce counts: the displayed subtotal less the discount,
 * unless that method is set to ignore discounts. The side cart invites the buyer to enter a promo
 * code in it; the bar must not go green on a discount the checkout then subtracts.
 *
 * Reading it walks every zone and builds every shipping method, so the answer is kept for the
 * request and in a transient that the shipping screens clear when they change anything.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

final class FreeShipping {

	private const CACHE = 'bulcom_free_shipping';

	/** @var array{min:float|null,ignore_discounts:bool}|null */
	private static $memo = null;

	/**
	 * Forget the threshold when the shop changes its shipping.
	 *
	 * Every hook here is one WooCommerce really fires - a misspelt hook is a cache that quietly keeps
	 * promising yesterday's amount, with nothing to show for it.
	 */
	public static function register(): void {
		$hooks = array(
			'woocommerce_shipping_zone_method_added',
			'woocommerce_shipping_zone_method_deleted',
			'woocommerce_shipping_zone_method_status_toggled',
			// The zone itself: its data store names the deletion "delete_shipping_zone", and the generic
			// CRUD hook covers a zone saved with different regions.
			'woocommerce_delete_shipping_zone',
			'woocommerce_delete_shipping_zone_method',
			'woocommerce_after_shipping_zone_object_save',
		);
		foreach ( $hooks as $hook ) {
			add_action( $hook, array( self::class, 'forget' ) );
		}
		// A method's own settings (the amount among them) are saved as one option per instance. The
		// first save of a new method creates that option rather than updating it, and WordPress fires
		// a different hook for each, so both are needed: listening only for the update meant a shop
		// that had just set its amount kept being shown the old one.
		foreach ( array( 'added_option', 'updated_option', 'deleted_option' ) as $hook ) {
			add_action(
				$hook,
				static function ( $option ): void {
					if ( is_string( $option ) && 0 === strpos( $option, 'woocommerce_free_shipping_' ) ) {
						self::forget();
					}
				}
			);
		}
	}

	public static function forget(): void {
		self::$memo = null;
		delete_transient( self::CACHE );
	}

	/**
	 * The lowest usable threshold and how it counts a discount.
	 *
	 * @return array{min:float|null,ignore_discounts:bool}
	 */
	private static function lowest(): array {
		if ( null !== self::$memo ) {
			return self::$memo;
		}
		$cached = get_transient( self::CACHE );
		if ( is_array( $cached ) && array_key_exists( 'min', $cached ) ) {
			self::$memo = array(
				'min'              => null === $cached['min'] ? null : (float) $cached['min'],
				'ignore_discounts' => ! empty( $cached['ignore_discounts'] ),
			);
			return self::$memo;
		}
		self::$memo = self::read();
		if ( class_exists( '\WC_Shipping_Zones' ) ) {
			set_transient( self::CACHE, self::$memo, DAY_IN_SECONDS );
		}
		return self::$memo;
	}

	/**
	 * Ask WooCommerce itself, the slow way: every zone, every method, every method's own settings.
	 *
	 * @return array{min:float|null,ignore_discounts:bool}
	 */
	private static function read(): array {
		$out = array( 'min' => null, 'ignore_discounts' => false );
		if ( ! class_exists( '\WC_Shipping_Zones' ) ) {
			return $out;
		}
		$methods = array();
		foreach ( \WC_Shipping_Zones::get_zones() as $zone ) {
			$methods = array_merge( $methods, isset( $zone['shipping_methods'] ) && is_array( $zone['shipping_methods'] ) ? $zone['shipping_methods'] : array() );
		}
		$methods = array_merge( $methods, ( new \WC_Shipping_Zone( 0 ) )->get_shipping_methods() );
		foreach ( $methods as $method ) {
			if ( ! $method instanceof \WC_Shipping_Method || 'free_shipping' !== $method->id || ! $method->is_enabled() ) {
				continue;
			}
			// "coupon" asks for no amount at all; "both" asks for a coupon as well as the amount, so
			// neither can be promised on an amount alone.
			if ( ! in_array( (string) $method->get_option( 'requires' ), array( 'min_amount', 'either' ), true ) ) {
				continue;
			}
			$amount = (float) $method->get_option( 'min_amount' );
			if ( $amount <= 0 || ( null !== $out['min'] && $amount >= $out['min'] ) ) {
				continue;
			}
			$out['min']              = $amount;
			$out['ignore_discounts'] = 'yes' === (string) $method->get_option( 'ignore_discounts' );
		}
		return $out;
	}

	/** The lowest "free delivery over X" threshold in the shop, or null when no such method is enabled. */
	public static function minimum(): ?float {
		return self::lowest()['min'];
	}

	/**
	 * Whether that threshold is measured before the discount, as its own method is set to.
	 * False (WooCommerce's default) means a coupon is subtracted first.
	 */
	public static function ignores_discounts(): bool {
		return self::lowest()['ignore_discounts'];
	}

	/**
	 * Where a cart stands against the threshold, as numbers a bar can be drawn from, or null when
	 * there is no threshold to stand against. Pure, so it is testable without a shop.
	 *
	 * $subtotal is what WooCommerce calls the displayed subtotal, already less the discount where the
	 * method does not ignore it - see counted() for the shop's own answer to that.
	 *
	 * @return array{minimum:float,remaining:float,percent:int,done:bool}|null
	 */
	public static function progress( float $subtotal, ?float $minimum = null ): ?array {
		$min = null === $minimum ? self::minimum() : $minimum;
		if ( null === $min || $min <= 0 ) {
			return null;
		}
		$remaining = $min - $subtotal;
		return array(
			'minimum'   => $min,
			'remaining' => max( 0.0, $remaining ),
			'percent'   => (int) round( min( 100, max( 0, $subtotal / $min * 100 ) ) ),
			'done'      => $remaining <= 0,
		);
	}

	/**
	 * The money this cart counts towards the threshold, exactly as WC_Shipping_Free_Shipping counts
	 * it: the displayed subtotal, less the discount unless the method ignores discounts.
	 */
	public static function counted( \WC_Cart $cart ): float {
		$total = (float) $cart->get_displayed_subtotal();
		if ( ! self::ignores_discounts() ) {
			$total -= (float) $cart->get_discount_total();
			if ( $cart->display_prices_including_tax() ) {
				$total -= (float) $cart->get_discount_tax();
			}
		}
		// Rounded to the shop's own decimals before it is compared, as the method rounds it. Without
		// this a cart a hundredth of a cent short is free delivery for WooCommerce and "almost there"
		// on the cart page, which is the sort of disagreement nobody can explain to a buyer.
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		return round( $total, $decimals );
	}

	/** The threshold in minor units (stotinki, cents), for a front end that counts in them. */
	public static function minimum_minor(): ?int {
		$min = self::minimum();
		if ( null === $min ) {
			return null;
		}
		$decimals = function_exists( 'wc_get_price_decimals' ) ? (int) wc_get_price_decimals() : 2;
		return (int) round( $min * ( 10 ** $decimals ) );
	}
}
