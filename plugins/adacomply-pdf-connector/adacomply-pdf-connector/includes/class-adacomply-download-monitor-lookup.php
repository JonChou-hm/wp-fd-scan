<?php
/**
 * Resolves a Download Monitor link (/download/123/ or ?download=123) to its file.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Download Monitor serves its links through PHP with no redirect, so the file
 * is read from its own repository: download -> current version -> file URLs.
 * Only a file that is a media-library PDF can be swapped in place.
 */
final class ADAComply_Download_Monitor_Lookup {

	/**
	 * Attachment ID behind a Download Monitor link, or 0.
	 *
	 * @param string $url Link.
	 * @return int
	 */
	public static function find_pdf( $url ) {
		if ( ! function_exists( 'download_monitor' ) ) {
			return 0;
		}
		$download_id = self::download_id( $url );
		if ( 0 === $download_id ) {
			return 0;
		}
		try {
			$download = download_monitor()->service( 'download_repository' )->retrieve_single( $download_id );
			$files    = (array) $download->get_version()->get_mirrors();
		} catch ( Throwable $e ) {
			ADAComply_Logger::warning( sprintf( 'Download Monitor lookup of download %d failed: %s', $download_id, $e->getMessage() ) );
			return 0;
		}
		foreach ( $files as $file ) {
			$id = ADAComply_Attachment_Finder::find_pdf( self::as_url( (string) $file ) );
			if ( $id > 0 ) {
				return $id;
			}
		}
		ADAComply_Logger::debug( sprintf( 'Download Monitor download %d has no media-library PDF', $download_id ) );
		return 0;
	}

	/**
	 * Whether the link is a Download Monitor download link.
	 *
	 * @param string $url Link.
	 * @return bool
	 */
	public static function is_download_link( $url ) {
		return function_exists( 'download_monitor' ) && self::download_id( $url ) > 0;
	}

	/**
	 * Download post ID from the link, with Download Monitor's own endpoint settings.
	 *
	 * @param string $url Link.
	 * @return int
	 */
	private static function download_id( $url ) {
		$endpoint = (string) get_option( 'dlm_download_endpoint', 'download' );
		$endpoint = '' === $endpoint ? 'download' : $endpoint;
		$raw      = '';
		parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $query );
		if ( ! empty( $query[ $endpoint ] ) && is_string( $query[ $endpoint ] ) ) {
			$raw = $query[ $endpoint ];
		} elseif ( preg_match( '~/' . preg_quote( $endpoint, '~' ) . '/([^/?#]+)/?$~', (string) wp_parse_url( $url, PHP_URL_PATH ), $m ) ) {
			$raw = rawurldecode( $m[1] );
		}
		if ( '' === $raw ) {
			return 0;
		}
		if ( 'slug' === get_option( 'dlm_download_endpoint_value', 'ID' ) ) {
			$post = get_page_by_path( sanitize_title( $raw ), OBJECT, 'dlm_download' );
			$id   = $post ? (int) $post->ID : 0;
		} else {
			$id = absint( $raw );
		}
		return ( $id > 0 && 'dlm_download' === get_post_type( $id ) ) ? $id : 0;
	}

	/**
	 * A file entry may be a URL or a server path. Paths in uploads become URLs.
	 *
	 * @param string $file File entry.
	 * @return string
	 */
	private static function as_url( $file ) {
		if ( preg_match( '#^https?://#i', $file ) ) {
			return $file;
		}
		$uploads = wp_upload_dir( null, false );
		$base    = trailingslashit( $uploads['basedir'] );
		return 0 === strpos( $file, $base ) ? trailingslashit( $uploads['baseurl'] ) . substr( $file, strlen( $base ) ) : '';
	}
}
