<?php
/**
 * A small PDF writer for A4 documents: text in Helvetica / Helvetica-Bold, lines and
 * filled rectangles, several pages. No external library and no embedded fonts: it uses
 * the PDF standard fonts with WinAnsiEncoding (Windows-1252), which covers Danish and
 * other Western European characters (æ, ø, å, ä, ö, ü, é, €). Other characters print as "?".
 *
 * Coordinates are in points (1/72 inch) from the top-left corner of the page.
 *
 *   $pdf = new Pdf();
 *   $pdf->add_page();
 *   $pdf->text( 50, 60, 'Hello', 12, true );
 *   $bytes = $pdf->output( 'Title' );
 *
 * @package Flowvia\AutoPrintPackingSlips
 */

namespace Flowvia\AutoPrintPackingSlips\Slip;

defined( 'ABSPATH' ) || exit;

final class Pdf {

	public const WIDTH = 595.28;

	public const HEIGHT = 841.89;

	/** @var string[] Content stream per page. */
	private array $pages = array();

	private int $current = -1;

	public function add_page(): self {
		$this->pages[] = '';
		$this->current = count( $this->pages ) - 1;
		return $this;
	}

	public function page_count(): int {
		return count( $this->pages );
	}

	/** Continues drawing on an existing page (0-based), e.g. to add page numbers at the end. */
	public function set_page( int $index ): self {
		$this->current = max( 0, min( $index, count( $this->pages ) - 1 ) );
		return $this;
	}

	/**
	 * Draws one line of text. $x is the left edge, or the right edge / centre for those alignments.
	 * $y is the baseline.
	 *
	 * @param float[] $color RGB 0..1.
	 */
	public function text( float $x, float $y, string $text, float $size = 10, bool $bold = false, string $align = 'left', array $color = array( 0, 0, 0 ) ): self {
		$encoded = self::encode( $text );
		if ( '' === $encoded ) {
			return $this;
		}
		if ( 'left' !== $align ) {
			$width = self::measure_encoded( $encoded, $size, $bold );
			$x    -= 'right' === $align ? $width : $width / 2;
		}
		$this->write(
			sprintf(
				"BT %s rg /%s %s Tf %s %s Td (%s) Tj ET\n",
				self::color( $color ),
				$bold ? 'F2' : 'F1',
				self::num( $size ),
				self::num( $x ),
				self::num( self::HEIGHT - $y ),
				self::escape( $encoded )
			)
		);
		return $this;
	}

	/** @param float[] $color RGB 0..1. */
	public function line( float $x1, float $y1, float $x2, float $y2, float $width = 0.5, array $color = array( 0, 0, 0 ) ): self {
		return $this->write(
			sprintf(
				"%s RG %s w %s %s m %s %s l S\n",
				self::color( $color ),
				self::num( $width ),
				self::num( $x1 ),
				self::num( self::HEIGHT - $y1 ),
				self::num( $x2 ),
				self::num( self::HEIGHT - $y2 )
			)
		);
	}

	/**
	 * Filled rectangle; $y is the top edge.
	 *
	 * @param float[] $color RGB 0..1.
	 */
	public function rect( float $x, float $y, float $w, float $h, array $color ): self {
		return $this->write(
			sprintf(
				"%s rg %s %s %s %s re f\n",
				self::color( $color ),
				self::num( $x ),
				self::num( self::HEIGHT - $y - $h ),
				self::num( $w ),
				self::num( $h )
			)
		);
	}

	/** Width of a UTF-8 string in points. */
	public static function measure( string $text, float $size, bool $bold = false ): float {
		return self::measure_encoded( self::encode( $text ), $size, $bold );
	}

