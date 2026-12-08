<?php
/**
 * REST endpoints Flowipy calls to publish articles into this site.
 *
 * @package flowipy-seo
 *
 * This program is free software; you can redistribute it and/or modify
 * it under the terms of the GNU General Public License as published by
 * the Free Software Foundation; either version 2 of the License, or
 * (at your option) any later version.
 *
 * This program is distributed in the hope that it will be useful,
 * but WITHOUT ANY WARRANTY; without even the implied warranty of
 * MERCHANTABILITY or FITNESS FOR A PARTICULAR PURPOSE. See the
 * GNU General Public License for more details.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * REST endpoints Flowipy calls to publish articles into this site.
 */
class Flowipy_Rest {

	const NAMESPACE_V1 = 'flowipy/v1';

	/**
	 * Register routes.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
	}

	/**
	 * Route registration.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/ping',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'ping' ),
				'permission_callback' => array( 'Flowipy_Connection', 'verify_request' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/articles',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'create_article' ),
				'permission_callback' => array( 'Flowipy_Connection', 'verify_request' ),
				'args'                => array(
					'post_id'            => array(
						'type'     => 'integer',
						'required' => false,
					),
					'title'              => array(

						'type'              => 'string',
						'required'          => true,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'content'            => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'wp_kses_post',
					),
					'excerpt'            => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_textarea_field',
					),
					'slug'               => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_title',
					),
					'status'             => array(
						'type'     => 'string',
						'required' => false,
						'enum'     => array( 'draft', 'publish', 'future', 'pending' ),
						'default'  => 'draft',
					),
					'publish_at'         => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'featured_image_url' => array(
						'type'              => 'string',
						'format'            => 'uri',
						'required'          => false,
						'sanitize_callback' => 'sanitize_url',
					),
					'featured_image_alt' => array(
						'type'              => 'string',
						'required'          => false,
						'sanitize_callback' => 'sanitize_text_field',
					),
					'categories'         => array(
						'type'     => 'array',
						'required' => false,
						'items'    => array( 'type' => 'string' ),
					),
					'meta'               => array(
						'type'       => 'object',
						'required'   => false,
						'properties' => array(
							'title'         => array( 'type' => 'string' ),
							'description'   => array( 'type' => 'string' ),
							'focus_keyword' => array( 'type' => 'string' ),
						),
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/categories',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'list_categories' ),
				'permission_callback' => array( 'Flowipy_Connection', 'verify_request' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/articles/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'delete_article' ),
				'permission_callback' => array( 'Flowipy_Connection', 'verify_request' ),
				'args'                => array(
					'id' => array(
						'type'     => 'integer',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * Delete a post that Flowipy created. Used by the connection test.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function delete_article( $request ) {
		$post_id = (int) $request['id'];
		$post    = get_post( $post_id );
		if ( ! $post || 'post' !== $post->post_type ) {
			return new WP_Error( 'flowipy_not_found', __( 'Post not found.', 'flowipy-seo' ), array( 'status' => 404 ) );
		}
		if ( '1' !== get_post_meta( $post_id, '_flowipy_generated', true ) ) {
			return new WP_Error( 'flowipy_forbidden', __( 'This post was not created by Flowipy.', 'flowipy-seo' ), array( 'status' => 403 ) );
		}

		wp_delete_post( $post_id, true );

		return new WP_REST_Response(
			array(
				'ok' => true,
				'id' => $post_id,
			),
			200
		);
	}


	/**
	 * List the site's post categories so Flowipy can offer them when publishing.
	 *
	 * @return WP_REST_Response
	 */
	public static function list_categories() {
		$terms = get_terms(
			array(
				'taxonomy'   => 'category',
				'hide_empty' => false,
				'number'     => 200,
			)
		);

		$out = array();
		if ( ! is_wp_error( $terms ) ) {
			foreach ( $terms as $term ) {
				$out[] = array(
					'id'    => (int) $term->term_id,
					'name'  => $term->name,
					'slug'  => $term->slug,
					'count' => (int) $term->count,
				);
			}
		}

		return new WP_REST_Response( array( 'categories' => $out ), 200 );
	}

