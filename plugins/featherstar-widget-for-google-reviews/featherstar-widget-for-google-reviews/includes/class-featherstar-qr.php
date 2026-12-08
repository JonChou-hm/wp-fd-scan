<?php
/**
 * A small QR code encoder for the Google review link (byte mode, error correction level M), with its own PNG writer,
 * so it needs no image extension: only zlib, which WordPress needs anyway. The version, block and alignment tables
 * are the QR specification's (ISO/IEC 18004), as in the MIT-licensed qrcode-generator by Kazuhiko Arase that the
 * Featherstar dashboard uses.
 */

defined( 'ABSPATH' ) || exit;

final class Featherstar_QR {

	/** Alignment pattern centres per version (1–40). */
	const ALIGN = array( array(), array( 6, 18 ), array( 6, 22 ), array( 6, 26 ), array( 6, 30 ), array( 6, 34 ), array( 6, 22, 38 ), array( 6, 24, 42 ), array( 6, 26, 46 ), array( 6, 28, 50 ), array( 6, 30, 54 ), array( 6, 32, 58 ), array( 6, 34, 62 ), array( 6, 26, 46, 66 ), array( 6, 26, 48, 70 ), array( 6, 26, 50, 74 ), array( 6, 30, 54, 78 ), array( 6, 30, 56, 82 ), array( 6, 30, 58, 86 ), array( 6, 34, 62, 90 ), array( 6, 28, 50, 72, 94 ), array( 6, 26, 50, 74, 98 ), array( 6, 30, 54, 78, 102 ), array( 6, 28, 54, 80, 106 ), array( 6, 32, 58, 84, 110 ), array( 6, 30, 58, 86, 114 ), array( 6, 34, 62, 90, 118 ), array( 6, 26, 50, 74, 98, 122 ), array( 6, 30, 54, 78, 102, 126 ), array( 6, 26, 52, 78, 104, 130 ), array( 6, 30, 56, 82, 108, 134 ), array( 6, 34, 60, 86, 112, 138 ), array( 6, 30, 58, 86, 114, 142 ), array( 6, 34, 62, 90, 118, 146 ), array( 6, 30, 54, 78, 102, 126, 150 ), array( 6, 24, 50, 76, 102, 128, 154 ), array( 6, 28, 54, 80, 106, 132, 158 ), array( 6, 32, 58, 84, 110, 136, 162 ), array( 6, 26, 54, 82, 110, 138, 166 ), array( 6, 30, 58, 86, 114, 142, 170 ) );

	/** Error correction blocks at level M per version: groups of (block count, codewords per block, data codewords). */
	const BLOCKS_M = array( array( 1, 26, 16 ), array( 1, 44, 28 ), array( 1, 70, 44 ), array( 2, 50, 32 ), array( 2, 67, 43 ), array( 4, 43, 27 ), array( 4, 49, 31 ), array( 2, 60, 38, 2, 61, 39 ), array( 3, 58, 36, 2, 59, 37 ), array( 4, 69, 43, 1, 70, 44 ), array( 1, 80, 50, 4, 81, 51 ), array( 6, 58, 36, 2, 59, 37 ), array( 8, 59, 37, 1, 60, 38 ), array( 4, 64, 40, 5, 65, 41 ), array( 5, 65, 41, 5, 66, 42 ), array( 7, 73, 45, 3, 74, 46 ), array( 10, 74, 46, 1, 75, 47 ), array( 9, 69, 43, 4, 70, 44 ), array( 3, 70, 44, 11, 71, 45 ), array( 3, 67, 41, 13, 68, 42 ), array( 17, 68, 42 ), array( 17, 74, 46 ), array( 4, 75, 47, 14, 76, 48 ), array( 6, 73, 45, 14, 74, 46 ), array( 8, 75, 47, 13, 76, 48 ), array( 19, 74, 46, 4, 75, 47 ), array( 22, 73, 45, 3, 74, 46 ), array( 3, 73, 45, 23, 74, 46 ), array( 21, 73, 45, 7, 74, 46 ), array( 19, 75, 47, 10, 76, 48 ), array( 2, 74, 46, 29, 75, 47 ), array( 10, 74, 46, 23, 75, 47 ), array( 14, 74, 46, 21, 75, 47 ), array( 14, 74, 46, 23, 75, 47 ), array( 12, 75, 47, 26, 76, 48 ), array( 6, 75, 47, 34, 76, 48 ), array( 29, 74, 46, 14, 75, 47 ), array( 13, 74, 46, 32, 75, 47 ), array( 40, 75, 47, 7, 76, 48 ), array( 18, 75, 47, 31, 76, 48 ) );

