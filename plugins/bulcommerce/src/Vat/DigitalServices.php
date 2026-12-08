<?php
/**
 * Place of supply for electronically supplied, telecommunication and broadcasting
 * services to consumers in other EU countries (Art. 21, par. 6 VAT Act): once the
 * seller is above the EUR 10,000 threshold of Art. 20б, or opts for it, VAT is due
 * in the customer's country. WooCommerce then taxes the chosen tax classes by the
 * buyer's billing country, with the rates entered in WooCommerce → Settings → Tax.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

use BulCommerce\Settings;

final class DigitalServices {

	public function register(): void {
		add_filter( 'woocommerce_get_tax_location', array( $this, 'cart_location' ), 20, 3 );
		add_action( 'woocommerce_order_item_after_calculate_taxes', array( $this, 'order_item_taxes' ), 20, 2 );
	}

	/** @return string[] tax class slugs ("standard" for the standard rate) */
	public static function classes(): array {
		if ( 'customer' !== Settings::get( 'digital_place' ) ) {
			return array();
		}
		return array_values( array_filter( explode( ',', Settings::get( 'digital_tax_classes' ) ) ) );
	}

	public static function is_digital_class( string $tax_class ): bool {
		return in_array( '' === $tax_class ? 'standard' : sanitize_title( $tax_class ), self::classes(), true );
	}

	/** An EU country other than the seller's, or '' when the place of supply does not move. */
	public static function eu_country( string $country ): string {
		$country = strtoupper( $country );
		if ( '' === $country || 'BG' === $country || ! function_exists( 'WC' ) ) {
			return '';
		}
		return in_array( $country, WC()->countries->get_european_union_countries( 'eu_vat' ), true ) ? $country : '';
	}

	/**
	 * @param array             $location country, state, postcode, city
	 * @param string            $tax_class
	 * @param \WC_Customer|null $customer
	 */
	public function cart_location( $location, $tax_class = '', $customer = null ): array {
		$location = is_array( $location ) ? $location : array();
		if ( ! self::is_digital_class( (string) $tax_class ) ) {
			return $location;
		}
		$customer = $customer instanceof \WC_Customer ? $customer : ( function_exists( 'WC' ) && WC()->customer ? WC()->customer : null );
		if ( ! $customer ) {
			return $location;
		}
		$country = self::eu_country( (string) $customer->get_billing_country() );
		return '' !== $country ? array( $country, (string) $customer->get_billing_state(), (string) $customer->get_billing_postcode(), (string) $customer->get_billing_city() ) : $location;
	}

	/**
	 * Recalculating an order in the admin: WooCommerce takes one location for the
	 * whole order, so a digital service line is taxed again by the billing country.
	 *
	 * @param \WC_Order_Item $item
	 * @param array          $calculate_tax_for country, state, postcode, city, tax_class
	 */
	public function order_item_taxes( $item, $calculate_tax_for = array() ): void {
		if ( ! $item instanceof \WC_Order_Item_Product || ! is_array( $calculate_tax_for ) || ! isset( $calculate_tax_for['tax_class'] ) || ! self::is_digital_class( (string) $calculate_tax_for['tax_class'] ) ) {
			return;
		}
		$order   = $item->get_order();
		$country = $order instanceof \WC_Order ? self::eu_country( $order->get_billing_country() ) : '';
		if ( '' === $country || strtoupper( (string) ( $calculate_tax_for['country'] ?? '' ) ) === $country ) {
			return;
		}
		$rates = \WC_Tax::find_rates(
			array(
				'country'   => $country,
				'state'     => $order->get_billing_state(),
				'postcode'  => $order->get_billing_postcode(),
				'city'      => $order->get_billing_city(),
				'tax_class' => $calculate_tax_for['tax_class'],
			)
		);
		$item->set_taxes(
			array(
				'total'    => \WC_Tax::calc_tax( $item->get_total(), $rates, false ),
				'subtotal' => \WC_Tax::calc_tax( $item->get_subtotal(), $rates, false ),
			)
		);
	}

	/** Document note naming the place of supply when the order has such services for a buyer in another EU country. */
	public static function place_note( \WC_Order $order ): string {
		if ( ! self::classes() ) {
			return '';
		}
		$country = self::eu_country( $order->get_billing_country() );
		if ( '' === $country ) {
			return '';
		}
		foreach ( $order->get_items( 'line_item' ) as $item ) {
			/** @var \WC_Order_Item_Product $item */
			if ( self::is_digital_class( (string) $item->get_tax_class() ) ) {
				return 'Място на изпълнение на електронно предоставените услуги: ' . $country . ' (чл. 21, ал. 6 от ЗДДС)';
			}
		}
		return '';
	}
}
