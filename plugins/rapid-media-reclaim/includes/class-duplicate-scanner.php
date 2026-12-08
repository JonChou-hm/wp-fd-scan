<?php
/**
 * Bounded, read-only attachment fingerprints.
 *
 * @package SafeMediaCleaner
 */

namespace SafeMediaCleaner;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Exact duplicate discovery. Results never imply that references can be rewritten safely. */
final class Duplicate_Scanner {
	/**
	 * Fingerprint a stable original without loading its contents into memory.
	 *
	 * @param string $root Upload root.
	 * @param string $relative Relative file path.
	 * @param int    $max_bytes Maximum single-file work.
	 * @return array Hash result or a review reason.
	 */
	public static function fingerprint( string $root, string $relative, int $max_bytes = 33554432 ): array {
		$path = Upload_Audit::resolve( $root, $relative );
		if ( null === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return array( 'reason' => 'unavailable_or_unsafe' );
		}
		$before = stat( $path );
		if ( false === $before || $before['size'] > max( 1, $max_bytes ) ) {
			return array( 'reason' => 'file_budget' );
		}
		$hash = hash_file( 'sha256', $path );
		clearstatcache( true, $path );
		$after = stat( $path );
		if ( false === $hash || false === $after || null === Upload_Audit::resolve( $root, $relative ) || $before['ino'] !== $after['ino'] || $before['size'] !== $after['size'] || $before['mtime'] !== $after['mtime'] || $before['ctime'] !== $after['ctime'] ) {
			return array( 'reason' => 'changed_during_read' );
		}
		return array(
			'sha256' => $hash,
			'bytes'  => (int) $after['size'],
			'path'   => $relative,
		);
	}