	/**
	 * The QR code as a PNG image (black on white, with the standard quiet zone), or '' if the text is too long.
	 *
	 * @param string $text  What the code holds, for example a URL.
	 * @param int    $scale Pixels per module.
	 */
	public static function png( $text, $scale = 8 ) {
		$m = self::matrix( $text );
		if ( ! $m ) {
			return '';
		}
		$n     = count( $m );
		$quiet = 4;
		$side  = ( $n + 2 * $quiet ) * $scale;
		$white = str_repeat( "\xFF", $side );
		$raw   = str_repeat( "\0" . $white, $quiet * $scale );
		foreach ( $m as $row ) {
			$line = str_repeat( "\xFF", $quiet * $scale );
			foreach ( $row as $dark ) {
				$line .= str_repeat( $dark ? "\x00" : "\xFF", $scale );
			}
			$line .= str_repeat( "\xFF", $quiet * $scale );
			$raw  .= str_repeat( "\0" . $line, $scale ); // Each scanline starts with filter type 0.
		}
		$raw .= str_repeat( "\0" . $white, $quiet * $scale );
		return "\x89PNG\r\n\x1a\n"
			. self::chunk( 'IHDR', pack( 'NNCCCCC', $side, $side, 8, 0, 0, 0, 0 ) ) // 8-bit greyscale.
			. self::chunk( 'IDAT', gzcompress( $raw, 9 ) )
			. self::chunk( 'IEND', '' );
	}

	private static function chunk( $type, $data ) {
		return pack( 'N', strlen( $data ) ) . $type . $data . pack( 'N', crc32( $type . $data ) );
	}

