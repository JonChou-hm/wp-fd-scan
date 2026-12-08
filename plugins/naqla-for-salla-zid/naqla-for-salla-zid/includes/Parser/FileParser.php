<?php
/**
 * Zero-Dependency Native PHP XLSX & CSV File Parser with Automatic Arabic Encoding Healer.
 *
 * Reads raw Salla and Zid Excel (.xlsx) and CSV (.csv/.tsv) export files directly
 * without Composer bloat, automatically repairing UTF-16, Windows-1256, ISO-8859-6,
 * and BOM issues so Arabic text never turns into garbled symbols (؟؟؟).
 *
 * @package NaqlaSallaZid\Parser
 */

declare(strict_types=1);

namespace NaqlaSallaZid\Parser;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FileParser {

	/**
	 * Parse a CSV or XLSX file into normalized associative rows + headers list.
	 *
	 * @param string $filepath Absolute path to file.
	 * @param string $ext      Optional explicit extension ('csv' or 'xlsx').
	 * @return array{ok: bool, headers: array<int, string>, rows: array<int, array<string, string>>, encoding_fixed: bool, message: string}
	 */
	public static function parse_file( string $filepath, string $ext = '' ): array {
		if ( ! is_readable( $filepath ) ) {
			return array(
				'ok'             => false,
				'headers'        => array(),
				'rows'           => array(),
				'encoding_fixed' => false,
				'message'        => __( 'Uploaded file cannot be read.', 'naqla-for-salla-zid' ),
			);
		}

		$detected_ext = '' !== $ext ? strtolower( $ext ) : strtolower( pathinfo( $filepath, PATHINFO_EXTENSION ) );

		// Detect ZIP magic header (PK\x03\x04) even if file was renamed to .csv.
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$magic = (string) file_get_contents( $filepath, false, null, 0, 4 );
		if ( str_starts_with( $magic, "PK\x03\x04" ) || 'xlsx' === $detected_ext ) {
			return self::parse_xlsx( $filepath );
		}

		return self::parse_csv( $filepath );
	}

	/**
	 * Parse CSV/TSV with automatic encoding repair (Windows-1256 / UTF-16 / BOM -> UTF-8)
	 * and automatic delimiter detection (comma, semicolon, tab).
	 *
	 * @return array{ok: bool, headers: array<int, string>, rows: array<int, array<string, string>>, encoding_fixed: bool, message: string}
	 */
	public static function parse_csv( string $filepath ): array {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		$raw = file_get_contents( $filepath );
		if ( false === $raw || '' === trim( $raw ) ) {
			return array(
				'ok'             => false,
				'headers'        => array(),
				'rows'           => array(),
				'encoding_fixed' => false,
				'message'        => __( 'The CSV file is empty.', 'naqla-for-salla-zid' ),
			);
		}

		$healed = self::heal_arabic_utf8( $raw );
		$text   = $healed['text'];
		$fixed  = $healed['fixed'];

		// Normalize CRLF/CR to LF.
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		// Auto-detect delimiter from the first non-empty line.
		$first_line = strtok( $text, "\n" );
		$delimiter  = self::detect_delimiter( is_string( $first_line ) ? $first_line : '' );

		$raw_rows = array();
		foreach ( self::parse_csv_string( $text, $delimiter ) as $row ) {
			if ( empty( array_filter( $row, static fn( $v ): bool => '' !== trim( (string) $v ) ) ) ) {
				continue;
			}
			$raw_rows[] = array_map( static fn( $v ): string => trim( (string) $v ), $row );
		}

		return self::rows_to_associative( $raw_rows, $fixed );
	}

