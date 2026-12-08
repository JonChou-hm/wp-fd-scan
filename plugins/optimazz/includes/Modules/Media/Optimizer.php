<?php
/**
 * Lossy image optimizer — compress, resize, strip metadata, and (optionally)
 * convert opaque PNGs to JPEG. Operates in place on the media library with an
 * optional backup of the originals.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Media;

defined( 'ABSPATH' ) || exit;

class Optimizer {

	const META_KEY = '_optimazz_image';

	/**
	 * Backup directory for original files.
	 *
	 * @return string
	 */
	private static function backup_dir() {
		return trailingslashit( wp_get_upload_dir()['basedir'] ) . 'optimazz-backup/';
	}

	/**
	 * Optimize one attachment (main file + all generated sizes).
	 *
	 * @param int   $attachment_id Attachment ID.
	 * @param array $opts          quality,max_width,strip,backup,png_to_jpg.
	 * @return array{before:int,after:int,converted:bool}
	 */
	public static function optimize_attachment( $attachment_id, array $opts ) {
		$file = get_attached_file( $attachment_id );
		if ( ! $file || ! is_readable( $file ) ) {
			return array(
				'before'    => 0,
				'after'     => 0,
				'converted' => false,
			);
		}

		$quality   = isset( $opts['quality'] ) ? (int) $opts['quality'] : 82;
		$max_width = isset( $opts['max_width'] ) ? (int) $opts['max_width'] : 2560;
		$strip     = ! empty( $opts['strip'] );
		$backup    = ! empty( $opts['backup'] );

		// Optionally convert an opaque PNG to JPEG first (rewrites the library item).
		$converted = false;
		if ( ! empty( $opts['png_to_jpg'] ) && preg_match( '/\.png$/i', $file ) && ! self::has_alpha( $file ) ) {
			$converted = self::convert_png_to_jpg( $attachment_id, $quality, $backup );
			$file      = get_attached_file( $attachment_id ); // now a .jpg
		}

		$dir   = trailingslashit( dirname( $file ) );
		$paths = array( $file );
		$meta  = wp_get_attachment_metadata( $attachment_id );
		if ( ! empty( $meta['sizes'] ) ) {
			foreach ( $meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) ) {
					$paths[] = $dir . $size['file'];
				}
			}
		}

		$before = 0;
		$after  = 0;
		foreach ( array_unique( $paths ) as $path ) {
			if ( ! is_readable( $path ) ) {
				continue;
			}
			$b = (int) filesize( $path );
			if ( $backup ) {
				self::backup( $path );
			}
			// Only cap the dimensions of the full-size file.
			self::recompress( $path, $quality, $strip, ( $path === $file ) ? $max_width : 0 );
			clearstatcache( true, $path );
			$before += $b;
			$after  += (int) filesize( $path );
		}

		update_post_meta(
			$attachment_id,
			self::META_KEY,
			array(
				'before' => $before,
				'after'  => $after,
			)
		);

		return array(
			'before'    => $before,
			'after'     => $after,
			'converted' => $converted,
		);
	}

	/**
	 * Recompress (and optionally resize/strip) a single image file in place.
	 *
	 * @param string $path      File path.
	 * @param int    $quality   1–100.
	 * @param bool   $strip     Strip metadata.
	 * @param int    $max_width Cap width (0 = no cap).
	 * @return bool
	 */
	private static function recompress( $path, $quality, $strip, $max_width ) {
		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info ) {
			return false;
		}
		// Skip images too large to decode in memory — an OOM here is an
		// uncatchable fatal that would kill the whole bulk request. This guards
		// BOTH engines (the Imagick path had no such check before).
		if ( ! Gd::can_afford( $info[0], $info[1] ) ) {
			return false;
		}

		if ( class_exists( '\Imagick' ) ) {
			try {
				$im = new \Imagick( $path );
				if ( $max_width > 0 && $im->getImageWidth() > $max_width ) {
					$im->resizeImage( $max_width, 0, \Imagick::FILTER_LANCZOS, 1 );
				}
				$im->setImageCompressionQuality( $quality );
				if ( $strip ) {
					$im->stripImage();
				}
				$ok = $im->writeImage( $path );
				$im->clear();
				$im->destroy();
				return $ok;
			} catch ( \Throwable $e ) {
				// \Throwable, not \Exception: PHP 8 raises \Error/\TypeError from
				// the GD/Imagick layer, which must not escape as a fatal.
				return false;
			}
		}
		return self::recompress_gd( $path, $quality, $max_width );
	}

	/**
	 * GD fallback recompression.
	 *
	 * @param string $path      Path.
	 * @param int    $quality   Quality.
	 * @param int    $max_width Cap width.
	 * @return bool
	 */
	private static function recompress_gd( $path, $quality, $max_width ) {
		$info = @getimagesize( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $info ) {
			return false;
		}

		// Skip images too large to decode instead of hitting a fatal OOM.
		if ( ! Gd::can_afford( $info[0], $info[1] ) ) {
			return false;
		}

		$is_png = 'image/png' === $info['mime'];
		$img    = $is_png ? @imagecreatefrompng( $path ) : @imagecreatefromjpeg( $path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
		if ( ! $img ) {
			return false;
		}
		if ( $is_png ) {
			imagealphablending( $img, false );
			imagesavealpha( $img, true );
		}

		if ( $max_width > 0 && imagesx( $img ) > $max_width ) {
			$height = (int) round( imagesy( $img ) * ( $max_width / imagesx( $img ) ) );
			if ( $height > 0 ) {
				$scaled = imagescale( $img, $max_width, $height );
				// imagescale() returns false on failure. Passing that straight to
				// imagepng()/imagejpeg() raises a TypeError on PHP 8 and kills the
				// request, so keep the original resource and skip the resize.
				if ( false !== $scaled ) {
					imagedestroy( $img ); // Release the pre-scale bitmap.
					$img = $scaled;
				}
			}
		}

		$ok = $is_png
			? imagepng( $img, $path, (int) round( 9 - ( $quality / 100 * 9 ) ) )
			: imagejpeg( $img, $path, $quality );
		imagedestroy( $img );
		return $ok;
	}


	/**
	 * Convert an opaque PNG attachment to JPEG and regenerate its metadata.
	 *
	 * @param int  $attachment_id Attachment ID.
	 * @param int  $quality       Quality.
	 * @param bool $backup        Back up the original PNG.
	 * @return bool
	 */
	private static function convert_png_to_jpg( $attachment_id, $quality, $backup ) {
		$png = get_attached_file( $attachment_id );
		$jpg = preg_replace( '/\.png$/i', '.jpg', $png );

		if ( $backup ) {
			self::backup( $png );
		}

		$saved = false;
		if ( class_exists( '\Imagick' ) ) {
			try {
				$im = new \Imagick( $png );
				$im->setImageBackgroundColor( '#ffffff' );
				$im = $im->mergeImageLayers( \Imagick::LAYERMETHOD_FLATTEN );
				$im->setImageFormat( 'jpeg' );
				$im->setImageCompressionQuality( $quality );
				$saved = $im->writeImage( $jpg );
				$im->clear();
				$im->destroy();
			} catch ( \Exception $e ) {
				$saved = false;
			}
		}
		if ( ! $saved ) {
			$src = @imagecreatefrompng( $png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			if ( ! $src ) {
				return false;
			}
			$bg = imagecreatetruecolor( imagesx( $src ), imagesy( $src ) );
			imagefilledrectangle( $bg, 0, 0, imagesx( $src ), imagesy( $src ), imagecolorallocate( $bg, 255, 255, 255 ) );
			imagecopy( $bg, $src, 0, 0, 0, 0, imagesx( $src ), imagesy( $src ) );
			$saved = imagejpeg( $bg, $jpg, $quality );
			imagedestroy( $src );
			imagedestroy( $bg );
		}
		if ( ! $saved ) {
			return false;
		}

		// Capture old size files; only delete them AFTER a successful switch.
		$old_meta = wp_get_attachment_metadata( $attachment_id );
		$old_dir  = trailingslashit( dirname( $png ) );

		// Point the attachment at the new JPEG and regenerate metadata first.
		update_attached_file( $attachment_id, $jpg );
		wp_update_post(
			array(
				'ID'             => $attachment_id,
				'post_mime_type' => 'image/jpeg',
			)
		);
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$new_meta = wp_generate_attachment_metadata( $attachment_id, $jpg );

		// If regeneration failed, roll back so the original PNG stays intact.
		if ( empty( $new_meta ) || empty( $new_meta['file'] ) ) {
			update_attached_file( $attachment_id, $png );
			wp_update_post(
				array(
					'ID'             => $attachment_id,
					'post_mime_type' => 'image/png',
				)
			);
			wp_delete_file( $jpg ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
			return false;
		}
		wp_update_attachment_metadata( $attachment_id, $new_meta );

		// Success — now remove the old PNG and its generated sizes.
		if ( ! empty( $old_meta['sizes'] ) ) {
			foreach ( $old_meta['sizes'] as $size ) {
				if ( ! empty( $size['file'] ) && is_file( $old_dir . $size['file'] ) ) {
					wp_delete_file( $old_dir . $size['file'] ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
				}
			}
		}
		wp_delete_file( $png ); // phpcs:ignore WordPress.PHP.NoSilencedErrors

		return true;
	}

	/**
	 * Whether a PNG has any transparency.
	 *
	 * @param string $path PNG path.
	 * @return bool
	 */
	private static function has_alpha( $path ) {
		// Structural PNG check — most reliable. Color type is at byte offset 25
		// (8-byte sig + IHDR length/type + width + height + bit depth).
		$contents = (string) @file_get_contents( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions,WordPress.PHP.NoSilencedErrors
		if ( '' === $contents ) {
			return true; // unreadable — be safe, skip conversion.
		}
		$color_type = isset( $contents[25] ) ? ord( $contents[25] ) : 6;
		if ( in_array( $color_type, array( 4, 6 ), true ) ) {
			return true; // grayscale+alpha / truecolor+alpha.
		}
		// Palette (3) or grayscale/truecolor (0/2) can still carry a tRNS chunk.
		return false !== strpos( $contents, 'tRNS' );
	}

	/**
	 * Copy a file to the backup directory, preserving its sub-path.
	 *
	 * @param string $path File path.
	 * @return void
	 */
	private static function backup( $path ) {
		$base = wp_get_upload_dir()['basedir'];
		$rel  = ltrim( str_replace( $base, '', $path ), '/' );
		$dest = self::backup_dir() . $rel;
		if ( is_file( $dest ) ) {
			return;
		}
		wp_mkdir_p( dirname( $dest ) );
		@copy( $path, $dest ); // phpcs:ignore WordPress.PHP.NoSilencedErrors
	}

	/**
	 * Bulk-optimize a batch of image attachments.
	 *
	 * @param int   $limit  Batch size.
	 * @param int   $offset Offset.
	 * @param array $opts   Optimize options.
	 * @return array
	 */
	public static function bulk( $limit, $offset, array $opts ) {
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

		$before  = 0;
		$after   = 0;
		$skipped = 0;
		foreach ( $q->posts as $id ) {
			try {
				$r       = self::optimize_attachment( $id, $opts );
				$before += $r['before'];
				$after  += $r['after'];
			} catch ( \Throwable $e ) {
				// A single problematic image (corrupt file, unreadable by the
				// image library, unexpected \Error) must never take down the
				// whole batch with a "critical error" — skip it and continue.
				++$skipped;
			}
			if ( function_exists( 'gc_collect_cycles' ) ) {
				gc_collect_cycles();
			}
		}

		$processed = count( $q->posts );
		$total     = (int) $q->found_posts;

		return array(
			'processed' => $processed,
			'skipped'   => $skipped,
			'before'    => $before,
			'after'     => $after,
			'done'      => ( $offset + $processed ) >= $total || 0 === $processed,
			'total'     => $total,
		);
	}

	/**
	 * Cumulative savings across all optimized attachments.
	 *
	 * @return array{optimized:int,saved:int}
	 */
	public static function savings() {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- one-shot aggregate for the admin stats.
		$rows = $wpdb->get_col(
			$wpdb->prepare( "SELECT meta_value FROM {$wpdb->postmeta} WHERE meta_key = %s", self::META_KEY )
		);
		$optimized = 0;
		$saved     = 0;
		foreach ( $rows as $row ) {
			$data = maybe_unserialize( $row );
			if ( is_array( $data ) && isset( $data['before'], $data['after'] ) ) {
				++$optimized;
				$saved += max( 0, (int) $data['before'] - (int) $data['after'] );
			}
		}
		return array(
			'optimized' => $optimized,
			'saved'     => $saved,
		);
	}
}
