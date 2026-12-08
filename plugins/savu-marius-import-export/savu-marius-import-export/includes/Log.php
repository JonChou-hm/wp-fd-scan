<?php
/**
 * Log-ul tehnic în WooCommerce → Stare → Jurnale, sursa `savu-marius-import-export` (PRD §8, §9).
 * Erorile se scriu mereu; detaliile (`debug`) doar dacă e pornit modul debug din Setări.
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport;

defined( 'ABSPATH' ) || exit;

/**
 * Scriere prin wc_get_logger().
 */
class Log {

	/**
	 * Sursa din wc-logs.
	 */
	const SOURCE = 'savu-marius-import-export';

	/**
	 * Un mesaj detaliat, doar în modul debug.
	 *
	 * @param string $message Mesajul.
	 * @param array  $context Date suplimentare (scrise ca JSON).
	 */
	public static function debug( $message, array $context = array() ) {
		if ( Settings::debug() ) {
			self::write( 'debug', $message, $context );
		}
	}

	/**
	 * O eroare tehnică (mereu).
	 *
	 * @param string $message Mesajul.
	 * @param array  $context Date suplimentare.
	 */
	public static function error( $message, array $context = array() ) {
		self::write( 'error', $message, $context );
	}

	/**
	 * Scrie mesajul.
	 *
	 * @param string $level   Nivelul.
	 * @param string $message Mesajul.
	 * @param array  $context Date suplimentare.
	 */
	private static function write( $level, $message, array $context ) {
		if ( ! function_exists( 'wc_get_logger' ) ) {
			return;
		}
		if ( $context ) {
			$message .= ' ' . wp_json_encode( $context );
		}
		wc_get_logger()->log( $level, $message, array( 'source' => self::SOURCE ) );
	}
}