	/**
	 * Native zero-dependency XLSX reader powered by ZipArchive + SimpleXML.
	 *
	 * @return array{ok: bool, headers: array<int, string>, rows: array<int, array<string, string>>, encoding_fixed: bool, message: string}
	 */
	public static function parse_xlsx( string $filepath ): array {
		if ( ! class_exists( 'ZipArchive' ) || ! function_exists( 'simplexml_load_string' ) ) {
			return array(
				'ok'             => false,
				'headers'        => array(),
				'rows'           => array(),
				'encoding_fixed' => false,
				'message'        => __( 'PHP ZipArchive extension is required to read .xlsx files directly. Save as CSV or enable php-zip.', 'naqla-for-salla-zid' ),
			);
		}

		$zip = new \ZipArchive();
		if ( true !== $zip->open( $filepath ) ) {
			return array(
				'ok'             => false,
				'headers'        => array(),
				'rows'           => array(),
				'encoding_fixed' => false,
				'message'        => __( 'Could not open Excel (.xlsx) archive. Ensure the file is not corrupted or password-protected.', 'naqla-for-salla-zid' ),
			);
		}

		// 1. Read shared strings table if present.
		$shared_strings = array();
		$ss_xml         = $zip->getFromName( 'xl/sharedStrings.xml' );
		if ( is_string( $ss_xml ) && '' !== $ss_xml ) {
			$prev = libxml_use_internal_errors( true );
			$sx   = simplexml_load_string( $ss_xml );
			libxml_clear_errors();
			libxml_use_internal_errors( $prev );

			if ( $sx instanceof \SimpleXMLElement ) {
				foreach ( $sx->si as $si ) {
					if ( isset( $si->t ) ) {
						$shared_strings[] = (string) $si->t;
					} elseif ( isset( $si->r ) ) {
						$buf = '';
						foreach ( $si->r as $run ) {
							$buf .= (string) ( $run->t ?? '' );
						}
						$shared_strings[] = $buf;
					} else {
						$shared_strings[] = '';
					}
				}
			}
		}

		// 2. Locate first worksheet (xl/worksheets/sheet1.xml or fallback).
		$sheet_xml = $zip->getFromName( 'xl/worksheets/sheet1.xml' );
		if ( ! is_string( $sheet_xml ) ) {
			for ( $i = 0; $i < $zip->numFiles; $i++ ) {
				$name = (string) $zip->getNameIndex( $i );
				if ( preg_match( '#^xl/worksheets/sheet\d+\.xml$#i', $name ) ) {
					$sheet_xml = $zip->getFromName( $name );
					break;
				}
			}
		}
		$zip->close();

		if ( ! is_string( $sheet_xml ) || '' === $sheet_xml ) {
			return array(
				'ok'             => false,
				'headers'        => array(),
				'rows'           => array(),
				'encoding_fixed' => false,
				'message'        => __( 'No worksheet found inside the Excel file.', 'naqla-for-salla-zid' ),
			);
		}

		$prev  = libxml_use_internal_errors( true );
		$sheet = simplexml_load_string( $sheet_xml );
		libxml_clear_errors();
		libxml_use_internal_errors( $prev );

		if ( ! $sheet instanceof \SimpleXMLElement || ! isset( $sheet->sheetData ) ) {
			return array(
				'ok'             => false,
				'headers'        => array(),
				'rows'           => array(),
				'encoding_fixed' => false,
				'message'        => __( 'Invalid Excel worksheet XML structure.', 'naqla-for-salla-zid' ),
			);
		}

		$raw_rows = array();
		foreach ( $sheet->sheetData->row as $row_el ) {
			$cells   = array();
			$max_col = -1;

			foreach ( $row_el->c as $cell ) {
				$ref      = (string) ( $cell['r'] ?? '' );
				$type     = (string) ( $cell['t'] ?? '' );
				$col_idx  = self::excel_col_to_index( $ref );
				$col_idx  = $col_idx >= 0 ? $col_idx : ( $max_col + 1 );
				$max_col  = max( $max_col, $col_idx );

				$val = '';
				if ( 's' === $type ) {
					$idx = (int) (string) ( $cell->v ?? 0 );
					$val = $shared_strings[ $idx ] ?? '';
				} elseif ( 'inlineStr' === $type ) {
					if ( isset( $cell->is->t ) ) {
						$val = (string) $cell->is->t;
					} elseif ( isset( $cell->is->r ) ) {
						foreach ( $cell->is->r as $run ) {
							$val .= (string) ( $run->t ?? '' );
						}
					}
				} elseif ( 'b' === $type ) {
					$val = '1' === (string) ( $cell->v ?? '0' ) ? 'true' : 'false';
				} else {
					$val = (string) ( $cell->v ?? '' );
				}

				$cells[ $col_idx ] = trim( $val );
			}

			if ( $max_col < 0 ) {
				continue;
			}

			$dense = array();
			for ( $c = 0; $c <= $max_col; $c++ ) {
				$dense[] = $cells[ $c ] ?? '';
			}

			if ( ! empty( array_filter( $dense, static fn( string $v ): bool => '' !== $v ) ) ) {
				$raw_rows[] = $dense;
			}
		}

		return self::rows_to_associative( $raw_rows, false );
	}

	/**
	 * Repair broken Arabic encodings (UTF-8 BOM, UTF-16LE/BE, Windows-1256, ISO-8859-6 -> clean UTF-8).
	 *
	 * @return array{text: string, fixed: bool}
	 */
	public static function heal_arabic_utf8( string $raw ): array {
		$fixed = false;

		// Strip UTF-8 BOM.
		if ( str_starts_with( $raw, "\xEF\xBB\xBF" ) ) {
			$raw   = substr( $raw, 3 );
			$fixed = true;
		} elseif ( str_starts_with( $raw, "\xFF\xFE" ) ) {
			// UTF-16LE BOM (common in Microsoft Excel Unicode Text exports).
			$raw   = (string) mb_convert_encoding( substr( $raw, 2 ), 'UTF-8', 'UTF-16LE' );
			$fixed = true;
		} elseif ( str_starts_with( $raw, "\xFE\xFF" ) ) {
			// UTF-16BE BOM.
			$raw   = (string) mb_convert_encoding( substr( $raw, 2 ), 'UTF-8', 'UTF-16BE' );
			$fixed = true;
		} elseif ( ! mb_check_encoding( $raw, 'UTF-8' ) ) {
			// Fallback to Windows-1256 (Arabic ANSI Excel export) via iconv or mbstring.
			if ( function_exists( 'iconv' ) ) {
				$converted = @iconv( 'WINDOWS-1256', 'UTF-8//IGNORE', $raw );
				if ( is_string( $converted ) && '' !== $converted ) {
					$raw   = $converted;
					$fixed = true;
				}
			} elseif ( function_exists( 'mb_convert_encoding' ) ) {
				$raw   = (string) mb_convert_encoding( $raw, 'UTF-8', 'ISO-8859-6' );
				$fixed = true;
			}
		}

		return array(
			'text'  => $raw,
			'fixed' => $fixed,
		);
	}

