<?php
/**
 * Plugin settings stored in custom table.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Key/value settings table.
 */
class WPEXT_Dealpulse_Plugin_Settings_Table {

	/**
	 * Summary.
	 * @param string $key Option key.
	 * @param mixed  $default Default value.
	 * @return mixed
	 */
	public static function get( $key, $default = null ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::settings_table();

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$value = $wpdb->get_var(
			$wpdb->prepare( "SELECT option_value FROM %i WHERE option_key = %s",
				$table, $key )
		);

		if ( null === $value ) {
			return $default;
		}

		$decoded = json_decode( $value, true );
		return ( JSON_ERROR_NONE === json_last_error() ) ? $decoded : $value;
	}

	/**
	 * Summary.
	 * @param string $key Option key.
	 * @param mixed  $value Value.
	 * @return void
	 */
	public static function set( $key, $value ) {
		global $wpdb;
		$table = WPEXT_Dealpulse_DB_Installer::settings_table();
		$now   = current_time( 'mysql' );
		$json  = wp_json_encode( $value );

		$existing = self::get( $key, null );

		if ( null !== $existing ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
			$wpdb->update(
				$table,
				array(
					'option_value' => $json,
					'updated_at'   => $now,
				),
				array( 'option_key' => $key ),
				array( '%s', '%s' ),
				array( '%s' )
			);
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Plugin table or core meta table; no WordPress API equivalent.
		$wpdb->insert(
			$table,
			array(
				'option_key'   => $key,
				'option_value' => $json,
				'updated_at'   => $now,
			),
			array( '%s', '%s', '%s' )
		);
	}
}
