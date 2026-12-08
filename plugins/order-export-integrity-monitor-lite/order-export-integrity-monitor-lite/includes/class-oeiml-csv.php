<?php
defined( 'ABSPATH' ) || exit;

/** Dependency-free CSV parser: BOM, UTF-16, quotes, embedded newlines, delimiter sniffing. */
class OEIML_CSV {

	/** @return array{rows:array,row_nums?:array,delimiter:string,errors:array} */
	public static function parse( $raw ) {
		$errors = array();
		$raw    = self::to_utf8( $raw, $errors );
		if ( $errors ) {
			return array( 'rows' => array(), 'delimiter' => ',', 'errors' => $errors );
		}
		if ( strpos( $raw, "\0" ) !== false ) {
			return array( 'rows' => array(), 'delimiter' => ',', 'errors' => array( 'File contains NUL bytes; it does not look like a text CSV.' ) );
		}
		$delim = self::sniff_delimiter( $raw );
		$rows  = array();
		$row   = array();
		$field = '';
		$inq   = false;
		$was_q = false; // current field began quoted
		$len   = strlen( $raw );
		$line  = 1;
		$q_line = 0;
		for ( $i = 0; $i < $len; $i++ ) {
			$c = $raw[ $i ];
			if ( $inq ) {
				if ( '"' === $c ) {
					if ( $i + 1 < $len && '"' === $raw[ $i + 1 ] ) {
						$field .= '"';
						$i++;
					} else {
						$inq = false;
					}
				} else {
					if ( "\n" === $c ) { $line++; }
					$field .= $c;
				}
				continue;
			}
			if ( '"' === $c && '' === $field && ! $was_q ) {
				$inq = true; $was_q = true; $q_line = $line;
			} elseif ( $c === $delim ) {
				$row[] = $field; $field = ''; $was_q = false;
			} elseif ( "\r" === $c || "\n" === $c ) {
				if ( "\r" === $c && $i + 1 < $len && "\n" === $raw[ $i + 1 ] ) { $i++; }
				$line++;
				$row[] = $field; $field = ''; $was_q = false;
				$rows[] = $row; $row = array();
			} else {
				if ( $was_q ) { // text after closing quote: tolerate but note
					$errors[] = 'Stray characters after a closing quote near line ' . $line . '.';
					$was_q = false;
				}
				$field .= $c;
			}
		}
		if ( $inq ) {
			$errors[] = 'Unterminated quoted field starting on line ' . $q_line . '; the file is malformed and no result was produced.';
			return array( 'rows' => array(), 'delimiter' => $delim, 'errors' => $errors );
		}
		if ( '' !== $field || $row || $was_q ) {
			$row[]  = $field;
			$rows[] = $row;
		}
		// Drop fully blank lines for ID logic, but remember each kept record's original 1-based position
		// so reported row numbers match the spreadsheet row (blank lines still occupy a row).
		$kept = array();
		$nums = array();
		foreach ( $rows as $k => $r ) {
			if ( 1 === count( $r ) && '' === trim( $r[0] ) ) { continue; }
			$kept[] = $r;
			$nums[] = $k + 1;
		}
		return array( 'rows' => $kept, 'row_nums' => $nums, 'delimiter' => $delim, 'errors' => array_values( array_unique( $errors ) ) );
	}

	private static function to_utf8( $raw, &$errors ) {
		if ( 0 === strncmp( $raw, "\xEF\xBB\xBF", 3 ) ) {
			return substr( $raw, 3 );
		}
		$enc = null;
		if ( 0 === strncmp( $raw, "\xFF\xFE", 2 ) ) { $enc = 'UTF-16LE'; }
		if ( 0 === strncmp( $raw, "\xFE\xFF", 2 ) ) { $enc = 'UTF-16BE'; }
		if ( $enc ) {
			if ( ! function_exists( 'mb_convert_encoding' ) ) {
				$errors[] = 'UTF-16 file but mbstring is unavailable; re-save as UTF-8.';
				return '';
			}
			return mb_convert_encoding( substr( $raw, 2 ), 'UTF-8', $enc );
		}
		return $raw;
	}

	private static function sniff_delimiter( $raw ) {
		$sample = substr( $raw, 0, 4096 );
		$first  = preg_split( '/\r\n|\r|\n/', $sample, 2 );
		$first  = $first[0];
		$best = ','; $max = -1;
		foreach ( array( ',', ';', "\t", '|' ) as $d ) {
			$n = substr_count( $first, $d );
			if ( $n > $max ) { $max = $n; $best = $d; }
		}
		return $best;
	}
}