	/**
	 * Splits text into lines that fit $width (breaks at spaces; very long words are cut).
	 *
	 * @return string[]
	 */
	public static function wrap( string $text, float $width, float $size, bool $bold = false ): array {
		$lines = array();
		foreach ( preg_split( '/\R/u', $text ) ?: array() as $paragraph ) {
			$line = '';
			foreach ( preg_split( '/[ \t]+/u', trim( $paragraph ) ) ?: array() as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( self::measure( $try, $size, $bold ) <= $width ) {
					$line = $try;
					continue;
				}
				if ( '' !== $line ) {
					$lines[] = $line;
				}
				// A single word wider than the line: cut it into pieces that fit.
				while ( self::measure( $word, $size, $bold ) > $width && mb_strlen( $word ) > 1 ) {
					$cut = mb_strlen( $word ) - 1;
					while ( $cut > 1 && self::measure( mb_substr( $word, 0, $cut ), $size, $bold ) > $width ) {
						--$cut;
					}
					$lines[] = mb_substr( $word, 0, $cut );
					$word    = mb_substr( $word, $cut );
				}
				$line = $word;
			}
			$lines[] = $line;
		}
		return $lines;
	}

	/** The finished PDF file as a string. */
	public function output( string $title = '' ): string {
		if ( ! $this->pages ) {
			$this->add_page();
		}

		$objects   = array();
		$objects[] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objects[] = ''; // Pages, filled in below.
		$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objects[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$objects[] = '<< /Producer (Flowvia Auto Print) /Title <FEFF' . strtoupper( bin2hex( mb_convert_encoding( $title, 'UTF-16BE', 'UTF-8' ) ) ) . '> >>';

		$kids = array();
		foreach ( $this->pages as $content ) {
			$compressed = function_exists( 'gzcompress' ) ? gzcompress( $content, 6 ) : false;
			$filter     = false !== $compressed ? ' /Filter /FlateDecode' : '';
			$stream     = false !== $compressed ? $compressed : $content;

			$objects[] = '<< /Length ' . strlen( $stream ) . $filter . " >>\nstream\n" . $stream . "\nendstream";
			$content_id = count( $objects );
			$objects[]  = sprintf(
				'<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %s %s] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>',
				self::num( self::WIDTH ),
				self::num( self::HEIGHT ),
				$content_id
			);
			$kids[] = count( $objects ) . ' 0 R';
		}
		$objects[1] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objects as $index => $object ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= ( $index + 1 ) . " 0 obj\n" . $object . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $offset ) {
			$pdf .= sprintf( "%010d 00000 n \n", $offset );
		}
		$pdf .= "trailer\n<< /Size " . ( count( $objects ) + 1 ) . " /Root 1 0 R /Info 5 0 R >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $pdf;
	}

	private function write( string $ops ): self {
		if ( $this->current < 0 ) {
			$this->add_page();
		}
		$this->pages[ $this->current ] .= $ops;
		return $this;
	}

	/** UTF-8 → Windows-1252; characters outside it become "?". Control characters are removed. */
	private static function encode( string $text ): string {
		$text = (string) preg_replace( '/[\x00-\x1F\x7F]/u', '', $text );
		$out  = '';
		foreach ( mb_str_split( $text ) as $char ) {
			$byte = mb_convert_encoding( $char, 'Windows-1252', 'UTF-8' );
			$out .= ( 1 === strlen( $byte ) && ( '?' !== $byte || '?' === $char ) ) ? $byte : '?';
		}
		return $out;
	}

	private static function measure_encoded( string $encoded, float $size, bool $bold ): float {
		$widths = $bold ? FontMetrics::HELVETICA_BOLD : FontMetrics::HELVETICA;
		$total  = 0;
		$length = strlen( $encoded );
		for ( $i = 0; $i < $length; $i++ ) {
			$total += $widths[ ord( $encoded[ $i ] ) ] ?: 556;
		}
		return $total * $size / 1000;
	}

	private static function escape( string $encoded ): string {
		return strtr(
			$encoded,
			array(
				'\\' => '\\\\',
				'('  => '\\(',
				')'  => '\\)',
			)
		);
	}

	/** @param float[] $color */
	private static function color( array $color ): string {
		return implode( ' ', array_map( array( self::class, 'num' ), array_slice( array_pad( $color, 3, 0 ), 0, 3 ) ) );
	}

	private static function num( float $value ): string {
		return rtrim( rtrim( number_format( $value, 2, '.', '' ), '0' ), '.' );
	}
}
