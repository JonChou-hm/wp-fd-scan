<?php
/**
 * The chosen courier office or parcel locker as it is written in an order's address:
 * what it is and whose ("Офис на Еконт: Сопот (4331)") and where it is (its street
 * address, from the courier's list). Orders placed before the address carried both are
 * shown the same way; what is stored in them is not changed.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class OfficeAddress {

	/**
	 * The two address lines for an office delivery, or null for any other delivery.
	 *
	 * @return array{0:string,1:string}|null
	 */
	public static function lines( Delivery $delivery, bool $stored = false ): ?array {
		if ( ShipmentRequest::TO_OFFICE !== $delivery->type || '' === $delivery->office_code ) {
			return null;
		}
		$profile = CourierProfiles::all()[ $delivery->courier ] ?? null;
		$office  = $profile ? $profile->nomenclature()->office( $delivery->office_code ) : null;
		$name    = '' !== $delivery->office_name ? $delivery->office_name : (string) ( $office['name'] ?? '' );
		$courier = $profile ? $profile->name() : $delivery->courier;
		$locker  = ! empty( $office['is_locker'] );
		// Stored in the order it stays as written: in Bulgarian, the language of the courier's
		// office, whatever language the plugin speaks in the admin. Shown, it follows the language.
		$kind = $stored
			? ( $locker ? 'Автомат на ' : 'Офис на ' ) . $courier
			: sprintf(
				/* translators: %s: courier */
				$locker ? __( '%s parcel locker', 'bulcommerce' ) : __( '%s office', 'bulcommerce' ),
				$courier
			);
		return array(
			$kind . ': ' . trim( $name . ' (' . $delivery->office_code . ')' ),
			trim( (string) ( $office['address'] ?? '' ) ),
		);
	}

	/** The first address line is the office as the checkout wrote it (in any of its forms). */
	public static function is_office_text( string $first, Delivery $delivery ): bool {
		$first = trim( $first );
		if ( '' === $first || '' === $delivery->office_code ) {
			return false;
		}
		$lines = self::lines( $delivery, true );
		return trim( $delivery->office_name . ' (' . $delivery->office_code . ')' ) === $first || ( $lines && $first === $lines[0] );
	}

	/** Shows the office in the order's address wherever WooCommerce prints it (order screen, e-mails). */
	public static function register(): void {
		foreach ( array( 'billing', 'shipping' ) as $group ) {
			add_filter(
				"woocommerce_order_formatted_{$group}_address",
				static function ( $address, $order ) {
					return is_array( $address ) && $order instanceof \WC_Order ? self::formatted( $address, $order ) : $address;
				},
				10,
				2
			);
		}
	}

	/**
	 * An address that holds only the office as the checkout wrote it before ("Сопот (4331)")
	 * gets its kind and street; an address the buyer typed is left alone.
	 *
	 * @param array<string,string> $address
	 * @return array<string,string>
	 */
	public static function formatted( array $address, \WC_Order $order ): array {
		$delivery = Delivery::from_order( $order );
		if ( ! $delivery ) {
			return $address;
		}
		if ( ! self::is_office_text( (string) ( $address['address_1'] ?? '' ), $delivery ) ) {
			return $address;
		}
		$lines = self::lines( $delivery );
		if ( $lines ) {
			$address['address_1'] = $lines[0];
			$address['address_2'] = '' !== trim( (string) ( $address['address_2'] ?? '' ) ) ? $address['address_2'] : $lines[1];
		}
		return $address;
	}
}
