<?php
/**
 * Read a WordPress attachment directly rather than requesting its public URL.
 *
 * @package IaraNativeAISocialMediaAutoPoster
 */

namespace IaraNativeAISocialMediaAutoPoster\Support;

use IaraNativeAISocialMediaAutoPoster\Content\PostContext;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

final class Media {
	/**
	 * Resolve a small source image for an upload to a social network.
	 * The URL is matched against the featured/AI attachment ID before reading files;
	 * arbitrary user-supplied filesystem paths are never accepted.
	 *
	 * @param PostContext $context Source post context.
	 * @param int         $maximum Maximum number of bytes.
	 * @return array|null Array containing bytes and MIME type, or null.
	 */
	public static function read( PostContext $context, $maximum ) {
		$url     = esc_url_raw( (string) $context->social_image_url );
		$maximum = max( 1, (int) $maximum );
		if ( '' === $url ) {
			return null;
		}

		$featured = (int) get_post_thumbnail_id( $context->post_id );
		$generated = absint( get_post_meta( $context->post_id, '_inaismap_ai_image_attachment_id', true ) );
		foreach ( array_unique( array_filter( array( $generated, $featured ) ) ) as $attachment_id ) {
			$attachment_url = (string) wp_get_attachment_url( $attachment_id );
			if ( $url !== $attachment_url && ( $attachment_id !== $featured || $url !== (string) $context->image_url ) ) {
				continue;
			}
			$filename = get_attached_file( $attachment_id );
			if ( is_string( $filename ) && is_file( $filename ) && is_readable( $filename ) ) {
				$size = filesize( $filename );
				if ( false === $size || $size < 1 || $size > $maximum ) {
					return null;
				}
				$bytes = file_get_contents( $filename ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read a verified, local, size-bounded WP media attachment; no HTTP request.
				if ( ! is_string( $bytes ) || '' === $bytes ) {
					return null;
				}
				$mime = (string) get_post_mime_type( $attachment_id );
				return array( 'bytes' => $bytes, 'mime' => sanitize_mime_type( $mime ) );
			}
			// The original file may be offloaded; only remote-CDN reads are allowed below.
			break;
		}

		$host = wp_parse_url( $url, PHP_URL_HOST );
		$origin = wp_parse_url( home_url( '/' ), PHP_URL_HOST );
		if ( ! is_string( $host ) || ! is_string( $origin ) || 0 === strcasecmp( $host, $origin ) ) {
			// Avoid an HTTP loopback into the already busy origin/PHP-FPM pool.
			return null;
		}

		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout'             => 5,
				'redirection'         => 1,
				'limit_response_size' => $maximum + 1,
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			ExecutionBudget::require_time();
			return null;
		}
		$bytes = (string) wp_remote_retrieve_body( $response );
		if ( '' === $bytes || strlen( $bytes ) > $maximum ) {
			return null;
		}
		$mime = (string) wp_remote_retrieve_header( $response, 'content-type' );
		$parts = explode( ';', $mime, 2 );
		$mime = trim( $parts[0] );
		return array( 'bytes' => $bytes, 'mime' => sanitize_mime_type( $mime ) );
	}
}
