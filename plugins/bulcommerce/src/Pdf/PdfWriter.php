<?php
/**
 * Small PDF 1.7 writer: A4 pages, text in embedded TrueType fonts (subset,
 * Identity-H encoding with a ToUnicode map so text can be searched and
 * copied), lines, rectangles, images (RGB with transparency, or JPEG) and
 * QR code modules.
 *
 * Structure follows ISO 32000-1 (PDF 1.7). Coordinates passed in are points
 * measured from the top-left corner of the page.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Pdf;

final class PdfWriter {

	public const WIDTH  = 595.28;
	public const HEIGHT = 841.89;

	/** @var array<string,array{font:TrueTypeFont,used:array<int,string>,resource:string}> */
	private array $fonts = array();
	/** @var string[] content stream per page */
	private array $pages = array();
	/** @var array<string,array{name:string,image:array}> images by key, written once */
	private array $images = array();
	private int $page = -1;

	/**
	 * @param array<string,TrueTypeFont> $fonts key => font
	 */
	public function __construct( array $fonts, private string $title = '', private string $author = '', private ?\DateTimeInterface $created = null ) {
		$n = 0;
		foreach ( $fonts as $key => $font ) {
			$this->fonts[ $key ] = array(
				'font'     => $font,
				'used'     => array(),
				'resource' => 'F' . ( ++$n ),
			);
		}
	}

	public function add_page(): int {
		$this->pages[] = '';
		$this->page    = count( $this->pages ) - 1;
		return $this->page;
	}

	public function page_count(): int {
		return count( $this->pages );
	}

	public function select_page( int $index ): void {
		if ( ! isset( $this->pages[ $index ] ) ) {
			throw new \OutOfRangeException( 'No such page.' );
		}
		$this->page = $index;
	}

	/** Width of a text in points. */
	public function width( string $text, string $font, float $size ): float {
		$f     = $this->font( $font );
		$units = 0;
		foreach ( self::chars( $text ) as $char ) {
			$units += $f->advance( $this->glyph( $f, $char ) );
		}
		return $units * $size / $f->units_per_em;
	}

	/**
	 * Splits a text into lines no wider than $max points. Words longer than a line
	 * are broken between characters; explicit line breaks are kept.
	 *
	 * @return string[]
	 */
	public function wrap( string $text, string $font, float $size, float $max ): array {
		$lines = array();
		foreach ( preg_split( '/\R/u', $text ) ?: array( '' ) as $paragraph ) {
			$line = '';
			foreach ( preg_split( '/[ \t]+/u', trim( $paragraph ) ) ?: array() as $word ) {
				if ( '' === $word ) {
					continue;
				}
				$candidate = '' === $line ? $word : $line . ' ' . $word;
				if ( $this->width( $candidate, $font, $size ) <= $max ) {
					$line = $candidate;
					continue;
				}
				if ( '' !== $line ) {
					$lines[] = $line;
				}
				$line = '';
				foreach ( self::chars( $word ) as $char ) {
					if ( '' !== $line && $this->width( $line . $char, $font, $size ) > $max ) {
						$lines[] = $line;
						$line    = '';
					}
					$line .= $char;
				}
			}
			$lines[] = $line;
		}
		return $lines;
	}

	/**
	 * Draws one line of text; $y is the baseline, $align left, right (x is the
	 * right edge) or center.
	 *
	 * @param float[] $rgb 0..1
	 */
	public function text( float $x, float $y, string $text, string $font, float $size, array $rgb = array( 0, 0, 0 ), string $align = 'left' ): void {
		if ( '' === $text ) {
			return;
		}
		if ( 'right' === $align ) {
			$x -= $this->width( $text, $font, $size );
		} elseif ( 'center' === $align ) {
			$x -= $this->width( $text, $font, $size ) / 2;
		}
		$this->font( $font );
		$entry = &$this->fonts[ $font ];
		$hex = '';
		foreach ( self::chars( $text ) as $char ) {
			$glyph = $this->glyph( $entry['font'], $char );
			if ( ! isset( $entry['used'][ $glyph ] ) ) {
				$entry['used'][ $glyph ] = $entry['font']->has( self::codepoint( $char ) ) ? $char : '?';
			}
			$hex .= sprintf( '%04X', $glyph );
		}
		$this->out( sprintf( "BT %s rg /%s %s Tf %s %s Td <%s> Tj ET\n", self::color( $rgb ), $entry['resource'], self::num( $size ), self::num( $x ), self::num( self::HEIGHT - $y ), $hex ) );
	}

	/** @param float[] $rgb */
	public function line( float $x1, float $y1, float $x2, float $y2, float $width, array $rgb, array $dash = array() ): void {
		$this->out(
			sprintf(
				"q %s RG %s w [%s] 0 d %s %s m %s %s l S Q\n",
				self::color( $rgb ),
				self::num( $width ),
				implode( ' ', array_map( array( self::class, 'num' ), $dash ) ),
				self::num( $x1 ),
				self::num( self::HEIGHT - $y1 ),
				self::num( $x2 ),
				self::num( self::HEIGHT - $y2 )
			)
		);
	}

	/**
	 * @param float[]|null $fill
	 * @param float[]|null $stroke
	 */
	public function rect( float $x, float $y, float $w, float $h, ?array $fill, ?array $stroke = null, float $width = 0.5, array $dash = array() ): void {
		if ( null === $fill && null === $stroke ) {
			return;
		}
		$ops  = 'q ';
		$ops .= null !== $fill ? self::color( $fill ) . ' rg ' : '';
		$ops .= null !== $stroke ? self::color( $stroke ) . ' RG ' . self::num( $width ) . ' w [' . implode( ' ', array_map( array( self::class, 'num' ), $dash ) ) . '] 0 d ' : '';
		$ops .= sprintf( '%s %s %s %s re ', self::num( $x ), self::num( self::HEIGHT - $y - $h ), self::num( $w ), self::num( $h ) );
		$ops .= null !== $fill && null !== $stroke ? 'B' : ( null !== $fill ? 'f' : 'S' );
		$this->out( $ops . " Q\n" );
	}

	/**
	 * Draws an image (see PdfImage) in a box; $y is the top edge.
	 *
	 * @param array{width:int,height:int,rgb?:string,alpha?:?string,jpeg?:string} $image
	 */
	public function image( string $key, array $image, float $x, float $y, float $w, float $h ): void {
		if ( ! isset( $this->images[ $key ] ) ) {
			$this->images[ $key ] = array(
				'name'  => 'Im' . ( count( $this->images ) + 1 ),
				'image' => $image,
			);
		}
		$this->out( sprintf( "q %s 0 0 %s %s %s cm /%s Do Q\n", self::num( $w ), self::num( $h ), self::num( $x ), self::num( self::HEIGHT - $y - $h ), $this->images[ $key ]['name'] ) );
	}

	/**
	 * Draws the dark modules of a QR code matrix as filled squares, joined into runs per row.
	 *
	 * @param array<int,array<int,bool>> $matrix
	 */
	public function modules( array $matrix, float $x, float $y, float $module ): void {
		$ops = 'q 0 0 0 rg ';
		foreach ( $matrix as $row => $cells ) {
			$start = null;
			$count = count( $cells );
			for ( $col = 0; $col <= $count; $col++ ) {
				$dark = $col < $count && $cells[ $col ];
				if ( $dark && null === $start ) {
					$start = $col;
				} elseif ( ! $dark && null !== $start ) {
					$ops  .= sprintf( '%s %s %s %s re ', self::num( $x + $start * $module ), self::num( self::HEIGHT - $y - ( $row + 1 ) * $module ), self::num( ( $col - $start ) * $module ), self::num( $module ) );
					$start = null;
				}
			}
		}
		$this->out( $ops . "f Q\n" );
	}

	public function output(): string {
		if ( ! $this->pages ) {
			$this->add_page();
		}
		$objects = array();
		$next    = 4; // 1 catalog, 2 page tree, 3 info.
		$alloc   = static function () use ( &$next ): int {
			return $next++;
		};

		$font_refs = array();
		foreach ( $this->fonts as $key => $entry ) {
			if ( ! $entry['used'] ) {
				continue;
			}
			$font_refs[ $entry['resource'] ] = $this->font_objects( $entry, $alloc, $objects );
		}
		$image_refs = array();
		foreach ( $this->images as $entry ) {
			$image_refs[ $entry['name'] ] = $this->image_objects( $entry['image'], $alloc, $objects );
		}
		$resources = '<< /Font << ' . implode( ' ', array_map( static fn( string $name, int $ref ) => "/$name $ref 0 R", array_keys( $font_refs ), $font_refs ) ) . ' >>'
			. ( $image_refs ? ' /XObject << ' . implode( ' ', array_map( static fn( string $name, int $ref ) => "/$name $ref 0 R", array_keys( $image_refs ), $image_refs ) ) . ' >>' : '' )
			. ' >>';

		$kids = array();
		foreach ( $this->pages as $content ) {
			$page_id             = $alloc();
			$content_id          = $alloc();
			$kids[]              = "$page_id 0 R";
			$objects[ $page_id ] = sprintf( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources %s /Contents %d 0 R >>', self::num( self::WIDTH ), self::num( self::HEIGHT ), $resources, $content_id );
			$objects[ $content_id ] = self::stream( $content );
		}
		$objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[2] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';
		$date       = $this->created ?? new \DateTimeImmutable();
		$objects[3] = sprintf(
			'<< /Title %s /Author %s /Producer %s /CreationDate (D:%s) >>',
			self::utf16( $this->title ),
			self::utf16( $this->author ),
			self::utf16( 'BulCommerce' ),
			$date->format( 'YmdHis' ) . str_replace( ':', "'", $date->format( 'P' ) ) . "'"
		);
		ksort( $objects );

		$pdf     = "%PDF-1.7\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objects as $id => $body ) {
			$offsets[ $id ] = strlen( $pdf );
			$pdf           .= "$id 0 obj\n$body\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= 'xref' . "\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $offset ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offset );
		}
		$id   = md5( $pdf );
		$pdf .= sprintf( "trailer\n<< /Size %d /Root 1 0 R /Info 3 0 R /ID [<%s> <%s>] >>\nstartxref\n%d\n%%%%EOF\n", count( $objects ) + 1, $id, $id, $xref );
		return $pdf;
	}

	/** @return int id of the image XObject */
	private function image_objects( array $image, callable $alloc, array &$objects ): int {
		$id = $alloc();
		if ( isset( $image['jpeg'] ) ) {
			$objects[ $id ] = sprintf( "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /DCTDecode /Length %d >>\nstream\n", $image['width'], $image['height'], strlen( $image['jpeg'] ) ) . $image['jpeg'] . "\nendstream";
			return $id;
		}
		$smask = '';
		if ( null !== ( $image['alpha'] ?? null ) ) {
			$mask             = $alloc();
			$packed           = (string) gzcompress( (string) $image['alpha'], 6 );
			$objects[ $mask ] = sprintf( "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length %d >>\nstream\n", $image['width'], $image['height'], strlen( $packed ) ) . $packed . "\nendstream";
			$smask            = " /SMask $mask 0 R";
		}
		$packed         = (string) gzcompress( (string) $image['rgb'], 6 );
		$objects[ $id ] = sprintf( "<< /Type /XObject /Subtype /Image /Width %d /Height %d /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode%s /Length %d >>\nstream\n", $image['width'], $image['height'], $smask, strlen( $packed ) ) . $packed . "\nendstream";
		return $id;
	}

	/** @return int id of the Type0 font object */
	private function font_objects( array $entry, callable $alloc, array &$objects ): int {
		/** @var TrueTypeFont $font */
		$font  = $entry['font'];
		$used  = $entry['used'];
		ksort( $used );
		$scale = 1000 / $font->units_per_em;
		$tag   = '';
		foreach ( str_split( substr( md5( $font->name . implode( ',', array_keys( $used ) ) ), 0, 6 ) ) as $hex ) {
			$tag .= chr( 65 + hexdec( $hex ) % 26 );
		}
		$name = $tag . '+' . $font->name;

		$type0      = $alloc();
		$cid        = $alloc();
		$descriptor = $alloc();
		$file       = $alloc();
		$to_unicode = $alloc();

		$widths = array();
		foreach ( array_keys( $used ) as $glyph ) {
			$widths[] = $glyph . ' [' . self::num( $font->advance( $glyph ) * $scale ) . ']';
		}
		$bbox = array_map( static fn( int $v ) => self::num( $v * $scale ), $font->bbox );

		$objects[ $type0 ]      = sprintf( '<< /Type /Font /Subtype /Type0 /BaseFont /%s /Encoding /Identity-H /DescendantFonts [%d 0 R] /ToUnicode %d 0 R >>', $name, $cid, $to_unicode );
		$objects[ $cid ]        = sprintf( '<< /Type /Font /Subtype /CIDFontType2 /BaseFont /%s /CIDSystemInfo << /Registry (Adobe) /Ordering (Identity) /Supplement 0 >> /FontDescriptor %d 0 R /CIDToGIDMap /Identity /DW 0 /W [%s] >>', $name, $descriptor, implode( ' ', $widths ) );
		$objects[ $descriptor ] = sprintf(
			'<< /Type /FontDescriptor /FontName /%s /Flags 32 /FontBBox [%s] /ItalicAngle 0 /Ascent %s /Descent %s /CapHeight %s /StemV 80 /FontFile2 %d 0 R >>',
			$name,
			implode( ' ', $bbox ),
			self::num( $font->ascender * $scale ),
			self::num( $font->descender * $scale ),
			self::num( $font->cap_height * $scale ),
			$file
		);
		$objects[ $file ]       = self::stream( $font->subset( array_keys( $used ) ), true );
		$objects[ $to_unicode ] = self::stream( self::cmap( $used ) );
		return $type0;
	}

	/** @param array<int,string> $used glyph id => character */
	private static function cmap( array $used ): string {
		$out = "/CIDInit /ProcSet findresource begin\n12 dict begin\nbegincmap\n/CIDSystemInfo << /Registry (Adobe) /Ordering (UCS) /Supplement 0 >> def\n/CMapName /Adobe-Identity-UCS def\n/CMapType 2 def\n1 begincodespacerange\n<0000> <FFFF>\nendcodespacerange\n";
		foreach ( array_chunk( $used, 100, true ) as $chunk ) {
			$out .= count( $chunk ) . " beginbfchar\n";
			foreach ( $chunk as $glyph => $char ) {
				$out .= sprintf( "<%04X> <%s>\n", $glyph, strtoupper( bin2hex( (string) mb_convert_encoding( $char, 'UTF-16BE', 'UTF-8' ) ) ) );
			}
			$out .= "endbfchar\n";
		}
		return $out . "endcmap\nCMapName currentdict /CMap defineresource pop\nend\nend\n";
	}

	private function glyph( TrueTypeFont $font, string $char ): int {
		$code = self::codepoint( $char );
		if ( $font->has( $code ) ) {
			return $font->glyph_id( $code );
		}
		return $font->glyph_id( 0x3F ); // "?" for characters the font does not have.
	}

	private function font( string $key ): TrueTypeFont {
		if ( ! isset( $this->fonts[ $key ] ) ) {
			throw new \InvalidArgumentException( 'Unknown font ' . $key . '.' ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $this->fonts[ $key ]['font'];
	}

	private function out( string $ops ): void {
		if ( $this->page < 0 ) {
			$this->add_page();
		}
		$this->pages[ $this->page ] .= $ops;
	}

	/**
	 * Characters of a text as drawn: composed where possible, control and
	 * invisible formatting characters removed, combining marks without a
	 * composed form dropped, and every kind of space drawn as a normal space.
	 *
	 * @return string[]
	 */
	private static function chars( string $text ): array {
		$text = self::valid_utf8( $text );
		if ( class_exists( '\Normalizer' ) ) {
			$text = (string) ( \Normalizer::normalize( $text, \Normalizer::FORM_C ) ?: $text );
		}
		$text = (string) preg_replace( array( '/[\x00-\x1F\x7F]+/u', '/[\p{Cf}\p{Mn}]+/u', '/\p{Zs}/u' ), array( ' ', '', ' ' ), $text );
		return preg_split( '//u', $text, -1, PREG_SPLIT_NO_EMPTY ) ?: array();
	}

	/**
	 * The code point of one UTF-8 character, decoded from its own bytes.
	 *
	 * mb_ord() would do it, but WordPress only polyfills that from 7.1 and the plugin runs from 6.5, so
	 * a server without mbstring would have had the PDF die on it. The arithmetic is the UTF-8 definition
	 * itself: one leading byte says how many continuation bytes follow, each carrying six more bits.
	 */
	private static function codepoint( string $char ): int {
		$bytes = array_values( unpack( 'C*', $char ) ?: array() );
		$first = $bytes[0] ?? 0;
		if ( $first < 0x80 ) {
			return $first;
		}
		$length = $first >= 0xF0 ? 4 : ( $first >= 0xE0 ? 3 : 2 );
		$code   = $first & ( 0x7F >> $length );
		for ( $i = 1; $i < $length; $i++ ) {
			$code = ( $code << 6 ) | ( ( $bytes[ $i ] ?? 0 ) & 0x3F );
		}
		return $code;
	}

	private static function valid_utf8( string $text ): string {
		return mb_check_encoding( $text, 'UTF-8' ) ? $text : (string) mb_convert_encoding( $text, 'UTF-8', 'UTF-8' );
	}

	private static function stream( string $data, bool $font_file = false ): string {
		$packed = (string) gzcompress( $data, 6 );
		return sprintf( "<< /Length %d /Filter /FlateDecode%s >>\nstream\n", strlen( $packed ), $font_file ? ' /Length1 ' . strlen( $data ) : '' ) . $packed . "\nendstream";
	}

	private static function utf16( string $text ): string {
		return '<FEFF' . strtoupper( bin2hex( (string) mb_convert_encoding( self::valid_utf8( $text ), 'UTF-16BE', 'UTF-8' ) ) ) . '>';
	}

	/** @param float[] $rgb */
	private static function color( array $rgb ): string {
		return implode( ' ', array_map( static fn( $v ) => self::num( max( 0, min( 1, (float) $v ) ) ), array_slice( array_values( $rgb ) + array( 0, 0, 0 ), 0, 3 ) ) );
	}

	public static function num( float|int $value ): string {
		$s = rtrim( rtrim( sprintf( '%.3F', $value ), '0' ), '.' );
		return '-0' === $s || '' === $s ? '0' : $s;
	}
}
