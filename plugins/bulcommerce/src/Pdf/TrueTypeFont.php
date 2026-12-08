<?php
/**
 * Reads a static TrueType (glyf) font: metrics, character map and glyph
 * outlines, and writes a subset holding only the glyphs a PDF uses.
 *
 * Table layouts follow the OpenType specification (Microsoft / ISO 14496-22).
 *
 * @package BulCommerce
 */

namespace BulCommerce\Pdf;

final class TrueTypeFont {

	/** @var array<string,array{0:int,1:int}> tag => [offset, length] */
	private array $tables = array();

	public int $units_per_em;
	public int $ascender;
	public int $descender;
	public int $cap_height;
	/** @var int[] xMin, yMin, xMax, yMax */
	public array $bbox;
	public int $num_glyphs;
	public string $name;

	/** @var int[] advance width per glyph id */
	private array $advances = array();
	/** @var int[] left side bearing per glyph id */
	private array $bearings = array();
	/** @var int[] glyph data offsets, num_glyphs + 1 entries */
	private array $loca = array();
	/** @var array<int,int> code point => glyph id */
	private array $cmap = array();

	public function __construct( private string $data ) {
		if ( strlen( $data ) < 12 || ! in_array( substr( $data, 0, 4 ), array( "\x00\x01\x00\x00", 'true' ), true ) ) {
			throw new \InvalidArgumentException( 'Not a TrueType font.' );
		}
		$count = $this->u16( 4 );
		for ( $i = 0; $i < $count; $i++ ) {
			$at                                   = 12 + 16 * $i;
			$this->tables[ substr( $data, $at, 4 ) ] = array( $this->u32( $at + 8 ), $this->u32( $at + 12 ) );
		}
		foreach ( array( 'head', 'hhea', 'maxp', 'hmtx', 'loca', 'glyf', 'cmap' ) as $required ) {
			if ( ! isset( $this->tables[ $required ] ) ) {
				throw new \InvalidArgumentException( 'The font has no ' . $required . ' table.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
		}

		$head               = $this->tables['head'][0];
		$this->units_per_em = $this->u16( $head + 18 );
		$this->bbox         = array( $this->i16( $head + 36 ), $this->i16( $head + 38 ), $this->i16( $head + 40 ), $this->i16( $head + 42 ) );
		$long_loca          = 1 === $this->i16( $head + 50 );

		$hhea            = $this->tables['hhea'][0];
		$this->ascender  = $this->i16( $hhea + 4 );
		$this->descender = $this->i16( $hhea + 6 );
		$metrics         = $this->u16( $hhea + 34 );

		$this->num_glyphs = $this->u16( $this->tables['maxp'][0] + 4 );

		$os2              = $this->tables['OS/2'][0] ?? null;
		$this->cap_height = null !== $os2 && $this->u16( $os2 ) >= 2 ? $this->i16( $os2 + 88 ) : (int) round( $this->ascender * 0.7 );

		$hmtx = $this->tables['hmtx'][0];
		$last = 0;
		for ( $g = 0; $g < $this->num_glyphs; $g++ ) {
			if ( $g < $metrics ) {
				$last = $this->u16( $hmtx + 4 * $g );
			}
			$this->advances[] = $last;
			$this->bearings[] = $this->i16( $hmtx + ( $g < $metrics ? 4 * $g + 2 : 4 * $metrics + 2 * ( $g - $metrics ) ) );
		}

		$loca = $this->tables['loca'][0];
		for ( $g = 0; $g <= $this->num_glyphs; $g++ ) {
			$this->loca[] = $long_loca ? $this->u32( $loca + 4 * $g ) : 2 * $this->u16( $loca + 2 * $g );
		}

		$this->read_cmap();
		$this->name = $this->read_name();
	}

	public static function from_file( string $path ): self {
		$data = is_readable( $path ) ? file_get_contents( $path ) : false; // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- reads the bundled font file.
		if ( false === $data ) {
			throw new \RuntimeException( 'Cannot read the font file ' . basename( $path ) . '.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return new self( $data );
	}

	public function glyph_id( int $code_point ): int {
		return $this->cmap[ $code_point ] ?? 0;
	}

	public function has( int $code_point ): bool {
		return isset( $this->cmap[ $code_point ] );
	}

	/** Advance width in font units. */
	public function advance( int $glyph_id ): int {
		return $this->advances[ $glyph_id ] ?? 0;
	}

	/** Left side bearing in font units. */
	public function left_bearing( int $glyph_id ): int {
		return $this->bearings[ $glyph_id ] ?? 0;
	}

	/**
	 * A font file containing only the given glyphs (plus .notdef and the parts of
	 * composite glyphs). Glyph ids are kept, so the PDF can address glyphs by the
	 * ids of this font; unused glyphs are empty.
	 *
	 * @param int[] $glyph_ids
	 */
	public function subset( array $glyph_ids ): string {
		$keep  = array( 0 => true );
		$queue = array_values( array_filter( array_map( 'intval', $glyph_ids ), fn( int $g ) => $g > 0 && $g < $this->num_glyphs ) );
		while ( $queue ) {
			$g = array_pop( $queue );
			if ( isset( $keep[ $g ] ) ) {
				continue;
			}
			$keep[ $g ] = true;
			foreach ( $this->components( $g ) as $part ) {
				if ( ! isset( $keep[ $part ] ) ) {
					$queue[] = $part;
				}
			}
		}

		$glyf    = '';
		$offsets = array();
		for ( $g = 0; $g < $this->num_glyphs; $g++ ) {
			$offsets[] = strlen( $glyf );
			if ( isset( $keep[ $g ] ) ) {
				$glyf .= $this->glyph_data( $g );
				$glyf .= str_repeat( "\0", ( 4 - strlen( $glyf ) % 4 ) % 4 );
			}
		}
		$offsets[] = strlen( $glyf );

		$head = substr_replace( $this->table( 'head' ), pack( 'n', 1 ), 50, 2 ); // long loca offsets.

		$tables = array(
			'cmap' => $this->table( 'cmap' ),
			'glyf' => $glyf,
			'head' => $head,
			'hhea' => $this->table( 'hhea' ),
			'hmtx' => $this->table( 'hmtx' ),
			'loca' => pack( 'N*', ...$offsets ),
			'maxp' => $this->table( 'maxp' ),
			'post' => "\x00\x03\x00\x00" . substr( $this->table( 'post' ) . str_repeat( "\0", 32 ), 4, 28 ),
		);
		foreach ( array( 'cvt ', 'fpgm', 'prep' ) as $hinting ) {
			if ( isset( $this->tables[ $hinting ] ) ) {
				$tables[ $hinting ] = $this->table( $hinting );
			}
		}
		return self::assemble( $tables );
	}

	/**
	 * Builds a font file from tables; sets head.checkSumAdjustment.
	 *
	 * @param array<string,string> $tables
	 */
	public static function assemble( array $tables ): string {
		ksort( $tables, SORT_STRING );
		$count  = count( $tables );
		$power  = 2 ** (int) floor( log( $count, 2 ) );
		$out    = pack( 'Nnnnn', 0x00010000, $count, 16 * $power, (int) log( $power, 2 ), 16 * ( $count - $power ) );
		$offset = 12 + 16 * $count;
		$body   = '';
		$head   = null;
		foreach ( $tables as $tag => $data ) {
			if ( 'head' === $tag ) {
				$head = $offset + strlen( $body );
				$data = substr_replace( $data, "\0\0\0\0", 8, 4 ); // checkSumAdjustment, set below.
			}
			$out  .= $tag . pack( 'NNN', self::checksum( $data ), $offset + strlen( $body ), strlen( $data ) );
			$body .= $data . str_repeat( "\0", ( 4 - strlen( $data ) % 4 ) % 4 );
		}
		$font = $out . $body;
		if ( null !== $head ) {
			$font = substr_replace( $font, pack( 'N', ( 0xB1B0AFBA - self::checksum( $font ) ) & 0xFFFFFFFF ), $head + 8, 4 );
		}
		return $font;
	}

	public static function checksum( string $data ): int {
		$data .= str_repeat( "\0", ( 4 - strlen( $data ) % 4 ) % 4 );
		$sum   = 0;
		foreach ( str_split( $data, 4 ) as $word ) {
			$sum = ( $sum + unpack( 'N', $word )[1] ) & 0xFFFFFFFF;
		}
		return $sum;
	}

	public function table( string $tag ): string {
		[ $offset, $length ] = $this->tables[ $tag ] ?? array( 0, 0 );
		return substr( $this->data, $offset, $length );
	}

	public function has_table( string $tag ): bool {
		return isset( $this->tables[ $tag ] );
	}

	public function glyph_data( int $glyph_id ): string {
		if ( $glyph_id < 0 || $glyph_id >= $this->num_glyphs ) {
			return '';
		}
		$start = $this->loca[ $glyph_id ];
		return substr( $this->data, $this->tables['glyf'][0] + $start, $this->loca[ $glyph_id + 1 ] - $start );
	}

	/** @return array<int,int> code point => glyph id */
	public function character_map(): array {
		return $this->cmap;
	}

	/** @return int[] glyph ids a composite glyph is built from (empty for simple glyphs) */
	public function components( int $glyph_id ): array {
		$glyph = $this->glyph_data( $glyph_id );
		if ( strlen( $glyph ) < 10 || unpack( 'n', $glyph )[1] < 0x8000 ) {
			return array();
		}
		$parts  = array();
		$at     = 10;
		$length = strlen( $glyph );
		do {
			$flags   = unpack( 'n', $glyph, $at )[1];
			$parts[] = unpack( 'n', $glyph, $at + 2 )[1];
			$at     += 4 + ( $flags & 0x0001 ? 4 : 2 ) + ( $flags & 0x0008 ? 2 : 0 ) + ( $flags & 0x0040 ? 4 : 0 ) + ( $flags & 0x0080 ? 8 : 0 );
		} while ( ( $flags & 0x0020 ) && $at < $length );
		return $parts;
	}

	private function read_cmap(): void {
		$cmap    = $this->tables['cmap'][0];
		$best    = null;
		$records = $this->u16( $cmap + 2 );
		for ( $i = 0; $i < $records; $i++ ) {
			$platform = $this->u16( $cmap + 4 + 8 * $i );
			$encoding = $this->u16( $cmap + 6 + 8 * $i );
			$offset   = $cmap + $this->u32( $cmap + 8 + 8 * $i );
			$format   = $this->u16( $offset );
			if ( 12 === $format && ( ( 3 === $platform && 10 === $encoding ) || 0 === $platform ) ) {
				$best = $offset;
				break;
			}
			if ( 4 === $format && ( ( 3 === $platform && 1 === $encoding ) || 0 === $platform ) ) {
				$best = $offset;
			}
		}
		if ( null === $best ) {
			throw new \InvalidArgumentException( 'The font has no Unicode character map.' );
		}

		if ( 12 === $this->u16( $best ) ) {
			$groups = $this->u32( $best + 12 );
			for ( $i = 0; $i < $groups; $i++ ) {
				$at    = $best + 16 + 12 * $i;
				$start = $this->u32( $at );
				$end   = min( $this->u32( $at + 4 ), $start + 0xFFFF );
				$glyph = $this->u32( $at + 8 );
				for ( $c = $start; $c <= $end; $c++ ) {
					$this->cmap[ $c ] = $glyph + $c - $start;
				}
			}
			return;
		}

		$segments = $this->u16( $best + 6 ) / 2;
		$ends     = $best + 14;
		$starts   = $ends + 2 * $segments + 2;
		$deltas   = $starts + 2 * $segments;
		$ranges   = $deltas + 2 * $segments;
		for ( $s = 0; $s < $segments; $s++ ) {
			$end   = $this->u16( $ends + 2 * $s );
			$start = $this->u16( $starts + 2 * $s );
			$delta = $this->u16( $deltas + 2 * $s );
			$range = $this->u16( $ranges + 2 * $s );
			for ( $c = $start; $c <= $end && 0xFFFF !== $c; $c++ ) {
				if ( 0 === $range ) {
					$glyph = ( $c + $delta ) & 0xFFFF;
				} else {
					$glyph = $this->u16( $ranges + 2 * $s + $range + 2 * ( $c - $start ) );
					$glyph = $glyph ? ( $glyph + $delta ) & 0xFFFF : 0;
				}
				if ( $glyph ) {
					$this->cmap[ $c ] = $glyph;
				}
			}
		}
	}

	/** PostScript name (name id 6), letters and digits only. */
	private function read_name(): string {
		$fallback = 'Font';
		if ( ! isset( $this->tables['name'] ) ) {
			return $fallback;
		}
		$name    = $this->tables['name'][0];
		$count   = $this->u16( $name + 2 );
		$strings = $name + $this->u16( $name + 4 );
		for ( $i = 0; $i < $count; $i++ ) {
			$at = $name + 6 + 12 * $i;
			if ( 6 !== $this->u16( $at + 6 ) ) {
				continue;
			}
			$raw = substr( $this->data, $strings + $this->u16( $at + 10 ), $this->u16( $at + 8 ) );
			if ( 3 === $this->u16( $at ) || 0 === $this->u16( $at ) ) {
				$raw = (string) mb_convert_encoding( $raw, 'UTF-8', 'UTF-16BE' );
			}
			$clean = preg_replace( '/[^A-Za-z0-9-]/', '', $raw );
			return '' !== $clean ? $clean : $fallback;
		}
		return $fallback;
	}

	private function u16( int $at ): int {
		return unpack( 'n', $this->data, $at )[1];
	}

	private function i16( int $at ): int {
		$v = $this->u16( $at );
		return $v >= 0x8000 ? $v - 0x10000 : $v;
	}

	private function u32( int $at ): int {
		return unpack( 'N', $this->data, $at )[1];
	}
}
