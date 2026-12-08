<?php
/**
 * "Delivery to your address" — the shop's own delivery, to the address the buyer enters.
 *
 * No courier and no waybill: the shop delivers itself. The price is the merchant's weight table with
 * an optional free-shipping threshold, exactly the format the courier methods use. The delivery
 * address is the ordinary WooCommerce shipping address, so this works on any checkout.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\StorePickup;

use BulCommerce\Shipping\PriceTable;
use BulCommerce\Shipping\Weight;
use BulCommerce\Vat\Money;

final class StoreDeliveryMethod extends \WC_Shipping_Method {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = StorePickup::DELIVERY_METHOD;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Delivery to address (BulCommerce)', 'bulcommerce' );
		$this->method_description = __( 'Your shop delivers the order to the buyer\'s address, at your own price. Set it up in BulCommerce → Pickup from the shop.', 'bulcommerce' );
		$this->supports           = array( 'shipping-zones' );
		$this->title              = StorePickup::delivery_title();
		$this->init_settings();
	}

	public function is_available( $package ) {
		if ( ! StorePickup::delivery_enabled() ) {
			return false;
		}
		return parent::is_available( $package );
	}

	public function calculate_shipping( $package = array() ) {
		if ( ! StorePickup::delivery_enabled() ) {
			return;
		}
		// A shop with its own van covers the towns it names, not the country. With none named it
		// covers everywhere, as before. A cart with no address yet says nothing about where it goes,
		// and hiding the option there would look like the option is broken: it is filtered once the
		// buyer has said where the order is going.
		$to   = (array) ( $package['destination'] ?? array() );
		$city = trim( (string) ( $to['city'] ?? '' ) );
		$code = trim( (string) ( $to['postcode'] ?? '' ) );
		if ( ( '' !== $city || '' !== $code ) && ! StorePickup::delivers_to( $city, $code ) ) {
			return;
		}
		$parsed = PriceTable::parse( StorePickup::delivery_prices(), StorePickup::delivery_free_over() );
		if ( $parsed['errors'] || $parsed['table']->is_empty() ) {
			return; // a broken or empty table prices nothing: do not guess a price
		}
		$weight = $this->package_weight( $package );
		$cart   = $this->cart_goods_minor( $package );
		$price  = $parsed['table']->price( $weight, $cart );
		if ( null === $price ) {
			return; // no tier covers this parcel's weight
		}

		$cost = $price / 100;
		$rate = array(
			'id'        => $this->get_rate_id(),
			'label'     => StorePickup::delivery_title(),
			'cost'      => $cost,
			'package'   => $package,
			'meta_data' => array_filter( array( '_bulcom_desc' => StorePickup::delivery_note() ) ),
		);
		if ( $cost > 0 && $this->is_taxable() ) {
			$taxes         = \WC_Tax::calc_inclusive_tax( $cost, \WC_Tax::get_shipping_tax_rates() );
			$rate['cost']  = $cost - array_sum( $taxes );
			$rate['taxes'] = $taxes;
		}
		$this->add_rate( $rate );
	}

	private function package_weight( array $package ): float {
		$unit  = (string) get_option( 'woocommerce_weight_unit', 'kg' );
		$items = array();
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			$product = $line['data'] ?? null;
			if ( ! $product instanceof \WC_Product || ! $product->needs_shipping() ) {
				continue;
			}
			$items[] = array(
				'weight'   => Weight::to_kg( (string) $product->get_weight(), $unit ),
				'quantity' => (float) ( $line['quantity'] ?? 1 ),
			);
		}
		return Weight::parcel( $items, 0.5 );
	}

	/** Cart goods value incl. VAT and discounts, for the free-shipping threshold. */
	private function cart_goods_minor( array $package ): int {
		$total = 0;
		foreach ( (array) ( $package['contents'] ?? array() ) as $line ) {
			if ( isset( $line['line_total'] ) ) {
				$total += Money::to_minor( (float) $line['line_total'] + (float) ( $line['line_tax'] ?? 0 ) );
			} elseif ( ( $line['data'] ?? null ) instanceof \WC_Product ) {
				$total += Money::to_minor( (float) wc_get_price_including_tax( $line['data'], array( 'qty' => (float) ( $line['quantity'] ?? 1 ) ) ) );
			}
		}
		return $total;
	}
}
