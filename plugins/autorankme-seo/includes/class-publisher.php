<?php
/**
 * Publisher — accepts a post payload from AutoRankMe and creates/updates
 * the WP post in the format the active page builder expects.
 *
 * Routes through serializers in includes/serializers/.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Publisher {

	/**
	 * Create or update a post.
	 *
	 * @param array $payload {
	 *     @type string  title
	 *     @type string  content_html         Raw article HTML
	 *     @type string  featured_image_url   Optional URL — will be sideloaded
	 *     @type string  status               draft|publish|pending
	 *     @type string  meta_description     Optional Yoast/RankMath meta desc
	 *     @type string  focus_keyword        Optional Yoast focus keyword
	 *     @type string  seo_title            Optional Yoast/RankMath title tag
	 *     @type string  category             Optional — single category name (resolve or create)
	 *     @type array   tags                 Optional — list of tag names (resolve or create)
	 *     @type int     existing_post_id     Optional — update instead of insert
	 * }
	 * @return array { post_id, edit_url, preview_url, public_url, featured_media }
	 *               or WP_Error
	 */
	public static function create_or_update( array $payload ) {
		$title = isset( $payload['title'] ) ? sanitize_text_field( $payload['title'] ) : '';
		$html  = isset( $payload['content_html'] ) ? wp_kses_post( $payload['content_html'] ) : '';
		$status = isset( $payload['status'] ) ? sanitize_key( $payload['status'] ) : 'draft';
		$meta_desc = isset( $payload['meta_description'] ) ? sanitize_text_field( $payload['meta_description'] ) : '';
		$focus_kw = isset( $payload['focus_keyword'] ) ? sanitize_text_field( $payload['focus_keyword'] ) : '';
		$seo_title = isset( $payload['seo_title'] ) ? sanitize_text_field( $payload['seo_title'] ) : '';
		$existing_id = isset( $payload['existing_post_id'] ) ? absint( $payload['existing_post_id'] ) : 0;
		$featured_url = isset( $payload['featured_image_url'] ) ? esc_url_raw( $payload['featured_image_url'] ) : '';
		$category_name = isset( $payload['category'] ) ? sanitize_text_field( $payload['category'] ) : '';
		$tag_names = isset( $payload['tags'] ) && is_array( $payload['tags'] ) ? $payload['tags'] : array();

		if ( empty( $title ) || empty( $html ) ) {
			return new WP_Error( 'autorankme_missing_fields', 'title and content_html are required' );
		}

		// Detect builder + serialize
		$builder = Autorankme_Page_Builder_Detector::detect();
		$serialized = self::serialize_for_builder( $html, $builder, $title );

		// Build base postarr. post_author is critical: ARM's REST routes
		// authenticate via a shared bearer token (not a WP user session),
		// so wp_get_current_user() returns 0 inside the request and posts
		// would otherwise be created with empty author. Resolve a sensible
		// default so the WP admin column shows a real user.
		$postarr = array(
			'post_title'   => $title,
			'post_content' => $serialized,
			'post_status'  => $status,
			'post_type'    => 'post',
			'post_author'  => self::resolve_post_author(),
		);

		// Slug — generate clean slug only on insert (don't override existing)
		if ( ! $existing_id ) {
			$slug = sanitize_title( $title );
			if ( ! empty( $slug ) ) {
				$postarr['post_name'] = $slug;
			}
		} else {
			$postarr['ID'] = $existing_id;
		}

		// Insert or update
		$post_id = $existing_id
			? wp_update_post( $postarr, true )
			: wp_insert_post( $postarr, true );

		if ( is_wp_error( $post_id ) ) {
			return $post_id;
		}

		// Taxonomy: assign the category ARM picked, plus tags. We resolve
		// or create by name on the WP side so ARM doesn't need term IDs
		// (which are site-specific). Failures are logged and swallowed —
		// post still ships.
		if ( $category_name !== '' ) {
			$cat_id = self::resolve_or_create_term( $category_name, 'category' );
			if ( $cat_id > 0 ) {
				wp_set_post_categories( $post_id, array( $cat_id ), false );
			}
		}
		if ( ! empty( $tag_names ) ) {
			$clean_tags = array();
			foreach ( $tag_names as $t ) {
				if ( is_string( $t ) && $t !== '' ) {
					$clean_tags[] = sanitize_text_field( $t );
				}
			}
			if ( ! empty( $clean_tags ) ) {
				// wp_set_post_tags creates tags by name automatically.
				wp_set_post_tags( $post_id, $clean_tags, false );
			}
		}

		// Set page-builder-specific post meta so the editor renders properly
		self::apply_builder_meta( $post_id, $builder );

		// Elementor: write the parsed widget JSON to _elementor_data
		if ( $builder === 'elementor' && class_exists( 'Autorankme_Serializer_Elementor' ) ) {
			$pending = Autorankme_Serializer_Elementor::pop_pending_data();
			if ( ! empty( $pending ) ) {
				update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $pending ) ) );
			}
		}

		// Featured image — sideload then attach (skip on update if already set)
		$featured_media_id = 0;
		if ( ! empty( $featured_url ) && ! has_post_thumbnail( $post_id ) ) {
			$featured_media_id = self::sideload_featured_image( $post_id, $featured_url, $title );
		}

		// SEO meta — Yoast / RankMath / SEOPress
		self::set_seo_meta( $post_id, $meta_desc, $focus_kw, $seo_title );

		// Build response
		$post = get_post( $post_id );
		return array(
			'post_id'        => $post_id,
			'public_url'     => get_permalink( $post_id ),
			'preview_url'    => add_query_arg(
				array( 'preview' => 'true', 'p' => $post_id ),
				home_url( '/' )
			),
			'edit_url'       => admin_url( "post.php?post={$post_id}&action=edit" ),
			'status'         => $post->post_status,
			'featured_media' => $featured_media_id,
			'page_builder'   => $builder,
		);
	}

	/**
	 * Route HTML through the right serializer.
	 */
	public static function serialize_for_builder( string $html, string $builder, string $title ): string {
		// Strip leading <h1> since WP title provides it
		$html = preg_replace( '#^\s*<h1[^>]*>.*?</h1>\s*#is', '', $html, 1 );

		switch ( $builder ) {
			case 'wpbakery':
				require_once AUTORANKME_PLUGIN_DIR . 'includes/serializers/class-wpbakery.php';
				return Autorankme_Serializer_WPBakery::serialize( $html );

			case 'elementor':
				require_once AUTORANKME_PLUGIN_DIR . 'includes/serializers/class-elementor.php';
				return Autorankme_Serializer_Elementor::serialize( $html );

			case 'divi':
				require_once AUTORANKME_PLUGIN_DIR . 'includes/serializers/class-divi.php';
				return Autorankme_Serializer_Divi::serialize( $html );

			case 'classic':
				require_once AUTORANKME_PLUGIN_DIR . 'includes/serializers/class-classic.php';
				return Autorankme_Serializer_Classic::serialize( $html );

			case 'gutenberg':
			default:
				require_once AUTORANKME_PLUGIN_DIR . 'includes/serializers/class-gutenberg.php';
				return Autorankme_Serializer_Gutenberg::serialize( $html );
		}
	}

	/**
	 * Apply builder-specific post meta so the editor recognises the format.
	 */
	private static function apply_builder_meta( int $post_id, string $builder ) {
		switch ( $builder ) {
			case 'wpbakery':
				update_post_meta( $post_id, '_wpb_vc_js_status', 'true' );
				break;
			case 'elementor':
				update_post_meta( $post_id, '_elementor_edit_mode', 'builder' );
				update_post_meta( $post_id, '_elementor_template_type', 'wp-post' );
				update_post_meta( $post_id, '_elementor_version', defined( 'ELEMENTOR_VERSION' ) ? ELEMENTOR_VERSION : '3.0.0' );
				break;
			case 'divi':
				update_post_meta( $post_id, '_et_pb_use_builder', 'on' );
				update_post_meta( $post_id, '_et_pb_built_for_post_type', 'post' );
				break;
		}
	}

	/**
	 * Download an image from a URL into the media library and set as featured.
	 */
	private static function sideload_featured_image( int $post_id, string $url, string $alt ): int {
		require_once ABSPATH . 'wp-admin/includes/file.php';
		require_once ABSPATH . 'wp-admin/includes/media.php';
		require_once ABSPATH . 'wp-admin/includes/image.php';

		$tmp = download_url( $url, 60 );
		if ( is_wp_error( $tmp ) ) {
			return 0;
		}

		$file_array = array(
			'name'     => sanitize_file_name( basename( parse_url( $url, PHP_URL_PATH ) ) ?: 'featured.jpg' ),
			'tmp_name' => $tmp,
		);

		// If filename has no extension, default to jpg
		if ( ! preg_match( '/\.(jpe?g|png|gif|webp)$/i', $file_array['name'] ) ) {
			$file_array['name'] .= '.jpg';
		}

		$media_id = media_handle_sideload( $file_array, $post_id, $alt );

		if ( file_exists( $tmp ) ) {
			@unlink( $tmp );
		}
		if ( is_wp_error( $media_id ) ) {
			return 0;
		}

		set_post_thumbnail( $post_id, $media_id );
		update_post_meta( $media_id, '_wp_attachment_image_alt', $alt );
		return (int) $media_id;
	}

	/**
	 * Detect the active SEO plugin and set meta description, focus keyword,
	 * and SEO title across Yoast / RankMath / SEOPress.
	 */
	private static function set_seo_meta( int $post_id, string $desc, string $focus_kw, string $seo_title ) {
		// Yoast SEO
		if ( defined( 'WPSEO_VERSION' ) ) {
			if ( $desc !== '' ) {
				update_post_meta( $post_id, '_yoast_wpseo_metadesc', $desc );
			}
			if ( $focus_kw !== '' ) {
				update_post_meta( $post_id, '_yoast_wpseo_focuskw', $focus_kw );
			}
			if ( $seo_title !== '' ) {
				update_post_meta( $post_id, '_yoast_wpseo_title', $seo_title );
			}
		}
		// RankMath
		if ( class_exists( 'RankMath' ) || defined( 'RANK_MATH_VERSION' ) ) {
			if ( $desc !== '' ) {
				update_post_meta( $post_id, 'rank_math_description', $desc );
			}
			if ( $focus_kw !== '' ) {
				update_post_meta( $post_id, 'rank_math_focus_keyword', $focus_kw );
			}
			if ( $seo_title !== '' ) {
				update_post_meta( $post_id, 'rank_math_title', $seo_title );
			}
		}
		// SEOPress
		if ( defined( 'SEOPRESS_VERSION' ) ) {
			if ( $desc !== '' ) {
				update_post_meta( $post_id, '_seopress_titles_desc', $desc );
			}
			if ( $focus_kw !== '' ) {
				update_post_meta( $post_id, '_seopress_analysis_target_kw', $focus_kw );
			}
			if ( $seo_title !== '' ) {
				update_post_meta( $post_id, '_seopress_titles_title', $seo_title );
			}
		}
	}

	/**
	 * Resolve a sensible WP user_id to set as post_author for plugin-
	 * created posts. Cached in an option after first resolution so we
	 * don't probe the user table on every publish.
	 *
	 * Resolution order:
	 *   1. Cached value from the autorankme_publish_author option
	 *   2. The user who saved the token via the settings page (set on connect)
	 *   3. First administrator
	 *   4. First editor
	 *   5. First user that can publish_posts
	 *   6. User ID 1 (the WP default super-admin) as the last resort
	 *
	 * Always returns a valid existing user id; never 0.
	 */
	public static function resolve_post_author(): int {
		$cached = (int) get_option( 'autorankme_publish_author', 0 );
		if ( $cached > 0 && get_user_by( 'id', $cached ) ) {
			return $cached;
		}

		$installer = (int) get_option( 'autorankme_installer_user_id', 0 );
		if ( $installer > 0 && get_user_by( 'id', $installer ) ) {
			update_option( 'autorankme_publish_author', $installer, false );
			return $installer;
		}

		foreach ( array( 'administrator', 'editor' ) as $role ) {
			$users = get_users( array(
				'role'    => $role,
				'number'  => 1,
				'fields'  => array( 'ID' ),
				'orderby' => 'ID',
				'order'   => 'ASC',
			) );
			if ( ! empty( $users ) ) {
				$uid = (int) $users[0]->ID;
				update_option( 'autorankme_publish_author', $uid, false );
				return $uid;
			}
		}

		// Anyone who can publish — broader catch.
		$any = get_users( array(
			'capability' => 'publish_posts',
			'number'     => 1,
			'fields'     => array( 'ID' ),
		) );
		if ( ! empty( $any ) ) {
			$uid = (int) $any[0]->ID;
			update_option( 'autorankme_publish_author', $uid, false );
			return $uid;
		}

		return 1; // last-resort default
	}

	/**
	 * Resolve a term by name (case-insensitive), or create it if missing.
	 * Returns the term_id, or 0 on failure. Used for ARM-driven category
	 * assignment so a brand-new "Recipes" or "News" section gets created
	 * automatically on the first publish that needs it.
	 */
	private static function resolve_or_create_term( string $name, string $taxonomy ): int {
		$name = trim( $name );
		if ( $name === '' ) {
			return 0;
		}
		$existing = get_term_by( 'name', $name, $taxonomy );
		if ( $existing && ! is_wp_error( $existing ) ) {
			return (int) $existing->term_id;
		}
		// Slug fallback — the API often passes slugified names like "the-workshop".
		$slug_existing = get_term_by( 'slug', sanitize_title( $name ), $taxonomy );
		if ( $slug_existing && ! is_wp_error( $slug_existing ) ) {
			return (int) $slug_existing->term_id;
		}
		$created = wp_insert_term( $name, $taxonomy );
		if ( is_wp_error( $created ) ) {
			// term_exists race — fetch the ID off the error data.
			$err_data = $created->get_error_data();
			if ( is_array( $err_data ) && isset( $err_data['term_id'] ) ) {
				return (int) $err_data['term_id'];
			}
			return 0;
		}
		return isset( $created['term_id'] ) ? (int) $created['term_id'] : 0;
	}
}
