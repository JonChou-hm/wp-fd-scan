<?php
/**
 * Shared GD safety helpers.
 *
 * @package Optimazz
 */

namespace Optimazz\Modules\Media;

defined( 'ABSPATH' ) || exit;

class Gd {

	/**
	 * Whether this server has ANY image-processing engine (GD or ImageMagick).
	 * With neither, compression and WebP/AVIF cannot run — every image would be
	 * skipped — so callers should stop early and tell the user to enable one.
	 *
	 * @return bool
	 */
	public static function has_engine() {
		// Match the Server Requirements report's detection exactly, including
		// the functional fallbacks, so the two never disagree.
		return extension_loaded( 'gd' )
			|| function_exists( 'gd_info' )
			|| function_exists( 'imagecreatetruecolor' )
			|| extension_loaded( 'imagick' )
			|| class_exists( '\Imagick' );
	}

	/**
	 * How many image attachments to process per bulk request, scaled to the
	 * host's PHP memory limit. On a small (128 MB) host, converting/optimising
	 * one attachment — with all its thumbnail sizes, each decoded and re-encoded
	 * to WebP/AVIF — is already close to the ceiling, so we do a single
	 * attachment per request and let the browser drive the loop over the rest.
	 * Each request is a fresh PHP process with fresh memory, so 1,000 images
	 * simply become 1,000 short, safe requests instead of one that runs out of
	 * memory. Filterable via `optimazz_media_batch_size`.
	 *
	 * @return int Attachments per request (at least 1).
	 */
	public static function batch_size() {
		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );
		if ( $limit < 1 ) {
			$size = 8; // Unlimited.
		} elseif ( $limit <= 134217728 ) {
			$size = 1; // <= 128 MB — one at a time.
		} elseif ( $limit <= 268435456 ) {
			$size = 3; // <= 256 MB.
		} else {
			$size = 6;
		}
		/**
		 * Filter how many attachments a bulk media request processes.
		 *
		 * @param int $size  Attachments per request.
		 * @param int $limit Detected memory limit in bytes.
		 */
		return max( 1, (int) apply_filters( 'optimazz_media_batch_size', $size, $limit ) );
	}

	/**
	 * Whether GD can decode an image of this size within the memory limit.
	 *
	 * GD decompresses the whole bitmap into memory (roughly 4 bytes per pixel),
	 * so one large photo can exhaust the limit and take the entire request down
	 * with a fatal error. During a bulk run that kills the job outright, so it
	 * is better to skip an image we cannot afford than to crash.
	 *
	 * @param int $width  Image width in pixels.
	 * @param int $height Image height in pixels.
	 * @return bool True when there is headroom to decode the image.
	 */
	public static function can_afford( $width, $height ) {
		$width  = (int) $width;
		$height = (int) $height;
		if ( $width < 1 || $height < 1 ) {
			return false;
		}

		$limit = wp_convert_hr_to_bytes( ini_get( 'memory_limit' ) );

		// Megapixel ceiling, scaled to the host's memory. A next-gen ENCODE —
		// AVIF (libavif) above all — can exhaust memory OR the max execution time,
		// and that fatal cannot be caught (it takes the whole request down and the
		// batch returns a non-JSON "critical error"). Skipping a too-big image is
		// always better than crashing the job, so the ceiling is lower on
		// low-memory hosts. Roughly ~1 MP per 20 MB of limit, clamped to 4–24 MP.
		$limit_mb = $limit > 0 ? ( $limit / 1048576.0 ) : 1024.0; // treat "unlimited" as generous.
		$auto_mp  = max( 4.0, min( 24.0, $limit_mb / 20.0 ) );
		$max_mp   = (float) apply_filters( 'optimazz_media_max_megapixels', $auto_mp, $limit );
		$megapixels = ( (float) $width * (float) $height ) / 1000000.0;
		if ( $max_mp > 0 && $megapixels > $max_mp ) {
			return false;
		}

		if ( $limit < 1 ) {
			return true; // Unlimited (-1) or unreadable — the megapixel ceiling above is the guard.
		}

		// Peak memory during decode + a next-gen encode is far above the raw
		// bitmap — AVIF (libavif) in particular allocates several times the
		// source. A too-optimistic estimate lets a large image through and it
		// dies with a fatal out-of-memory (which cannot be caught, so the REST
		// batch returns a non-JSON error). Use a conservative 16 bytes/pixel
		// and keep an 8 MB safety reserve, so an oversized image is skipped
		// rather than crashing the whole batch.
		$needed    = (float) $width * (float) $height * 16.0;
		$available = $limit - memory_get_usage( true ) - ( 8 * 1024 * 1024 );

		return $needed > 0 && $needed < $available;
	}
}
