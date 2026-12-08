<?php
namespace Xtra\Addons\Widgets;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Safe CSV / number / date helpers for the Data Table widget.
 *
 * Pure helpers (no Elementor dependency): a small state-machine CSV parser (quotes, escaped quotes,
 * multi-line cells, BOM, CRLF), delimiter detection, a locale-tolerant number parser and an Indonesian-aware
 * date parser. Nothing here echoes — callers escape on output.
 */
class Data_Table_Csv {

	/**
	 * Hard cap on the raw CSV text that is parsed (bytes).
	 */
	const MAX_BYTES = 2097152;

	/**
	 * Hard cap on a single cell (characters).
	 */
	const MAX_CELL = 2000;

	/**
	 * Resolve the delimiter keyword to a character, auto-detecting when asked.
	 *
	 * @param string $text      Normalised CSV text.
	 * @param string $delimiter One of auto|comma|semicolon|tab|pipe.
	 * @return string Single delimiter character.
	 */
	public static function resolve_delimiter( string $text, string $delimiter ): string {
		$map = array(
			'comma'     => ',',
			'semicolon' => ';',
			'tab'       => "\t",
			'pipe'      => '|',
		);

		if ( isset( $map[ $delimiter ] ) ) {
			return $map[ $delimiter ];
		}

		// Auto: count candidate characters (outside quotes) on the first few non-empty lines.
		$counts = array(
			','  => 0,
			';'  => 0,
			"\t" => 0,
			'|'  => 0,
		);
		$lines  = 0;
		$in_q   = false;
		$len    = min( strlen( $text ), 4096 );

		for ( $i = 0; $i < $len; $i++ ) {
			$ch = $text[ $i ];
			if ( '"' === $ch ) {
				$in_q = ! $in_q;
				continue;
			}
			if ( $in_q ) {
				continue;
			}
			if ( "\n" === $ch ) {
				if ( array_sum( $counts ) > 0 ) {
					++$lines;
				}
				if ( $lines >= 3 ) {
					break;
				}
				continue;
			}
			if ( isset( $counts[ $ch ] ) ) {
				++$counts[ $ch ];
			}
		}

		arsort( $counts );
		$best = (string) key( $counts );

		return current( $counts ) > 0 ? $best : ',';
	}

	/**
	 * Parse CSV text into a matrix of trimmed strings.
	 *
	 * @param string $text      Raw CSV text.
	 * @param string $delimiter auto|comma|semicolon|tab|pipe.
	 * @param int    $max_rows  Maximum number of rows returned.
	 * @param int    $max_cols  Maximum number of columns kept per row.
	 * @return array<int, array<int, string>>
	 */
	public static function parse( string $text, string $delimiter = 'auto', int $max_rows = 2000, int $max_cols = 24 ): array {
		if ( strlen( $text ) > self::MAX_BYTES ) {
			$text = substr( $text, 0, self::MAX_BYTES );
		}
		if ( 0 === strpos( $text, "\xEF\xBB\xBF" ) ) {
			$text = substr( $text, 3 );
		}
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );
		$text = trim( $text, "\n" );

		if ( '' === $text ) {
			return array();
		}

		$delim = self::resolve_delimiter( $text, $delimiter );
		$rows  = array();
		$row   = array();
		$field = '';
		$in_q  = false;
		$len   = strlen( $text );

		for ( $i = 0; $i <= $len; $i++ ) {
			// One virtual newline at the end flushes the last record.
			$ch = $i < $len ? $text[ $i ] : "\n";

			if ( $in_q ) {
				if ( '"' === $ch ) {
					if ( $i + 1 < $len && '"' === $text[ $i + 1 ] ) {
						$field .= '"';
						++$i;
					} else {
						$in_q = false;
					}
				} elseif ( $i >= $len ) {
					break;
				} else {
					$field .= $ch;
				}
				continue;
			}

			if ( '"' === $ch && '' === $field ) {
				$in_q = true;
			} elseif ( $ch === $delim ) {
				$row[] = $field;
				$field = '';
			} elseif ( "\n" === $ch ) {
				$row[] = $field;
				$field = '';
				if ( self::push_row( $rows, $row, $max_cols ) && count( $rows ) >= $max_rows ) {
					return $rows;
				}
				$row = array();
			} else {
				$field .= $ch;
			}
		}

