<?php
/**
 * Featured image import.
 *
 * @package WPNewsSync\Receiver
 */

namespace WPNewsSync\Receiver;

use WP_Error;

defined( 'ABSPATH' ) || exit;

/**
 * Downloads a central featured image into the local Media Library, once.
 *
 * Security (SPEC §76-79):
 *  - only hosts of the configured central site URL may be fetched (filter `knsrcv_allowed_image_hosts` for CDNs);
 *  - redirects are followed manually (max 3) and every hop is checked against the same allowlist;
 *  - wp_safe_remote_get() additionally rejects private/loopback addresses and odd ports;
 *  - only jpg, jpeg, png, webp and gif; extension AND real content type (from the bytes) must agree;
 *  - the download is capped at the configured maximum size.
 */
final class Media {

	/**
	 * Allowed extensions and the content type each one must have.
	 */
	public const ALLOWED_TYPES = array(
		'jpg'  => 'image/jpeg',
		'jpeg' => 'image/jpeg',
		'png'  => 'image/png',
		'webp' => 'image/webp',
		'gif'  => 'image/gif',
	);

	public const META_SITE     = '_knsrcv_source_site';
	public const META_MEDIA_ID = '_knsrcv_source_media_id';
	public const META_URL      = '_knsrcv_source_media_url';

	private const MAX_REDIRECTS = 3;

	/**
	 * Imports (or reuses) the featured image.
	 *
	 * @param array<string, mixed> $image       Normalised payload image block.
	 * @param string               $source_site Source site ID.
	 * @param int                  $author_id   Author for the new attachment.
	 * @return array{attachment_id: int, reused: bool}|WP_Error Error codes: IMAGE_TOO_LARGE, IMAGE_IMPORT_FAILED.
	 */
	public static function import_featured( array $image, string $source_site, int $author_id ) {
		$url = (string) $image['url'];

		$existing = self::find_existing( $source_site, $url );

		if ( $existing > 0 ) {
			self::refresh_metadata( $existing, $image );

			return array(
				'attachment_id' => $existing,
				'reused'        => true,
			);
		}

		if ( ! self::host_allowed( $url ) ) {
			return self::failure( __( 'Featured image URL is not on the configured central site.', 'kloos-newsroom-sync-receiver' ) );
		}

		$name = self::file_name( $image );
		$ext  = strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );

		if ( ! isset( self::ALLOWED_TYPES[ $ext ] ) ) {
			return self::failure( __( 'Featured image type is not allowed (jpg, jpeg, png, webp, gif only).', 'kloos-newsroom-sync-receiver' ) );
		}

		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = wp_tempnam( $name );

		if ( ! $tmp ) {
			return self::failure( __( 'Could not create a temporary file.', 'kloos-newsroom-sync-receiver' ) );
		}

		$max_bytes = max( 1, (int) Settings::get( 'max_image_size_mb' ) ) * MB_IN_BYTES;
		$fetched   = self::download( $url, $tmp, $max_bytes );

		if ( is_wp_error( $fetched ) ) {
			wp_delete_file( $tmp );
			return $fetched;
		}

		$mime = wp_get_image_mime( $tmp );

		if ( self::ALLOWED_TYPES[ $ext ] !== $mime ) {
			wp_delete_file( $tmp );
			return self::failure( __( 'Downloaded file is not a valid image of the expected type.', 'kloos-newsroom-sync-receiver' ) );
		}

