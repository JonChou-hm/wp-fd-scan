<?php
/**
 * Resolves imported media URLs to attachments on this site.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Media resolver with a per-import cache, so an image used on several pages
 * in one file is only downloaded once.
 */
final class SynWP_CT_Media {

	/**
	 * Attachment meta holding the URL an image was imported from.
	 */
	const SOURCE_META = '_synwp_ct_source_url';

	/**
	 * Whether files may be downloaded.
	 *
	 * @var bool
	 */
	private $download;

	/**
	 * Resolved URLs: source URL => array( 'id' => int, 'url' => string, 'new' => bool ) or WP_Error.
	 *
	 * @var array
	 */
	private $cache = array();

	/**
	 * Hosts images may be downloaded from (lowercase). Empty allows none.
	 *
	 * @var string[]
	 */
	private $allowed_hosts = array();

	/**
	 * Limits downloads to the hosts of the given URLs, usually the export
	 * file's source site and home URLs.
	 *
	 * @param string[] $urls URLs whose hosts are allowed.
	 */
	public function set_allowed_hosts( array $urls ) {
		$hosts = array();
		foreach ( $urls as $url ) {
			$host = is_string( $url ) ? wp_parse_url( $url, PHP_URL_HOST ) : null;
			if ( is_string( $host ) && '' !== $host ) {
				$hosts[] = strtolower( $host );
			}
		}

		/**
		 * Filters the hosts images may be downloaded from during an import.
		 *
		 * @param string[] $hosts Lowercase host names. Default: the source site's hosts.
		 * @param string[] $urls  The source URLs they came from.
		 */
		$this->allowed_hosts = array_map( 'strtolower', (array) apply_filters( 'synwp_ct_media_allowed_hosts', array_values( array_unique( $hosts ) ), $urls ) );
	}

	/**
	 * Constructor.
	 *
	 * @param bool $download Whether to sideload images that are not already on this site.
	 */
	public function __construct( $download ) {
		$this->download = (bool) $download;
	}

	/**
	 * Finds or imports the attachment for a source URL.
	 *
	 * A URL that already belongs to this site's Media Library (for example when
	 * importing on the same site) is reused instead of downloaded again.
	 *
	 * @param string $url   Source URL.
	 * @param string $alt   Alt text for a new attachment.
	 * @param string $title Title for a new attachment.
	 * @return array|WP_Error|null Array( id, url, new ), an error, or null when skipped.
	 */
	public function resolve( $url, $alt = '', $title = '' ) {
		if ( isset( $this->cache[ $url ] ) ) {
			return $this->cache[ $url ];
		}

		$local_id = attachment_url_to_postid( $url );
		if ( ! $local_id ) {
			$local_id = self::find_previous_import( $url );
		}

		if ( $local_id ) {
			$this->cache[ $url ] = array(
				'id'  => (int) $local_id,
				'url' => (string) wp_get_attachment_url( $local_id ),
				'new' => false,
			);
			return $this->cache[ $url ];
		}

		if ( ! $this->download ) {
			return null;
		}

		/**
		 * Filters a local copy of an image to use instead of downloading it,
		 * such as a file bundled with the import. Free never sets one.
		 *
		 * @param string|null $path Absolute path to a readable file, or null to download.
		 * @param string      $url  Source URL.
		 */
		$local_file = apply_filters( 'synwp_ct_media_local_file', null, $url );

		$this->cache[ $url ] = is_string( $local_file ) && '' !== $local_file && is_readable( $local_file )
			? $this->sideload( $url, $alt, $title, $local_file )
			: $this->sideload( $url, $alt, $title );

		return $this->cache[ $url ];
	}

