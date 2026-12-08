<?php
/**
 * QR code (ISO/IEC 18004) for short ASCII texts, such as the sale data of Н-18
 * приложение № 18а: byte mode, error correction level M, versions 1–10, the
 * mask with the lowest penalty. Returns the module matrix; drawing is left to
 * the caller (PDF rectangles, SVG).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Pdf;

final class QrCode {

	/** Per version (level M): [ECC codewords per block, [data codewords of each block]]. */
	private const BLOCKS = array(
		1  => array( 10, array( 16 ) ),
		2  => array( 16, array( 28 ) ),
		3  => array( 26, array( 44 ) ),
		4  => array( 18, array( 32, 32 ) ),
		5  => array( 24, array( 43, 43 ) ),
		6  => array( 16, array( 27, 27, 27, 27 ) ),
		7  => array( 18, array( 31, 31, 31, 31 ) ),
		8  => array( 22, array( 38, 38, 39, 39 ) ),
		9  => array( 22, array( 36, 36, 36, 37, 37 ) ),
		10 => array( 26, array( 43, 43, 43, 43, 44 ) ),
	);

	private const ALIGNMENT = array(
		1  => array(),
		2  => array( 6, 18 ),
		3  => array( 6, 22 ),
		4  => array( 6, 26 ),
		5  => array( 6, 30 ),
		6  => array( 6, 34 ),
		7  => array( 6, 22, 38 ),
		8  => array( 6, 24, 42 ),
		9  => array( 6, 26, 46 ),
		10 => array( 6, 28, 50 ),
	);

	/** @var array<int,array<int,bool>> */
	private array $modules = array();
	/** @var array<int,array<int,bool>> modules that are not data (patterns, format, version) */
	private array $reserved = array();
	private int $size = 0;

	/**
	 * @return array<int,array<int,bool>> rows of modules, true = dark (no quiet zone)
	 * @throws \InvalidArgumentException when the text does not fit version 10
	 */
	public static function matrix( string $text ): array {
		return ( new self() )->encode( $text );
	}

	/** SVG of the code with a quiet zone of 4 modules. */
	public static function svg( string $text, int $pixels = 120 ): string {
		$matrix = self::matrix( $text );
		$count  = count( $matrix ) + 8;
		$path   = '';
		foreach ( $matrix as $y => $row ) {
			foreach ( $row as $x => $dark ) {
				if ( $dark ) {
					$path .= 'M' . ( $x + 4 ) . ' ' . ( $y + 4 ) . 'h1v1h-1z';
				}
			}
		}
		return '<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 ' . $count . ' ' . $count . '" width="' . $pixels . '" height="' . $pixels . '" shape-rendering="crispEdges" role="img"><rect width="100%" height="100%" fill="#fff"/><path d="' . $path . '" fill="#000"/></svg>';
	}

	private function encode( string $text ): array {
		$bytes   = array_values( unpack( 'C*', $text ) ?: array() );
		$version = 0;
		foreach ( self::BLOCKS as $v => [ $ecc, $blocks ] ) {
			$capacity = array_sum( $blocks );
			$needed   = (int) ceil( ( 4 + ( $v < 10 ? 8 : 16 ) + 8 * count( $bytes ) ) / 8 );
			if ( $needed <= $capacity ) {
				$version = $v;
				break;
			}
		}
		if ( ! $version ) {
			throw new \InvalidArgumentException( 'The text is too long for the QR code.' );
		}
		[ $ecc, $blocks ] = self::BLOCKS[ $version ];
		$capacity         = array_sum( $blocks );

		// Bit stream: mode 0100 (byte), count, data, terminator, padding.
		$bits = '0100' . str_pad( decbin( count( $bytes ) ), $version < 10 ? 8 : 16, '0', STR_PAD_LEFT );
		foreach ( $bytes as $byte ) {
			$bits .= str_pad( decbin( $byte ), 8, '0', STR_PAD_LEFT );
		}
		$bits .= str_repeat( '0', min( 4, $capacity * 8 - strlen( $bits ) ) );
		$bits .= str_repeat( '0', ( 8 - strlen( $bits ) % 8 ) % 8 );
		$data  = array_map( 'bindec', str_split( $bits, 8 ) );
		for ( $pad = 0, $have = count( $data ); $have < $capacity; $pad++, $have++ ) {
			$data[] = 0 === $pad % 2 ? 0xEC : 0x11;
		}

		// Blocks with their error correction, interleaved.
		$data_blocks = array();
		$ecc_blocks  = array();
		$offset      = 0;
		foreach ( $blocks as $length ) {
			$block         = array_slice( $data, $offset, $length );
			$offset       += $length;
			$data_blocks[] = $block;
			$ecc_blocks[]  = self::reed_solomon( $block, $ecc );
		}
		$codewords = array();
		for ( $i = 0; $i < max( $blocks ); $i++ ) {
			foreach ( $data_blocks as $block ) {
				if ( isset( $block[ $i ] ) ) {
					$codewords[] = $block[ $i ];
				}
			}
		}
		for ( $i = 0; $i < $ecc; $i++ ) {
			foreach ( $ecc_blocks as $block ) {
				$codewords[] = $block[ $i ];
			}
		}
		$stream = '';
		foreach ( $codewords as $codeword ) {
			$stream .= str_pad( decbin( $codeword ), 8, '0', STR_PAD_LEFT );
		}
		$stream .= str_repeat( '0', $version >= 2 && $version <= 6 ? 7 : 0 );

		$this->size = 17 + 4 * $version;
		$best       = null;
		$best_score = PHP_INT_MAX;
		for ( $mask = 0; $mask < 8; $mask++ ) {
			$this->modules  = array_fill( 0, $this->size, array_fill( 0, $this->size, false ) );
			$this->reserved = array_fill( 0, $this->size, array_fill( 0, $this->size, false ) );
			$this->patterns( $version );
			$this->place( $stream, $mask );
			$this->format( $mask );
			if ( $version >= 7 ) {
				$this->version_info( $version );
			}
			$score = $this->penalty();
			if ( $score < $best_score ) {
				$best_score = $score;
				$best       = $this->modules;
			}
		}
		return $best;
	}

	private function set( int $x, int $y, bool $dark, bool $reserve = true ): void {
		$this->modules[ $y ][ $x ] = $dark;
		if ( $reserve ) {
			$this->reserved[ $y ][ $x ] = true;
		}
	}

	private function patterns( int $version ): void {
		foreach ( array( array( 0, 0 ), array( $this->size - 7, 0 ), array( 0, $this->size - 7 ) ) as [ $px, $py ] ) {
			for ( $dy = -1; $dy <= 7; $dy++ ) {
				for ( $dx = -1; $dx <= 7; $dx++ ) {
					$x = $px + $dx;
					$y = $py + $dy;
					if ( $x < 0 || $y < 0 || $x >= $this->size || $y >= $this->size ) {
						continue;
					}
					$ring = max( abs( $dx - 3 ), abs( $dy - 3 ) );
					$this->set( $x, $y, 4 !== $ring && 2 !== $ring );
				}
			}
		}
		for ( $i = 8; $i < $this->size - 8; $i++ ) {
			$this->set( $i, 6, 0 === $i % 2 );
			$this->set( 6, $i, 0 === $i % 2 );
		}
		$centers = self::ALIGNMENT[ $version ];
		$last    = count( $centers ) - 1;
		foreach ( $centers as $j => $cy ) {
			foreach ( $centers as $i => $cx ) {
				if ( ( 0 === $i && 0 === $j ) || ( 0 === $i && $last === $j ) || ( $last === $i && 0 === $j ) ) {
					continue; // the corners with finder patterns
				}
				for ( $dy = -2; $dy <= 2; $dy++ ) {
					for ( $dx = -2; $dx <= 2; $dx++ ) {
						$this->set( $cx + $dx, $cy + $dy, 1 !== max( abs( $dx ), abs( $dy ) ) ); // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- it is Yoda; the sniff misreads the arithmetic inside the call.
					}
				}
			}
		}
		// Format areas and the dark module.
		for ( $i = 0; $i < 9; $i++ ) {
			$this->reserved[8][ $i ] = true;
			$this->reserved[ $i ][8] = true;
		}
		for ( $i = 0; $i < 8; $i++ ) {
			$this->reserved[8][ $this->size - 1 - $i ] = true;
			$this->reserved[ $this->size - 1 - $i ][8] = true;
		}
		$this->set( 8, $this->size - 8, true );
		if ( $version >= 7 ) {
			for ( $i = 0; $i < 6; $i++ ) {
				for ( $j = 0; $j < 3; $j++ ) {
					$this->reserved[ $i ][ $this->size - 11 + $j ] = true;
					$this->reserved[ $this->size - 11 + $j ][ $i ] = true;
				}
			}
		}
	}

	private function place( string $stream, int $mask ): void {
		$bit = 0;
		$up  = true;
		for ( $right = $this->size - 1; $right >= 1; $right -= 2 ) {
			if ( 6 === $right ) {
				$right = 5; // skip the vertical timing pattern
			}
			for ( $i = 0; $i < $this->size; $i++ ) {
				$y = $up ? $this->size - 1 - $i : $i;
				foreach ( array( $right, $right - 1 ) as $x ) {
					if ( $this->reserved[ $y ][ $x ] ) {
						continue;
					}
					$dark = isset( $stream[ $bit ] ) && '1' === $stream[ $bit ];
					++$bit;
					if ( self::masked( $mask, $x, $y ) ) {
						$dark = ! $dark;
					}
					$this->modules[ $y ][ $x ] = $dark;
				}
			}
			$up = ! $up;
		}
	}

	private static function masked( int $mask, int $x, int $y ): bool {
		return match ( $mask ) {
			0 => 0 === ( $y + $x ) % 2,
			1 => 0 === $y % 2,
			2 => 0 === $x % 3,
			3 => 0 === ( $y + $x ) % 3, // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- it is Yoda; the sniff misreads the arithmetic.
			4 => 0 === ( intdiv( $y, 2 ) + intdiv( $x, 3 ) ) % 2,
			5 => 0 === ( $y * $x ) % 2 + ( $y * $x ) % 3,
			6 => 0 === ( ( $y * $x ) % 2 + ( $y * $x ) % 3 ) % 2,
			default => 0 === ( ( $y + $x ) % 2 + ( $y * $x ) % 3 ) % 2,
		};
	}

	/** Format information: level M (00) and the mask, BCH(15,5), XOR 101010000010010. */
	private function format( int $mask ): void {
		$data = ( 0 << 3 ) | $mask;
		$bits = $data << 10;
		for ( $i = 14; $i >= 10; $i-- ) {
			if ( $bits & ( 1 << $i ) ) {
				$bits ^= 0x537 << ( $i - 10 );
			}
		}
		$format = ( ( $data << 10 ) | $bits ) ^ 0x5412;
		for ( $i = 0; $i < 15; $i++ ) {
			$dark = (bool) ( ( $format >> $i ) & 1 );
			// Around the top-left finder pattern.
			if ( $i < 6 ) {
				$this->modules[ $i ][8] = $dark;
			} elseif ( $i < 8 ) {
				$this->modules[ $i + 1 ][8] = $dark;
			} elseif ( 8 === $i ) {
				$this->modules[8][7] = $dark;
			} else {
				$this->modules[8][ 14 - $i ] = $dark;
			}
			// Split between the other two finder patterns.
			if ( $i < 8 ) {
				$this->modules[8][ $this->size - 1 - $i ] = $dark;
			} else {
				$this->modules[ $this->size - 15 + $i ][8] = $dark;
			}
		}
		$this->modules[ $this->size - 8 ][8] = true;
	}

	/** Version information for versions 7 and up, BCH(18,6). */
	private function version_info( int $version ): void {
		$bits = $version << 12;
		for ( $i = 17; $i >= 12; $i-- ) {
			if ( $bits & ( 1 << $i ) ) {
				$bits ^= 0x1F25 << ( $i - 12 );
			}
		}
		$info = ( $version << 12 ) | $bits;
		for ( $i = 0; $i < 18; $i++ ) {
			$dark = (bool) ( ( $info >> $i ) & 1 );
			$a    = intdiv( $i, 3 );
			$b    = $i % 3 + $this->size - 11;
			$this->modules[ $a ][ $b ] = $dark;
			$this->modules[ $b ][ $a ] = $dark;
		}
	}

	private function penalty(): int {
		$n     = $this->size;
		$score = 0;
		$rows  = $this->modules;
		$cols  = array();
		for ( $x = 0; $x < $n; $x++ ) {
			$cols[] = array_column( $rows, $x );
		}
		foreach ( array_merge( $rows, $cols ) as $line ) {
			$run  = 1;
			$text = '';
			for ( $i = 0; $i < $n; $i++ ) {
				$text .= $line[ $i ] ? '1' : '0';
				if ( $i > 0 && $line[ $i ] === $line[ $i - 1 ] ) {
					++$run;
				} else {
					$score += $run >= 5 ? $run - 2 : 0;
					$run    = 1;
				}
			}
			$score += $run >= 5 ? $run - 2 : 0;
			$score += 40 * ( substr_count( $text, '10111010000' ) + substr_count( $text, '00001011101' ) );
		}
		$dark = 0;
		for ( $y = 0; $y < $n; $y++ ) {
			for ( $x = 0; $x < $n; $x++ ) {
				$dark += $rows[ $y ][ $x ] ? 1 : 0;
				if ( $y < $n - 1 && $x < $n - 1 && $rows[ $y ][ $x ] === $rows[ $y ][ $x + 1 ] && $rows[ $y ][ $x ] === $rows[ $y + 1 ][ $x ] && $rows[ $y ][ $x ] === $rows[ $y + 1 ][ $x + 1 ] ) {
					$score += 3;
				}
			}
		}
		$score += 10 * intdiv( abs( intdiv( $dark * 100, $n * $n ) - 50 ), 5 );
		return $score;
	}

	/** @return int[] error correction codewords */
	private static function reed_solomon( array $data, int $degree ): array {
		static $exp = array();
		static $log = array();
		if ( ! $exp ) {
			$x = 1;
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
		}
		$multiply = static fn( int $a, int $b ): int => 0 === $a || 0 === $b ? 0 : $exp[ $log[ $a ] + $log[ $b ] ];
		// Generator polynomial (x - α^0)(x - α^1)…
		$generator = array( 1 );
		for ( $i = 0; $i < $degree; $i++ ) {
			$next = array_fill( 0, count( $generator ) + 1, 0 );
			foreach ( $generator as $j => $coefficient ) {
				$next[ $j ]     ^= $coefficient;
				$next[ $j + 1 ] ^= $multiply( $coefficient, $exp[ $i ] );
			}
			$generator = $next;
		}
		$remainder = array_merge( $data, array_fill( 0, $degree, 0 ) );
		$length    = count( $data );
		for ( $i = 0; $i < $length; $i++ ) {
			$factor = $remainder[ $i ];
			if ( 0 === $factor ) {
				continue;
			}
			foreach ( $generator as $j => $coefficient ) {
				$remainder[ $i + $j ] ^= $multiply( $coefficient, $factor );
			}
		}
		return array_slice( $remainder, $length );
	}
}
