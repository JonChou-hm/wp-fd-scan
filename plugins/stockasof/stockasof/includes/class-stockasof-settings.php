<?php
/**
 * Settings: the daily check time, years of history to keep and an extra cost field.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * One option holds the settings; every value is checked when read and when saved.
 */
class StockAsOf_Settings {

	const OPTION = 'stockasof_settings';

	/**
	 * Defaults.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'check_time'    => '23:30',
			'keep_years'    => StockAsOf_Retention::DEFAULT_YEARS,
			'cost_meta_key' => '',
		);
	}

	/**
	 * The settings, each one valid.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		$clean = self::sanitize( is_array( $saved ) ? $saved : array() );
		return $clean['settings'];
	}

	/**
	 * Checks submitted values. Invalid ones fall back to the default and are named in errors.
	 *
	 * @param array $input Raw values (already unslashed).
	 * @return array settings and errors (field names).
	 */
	public static function sanitize( array $input ) {
		$out    = self::defaults();
		$errors = array();

		if ( isset( $input['check_time'] ) ) {
			$time = is_string( $input['check_time'] ) ? trim( $input['check_time'] ) : '';
			if ( StockAsOf_Dates::valid_time( $time ) ) {
				$out['check_time'] = $time;
			} else {
				$errors[] = 'check_time';
			}
		}

		if ( isset( $input['keep_years'] ) ) {
			$years = is_numeric( $input['keep_years'] ) ? (int) $input['keep_years'] : -1;
			if ( in_array( $years, StockAsOf_Retention::CHOICES, true ) ) {
				$out['keep_years'] = $years;
			} else {
				$errors[] = 'keep_years';
			}
		}

		if ( isset( $input['cost_meta_key'] ) ) {
			$key = is_string( $input['cost_meta_key'] ) ? trim( $input['cost_meta_key'] ) : '';
			if ( '' === $key || StockAsOf_Cost_Picker::valid_meta_key( $key ) ) {
				$out['cost_meta_key'] = $key;
			} else {
				$errors[] = 'cost_meta_key';
			}
		}

		return array(
			'settings' => $out,
			'errors'   => $errors,
		);
	}

	/**
	 * Saves valid settings.
	 *
	 * @param array $settings From sanitize().
	 */
	public static function save( array $settings ) {
		update_option( self::OPTION, $settings, false );
	}

	/**
	 * The quarter-hour times offered for the daily check.
	 *
	 * @return string[]
	 */
	public static function time_choices() {
		$out = array();
		for ( $h = 0; $h < 24; $h++ ) {
			foreach ( array( '00', '15', '30', '45' ) as $m ) {
				$out[] = sprintf( '%02d:%s', $h, $m );
			}
		}
		return $out;
	}
}
