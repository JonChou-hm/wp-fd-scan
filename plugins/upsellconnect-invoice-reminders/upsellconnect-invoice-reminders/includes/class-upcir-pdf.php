<?php
/**
 * Minimal, dependency-free PDF writer (A4, Helvetica / Helvetica-Bold, WinAnsi).
 * Produces real, selectable-text PDFs.
 *
 * @package UpsellConnect_Invoice_Reminders
 */

defined( 'ABSPATH' ) || exit;

class UPCIR_PDF {

	const W = 595.28;
	const H = 841.89;

	/** @var string[] page content streams */
	private $pages = array();
	/** @var int current page index */
	private $cur = -1;

	private static $widths = array(
		'F1' => array( 278,278,355,556,556,889,667,191,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,278,278,584,584,584,556,1015,667,667,722,722,667,611,778,722,278,500,667,556,833,722,778,667,778,722,667,611,722,667,944,667,667,611,278,278,278,469,556,333,556,556,500,556,556,278,556,556,222,222,500,222,833,556,556,556,556,333,500,278,556,500,722,500,500,500,334,260,334,584 ),
		'F2' => array( 278,333,474,556,556,889,722,238,333,333,389,584,278,333,278,278,556,556,556,556,556,556,556,556,556,556,333,333,584,584,584,611,975,722,722,722,722,667,611,778,722,278,556,722,611,833,722,778,667,778,722,667,611,722,667,944,667,667,611,333,278,333,584,556,333,556,611,556,611,556,333,611,611,278,278,556,278,889,611,611,611,611,389,556,333,611,556,778,556,556,500,389,280,389,584 ),
	);

	public function add_page() {
		$this->pages[] = '';
		$this->cur     = count( $this->pages ) - 1;
	}

	public function page_count() {
		return count( $this->pages );
	}

	public function set_page( $i ) {
		$this->cur = (int) $i;
	}

	/** Convert UTF-8 to WinAnsi (cp1252); unknown characters become '?'. */
	public static function encode( $s ) {
		$s = (string) $s;
		if ( function_exists( 'iconv' ) ) {
			$out = @iconv( 'UTF-8', 'CP1252//TRANSLIT', $s );
			if ( false !== $out ) {
				return $out;
			}
		}
		if ( function_exists( 'mb_convert_encoding' ) ) {
			return mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
		}
		return preg_replace( '/[^\x20-\x7E]/', '?', $s );
	}

	/** Width of a UTF-8 string in points. */
	public static function text_width( $s, $size, $bold = false ) {
		$enc = self::encode( $s );
		$tab = self::$widths[ $bold ? 'F2' : 'F1' ];
		$w   = 0;
		$len = strlen( $enc );
		for ( $i = 0; $i < $len; $i++ ) {
			$c  = ord( $enc[ $i ] );
			$w += ( $c >= 32 && $c <= 126 ) ? $tab[ $c - 32 ] : 556;
		}
		return $w * $size / 1000;
	}

	/** Split text into lines that fit $max_w points. */
	public static function wrap( $s, $size, $max_w, $bold = false ) {
		$lines = array();
		foreach ( preg_split( "/\r\n|\r|\n/", (string) $s ) as $para ) {
			$words = preg_split( '/\s+/', trim( $para ) );
			$line  = '';
			foreach ( $words as $word ) {
				$try = '' === $line ? $word : $line . ' ' . $word;
				if ( '' !== $line && self::text_width( $try, $size, $bold ) > $max_w ) {
					$lines[] = $line;
					$line    = $word;
				} else {
					$line = $try;
				}
			}
			$lines[] = $line;
		}
		return $lines;
	}

	private static function esc( $s ) {
		return str_replace( array( '\\', '(', ')', "\r", "\n" ), array( '\\\\', '\\(', '\\)', '', '' ), self::encode( $s ) );
	}

