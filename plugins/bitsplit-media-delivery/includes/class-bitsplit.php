<?php
/**
 * Pure-PHP port of the bitsplit algorithm (https://github.com/frolpaxa/bitsplit).
 *
 * A file is treated as one large integer. The top 128 bits are sliced off to
 * become the text key, the remainder is stored as a binary block. The key is
 * masked with a 128-bit SHA-256 hash of the block so that identical data still
 * produces a unique key. Recovery is a single shift-and-OR.
 *
 * This is a faithful, byte-for-byte compatible reimplementation of
 * bitsplit/core.py - blocks and keys produced here decode with the Python
 * module and vice versa. Requires the GMP extension for big-integer math.
 *
 * @package BitSplit_WP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.WP.AlternativeFunctions -- The codec requires native seekable streams for bounded-memory Range reconstruction.

class BitSplit {

	const KEY_BITS     = 128;
	const HEAD_LEN     = 17;   // bytes needed to extract the 128-bit key (16 + 1 for alignment)
	const HASH_SAMPLE  = 4096; // bytes hashed for key masking

	/**
	 * Whether the runtime can run bitsplit (needs the GMP extension).
	 */
	public static function is_supported() {
		return function_exists( 'gmp_init' );
	}

	// -----------------------------------------------------------------
	// Public API
	// -----------------------------------------------------------------

	/**
	 * Encode raw bytes into a binary block and a key string.
	 *
	 * @param string $data Raw file content.
	 * @return array{block:string, key:string}
	 */
	public static function encode( $data ) {
		$size = strlen( $data );

		if ( $size <= 16 ) {
			list( $block, $raw_key ) = self::encode_small( $data, $size );
		} elseif ( self::first_nz( $data, $size ) + self::HEAD_LEN > $size ) {
			list( $block, $raw_key ) = self::encode_bigint( $data, $size );
		} else {
			list( $block, $raw_key ) = self::encode_main( $data, $size );
		}

		$key = self::mask_key( $raw_key, $block );
		return array(
			'block' => $block,
			'key'   => $key,
		);
	}

	/**
	 * Decode a binary block using the key string.
	 *
	 * @param string $block Binary block.
	 * @param string $key   Key string "data:count:size".
	 * @return string Restored file content.
	 * @throws Exception On malformed key.
	 */
	public static function decode( $block, $key ) {
		list( $key_data, $count, $size ) = self::parse_key( $key, $block );

		if ( $size <= 16 || 0 === $count ) {
			return self::decode_small( $key_data, $count, $size, $block );
		}

		$total_bits  = $count + self::KEY_BITS;
		$total_bytes = intdiv( $total_bits + 7, 8 );
		$nz          = $size - $total_bytes;
		$fb          = $total_bits - ( $total_bytes - 1 ) * 8;

		if ( $fb < 1 || $fb > 8 || $nz + self::HEAD_LEN > $size ) {
			return self::decode_bigint( $key_data, $count, $size, $block );
		}

		$expected_block = $total_bytes - 16;
		$actual_block   = strlen( $block );
		$missing        = $expected_block - $actual_block;

		$two_fb = gmp_pow( 2, $fb );

		if ( $missing > 0 ) {
			// Old format: leading zero bytes were stripped.
			$head_int  = gmp_mul( $key_data, $two_fb );
			$head_bytes = self::gmp_to_bytes( $head_int, self::HEAD_LEN );
			$fill       = $missing > 1 ? str_repeat( "\x00", $missing - 1 ) : '';
			return str_repeat( "\x00", $nz ) . $head_bytes . $fill . $block;
		}

		$remainder  = ord( $block[0] );
		$head_int   = gmp_add( gmp_mul( $key_data, $two_fb ), $remainder );
		$head_bytes = self::gmp_to_bytes( $head_int, self::HEAD_LEN );
		return str_repeat( "\x00", $nz ) . $head_bytes . substr( $block, 1 );
	}

	// -----------------------------------------------------------------
	// Streaming (main path only) — keeps memory flat for large files
	// -----------------------------------------------------------------

	/**
	 * Read just the head of a file for the main encode path.
	 *
	 * @return array|false ['nz','fb','head_int','remainder','blocklen','size'] or
	 *                     false when the file needs the in-memory small/bigint path.
	 */
	private static function main_head( $path ) {
		$size = @filesize( $path );
		if ( false === $size || $size <= 16 ) {
			return false;
		}
		$fh = @fopen( $path, 'rb' );
		if ( ! $fh ) {
			return false;
		}
		$nz = 0;
		while ( $nz < $size ) {
			if ( "\x00" !== fread( $fh, 1 ) ) {
				break;
			}
			$nz++;
		}
		if ( $nz + self::HEAD_LEN > $size ) {
			fclose( $fh );
			return false; // sparse — caller falls back to in-memory encode().
		}
		fseek( $fh, $nz );
		$head = fread( $fh, self::HEAD_LEN );
		fclose( $fh );
		$fb       = self::byte_bit_length( ord( $head[0] ) );
		$head_int = self::bytes_to_gmp( $head );
		return array(
			'nz'        => $nz,
			'fb'        => $fb,
			'head_int'  => $head_int,
			'remainder' => gmp_intval( gmp_mod( $head_int, gmp_pow( 2, $fb ) ) ),
			'blocklen'  => 1 + ( $size - $nz - self::HEAD_LEN ),
			'size'      => $size,
		);
	}

	/** Length of the block for a source file, or false if not the main path. */
	public static function encode_block_length( $path ) {
		$h = self::main_head( $path );
		return $h ? $h['blocklen'] : false;
	}

	/** Stream the block for a source file to $out. Returns true, or false to fall back. */
	public static function stream_block_file( $path, $out ) {
		$h = self::main_head( $path );
		if ( ! $h ) {
			return false;
		}
		fwrite( $out, chr( $h['remainder'] ) );
		$fh = fopen( $path, 'rb' );
		fseek( $fh, $h['nz'] + self::HEAD_LEN );
		stream_copy_to_stream( $fh, $out );
		fclose( $fh );
		return true;
	}

	/**
	 * Stream a byte range [$start,$end] of the block for a source file (move mode).
	 * block[0] is the remainder; block[b>=1] maps to raw byte nz+16+b.
	 */
	public static function stream_block_range( $path, $start, $end, $out ) {
		$h = self::main_head( $path );
		if ( ! $h ) {
			return false;
		}
		$pos = $start;
		if ( 0 === $pos ) {
			fwrite( $out, chr( $h['remainder'] ) );
			$pos = 1;
		}
		if ( $pos > $end ) {
			return true;
		}
		$raw_start = $h['nz'] + self::HEAD_LEN + ( $pos - 1 ); // = nz + 16 + pos.
		$fh        = fopen( $path, 'rb' );
		fseek( $fh, $raw_start );
		stream_copy_to_stream( $fh, $out, $end - $pos + 1 );
		fclose( $fh );
		return true;
	}

	/** Compute the key for a source file reading only the head + hash sample. False to fall back. */
	public static function key_for_file( $path ) {
		$h = self::main_head( $path );
		if ( ! $h ) {
			return false;
		}
		$count    = ( $h['size'] - $h['nz'] - 1 ) * 8 + $h['fb'] - self::KEY_BITS;
		$key_data = gmp_div_q( $h['head_int'], gmp_pow( 2, $h['fb'] ) );
		if ( $h['blocklen'] < 2 ) {
			return gmp_strval( $key_data ) . ':' . $count . ':' . $h['size'];
		}
		$sample_len = min( self::HASH_SAMPLE, $h['blocklen'] );
		$fh         = fopen( $path, 'rb' );
		fseek( $fh, $h['nz'] + self::HEAD_LEN );
		$sample = chr( $h['remainder'] ) . fread( $fh, $sample_len - 1 );
		fclose( $fh );
		$masked = gmp_xor( $key_data, self::block_hash( $sample ) );
		return gmp_strval( $masked ) . ':' . $count . ':' . $h['size'];
	}

	// -----------------------------------------------------------------
	// Encode paths
	// -----------------------------------------------------------------

	private static function encode_main( $data, $size ) {
		$nz       = self::first_nz( $data, $size );
		$head     = substr( $data, $nz, self::HEAD_LEN );
		$fb       = self::byte_bit_length( ord( $head[0] ) );
		$head_int = self::bytes_to_gmp( $head );

		$total_bits = ( $size - $nz - 1 ) * 8 + $fb;
		$count      = $total_bits - self::KEY_BITS;

		$two_fb    = gmp_pow( 2, $fb );
		$key_data  = gmp_div_q( $head_int, $two_fb );
		$remainder = gmp_intval( gmp_mod( $head_int, $two_fb ) );

		$block   = chr( $remainder ) . substr( $data, $nz + self::HEAD_LEN );
		$raw_key = gmp_strval( $key_data ) . ':' . $count . ':' . $size;
		return array( $block, $raw_key );
	}

	private static function encode_small( $data, $size ) {
		$number = self::bytes_to_gmp( $data );
		$bits   = self::gmp_bit_length( $number );
		if ( $bits > self::KEY_BITS ) {
			$count    = $bits - self::KEY_BITS;
			$key_data = gmp_div_q( $number, gmp_pow( 2, $count ) );
		} else {
			$count    = 0;
			$key_data = $number;
		}
		$raw_key = gmp_strval( $key_data ) . ':' . $count . ':' . $size;
		return array( '', $raw_key );
	}

	private static function encode_bigint( $data, $size ) {
		$number = self::bytes_to_gmp( $data );
		$bits   = self::gmp_bit_length( $number );
		if ( $bits > self::KEY_BITS ) {
			$count    = $bits - self::KEY_BITS;
			$two_c    = gmp_pow( 2, $count );
			$key_data = gmp_div_q( $number, $two_c );
			$indices  = gmp_mod( $number, $two_c );
		} else {
			$count    = 0;
			$key_data = $number;
			$indices  = gmp_init( 0 );
		}
		if ( gmp_cmp( $indices, 0 ) > 0 ) {
			$block = gmp_export( $indices, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN );
		} else {
			$block = '';
		}
		$raw_key = gmp_strval( $key_data ) . ':' . $count . ':' . $size;
		return array( $block, $raw_key );
	}

	// -----------------------------------------------------------------
	// Decode paths
	// -----------------------------------------------------------------

	private static function decode_small( $key_data, $count, $size, $block ) {
		$indices = '' !== $block ? self::bytes_to_gmp( $block ) : gmp_init( 0 );
		$number  = gmp_add( gmp_mul( $key_data, gmp_pow( 2, $count ) ), $indices );
		return self::gmp_to_bytes( $number, $size );
	}

	private static function decode_bigint( $key_data, $count, $size, $block ) {
		return self::decode_small( $key_data, $count, $size, $block );
	}

	// -----------------------------------------------------------------
	// Key masking
	// -----------------------------------------------------------------

	private static function block_hash( $block ) {
		$sample = strlen( $block ) > self::HASH_SAMPLE ? substr( $block, 0, self::HASH_SAMPLE ) : $block;
		$digest = substr( hash( 'sha256', $sample, true ), 0, 16 );
		return self::bytes_to_gmp( $digest );
	}

	private static function mask_key( $raw_key, $block ) {
		$parts = explode( ':', $raw_key );
		if ( strlen( $block ) < 2 ) {
			return $raw_key;
		}
		$key_data = gmp_init( $parts[0], 10 );
		$masked   = gmp_xor( $key_data, self::block_hash( $block ) );
		return gmp_strval( $masked ) . ':' . $parts[1] . ':' . $parts[2];
	}

	/**
	 * Parse and unmask a key string.
	 *
	 * @return array{0:GMP, 1:int, 2:int} key_data, count, size.
	 * @throws Exception On malformed key.
	 */
	private static function parse_key( $key, $block ) {
		$parts = explode( ':', trim( $key ) );
		if ( 3 !== count( $parts ) ) {
			throw new Exception( 'Invalid key format: expected data:count:size' );
		}
		if ( ! ctype_digit( $parts[0] ) || ! ctype_digit( $parts[1] ) || ! ctype_digit( $parts[2] ) ) {
			throw new Exception( 'Invalid key: non-numeric field' );
		}
		$key_data = gmp_init( $parts[0], 10 );
		if ( strlen( $block ) >= 2 ) {
			$key_data = gmp_xor( $key_data, self::block_hash( $block ) );
		}
		return array( $key_data, (int) $parts[1], (int) $parts[2] );
	}

	// -----------------------------------------------------------------
	// GMP / byte helpers
	// -----------------------------------------------------------------

	private static function first_nz( $data, $size ) {
		$nz = 0;
		while ( $nz < $size && "\x00" === $data[ $nz ] ) {
			$nz++;
		}
		return $nz;
	}

	private static function byte_bit_length( $b ) {
		$len = 0;
		while ( $b > 0 ) {
			$b >>= 1;
			$len++;
		}
		return $len;
	}

	private static function gmp_bit_length( $n ) {
		if ( gmp_cmp( $n, 0 ) === 0 ) {
			return 0;
		}
		return strlen( gmp_strval( $n, 2 ) );
	}

	private static function bytes_to_gmp( $bytes ) {
		if ( '' === $bytes ) {
			return gmp_init( 0 );
		}
		return gmp_import( $bytes, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN );
	}

	/**
	 * Big-endian, fixed-length, left-zero-padded byte string (like int.to_bytes).
	 */
	private static function gmp_to_bytes( $n, $length ) {
		if ( gmp_cmp( $n, 0 ) === 0 ) {
			return str_repeat( "\x00", $length );
		}
		$raw = gmp_export( $n, 1, GMP_MSW_FIRST | GMP_BIG_ENDIAN );
		$len = strlen( $raw );
		if ( $len > $length ) {
			return substr( $raw, $len - $length );
		}
		if ( $len < $length ) {
			return str_repeat( "\x00", $length - $len ) . $raw;
		}
		return $raw;
	}
}
