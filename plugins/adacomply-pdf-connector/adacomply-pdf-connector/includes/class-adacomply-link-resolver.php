<?php
/**
 * Finds the media-library PDF behind an original_url that is not a plain uploads link.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * The crawler records the address a link points to. That may be a download
 * manager link (/download/123/), an attachment page (?attachment_id=5), or a
 * short link that redirects to the file. Each is followed back to the PDF
 * attachment where that is possible. Nothing is downloaded.
 */
final class ADAComply_Link_Resolver {

	const MAX_HOPS = 3;

	/**
	 * Attachment ID for an original_url, or a failure reason.
	 *
	 * @param string $url original_url.
	 * @return int|WP_Error Attachment ID, or WP_Error whose code is the reason.
	 */
	public static function attachment_for( $url ) {
		$id = ADAComply_Attachment_Finder::find_pdf( $url );
		if ( $id > 0 ) {
			return $id;
		}
		if ( ! self::is_this_site( $url ) ) {
			return self::fail( 'original_url_not_on_this_site', $url );
		}
		if ( self::is_uploads_url( $url ) ) {
			return self::fail( 'attachment_not_found', $url );
		}
		$id = self::pdf_attachment( url_to_postid( $url ) );
		if ( 0 === $id ) {
			$id = ADAComply_Download_Monitor_Lookup::find_pdf( $url );
		}
		// A download link answers with the file itself, and a HEAD to it can
		// count as a download, so only other links are asked for a redirect.
		if ( 0 === $id && ! ADAComply_Download_Monitor_Lookup::is_download_link( $url ) ) {
			$id = self::follow_redirects( $url );
		}
		if ( $id > 0 ) {
			ADAComply_Logger::info( sprintf( 'Resolved %s to attachment %d', $url, $id ) );
			return $id;
		}
		return self::fail( 'original_url_not_a_media_file', $url );
	}

	/**
	 * Ask the site for the URL without following redirects, and use a
	 * Location that leads to a media-library PDF on this site.
	 *
	 * @param string $url On-site URL.
	 * @return int Attachment ID, or 0.
	 */
	private static function follow_redirects( $url ) {
		for ( $hop = 0; $hop < self::MAX_HOPS; $hop++ ) {
			$resp = wp_safe_remote_head( $url, array( 'redirection' => 0, 'timeout' => 10 ) );
			if ( is_wp_error( $resp ) ) {
				ADAComply_Logger::warning( sprintf( 'Could not ask %s for its target: %s', $url, $resp->get_error_message() ) );
				return 0;
			}
			$code     = (int) wp_remote_retrieve_response_code( $resp );
			$location = (string) wp_remote_retrieve_header( $resp, 'location' );
			if ( $code < 300 || $code > 399 || '' === $location ) {
				ADAComply_Logger::debug( sprintf( '%s answered HTTP %d with no redirect', $url, $code ) );
				return 0;
			}
			$url = WP_Http::make_absolute_url( $location, $url );
			if ( ! self::is_this_site( $url ) ) {
				ADAComply_Logger::debug( 'Redirect leaves this site: ' . $url );
				return 0;
			}
			$id = ADAComply_Attachment_Finder::find_pdf( $url );
			if ( $id > 0 ) {
				return $id;
			}
		}
		return 0;
	}

	/**
	 * The ID if it is a PDF attachment.
	 *
	 * @param int $id Post ID.
	 * @return int
	 */
	public static function pdf_attachment( $id ) {
		$id = (int) $id;
		return ( $id > 0 && 'attachment' === get_post_type( $id ) && 'application/pdf' === get_post_mime_type( $id ) ) ? $id : 0;
	}

	/**
	 * Same host as the site, ignoring www.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_this_site( $url ) {
		$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$home = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
		return '' !== $host && preg_replace( '/^www\./', '', $host ) === preg_replace( '/^www\./', '', $home );
	}

	/**
	 * Whether the path is inside the uploads folder.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function is_uploads_url( $url ) {
		$uploads = wp_upload_dir( null, false );
		$base    = trailingslashit( (string) wp_parse_url( $uploads['baseurl'], PHP_URL_PATH ) );
		return 0 === strpos( (string) wp_parse_url( $url, PHP_URL_PATH ), $base );
	}

	/**
	 * Log and build the failure.
	 *
	 * @param string $reason Reason token.
	 * @param string $url    URL.
	 * @return WP_Error
	 */
	private static function fail( $reason, $url ) {
		ADAComply_Logger::debug( sprintf( 'No PDF attachment for %s: %s', $url, $reason ) );
		return new WP_Error( $reason, $reason );
	}
}
