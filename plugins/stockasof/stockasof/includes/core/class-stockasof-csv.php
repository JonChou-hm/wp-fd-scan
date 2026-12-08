<?php
/**
 * CSV lines that spreadsheets open safely.
 *
 * Pure logic, no WordPress: tested in tests/unit/csv-test.php.
 *
 * @package StockAsOf
 */

defined( 'ABSPATH' ) || exit;

/**
 * RFC 4180 quoting, plus a guard against formulas: a text cell that starts with =, +, -, @,
 * a tab or a carriage return gets a leading apostrophe, so a product named "=HYPERLINK(...)"
 * stays text in Excel and Google Sheets. Numbers are written as numbers.
 */
class StockAsOf_Csv {

	/**
	 * One line, ending in CRLF.
	 *
	 * @param array $cells Cells: strings, numbers or null.
	 * @return string
	 */
	public static function line( array $cells ) {
		$out = array();
		foreach ( $cells as $cell ) {
			$out[] = self::cell( $cell );
		}
		return implode( ',', $out ) . "\r\n";
	}

	/**
	 * One cell.
	 *
	 * @param mixed $value Value.
	 * @return string
	 */
	public static function cell( $value ) {
		if ( null === $value ) {
			return '';
		}
		if ( is_bool( $value ) ) {
			$value = $value ? 'yes' : 'no';
		}
		$text = (string) $value;
		if ( ! is_int( $value ) && ! is_float( $value ) && ! preg_match( '/^-?\d+(?:\.\d+)?$/', $text ) && preg_match( '/^[=+\-@\t\r]/', $text ) ) {
			$text = "'" . $text;
		}
		if ( preg_match( '/[",\r\n]/', $text ) || ( '' !== $text && ( ' ' === $text[0] || ' ' === substr( $text, -1 ) ) ) ) {
			$text = '"' . str_replace( '"', '""', $text ) . '"';
		}
		return $text;
	}

	/**
	 * A file name part from a store day: stock-as-of-2025-12-31.csv.
	 *
	 * @param string $ymd YYYY-MM-DD.
	 * @return string
	 */
	public static function file_name( $ymd ) {
		$ymd = preg_replace( '/[^0-9\-]/', '', (string) $ymd );
		return 'stock-as-of-' . $ymd . '.csv';
	}
}
