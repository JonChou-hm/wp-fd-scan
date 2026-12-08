<?php
/**
 * Loads a logo for the PDF writer: RGB pixels with their transparency through
 * GD (PNG, JPEG, GIF, WebP), scaled down to a sensible size; without GD, a
 * JPEG file is embedded as it is.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Pdf;

final class PdfImage {

	/**
	 * @return array{width:int,height:int,rgb?:string,alpha?:?string,jpeg?:string}|null null when the file cannot be used
	 */
	public static function from_file( string $path, int $max_width = 600 ): ?array {
		if ( '' === $path ) {
			return null; // no logo configured — nothing to report
		}
		if ( ! is_readable( $path ) || filesize( $path ) > 5 * 1024 * 1024 ) {
			self::note_unusable( $path, 'the file is missing, unreadable, or larger than 5 MB' );
			return null;
		}
		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable image only means no logo.
		if ( ! $info || $info[0] < 1 || $info[1] < 1 ) {
			self::note_unusable( $path, 'the file is not a readable image' );
			return null;
		}
		// A small, highly-compressed file can still decode to an enormous bitmap; decoding allocates the full
		// pixel buffer before any downscale, so reject an implausible logo (> 40 megapixels ≈ 160 MB truecolor).
		if ( $info[0] * $info[1] > 40_000_000 ) {
			self::note_unusable( $path, 'the image has too many pixels to use as a logo' );
			return null;
		}
		$bytes = (string) file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- a local file of the media library.
		if ( function_exists( 'imagecreatefromstring' ) ) {
			$image = self::from_gd( $bytes, $max_width );
			if ( null === $image ) {
				self::note_unusable( $path, 'the image could not be decoded' );
			}
			return $image;
		}
		// Without GD only a plain RGB JPEG can be embedded, unchanged.
		if ( IMAGETYPE_JPEG === $info[2] && isset( $info['channels'] ) && 3 === (int) $info['channels'] ) {
			return array(
				'width'  => (int) $info[0],
				'height' => (int) $info[1],
				'jpeg'   => $bytes,
			);
		}
		self::note_unusable( $path, 'without the GD extension only a plain RGB JPEG logo can be used' );
		return null;
	}

	/** Log a configured logo that cannot be used, at most once a day per path, so documents silently losing their logo is diagnosable. */
	private static function note_unusable( string $path, string $why ): void {
		if ( ! function_exists( 'wc_get_logger' ) || ! function_exists( 'set_transient' ) ) {
			return;
		}
		$seen = 'bulcom_logo_warned_' . md5( $path );
		if ( get_transient( $seen ) ) {
			return;
		}
		set_transient( $seen, 1, DAY_IN_SECONDS );
		wc_get_logger()->warning(
			sprintf( 'BulCommerce: the logo at %1$s could not be used on documents (%2$s).', $path, $why ),
			array( 'source' => 'bulcommerce' )
		);
	}

	/** @return array{width:int,height:int,rgb:string,alpha:?string}|null */
	private static function from_gd( string $bytes, int $max_width ): ?array {
		$source = @imagecreatefromstring( $bytes ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- an unreadable image only means no logo.
		if ( ! $source ) {
			return null;
		}
		$width  = imagesx( $source );
		$height = imagesy( $source );
		$scale  = min( 1, $max_width / $width, 300 / $height );
		$w      = max( 1, (int) round( $width * $scale ) );
		$h      = max( 1, (int) round( $height * $scale ) );
		$image  = imagecreatetruecolor( $w, $h );
		imagealphablending( $image, false );
		imagesavealpha( $image, true );
		imagefill( $image, 0, 0, imagecolorallocatealpha( $image, 255, 255, 255, 127 ) );
		imagecopyresampled( $image, $source, 0, 0, 0, 0, $w, $h, $width, $height );
		$rgb         = '';
		$alpha       = '';
		$transparent = false;
		for ( $y = 0; $y < $h; $y++ ) {
			for ( $x = 0; $x < $w; $x++ ) {
				$color = imagecolorat( $image, $x, $y );
				$rgb  .= chr( ( $color >> 16 ) & 0xFF ) . chr( ( $color >> 8 ) & 0xFF ) . chr( $color & 0xFF );
				$a     = ( $color >> 24 ) & 0x7F; // 0 opaque … 127 transparent
				$alpha .= chr( 255 - (int) round( $a * 255 / 127 ) );
				$transparent = $transparent || $a > 0;
			}
		}
		return array(
			'width'  => $w,
			'height' => $h,
			'rgb'    => $rgb,
			'alpha'  => $transparent ? $alpha : null,
		);
	}
}