	/**
	 * Optional local visual review signature. Never establishes duplicate identity.
	 *
	 * Streams at most 16 MiB into a private temporary snapshot before inspecting
	 * dimensions, preventing a changed source path from replacing a checked image
	 * with a decompression bomb. Decodes only JPEG/PNG/WebP/AVIF up to 8 megapixels.
	 * Three seconds is a cooperative budget, checked while copying and after GD;
	 * a native GD decoder cannot be interrupted from PHP. Never run automatically
	 * for every scan or compare every library image against every other image.
	 * Whole-library opt-in discovery uses bounded indexed candidate buckets.
	 *
	 * @param string $root Upload root.
	 * @param string $relative Upload-relative original.
	 * @return array Review signature or an explicit unsupported/budget reason.
	 */
	public static function visual_signature( string $root, string $relative ): array {
		$path = Upload_Audit::resolve( $root, $relative );
		if ( null === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return array( 'reason' => 'unavailable_or_unsafe' );
		}
		if ( ! function_exists( 'imagecreatetruecolor' ) || ! function_exists( 'getimagesize' ) ) {
			return array( 'reason' => 'gd_unavailable' );
		}
		$before = stat( $path );
		if ( ! $before || $before['size'] > 16777216 || $before['size'] < 1 ) {
			return array( 'reason' => 'file_budget' );
		}
		$deadline = microtime( true ) + 3.0;
		$source   = fopen( $path, 'rb' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Bounded local read; no remote streams.
		if ( false === $source ) {
			return array( 'reason' => 'unavailable_or_unsafe' );
		}
		$opened = fstat( $source );
		if ( ! $opened || $opened['ino'] !== $before['ino'] || $opened['dev'] !== $before['dev'] || null === Upload_Audit::resolve( $root, $relative ) ) {
			fclose( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the bounded local read.
			return array( 'reason' => 'changed_during_read' );
		}
		$temporary = tmpfile(); // Automatically removed on close; private 0600 system temporary file.
		if ( false === $temporary ) {
			fclose( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the bounded local read.
			return array( 'reason' => 'temporary_storage_unavailable' );
		}
		$image  = null;
		$sample = null;
		try {
			$temporary_path = stream_get_meta_data( $temporary )['uri'];
			$public_roots   = array( $root, ABSPATH );
			if ( defined( 'WP_CONTENT_DIR' ) ) {
				$public_roots[] = WP_CONTENT_DIR;
			}
			foreach ( $public_roots as $public_root ) {
				$public_root = realpath( $public_root );
				if ( false !== $public_root && 0 === strpos( $temporary_path, rtrim( $public_root, '/' ) . '/' ) ) {
					return array( 'reason' => 'temporary_storage_not_private' );
				}
			}
			$copied = 0;
			while ( ! feof( $source ) ) {
				$chunk   = fread( $source, 65536 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fread -- Stream a bounded snapshot, never a full image string.
				$copied += false === $chunk ? 0 : strlen( $chunk );
				if ( false === $chunk || $copied > 16777216 || microtime( true ) > $deadline || strlen( $chunk ) !== fwrite( $temporary, $chunk ) ) { // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Private temporary snapshot, removed in finally.
					return array( 'reason' => 'copy_budget_or_io' );
				}
			}
			fflush( $temporary );
			$after = fstat( $source );
			if ( $copied !== (int) $before['size'] || $after['mtime'] !== $before['mtime'] || $after['ctime'] !== $before['ctime'] || $after['size'] !== $before['size'] ) {
				return array( 'reason' => 'changed_during_read' );
			}
			$info     = @getimagesize( $temporary_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid local images are returned as explicit review reasons.
			$decoders = array(
				'image/jpeg' => 'imagecreatefromjpeg',
				'image/png'  => 'imagecreatefrompng',
				'image/webp' => 'imagecreatefromwebp',
				'image/avif' => 'imagecreatefromavif',
			);
			if ( ! is_array( $info ) || ! isset( $decoders[ $info['mime'] ?? '' ] ) || ! function_exists( $decoders[ $info['mime'] ] ) ) {
				return array( 'reason' => 'unsupported_image' );
			}
			$width  = (int) $info[0];
			$height = (int) $info[1];
			if ( $width < 1 || $height < 1 || $width > 8000000 / $height ) {
				return array( 'reason' => 'pixel_budget' );
			}
			$memory = trim( (string) ini_get( 'memory_limit' ) );
			if ( preg_match( '/^(\d+)([KMG])?$/i', $memory, $limit ) ) {
				$power     = isset( $limit[2] ) ? strpos( 'KMG', strtoupper( $limit[2] ) ) + 1 : 0;
				$available = (float) $limit[1] * pow( 1024, $power ) - memory_get_usage( true );
				if ( $available < $width * $height * 16 + 33554432 ) {
					return array( 'reason' => 'memory_budget' );
				}
			}
			$decoder = $decoders[ $info['mime'] ];
			$image   = @$decoder( $temporary_path ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A malformed image is an expected review-only refusal.
			if ( false === $image ) {
				return array( 'reason' => 'decode_failed' );
			}
			if ( microtime( true ) > $deadline ) {
				return array( 'reason' => 'time_budget' );
			}
			$sample = imagecreatetruecolor( 9, 8 );
			if ( false === $sample ) {
				return array( 'reason' => 'decode_failed' );
			}
			// Composite transparent pixels against white consistently for comparison.
			imagefill( $sample, 0, 0, imagecolorallocate( $sample, 255, 255, 255 ) );
			if ( ! imagecopyresampled( $sample, $image, 0, 0, 0, 0, 9, 8, $width, $height ) ) {
				return array( 'reason' => 'decode_failed' );
			}
			$hash   = '';
			$nibble = 0;
			$bit    = 0;
			$rgb    = array( 0, 0, 0 );
			for ( $y = 0; $y < 8; ++$y ) {
				$luminance = array();
				for ( $x = 0; $x < 9; ++$x ) {
					$color       = imagecolorat( $sample, $x, $y );
					$red         = ( $color >> 16 ) & 255;
					$green       = ( $color >> 8 ) & 255;
					$blue        = $color & 255;
					$rgb[0]     += $red;
					$rgb[1]     += $green;
					$rgb[2]     += $blue;
					$luminance[] = 299 * $red + 587 * $green + 114 * $blue;
				}
				for ( $x = 0; $x < 8; ++$x ) {
					$nibble = ( $nibble << 1 ) | ( $luminance[ $x ] > $luminance[ $x + 1 ] ? 1 : 0 );
					++$bit;
					if ( 0 === $bit % 4 ) {
						$hash  .= dechex( $nibble );
						$nibble = 0;
					}
				}
			}
			$identity = hash_file( 'sha256', $temporary_path );
			if ( ! is_string( $identity ) || microtime( true ) > $deadline ) {
				return array( 'reason' => 'time_budget_or_hash_io' ); }
			return array(
				'sha256'      => $identity,
				'bytes'       => $copied,
				'algorithm'   => 'dhash-9x8-v1',
				'dhash'       => $hash,
				'aspect'      => $width / $height,
				'average_rgb' => array_map(
					static function ( $channel ) {
						return (int) round( $channel / 72 );
					},
					$rgb
				),
				'review_only' => true,
			);
		} finally {
			if ( $sample ) {
				imagedestroy( $sample );
			}
			if ( $image ) {
				imagedestroy( $image );
			}
			fclose( $source ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close local descriptor.
			fclose( $temporary ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Also deletes private snapshot.
		}
	}

	/**
	 * Compare two optional signatures without choosing a merge threshold.
	 *
	 * Low distance is a review hint, not proof: flat colors can have equal hashes.
	 * Ignores EXIF orientation and animation; cropped/rotated images need human review.
	 *
	 * @param array $first First signature.
	 * @param array $second Second signature.
	 * @return array Hamming/color/aspect distances, or unsupported reason.
	 */
	public static function visual_distance( array $first, array $second ): array {
		foreach ( array( $first, $second ) as $signature ) {
			if ( 'dhash-9x8-v1' !== ( $signature['algorithm'] ?? '' ) || ! isset( $signature['dhash'] ) || ! is_string( $signature['dhash'] ) || ! preg_match( '/^[a-f0-9]{16}$/D', $signature['dhash'] ) || ! isset( $signature['aspect'] ) || ! is_numeric( $signature['aspect'] ) || ! is_finite( (float) $signature['aspect'] ) || $signature['aspect'] <= 0 || ! isset( $signature['average_rgb'] ) || ! is_array( $signature['average_rgb'] ) || array_keys( $signature['average_rgb'] ) !== array( 0, 1, 2 ) ) {
				return array( 'reason' => 'invalid_signature' );
			}
			foreach ( $signature['average_rgb'] as $channel ) {
				if ( ! is_int( $channel ) || $channel < 0 || $channel > 255 ) {
					return array( 'reason' => 'invalid_signature' );
				}
			}
		}
		$bits     = array( 0, 1, 1, 2, 1, 2, 2, 3, 1, 2, 2, 3, 2, 3, 3, 4 );
		$distance = 0;
		for ( $i = 0; $i < 16; ++$i ) {
			$distance += $bits[ hexdec( $first['dhash'][ $i ] ) ^ hexdec( $second['dhash'][ $i ] ) ];
		}
		$color = 0;
		for ( $i = 0; $i < 3; ++$i ) {
			$color += pow( $first['average_rgb'][ $i ] - $second['average_rgb'][ $i ], 2 );
		}
		return array(
			'hamming'        => $distance,
			'aspect_delta'   => abs( (float) $first['aspect'] - (float) $second['aspect'] ),
			'color_distance' => round( sqrt( $color ), 3 ),
			'review_only'    => true,
		);
	}

	/**
	 * Return one attachment-ID cursor page of original-file hashes.
	 *
	 * Persist rows keyed by SHA256 and byte count in the caller's job store, then
	 * group there; state never carries the whole library in PHP memory. Multiple
	 * attachment IDs with one path are shared references, not duplicate files.
	 * Hashes are discovery hints: rehash and lock before any future merge.
	 *
	 * @param array $state Cursor containing after_id.
	 * @param int   $limit Page size, capped at 25 (at most 800 MiB read).
	 * @return array State, done flag, fingerprints and review-only skips.
	 * @throws \RuntimeException Attachment inventory cannot be read.
	 */
	public static function step( array $state = array(), int $limit = 10 ): array {
		global $wpdb;
		$limit = min( 25, max( 1, $limit ) );
		$after = max( 0, (int) ( $state['after_id'] ?? 0 ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live bounded discovery job page.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT ID FROM {$wpdb->posts} WHERE post_type = %s AND ID > %d ORDER BY ID LIMIT %d", 'attachment', $after, $limit ) );
		if ( $wpdb->last_error ) {
			throw new \RuntimeException( __( 'Could not read attachment inventory.', 'rapid-media-reclaim' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Exception data is escaped at the HTML boundary or encoded by REST/CLI, not HTML output here.
		}
		$rows    = array();
		$uploads = wp_upload_dir();
		foreach ( $ids as $id ) {
			$after  = (int) $id;
			$file   = get_post_meta( $after, '_wp_attached_file', true );
			$result = is_string( $file ) ? self::fingerprint( $uploads['basedir'], $file ) : array( 'reason' => 'invalid_metadata' );
			$rows[] = array_merge( array( 'attachment_id' => $after ), $result );
		}
		return array(
			'state' => array( 'after_id' => $after ),
			'done'  => count( $ids ) < $limit,
			'rows'  => $rows,
		);
	}
}
