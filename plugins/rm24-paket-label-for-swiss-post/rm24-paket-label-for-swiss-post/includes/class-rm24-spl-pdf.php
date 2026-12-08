<?php
/**
 * Minimal PDF writer for label sheets: A4 pages, Helvetica (WinAnsi), lines, boxes and images.
 *
 * Units are millimeters, origin top left.
 *
 * @package RM24_Paket_Label_For_Swiss_Post
 */

defined( 'ABSPATH' ) || exit;

/**
 * RM24 Paket-Label for Swiss Post – PDF writer.
 */
class RM24_SPL_PDF {

	const MM = 2.834645669; // Points per millimeter.

	/**
	 * Character widths (1/1000 em) for Helvetica (F1) and Helvetica-Bold (F2), Windows-1252.
	 *
	 * @var array
	 */
	private static $widths = array(
		'F1' => array(761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584,761,556,278,222,556,333,1000,556,556,333,1000,667,333,1000,278,611,278,278,222,222,333,333,350,556,1000,333,1000,500,333,944,278,500,667,278,333,556,556,556,556,260,556,333,737,370,556,584,333,737,333,400,584,333,333,333,556,537,278,333,333,365,556,834,834,834,611,667,667,667,667,667,667,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,500,556,556,556,556,278,278,278,278,556,556,556,556,556,556,556,584,611,556,556,556,556,500,556,500),
		'F2' => array(761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,761,278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584,761,556,278,278,556,500,1000,556,556,333,1000,667,333,1000,278,611,278,278,278,278,500,500,350,556,1000,333,1000,556,333,944,278,500,667,278,333,556,556,556,556,280,556,333,737,370,556,584,333,737,333,400,584,333,333,333,611,556,278,333,333,365,556,834,834,834,611,722,722,722,722,722,722,1000,722,667,667,667,667,278,278,278,278,722,722,778,778,778,778,778,584,778,722,722,722,722,667,667,611,556,556,556,556,556,556,889,556,556,556,556,556,278,278,278,278,611,611,611,611,611,611,611,584,611,611,611,611,611,556,611,556),
	);

	/**
	 * Page contents.
	 *
	 * @var string[]
	 */
	private $pages = array();

	/**
	 * Images: [w, h, data].
	 *
	 * @var array
	 */
	private $images = array();

	/**
	 * Current font key and size in points.
	 *
	 * @var array
	 */
	private $font = array( 'F1', 10 );

	/**
	 * Page size in mm.
	 *
	 * @var float[]
	 */
	public $size = array( 210, 297 );

	/**
	 * New page.
	 */
	public function add_page() {
		$this->pages[] = '';
	}

	/**
	 * Number of pages.
	 *
	 * @return int
	 */
	public function page_count() {
		return count( $this->pages );
	}

	/**
	 * Append to the current page.
	 *
	 * @param string $s PDF operators.
	 */
	private function out( $s ) {
		if ( ! $this->pages ) {
			$this->add_page();
		}
		$this->pages[ count( $this->pages ) - 1 ] .= $s . "\n";
	}

	/**
	 * Number formatting for PDF.
	 *
	 * @param float $n Number.
	 * @return string
	 */
	private static function n( $n ) {
		return rtrim( rtrim( sprintf( '%.3F', $n ), '0' ), '.' );
	}

	/**
	 * X in points.
	 *
	 * @param float $x mm.
	 * @return string
	 */
	private function x( $x ) {
		return self::n( $x * self::MM );
	}

	/**
	 * Y in points (PDF origin is bottom left).
	 *
	 * @param float $y mm from the top.
	 * @return string
	 */
	private function y( $y ) {
		return self::n( ( $this->size[1] - $y ) * self::MM );
	}

