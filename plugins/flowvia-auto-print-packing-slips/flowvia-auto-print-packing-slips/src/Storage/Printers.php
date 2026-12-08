<?php
/**
 * The shop's printer: an A4 printer that prints PDF attachments sent to its own email address
 * (e.g. Epson Connect Email Print, HP ePrint). The plugin manages one printer.
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Storage;

defined( 'ABSPATH' ) || exit;

final class Printers {

	/** Columns this plugin manages. */
	private const FIELDS = array( 'name', 'email', 'enabled', 'auto_print' );

	public static function table(): string {
		global $wpdb;
		return $wpdb->prefix . 'flowvia_auto_print_packing_slips_printers';
	}

	/** The connected printer, or null when none is set up yet. */
	public static function current(): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 1', self::table() ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? self::normalize( $row ) : null;
	}

	public static function get( int $id ): ?array {
		global $wpdb;
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', self::table(), $id ), ARRAY_A ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
		return $row ? self::normalize( $row ) : null;
	}

	/**
	 * Saves the printer: updates the connected one, or sets it up when there is none.
	 *
	 * @param array<string, mixed> $data Sanitized fields (see sanitize()).
	 * @return int Printer ID.
	 */
	public static function save( array $data ): int {
		global $wpdb;
		$current = self::current();
		if ( $current ) {
			$wpdb->update( self::table(), self::to_row( $data ), array( 'id' => $current['id'] ) ); // phpcs:ignore WordPress.DB
			return $current['id'];
		}
		$wpdb->insert( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			self::table(),
			array_merge( self::to_row( $data ), array( 'created_at' => current_time( 'mysql', true ) ) )
		);
		return (int) $wpdb->insert_id;
	}

	public static function delete( int $id ): void {
		global $wpdb;
		$wpdb->delete( self::table(), array( 'id' => $id ) ); // phpcs:ignore WordPress.DB
		Jobs::delete_for_printer( $id );
	}

	/**
	 * Validates and normalizes printer input from the admin app.
	 *
	 * @param array<string, mixed> $input
	 * @return array<string, mixed>|string Clean fields, or an error message.
	 */
	public static function sanitize( array $input ): array|string {
		$name = sanitize_text_field( (string) ( $input['name'] ?? '' ) );
		if ( '' === $name ) {
			return __( 'Give the printer a name, e.g. "Office".', 'flowvia-auto-print-packing-slips' );
		}
		$email = sanitize_email( (string) ( $input['email'] ?? '' ) );
		if ( ! is_email( $email ) ) {
			return __( 'Enter the printer\'s email address, e.g. abc123@print.epsonconnect.com.', 'flowvia-auto-print-packing-slips' );
		}
		return array(
			'name'       => mb_substr( $name, 0, 190 ),
			'email'      => mb_substr( $email, 0, 190 ),
			'enabled'    => ! empty( $input['enabled'] ),
			'auto_print' => ! empty( $input['auto_print'] ),
		);
	}

	/** @param array<string, mixed> $row */
	private static function normalize( array $row ): array {
		$row['id']         = (int) $row['id'];
		$row['enabled']    = (bool) $row['enabled'];
		$row['auto_print'] = (bool) $row['auto_print'];
		$row['email']      = (string) $row['email'];
		return $row;
	}

	/** @param array<string, mixed> $data */
	private static function to_row( array $data ): array {
		$row = array_intersect_key( $data, array_flip( self::FIELDS ) );
		foreach ( array( 'enabled', 'auto_print' ) as $key ) {
			if ( isset( $row[ $key ] ) ) {
				$row[ $key ] = $row[ $key ] ? 1 : 0;
			}
		}
		return $row;
	}
}