		$attachment_id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			0,
			null,
			wp_slash(
				array(
					'post_excerpt' => (string) $image['caption'],
					'post_content' => (string) $image['description'],
					'post_author'  => $author_id,
				)
			)
		);

		if ( is_wp_error( $attachment_id ) ) {
			wp_delete_file( $tmp );
			return self::failure( __( 'WordPress could not store the featured image.', 'kloos-newsroom-sync-receiver' ) );
		}

		update_post_meta( $attachment_id, self::META_SITE, $source_site );
		update_post_meta( $attachment_id, self::META_MEDIA_ID, (int) $image['id'] );
		update_post_meta( $attachment_id, self::META_URL, $url );

		if ( '' !== $image['alt'] ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $image['alt'] ) );
		}

		return array(
			'attachment_id' => (int) $attachment_id,
			'reused'        => false,
		);
	}

	/**
	 * Finds an attachment previously imported from this source URL.
	 *
	 * @param string $source_site Source site ID.
	 * @param string $url         Central image URL.
	 * @return int Attachment ID or 0.
	 */
	public static function find_existing( string $source_site, string $url ): int {
		$ids = get_posts(
			array(
				'post_type'              => 'attachment',
				'post_status'            => 'any',
				'posts_per_page'         => 1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
				// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Lookup by our own meta; bounded to attachments imported by this plugin.
				'meta_query'             => array(
					'relation' => 'AND',
					array(
						'key'   => self::META_SITE,
						'value' => $source_site,
					),
					array(
						'key'   => self::META_URL,
						'value' => $url,
					),
				),
			)
		);

		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Updates alt text, caption and description of a reused attachment when the central values are provided.
	 *
	 * @param int                  $attachment_id Attachment ID.
	 * @param array<string, mixed> $image         Normalised payload image block.
	 * @return void
	 */
	private static function refresh_metadata( int $attachment_id, array $image ): void {
		if ( '' !== $image['alt'] && get_post_meta( $attachment_id, '_wp_attachment_image_alt', true ) !== $image['alt'] ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', wp_slash( $image['alt'] ) );
		}

		$post = get_post( $attachment_id );

		if ( ! $post ) {
			return;
		}

		$changes = array();

		if ( '' !== $image['caption'] && $post->post_excerpt !== $image['caption'] ) {
			$changes['post_excerpt'] = $image['caption'];
		}

		if ( '' !== $image['description'] && $post->post_content !== $image['description'] ) {
			$changes['post_content'] = $image['description'];
		}

		if ( $changes ) {
			$changes['ID'] = $attachment_id;
			wp_update_post( wp_slash( $changes ) );
		}
	}

	/**
	 * File name to store: the payload's filename, else the last segment of the URL path.
	 *
	 * @param array<string, mixed> $image Normalised payload image block.
	 * @return string
	 */
	private static function file_name( array $image ): string {
		if ( '' !== $image['filename'] ) {
			return (string) $image['filename'];
		}

		$path = (string) wp_parse_url( (string) $image['url'], PHP_URL_PATH );

		return sanitize_file_name( wp_basename( $path ) );
	}

	/**
	 * Whether a URL points to an allowed source host over http(s).
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	private static function host_allowed( string $url ): bool {
		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		$host   = Utils::host_of( $url );

		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) || '' === $host ) {
			return false;
		}

		$allowed = array_filter( array( Utils::host_of( (string) Settings::get( 'central_site_url' ) ) ) );

		/**
		 * Filters the hosts featured images may be downloaded from, for example to add a CDN host.
		 *
		 * @param string[] $allowed Lower-case host names. Defaults to the host of the configured central site URL.
		 */
		$allowed = (array) apply_filters( 'knsrcv_allowed_image_hosts', $allowed );

		return in_array( $host, array_map( 'strtolower', $allowed ), true );
	}

	/**
	 * Downloads $url into $tmp, following at most MAX_REDIRECTS redirects that stay on allowed hosts.
	 *
	 * @param string $url       Start URL (already checked against the allowlist).
	 * @param string $tmp       Temp file path.
	 * @param int    $max_bytes Size limit.
	 * @return true|WP_Error
	 */
	private static function download( string $url, string $tmp, int $max_bytes ) {
		$current = $url;

		for ( $hop = 0; $hop <= self::MAX_REDIRECTS; $hop++ ) {
			if ( ! self::host_allowed( $current ) ) {
				return self::failure( __( 'Featured image redirected outside the allowed hosts.', 'kloos-newsroom-sync-receiver' ) );
			}

			$response = wp_safe_remote_get(
				$current,
				array(
					'timeout'             => 20,
					'redirection'         => 0,
					'stream'              => true,
					'filename'            => $tmp,
					// One byte more than allowed, so an oversized file is detectable instead of silently truncated.
					'limit_response_size' => $max_bytes + 1,
					'headers'             => array( 'Accept' => 'image/jpeg,image/png,image/webp,image/gif' ),
				)
			);

			if ( is_wp_error( $response ) ) {
				return self::failure( __( 'Featured image download failed.', 'kloos-newsroom-sync-receiver' ) );
			}

			$code = (int) wp_remote_retrieve_response_code( $response );

			if ( in_array( $code, array( 301, 302, 303, 307, 308 ), true ) ) {
				$location = wp_remote_retrieve_header( $response, 'location' );
				$current  = is_string( $location ) && '' !== $location ? self::absolute_url( $location, $current ) : '';
				continue;
			}

			if ( 200 !== $code ) {
				return self::failure(
					sprintf(
						/* translators: %d: HTTP status code. */
						__( 'Featured image download failed with HTTP status %d.', 'kloos-newsroom-sync-receiver' ),
						$code
					)
				);
			}

			$size = (int) filesize( $tmp );

			if ( $size > $max_bytes ) {
				return new WP_Error( 'IMAGE_TOO_LARGE', __( 'Featured image exceeds the maximum allowed size.', 'kloos-newsroom-sync-receiver' ) );
			}

			return $size > 0 ? true : self::failure( __( 'Featured image is empty.', 'kloos-newsroom-sync-receiver' ) );
		}

		return self::failure( __( 'Featured image has too many redirects.', 'kloos-newsroom-sync-receiver' ) );
	}

	/**
	 * Resolves a Location header against the URL that returned it.
	 *
	 * @param string $location Location header value.
	 * @param string $base     URL of the redirecting response.
	 * @return string Absolute URL, or an empty string when it cannot be resolved.
	 */
	private static function absolute_url( string $location, string $base ): string {
		if ( 1 === preg_match( '#^https?://#i', $location ) ) {
			return $location;
		}

		$parts = wp_parse_url( $base );

		if ( empty( $parts['scheme'] ) || empty( $parts['host'] ) ) {
			return '';
		}

		$origin = $parts['scheme'] . '://' . $parts['host'] . ( isset( $parts['port'] ) ? ':' . $parts['port'] : '' );

		if ( 0 === strpos( $location, '//' ) ) {
			return $parts['scheme'] . ':' . $location;
		}

		if ( 0 === strpos( $location, '/' ) ) {
			return $origin . $location;
		}

		$dir = isset( $parts['path'] ) ? trailingslashit( dirname( $parts['path'] ) ) : '/';

		return $origin . $dir . $location;
	}

	/**
	 * Builds the generic import failure.
	 *
	 * @param string $message Message (no secrets, no internal paths).
	 * @return WP_Error
	 */
	private static function failure( string $message ): WP_Error {
		return new WP_Error( 'IMAGE_IMPORT_FAILED', $message );
	}
}
