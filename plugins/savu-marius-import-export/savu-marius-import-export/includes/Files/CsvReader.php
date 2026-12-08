<?php
/**
 * Citirea unui fișier CSV: BOM, encoding, separator (port din v1.1: SMIE_Parser::parse_file).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Files;

use RuntimeException;

defined( 'ABSPATH' ) || exit;

/**
 * Întoarce rândurile brute, numerotate ca în fișier (primul rând = 1).
 */
class CsvReader {

	/**
	 * Separatorii acceptați.
	 */
	const DELIMITERS = array( ',', ';', "\t", '|' );

	/**
	 * Citește fișierul cu antetul pe primul rând (formatul folosit de motor și de testele T1–T7).
	 *
	 * @param string $path Calea fișierului.
	 * @return array{header: string[], rows: array<int, string[]>, delimiter: string}
	 * @throws RuntimeException Dacă fișierul nu poate fi citit.
	 */
	public static function read( $path ) {
		$res = self::read_rows( $path );
		if ( ! isset( $res['rows'][1] ) || count( $res['rows'][1] ) < 2 ) {
			throw new RuntimeException( esc_html__( 'The CSV header could not be read (at least 2 columns are required).', 'savu-marius-import-export' ) );
		}
		$header = array_map(
			static function ( $h ) {
				return trim( (string) $h );
			},
			$res['rows'][1]
		);
		unset( $res['rows'][1] );

		return array(
			'header'    => $header,
			'rows'      => $res['rows'],
			'delimiter' => $res['delimiter'],
		);
	}

	/**
	 * Scoate apostroful pus la export în fața unei celule care ar fi fost interpretată de Excel ca formulă
	 * („'=…”, „'+…”, „'-…”, „'@…”) — exportul plugin-ului și cel nativ WooCommerce fac la fel.
	 *
	 * @param mixed $cell Celula.
	 * @return string
	 */
	public static function unescape( $cell ) {
		$cell = (string) $cell;
		return strlen( $cell ) > 1 && "'" === $cell[0] && false !== strpos( "=+-@\t\r", $cell[1] ) ? substr( $cell, 1 ) : $cell;
	}

	/**
	 * Toate rândurile nevide, numerotate ca în Excel: o înregistrare = un rând, chiar dacă are celule pe mai multe linii.
	 *
	 * @param string $path      Calea fișierului.
	 * @param string $delimiter Separatorul ('' = detectare automată).
	 * @param int    $limit     Numărul maxim de rânduri (0 = toate).
	 * @return array{rows: array<int, string[]>, delimiter: string, encoding: string}
	 * @throws RuntimeException Dacă fișierul nu poate fi citit.
	 */
	public static function read_rows( $path, $delimiter = '', $limit = 0 ) {
		$raw = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- fișier local încărcat.
		if ( false === $raw || '' === $raw ) {
			throw new RuntimeException( esc_html__( 'The file is empty or cannot be read.', 'savu-marius-import-export' ) );
		}
		$encoding = self::detect_encoding( $raw );
		$raw      = self::to_utf8( $raw );

		if ( ! in_array( $delimiter, self::DELIMITERS, true ) ) {
			$delimiter = self::detect_delimiter( self::first_line( $raw ) );
		}

		$fh = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		fwrite( $fh, $raw ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite
		unset( $raw );
		rewind( $fh );

		$rows = array();
		$n    = 0;
		// Escape = '' (lecția 3): cu „\” implicit, un backslash înaintea ghilimelelor strică rândul.
		while ( ( $data = fgetcsv( $fh, 0, $delimiter, '"', '' ) ) !== false ) { // phpcs:ignore Generic.CodeAnalysis.AssignmentInCondition.FoundInWhileCondition
			++$n;
			if ( array( null ) === $data ) {
				continue;
			}
			$rows[ $n ] = array_map( array( __CLASS__, 'unescape' ), $data );
			if ( $limit && count( $rows ) >= $limit ) {
				break;
			}
		}
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose

		return array(
			'rows'      => $rows,
			'delimiter' => $delimiter,
			'encoding'  => $encoding,
		);
	}

	/**
	 * Encoding-ul detectat, pentru afișare: UTF-8, UTF-8 (BOM) sau Windows-1250.
	 *
	 * @param string $raw Conținutul.
	 * @return string
	 */
	public static function detect_encoding( $raw ) {
		if ( 0 === strncmp( $raw, "\xEF\xBB\xBF", 3 ) ) {
			return 'UTF-8 (BOM)';
		}
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			return function_exists( 'iconv' ) ? 'Windows-1250' : 'Windows-1252';
		}
		return 'UTF-8';
	}

	/**
	 * Elimină BOM-ul și convertește Windows-1250/1252 în UTF-8 (lecțiile 1–2).
	 *
	 * @param string $raw Conținutul.
	 * @return string
	 */
	public static function to_utf8( $raw ) {
		if ( 0 === strncmp( $raw, "\xEF\xBB\xBF", 3 ) ) {
			$raw = substr( $raw, 3 );
		}
		if ( function_exists( 'mb_check_encoding' ) && ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			$conv = function_exists( 'iconv' ) ? @iconv( 'WINDOWS-1250', 'UTF-8//IGNORE', $raw ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			if ( false === $conv && function_exists( 'mb_convert_encoding' ) ) {
				$conv = mb_convert_encoding( $raw, 'UTF-8', 'Windows-1252' );
			}
			if ( false !== $conv ) {
				$raw = $conv;
			}
		}
		return $raw;
	}

	/**
	 * Prima linie nevidă.
	 *
	 * @param string $raw Conținutul.
	 * @return string
	 */
	private static function first_line( $raw ) {
		foreach ( preg_split( '/\r\n|\n|\r/', substr( $raw, 0, 65536 ) ) as $line ) {
			if ( '' !== trim( $line ) ) {
				return $line;
			}
		}
		return '';
	}

	/**
	 * Separatorul cel mai frecvent din prima linie: virgulă, punct și virgulă sau tab.
	 *
	 * @param string $line Prima linie.
	 * @return string
	 */
	public static function detect_delimiter( $line ) {
		$counts = array(
			','  => substr_count( $line, ',' ),
			';'  => substr_count( $line, ';' ),
			"\t" => substr_count( $line, "\t" ),
		);
		arsort( $counts );
		return (string) key( $counts );
	}
}
