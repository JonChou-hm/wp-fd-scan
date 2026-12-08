<?php
/**
 * Decode and re-encode opt-in visual cues, stripping original metadata.
 *
 * @package GuidedTasks
 */

namespace VexMedia\GuidedTasks;

defined( 'ABSPATH' ) || exit;

/**
 * Decode, validate and re-encode an approved visual cue.
 *
 * @param mixed $data Redacted JPEG data URI.
 * @return string|\WP_Error
 */
function clean_cue( $data ) {
	if ( ! is_string( $data ) || strlen( $data ) > 190000 || ! str_starts_with( $data, 'data:image/jpeg;base64,' ) || ! function_exists( 'imagecreatefromstring' ) ) {
		return problem( 'Visual cues require a small JPEG image and the PHP GD extension.' );
	}
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Raster bytes for a reviewed image data URI.
	$bytes = base64_decode( substr( $data, 23 ), true );
	$info  = $bytes ? getimagesizefromstring( $bytes ) : false;
	if ( ! $info || IMAGETYPE_JPEG !== $info[2] || $info[0] < 1 || $info[1] < 1 || $info[0] > 800 || $info[1] > 600 ) {
		return problem( 'Visual cue has invalid dimensions or format.' );
	}
	$image = imagecreatefromstring( $bytes );
	if ( false === $image ) {
		return problem( 'Unreadable visual cue.' );
	}
	ob_start();
	imagejpeg( $image, null, 82 );
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Raster bytes for a reviewed image data URI.
	return 'data:image/jpeg;base64,' . base64_encode( ob_get_clean() );
}
