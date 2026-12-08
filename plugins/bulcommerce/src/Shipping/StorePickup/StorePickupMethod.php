<?php
/**
 * "Pickup from the shop" — the free edition's flat option: one shipping option the buyer selects, with
 * the shop's single location shown as its address. There is nothing to choose (one location), so no
 * picker is drawn. The paid edition replaces this method (same id) with a town → shop picker for several
 * locations; that method lives in `pro/`.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\StorePickup;

use BulCommerce\Vat\Money;

final class StorePickupMethod extends \WC_Shipping_Method {

	public function __construct( $instance_id = 0 ) {
		$this->id                 = StorePickup::PICKUP_METHOD;
		$this->instance_id        = absint( $instance_id );
		$this->method_title       = __( 'Pickup from the shop (BulCommerce)', 'bulcommerce' );
		$this->method_description = __( 'The buyer collects the order from your shop. Set it up in BulCommerce → Pickup from the shop.', 'bulcommerce' );
		$this->supports           = array( 'shipping-zones' );
		$this->title              = StorePickup::pickup_title();
		$this->init_settings();
	}

	public function is_available( $package ) {
		if ( ! StorePickup::pickup_enabled() ) {
			return false;
		}
		return parent::is_available( $package );
	}

	public function calculate_shipping( $package = array() ) {
		if ( ! StorePickup::pickup_enabled() ) {
			return;
		}
		$cost  = StorePickup::pickup_cost_minor() / 100;
		$line  = StorePickup::store_line( StorePickup::store() );
		$rate  = array(
			'id'        => $this->get_rate_id(),
			'label'     => StorePickup::pickup_title(),
			'cost'      => $cost,
			'package'   => $package,
			'meta_data' => array(
				'_bulcom_courier'       => StorePickup::COURIER_ID,
				'_bulcom_price_source'  => \BulCommerce\Shipping\Quote::SOURCE_TABLE,
				'_bulcom_courier_fee'   => Money::to_decimal( StorePickup::pickup_cost_minor() ),
				'_bulcom_receiver_pays' => 'no',
				'_bulcom_title'         => StorePickup::pickup_title(),
				'_bulcom_pending'       => 'no',
			) + array_filter( array( '_bulcom_desc' => StorePickup::pickup_note() ) ),
		);
		// The one pickup point, shown on the order and in the e-mails so the buyer knows where to collect.
		if ( '' !== $line ) {
			$rate['meta_data'][ __( 'Pickup point', 'bulcommerce' ) ] = $line;
		}
		if ( $cost > 0 && $this->is_taxable() ) {
			$taxes         = \WC_Tax::calc_inclusive_tax( $cost, \WC_Tax::get_shipping_tax_rates() );
			$rate['cost']  = $cost - array_sum( $taxes );
			$rate['taxes'] = $taxes;
		}
		$this->add_rate( $rate );
	}
}
