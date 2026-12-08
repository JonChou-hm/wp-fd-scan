<?php
defined( 'ABSPATH' ) || exit;

/**
 * CSV reading and writing without touching the filesystem (RFC 4180: quoted fields,
 * doubled quotes, line breaks inside quotes).
 */
class Primores_CSV {

	/** One CSV line. */
	public static function line( $cells ) {
		$out = array();
		foreach ( $cells as $c ) {
			$c     = (string) $c;
			$out[] = preg_match( '/[",\r\n]/', $c ) ? '"' . str_replace( '"', '""', $c ) . '"' : $c;
		}
		return implode( ',', $out ) . "\r\n";
	}

	/** Send a CSV download and stop. $rows is a list of arrays. */
	public static function download( $filename, $header, $rows ) {
		nocache_headers();
		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		$csv = "\xEF\xBB\xBF" . self::line( $header ); // BOM so Excel shows accents correctly.
		foreach ( $rows as $r ) {
			$csv .= self::line( $r );
		}
		echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- A text/csv file download, not HTML. Cells that spreadsheets could run as formulas are neutralised by the callers.
		exit;
	}

	/**
	 * Parse CSV text into rows. Detects the delimiter (comma, tab, semicolon or pipe) from the first line.
	 *
	 * @return array[] rows of strings
	 */
	public static function parse( $text ) {
		$first = strtok( $text, "\n" );
		$delim = ',';
		foreach ( array( "\t", ';', '|' ) as $d ) {
			if ( substr_count( (string) $first, $d ) > substr_count( (string) $first, $delim ) ) {
				$delim = $d;
			}
		}
		$rows  = array();
		$row   = array();
		$field = '';
		$quote = false;
		$len   = strlen( $text );
		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			if ( $quote ) {
				if ( '"' === $ch ) {
					if ( $i + 1 < $len && '"' === $text[ $i + 1 ] ) {
						$field .= '"';
						$i++;
					} else {
						$quote = false;
					}
				} else {
					$field .= $ch;
				}
				continue;
			}
			if ( '"' === $ch && '' === $field ) {
				$quote = true;
			} elseif ( $ch === $delim ) {
				$row[] = $field;
				$field = '';
			} elseif ( "\n" === $ch || "\r" === $ch ) {
				if ( "\r" === $ch && $i + 1 < $len && "\n" === $text[ $i + 1 ] ) {
					$i++;
				}
				$row[]  = $field;
				$rows[] = $row;
				$row    = array();
				$field  = '';
			} else {
				$field .= $ch;
			}
		}
		if ( '' !== $field || $row ) {
			$row[]  = $field;
			$rows[] = $row;
		}
		return $rows;
	}
}
