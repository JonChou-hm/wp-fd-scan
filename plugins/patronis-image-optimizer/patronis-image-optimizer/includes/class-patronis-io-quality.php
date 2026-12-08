<?php
/**
 * Perceptual quality control.
 *
 * Instead of one fixed quality number for every photo, each image gets the
 * quality it needs: a sample of the image (nine crops at full resolution in a
 * 3 × 3 grid from edge to edge: skies and gradients at the top, the subject in
 * the centre, ground and fine texture such as sand or grass at the bottom) is encoded, decoded
 * again and compared with the source using SSIM (structural similarity of the
 * luminance). The average must reach the level's target and no single crop
 * may fall far below it, so a detailed area is never blurred because smooth
 * areas hide it in the average.
 * The quality is raised until the result looks like the original for the
 * chosen level, and lowered when the photo allows it.
 * Encoding the sample is much faster than encoding the whole image, so the whole
 * image is encoded once, at the chosen quality.
 *
 * Works with GD (the image library of almost every host). When GD cannot read or
 * write the format, the level's fixed quality is used as before.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Patronis_IO_Quality {

	const CROP = 144; // px, each of the nine samples.

	/**
	 * Position of each crop as [ x, y ] share of the free width / height: a
	 * 3 × 3 grid spread over the whole photo, so skies at the top, ground at
	 * the bottom and the sides are measured, not just the centre.
	 */
	const CROP_AT = array(
		array( 0.1, 0.1 ), array( 0.5, 0.1 ), array( 0.9, 0.1 ),
		array( 0.1, 0.5 ), array( 0.5, 0.5 ), array( 0.9, 0.5 ),
		array( 0.1, 0.9 ), array( 0.5, 0.9 ), array( 0.9, 0.9 ),
	);

	/** A single crop may be this much below the target (local blur guard). */
	const LOCAL_SLACK = 0.02;

	/**
	 * Similarity needed per level (1 = identical), measured on the whole photo.
	 */
	const TARGETS = array(
		'light'    => 0.990, // not visible even at 200% zoom
		'balanced' => 0.982, // not visible at normal size
		'strong'   => 0.968, // small differences in fine detail only
	);

	/** Added to the target, as the sample is only part of the photo. */
	const MARGIN = 0.001;

	/** Highest quality the search may reach, per output type. */
	const MAX_Q = array(
		'image/webp' => 96,
		'image/avif' => 92,
		'image/jpeg' => 95,
	);

	/** True when GD can write and read back this type. */
	public static function supported( $mime ) {
		if ( ! function_exists( 'imagecreatefromstring' ) || ! function_exists( 'imagecreatetruecolor' ) ) {
			return false;
		}
		switch ( $mime ) {
			case 'image/webp':
				return function_exists( 'imagewebp' ) && function_exists( 'imagecreatefromwebp' );
			case 'image/avif':
				return function_exists( 'imageavif' ) && function_exists( 'imagecreatefromavif' );
			case 'image/jpeg':
				return function_exists( 'imagejpeg' );
		}
		return false;
	}

	/**
	 * Quality to use for $src written as $mime, for the similarity $target.
	 *
	 * @param string $src     Source file.
	 * @param string $mime    Output type.
	 * @param int    $start   Quality of the level (starting point).
	 * @param float  $target  SSIM needed.
	 * @param int    $max_dim Size of the output's longest side (0 = as the source).
	 * @return array|null [ 'quality' => int, 'ssim' => float, 'tries' => int ] or null when not possible.
	 */
	public static function pick( $src, $mime, $start, $target, $max_dim = 0 ) {
		if ( ! self::supported( $mime ) ) {
			return null;
		}
		$sample = self::sample( $src, $max_dim );
		if ( ! $sample ) {
			return null;
		}
		$max   = self::MAX_Q[ $mime ] ?? 95;
		$q     = max( 40, min( $max, (int) $start ) );
		$s     = self::try_quality( $sample, $mime, $q );
		$tries = 1;
		if ( null === $s ) {
			imagedestroy( $sample );
			return null;
		}
		$best = array( $q, $s );
		// The sample covers part of the photo: aim a little above the target.
		$target = min( 0.999, $target + self::MARGIN );
		if ( $s < $target ) {
			// Not good enough: raise until the target is met.
			$prev = $q;
			while ( $s < $target && $q < $max ) {
				$prev = $q;
				$q    = min( $max, $q + 4 );
				$s    = self::try_quality( $sample, $mime, $q );
				++$tries;
				if ( null === $s ) {
					break;
				}
				$best = array( $q, $s );
			}
			// Halfway back may already be enough (smaller file, same look).
			$mid = $q - 2;
			if ( null !== $s && $s >= $target && $mid > $prev ) {
				$ms = self::try_quality( $sample, $mime, $mid );
				++$tries;
				if ( null !== $ms && $ms >= $target ) {
					$best = array( $mid, $ms );
				}
			}
		} elseif ( $s > $target + 0.006 ) {
			// Plenty of margin: a slightly lower quality looks the same and is smaller.
			$lower = max( 40, $q - 6 );
			$ls    = self::try_quality( $sample, $mime, $lower );
			++$tries;
			if ( null !== $ls && $ls >= $target ) {
				$best = array( $lower, $ls );
			}
		}
		imagedestroy( $sample );
		return array(
			'quality' => (int) $best[0],
			'ssim'    => round( (float) $best[1], 4 ),
			'tries'   => $tries,
		);
	}

	/**
	 * SSIM of an encoded file against its source, on the same two samples
	 * (used to check a lower quality for a size that would otherwise grow).
	 */
	public static function compare_files( $src, $out ) {
		$a = self::load( $src );
		$b = self::load( $out );
		if ( ! $a || ! $b ) {
			return null;
		}
		if ( imagesx( $a ) !== imagesx( $b ) || imagesy( $a ) !== imagesy( $b ) ) {
			$scaled = imagescale( $a, imagesx( $b ), imagesy( $b ), IMG_BICUBIC );
			imagedestroy( $a );
			$a = $scaled;
		}
		$sa = self::crops( $a );
		$sb = self::crops( $b );
		imagedestroy( $a );
		imagedestroy( $b );
		$r = self::score( $sa, $sb );
		imagedestroy( $sa );
		imagedestroy( $sb );
		return $r;
	}

	/**
	 * Name of a wide-gamut colour profile embedded in a JPEG (Adobe RGB, Display P3,
	 * ProPhoto…), or '' for sRGB / none. GD cannot keep colour profiles, so such
	 * photos would lose their colours; they are left as they are.
	 */
	public static function wide_gamut_profile( $file ) {
		$fh = @fopen( $file, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen,WordPress.PHP.NoSilencedErrors.Discouraged -- reads the header of a local image.
		if ( ! $fh ) {
			return '';
		}
		$head = (string) fread( $fh, 262144 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread
		fclose( $fh ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		$pos = strpos( $head, 'ICC_PROFILE' );
		if ( false === $pos ) {
			return '';
		}
		$icc = substr( $head, $pos, 65536 );
		foreach ( array( 'Adobe RGB', 'AdobeRGB', 'Display P3', 'DCI-P3', 'ProPhoto', 'ROMM', 'Wide Gamut' ) as $name ) {
			if ( false !== stripos( $icc, $name ) || false !== stripos( $icc, implode( "\0", str_split( $name ) ) ) ) {
				return $name;
			}
		}
		return '';
	}

	/* ------------------------------------------------------------------ */

	private static function load( $file ) {
		$data = @file_get_contents( $file ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents,WordPress.PHP.NoSilencedErrors.Discouraged -- local image file.
		if ( false === $data || '' === $data ) {
			return null;
		}
		$im = @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- unreadable images return false.
		if ( ! $im ) {
			return null;
		}
		if ( ! imageistruecolor( $im ) ) {
			imagepalettetotruecolor( $im );
		}
		return $im;
	}

	/** The nine crops of the source at output size, side by side in one image. */
	private static function sample( $src, $max_dim ) {
		$im = self::load( $src );
		if ( ! $im ) {
			return null;
		}
		$w = imagesx( $im );
		$h = imagesy( $im );
		if ( $max_dim > 0 && max( $w, $h ) > $max_dim ) {
			$k      = $max_dim / max( $w, $h );
			$scaled = imagescale( $im, max( 1, (int) round( $w * $k ) ), max( 1, (int) round( $h * $k ) ), IMG_BICUBIC );
			imagedestroy( $im );
			$im = $scaled;
		}
		$out = self::crops( $im );
		imagedestroy( $im );
		return $out;
	}

	/** The nine crops of $im, side by side (one tile each). */
	private static function crops( $im ) {
		$w   = imagesx( $im );
		$h   = imagesy( $im );
		$cw  = min( self::CROP, $w );
		$ch  = min( self::CROP, $h );
		$n   = count( self::CROP_AT );
		$out = imagecreatetruecolor( $cw * $n, $ch );
		imagealphablending( $out, false );
		imagesavealpha( $out, true );
		foreach ( self::CROP_AT as $i => $at ) {
			$x = (int) floor( ( $w - $cw ) * $at[0] );
			$y = (int) floor( ( $h - $ch ) * $at[1] );
			imagecopy( $out, $im, $cw * $i, 0, $x, $y, $cw, $ch );
		}
		return $out;
	}

	/**
	 * Similarity of two samples: the average SSIM of their tiles, lowered when
	 * one tile is much worse than the rest (a blurred area must not pass).
	 */
	public static function score( $a, $b ) {
		$n  = count( self::CROP_AT );
		$w  = min( imagesx( $a ), imagesx( $b ) );
		$h  = min( imagesy( $a ), imagesy( $b ) );
		$tw = (int) floor( $w / $n );
		if ( $tw < 8 || $h < 8 ) {
			return self::ssim( $a, $b );
		}
		$la  = self::luma( $a, $w, $h );
		$lb  = self::luma( $b, $w, $h );
		$min = 1.0;
		$sum = 0.0;
		for ( $t = 0; $t < $n; $t++ ) {
			$v    = self::ssim_luma( $la, $lb, $w, $t * $tw, $tw, $h );
			$min  = min( $min, $v );
			$sum += $v;
		}
		return min( $sum / $n, $min + self::LOCAL_SLACK );
	}

	/** Encode the sample at $q, decode it and measure the similarity. */
	private static function try_quality( $sample, $mime, $q ) {
		ob_start();
		switch ( $mime ) {
			case 'image/webp':
				$ok = imagewebp( $sample, null, $q );
				break;
			case 'image/avif':
				$ok = imageavif( $sample, null, $q, (int) apply_filters( 'patronis_io_avif_speed', 8 ) );
				break;
			default:
				$ok = imagejpeg( $sample, null, $q );
		}
		$data = ob_get_clean();
		if ( ! $ok || ! $data ) {
			return null;
		}
		$dec = @imagecreatefromstring( $data ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- format support differs per server.
		if ( ! $dec ) {
			return null;
		}
		$r = self::score( $sample, $dec );
		imagedestroy( $dec );
		return $r;
	}

	/**
	 * Mean SSIM of the luminance over 8×8 windows (standard constants for 8-bit).
	 */
	public static function ssim( $a, $b ) {
		$w = min( imagesx( $a ), imagesx( $b ) );
		$h = min( imagesy( $a ), imagesy( $b ) );
		if ( $w < 8 || $h < 8 ) {
			return 1.0;
		}
		return self::ssim_luma( self::luma( $a, $w, $h ), self::luma( $b, $w, $h ), $w, 0, $w, $h );
	}

	/** Mean SSIM of the region [$x0, $x0 + $rw) × [0, $h) of two luma arrays of width $w. */
	private static function ssim_luma( $la, $lb, $w, $x0, $rw, $h ) {
		$c1  = 6.5025;   // (0.01 * 255)^2
		$c2  = 58.5225;  // (0.03 * 255)^2
		$sum = 0.0;
		$n   = 0;
		for ( $y = 0; $y + 8 <= $h; $y += 8 ) {
			for ( $x = $x0; $x + 8 <= $x0 + $rw; $x += 8 ) {
				$sa = 0.0;
				$sb = 0.0;
				$aa = 0.0;
				$bb = 0.0;
				$ab = 0.0;
				for ( $j = 0; $j < 8; $j++ ) {
					$row = ( $y + $j ) * $w + $x;
					for ( $i = 0; $i < 8; $i++ ) {
						$p   = $la[ $row + $i ];
						$q   = $lb[ $row + $i ];
						$sa += $p;
						$sb += $q;
						$aa += $p * $p;
						$bb += $q * $q;
						$ab += $p * $q;
					}
				}
				$ma   = $sa / 64;
				$mb   = $sb / 64;
				$va   = $aa / 64 - $ma * $ma;
				$vb   = $bb / 64 - $mb * $mb;
				$cov  = $ab / 64 - $ma * $mb;
				$sum += ( ( 2 * $ma * $mb + $c1 ) * ( 2 * $cov + $c2 ) ) / ( ( $ma * $ma + $mb * $mb + $c1 ) * ( $va + $vb + $c2 ) );
				++$n;
			}
		}
		return $n ? $sum / $n : 1.0;
	}

	private static function luma( $im, $w, $h ) {
		$out = array();
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$c     = imagecolorat( $im, $x, $y );
				$out[] = 0.299 * ( ( $c >> 16 ) & 0xFF ) + 0.587 * ( ( $c >> 8 ) & 0xFF ) + 0.114 * ( $c & 0xFF );
			}
		}
		return $out;
	}
}
