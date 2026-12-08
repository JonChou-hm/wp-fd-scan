<?php
/**
 * The "Expected delivery date" add-on: where the courier's expected delivery date is shown once the
 * buyer has ordered — the order-received page, the account's order view, the customer e-mails and the
 * order screen in the admin (when the waybill is created). Each place × courier combination has its
 * own on/off (a matrix), so the merchant can show it, say, only for Econt in the e-mail and only for
 * Speedy on the order-received page.
 *
 * The date itself comes from the courier (Econt's expected delivery date, Speedy's delivery deadline);
 * only couriers whose API returns one can show it. The checkout display stays a per-courier setting.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfiles;

final class DeliveryDateDisplay {

	public const OPTION = 'bulcom_delivery_date';

	/** The places the date can be shown, in the order the settings screen lists them. */
	public const PLACES = array( 'thankyou', 'account', 'email', 'admin' );

	/**
	 * @return array{enabled:string,matrix:array<string,array<string,string>>} matrix: place => courier id => 'yes'|'no'
	 */
	public static function settings(): array {
		$stored   = get_option( self::OPTION, array() );
		$stored   = is_array( $stored ) ? $stored : array();
		$couriers = array_keys( self::capable_couriers() );
		$out      = array(
			'enabled' => 'yes' === ( $stored['enabled'] ?? '' ) ? 'yes' : 'no',
			'matrix'  => array(),
		);
		$stored_matrix = is_array( $stored['matrix'] ?? null ) ? $stored['matrix'] : null;
		foreach ( self::PLACES as $place ) {
			$stored_row              = $stored_matrix ? ( is_array( $stored_matrix[ $place ] ?? null ) ? $stored_matrix[ $place ] : array() ) : null;
			$out['matrix'][ $place ] = array();
			foreach ( $couriers as $id ) {
				if ( null !== $stored_matrix ) {
					// A cell defaults to on, so enabling the add-on shows the date everywhere until narrowed.
					$on = 'no' !== ( $stored_row[ $id ] ?? 'yes' );
				} else {
					// Migrate the pre-matrix shape once (a place list and a courier list, combined with
					// AND): on only where both were on, so nothing already switched off comes back on.
					$place_on   = 'no' !== ( $stored[ $place ] ?? 'yes' );
					$courier_on = 'no' !== ( ( is_array( $stored['couriers'] ?? null ) ? $stored['couriers'] : array() )[ $id ] ?? 'yes' );
					$on         = $place_on && $courier_on;
				}
				$out['matrix'][ $place ][ $id ] = $on ? 'yes' : 'no';
			}
		}
		return $out;
	}

	public static function enabled(): bool {
		return 'yes' === self::settings()['enabled'];
	}

	/** Turn the add-on on or off from the Add-ons card, keeping the matrix. */
	public static function set_enabled( bool $on ): void {
		$settings            = self::settings();
		$settings['enabled'] = $on ? 'yes' : 'no';
		update_option( self::OPTION, $settings );
	}

	/**
	 * Whether the expected date should be shown in a given place ('thankyou'|'account'|'email'|'admin').
	 * Pass the courier id to check that place × courier cell; an empty courier asks "anywhere in this
	 * place" and is true when at least one courier is on there.
	 */
	public static function shows( string $place, string $courier = '' ): bool {
		$settings = self::settings();
		if ( 'yes' !== $settings['enabled'] ) {
			return false;
		}
		$row = $settings['matrix'][ $place ] ?? array();
		return '' !== $courier ? 'yes' === ( $row[ $courier ] ?? 'no' ) : in_array( 'yes', $row, true );
	}

	/**
	 * Save the matrix from the add-on screen.
	 *
	 * @param array{enabled?:mixed,matrix?:array<string,array<string,mixed>>} $input
	 */
	public static function save( array $input ): void {
		$given  = is_array( $input['matrix'] ?? null ) ? $input['matrix'] : array();
		$values = array(
			'enabled' => ! empty( $input['enabled'] ) ? 'yes' : 'no',
			'matrix'  => array(),
		);
		foreach ( self::PLACES as $place ) {
			$row                         = is_array( $given[ $place ] ?? null ) ? $given[ $place ] : array();
			$values['matrix'][ $place ] = array();
			foreach ( array_keys( self::capable_couriers() ) as $id ) {
				$values['matrix'][ $place ][ $id ] = ! empty( $row[ $id ] ) ? 'yes' : 'no';
			}
		}
		update_option( self::OPTION, $values );
	}

	/**
	 * The couriers whose API returns an expected delivery date, for the settings screen — so the
	 * merchant sees which of their couriers can actually show one.
	 *
	 * @return array<string,string> courier id => display name
	 */
	public static function capable_couriers(): array {
		$out = array();
		foreach ( CourierProfiles::all() as $id => $profile ) {
			if ( $profile->supports( 'delivery_date' ) ) {
				$out[ $id ] = $profile->display_name();
			}
		}
		return $out;
	}
}
