<?php
/**
 * The shipping zone a Bulgarian shop starts from.
 *
 * The couriers do not need a zone: a carrier prices an address wherever it is, and that is how the
 * plugin's own prices reach the checkout. A zone is still the first thing a merchant opens in
 * FluentCart's shipping screen, and an empty one reads as "nothing is set up". So the country the shop
 * sells in gets a zone of its own, and a shop that wants one flat price beside the couriers has
 * somewhere to put it.
 *
 * Everything here is written once and never again: a zone the merchant has since renamed, moved or
 * deleted is their zone, not ours to restore.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\Vat\Money;

final class Zones {

	/** Set once the zone has been offered, so it is never put back after the merchant removes it. */
	private const DONE = 'bulcom_fc_zone';

	/**
	 * Make the shop's home zone, unless it is already there or has been made before.
	 *
	 * @param string $country two letters; the shop's own country
	 * @param string $flat    a fixed price to put in it, as typed; empty for none
	 * @return int the zone's id, or 0 when nothing was made
	 */
	public static function ensure( string $country, string $flat = '' ): int {
		global $wpdb;
		$country = strtoupper( substr( trim( $country ), 0, 2 ) );
		if ( 2 !== strlen( $country ) || get_option( self::DONE ) ) {
			return 0;
		}
		$table = $wpdb->prefix . 'fct_shipping_zones';
		if ( ! self::table_exists( $table ) ) {
			return 0;
		}

		update_option( self::DONE, 1, false ); // whatever happens below, this is not tried twice

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- FluentCart's own table, the value is prepared.
		$existing = (int) $wpdb->get_var( $wpdb->prepare( "SELECT id FROM {$table} WHERE region = %s LIMIT 1", $country ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- the table name is built above.
		if ( $existing > 0 ) {
			return $existing;
		}

		$now = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table,
			array(
				'name'       => self::country_name( $country ),
				'region'     => $country,
				'order'      => 0,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
		$zone = (int) $wpdb->insert_id;
		if ( $zone > 0 && '' !== trim( $flat ) ) {
			self::flat_rate( $zone, $flat );
		}
		return $zone;
	}

	/** One fixed price in the zone, for a shop that wants a price beside the couriers' own. */
	private static function flat_rate( int $zone, string $amount ): void {
		global $wpdb;
		try {
			$minor = Money::to_minor( str_replace( ',', '.', trim( $amount ) ) );
		} catch ( \InvalidArgumentException ) {
			return;
		}
		$table = $wpdb->prefix . 'fct_shipping_methods';
		if ( ! self::table_exists( $table ) ) {
			return;
		}
		$now = current_time( 'mysql' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		$wpdb->insert(
			$table,
			array(
				'zone_id'    => $zone,
				'title'      => __( 'Delivery', 'bulcommerce' ),
				'type'       => 'fixed',
				'settings'   => wp_json_encode( array( 'amount' => $minor ) ),
				'is_enabled' => 1,
				'amount'     => round( $minor / 100, 2 ),
				'order'      => 0,
				'created_at' => $now,
				'updated_at' => $now,
			)
		);
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
		return (string) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $table ) ) === $table;
	}

	/** The zone's name in the shop's own language, with the country code as the fallback. */
	private static function country_name( string $country ): string {
		if ( class_exists( '\FluentCart\App\Helpers\AddressHelper' ) ) {
			$name = (string) \FluentCart\App\Helpers\AddressHelper::getCountryNameByCode( $country );
			if ( '' !== $name ) {
				return $name;
			}
		}
		return 'BG' === $country ? 'България' : $country;
	}
}
