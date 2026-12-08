<?php
namespace Academy\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves an image URL from an export file to a local attachment ID.
 *
 * Failures never throw: callers get 0 so an import keeps running without the image.
 */
class MediaImporter {
	const SOURCE_URL_META = '_academy_import_source_url';

	// Old export files often point at sites that are gone; keep a dead host
	// from eating the whole request (max_execution_time is often 30s).
	const HTTP_TIMEOUT = 5;
	const TIME_BUDGET  = 15;

	/** @var array<string,bool> Hosts that refused or timed out during this request. */
	private static $failed_hosts = [];

	/** @var float Seconds spent downloading during this request. */
	private static $time_spent = 0.0;

	/**
	 * @param string $url       Image URL taken from the export file.
	 * @param int    $parent_id Post the new attachment is attached to.
	 * @return int Attachment ID, or 0 when the image could not be imported.
	 */
	public static function import_image_from_url( $url, $parent_id = 0 ) {
		$url = esc_url_raw( trim( (string) $url ), [ 'http', 'https' ] );
		if ( empty( $url ) ) {
			return 0;
		}

		// Same site (or already imported once): reuse the existing attachment.
		$attachment_id = attachment_url_to_postid( $url );
		if ( $attachment_id && wp_attachment_is_image( $attachment_id ) ) {
			return (int) $attachment_id;
		}

		$attachment_id = self::get_previously_imported( $url );
		if ( $attachment_id ) {
			return $attachment_id;
		}

		$host   = strtolower( (string) wp_parse_url( $url, PHP_URL_HOST ) );
		$budget = (float) apply_filters( 'academy/import/media_time_budget', self::TIME_BUDGET );
		if ( isset( self::$failed_hosts[ $host ] ) || self::$time_spent >= $budget ) {
			return 0;
		}

		if ( ! function_exists( 'media_sideload_image' ) ) {
			require_once ABSPATH . 'wp-admin/includes/media.php';
			require_once ABSPATH . 'wp-admin/includes/file.php';
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}

		$cap_timeout = function ( $args ) {
			$args['timeout'] = min( (float) ( $args['timeout'] ?? self::HTTP_TIMEOUT ), self::HTTP_TIMEOUT );
			return $args;
		};
		add_filter( 'http_request_args', $cap_timeout );
		$started       = microtime( true );
		$attachment_id = media_sideload_image( $url, absint( $parent_id ), null, 'id' );
		self::$time_spent += microtime( true ) - $started;
		remove_filter( 'http_request_args', $cap_timeout );

		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			// Connection-level failure: the host is down, skip its other images. A 404 only loses this one.
			if ( is_wp_error( $attachment_id ) && 'http_request_failed' === $attachment_id->get_error_code() ) {
				self::$failed_hosts[ $host ] = true;
			}
			return 0;
		}

		update_post_meta( $attachment_id, self::SOURCE_URL_META, $url );
		return (int) $attachment_id;
	}

	/**
	 * @param int    $post_id
	 * @param string $url
	 * @return int Attachment ID set as the thumbnail, or 0.
	 */
	public static function set_post_thumbnail_from_url( $post_id, $url ) {
		$attachment_id = self::import_image_from_url( $url, $post_id );
		if ( $attachment_id && set_post_thumbnail( $post_id, $attachment_id ) ) {
			return $attachment_id;
		}
		return 0;
	}

	/**
	 * Imports images that an HTML body hotlinks from another site, and points
	 * the <img> tags (and image block ids) at the local copies.
	 * Images that are already local or cannot be imported are left untouched.
	 *
	 * @param string $content   Sanitized HTML.
	 * @param int    $parent_id Post the new attachments are attached to.
	 * @return string
	 */
	public static function import_content_images( $content, $parent_id = 0 ) {
		if ( ! is_string( $content ) || false === stripos( $content, '<img' ) || ! class_exists( 'WP_HTML_Tag_Processor' ) ) {
			return $content;
		}

		$id_map    = [];
		$processor = new \WP_HTML_Tag_Processor( $content );
		while ( $processor->next_tag( 'img' ) ) {
			$src = $processor->get_attribute( 'src' );
			if ( ! is_string( $src ) || self::is_local_url( $src ) ) {
				continue;
			}

			$attachment_id = self::import_image_from_url( $src, $parent_id );
			if ( ! $attachment_id ) {
				continue;
			}

			$processor->set_attribute( 'src', wp_get_attachment_url( $attachment_id ) );
			// srcset/sizes still list the source site's resized copies.
			$processor->remove_attribute( 'srcset' );
			$processor->remove_attribute( 'sizes' );

			$class = $processor->get_attribute( 'class' );
			if ( is_string( $class ) && preg_match( '/\bwp-image-(\d+)\b/', $class, $matches ) ) {
				$id_map[ (int) $matches[1] ] = $attachment_id;
				$processor->set_attribute( 'class', preg_replace( '/\bwp-image-\d+\b/', 'wp-image-' . $attachment_id, $class ) );
			}
		}//end while
		$content = $processor->get_updated_html();

		if ( $id_map ) {
			// Keep `<!-- wp:image {"id":N} -->` in sync so the block editor doesn't flag the block.
			$content = preg_replace_callback(
				'/(<!--\s+wp:image\s+\{[^}]*?"id":)(\d+)/',
				fn ( $m ) => $m[1] . ( $id_map[ (int) $m[2] ] ?? $m[2] ),
				$content
			);
		}

		return $content;
	}

	/**
	 * Relative URLs and URLs on this site's own hosts count as local.
	 *
	 * @param string $url
	 * @return bool
	 */
	private static function is_local_url( $url ) {
		$host = wp_parse_url( $url, PHP_URL_HOST );
		if ( empty( $host ) ) {
			return true;
		}
		$uploads     = wp_get_upload_dir();
		$local_hosts = array_filter( [
			wp_parse_url( home_url(), PHP_URL_HOST ),
			wp_parse_url( site_url(), PHP_URL_HOST ),
			wp_parse_url( $uploads['baseurl'] ?? '', PHP_URL_HOST ),
		] );
		return in_array( strtolower( $host ), array_map( 'strtolower', $local_hosts ), true );
	}

	/**
	 * Export side: URL of an attachment, or '' when there is none.
	 *
	 * @param int $attachment_id
	 * @return string
	 */
	public static function get_attachment_url( $attachment_id ) {
		$attachment_id = absint( $attachment_id );
		if ( ! $attachment_id ) {
			return '';
		}
		$url = wp_get_attachment_url( $attachment_id );
		return $url ? $url : '';
	}

	private static function get_previously_imported( $url ) {
		$ids = get_posts( [
			'post_type'      => 'attachment',
			'post_status'    => 'inherit',
			'posts_per_page' => 1,
			'fields'         => 'ids',
			'no_found_rows'  => true,
			// phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- import-time lookup only
			'meta_query'     => [
				[
					'key'   => self::SOURCE_URL_META,
					'value' => $url,
				],
			],
		] );
		return ! empty( $ids ) ? (int) $ids[0] : 0;
	}
}
