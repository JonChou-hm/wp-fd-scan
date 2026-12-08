<?php
/**
 * Setările plugin-ului (PRD §8): opțiunile implicite ale pasului 3, păstrarea fișierelor și a jurnalelor,
 * modul debug și ștergerea datelor la dezinstalare. O singură opțiune WordPress: `smie_settings`.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport;

use SavuMarius\ImportExport\Mapping\Template;

defined( 'ABSPATH' ) || exit;

/**
 * Citire și salvare, cu valori implicite și curățare.
 */
class Settings {

	/**
	 * Opțiunea WordPress (citită și de uninstall.php).
	 */
	const OPTION = 'smie_settings';

	/**
	 * Limitele pentru zilele de păstrare (0 = nu se șterg automat).
	 */
	const MAX_DAYS = 3650;

	/**
	 * Valorile implicite.
	 *
	 * @return array
	 */
	public static function defaults() {
		return array(
			'options'                  => Template::clean_options( array() ),
			'file_days'                => 7,
			'log_days'                 => 90,
			'debug'                    => false,
			'delete_data_on_uninstall' => false,
		);
	}

	/**
	 * Setările curente, complete.
	 *
	 * @return array
	 */
	public static function get() {
		$saved = get_option( self::OPTION, array() );
		return self::sanitize( is_array( $saved ) ? $saved : array() );
	}

	/**
	 * Modifică setările (doar cheile primite) și întoarce setările complete.
	 *
	 * @param array $data Setările noi.
	 * @return array
	 */
	public static function update( array $data ) {
		$current = self::get();
		if ( isset( $data['options'] ) && is_array( $data['options'] ) ) {
			$data['options'] = array_merge( $current['options'], $data['options'] );
		}
		$settings = self::sanitize( array_merge( $current, array_intersect_key( $data, self::defaults() ) ) );
		update_option( self::OPTION, $settings, false );
		return $settings;
	}

	/**
	 * Opțiunile cu care pornește un import nou (pasul 3).
	 *
	 * @return array
	 */
	public static function import_defaults() {
		return self::get()['options'];
	}

	/**
	 * Modul debug e pornit.
	 *
	 * @return bool
	 */
	public static function debug() {
		return self::get()['debug'];
	}

	/**
	 * Curăță setările: tipuri, limite, opțiunile pasului 3 fără cele care țin de un singur import.
	 *
	 * @param array $data Setările.
	 * @return array
	 */
	public static function sanitize( array $data ) {
		$d   = self::defaults();
		$out = array();

		$out['options'] = Template::clean_options( isset( $data['options'] ) && is_array( $data['options'] ) ? $data['options'] : $d['options'] );
		foreach ( array( 'file_days', 'log_days' ) as $key ) {
			$out[ $key ] = isset( $data[ $key ] ) && is_numeric( $data[ $key ] ) ? max( 0, min( self::MAX_DAYS, (int) $data[ $key ] ) ) : $d[ $key ];
		}
		foreach ( array( 'debug', 'delete_data_on_uninstall' ) as $key ) {
			$out[ $key ] = isset( $data[ $key ] ) ? (bool) $data[ $key ] : $d[ $key ];
		}
		return $out;
	}
}
