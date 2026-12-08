<?php
/**
 * Builds and streams export files.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Exporter.
 */
final class SynWP_CT_Exporter {

	const FORMAT         = 'content-transfer-for-elementor';
	const FORMAT_VERSION = 1;

	/**
	 * Earlier values of the `format` key that the importer still accepts.
	 */
	const LEGACY_FORMATS = array( 'content-transfer', 'elementor-page-transfer' );

	/**
	 * Every `format` value the importer accepts.
	 *
	 * @return string[]
	 */
	public static function accepted_formats() {
		return array_merge( array( self::FORMAT ), self::LEGACY_FORMATS );
	}

	/**
	 * Builds the full export payload for a set of posts.
	 *
	 * @param WP_Post[] $posts Posts to export.
	 * @return array
	 */
	public static function build_payload( array $posts ) {
		$pages = array();
		foreach ( $posts as $post ) {
			$pages[] = self::build_page( $post );
		}

		$payload = array(
			'format'         => self::FORMAT,
			'format_version' => self::FORMAT_VERSION,
			'exported_at'    => gmdate( 'c' ),
			'source'         => array(
				'site_url'              => site_url(),
				'home_url'              => home_url(),
				'wp_version'            => get_bloginfo( 'version' ),
				'elementor_version'     => SynWP_CT_Elementor::version(),
				'elementor_pro_version' => SynWP_CT_Elementor::pro_version(),
			),
			'pages'          => $pages,
		);

		/**
		 * Filters the export file contents before they are encoded.
		 *
		 * @param array     $payload Export payload.
		 * @param WP_Post[] $posts   Exported posts.
		 */
		return (array) apply_filters( 'synwp_ct_export_payload', $payload, $posts );
	}

	/**
	 * Export entry for one post. Public service for add-ons; the caller is
	 * responsible for capability checks.
	 *
	 * @param int $post_id Post ID.
	 * @return array The page entry, or an empty array when the post doesn't exist.
	 */
	public static function export_post( $post_id ) {
		$post = get_post( (int) $post_id );

		return $post ? self::build_page( $post ) : array();
	}

	/**
	 * Builds the export entry for one post.
	 *
	 * Reads Elementor data straight from post meta, so it works even while
	 * Elementor is deactivated.
	 *
	 * @param WP_Post $post Post.
	 * @return array
	 */
	public static function build_page( WP_Post $post ) {
		$elementor = self::build_elementor( $post->ID );

		$media = $elementor ? SynWP_CT_Tree::collect_media( array( $elementor['data'], $elementor['page_settings'] ) ) : array();

		// Images embedded in HTML (Text Editor widgets, block content) aren't media objects; add them too.
		$uploads  = wp_get_upload_dir();
		$known    = wp_list_pluck( $media, 'url' );
		$haystack = array( $post->post_content, $elementor ? $elementor['data'] : array() );

		foreach ( SynWP_CT_Tree::collect_image_urls( $haystack, $uploads['baseurl'] ) as $url ) {
			if ( ! in_array( $url, $known, true ) ) {
				$known[] = $url;
				$media[] = array(
					'id'  => (int) attachment_url_to_postid( $url ),
					'url' => $url,
					'alt' => '',
				);
			}
		}

		// Elementor v4 (atomic) elements store images by attachment ID only, so look up their URLs.
		if ( $elementor ) {
			foreach ( SynWP_CT_Tree::collect_attachment_ids( array( $elementor['data'], $elementor['page_settings'] ) ) as $attachment_id ) {
				$url = wp_get_attachment_url( $attachment_id );
				if ( $url && ! in_array( $url, $known, true ) ) {
					$known[] = $url;
					$media[] = array(
						'id'  => $attachment_id,
						'url' => $url,
						'alt' => '',
					);
				}
			}
		}

		foreach ( $media as $index => $item ) {
			// Prefer the Media Library's alt text over the copy cached in the widget.
			$alt = $item['id'] ? get_post_meta( $item['id'], '_wp_attachment_image_alt', true ) : '';
			if ( is_string( $alt ) && '' !== $alt ) {
				$media[ $index ]['alt'] = $alt;
			}
		}

		$entry = array(
			'id'             => (int) $post->ID,
			'post'           => array(
				'post_title'     => $post->post_title,
				'post_name'      => $post->post_name,
				'post_content'   => $post->post_content,
				'post_excerpt'   => $post->post_excerpt,
				'post_status'    => $post->post_status,
				'post_type'      => $post->post_type,
				'menu_order'     => (int) $post->menu_order,
				'comment_status' => $post->comment_status,
				'page_template'  => (string) get_post_meta( $post->ID, '_wp_page_template', true ),
			),
			'meta'           => self::build_meta( $post->ID ),
			'elementor'      => $elementor,
			'featured_image' => self::build_featured_image( $post->ID ),
			'terms'          => self::build_terms( $post ),
			'media'          => $media,
		);

		/**
		 * Filters one export entry. Add-ons put their own data under
		 * `$entry['extensions'][ $their_slug ]`, which the importer passes through.
		 *
		 * @param array   $entry Export entry.
		 * @param WP_Post $post  Exported post.
		 */
		return (array) apply_filters( 'synwp_ct_export_page', $entry, $post );
	}

