<?php
/**
 * Gerador de PDF A4 nativo para relatórios do plugin.
 * Não requer bibliotecas de terceiros.
 *
 * @package i9_Monitoramento_Cliques
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Monitoramento_Cliques_Universal_PDF' ) ) {
	/**
	 * Classe para geração de PDF em formato A4.
	 */
	final class Monitoramento_Cliques_Universal_PDF {

	private $pages   = [];
	private $stream  = '';
	private $y       = 0;
	private $images  = [];
	private $W       = 595.28;
	private $H       = 841.89;
	private $navy    = [ 28, 38, 50 ];
	private $pink    = [ 177, 30, 106 ];
	private $gray    = [ 100, 111, 125 ];
	private $brand   = '';

	public function __construct( $brand = '' ) {
		$this->brand = trim( (string) $brand ) ?: __( 'Monitoramento de Cliques', 'i9-monitoramento-de-cliques' );
		$this->page();
	}

	private function cmd( $s ) {
		$this->stream .= $s . "\n";
	}

	private function col( $rgb, $stroke = false ) {
		$a = array_map( fn( $v ) => sprintf( '%.3f', $v / 255 ), $rgb );
		$this->cmd( implode( ' ', $a ) . ( $stroke ? ' RG' : ' rg' ) );
	}

	public function rect( $x, $y, $w, $h, $rgb ) {
		$this->col( $rgb );
		$this->cmd( sprintf( '%.2f %.2f %.2f %.2f re f', $x, $this->H - $y - $h, $w, $h ) );
	}

	public function line( $x1, $y1, $x2, $y2, $rgb = [ 225, 229, 234 ] ) {
		$this->col( $rgb, true );
		$this->cmd( sprintf( '%.2f %.2f m %.2f %.2f l S', $x1, $this->H - $y1, $x2, $this->H - $y2 ) );
	}

	private function enc( $s ) {
		$s = html_entity_decode( (string) $s, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$s = preg_replace( '/[\x00-\x1F\x7F]/u', ' ', $s );
		$s = str_replace(
			[ "\u{2013}", "\u{2014}", "\u{2018}", "\u{2019}", "\u{201C}", "\u{201D}", "\u{2022}" ],
			[ '-', '-', '\'', '\'', '"', '"', '-' ],
			$s
		);

		if ( function_exists( 'iconv' ) ) {
			$out = @iconv( 'UTF-8', 'Windows-1252//TRANSLIT//IGNORE', $s );
		} elseif ( function_exists( 'mb_convert_encoding' ) ) {
			$out = @mb_convert_encoding( $s, 'Windows-1252', 'UTF-8' );
		} else {
			$out = preg_replace( '/[^\x20-\x7E\xA0-\xFF]/', '?', $s );
		}

		return str_replace( [ '\\', '(', ')' ], [ '\\\\', '\\(', '\\)' ], $out === false ? '' : $out );
	}

	public function txt( $x, $y, $s, $size = 10, $rgb = null, $bold = false ) {
		$this->col( $rgb ?: $this->navy );
		$this->cmd( 'BT /' . ( $bold ? 'F2' : 'F1' ) . ' ' . sprintf( '%.2f', $size ) . ' Tf 1 0 0 1 ' . sprintf( '%.2f %.2f', $x, $this->H - $y ) . ' Tm (' . $this->enc( $s ) . ') Tj ET' );
	}

	public function wrap( $s, $max, $size = 9 ) {
		$words   = preg_split( '/\s+/u', trim( (string) $s ) );
		$lines   = [];
		$current = '';
		$limit   = max( 6, (int) floor( $max / ( $size * 0.51 ) ) );

		foreach ( $words as $word ) {
			if ( $word === '' ) {
				continue;
			}
			while ( strlen( $this->enc( $word ) ) > $limit ) {
				if ( $current !== '' ) {
					$lines[] = $current;
					$current = '';
				}
				$lines[] = ( function_exists( 'iconv_substr' ) ? iconv_substr( $word, 0, $limit - 1, 'UTF-8' ) : substr( $word, 0, $limit - 1 ) ) . '-';
				$word    = ( function_exists( 'iconv_substr' ) ? iconv_substr( $word, $limit - 1, null, 'UTF-8' ) : substr( $word, $limit - 1 ) );
			}
			$candidate = trim( $current . ' ' . $word );
			if ( strlen( $this->enc( $candidate ) ) > $limit && $current !== '' ) {
				$lines[] = $current;
				$current = $word;
			} else {
				$current = $candidate;
			}
		}

		if ( $current !== '' ) {
			$lines[] = $current;
		}

		return $lines ?: [ '-' ];
	}

	public function para( $x, $y, $s, $width, $size = 9, $line = 14, $rgb = null, $max = 0 ) {
		$lines = $this->wrap( $s, $width, $size );
		if ( $max ) {
			$lines = array_slice( $lines, 0, $max );
		}
		foreach ( $lines as $i => $l ) {
			$this->txt( $x, $y + $i * $line, $l, $size, $rgb );
		}
		return count( $lines ) * $line;
	}

	public function imageJpeg( $path, $x, $y, $w, $h ) {
		$data = @file_get_contents( $path );
		$info = @getimagesize( $path );
		if ( ! $data || ! $info || $info[2] !== IMAGETYPE_JPEG ) {
			return;
		}
		$key = 'Im' . ( count( $this->images ) + 1 );
		$this->images[ $key ] = [
			'data' => $data,
			'w'    => $info[0],
			'h'    => $info[1],
		];
		$this->cmd( 'q ' . sprintf( '%.2f 0 0 %.2f %.2f %.2f', $w, $h, $x, $this->H - $y - $h ) . ' cm /' . $key . ' Do Q' );
	}

	public function imagePng( $path, $x, $y, $w, $h ) {
		if ( ! function_exists( 'imagecreatefrompng' ) || ! function_exists( 'gzcompress' ) ) {
			return;
		}
		$img = @imagecreatefrompng( $path );
		if ( ! $img ) {
			return;
		}
		if ( function_exists( 'imagepalettetotruecolor' ) && ! imageistruecolor( $img ) ) {
			imagepalettetotruecolor( $img );
		}
		$width  = imagesx( $img );
		$height = imagesy( $img );
		if ( ! $width || ! $height ) {
			imagedestroy( $img );
			return;
		}

		$rgb   = '';
		$alpha = '';
		for ( $yy = 0; $yy < $height; $yy++ ) {
			for ( $xx = 0; $xx < $width; $xx++ ) {
				$rgba    = imagecolorat( $img, $xx, $yy );
				$r       = ( $rgba >> 16 ) & 0xFF;
				$g       = ( $rgba >> 8 ) & 0xFF;
				$b       = $rgba & 0xFF;
				$a       = ( $rgba & 0x7F000000 ) >> 24;
				$rgb    .= chr( $r ) . chr( $g ) . chr( $b );
				$opacity = 255 - (int) round( $a * 255 / 127 );
				if ( $opacity < 0 ) {
					$opacity = 0;
				} elseif ( $opacity > 255 ) {
					$opacity = 255;
				}
				$alpha .= chr( $opacity );
			}
		}
		imagedestroy( $img );

		$key = 'Im' . ( count( $this->images ) + 1 );
		$this->images[ $key ] = [
			'data'  => gzcompress( $rgb ),
			'alpha' => gzcompress( $alpha ),
			'w'     => $width,
			'h'     => $height,
			'flate' => true,
		];
		$this->cmd( 'q ' . sprintf( '%.2f 0 0 %.2f %.2f %.2f', $w, $h, $x, $this->H - $y - $h ) . ' cm /' . $key . ' Do Q' );
	}

	public function page() {
		if ( $this->stream !== '' ) {
			$this->pages[] = $this->stream;
		}
		$this->stream = '';
		$this->y      = 105;
		$this->rect( 0, 0, $this->W, 9, $this->pink );
		$this->line( 42, 799, 553, 799 );
		$this->txt( 42, 816, substr( $this->brand, 0, 65 ) . '  /  MONITORAMENTO DE CLIQUES', 8, $this->gray, true );
		$this->txt( 498, 816, 'RELATÓRIO', 8, $this->gray, true );
	}

	public function need( $height ) {
		if ( $this->y + $height > 785 ) {
			$this->page();
		}
	}

	public function section( $title, $subtitle = '', $minContent = 55 ) {
		$this->y += 10;
		$this->need( 54 + $minContent );
		$this->txt( 42, $this->y, $title, 14, $this->navy, true );
		$this->y += 12;
		if ( $subtitle ) {
			$this->txt( 42, $this->y + 7, $subtitle, 8, $this->gray );
			$this->y += 17;
		}
		$this->line( 42, $this->y + 12, 553, $this->y + 12 );
		$this->y += 29;
	}

	public function intro( $site, $from, $to, $type, $logo, $brand ) {
		$this->rect( 0, 9, $this->W, 218, [ 248, 247, 249 ] );
		$header_x = 43;
		if ( $logo && is_readable( $logo ) ) {
			$info = @getimagesize( $logo );
			if ( $info && $info[0] > 0 && $info[1] > 0 ) {
				$ratio = min( 88 / $info[0], 73 / $info[1] );
				$w     = $info[0] * $ratio;
				$h     = $info[1] * $ratio;
				if ( ( $info[2] ?? null ) === IMAGETYPE_PNG ) {
					$this->imagePng( $logo, 43 + ( 88 - $w ) / 2, 23 + ( 73 - $h ) / 2, $w, $h );
				} else {
					$this->imageJpeg( $logo, 43 + ( 88 - $w ) / 2, 23 + ( 73 - $h ) / 2, $w, $h );
				}
				$header_x = 145;
			}
		}
		$this->txt( $header_x, 49, substr( $brand, 0, 58 ), 11, $this->navy, true );
		$this->txt( $header_x, 66, 'RELATÓRIOS DE PERFORMANCE DIGITAL', 8, $this->pink, true );
		$this->txt( 42, 153, 'MONITORAMENTO DE CLIQUES', 22, $this->navy, true );
		$from_label = ( strlen( $from ) >= 10 ) ? substr( $from, 8, 2 ) . '/' . substr( $from, 5, 2 ) . '/' . substr( $from, 0, 4 ) : $from;
		$to_label   = ( strlen( $to ) >= 10 ) ? substr( $to, 8, 2 ) . '/' . substr( $to, 5, 2 ) . '/' . substr( $to, 0, 4 ) : $to;
		$this->txt( 42, 180, $type . '  |  ' . $from_label . ' a ' . $to_label, 10, $this->gray );
		$this->txt( 42, 204, 'Site: ' . $site, 9, $this->navy );
		$this->y = 252;
	}

	public function metrics( $total, $buttons, $pages, $leader, $internal = 0, $external = 0 ) {
		$items = [
			[ 'CLIQUES', $total ],
			[ 'BOTÕES / LINKS', $buttons ],
			[ 'PÁGINAS', $pages ],
			[ 'CATEGORIA LÍDER', $leader ],
			[ 'DESTINOS INTERNOS', $internal ],
			[ 'DESTINOS EXTERNOS', $external ],
		];
		foreach ( $items as $i => $item ) {
			$x = 42 + ( $i % 2 ) * 262;
			$y = $this->y + floor( $i / 2 ) * 79;
			$this->rect( $x, $y, 250, 69, [ 246, 247, 249 ] );
			$this->rect( $x, $y, 4, 69, $this->pink );
			$this->txt( $x + 15, $y + 20, $item[0], 8, $this->gray, true );
			$this->txt( $x + 15, $y + 47, (string) $item[1], $i === 3 ? 12 : 21, $this->navy, true );
		}
		$this->y += 244;
	}

	public function bars( $rows, $total, $labels ) {
		$this->section( 'Distribuição por categoria', '', min( 5, count( $rows ) ) * 39 + 26 );
		if ( ! $rows ) {
			$this->txt( 42, $this->y, 'Sem cliques registrados no período.', 10, $this->gray );
			$this->y += 30;
			return;
		}
		foreach ( $rows as $r ) {
			$this->need( 42 );
			$pct = $total ? round( $r->total / $total * 100 ) : 0;
			$this->txt( 42, $this->y, $labels[ $r->category ] ?? $r->category, 10, $this->navy, true );
			$this->txt( 467, $this->y, $r->total . '  (' . $pct . '%)', 9, $this->gray );
			$this->rect( 42, $this->y + 10, 510, 8, [ 233, 235, 239 ] );
			if ( $pct ) {
				$this->rect( 42, $this->y + 10, 510 * $pct / 100, 8, $this->pink );
			}
			$this->y += 39;
		}
		$this->y += 34;
	}

	public function dailyChart( $rows, $from, $to ) {
		$this->section( 'Evolução diária dos cliques', 'Eventos registrados por dia no período selecionado', 190 );
		$this->need( 202 );
		$values = [];
		foreach ( $rows as $r ) {
			$values[ $r->day ] = (int) $r->total;
		}
		$start = strtotime( $from );
		$end   = strtotime( $to );
		$days  = [];
		for ( $d = $start; $d <= $end && count( $days ) < 2000; $d += 86400 ) {
			$days[] = gmdate( 'Y-m-d', $d );
		}
		if ( ! $days ) {
			$this->txt( 42, $this->y + 25, 'Sem dados para o período.', 9, $this->gray );
			$this->y += 55;
			return;
		}
		$max = 1;
		foreach ( $days as $d ) {
			$max = max( $max, $values[ $d ] ?? 0 );
		}
		$x0 = 53;
		$x1 = 545;
		$y0 = $this->y + 145;
		$y1 = $this->y + 18;
		for ( $i = 0; $i <= 4; $i++ ) {
			$yy = $y0 - ( $y0 - $y1 ) * $i / 4;
			$this->line( $x0, $yy, $x1, $yy, [ 230, 233, 238 ] );
			$this->txt( 42, $yy + 3, (string) round( $max * $i / 4 ), 7, $this->gray );
		}
		$n    = count( $days );
		$prev = null;
		foreach ( $days as $i => $d ) {
			$x = $x0 + ( $x1 - $x0 ) * ( $n === 1 ? 0.5 : $i / ( $n - 1 ) );
			$y = $y0 - ( ( $values[ $d ] ?? 0 ) / $max ) * ( $y0 - $y1 );
			if ( $prev ) {
				$this->line( $prev[0], $prev[1], $x, $y, $this->pink );
			}
			$prev = [ $x, $y ];
		}
		$from_label = ( strlen( $from ) >= 10 ) ? substr( $from, 8, 2 ) . '/' . substr( $from, 5, 2 ) . '/' . substr( $from, 0, 4 ) : $from;
		$to_label   = ( strlen( $to ) >= 10 ) ? substr( $to, 8, 2 ) . '/' . substr( $to, 5, 2 ) . '/' . substr( $to, 0, 4 ) : $to;
		$this->txt( $x0, $y0 + 19, $from_label, 8, $this->gray );
		$this->txt( $x1 - 58, $y0 + 19, $to_label, 8, $this->gray );
		$this->y += 195;
	}

	public function hourlyChart( $rows ) {
		$this->section( 'Cliques por horário', 'Distribuição das interações de 00h a 23h (horário do site)', 190 );
		$this->need( 205 );
		$values = array_fill( 0, 24, 0 );
		foreach ( $rows as $r ) {
			$values[ (int) $r->hour ] = (int) $r->total;
		}
		$max    = max( 1, max( $values ) );
		$x0     = 52;
		$bottom = $this->y + 155;
		$top    = $this->y + 12;
		$width  = 492 / 24;
		for ( $i = 0; $i <= 4; $i++ ) {
			$yy = $bottom - ( $bottom - $top ) * $i / 4;
			$this->line( $x0, $yy, 550, $yy, [ 231, 233, 238 ] );
			$this->txt( 42, $yy + 2, (string) round( $max * $i / 4 ), 7, $this->gray );
		}
		foreach ( $values as $h => $v ) {
			$height = $v / $max * ( $bottom - $top );
			$x      = $x0 + $h * $width + 2;
			if ( $height > 0 ) {
				$this->rect( $x, $bottom - $height, $width - 5, $height, $this->pink );
			}
			if ( $h % 3 === 0 ) {
				$this->txt( $x, $bottom + 17, sprintf( '%02dh', $h ), 7, $this->gray );
			}
		}
		$peak  = max( $values );
		$hours = [];
		if ( $peak ) {
			foreach ( $values as $h => $v ) {
				if ( $v === $peak ) {
					$hours[] = sprintf( '%02dh', $h );
				}
			}
		}
		$this->txt( 42, $bottom + 38, $peak ? 'Maior volume: ' . implode( ', ', $hours ) . ' (' . $peak . ' cliques)' : 'Sem cliques no período.', 9, $this->navy, true );
		$this->y += 220;
	}

	public function table( $title, $headers, $rows, $widths, $maxRows = 0 ) {
		$this->section( $title, '', 85 );
		$x0    = 42;
		$count = 0;
		$this->tableHeader( $headers, $widths );
		foreach ( $rows as $r ) {
			if ( $maxRows && $count >= $maxRows ) {
				break;
			}
			$values   = array_values( $r );
			$lineSets = [];
			$height   = 29;
			foreach ( $values as $i => $value ) {
				$lines        = $this->wrap( (string) $value, $widths[ $i ] - 12, 8 );
				$lineSets[ $i ] = array_slice( $lines, 0, 4 );
				$height       = max( $height, 12 + count( $lineSets[ $i ] ) * 11 );
			}
			if ( $this->y + $height > 785 ) {
				$this->page();
				$this->txt( 42, $this->y + 12, $title . ' (continuação)', 12, $this->navy, true );
				$this->y += 43;
				$this->tableHeader( $headers, $widths );
			}
			if ( $count % 2 === 0 ) {
				$this->rect( 42, $this->y, 511, $height, [ 248, 249, 250 ] );
			}
			$x = $x0;
			foreach ( $lineSets as $i => $lines ) {
				foreach ( $lines as $j => $s ) {
					$this->txt( $x + 6, $this->y + 15 + $j * 11, $s, 8, $i === 0 ? $this->navy : $this->gray, $i === 0 );
				}
				$x += $widths[ $i ];
			}
			$this->y += $height;
			$count++;
		}
		if ( ! $count ) {
			$this->txt( 42, $this->y + 16, 'Nenhum registro no período selecionado.', 9, $this->gray );
			$this->y += 32;
		}
		$this->y += 34;
	}

	private function tableHeader( $headers, $widths ) {
		$this->rect( 42, $this->y, 511, 27, $this->navy );
		$x = 42;
		foreach ( $headers as $i => $h ) {
			$this->txt( $x + 6, $this->y + 18, strtoupper( $h ), 7, [ 255, 255, 255 ], true );
			$x += $widths[ $i ];
		}
		$this->y += 27;
	}

	public function note( $title, $body ) {
		$this->need( 100 );
		$this->rect( 42, $this->y, 511, 86, [ 248, 247, 249 ] );
		$this->rect( 42, $this->y, 4, 86, $this->pink );
		$this->txt( 56, $this->y + 20, $title, 11, $this->navy, true );
		$this->para( 56, $this->y + 37, $body, 478, 9, 13, $this->gray, 3 );
		$this->y += 120;
	}

	public function output( $filename ) {
		if ( $this->stream !== '' ) {
			$this->pages[] = $this->stream;
		}
		$objects = [];
		$add     = function( $s ) use ( &$objects ) {
			$objects[] = $s;
			return count( $objects );
		};
		$catalog = $add( '' );
		$pagesId = $add( '' );
		$font1   = $add( '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>' );
		$font2   = $add( '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica-Bold /Encoding /WinAnsiEncoding >>' );
		$imgRefs = [];

		foreach ( $this->images as $name => $img ) {
			$data   = $img['data'];
			$mask   = '';
			$filter = '/DCTDecode';
			if ( ! empty( $img['flate'] ) ) {
				$filter = '/FlateDecode';
				$a      = $img['alpha'];
				$maskId = $add( '<< /Type /XObject /Subtype /Image /Width ' . $img['w'] . ' /Height ' . $img['h'] . ' /ColorSpace /DeviceGray /BitsPerComponent 8 /Filter /FlateDecode /Length ' . strlen( $a ) . " >>\nstream\n" . $a . "\nendstream" );
				$mask   = ' /SMask ' . $maskId . ' 0 R';
			}
			$imgRefs[ $name ] = $add( '<< /Type /XObject /Subtype /Image /Width ' . $img['w'] . ' /Height ' . $img['h'] . ' /ColorSpace /DeviceRGB /BitsPerComponent 8 /Filter ' . $filter . $mask . ' /Length ' . strlen( $data ) . " >>\nstream\n" . $data . "\nendstream" );
		}

		$kids = [];
		foreach ( $this->pages as $stream ) {
			$contentId = $add( '<< /Length ' . strlen( $stream ) . " >>\nstream\n" . $stream . "endstream" );
			$xobjs     = '';
			foreach ( $imgRefs as $name => $id ) {
				$xobjs .= '/' . $name . ' ' . $id . ' 0 R ';
			}
			$resources = '<< /Font << /F1 ' . $font1 . ' 0 R /F2 ' . $font2 . ' 0 R >> /XObject << ' . $xobjs . '>> >>';
			$kids[]    = $add( '<< /Type /Page /Parent ' . $pagesId . ' 0 R /MediaBox [0 0 595.28 841.89] /Resources ' . $resources . ' /Contents ' . $contentId . ' 0 R >>' );
		}

		$objects[ $pagesId - 1 ] = '<< /Type /Pages /Count ' . count( $kids ) . ' /Kids [' . implode( ' ', array_map( fn( $id ) => $id . ' 0 R', $kids ) ) . '] >>';
		$objects[ $catalog - 1 ] = '<< /Type /Catalog /Pages ' . $pagesId . ' 0 R >>';

		$pdf     = "%PDF-1.4\n%\xE2\xE3\xCF\xD3\n";
		$offsets = [ 0 ];
		foreach ( $objects as $i => $o ) {
			$offsets[] = strlen( $pdf );
			$pdf      .= ( $i + 1 ) . " 0 obj\n" . $o . "\nendobj\n";
		}
		$start = strlen( $pdf );
		$pdf  .= "xref\n0 " . ( count( $objects ) + 1 ) . "\n0000000000 65535 f \n";
		foreach ( array_slice( $offsets, 1 ) as $o ) {
			$pdf .= sprintf( '%010d 00000 n ', $o ) . "\n";
		}
		$pdf .= 'trailer << /Size ' . ( count( $objects ) + 1 ) . ' /Root ' . $catalog . " 0 R >>\nstartxref\n" . $start . "\n%%EOF";

		nocache_headers();
		header( 'Content-Type: application/pdf' );
		header( 'Content-Disposition: attachment; filename="' . sanitize_file_name( $filename ) . '"' );
		header( 'Content-Length: ' . strlen( $pdf ) );
		echo $pdf; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
		exit;
	}
}

// Retrocompatibilidade interna com versões anteriores.
class_alias( 'Monitoramento_Cliques_Universal_PDF', 'SMC_PDF' );
}
