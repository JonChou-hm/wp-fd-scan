<?php
/**
 * Add-on "Cash on delivery by courier": the shop chooses couriers (and for each, delivery to an
 * office or to an address) with which cash on delivery is not offered. Delivery to a parcel locker
 * never offers it anyway (see LockerPayment).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfiles;
use BulCommerce\Shipping\Delivery;
use BulCommerce\Shipping\ShipmentRequest;

final class CodRules {

	public const OPTION = 'bulcom_cod_rules';

	/** Delivery kinds a rule names. */
	public const KINDS = array( ShipmentRequest::TO_OFFICE, ShipmentRequest::TO_ADDRESS );

	/** @return array{enabled:string,rules:array<string,string[]>} */
	public static function settings(): array {
		$stored = get_option( self::OPTION, array() );
		$stored = is_array( $stored ) ? $stored : array();
		return array(
			'enabled' => 'yes' === ( $stored['enabled'] ?? '' ) ? 'yes' : 'no',
			'rules'   => self::clean_rules( $stored['rules'] ?? array() ),
		);
	}

	public static function enabled(): bool {
		$settings = self::settings();
		return 'yes' === $settings['enabled'] && (bool) $settings['rules'];
	}

	/**
	 * @param mixed $rules courier => kinds
	 * @return array<string,string[]>
	 */
	public static function clean_rules( $rules ): array {
		$out = array();
		foreach ( is_array( $rules ) ? $rules : array() as $courier => $kinds ) {
			$courier = sanitize_key( (string) $courier );
			if ( ! isset( CourierProfiles::all()[ $courier ] ) ) {
				continue;
			}
			$kinds = array_values( array_intersect( self::KINDS, array_filter( (array) $kinds, 'is_string' ) ) );
			if ( $kinds ) {
				$out[ $courier ] = $kinds;
			}
		}
		return $out;
	}

	public static function save( bool $enabled, $rules ): void {
		update_option(
			self::OPTION,
			array(
				'enabled' => $enabled ? 'yes' : 'no',
				'rules'   => self::clean_rules( $rules ),
			),
			false
		);
	}

	/** Cash on delivery is not offered with this courier and kind of delivery. */
	public static function refuses( string $courier, string $kind ): bool {
		if ( ! self::enabled() ) {
			return false;
		}
		return in_array( $kind, self::settings()['rules'][ $courier ] ?? array(), true );
	}

	/** The buyer's chosen courier delivery is one without cash on delivery. */
	public static function refused_for_cart(): bool {
		if ( ! self::enabled() ) {
			return false;
		}
		$method = ClassicDeliveryFields::chosen_method();
		if ( $method ) {
			return self::refuses( $method->courier_id(), $method->destination_type() );
		}
		// chosen_method() skips couriers that use the WooCommerce address (they have no picker), but those
		// always deliver to an address — so their "to address" COD rule must apply at the cart/checkout too,
		// not only on the order-pay page (refused_for_order). Otherwise the gate diverges between the paths.
		foreach ( function_exists( 'WC' ) && WC()->session ? (array) WC()->session->get( 'chosen_shipping_methods', array() ) : array() as $rate ) {
			$rate = (string) $rate;
			if ( ! str_starts_with( $rate, 'bulcom_' ) || ! \BulCommerce\Shipping\ShippingModule::method_uses_wc_address( (string) explode( ':', $rate )[0] ) ) {
				continue;
			}
			$courier = preg_match( '/^bulcom_([a-z0-9]+)_/', $rate, $m ) ? $m[1] : '';
			if ( '' !== $courier ) {
				return self::refuses( $courier, ShipmentRequest::TO_ADDRESS );
			}
		}
		return false;
	}

	/** An order already placed (its payment page): its own delivery decides. */
	public static function refused_for_order( \WC_Order $order ): bool {
		$delivery = Delivery::from_order( $order );
		return $delivery && self::refuses( $delivery->courier, $delivery->type );
	}
}