	/**
	 * Elementor part of an export entry, or null for non-Elementor posts.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private static function build_elementor( $post_id ) {
		$raw       = get_post_meta( $post_id, '_elementor_data', true );
		$edit_mode = (string) get_post_meta( $post_id, '_elementor_edit_mode', true );

		if ( ( '' === $raw || null === $raw ) && '' === $edit_mode ) {
			return null;
		}

		$data = is_array( $raw ) ? $raw : json_decode( (string) $raw, true );
		if ( ! is_array( $data ) ) {
			$data = array();
		}

		$page_settings = get_post_meta( $post_id, '_elementor_page_settings', true );

		return array(
			'data'          => $data,
			'page_settings' => is_array( $page_settings ) ? $page_settings : new stdClass(),
			'edit_mode'     => $edit_mode,
			'template_type' => (string) get_post_meta( $post_id, '_elementor_template_type', true ),
			'version'       => (string) get_post_meta( $post_id, '_elementor_version', true ),
		);
	}

	/**
	 * All exportable meta. Each key maps to a list of values so multi-value
	 * meta survives the round trip.
	 *
	 * @param int $post_id Post ID.
	 * @return array|stdClass
	 */
	private static function build_meta( $post_id ) {
		$meta = array();

		foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
			if ( SynWP_CT_Plugin::is_meta_key_excluded( $key ) ) {
				continue;
			}

			$meta[ $key ] = array_values( get_post_meta( $post_id, $key, false ) );
		}

		// Encode an empty set as `{}` rather than `[]`.
		return $meta ? $meta : new stdClass();
	}

	/**
	 * Featured image info, or null.
	 *
	 * @param int $post_id Post ID.
	 * @return array|null
	 */
	private static function build_featured_image( $post_id ) {
		$thumbnail_id = (int) get_post_thumbnail_id( $post_id );
		$url          = $thumbnail_id ? wp_get_attachment_url( $thumbnail_id ) : false;

		if ( ! $url ) {
			return null;
		}

		return array(
			'id'    => $thumbnail_id,
			'url'   => $url,
			'alt'   => (string) get_post_meta( $thumbnail_id, '_wp_attachment_image_alt', true ),
			'title' => get_the_title( $thumbnail_id ),
		);
	}

	/**
	 * Term slugs per taxonomy.
	 *
	 * @param WP_Post $post Post.
	 * @return array|stdClass
	 */
	private static function build_terms( WP_Post $post ) {
		$terms = array();

		foreach ( get_object_taxonomies( $post->post_type ) as $taxonomy ) {
			$slugs = wp_get_object_terms( $post->ID, $taxonomy, array( 'fields' => 'slugs' ) );

			if ( ! is_wp_error( $slugs ) && $slugs ) {
				$terms[ $taxonomy ] = array_values( $slugs );
			}
		}

		return $terms ? $terms : new stdClass();
	}

	/**
	 * Download filename for a set of posts.
	 *
	 * @param WP_Post[] $posts Posts in the file.
	 * @return string
	 */
	public static function filename( array $posts ) {
		$date = wp_date( 'Y-m-d' );

		if ( 1 === count( $posts ) ) {
			$post = reset( $posts );
			$slug = $post->post_name ? $post->post_name : sanitize_title( $post->post_title );
			if ( '' === $slug ) {
				$slug = $post->post_type . '-' . $post->ID;
			}
		} else {
			$slug = count( $posts ) . '-pages';
		}

		return sanitize_file_name( $slug . '-export-' . $date . '.json' );
	}

	/**
	 * Sends the payload as a JSON download and ends the request.
	 *
	 * @param array  $payload  Export payload.
	 * @param string $filename Download filename.
	 */
	public static function stream( array $payload, $filename ) {
		$json = wp_json_encode( $payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );

		if ( false === $json ) {
			wp_die(
				esc_html__( 'The content could not be encoded as JSON.', 'synapsewp-content-transfer-for-elementor' ),
				esc_html__( 'Export failed', 'synapsewp-content-transfer-for-elementor' ),
				array( 'response' => 500 )
			);
		}

		// Drop anything other code has buffered so the file is clean JSON.
		while ( ob_get_level() > 0 ) {
			ob_end_clean();
		}

		nocache_headers();
		header( 'Content-Type: application/json; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Content-Length: ' . strlen( $json ) );
		header( 'X-Content-Type-Options: nosniff' );

		echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON file download, not HTML.
		exit;
	}
}
