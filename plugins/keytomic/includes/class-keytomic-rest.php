<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Keytomic_Publisher_Rest {
	private Keytomic_Publisher_Settings $settings;

	private const ROUTE_NAMESPACE = 'keytomic/v1';
	private const ROUTE_PATH      = '/drafts';
	private const HERO_IMAGE_SOURCE_URL_META_KEY = 'keytomic_hero_image_source_url';
	private const SCHEMA_JSONLD_META_KEY = 'keytomic_schema_jsonld';
	private const TARGET_POST_NOT_FOUND_ERROR = 'Target post not found';
	private const PAGE_BUILDER_META = array(
		'elementor' => array( '_elementor_edit_mode', 'builder' ),
		'divi'      => array( '_et_pb_use_builder', 'on' ),
		'wpbakery'  => array( '_wpb_vc_js_status', 'true' ),
		'beaver'    => array( '_fl_builder_enabled', '1' ),
	);

	public function __construct( Keytomic_Publisher_Settings $settings ) {
		$this->settings = $settings;
	}

	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	public function register_routes(): void {
		register_rest_route(
			self::ROUTE_NAMESPACE,
			self::ROUTE_PATH,
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( $this, 'handle_request' ),
				'permission_callback' => '__return_true',
				'args'                => array(),
			)
		);
	}

	public function handle_request( WP_REST_Request $request ): WP_REST_Response {
		$api_key = $this->extract_api_key( $request );
		$params  = $request->get_json_params();

		if ( ! $api_key && isset( $params['apiKey'] ) && is_string( $params['apiKey'] ) ) {
			$api_key = sanitize_text_field( $params['apiKey'] );
		}

		if ( ! $api_key || ! $this->settings->verify_api_key( $api_key ) ) {
			error_log( '[Keytomic] Unauthorized request received.' );
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'Invalid API key',
				),
				401
			);
		}

		$mode   = isset( $params['mode'] ) ? sanitize_key( $params['mode'] ) : 'draft';

		if ( 'ping' === $mode ) {
			error_log( '[Keytomic] Ping request succeeded.' );
			return new WP_REST_Response(
				array(
					'success' => true,
					'message' => 'Connection successful',
					'pluginVersion' => KEYTOMIC_PUBLISHER_VERSION,
					'capabilities' => array(
						'schemaMode' => true,
						// Keytomic prints the schema of its posts, and SEO plugins print none there.
						'schemaOwner' => true,
						// Keytomic sets the title, description and social image of its posts, also through an SEO plugin.
						'headTags' => true,
					),
				),
				200
			);
		}

		if ( 'lookup' === $mode ) {
			$slug    = isset( $params['slug'] ) && is_string( $params['slug'] ) ? sanitize_title( $params['slug'] ) : '';
			$post_id = $this->find_post_id_by_slug( $slug, array( 'publish' ) ) ?? $this->find_post_id_by_slug( $slug );
			return new WP_REST_Response(
				array(
					'success'       => true,
					'operation'     => 'lookup',
					'postId'        => $post_id,
					'status'        => null === $post_id ? null : get_post_status( $post_id ),
					'postUrl'       => null === $post_id ? null : get_permalink( $post_id ),
					'modifiedAt'    => null === $post_id ? null : get_post_modified_time( 'c', true, $post_id ),
					'pageBuilder'   => null === $post_id ? null : $this->detect_page_builder( $post_id ),
					'pluginVersion' => KEYTOMIC_PUBLISHER_VERSION,
					'capabilities'  => array(
						'schemaMode'  => true,
						// Keytomic prints the schema of its posts, and SEO plugins print none there.
						'schemaOwner' => true,
						// Keytomic sets the title, description and social image of its posts, also through an SEO plugin.
						'headTags' => true,
					),
				),
				200
			);
		}

		if ( ! isset( $params['content'] ) || ! is_array( $params['content'] ) ) {
			error_log( '[Keytomic] Missing content payload.' );
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'Missing content payload',
				),
				400
			);
		}

		$content = $params['content'];

		if ( 'schema' === $mode ) {
			$post_id = isset( $content['postId'] ) ? absint( $content['postId'] ) : 0;
			if ( $post_id <= 0 || ! get_post( $post_id ) ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => 'Valid postId is required for schema updates',
					),
					400
				);
			}

			if (
				! isset( $content['metadata'] ) ||
				! is_array( $content['metadata'] ) ||
				! array_key_exists( 'schema', $content['metadata'] )
			) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => 'Schema metadata is required',
					),
					400
				);
			}

			$schema_validation = $this->normalize_schema_jsonld( $content['metadata']['schema'] );
			if ( is_wp_error( $schema_validation ) ) {
				error_log( '[Keytomic] Invalid schema payload: ' . $schema_validation->get_error_message() );
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => $schema_validation->get_error_message(),
					),
					400
				);
			}

			if ( is_string( $schema_validation ) && '' !== $schema_validation ) {
				update_post_meta( $post_id, self::SCHEMA_JSONLD_META_KEY, $schema_validation );
			} else {
				delete_post_meta( $post_id, self::SCHEMA_JSONLD_META_KEY );
			}

			return new WP_REST_Response(
				array(
					'success'   => true,
					'postId'    => $post_id,
					'postUrl'   => get_permalink( $post_id ),
					'previewUrl'=> get_preview_post_link( $post_id ),
					'status'    => get_post_status( $post_id ),
					'operation' => 'schema_updated',
					'pluginVersion' => KEYTOMIC_PUBLISHER_VERSION,
					'capabilities' => array(
						'schemaMode' => true,
						// Keytomic prints the schema of its posts, and SEO plugins print none there.
						'schemaOwner' => true,
						// Keytomic sets the title, description and social image of its posts, also through an SEO plugin.
						'headTags' => true,
					),
				),
				200
			);
		}

		$title   = isset( $content['title'] ) ? sanitize_text_field( $content['title'] ) : __( 'Keytomic Draft', 'keytomic' );
		$slug    = isset( $content['slug'] ) ? sanitize_title( $content['slug'] ) : sanitize_title( $title );
		$summary = isset( $content['summary'] ) ? sanitize_textarea_field( $content['summary'] ) : '';
		$meta_description = '';
		$seo_title = '';
		$has_schema_jsonld = false;
		$schema_jsonld = null;
		if ( isset( $content['metadata'] ) && is_array( $content['metadata'] ) ) {
			if ( isset( $content['metadata']['seoDescription'] ) && is_string( $content['metadata']['seoDescription'] ) ) {
				$meta_description = sanitize_text_field( $content['metadata']['seoDescription'] );
			}
			if ( isset( $content['metadata']['seoTitle'] ) && is_string( $content['metadata']['seoTitle'] ) ) {
				$seo_title = sanitize_text_field( $content['metadata']['seoTitle'] );
			}
			if ( array_key_exists( 'schema', $content['metadata'] ) ) {
				$has_schema_jsonld = true;
				$schema_validation = $this->normalize_schema_jsonld( $content['metadata']['schema'] );
				if ( is_wp_error( $schema_validation ) ) {
					error_log( '[Keytomic] Invalid schema payload: ' . $schema_validation->get_error_message() );
					return new WP_REST_Response(
						array(
							'success' => false,
							'error'   => $schema_validation->get_error_message(),
						),
						400
					);
				}

				$schema_jsonld = $schema_validation;
			}
		}
		// An imported post keeps its page as it was when it has no description of its own.
		if ( ! $meta_description && $summary && empty( $content['imported'] ) ) {
			$meta_description = sanitize_text_field( $summary );
		}

		$featured_image_url = '';
		$featured_image_alt = '';
		if ( isset( $content['heroImage'] ) && is_array( $content['heroImage'] ) ) {
			if ( isset( $content['heroImage']['url'] ) && is_string( $content['heroImage']['url'] ) ) {
				$featured_image_url = esc_url_raw( $content['heroImage']['url'] );
			}
			if ( isset( $content['heroImage']['alt'] ) && is_string( $content['heroImage']['alt'] ) ) {
				$featured_image_alt = sanitize_text_field( $content['heroImage']['alt'] );
			}
		}

		$post_content = '';
		if ( ! empty( $content['contentHtml'] ) ) {
			$post_content = $this->sanitize_post_content( $content['contentHtml'] );
		} elseif ( ! empty( $content['contentMarkdown'] ) ) {
			$post_content = wpautop( $this->sanitize_post_content( $content['contentMarkdown'] ) );
		}

		if ( empty( $post_content ) && ! empty( $content['sections'] ) && is_array( $content['sections'] ) ) {
			foreach ( $content['sections'] as $section ) {
				if ( ! is_array( $section ) ) {
					continue;
				}
				$heading = isset( $section['heading'] ) ? sanitize_text_field( $section['heading'] ) : '';
				$body    = isset( $section['body'] ) ? $this->sanitize_post_content( $section['body'] ) : '';
				if ( ! $heading && ! $body ) {
					continue;
				}
				$post_content .= '<h2>' . esc_html( $heading ) . '</h2>';
				$post_content .= wpautop( $body );
			}
		}

		if ( empty( $post_content ) ) {
			$post_content = '';
		}

		$is_targeted = isset( $content['postId'] );
		if ( $is_targeted ) {
			$target_post = get_post( absint( $content['postId'] ) );
			if ( 'publish' !== $mode || ! $target_post || 'post' !== $target_post->post_type ) {
				return new WP_REST_Response(
					array(
						'success' => false,
						'error'   => self::TARGET_POST_NOT_FOUND_ERROR,
					),
					404
				);
			}
			$matched_post_id = $target_post->ID;
		} else {
			$matched_post_id = $this->find_post_id_by_slug( $slug );
		}
		$is_update = null !== $matched_post_id;

		if ( $is_update && '' === $post_content ) {
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => 'Refused to replace a post with an empty body',
				),
				400
			);
		}

		$post_args = array(
			'post_title'   => $title,
			'post_name'    => $slug,
			'post_content' => $post_content,
			'post_excerpt' => $summary,
			'post_status'  => 'publish' === $mode ? 'publish' : 'draft',
			'meta_input'   => array(
				Keytomic_Publisher_Head_Tags::DESCRIPTION_META_KEY => $meta_description,
				Keytomic_Publisher_Head_Tags::SEO_TITLE_META_KEY => $seo_title,
				Keytomic_Publisher_Head_Tags::OWNER_META_KEY => '1',
				'keytomic_metadata' => array(
					'mode'     => $mode,
					'summary'  => $summary,
					'payload'  => $content,
					'postedAt' => gmdate( 'c' ),
				),
			),
		);

		if ( $is_update ) {
			$post_args['ID'] = $matched_post_id;

			// An update changes only what the request carries, so an empty value never clears a live field.
			if ( ! isset( $content['summary'] ) ) {
				unset( $post_args['post_excerpt'] );
			}
			if ( '' === $meta_description ) {
				unset( $post_args['meta_input'][ Keytomic_Publisher_Head_Tags::DESCRIPTION_META_KEY ] );
			}
			if ( '' === $seo_title ) {
				unset( $post_args['meta_input'][ Keytomic_Publisher_Head_Tags::SEO_TITLE_META_KEY ] );
			}
		}

		if ( $is_targeted ) {
			// A targeted update keeps the post's URL and status.
			unset( $post_args['post_name'], $post_args['post_status'] );
		}

		if ( ! empty( $content['imported'] ) ) {
			$post_args['meta_input']['keytomic_imported'] = '1';
		}

		// WordPress unslashes its input, so slash it here or backslashes in the content are lost.
		$post_args = wp_slash( $post_args );

		$post_id = $this->with_unfiltered_html(
			function() use ( $post_args, $is_update ) {
				if ( $is_update ) {
					return wp_update_post( $post_args, true );
				}

				return wp_insert_post( $post_args, true );
			}
		);

		if ( is_wp_error( $post_id ) ) {
			error_log( '[Keytomic] Failed to upsert post: ' . $post_id->get_error_message() );
			return new WP_REST_Response(
				array(
					'success' => false,
					'error'   => $post_id->get_error_message(),
				),
				500
			);
		}

		Keytomic_Publisher_Head_Tags::write_seo_plugin_fields( $post_id, $seo_title, $meta_description );

		if ( $featured_image_url ) {
			$existing_hero_source_url = get_post_meta( $post_id, self::HERO_IMAGE_SOURCE_URL_META_KEY, true );
			// An imported post sends back its own featured image, which the site already has.
			$current_featured_url = get_the_post_thumbnail_url( $post_id, 'full' );

			if ( ( is_string( $existing_hero_source_url ) && $existing_hero_source_url === $featured_image_url ) || ( is_string( $current_featured_url ) && $current_featured_url === $featured_image_url ) ) {
				error_log(
					sprintf(
						'[Keytomic] Hero image sideload skipped for post %d (unchanged source URL).',
						$post_id
					)
				);
			} else {
				require_once ABSPATH . 'wp-admin/includes/media.php';
				require_once ABSPATH . 'wp-admin/includes/file.php';
				require_once ABSPATH . 'wp-admin/includes/image.php';

				$attachment_id = media_sideload_image(
					$featured_image_url,
					$post_id,
					$featured_image_alt,
					'id'
				);

				if ( is_wp_error( $attachment_id ) ) {
					error_log( '[Keytomic] Failed to sideload featured image: ' . $attachment_id->get_error_message() );
				} else {
					set_post_thumbnail( $post_id, $attachment_id );
					update_post_meta( $post_id, self::HERO_IMAGE_SOURCE_URL_META_KEY, $featured_image_url );

					error_log(
						sprintf(
							'[Keytomic] Hero image sideloaded for post %d from %s.',
							$post_id,
							$featured_image_url
						)
					);
				}
			}
		}

		if ( $has_schema_jsonld ) {
			if ( is_string( $schema_jsonld ) && '' !== $schema_jsonld ) {
				update_post_meta( $post_id, self::SCHEMA_JSONLD_META_KEY, $schema_jsonld );
			} else {
				delete_post_meta( $post_id, self::SCHEMA_JSONLD_META_KEY );
			}
		}

		$this->clear_rank_math_sitemap_cache( $post_id );

		error_log(
			sprintf(
				'[Keytomic] Post %d %s via %s mode (slug: %s).',
				$post_id,
				$is_update ? 'updated' : 'created',
				$mode,
				$slug
			)
		);

		$response = array(
			'success'   => true,
			'postId'    => $post_id,
			'postUrl'   => get_permalink( $post_id ),
			'previewUrl'=> get_preview_post_link( $post_id ),
			'status'    => get_post_status( $post_id ),
			'modifiedAt' => get_post_modified_time( 'c', true, $post_id ),
			'operation' => $is_update ? 'updated' : 'created',
			'matchedBy' => $is_targeted ? 'postId' : ( $is_update ? 'slug' : null ),
			'pluginVersion' => KEYTOMIC_PUBLISHER_VERSION,
			'capabilities' => array(
				'schemaMode' => true,
				// Keytomic prints the schema of its posts, and SEO plugins print none there.
				'schemaOwner' => true,
				// Keytomic sets the title, description and social image of its posts, also through an SEO plugin.
				'headTags' => true,
			),
		);

		return new WP_REST_Response( $response, $is_update ? 200 : 201 );
	}

	/**
	 * Clears Rank Math's cached sitemap of a post that Keytomic saved.
	 *
	 * Rank Math clears its sitemap cache only on a save from wp-admin or cron, not
	 * in a REST request like this one, so a new post stays out of the cached
	 * sitemap (rankmath/seo-by-rank-math#358). This clears the post type's sitemap
	 * and the sitemap index. It does nothing without Rank Math, and a failure
	 * never fails the save, which is already done.
	 *
	 * @param int $post_id The post that Keytomic created or updated.
	 */
	private function clear_rank_math_sitemap_cache( int $post_id ): void {
		$watcher = 'RankMath\\Sitemap\\Cache_Watcher';
		if ( ! class_exists( $watcher ) || ! method_exists( $watcher, 'invalidate_post' ) || ! method_exists( $watcher, 'clear_queued' ) ) {
			return;
		}

		try {
			$watcher::invalidate_post( $post_id );
			$watcher::clear_queued();
		} catch ( \Throwable $error ) {
			error_log( '[Keytomic] Rank Math sitemap cache not cleared: ' . $error->getMessage() );
		}
	}

	private function normalize_schema_jsonld( $value ) {
		$schema_jsonld = null;

		if ( is_array( $value ) ) {
			$encoded = wp_json_encode(
				$value,
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			);
			if ( ! is_string( $encoded ) || '' === $encoded ) {
				return new WP_Error( 'keytomic_invalid_schema', 'Schema metadata must be valid JSON.' );
			}
			$schema_jsonld = $encoded;
		} elseif ( is_string( $value ) ) {
			$decoded = json_decode( $value, true );
			if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
				return new WP_Error( 'keytomic_invalid_schema', 'Schema metadata must be valid JSON.' );
			}
			$encoded = wp_json_encode(
				$decoded,
				JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
			);
			if ( ! is_string( $encoded ) || '' === $encoded ) {
				return new WP_Error( 'keytomic_invalid_schema', 'Schema metadata must be valid JSON.' );
			}
			$schema_jsonld = $encoded;
		}

		return $schema_jsonld;
	}

	private function extract_api_key( WP_REST_Request $request ): ?string {
		$header = $request->get_header( 'Authorization' );
		if ( ! $header ) {
			return null;
		}

		if ( str_starts_with( $header, 'Keytomic ' ) ) {
			return trim( substr( $header, 9 ) );
		}

		return null;
	}

	private function sanitize_post_content( string $content ): string {
		$allowed_html = $this->build_allowed_html();
		$sanitized = wp_kses( $content, $allowed_html );

		return $this->strip_non_youtube_iframes( $sanitized );
	}

	private function build_allowed_html(): array {
		$allowed_html = wp_kses_allowed_html( 'post' );
		$allowed_html['iframe'] = array(
			'src'             => true,
			'width'           => true,
			'height'          => true,
			'frameborder'     => true,
			'allow'           => true,
			'allowfullscreen' => true,
			'loading'         => true,
			'title'           => true,
			'referrerpolicy'  => true,
		);
		$allowed_html['video'] = array(
			'src'         => true,
			'controls'    => true,
			'poster'      => true,
			'preload'     => true,
			'autoplay'    => true,
			'muted'       => true,
			'loop'        => true,
			'playsinline' => true,
			'width'       => true,
			'height'      => true,
		);
		$allowed_html['source'] = array(
			'src'  => true,
			'type' => true,
		);

		return $allowed_html;
	}

	private function with_unfiltered_html( callable $callback ) {
		kses_remove_filters();
		try {
			return $callback();
		} finally {
			kses_init_filters();
		}
	}

	private function strip_non_youtube_iframes( string $content ): string {
		return preg_replace_callback(
			'/<iframe\b[^>]*?>.*?<\/iframe>/is',
			function( $match ) {
				if ( preg_match( '/\bsrc\s*=\s*([\'"])(.*?)\1/i', $match[0], $src_match ) ) {
					$src = $src_match[2];
					if ( preg_match( '#^https?://(www\.)?(youtube\.com|youtube-nocookie\.com)/embed/#i', $src ) ) {
						return $match[0];
					}
				}
				return '';
			},
			$content
		);
	}

	/**
	 * Names the page builder that renders a post, because an update of the post
	 * body can leave that page unchanged or remove its layout.
	 */
	private function detect_page_builder( int $post_id ): ?string {
		foreach ( self::PAGE_BUILDER_META as $builder => $meta ) {
			if ( $meta[1] === (string) get_post_meta( $post_id, $meta[0], true ) ) {
				return $builder;
			}
		}

		return null;
	}

	/**
	 * @param string   $slug     Post slug.
	 * @param string[] $statuses Post statuses to search.
	 */
	private function find_post_id_by_slug( string $slug, array $statuses = array( 'draft', 'publish', 'pending', 'future', 'private' ) ): ?int {
		if ( '' === $slug ) {
			return null;
		}

		$query = new WP_Query(
			array(
				'post_type'              => 'post',
				'post_status'            => $statuses,
				'name'                   => $slug,
				'orderby'                => 'modified',
				'order'                  => 'DESC',
				'posts_per_page'         => 2,
				'fields'                 => 'ids',
				'no_found_rows'          => true,
				'ignore_sticky_posts'    => true,
				'update_post_meta_cache' => false,
				'update_post_term_cache' => false,
			)
		);

		if ( empty( $query->posts ) ) {
			return null;
		}

		if ( count( $query->posts ) > 1 ) {
			error_log(
				sprintf(
					'[Keytomic] Multiple posts matched slug "%s"; updating most recently modified.',
					$slug
				)
			);
		}

		$post_id = absint( $query->posts[0] );

		return $post_id > 0 ? $post_id : null;
	}

}