	/**
	 * UTF-8 to Windows-1252 (umlauts, accents, €).
	 *
	 * @param string $s Text.
	 * @return string
	 */
	public static function encode( $s ) {
		$s = (string) $s;
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return (string) mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
		}
		if ( function_exists( 'iconv' ) ) {
			$r = iconv( 'UTF-8', 'Windows-1252//TRANSLIT', $s );
			return false === $r ? $s : $r;
		}
		return $s;
	}

	/**
	 * Font.
	 *
	 * @param bool  $bold Bold.
	 * @param float $size Size in points.
	 */
	public function font( $bold, $size ) {
		$this->font = array( $bold ? 'F2' : 'F1', (float) $size );
	}

	/**
	 * Text width in mm for the current font.
	 *
	 * @param string $text UTF-8 text.
	 * @return float
	 */
	public function width( $text ) {
		$w   = 0;
		$enc = self::encode( $text );
		$map = self::$widths[ $this->font[0] ];
		$len = strlen( $enc );
		for ( $i = 0; $i < $len; $i++ ) {
			$w += $map[ ord( $enc[ $i ] ) ];
		}
		return $w * $this->font[1] / 1000 / self::MM;
	}

	/**
	 * Shorten a text to a width.
	 *
	 * @param string $text  Text.
	 * @param float  $max   Width in mm.
	 * @return string
	 */
	public function fit( $text, $max ) {
		$text = (string) $text;
		if ( $this->width( $text ) <= $max ) {
			return $text;
		}
		while ( '' !== $text && $this->width( $text . '…' ) > $max ) {
			$text = function_exists( 'mb_substr' ) ? mb_substr( $text, 0, -1 ) : substr( $text, 0, -1 );
		}
		return $text . '…';
	}

	/**
	 * Gray or RGB color (0–255).
	 *
	 * @param int[]  $rgb  Color.
	 * @param string $what fill or stroke.
	 */
	public function color( array $rgb, $what = 'fill' ) {
		$c = implode( ' ', array_map( static function ( $v ) { return self::n( $v / 255 ); }, $rgb ) );
		$this->out( $c . ( 'fill' === $what ? ' rg' : ' RG' ) );
	}

	/**
	 * Text with its top at $y.
	 *
	 * @param float  $x     mm.
	 * @param float  $y     mm (top of the line).
	 * @param string $text  UTF-8 text.
	 * @param string $align left, center or right (x is the anchor).
	 */
	public function text( $x, $y, $text, $align = 'left' ) {
		if ( '' === (string) $text ) {
			return;
		}
		if ( 'right' === $align ) {
			$x -= $this->width( $text );
		} elseif ( 'center' === $align ) {
			$x -= $this->width( $text ) / 2;
		}
		$base = $y + $this->font[1] * 0.78 / self::MM;
		$s    = str_replace( array( '\\', '(', ')', "\r", "\n" ), array( '\\\\', '\\(', '\\)', '', ' ' ), self::encode( $text ) );
		$this->out( sprintf( 'BT /%s %s Tf %s %s Td (%s) Tj ET', $this->font[0], self::n( $this->font[1] ), $this->x( $x ), $this->y( $base ), $s ) );
	}

	/**
	 * Rectangle.
	 *
	 * @param float  $x     mm.
	 * @param float  $y     mm.
	 * @param float  $w     mm.
	 * @param float  $h     mm.
	 * @param string $style S (stroke), F (fill) or B (both).
	 */
	public function rect( $x, $y, $w, $h, $style = 'S' ) {
		$op = array(
			'S' => 'S',
			'F' => 'f',
			'B' => 'B',
		);
		$this->out( sprintf( '%s %s %s %s re %s', $this->x( $x ), $this->y( $y + $h ), self::n( $w * self::MM ), self::n( $h * self::MM ), isset( $op[ $style ] ) ? $op[ $style ] : 'S' ) );
	}

	/**
	 * Line.
	 *
	 * @param float $x1    mm.
	 * @param float $y1    mm.
	 * @param float $x2    mm.
	 * @param float $y2    mm.
	 * @param float $width Line width in mm.
	 */
	public function line( $x1, $y1, $x2, $y2, $width = 0.2 ) {
		$this->out( sprintf( '%s w %s %s m %s %s l S', self::n( $width * self::MM ), $this->x( $x1 ), $this->y( $y1 ), $this->x( $x2 ), $this->y( $y2 ) ) );
	}

	/**
	 * Image from a GD resource, scaled into the box (keeps the aspect ratio, centered).
	 *
	 * @param GdImage|resource $img GD image.
	 * @param float            $x   mm.
	 * @param float            $y   mm.
	 * @param float            $w   Box width in mm.
	 * @param float            $h   Box height in mm.
	 */
	public function image( $img, $x, $y, $w, $h ) {
		$pw  = imagesx( $img );
		$ph  = imagesy( $img );
		if ( ! imageistruecolor( $img ) ) {
			imagepalettetotruecolor( $img );
		}
		$rgb = '';
		for ( $j = 0; $j < $ph; $j++ ) {
			for ( $i = 0; $i < $pw; $i++ ) {
				$c = imagecolorat( $img, $i, $j );
				if ( 0 === ( $c & 0x7F000000 ) ) {
					$rgb .= chr( ( $c >> 16 ) & 0xFF ) . chr( ( $c >> 8 ) & 0xFF ) . chr( $c & 0xFF );
					continue;
				}
				// Transparent pixels become white.
				$a    = ( ( $c >> 24 ) & 0x7F ) / 127;
				$r    = ( $c >> 16 ) & 0xFF;
				$g    = ( $c >> 8 ) & 0xFF;
				$b    = $c & 0xFF;
				$rgb .= chr( (int) round( $r + ( 255 - $r ) * $a ) ) . chr( (int) round( $g + ( 255 - $g ) * $a ) ) . chr( (int) round( $b + ( 255 - $b ) * $a ) );
			}
		}
		$this->images[] = array( $pw, $ph, gzcompress( $rgb, 6 ) );
		$scale          = min( $w / $pw, $h / $ph );
		$dw             = $pw * $scale;
		$dh             = $ph * $scale;
		$dx             = $x + ( $w - $dw ) / 2;
		$dy             = $y + ( $h - $dh ) / 2;
		$this->out( sprintf( 'q %s 0 0 %s %s %s cm /Im%d Do Q', self::n( $dw * self::MM ), self::n( $dh * self::MM ), $this->x( $dx ), $this->y( $dy + $dh ), count( $this->images ) ) );
	}

	/**
	 * The PDF document.
	 *
	 * @param string $title Title.
	 * @return string
	 */
	public function output( $title = '' ) {
		if ( ! $this->pages ) {
			$this->add_page();
		}
		$objs   = array();
		$objs[] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objs[] = ''; // Pages, filled below.
		$objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$xobj   = '';
		foreach ( $this->images as $i => $img ) {
			$objs[] = "<< /Type /XObject /Subtype /Image /Width {$img[0]} /Height {$img[1]} /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter /FlateDecode /Length " . strlen( $img[2] ) . " >>\nstream\n" . $img[2] . "\nendstream";
			$xobj  .= '/Im' . ( $i + 1 ) . ' ' . count( $objs ) . ' 0 R ';
		}
		$res  = '<< /Font << /F1 3 0 R /F2 4 0 R >>' . ( $xobj ? ' /XObject << ' . $xobj . '>>' : '' ) . ' >>';
		$kids = array();
		$w    = self::n( $this->size[0] * self::MM );
		$h    = self::n( $this->size[1] * self::MM );
		foreach ( $this->pages as $content ) {
			$data   = gzcompress( $content, 6 );
			$objs[] = '<< /Length ' . strlen( $data ) . " /Filter /FlateDecode >>\nstream\n" . $data . "\nendstream";
			$cid    = count( $objs );
			$objs[] = "<< /Type /Page /Parent 2 0 R /MediaBox [0 0 $w $h] /Resources $res /Contents $cid 0 R >>";
			$kids[] = count( $objs ) . ' 0 R';
		}
		$objs[1] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';
		$objs[]  = '<< /Producer (RM24 Paket-Label for Swiss Post) /Title (' . str_replace( array( '\\', '(', ')' ), array( '\\\\', '\\(', '\\)' ), self::encode( $title ) ) . ') >>';
		$info    = count( $objs );

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objs as $i => $obj ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= ( $i + 1 ) . " 0 obj\n" . $obj . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= 'xref' . "\n0 " . ( count( $objs ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $o ) {
			$pdf .= sprintf( "%010d 00000 n \n", $o );
		}
		$pdf .= 'trailer' . "\n<< /Size " . ( count( $objs ) + 1 ) . " /Root 1 0 R /Info $info 0 R >>\nstartxref\n$xref\n%%EOF\n";
		return $pdf;
	}
}
