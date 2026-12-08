<?php
/**
 * Texts about when a delivery arrives: the date the courier expects and the
 * days it serves a locality that it does not visit every working day.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping\Checkout;

use BulCommerce\Shipping\CourierProfile;

final class DeliveryDates {

	/** "Expected delivery: Wednesday, 17.09" for a date "Y-m-d"; '' for no date. */
	public static function text( string $date ): string {
		if ( ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $date ) ) {
			return '';
		}
		$time = ( new \DateTimeImmutable( $date . ' 12:00:00', new \DateTimeZone( 'Europe/Sofia' ) ) )->getTimestamp();
		/* translators: %s: date */
		return sprintf( __( 'Expected delivery: %s', 'bulcommerce' ), wp_date( 'l, d.m', $time, new \DateTimeZone( 'Europe/Sofia' ) ) );
	}

	/**
	 * "Econt delivers to Pravets on Tuesday and Friday" when the courier does not serve the locality
	 * every working day; '' otherwise or when it did not say.
	 */
	public static function serving_days( CourierProfile $profile, int $city_id ): string {
		$city = $city_id > 0 ? $profile->nomenclature()->city( $city_id ) : null;
		$days = (string) ( $city['days'] ?? '' );
		if ( 7 !== strlen( $days ) || '11111' === substr( $days, 0, 5 ) || ! str_contains( $days, '1' ) ) {
			return '';
		}
		global $wp_locale;
		$names = array();
		foreach ( str_split( $days ) as $index => $served ) {
			if ( '1' === $served ) {
				// The list starts on Monday; WordPress counts weekdays from Sunday.
				$names[] = $wp_locale ? $wp_locale->get_weekday( ( $index + 1 ) % 7 ) : (string) ( $index + 1 );
			}
		}
		/* translators: 1: courier, 2: locality, 3: weekdays */
		return sprintf( __( '%1$s delivers to %2$s only on: %3$s.', 'bulcommerce' ), $profile->display_name(), (string) $city['name'], implode( ', ', $names ) );
	}
}
