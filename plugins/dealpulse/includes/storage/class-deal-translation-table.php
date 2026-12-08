<?php
/**
 * Per-locale deal variants (custom table — not CPT).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Deal locale variant CRUD.
 */
class WPEXT_Dealpulse_Deal_Translation_Table {

	/**
	 * Summary.
	 * @param int    $deal_id Deal id.
	 * @param string $locale      Locale code.
	 * @return array<string, mixed>|null
	 */
	public static function get( $deal_id, $locale ) {
		global $wpdb;
		$table  = WPEXT_Dealpulse_DB_Installer::translations_table();
		$locale = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE deal_id = %d AND locale = %s",
				$table,
				absint( $deal_id ),
				$locale
			),
			ARRAY_A
		);

		if ( ! is_array( $row ) ) {
			return null;
		}

		return self::row_to_translation( $row );
	}

	/**
	 * Summary.
	 * @param int $deal_id Deal id.
	 * @return array<string, array<string, mixed>>
	 */
	public static function get_all_for_deal( $deal_id ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::translations_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT * FROM %i WHERE deal_id = %d ORDER BY locale ASC",
				$table,
				absint( $deal_id )
			),
			ARRAY_A
		);

		if ( ! is_array( $rows ) ) {
			return array();
		}

		$map = array();
		foreach ( $rows as $row ) {
			$item                   = self::row_to_translation( $row );
			$map[ $item['locale'] ] = $item;
		}

		return $map;
	}

	/**
	 * Summary.
	 * @param int                  $deal_id Deal id.
	 * @param string               $locale      Locale.
	 * @param array<string, mixed> $data        Data.
	 * @return bool
	 */
	public static function upsert( $deal_id, $locale, $data ) {
		global $wpdb;
		$table  = WPEXT_Dealpulse_DB_Installer::translations_table();
		$locale = WPEXT_Dealpulse_Locale_Registry::resolve_locale( $locale );
		$now    = current_time( 'mysql' );

		$settings = isset( $data['settings'] ) && is_array( $data['settings'] )
			? $data['settings']
			: array();

		$status = isset( $data['status'] ) ? sanitize_key( $data['status'] ) : 'inactive';
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = 'inactive';
		}

		$row = array(
			'deal_id' => absint( $deal_id ),
			'locale'      => $locale,
			'title'       => isset( $data['title'] ) ? sanitize_text_field( $data['title'] ) : '',
			'status'      => $status,
			'settings'    => wp_json_encode( $settings ),
			'updated_at'  => $now,
		);

		$existing = self::get( $deal_id, $locale );

		if ( $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
			return false !== $wpdb->update(
				$table,
				$row,
				array(
					'deal_id' => absint( $deal_id ),
					'locale'      => $locale,
				),
				array( '%d', '%s', '%s', '%s', '%s', '%s' ),
				array( '%d', '%s' )
			);
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		return false !== $wpdb->insert(
			$table,
			$row,
			array( '%d', '%s', '%s', '%s', '%s', '%s' )
		);
	}

	/**
	 * Summary.
	 * @param int|string $deal_id Deal id.
	 * @return void
	 */
	public static function delete_by_deal( $deal_id ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::translations_table();
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$wpdb->delete( $table, array( 'deal_id' => absint( $deal_id ) ), array( '%d' ) );
	}

	/**
	 * Summary.
	 * @param array<string, mixed> $row DB row.
	 * @return array<string, mixed>
	 */
	private static function row_to_translation( $row ) {
		$settings = json_decode( $row['settings'] ?? '{}', true );
		$status   = isset( $row['status'] ) ? sanitize_key( $row['status'] ) : 'inactive';
		if ( ! in_array( $status, array( 'active', 'inactive' ), true ) ) {
			$status = 'inactive';
		}

		return array(
			'deal_id' => (int) $row['deal_id'],
			'locale'      => $row['locale'],
			'title'       => $row['title'],
			'status'      => $status,
			'settings'    => is_array( $settings ) ? $settings : array(),
			'updated_at'  => $row['updated_at'],
			'configured'  => ! empty( $row['title'] ) || ! empty( $settings ),
		);
	}
}