	/**
	 * The QR code as rows of modules (true = dark), or null if the text does not fit in version 40.
	 *
	 * @param string $text What the code holds.
	 * @return bool[][]|null
	 */
	public static function matrix( $text ) {
		$data    = (string) $text;
		$len     = strlen( $data );
		$version = 0;
		for ( $v = 1; $v <= 40; $v++ ) {
			// 4 mode bits, the length (8 bits up to version 9, 16 after), 8 bits per byte.
			if ( 4 + ( $v < 10 ? 8 : 16 ) + 8 * $len <= 8 * self::data_capacity( $v ) ) {
				$version = $v;
				break;
			}
		}
		if ( ! $version || 0 === $len ) {
			return null;
		}
		$codewords = self::codewords( $data, $version );

		// Function patterns, then the data in each of the eight masks; the mask with the lowest penalty wins.
		list( $base, $reserved ) = self::function_patterns( $version );
		$best                    = null;
		$best_score              = PHP_INT_MAX;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$m = $base;
			self::place_data( $m, $reserved, $codewords, $mask );
			self::place_format( $m, $mask );
			$score = self::penalty( $m );
			if ( $score < $best_score ) {
				$best       = $m;
				$best_score = $score;
			}
		}
		return $best;
	}

	/** Each block as (codewords, data codewords). */
	private static function blocks( $version ) {
		$t   = self::BLOCKS_M[ $version - 1 ];
		$out = array();
		for ( $i = 0, $c = count( $t ); $i < $c; $i += 3 ) {
			for ( $n = 0; $n < $t[ $i ]; $n++ ) {
				$out[] = array( $t[ $i + 1 ], $t[ $i + 2 ] );
			}
		}
		return $out;
	}

	private static function data_capacity( $version ) {
		$sum = 0;
		foreach ( self::blocks( $version ) as $b ) {
			$sum += $b[1];
		}
		return $sum;
	}

	/** Data and error correction codewords, interleaved as the code stores them. */
	private static function codewords( $data, $version ) {
		$bits = array();
		self::put( $bits, 4, 4 ); // Byte mode.
		self::put( $bits, strlen( $data ), $version < 10 ? 8 : 16 );
		for ( $i = 0, $len = strlen( $data ); $i < $len; $i++ ) {
			self::put( $bits, ord( $data[ $i ] ), 8 );
		}
		$capacity = self::data_capacity( $version );
		for ( $i = 0; $i < 4 && count( $bits ) < 8 * $capacity; $i++ ) {
			$bits[] = 0; // Terminator.
		}
		while ( count( $bits ) % 8 ) {
			$bits[] = 0;
		}
		$bytes = array();
		for ( $i = 0, $c = count( $bits ); $i < $c; $i += 8 ) {
			$byte = 0;
			for ( $j = 0; $j < 8; $j++ ) {
				$byte = ( $byte << 1 ) | $bits[ $i + $j ];
			}
			$bytes[] = $byte;
		}
		for ( $pad = 0xEC; count( $bytes ) < $capacity; $pad ^= 0xEC ^ 0x11 ) {
			$bytes[] = $pad;
		}

		$data_blocks = array();
		$ecc_blocks  = array();
		$offset      = 0;
		foreach ( self::blocks( $version ) as $b ) {
			$d             = array_slice( $bytes, $offset, $b[1] );
			$offset       += $b[1];
			$data_blocks[] = $d;
			$ecc_blocks[]  = self::reed_solomon( $d, $b[0] - $b[1] );
		}
		$out   = array();
		$max_d = max( array_map( 'count', $data_blocks ) );
		for ( $i = 0; $i < $max_d; $i++ ) {
			foreach ( $data_blocks as $d ) {
				if ( $i < count( $d ) ) {
					$out[] = $d[ $i ];
				}
			}
		}
		for ( $i = 0, $e = count( $ecc_blocks[0] ); $i < $e; $i++ ) {
			foreach ( $ecc_blocks as $ecc ) {
				$out[] = $ecc[ $i ];
			}
		}
		return $out;
	}

	private static function put( &$bits, $value, $length ) {
		for ( $i = $length - 1; $i >= 0; $i-- ) {
			$bits[] = ( $value >> $i ) & 1;
		}
	}

	/** Exponent and logarithm tables of GF(256) with the QR polynomial x^8 + x^4 + x^3 + x^2 + 1. */
	private static function gf() {
		static $tables = null;
		if ( null === $tables ) {
			$exp = array_fill( 0, 512, 0 );
			$log = array_fill( 0, 256, 0 );
			$x   = 1;
			for ( $i = 0; $i < 255; $i++ ) {
				$exp[ $i ] = $x;
				$log[ $x ] = $i;
				$x       <<= 1;
				if ( $x & 0x100 ) {
					$x ^= 0x11D;
				}
			}
			for ( $i = 255; $i < 512; $i++ ) {
				$exp[ $i ] = $exp[ $i - 255 ];
			}
			$tables = array( $exp, $log );
		}
		return $tables;
	}

	/** The error correction codewords of one block: the remainder of data · x^n divided by the generator polynomial. */
	private static function reed_solomon( $data, $n ) {
		list( $exp, $log ) = self::gf();
		$gen               = array( 1 ); // Highest power first.
		for ( $i = 0; $i < $n; $i++ ) {
			$next = array_fill( 0, count( $gen ) + 1, 0 );
			foreach ( $gen as $j => $c ) {
				$next[ $j ] ^= $c;
				if ( $c ) {
					$next[ $j + 1 ] ^= $exp[ $log[ $c ] + $i ];
				}
			}
			$gen = $next;
		}
		$res = array_merge( $data, array_fill( 0, $n, 0 ) );
		for ( $i = 0, $c = count( $data ); $i < $c; $i++ ) {
			$coef = $res[ $i ];
			if ( 0 === $coef ) {
				continue;
			}
			foreach ( $gen as $j => $g ) {
				if ( $g ) {
					$res[ $i + $j ] ^= $exp[ $log[ $g ] + $log[ $coef ] ];
				}
			}
		}
		return array_slice( $res, count( $data ) );
	}

	/**
	 * Finder, separator, alignment and timing patterns, the dark module, version information, and the format areas
	 * kept free for later.
	 *
	 * @return array The matrix (null = data module) and a map of the modules data may not use.
	 */
	private static function function_patterns( $version ) {
		$size = 4 * $version + 17;
		$m    = array_fill( 0, $size, array_fill( 0, $size, null ) );
		foreach ( array( array( 0, 0 ), array( $size - 7, 0 ), array( 0, $size - 7 ) ) as $p ) {
			for ( $r = -1; $r <= 7; $r++ ) {
				for ( $c = -1; $c <= 7; $c++ ) {
					$row = $p[0] + $r;
					$col = $p[1] + $c;
					if ( $row < 0 || $row >= $size || $col < 0 || $col >= $size ) {
						continue;
					}
					$m[ $row ][ $col ] = ( $r >= 0 && $r <= 6 && ( 0 === $c || 6 === $c ) )
						|| ( $c >= 0 && $c <= 6 && ( 0 === $r || 6 === $r ) )
						|| ( $r >= 2 && $r <= 4 && $c >= 2 && $c <= 4 );
				}
			}
		}
		$centres = self::ALIGN[ $version - 1 ];
		foreach ( $centres as $row ) {
			foreach ( $centres as $col ) {
				if ( null !== $m[ $row ][ $col ] ) {
					continue; // Overlaps a finder pattern.
				}
				for ( $r = -2; $r <= 2; $r++ ) {
					for ( $c = -2; $c <= 2; $c++ ) {
						$m[ $row + $r ][ $col + $c ] = 2 === abs( $r ) || 2 === abs( $c ) || ( 0 === $r && 0 === $c );
					}
				}
			}
		}
		for ( $i = 8; $i < $size - 8; $i++ ) {
			if ( null === $m[6][ $i ] ) {
				$m[6][ $i ] = 0 === $i % 2;
			}
			if ( null === $m[ $i ][6] ) {
				$m[ $i ][6] = 0 === $i % 2;
			}
		}
		// Format information areas (filled in per mask) and the dark module.
		for ( $i = 0; $i < 9; $i++ ) {
			if ( null === $m[8][ $i ] ) {
				$m[8][ $i ] = false;
			}
			if ( null === $m[ $i ][8] ) {
				$m[ $i ][8] = false;
			}
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$m[8][ $size - 1 - $i ] = false;
			$m[ $size - 1 - $i ][8] = false;
		}
		$m[ $size - 8 ][8] = true;
		if ( $version >= 7 ) {
			$bits = self::bch( $version, 0x1F25, 12 );
			for ( $i = 0; $i < 18; $i++ ) {
				$dark                                         = 1 === ( ( $bits >> $i ) & 1 );
				$m[ intdiv( $i, 3 ) ][ $i % 3 + $size - 11 ] = $dark;
				$m[ $i % 3 + $size - 11 ][ intdiv( $i, 3 ) ] = $dark;
			}
		}
		$reserved = array();
		foreach ( $m as $r => $row ) {
			foreach ( $row as $c => $v ) {
				if ( null !== $v ) {
					$reserved[ $r ][ $c ] = true;
				}
			}
		}
		return array( $m, $reserved );
	}

	/** The value followed by its BCH remainder: the value · x^bits divided by the generator polynomial. */
	private static function bch( $value, $poly, $bits ) {
		$degree = self::degree( $poly );
		$rem    = $value << $bits;
		while ( self::degree( $rem ) >= $degree ) {
			$rem ^= $poly << ( self::degree( $rem ) - $degree );
		}
		return ( $value << $bits ) | $rem;
	}

	/** The position of the highest set bit; -1 for 0. */
	private static function degree( $x ) {
		$d = -1;
		while ( $x > 0 ) {
			$d++;
			$x >>= 1;
		}
		return $d;
	}

	private static function mask_bit( $mask, $r, $c ) {
		switch ( $mask ) {
			case 0:
				return 0 === ( $r + $c ) % 2;
			case 1:
				return 0 === $r % 2;
			case 2:
				return 0 === $c % 3;
			case 3:
				return 0 === ( $r + $c ) % 3;
			case 4:
				return 0 === ( intdiv( $r, 2 ) + intdiv( $c, 3 ) ) % 2;
			case 5:
				return 0 === ( $r * $c ) % 2 + ( $r * $c ) % 3;
			case 6:
				return 0 === ( ( $r * $c ) % 2 + ( $r * $c ) % 3 ) % 2;
			default:
				return 0 === ( ( $r * $c ) % 3 + ( $r + $c ) % 2 ) % 2;
		}
	}

	/** Data bits in the two-column zigzag from the bottom right, skipping the vertical timing pattern. */
	private static function place_data( &$m, $reserved, $codewords, $mask ) {
		$size  = count( $m );
		$total = count( $codewords );
		$bit   = 0;
		$up    = true;
		for ( $col = $size - 1; $col > 0; $col -= 2 ) {
			if ( 6 === $col ) {
				$col--;
			}
			for ( $k = 0; $k < $size; $k++ ) {
				$row = $up ? $size - 1 - $k : $k;
				for ( $c = 0; $c < 2; $c++ ) {
					$cc = $col - $c;
					if ( isset( $reserved[ $row ][ $cc ] ) ) {
						continue;
					}
					$byte = intdiv( $bit, 8 );
					$dark = $byte < $total && 1 === ( ( $codewords[ $byte ] >> ( 7 - $bit % 8 ) ) & 1 );
					if ( self::mask_bit( $mask, $row, $cc ) ) {
						$dark = ! $dark;
					}
					$m[ $row ][ $cc ] = $dark;
					$bit++;
				}
			}
			$up = ! $up;
		}
	}

	/** Level M (bits 00) and the mask, BCH-protected and XOR-masked, in both copies. */
	private static function place_format( &$m, $mask ) {
		$size = count( $m );
		$bits = self::bch( $mask, 0x537, 10 ) ^ 0x5412;
		for ( $i = 0; $i < 15; $i++ ) {
			$dark = 1 === ( ( $bits >> $i ) & 1 );
			// Vertical copy: column 8, top left and bottom left.
			if ( $i < 6 ) {
				$m[ $i ][8] = $dark;
			} elseif ( $i < 8 ) {
				$m[ $i + 1 ][8] = $dark;
			} else {
				$m[ $size - 15 + $i ][8] = $dark;
			}
			// Horizontal copy: row 8, top right and top left.
			if ( $i < 8 ) {
				$m[8][ $size - $i - 1 ] = $dark;
			} elseif ( $i < 9 ) {
				$m[8][ 15 - $i ] = $dark;
			} else {
				$m[8][ 14 - $i ] = $dark;
			}
		}
		$m[ $size - 8 ][8] = true;
	}

	/** The specification's four penalty rules: runs, 2×2 blocks, finder-like patterns, dark balance. */
	private static function penalty( $m ) {
		$size  = count( $m );
		$score = 0;
		$dark  = 0;
		for ( $pass = 0; $pass < 2; $pass++ ) {
			for ( $i = 0; $i < $size; $i++ ) {
				$run  = 1;
				$line = array();
				for ( $j = 0; $j < $size; $j++ ) {
					$line[] = $pass ? $m[ $j ][ $i ] : $m[ $i ][ $j ];
				}
				for ( $j = 1; $j < $size; $j++ ) {
					if ( $line[ $j ] === $line[ $j - 1 ] ) {
						$run++;
					} else {
						if ( $run >= 5 ) {
							$score += $run - 2;
						}
						$run = 1;
					}
				}
				if ( $run >= 5 ) {
					$score += $run - 2;
				}
				$s = '';
				foreach ( $line as $v ) {
					$s .= $v ? '1' : '0';
				}
				$score += 40 * ( substr_count( $s, '10111010000' ) + substr_count( $s, '00001011101' ) );
			}
		}
		for ( $r = 0; $r < $size; $r++ ) {
			for ( $c = 0; $c < $size; $c++ ) {
				if ( $m[ $r ][ $c ] ) {
					$dark++;
				}
				if ( $r < $size - 1 && $c < $size - 1 ) {
					$v = $m[ $r ][ $c ];
					if ( $v === $m[ $r + 1 ][ $c ] && $v === $m[ $r ][ $c + 1 ] && $v === $m[ $r + 1 ][ $c + 1 ] ) {
						$score += 3;
					}
				}
			}
		}
		$score += 10 * intdiv( abs( 20 * $dark - 10 * $size * $size ), $size * $size );
		return $score;
	}
}
