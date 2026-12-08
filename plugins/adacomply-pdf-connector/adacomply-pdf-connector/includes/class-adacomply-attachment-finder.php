<?php
/**
 * Finds the PDF attachment for an original_url.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Tries the URL as given, then http/https and www/no-www variants, each with
 * the path as given and percent-decoded (the media library stores the raw
 * file name; a crawled link may carry %20 or an encoded accent).
 */
final class ADAComply_Attachment_Finder {

	/**
	 * Find a PDF attachment ID.
	 *
	 * @param string $url Public URL of the original file.
	 * @return int Attachment ID, or 0.
	 */
	public static function find_pdf( $url ) {
		foreach ( self::variants( $url ) as $candidate ) {
			$id = attachment_url_to_postid( $candidate );
			if ( $id > 0 && 'application/pdf' === get_post_mime_type( $id ) ) {
				return (int) $id;
			}
		}
		return 0;
	}

	/**
	 * URL variants to try, the given URL first.
	 *
	 * @param string $url URL.
	 * @return string[]
	 */
	public static function variants( $url ) {
		$url   = strtok( trim( (string) $url ), '?#' );
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['path'] ) ) {
			return array();
		}
		$host  = strtolower( $parts['host'] );
		$bare  = preg_replace( '/^www\./', '', $host );
		$hosts = array( $host, $bare, 'www.' . $bare );
		$port  = isset( $parts['port'] ) ? ':' . (int) $parts['port'] : '';
		$paths = array_unique( array( $parts['path'], rawurldecode( $parts['path'] ) ) );

		$out = array( $url );
		foreach ( $paths as $path ) {
			foreach ( array( 'https', 'http' ) as $scheme ) {
				foreach ( array_unique( $hosts ) as $h ) {
					$out[] = $scheme . '://' . $h . $port . $path;
				}
			}
		}
		return array_values( array_unique( $out ) );
	}
}