	/**
	 * Connection health check.
	 *
	 * @return WP_REST_Response
	 */
	public static function ping() {
		return new WP_REST_Response(
			array(
				'ok'             => true,
				'site_name'      => get_bloginfo( 'name' ),
				'plugin_version' => FLOWIPY_SEO_VERSION,
			),
			200
		);
	}

	/**
	 * Create or update a post sent from Flowipy.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_article( $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) ) {
			return new WP_Error( 'flowipy_bad_request', __( 'Invalid payload.', 'flowipy-seo' ), array( 'status' => 400 ) );
		}

		$title = isset( $body['title'] ) ? sanitize_text_field( $body['title'] ) : '';
		if ( '' === $title ) {
			return new WP_Error( 'flowipy_bad_request', __( 'A title is required.', 'flowipy-seo' ), array( 'status' => 400 ) );
		}

		$allowed_status = array( 'draft', 'publish', 'future', 'pending' );
		$status         = isset( $body['status'] ) ? sanitize_key( $body['status'] ) : 'draft';
		if ( ! in_array( $status, $allowed_status, true ) ) {
			$status = 'draft';
		}

		$postarr = array(
			'post_title'   => $title,
			'post_content' => isset( $body['content'] ) ? wp_kses_post( $body['content'] ) : '',
			'post_excerpt' => isset( $body['excerpt'] ) ? sanitize_textarea_field( $body['excerpt'] ) : '',
			'post_status'  => $status,
			'post_type'    => 'post',
		);

		if ( ! empty( $body['slug'] ) ) {
			$postarr['post_name'] = sanitize_title( $body['slug'] );
		}

		// When Flowipy sends a post_id it wants to refresh an article it created earlier.
		if ( ! empty( $body['post_id'] ) ) {
			$existing_id = (int) $body['post_id'];
			$existing    = get_post( $existing_id );
			if ( $existing && 'post' === $existing->post_type && '1' === get_post_meta( $existing_id, '_flowipy_generated', true ) ) {
				$postarr['ID'] = $existing_id;
			}
		}

		if ( 'future' === $status && ! empty( $body['publish_at'] ) ) {
			$timestamp = strtotime( $body['publish_at'] );
			if ( $timestamp ) {
				$postarr['post_date']     = get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $timestamp ) );
				$postarr['post_date_gmt'] = gmdate( 'Y-m-d H:i:s', $timestamp );
			}
		}

		$post_id = wp_insert_post( $postarr, true );
		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		if ( ! empty( $body['meta'] ) && is_array( $body['meta'] ) ) {
			if ( ! empty( $body['meta']['description'] ) ) {
				$description = sanitize_textarea_field( $body['meta']['description'] );
				update_post_meta( $post_id, '_flowipy_meta_description', $description );
				// Play nicely with the common SEO plugins if they are installed.
				update_post_meta( $post_id, '_yoast_wpseo_metadesc', $description );
				update_post_meta( $post_id, 'rank_math_description', $description );
			}
			if ( ! empty( $body['meta']['title'] ) ) {
				$meta_title = sanitize_text_field( $body['meta']['title'] );
				update_post_meta( $post_id, '_flowipy_meta_title', $meta_title );
				update_post_meta( $post_id, '_yoast_wpseo_title', $meta_title );
				update_post_meta( $post_id, 'rank_math_title', $meta_title );
			}
			if ( ! empty( $body['meta']['focus_keyword'] ) ) {
				$focus_kw = sanitize_text_field( $body['meta']['focus_keyword'] );
				update_post_meta( $post_id, '_yoast_wpseo_focuskw', $focus_kw );
				update_post_meta( $post_id, 'rank_math_focus_keyword', $focus_kw );
			}
		}

		update_post_meta( $post_id, '_flowipy_generated', '1' );

		// Assign categories by name, creating any that do not exist yet.
		if ( ! empty( $body['categories'] ) && is_array( $body['categories'] ) ) {
			$term_ids = array();
			foreach ( array_slice( $body['categories'], 0, 5 ) as $raw_name ) {
				$name = sanitize_text_field( $raw_name );
				if ( '' === $name ) {
					continue;
				}
				$term = get_term_by( 'name', $name, 'category' );
				if ( ! $term ) {
					$created = wp_insert_term( $name, 'category' );
					if ( ! is_wp_error( $created ) ) {
						$term_ids[] = (int) $created['term_id'];
					}
					continue;
				}
				$term_ids[] = (int) $term->term_id;
			}
			if ( $term_ids ) {
				wp_set_post_terms( $post_id, $term_ids, 'category', false );
			}
		}

		$featured_image = 'none';
		if ( ! empty( $body['featured_image_url'] ) ) {
			$attached       = self::attach_featured_image(
				$post_id,
				sanitize_url( $body['featured_image_url'] ),
				isset( $body['featured_image_alt'] ) ? sanitize_text_field( $body['featured_image_alt'] ) : $title
			);
			$featured_image = $attached ? 'attached' : 'failed';
		}

		// Pull in-article images into the media library so posts never hotlink.
		self::localize_inline_images( $post_id );

		Flowipy_Connection::log(
			sprintf(
				/* translators: 1: post title, 2: post status */
				__( 'Received “%1$s” from Flowipy (%2$s).', 'flowipy-seo' ),
				$title,
				$status
			)
		);

		return new WP_REST_Response(
			array(
				'id'             => $post_id,
				'link'           => get_permalink( $post_id ),
				'status'         => get_post_status( $post_id ),
				'edit'           => get_edit_post_link( $post_id, 'raw' ),
				'featured_image' => $featured_image,
			),
			200
		);
	}

	/**
	 * Download an image and set it as the featured image.
	 *
	 * @param int    $post_id Target post.
	 * @param string $url     Image URL.
	 * @param string $alt     Alt text.
	 * @return bool True when the image became the featured image.
	 */
	private static function attach_featured_image( $post_id, $url, $alt ) {
		$attachment_id = self::sideload_image( $post_id, $url, $alt, 'hero' );
		if ( ! $attachment_id ) {
			return false;
		}
		set_post_thumbnail( $post_id, $attachment_id );

		return true;
	}

	/**
	 * Import in-article images into the media library and rewrite their src.
	 *
	 * Articles generated by Flowipy may contain stock photos hosted on Pexels,
	 * Pixabay or Unsplash. Hotlinking them is fragile, so each one is copied
	 * into this site's uploads folder.
	 *
	 * @param int $post_id Target post.
	 * @return void
	 */
	private static function localize_inline_images( $post_id ) {
		$post = get_post( $post_id );
		if ( ! $post || '' === $post->post_content ) {
			return;
		}

		$content = $post->post_content;
		if ( ! preg_match_all( '/<img[^>]+src=["\']([^"\']+)["\'][^>]*>/i', $content, $matches ) ) {
			return;
		}

		$home    = wp_parse_url( home_url(), PHP_URL_HOST );
		$changed = false;
		$seen    = array();

		foreach ( $matches[1] as $index => $src ) {
			if ( isset( $seen[ $src ] ) || count( $seen ) >= 4 ) {
				continue;
			}
			$host = wp_parse_url( $src, PHP_URL_HOST );
			if ( ! $host || $host === $home ) {
				continue;
			}

			$alt = '';
			if ( preg_match( '/alt=["\']([^"\']*)["\']/i', $matches[0][ $index ], $alt_match ) ) {
				$alt = $alt_match[1];
			}

			$attachment_id = self::sideload_image( $post_id, esc_url_raw( $src ), $alt, 'image-' . ( $index + 1 ) );
			if ( ! $attachment_id ) {
				continue;
			}
			$new_src = wp_get_attachment_url( $attachment_id );
			if ( ! $new_src ) {
				continue;
			}
			$seen[ $src ] = true;
			$content      = str_replace( $src, $new_src, $content );
			$changed      = true;
		}

		if ( $changed ) {
			wp_update_post(
				array(
					'ID'           => $post_id,
					'post_content' => $content,
				)
			);
		}
	}

	/**
	 * Download an image into the media library.
	 *
	 * Unlike media_sideload_image() this does not require the URL to end with a
	 * file extension, so CDN links such as Unsplash's work as well.
	 *
	 * @param int    $post_id Parent post.
	 * @param string $url     Image URL.
	 * @param string $alt     Alt text.
	 * @param string $suffix  Filename suffix.
	 * @return int Attachment ID, or 0 on failure.
	 */
	private static function sideload_image( $post_id, $url, $alt, $suffix = 'image' ) {
		if ( '' === $url ) {
			return 0;
		}

		$scheme = wp_parse_url( $url, PHP_URL_SCHEME );
		if ( ! in_array( $scheme, array( 'http', 'https' ), true ) ) {
			return 0;
		}

		// Only core functions from wp-includes are used for the download and upload
		// (wp_safe_remote_get, wp_upload_bits, wp_check_filetype, wp_insert_attachment).
		// wp_safe_remote_get() refuses local/private hosts and unsafe redirects.
		$response = wp_safe_remote_get(
			$url,
			array(
				'timeout' => 30,
				'headers' => array( 'Accept' => 'image/*' ),
			)
		);
		if ( is_wp_error( $response ) || 200 !== (int) wp_remote_retrieve_response_code( $response ) ) {
			return 0;
		}

		$body = wp_remote_retrieve_body( $response );
		if ( '' === $body ) {
			return 0;
		}
		// Reject anything larger than 12 MB.
		if ( strlen( $body ) > 12 * MB_IN_BYTES ) {
			return 0;
		}

		$content_type = strtolower( (string) wp_remote_retrieve_header( $response, 'content-type' ) );
		$map          = array(
			'image/jpeg' => 'jpg',
			'image/jpg'  => 'jpg',
			'image/png'  => 'png',
			'image/webp' => 'webp',
			'image/gif'  => 'gif',
		);
		$extension    = '';
		foreach ( $map as $mime => $ext ) {
			if ( false !== strpos( $content_type, $mime ) ) {
				$extension = $ext;
				break;
			}
		}
		if ( '' === $extension ) {
			return 0;
		}

		$slug     = sanitize_title( get_the_title( $post_id ) );
		$slug     = '' !== $slug ? substr( $slug, 0, 60 ) : 'flowipy-article';
		$filename = $slug . '-' . sanitize_file_name( $suffix ) . '.' . $extension;

		$upload = wp_upload_bits( $filename, null, $body );
		if ( ! empty( $upload['error'] ) || empty( $upload['file'] ) ) {
			return 0;
		}

		$filetype      = wp_check_filetype( $upload['file'], null );
		$attachment_id = wp_insert_attachment(
			array(
				'post_mime_type' => $filetype['type'] ? $filetype['type'] : 'image/' . $extension,
				'post_title'     => $alt ? $alt : $slug,
				'post_content'   => '',
				'post_status'    => 'inherit',
			),
			$upload['file'],
			$post_id
		);
		if ( is_wp_error( $attachment_id ) || ! $attachment_id ) {
			return 0;
		}

		// wp_generate_attachment_metadata() is the only admin-only function used here.
		// It lives in wp-admin/includes/image.php, which is not loaded on REST requests.
		if ( ! function_exists( 'wp_generate_attachment_metadata' ) ) {
			require_once ABSPATH . 'wp-admin/includes/image.php';
		}
		$metadata = wp_generate_attachment_metadata( $attachment_id, $upload['file'] );
		if ( ! empty( $metadata ) ) {
			wp_update_attachment_metadata( $attachment_id, $metadata );
		}

		update_post_meta( $attachment_id, '_wp_attachment_image_alt', $alt );

		return (int) $attachment_id;
	}
}