		// Unterminated quote at EOF: keep what was collected.
		if ( $in_q ) {
			$row[] = $field;
			self::push_row( $rows, $row, $max_cols );
		}

		return $rows;
	}

	/**
	 * Trim, cap and push a record (empty records are skipped).
	 *
	 * @param array $rows     Matrix (by reference).
	 * @param array $row      Raw fields.
	 * @param int   $max_cols Column cap.
	 * @return bool Whether the row was added.
	 */
	private static function push_row( array &$rows, array $row, int $max_cols ): bool {
		$row = array_slice( $row, 0, $max_cols );
		$out = array();
		$any = false;

		foreach ( $row as $value ) {
			$value = trim( (string) $value );
			if ( strlen( $value ) > self::MAX_CELL ) {
				$value = mb_substr( $value, 0, self::MAX_CELL );
			}
			if ( '' !== $value ) {
				$any = true;
			}
			$out[] = $value;
		}

		if ( ! $any ) {
			return false;
		}

		$rows[] = $out;

		return true;
	}

	/**
	 * Read a CSV file from the Media Library using the WP Filesystem API.
	 *
	 * Only attachments with a .csv extension that physically live inside the uploads directory are read,
	 * and the size is capped.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return string File contents, or '' when anything looks wrong.
	 */
	public static function read_attachment( int $attachment_id ): string {
		if ( $attachment_id <= 0 || 'attachment' !== get_post_type( $attachment_id ) ) {
			return '';
		}

		$parent = (int) wp_get_post_parent_id( $attachment_id );
		if ( $parent && get_the_ID() !== $parent && ! is_post_publicly_viewable( $parent ) && ! current_user_can( 'read_post', $parent ) ) {
			return '';
		}

		$path = get_attached_file( $attachment_id );
		if ( ! is_string( $path ) || '' === $path ) {
			return '';
		}

		if ( 'csv' !== strtolower( pathinfo( $path, PATHINFO_EXTENSION ) ) ) {
			return '';
		}

		$uploads = wp_upload_dir();
		$base    = realpath( $uploads['basedir'] );
		$real    = realpath( $path );

		if ( ! $base || ! $real ) {
			return '';
		}

		$base = trailingslashit( wp_normalize_path( $base ) );
		$norm = wp_normalize_path( $real );

		if ( 0 !== strpos( $norm, $base ) ) {
			return '';
		}

		global $wp_filesystem;

		if ( empty( $wp_filesystem ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
			WP_Filesystem();
		}

		if ( ! empty( $wp_filesystem ) ) {
			$size = $wp_filesystem->size( $real );
			if ( false !== $size && (int) $size > self::MAX_BYTES ) {
				return '';
			}
			$contents = $wp_filesystem->get_contents( $real );
			if ( is_string( $contents ) ) {
				return $contents;
			}
		}

		// Filesystem API unavailable (e.g. FTP credentials required): fall back to the public URL.
		$url = wp_get_attachment_url( $attachment_id );
		if ( ! $url ) {
			return '';
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'limit_response_size' => self::MAX_BYTES,
			)
		);

		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return '';
		}

		return (string) wp_remote_retrieve_body( $response );
	}

	/**
	 * Locale-tolerant number parser.
	 *
	 * @param string $raw  Cell text (HTML and currency symbols are ignored).
	 * @param string $mode auto | us (1,234.56) | id (1.234,56).
	 * @return array{value:float,decimals:int}|null Null when no number is found.
	 */
	public static function parse_number( string $raw, string $mode = 'auto' ): ?array {
		$s = trim( html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $s ) {
			return null;
		}

		$neg = false;
		if ( preg_match( '/^\((.*)\)$/u', $s, $m ) ) {
			$neg = true;
			$s   = $m[1];
		}
		if ( preg_match( '/^[^\d]*[-\x{2212}]/u', $s ) ) {
			$neg = true;
		}

		$s = (string) preg_replace( '/[^\d.,]/', '', $s );
		if ( '' === $s || ! preg_match( '/\d/', $s ) ) {
			return null;
		}
		$s = trim( $s, '.,' );

		$has_dot   = false !== strpos( $s, '.' );
		$has_comma = false !== strpos( $s, ',' );
		$decimal   = '';

		if ( 'us' === $mode ) {
			$decimal = '.';
		} elseif ( 'id' === $mode ) {
			$decimal = ',';
		} elseif ( $has_dot && $has_comma ) {
			$decimal = strrpos( $s, '.' ) > strrpos( $s, ',' ) ? '.' : ',';
		} elseif ( $has_dot || $has_comma ) {
			$sep   = $has_dot ? '.' : ',';
			$parts = explode( $sep, $s );
			if ( count( $parts ) > 2 ) {
				$decimal = ''; // 1.234.567 — separators are thousands.
			} else {
				$after_len = strlen( $parts[1] );
				$before    = $parts[0];
				// Exactly three digits after a single separator ("1.500") reads as thousands unless it starts with 0.
				if ( 3 === $after_len && strlen( $before ) >= 1 && strlen( $before ) <= 3 && '0' !== $before ) {
					$decimal = '';
				} else {
					$decimal = $sep;
				}
			}
		}

		$thousand = '.' === $decimal ? ',' : '.';
		// A forced locale ('us'/'id') with a value that has no decimal mark ("120", "48,500") is a plain integer.
		if ( '' === $decimal || false === strpos( $s, $decimal ) ) {
			$int  = str_replace( array( '.', ',' ), '', $s );
			$frac = '';
		} else {
			$pos  = strrpos( $s, $decimal );
			$int  = str_replace( array( '.', ',' ), '', substr( $s, 0, (int) $pos ) );
			$frac = str_replace( $thousand, '', substr( $s, (int) $pos + 1 ) );
			$frac = (string) preg_replace( '/\D/', '', $frac );
		}

		if ( '' === $int ) {
			$int = '0';
		}

		$value = (float) ( $int . ( '' !== $frac ? '.' . $frac : '' ) );
		if ( $neg ) {
			$value = -$value;
		}

		return array(
			'value'    => $value,
			'decimals' => min( 6, strlen( $frac ) ),
		);
	}

	/**
	 * Parse a date string (ISO, d/m/Y, "14 Maret 2026", "Mar 14, 2026"…) to a UTC timestamp for that calendar day.
	 *
	 * @param string $raw Cell text.
	 * @return int|null
	 */
	public static function parse_date( string $raw ): ?int {
		$s = trim( html_entity_decode( wp_strip_all_tags( $raw ), ENT_QUOTES, 'UTF-8' ) );
		if ( '' === $s || strlen( $s ) > 64 ) {
			return null;
		}

		// dd/mm/yyyy, dd-mm-yyyy and dd.mm.yyyy are day-first (Indonesian / European convention).
		if ( preg_match( '#^(\d{1,2})[/.\-](\d{1,2})[/.\-](\d{4})(?:\s+(\d{1,2}):(\d{2}))?#', $s, $m ) ) {
			if ( ! checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
				return null;
			}
			$h = isset( $m[4] ) ? (int) $m[4] : 0;
			$i = isset( $m[5] ) ? (int) $m[5] : 0;

			return gmmktime( $h, $i, 0, (int) $m[2], (int) $m[1], (int) $m[3] );
		}

		// Indonesian month names to English so strtotime understands them.
		$id = array(
			'januari'   => 'January',
			'februari'  => 'February',
			'maret'     => 'March',
			'april'     => 'April',
			'mei'       => 'May',
			'juni'      => 'June',
			'juli'      => 'July',
			'agustus'   => 'August',
			'september' => 'September',
			'oktober'   => 'October',
			'november'  => 'November',
			'desember'  => 'December',
			'agu'       => 'Aug',
			'agt'       => 'Aug',
			'okt'       => 'Oct',
			'des'       => 'Dec',
			'peb'       => 'Feb',
			'nop'       => 'Nov',
		);
		$s  = (string) preg_replace_callback(
			'/\b[a-z]+\b/iu',
			static function ( $match ) use ( $id ) {
				$key = strtolower( $match[0] );
				return $id[ $key ] ?? $match[0];
			},
			$s
		);

		$ts = strtotime( $s . ' UTC' );
		if ( false === $ts ) {
			return null;
		}

		return (int) $ts;
	}
}
