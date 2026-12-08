<?php
/**
 * Next-gen image converter (WebP / AVIF).
 *
 * Generates sibling .webp / .avif files next to local JPEG/PNG images using
 * Imagick when available (WebP + AVIF), falling back to GD (WebP only). Used
 * on upload, by the bulk converter, and reported in stats.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Media;

defined( 'ABSPATH' ) || exit;

class Converter {

	/**
	 * Whether WebP generation is possible on this server.
	 *
	 * @return bool
	 */
	public static function can_webp() {
		return function_exists( 'imagewebp' ) || self::imagick_supports( 'WEBP' );
	}

	/**
	 * Whether AVIF generation is possible on this server.
	 *
	 * @return bool
	 */
	public static function can_avif() {
		return function_exists( 'imageavif' ) || self::imagick_supports( 'AVIF' );
	}

	/**
	 * Whether Imagick supports a given format.
	 *
	 * @param string $format Uppercase format name.
	 * @return bool
	 */
	private static function imagick_supports( $format ) {
		if ( ! class_exists( '\Imagick' ) ) {
			return false;
		}
		try {
			return ! empty( \Imagick::queryFormats( $format ) );
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Convert one source image to a sibling file in the target format.
	 *
	 * @param string $src     Absolute path to a JPEG/PNG.
	 * @param string $format  'webp' or 'avif'.
	 * @param int    $quality 1–100.
	 * @return string|false Destination path, or false on failure/skip.
	 */
	public static function convert( $src, $format, $quality = 82 ) {
		if ( ! is_readable( $src ) || ! preg_match( '/\.(jpe?g|png)$/i', $src ) ) {
			return false;
		}
		$dest = preg_replace( '/\.(jpe?g|png)$/i', '.' . $format, $src );
		if ( is_readable( $dest ) && filemtime( $dest ) >= filemtime( $src ) ) {
			return $dest; // up-to-date already.
		}

		// Skip images too large to encode safely — guards BOTH engines (the
		// Imagick path had no size check, so a huge image's AVIF/WebP encode
		// could exhaust memory or time and fatal the whole batch).
		$info = @getimagesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info || ! Gd::can_afford( $info[0], $info[1] ) ) {
			return false;
		}

		if ( class_exists( '\Imagick' ) && self::imagick_supports( strtoupper( $format ) ) ) {
			return self::convert_imagick( $src, $dest, $format, $quality );
		}
		if ( 'webp' === $format && function_exists( 'imagewebp' ) ) {
			return self::convert_gd( $src, $dest, $quality );
		}
		if ( 'avif' === $format && function_exists( 'imageavif' ) ) {
			return self::convert_gd_avif( $src, $dest, $quality );
		}
		return false;
	}

	/**
	 * Convert via Imagick.
	 *
	 * @param string $src     Source path.
	 * @param string $dest    Destination path.
	 * @param string $format  Format.
	 * @param int    $quality Quality.
	 * @return string|false
	 */
	private static function convert_imagick( $src, $dest, $format, $quality ) {
		try {
			$im = new \Imagick( $src );
			$im->setImageFormat( $format );
			$im->setImageCompressionQuality( $quality );
			$im->stripImage();
			$ok = $im->writeImage( $dest );
			$im->clear();
			$im->destroy();
			return $ok ? $dest : false;
		} catch ( \Throwable $e ) {
			return false;
		}
	}

	/**
	 * Convert to WebP via GD.
	 *
	 * @param string $src     Source path.
	 * @param string $dest    Destination path.
	 * @param int    $quality Quality.
	 * @return string|false
	 */
	private static function convert_gd( $src, $dest, $quality ) {
		$img = self::gd_load( $src );
		if ( ! $img ) {
			return false;
		}
		$ok = imagewebp( $img, $dest, $quality );
		imagedestroy( $img );
		return $ok ? $dest : false;
	}

	/**
	 * Convert to AVIF via GD (PHP 8.1+).
	 *
	 * @param string $src     Source path.
	 * @param string $dest    Destination path.
	 * @param int    $quality Quality.
	 * @return string|false
	 */
	private static function convert_gd_avif( $src, $dest, $quality ) {
		$img = self::gd_load( $src );
		if ( ! $img ) {
			return false;
		}
		$ok = imageavif( $img, $dest, $quality );
		imagedestroy( $img );
		return $ok ? $dest : false;
	}

	/**
	 * Load a GD image resource preserving PNG transparency.
	 *
	 * @param string $src Source path.
	 * @return \GdImage|resource|false
	 */
	private static function gd_load( $src ) {
		$info = @getimagesize( $src ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info ) {
			return false;
		}
		// Skip images too large to decode instead of hitting a fatal OOM.
		if ( ! Gd::can_afford( $info[0], $info[1] ) ) {
			return false;
		}
		switch ( $info['mime'] ) {
			case 'image/jpeg':
				return imagecreatefromjpeg( $src );
			case 'image/png':
				$img = imagecreatefrompng( $src );
				if ( $img ) {
					imagepalettetotruecolor( $img );
					imagealphablending( $img, true );
					imagesavealpha( $img, true );
				}
				return $img;
			default:
				return false;
		}
	}

	/**
	 * Generate next-gen copies for an attachment and all its sizes.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param int  $quality       Quality.
	 * @param bool $avif          Also generate AVIF.
	 * @return int Number of files generated.
	 */
	public static function generate_for_attachment( $attachment_id, $quality = 82, $avif = false ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return 0;
		}
		$dir   = trailingslashit( dirname( $file ) );
		$paths = array( $file );

		$meta = wp_get_attachment_metadata( $attachment_id );
		if ( ! empty( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$paths[] = $dir . $size['file'];
				}
			}
		}

		$made = 0;
		foreach ( array_unique( $paths ) as $path ) {
			if ( self::convert( $path, 'webp', $quality ) ) {
				++$made;
			}
			if ( $avif && self::convert( $path, 'avif', $quality ) ) {
				++$made;
			}
		}
		return $made;
	}

	/**
	 * Bulk-convert a batch of image attachments.
	 *
	 * @param int  $limit   Batch size.
	 * @param int  $offset  Offset.
	 * @param int  $quality Quality.
	 * @param bool $avif    Also AVIF.
	 * @return array{processed:int,generated:int,done:bool,total:int}
	 */
	public static function bulk( $limit, $offset, $quality, $avif ) {
		// Ask WordPress to raise the memory ceiling for image work where the
		// host allows it (no effect on a hard 128 MB cap — the memory-aware
		// batch size and can_afford() guard handle that case).
		wp_raise_memory_limit( 'image' );

		$q = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'posts_per_page' => $limit,
				'offset'         => $offset,
				'fields'         => 'ids',
				'orderby'        => 'ID',
				'order'          => 'ASC',
			)
		);

		$generated = 0;
		$skipped   = 0;
		foreach ( $q->posts as $id ) {
			try {
				$generated += self::generate_for_attachment( $id, $quality, $avif );
			} catch ( \Throwable $e ) {
				// One image that the library cannot decode must not fatal the
				// whole conversion batch — skip it and carry on.
				++$skipped;
			}
			// Release freed bitmaps promptly so memory does not accumulate
			// across attachments within a single request.
			if ( function_exists( 'gc_collect_cycles' ) ) {
				gc_collect_cycles();
			}
		}

		$processed = count( $q->posts );
		$total     = (int) $q->found_posts;

		return array(
			'processed' => $processed,
			'generated' => $generated,
			'skipped'   => $skipped,
			'done'      => ( $offset + $processed ) >= $total || 0 === $processed,
			'total'     => $total,
		);
	}

	/**
	 * Coverage stats: how many image attachments have a WebP main file.
	 *
	 * @return array{images:int,converted:int}
	 */
	public static function stats() {
		$q = new \WP_Query(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'post_mime_type' => array( 'image/jpeg', 'image/png' ),
				'posts_per_page' => 1000,
				'fields'         => 'ids',
				'no_found_rows'  => false,
			)
		);

		$converted = 0;
		foreach ( $q->posts as $id ) {
			$file = get_attached_file( $id );
			if ( $file && is_readable( preg_replace( '/\.(jpe?g|png)$/i', '.webp', $file ) ) ) {
				++$converted;
			}
		}

		return array(
			'images'    => (int) $q->found_posts,
			'converted' => $converted,
		);
	}
}