	private static function rgb( $hex ) {
		$hex = ltrim( (string) $hex, '#' );
		if ( 3 === strlen( $hex ) ) {
			$hex = $hex[0] . $hex[0] . $hex[1] . $hex[1] . $hex[2] . $hex[2];
		}
		if ( ! preg_match( '/^[0-9a-fA-F]{6}$/', $hex ) ) {
			$hex = '000000';
		}
		return sprintf( '%.3F %.3F %.3F', hexdec( substr( $hex, 0, 2 ) ) / 255, hexdec( substr( $hex, 2, 2 ) ) / 255, hexdec( substr( $hex, 4, 2 ) ) / 255 );
	}

	/**
	 * Draw text. $y is measured from the TOP of the page (baseline).
	 * $align: left|right|center (x is the anchor point).
	 */
	public function text( $x, $y, $s, $size = 10, $bold = false, $color = '#222222', $align = 'left' ) {
		if ( 'right' === $align ) {
			$x -= self::text_width( $s, $size, $bold );
		} elseif ( 'center' === $align ) {
			$x -= self::text_width( $s, $size, $bold ) / 2;
		}
		$this->pages[ $this->cur ] .= sprintf(
			"BT %s rg /%s %.2F Tf %.2F %.2F Td (%s) Tj ET\n",
			self::rgb( $color ),
			$bold ? 'F2' : 'F1',
			$size,
			$x,
			self::H - $y,
			self::esc( $s )
		);
	}

	/** Filled rectangle; $y = top edge from top of page. */
	public function rect( $x, $y, $w, $h, $color ) {
		$this->pages[ $this->cur ] .= sprintf( "%s rg %.2F %.2F %.2F %.2F re f\n", self::rgb( $color ), $x, self::H - $y - $h, $w, $h );
	}

	public function line( $x1, $y1, $x2, $y2, $color = '#dddddd', $width = 0.6 ) {
		$this->pages[ $this->cur ] .= sprintf( "%s RG %.2F w %.2F %.2F m %.2F %.2F l S\n", self::rgb( $color ), $width, $x1, self::H - $y1, $x2, self::H - $y2 );
	}

	/** Build the PDF file as a binary string. */
	public function output( $title = 'Invoice' ) {
		$objs   = array();
		$objs[] = '<< /Type /Catalog /Pages 2 0 R >>';
		$objs[] = ''; // pages, filled below.
		$objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';
		$objs[] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>';
		$kids   = array();
		foreach ( $this->pages as $content ) {
			$stream = function_exists( 'gzcompress' ) ? gzcompress( $content ) : $content;
			$filter = function_exists( 'gzcompress' ) ? ' /Filter /FlateDecode' : '';
			$objs[] = '<< /Length ' . strlen( $stream ) . $filter . " >>\nstream\n" . $stream . "\nendstream";
			$cid    = count( $objs );
			$objs[] = sprintf( '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 %.2F %.2F] /Resources << /Font << /F1 3 0 R /F2 4 0 R >> >> /Contents %d 0 R >>', self::W, self::H, $cid );
			$kids[] = count( $objs ) . ' 0 R';
		}
		$objs[1] = '<< /Type /Pages /Kids [' . implode( ' ', $kids ) . '] /Count ' . count( $kids ) . ' >>';
		$objs[]  = '<< /Title (' . self::esc( $title ) . ') /Producer (UpsellConnect Invoice & Payment Reminders) >>';
		$info_id = count( $objs );

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = array();
		foreach ( $objs as $i => $body ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= ( $i + 1 ) . " 0 obj\n" . $body . "\nendobj\n";
		}
		$xref = strlen( $pdf );
		$pdf .= "xref\n0 " . ( count( $objs ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( $offsets as $off ) {
			$pdf .= sprintf( "%010d 00000 n \n", $off );
		}
		$pdf .= 'trailer << /Size ' . ( count( $objs ) + 1 ) . ' /Root 1 0 R /Info ' . $info_id . " 0 R >>\nstartxref\n" . $xref . "\n%%EOF";
		return $pdf;
	}
}