	/**
	 * Convert 2D matrix into associative rows keyed by trimmed unique headers.
	 *
	 * @param array<int, array<int, string>> $raw_rows Matrix.
	 * @return array{ok: bool, headers: array<int, string>, rows: array<int, array<string, string>>, encoding_fixed: bool, message: string}
	 */
	private static function rows_to_associative( array $raw_rows, bool $encoding_fixed ): array {
		if ( count( $raw_rows ) < 2 ) {
			return array(
				'ok'             => false,
				'headers'        => $raw_rows[0] ?? array(),
				'rows'           => array(),
				'encoding_fixed' => $encoding_fixed,
				'message'        => __( 'The uploaded file must contain a header row and at least one data row.', 'naqla-for-salla-zid' ),
			);
		}

		// Ensure unique non-empty header names.
		$headers = array();
		$seen    = array();
		foreach ( $raw_rows[0] as $idx => $h ) {
			$h = trim( preg_replace( '/^\x{FEFF}/u', '', $h ) ?? $h );
			if ( '' === $h ) {
				$h = 'col_' . ( $idx + 1 );
			}
			if ( isset( $seen[ $h ] ) ) {
				++$seen[ $h ];
				$h = $h . '_' . $seen[ $h ];
			} else {
				$seen[ $h ] = 1;
			}
			$headers[] = $h;
		}

		$assoc = array();
		$count = count( $raw_rows );
		for ( $i = 1; $i < $count; $i++ ) {
			$row_vals = $raw_rows[ $i ];
			$item     = array();
			foreach ( $headers as $c_idx => $col_name ) {
				$item[ $col_name ] = $row_vals[ $c_idx ] ?? '';
			}
			$assoc[] = $item;
		}

		return array(
			'ok'             => true,
			'headers'        => $headers,
			'rows'           => $assoc,
			'encoding_fixed' => $encoding_fixed,
			'message'        => '',
		);
	}

	/**
	 * Auto-detect delimiter (, ; or tab) on header line.
	 */
	private static function detect_delimiter( string $line ): string {
		$counts = array(
			','  => substr_count( $line, ',' ),
			';'  => substr_count( $line, ';' ),
			"\t" => substr_count( $line, "\t" ),
		);
		arsort( $counts );
		$best = (string) array_key_first( $counts );
		return $counts[ $best ] > 0 ? $best : ',';
	}

	/**
	 * Convert Excel cell coordinate (e.g., "C5", "AA12") into 0-based column index.
	 */
	private static function excel_col_to_index( string $cell_ref ): int {
		if ( ! preg_match( '/^([A-Z]+)/i', $cell_ref, $m ) ) {
			return -1;
		}
		$letters = strtoupper( $m[1] );
		$index   = 0;
		$len     = strlen( $letters );
		for ( $i = 0; $i < $len; $i++ ) {
			$index = $index * 26 + ( ord( $letters[ $i ] ) - 64 );
		}
		return $index - 1;
	}

	/**
	 * Parse CSV text in memory (RFC 4180: quoted fields, escaped "" quotes, multi-line cells).
	 *
	 * @param string $text      CSV text with LF line endings.
	 * @param string $delimiter Field delimiter.
	 * @return array<int, array<int, string>>
	 */
	private static function parse_csv_string( string $text, string $delimiter ): array {
		$rows      = array();
		$row       = array();
		$field     = '';
		$in_quotes = false;
		$len       = strlen( $text );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];

			if ( $in_quotes ) {
				if ( '"' === $ch ) {
					if ( $i + 1 < $len && '"' === $text[ $i + 1 ] ) {
						$field .= '"';
						++$i;
					} else {
						$in_quotes = false;
					}
				} else {
					$field .= $ch;
				}
				continue;
			}

			if ( '"' === $ch ) {
				$in_quotes = true;
			} elseif ( $ch === $delimiter ) {
				$row[] = $field;
				$field = '';
			} elseif ( "\n" === $ch ) {
				$row[]  = $field;
				$rows[] = $row;
				$row    = array();
				$field  = '';
			} else {
				$field .= $ch;
			}
		}

		if ( '' !== $field || ! empty( $row ) ) {
			$row[]  = $field;
			$rows[] = $row;
		}

		return $rows;
	}
}
