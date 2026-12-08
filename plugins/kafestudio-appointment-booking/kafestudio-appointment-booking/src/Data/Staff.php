<?php
/**
 * Practitioners: one or several, each with her agenda, hours and services.
 */

namespace KafeStudio\BookingDeposit\Data;

use KafeStudio\BookingDeposit\Install\Schema;

defined( 'ABSPATH' ) || exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery,PluginCheck.Security.DirectDB.UnescapedDBParameter -- Own tables ($wpdb->prefix . 'ksbd_…', never user input); every value goes through $wpdb->prepare(), insert() or update(). No object cache on purpose: bookings are always read fresh, so two clients never get the same time.

final class Staff {

	/** Several active practitioners: the client chooses (or « no preference »). */
	public static function multiple(): bool {
		return count( self::active() ) > 1;
	}

	/** @return array<int,object> Active practitioners, by order. */
	public static function active(): array {
		global $wpdb;
		$t    = Schema::table( 'staff' );
		$rows = $wpdb->get_results( "SELECT * FROM $t WHERE active = 1 ORDER BY sort_order, id" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		return array_values( array_filter( $rows ?: [ self::first() ] ) );
	}

	/** @return array<int,object> All, active or not. */
	public static function all(): array {
		global $wpdb;
		$t = Schema::table( 'staff' );
		return $wpdb->get_results( "SELECT * FROM $t ORDER BY sort_order, id" ) ?: []; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function first(): ?object {
		global $wpdb;
		$t = Schema::table( 'staff' );
		return $wpdb->get_row( "SELECT * FROM $t ORDER BY active DESC, sort_order, id LIMIT 1" ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function find( int $id ): ?object {
		global $wpdb;
		$t = Schema::table( 'staff' );
		return $wpdb->get_row( $wpdb->prepare( "SELECT * FROM $t WHERE id = %d", $id ) ) ?: null; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
	}

	public static function name( int $id ): string {
		$s = self::find( $id );
		return $s ? (string) $s->name : '';
	}

	/** First active practitioner (default for a booking added without choosing). */
	public static function defaultId(): int {
		$f = self::active();
		return $f ? (int) $f[0]->id : 1;
	}

	public static function save( array $data, int $id = 0 ): int {
		global $wpdb;
		$t   = Schema::table( 'staff' );
		$row = [
			'name'        => sanitize_text_field( (string) ( $data['name'] ?? '' ) ),
			'email'       => sanitize_email( (string) ( $data['email'] ?? '' ) ),
			'phone'       => sanitize_text_field( (string) ( $data['phone'] ?? '' ) ),
			'active'      => empty( $data['active'] ) ? 0 : 1,
			'sort_order'  => (int) ( $data['sort_order'] ?? 0 ),
		];
		$row = (array) apply_filters( 'ksbd_staff_row', $row, $data );
		if ( $id ) {
			$wpdb->update( $t, $row, [ 'id' => $id ] );
			return $id;
		}
		$wpdb->insert( $t, $row );
		return (int) $wpdb->insert_id;
	}
}
