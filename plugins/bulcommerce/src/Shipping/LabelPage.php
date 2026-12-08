<?php
/**
 * Resizes the page of a courier label PDF around the label itself.
 *
 * Some couriers return the label as a small block drawn in a corner of an A4
 * sheet – or, for a shipment of several parcels, one block per parcel side by
 * side. When a page draws only such forms (the labels) this gives each its own
 * page the size of the form with a small margin printers need – or places it
 * at the top of a 10 × 15 cm page – with an incremental update that draws the
 * same forms on the new pages: the courier's content (barcode, texts) is not touched.
 * Any PDF that does not have that simple shape is returned unchanged.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Shipping;

final class LabelPage {

	public const ORIGINAL = 'a4';
	public const LABEL    = 'label';
	public const A6       = 'a6';

	private const MARGIN = 8.5; // 3 mm, outside what most printers cannot print

	private const A6_SIZE = array( 283.46, 425.2 ); // 100 × 150 mm

	/** @return array<string,string> */
	public static function formats(): array {
		return array(
			self::LABEL    => __( 'Only the waybill (10 × 9 cm)', 'bulcommerce' ),
			self::A6       => __( 'Label 10 × 15 cm (label printer)', 'bulcommerce' ),
			self::ORIGINAL => __( 'A4 sheet, as the courier sends it', 'bulcommerce' ),
		);
	}

	public static function fit( string $pdf, string $format ): string {
		if ( self::ORIGINAL === $format || ! isset( self::formats()[ $format ] ) || ! str_starts_with( $pdf, '%PDF' ) ) {
			return $pdf;
		}
		$trailer = self::trailer( $pdf );
		if ( ! $trailer ) {
			return $pdf; // cross-reference streams or an unreadable file
		}
		preg_match_all( '/(?<![\d])(\d+) 0 obj\s*<<(?:(?!endobj).)*?\/Type\s*\/Page(?![a-zA-Z])/s', $pdf, $found );
		$pages = array_values( array_unique( array_map( 'intval', $found[1] ) ) );
		if ( ! $pages ) {
			return $pdf;
		}
		$update = array();
		$next   = $trailer['size'];
		$added  = array(); // page => pages added after it (one per further label)
		foreach ( $pages as $number ) {
			$page   = self::object( $pdf, $number );
			$labels = null === $page ? null : self::labels( $pdf, $page );
			if ( ! $labels ) {
				return $pdf;
			}
			foreach ( $labels as $i => $label ) {
				$w = $label['width'];
				$h = $label['height'];
				if ( self::A6 === $format ) {
					[ $page_w, $page_h ] = self::A6_SIZE;
					$scale = min( 1, ( $page_w - 2 * self::MARGIN ) / $w, ( $page_h - 2 * self::MARGIN ) / $h );
					$x     = ( $page_w - $w * $scale ) / 2;
					$y     = $page_h - self::MARGIN - $h * $scale; // at the top
				} else {
					$scale  = 1;
					$page_w = $w + 2 * self::MARGIN;
					$page_h = $h + 2 * self::MARGIN;
					$x      = self::MARGIN;
					$y      = self::MARGIN;
				}
				// A single label: the whole page drawn again, moved so the label sits at (x, y) - the form
				// and anything the courier wrote beside it. Several: each form on a page of its own,
				// which is only safe because a sheet like that draws nothing else (see labels()).
				$whole   = 1 === count( $labels ) ? self::whole_page( $pdf, $page ) : null;
				if ( null !== $whole ) {
					$left    = $label['e'] + $label['min_x'] * $label['a'];
					$bottom  = $label['f'] + $label['min_y'] * $label['d'];
					$content = sprintf( "q %.4F 0 0 %.4F %.2F %.2F cm\n%s\nQ", $scale, $scale, $x - $scale * $left, $y - $scale * $bottom, $whole );
				} else {
					// The form drawn again: its box origin moved to (x, y), scaled if needed.
					$a       = $label['a'] * $scale;
					$d       = $label['d'] * $scale;
					$content = sprintf( 'q %.4F 0 0 %.4F %.2F %.2F cm /%s Do Q', $a, $d, $x - $label['min_x'] * $a, $y - $label['min_y'] * $d, $label['name'] );
				}
				$contents          = $next++;
				$update[ $contents ] = '<< /Length ' . strlen( $content ) . " >>\nstream\n" . $content . "\nendstream";
				$media             = sprintf( '[0 0 %.2F %.2F]', $page_w, $page_h );
				$dict              = (string) preg_replace( '/\/(MediaBox|CropBox|TrimBox|BleedBox|ArtBox)\s*\[[^\]]*\]/', '', $page );
				$dict              = (string) preg_replace( '/\/Contents\s+(\d+ 0 R|\[[^\]]*\])/', '/Contents ' . $contents . ' 0 R', $dict );
				$dict              = (string) preg_replace( '/<<\s*/', '<< /MediaBox ' . $media . ' /CropBox ' . $media . ' ', $dict, 1 );
				if ( 0 === $i ) {
					$update[ $number ] = $dict;
				} else {
					// A page of its own: nothing that belonged to the sheet's position (links, structure).
					$dict               = (string) preg_replace( '/\/(Annots|StructParents)\s*(\d+ 0 R|\[[^\]]*\]|\d+)/', '', $dict );
					$extra              = $next++;
					$update[ $extra ]   = $dict;
					$added[ $number ][] = $extra;
				}
			}
		}
		// The pages added for further labels follow their sheet in the page tree.
		foreach ( $added as $number => $extras ) {
			$page = self::object( $pdf, $number );
			if ( null === $page || ! preg_match( '/\/Parent\s+(\d+) 0 R/', $page, $pp ) ) {
				return $pdf;
			}
			$parent = (int) $pp[1];
			$tree   = $update[ $parent ] ?? self::object( $pdf, $parent );
			// Only a flat page tree: a nested one would need every level's count changed.
			if ( null === $tree || preg_match( '/\/Parent\s/', $tree ) || ! preg_match( '/\/Count\s+(\d+)/', $tree, $count ) ) {
				return $pdf;
			}
			$refs = implode( ' ', array_map( static fn( $n ) => $n . ' 0 R', array_merge( array( $number ), $extras ) ) );
			$tree = (string) preg_replace( '/(\/Kids\s*\[[^\]]*?)(?<![\d])' . $number . ' 0 R/', '${1}' . $refs, $tree, 1, $done );
			if ( 1 !== $done ) {
				return $pdf;
			}
			$update[ $parent ] = (string) preg_replace( '/\/Count\s+\d+/', '/Count ' . ( (int) $count[1] + count( $extras ) ), $tree, 1 );
		}

		$out     = rtrim( $pdf ) . "\n";
		$offsets = array();
		foreach ( $update as $number => $dict ) {
			$offsets[ $number ] = strlen( $out );
			$out               .= $number . " 0 obj\n" . $dict . "\nendobj\n";
		}
		$xref = strlen( $out );
		$out .= "xref\n0 1\n0000000000 65535 f \n";
		foreach ( $offsets as $number => $offset ) {
			$out .= $number . " 1\n" . sprintf( '%010d 00000 n ', $offset ) . "\n";
		}
		$out .= 'trailer' . "\n<< /Size " . max( $next, $trailer['size'] ) . ' ' . $trailer['entries'] . ' /Prev ' . $trailer['startxref'] . " >>\nstartxref\n" . $xref . "\n%%EOF\n";
		return $out;
	}

	/** @return array{entries:string,size:int,startxref:int}|null */
	private static function trailer( string $pdf ): ?array {
		if ( ! preg_match_all( '/startxref\s+(\d+)\s+%%EOF/', $pdf, $m ) ) {
			return null;
		}
		$startxref = (int) end( $m[1] );
		if ( 'xref' !== substr( $pdf, $startxref, 4 ) ) {
			return null;
		}
		$at = strpos( $pdf, 'trailer', $startxref );
		if ( false === $at || ! preg_match( '/trailer\s*<<(.*?)>>\s*startxref/s', $pdf, $t, 0, $at ) ) {
			return null;
		}
		$entries = array();
		$size    = preg_match( '/\/Size\s+(\d+)/', $t[1], $sz ) ? (int) $sz[1] : 0;
		foreach ( array( 'Root', 'Info', 'ID' ) as $key ) {
			if ( preg_match( '/\/' . $key . '\s*(\d+ \d+ R|\d+|\[[^\]]*\])/', $t[1], $v ) ) {
				$entries[] = '/' . $key . ' ' . $v[1];
			}
		}
		return $size && str_contains( implode( ' ', $entries ), '/Root' ) ? array( 'entries' => implode( ' ', $entries ), 'size' => $size, 'startxref' => $startxref ) : null;
	}

	/** The dictionary of object N (its last definition), without a stream. */
	private static function object( string $pdf, int $number ): ?string {
		if ( ! preg_match_all( '/(?<![\d])' . $number . ' 0 obj\s*(<<.*?>>)\s*(stream|endobj)/s', $pdf, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		return self::balanced( (string) end( $m[1] )[0] );
	}

	/** The outermost << … >> of a dictionary text. */
	private static function balanced( string $text ): ?string {
		$depth = 0;
		$len   = strlen( $text );
		for ( $i = 0; $i < $len - 1; $i++ ) {
			$pair = $text[ $i ] . $text[ $i + 1 ];
			if ( '<<' === $pair ) {
				++$depth;
				++$i;
			} elseif ( '>>' === $pair ) {
				--$depth;
				++$i;
				if ( 0 === $depth ) {
					return substr( $text, 0, $i + 1 );
				}
			}
		}
		return null;
	}

	/**
	 * The label forms a page draws, in order – only when it draws nothing else (one per parcel).
	 *
	 * @return array<int,array{name:string,a:float,d:float,e:float,f:float,min_x:float,min_y:float,width:float,height:float}>|null
	 */
	private static function labels( string $pdf, string $page ): ?array {
		if ( preg_match( '/\/Rotate\s+[1-9]/', $page ) || ! preg_match( '/\/Contents\s+(\d+) 0 R/', $page, $c ) ) {
			return null;
		}
		$content = self::stream( $pdf, (int) $c[1] );
		if ( null === $content || ! preg_match_all( '/\/([^\s\/\[\]<>()]+)\s+Do\b/', $content, $uses ) || count( $uses[1] ) > 20 ) {
			return null;
		}
		// Several labels on one sheet are taken apart, so the sheet must draw nothing but them (line
		// styles aside) - anything else would be lost. A single label is not taken apart: the whole
		// page is drawn again around it (see whole_page()), so whatever else it holds comes along.
		if ( count( $uses[1] ) > 1 ) {
			$rest = (string) preg_replace( '/q\s+(?:-?\d+(?:\.\d+)?\s+){6}cm\s+\/[^\s\/\[\]<>()]+\s+Do\s+Q/', '', $content );
			$rest = (string) preg_replace( '/(?:-?\d+(?:\.\d+)?\s+)(?:J|j|w|M)\b/', '', $rest );
			if ( '' !== trim( $rest ) ) {
				return null;
			}
		}
		$labels = array();
		foreach ( $uses[1] as $name ) {
			$label = self::label( $pdf, $page, $content, $name );
			if ( ! $label ) {
				return null;
			}
			$labels[] = $label;
		}
		return $labels;
	}

	/** @return array{name:string,a:float,d:float,e:float,f:float,min_x:float,min_y:float,width:float,height:float}|null the label form drawn under that name */
	private static function label( string $pdf, string $page, string $content, string $name ): ?array {
		$num  = '(-?\d+(?:\.\d+)?)';
		if ( ! preg_match( '/' . $num . '\s+' . $num . '\s+' . $num . '\s+' . $num . '\s+' . $num . '\s+' . $num . '\s+cm\s+\/' . preg_quote( $name, '/' ) . '\s+Do/', $content, $cm ) ) {
			return null;
		}
		[ , $a, $b, $cc, $d, $e, $f ] = array_map( 'floatval', $cm );
		if ( 0.0 !== $b || 0.0 !== $cc || $a <= 0 || $d <= 0 ) {
			return null; // rotated or mirrored
		}
		$resources = preg_match( '/\/Resources\s+(\d+) 0 R/', $page, $r ) ? self::object( $pdf, (int) $r[1] ) : $page;
		if ( null === $resources || ! preg_match( '/\/' . preg_quote( $name, '/' ) . '\s+(\d+) 0 R/', $resources, $x ) ) {
			return null;
		}
		$form = self::object( $pdf, (int) $x[1] );
		if ( null === $form || ! preg_match( '/\/Subtype\s*\/Form/', $form ) || ! preg_match( '/\/BBox\s*\[\s*' . $num . '\s+' . $num . '\s+' . $num . '\s+' . $num . '\s*\]/', $form, $bb ) ) {
			return null;
		}
		$bx = array( (float) $bb[1], (float) $bb[3] );
		$by = array( (float) $bb[2], (float) $bb[4] );
		$w  = ( max( $bx ) - min( $bx ) ) * $a;
		$h  = ( max( $by ) - min( $by ) ) * $d;
		if ( $w < 100 || $h < 100 ) {
			return null; // a logo, not a label
		}
		return array(
			'name'   => $name,
			'a'      => $a,
			'd'      => $d,
			'e'      => $e,
			'f'      => $f,
			'min_x'  => min( $bx ),
			'min_y'  => min( $by ),
			'width'  => $w,
			'height' => $h,
		);
	}

	/**
	 * The page's own drawing, to be put back inside one transform.
	 *
	 * Only when it is balanced: an odd q or Q would swallow the wrapping Q and the rest of the page
	 * would come out under the wrong transform. Then there is nothing to gain from wrapping and the
	 * caller draws the form alone, as before.
	 */
	private static function whole_page( string $pdf, string $page ): ?string {
		if ( ! preg_match( '/\/Contents\s+(\d+) 0 R/', $page, $c ) ) {
			return null;
		}
		$content = self::stream( $pdf, (int) $c[1] );
		if ( null === $content || '' === trim( $content ) ) {
			return null;
		}
		$bare = (string) preg_replace( '/\([^()\\\\]*\)|<[0-9A-Fa-f\s]*>/', '', $content ); // text and hex strings may hold a "q"
		if ( preg_match_all( '/(?<![A-Za-z0-9])q(?![A-Za-z0-9])/', $bare ) !== preg_match_all( '/(?<![A-Za-z0-9])Q(?![A-Za-z0-9])/', $bare ) ) {
			return null;
		}
		return $content;
	}

	private static function stream( string $pdf, int $number ): ?string {
		if ( ! preg_match_all( '/(?<![\d])' . $number . ' 0 obj\s*(<<.*?>>)\s*stream\r?\n/s', $pdf, $m, PREG_OFFSET_CAPTURE ) ) {
			return null;
		}
		$last = count( $m[0] ) - 1;
		$dict = $m[1][ $last ][0];
		if ( ! preg_match( '/\/Length\s+(\d+)(?!\s+\d+\s+R)/', $dict, $l ) ) {
			return null;
		}
		$data = substr( $pdf, $m[0][ $last ][1] + strlen( $m[0][ $last ][0] ), (int) $l[1] );
		if ( ! str_contains( $dict, '/Filter' ) ) {
			return $data;
		}
		if ( ! preg_match( '/\/Filter\s*\/FlateDecode/', $dict ) || preg_match( '/\/Filter\s*\[/', $dict ) ) {
			return null;
		}
		$decoded = function_exists( 'gzuncompress' ) ? @gzuncompress( $data ) : false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- a damaged stream only means "leave the PDF as it is".
		return false === $decoded ? null : $decoded;
	}
}
