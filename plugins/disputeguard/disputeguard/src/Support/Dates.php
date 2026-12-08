<?php
/**
 * Date normalisation to ISO-8601 UTC.
 *
 * @package DisputeGuard\WooCommerce
 */

namespace DisputeGuard\WooCommerce\Support;

defined( 'ABSPATH' ) || exit;

/**
 * Converts the many date shapes WooCommerce hands us into "Y-m-d\TH:i:s\Z".
 */
final class Dates {

	/**
	 * To ISO-8601 UTC.
	 *
	 * Accepts DateTimeInterface (incl. WC_DateTime), unix timestamps (int or numeric string) and
	 * date strings. Plain "Y-m-d H:i:s" strings are interpreted as UTC (WooCommerce stores *_gmt
	 * values and WooCommerce Subscriptions' get_date() in UTC).
	 *
	 * @param mixed $value Date value.
	 */
	public static function iso( $value ): ?string {
		$timestamp = self::timestamp( $value );
		return null === $timestamp ? null : gmdate( 'Y-m-d\TH:i:s\Z', $timestamp );
	}

	/**
	 * To unix timestamp.
	 *
	 * @param mixed $value Date value.
	 */
	public static function timestamp( $value ): ?int {
		if ( $value instanceof \DateTimeInterface ) {
			return $value->getTimestamp();
		}
		if ( is_int( $value ) || ( is_string( $value ) && ctype_digit( $value ) ) ) {
			$value = (int) $value;
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || '' === trim( $value ) || '0000-00-00 00:00:00' === $value || '0' === $value ) {
			return null;
		}
		try {
			$date = new \DateTimeImmutable( $value, new \DateTimeZone( 'UTC' ) );
		} catch ( \Exception $e ) {
			return null;
		}
		return $date->getTimestamp();
	}
}