	/**
	 * An attachment created by an earlier import of the same URL, so
	 * re-importing a file doesn't duplicate its images.
	 *
	 * @param string $url Source URL.
	 * @return int Attachment ID or 0.
	 */
	private static function find_previous_import( $url ) {
		$ids = get_posts(
			array(
				'post_type'      => 'attachment',
				'post_status'    => 'inherit',
				'fields'         => 'ids',
				'posts_per_page' => 1,
				'no_found_rows'  => true,
				'meta_key'       => self::SOURCE_META, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
				'meta_value'     => esc_url_raw( $url ), // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
			)
		);

		return $ids ? (int) $ids[0] : 0;
	}

	/**
	 * Downloads a URL into the Media Library.
	 *
	 * Uses download_url(), which goes through wp_safe_remote_get() and so refuses
	 * private and loopback addresses.
	 *
	 * @param string      $url        Source URL.
	 * @param string      $alt        Alt text.
	 * @param string      $title      Attachment title.
	 * @param string|null $local_file Local copy to use instead of downloading.
	 * @return array|WP_Error
	 */
	private function sideload( $url, $alt, $title, $local_file = null ) {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		if ( null !== $local_file ) {
			// Work on a copy: media_handle_sideload() moves the file it is given.
			$tmp = wp_tempnam( wp_basename( $local_file ) );
			if ( ! $tmp || ! copy( $local_file, $tmp ) ) {
				return new WP_Error( 'synwp_ct_copy_failed', __( 'The bundled image could not be copied.', 'synapsewp-content-transfer-for-elementor' ) );
			}
		} else {
			if ( ! wp_http_validate_url( $url ) ) {
				return new WP_Error( 'synwp_ct_bad_url', __( 'Not a valid public URL.', 'synapsewp-content-transfer-for-elementor' ) );
			}

			$host = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
			if ( ! in_array( $host, $this->allowed_hosts, true ) ) {
				return new WP_Error( 'synwp_ct_foreign_host', __( 'Images are only downloaded from the site the file was exported from.', 'synapsewp-content-transfer-for-elementor' ) );
			}

			$tmp = download_url( $url, 60 );
			if ( is_wp_error( $tmp ) ) {
				return $tmp;
			}
		}

		$name = sanitize_file_name( wp_basename( (string) wp_parse_url( $url, PHP_URL_PATH ) ) );
		if ( '' === $name ) {
			$name = 'image';
		}

		// A deleted file often comes back as an HTML "not found" page with status 200.
		$is_svg = 'svg' === strtolower( pathinfo( $name, PATHINFO_EXTENSION ) );
		if ( ! $is_svg && ! wp_get_image_mime( $tmp ) ) {
			wp_delete_file( $tmp );
			return new WP_Error( 'synwp_ct_not_an_image', __( 'The URL did not return an image; it may have been deleted on the source site.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		$attachment_id = media_handle_sideload(
			array(
				'name'     => $name,
				'tmp_name' => $tmp,
			),
			0,
			'' !== $title ? $title : null
		);

		if ( file_exists( $tmp ) ) {
			wp_delete_file( $tmp );
		}

		if ( is_wp_error( $attachment_id ) ) {
			return $attachment_id;
		}

		if ( '' !== $alt ) {
			update_post_meta( $attachment_id, '_wp_attachment_image_alt', sanitize_text_field( $alt ) );
		}

		update_post_meta( $attachment_id, self::SOURCE_META, esc_url_raw( $url ) );

		return array(
			'id'  => (int) $attachment_id,
			'url' => (string) wp_get_attachment_url( $attachment_id ),
			'new' => true,
		);
	}

	/**
	 * Attaches attachments created during this import to a post, if still unattached.
	 *
	 * @param int[] $attachment_ids Attachment IDs.
	 * @param int   $post_id        Parent post ID.
	 */
	public static function attach( array $attachment_ids, $post_id ) {
		foreach ( array_unique( $attachment_ids ) as $attachment_id ) {
			$attachment = get_post( $attachment_id );

			if ( $attachment && 0 === (int) $attachment->post_parent ) {
				wp_update_post(
					array(
						'ID'          => (int) $attachment_id,
						'post_parent' => (int) $post_id,
					)
				);
			}
		}
	}
}
