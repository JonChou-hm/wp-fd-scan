<?php
/**
 * Validates export files and imports their pages.
 *
 * @package Content_Transfer_For_Elementor
 */

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
final class SynWP_CT_Importer {

	const MODE_CREATE    = 'create';
	const MODE_OVERWRITE = 'overwrite';

	const STATUS_DRAFT  = 'draft';
	const STATUS_SOURCE = 'source';

	/**
	 * Import options.
	 *
	 * @var array{mode:string, target_id:int, status:string, import_media:bool, replace_urls:bool}
	 */
	private $options;

	/**
	 * Media resolver shared by all pages in the file.
	 *
	 * @var SynWP_CT_Media
	 */
	private $media;

	/**
	 * Source URL replacer, or null.
	 *
	 * @var array|null
	 */
	private $url_replacer;

	/**
	 * Whether the file was exported from this site.
	 *
	 * @var bool
	 */
	private $same_site = false;

	/**
	 * Source block that URL replacement was last set up for.
	 *
	 * @var array|null
	 */
	private $prepared_source = null;

	/**
	 * Constructor.
	 *
	 * @param array $options See $options property.
	 */
	public function __construct( array $options ) {
		$this->options = self::parse_options( $options );
		$this->media   = new SynWP_CT_Media( $this->options['import_media'] );
	}

	/**
	 * Fills in default import options.
	 *
	 * @param array $options Options.
	 * @return array
	 */
	private static function parse_options( array $options ) {
		return wp_parse_args(
			$options,
			array(
				'mode'         => self::MODE_CREATE,
				'target_id'    => 0,
				'status'       => self::STATUS_DRAFT,
				'import_media' => true,
				'replace_urls' => true,
			)
		);
	}

	/**
	 * Decodes and validates an export file.
	 *
	 * Uses JSON only: nothing in the file is ever unserialized or executed.
	 *
	 * @param string $raw File contents.
	 * @return array|WP_Error Normalised payload.
	 */
	public static function parse( $raw ) {
		if ( ! is_string( $raw ) || '' === trim( $raw ) ) {
			return new WP_Error( 'synwp_ct_empty', __( 'The file is empty.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		// Strip a UTF-8 byte order mark if an editor added one.
		if ( 0 === strpos( $raw, "\xEF\xBB\xBF" ) ) {
			$raw = substr( $raw, 3 );
		}

		$payload = json_decode( $raw, true, 512, JSON_BIGINT_AS_STRING );

		if ( JSON_ERROR_NONE !== json_last_error() ) {
			/* translators: %s: JSON parser error message. */
			return new WP_Error( 'synwp_ct_bad_json', sprintf( __( 'The file is not valid JSON (%s).', 'synapsewp-content-transfer-for-elementor' ), json_last_error_msg() ) );
		}

		if ( ! is_array( $payload ) || ! isset( $payload['format'] ) || ! in_array( $payload['format'], SynWP_CT_Exporter::accepted_formats(), true ) ) {
			return new WP_Error( 'synwp_ct_bad_format', __( 'This is not a SynapseWP Content Transfer for Elementor file (the "format" key is missing or wrong).', 'synapsewp-content-transfer-for-elementor' ) );
		}

		$version = isset( $payload['format_version'] ) ? $payload['format_version'] : null;
		if ( ! is_int( $version ) || $version < 1 ) {
			return new WP_Error( 'synwp_ct_bad_version', __( 'The file has a missing or invalid "format_version".', 'synapsewp-content-transfer-for-elementor' ) );
		}

		if ( $version > SynWP_CT_Exporter::FORMAT_VERSION ) {
			/* translators: 1: file format version, 2: highest supported format version. */
			return new WP_Error( 'synwp_ct_newer_version', sprintf( __( 'The file uses format version %1$d, but this plugin only understands up to version %2$d. Update the plugin on this site.', 'synapsewp-content-transfer-for-elementor' ), $version, SynWP_CT_Exporter::FORMAT_VERSION ) );
		}

		if ( empty( $payload['pages'] ) || ! is_array( $payload['pages'] ) || ! SynWP_CT_Tree::is_list( $payload['pages'] ) ) {
			return new WP_Error( 'synwp_ct_no_pages', __( 'The file does not contain any pages or posts.', 'synapsewp-content-transfer-for-elementor' ) );
		}

		$pages = array();
		foreach ( $payload['pages'] as $index => $page ) {
			$normalised = self::normalise_page( $page );
			if ( null === $normalised ) {
				/* translators: %d: position of the item in the file, starting at 1. */
				return new WP_Error( 'synwp_ct_bad_page', sprintf( __( 'Item %d in the file is malformed.', 'synapsewp-content-transfer-for-elementor' ), $index + 1 ) );
			}
			$pages[] = $normalised;
		}

		$source = isset( $payload['source'] ) && is_array( $payload['source'] ) ? $payload['source'] : array();

		return array(
			'format_version' => $version,
			'source'         => array(
				'site_url'              => self::url_or_empty( $source, 'site_url' ),
				'home_url'              => self::url_or_empty( $source, 'home_url' ),
				'elementor_version'     => self::string_or_empty( $source, 'elementor_version' ),
				'elementor_pro_version' => self::string_or_empty( $source, 'elementor_pro_version' ),
			),
			'pages'          => $pages,
			// File-level add-on data, passed through untouched.
			'extensions'     => isset( $payload['extensions'] ) && is_array( $payload['extensions'] ) ? $payload['extensions'] : array(),
		);
	}

	/**
	 * Coerces one page entry into a predictable shape, or null if unusable.
	 *
	 * @param mixed $page Raw page entry.
	 * @return array|null
	 */
	private static function normalise_page( $page ) {
		if ( ! is_array( $page ) || ! isset( $page['post'] ) || ! is_array( $page['post'] ) ) {
			return null;
		}

		$post = array();
		foreach ( array( 'post_title', 'post_name', 'post_content', 'post_excerpt', 'post_status', 'post_type', 'comment_status', 'page_template' ) as $field ) {
			$post[ $field ] = self::string_or_empty( $page['post'], $field );
		}
		$post['menu_order'] = isset( $page['post']['menu_order'] ) && is_numeric( $page['post']['menu_order'] ) ? (int) $page['post']['menu_order'] : 0;

		$elementor = null;
		if ( isset( $page['elementor'] ) && is_array( $page['elementor'] ) ) {
			$data = isset( $page['elementor']['data'] ) && is_array( $page['elementor']['data'] ) ? $page['elementor']['data'] : array();

			if ( ! SynWP_CT_Tree::is_list( $data ) ) {
				return null;
			}

			$version = self::string_or_empty( $page['elementor'], 'version' );

			$elementor = array(
				'data'          => $data,
				'page_settings' => isset( $page['elementor']['page_settings'] ) && is_array( $page['elementor']['page_settings'] ) ? $page['elementor']['page_settings'] : array(),
				'edit_mode'     => 'builder' === self::string_or_empty( $page['elementor'], 'edit_mode' ) ? 'builder' : '',
				'template_type' => sanitize_key( self::string_or_empty( $page['elementor'], 'template_type' ) ),
				'version'       => preg_match( '/^[0-9A-Za-z.\-]{1,32}$/', $version ) ? $version : '',
			);
		}

		$featured = null;
		if ( isset( $page['featured_image'] ) && is_array( $page['featured_image'] ) && '' !== self::url_or_empty( $page['featured_image'], 'url' ) ) {
			$featured = array(
				'url'   => self::url_or_empty( $page['featured_image'], 'url' ),
				'alt'   => self::string_or_empty( $page['featured_image'], 'alt' ),
				'title' => self::string_or_empty( $page['featured_image'], 'title' ),
			);
		}

		$terms = array();
		if ( isset( $page['terms'] ) && is_array( $page['terms'] ) ) {
			foreach ( $page['terms'] as $taxonomy => $slugs ) {
				if ( is_string( $taxonomy ) && is_array( $slugs ) ) {
					$terms[ $taxonomy ] = array_values( array_filter( $slugs, 'is_string' ) );
				}
			}
		}

		$media = array();
		if ( isset( $page['media'] ) && is_array( $page['media'] ) ) {
			foreach ( $page['media'] as $item ) {
				if ( is_array( $item ) && '' !== self::url_or_empty( $item, 'url' ) ) {
					$media[] = array(
						'id'  => isset( $item['id'] ) && is_numeric( $item['id'] ) ? max( 0, (int) $item['id'] ) : 0,
						'url' => self::url_or_empty( $item, 'url' ),
						'alt' => self::string_or_empty( $item, 'alt' ),
					);
				}
			}
		}

		return array(
			'id'             => isset( $page['id'] ) && is_numeric( $page['id'] ) ? max( 0, (int) $page['id'] ) : 0,
			'post'           => $post,
			'meta'           => isset( $page['meta'] ) && is_array( $page['meta'] ) ? $page['meta'] : array(),
			'elementor'      => $elementor,
			'featured_image' => $featured,
			'terms'          => $terms,
			'media'          => $media,
			// Add-on data, passed through untouched. Free never reads it.
			'extensions'     => isset( $page['extensions'] ) && is_array( $page['extensions'] ) ? $page['extensions'] : array(),
		);
	}

	/**
	 * Imports every page in a parsed payload.
	 *
	 * @param array $payload From parse().
	 * @return array{file_warnings:string[], pages:array}
	 */
	public function run( array $payload ) {
		$source = $payload['source'];

		$has_elementor = false;
		foreach ( $payload['pages'] as $page ) {
			$has_elementor = $has_elementor || ( $page['elementor'] && 'builder' === $page['elementor']['edit_mode'] );
		}

		if ( function_exists( 'set_time_limit' ) ) {
			@set_time_limit( 300 ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- May be disabled by the host.
		}
		wp_raise_memory_limit( 'admin' );

		$context = array(
			'source'   => $source,
			'importer' => $this,
		);

		$results = array();
		foreach ( $payload['pages'] as $page ) {
			$results[] = self::import_page( $page, $this->options, $context );
		}

		if ( $has_elementor ) {
			SynWP_CT_Elementor::clear_cache();
		}

		return array(
			'file_warnings' => SynWP_CT_Warnings::for_file( $source, $has_elementor ),
			'pages'         => $results,
		);
	}

	/**
	 * Imports one normalised page. Public service for add-ons that run their
	 * own multi-page imports.
	 *
	 * The first call creates the importer and stores it in `$context`, so
	 * later calls with the same `$context` share its media cache and URL
	 * replacement. `$options` apply to this call only, so each page can have
	 * its own mode, target and status; `import_media` is fixed by the first
	 * call. Callers should clear Elementor's CSS cache
	 * (SynWP_CT_Elementor::clear_cache()) once the whole import is done.
	 *
	 * @param array $page    One page, normalised by parse().
	 * @param array $options Import options; see the constructor.
	 * @param array $context Shared import state, updated in place:
	 *                       - `source`: the file's normalised `source` block (set it before the first call).
	 *                       - `id_map`: old post ID => new post ID, for add-ons to fill and read.
	 *                       - `media_map`: source image URL => new attachment ID.
	 *                       - `importer`: internal; leave it alone. It is not
	 *                         serializable, so drop it before storing `$context`.
	 * @return array Result row: new_id (0 on failure), warnings, errors, plus
	 *               post_id (same as new_id), title and error (first error or null).
	 */
	public static function import_page( array $page, array $options, array &$context ) {
		$context = wp_parse_args(
			$context,
			array(
				'source'    => array(),
				'id_map'    => array(),
				'media_map' => array(),
				'importer'  => null,
			)
		);

		if ( ! $context['importer'] instanceof self ) {
			$context['importer'] = new self( $options );
		}

		$importer          = $context['importer'];
		$importer->options = self::parse_options( array_merge( $options, array( 'import_media' => $importer->options['import_media'] ) ) );
		$importer->prepare_source( $context['source'] );

		/**
		 * Filters a page before it is imported.
		 *
		 * @param array $page    Normalised page.
		 * @param array $options Import options.
		 * @param array $context Shared import state.
		 */
		$page = (array) apply_filters( 'synwp_ct_import_page_data', $page, $importer->options, $context );

		/**
		 * Fires before a page is imported.
		 *
		 * @param array $page    Normalised page.
		 * @param array $options Import options.
		 * @param array $context Shared import state.
		 */
		do_action( 'synwp_ct_before_import_page', $page, $importer->options, $context );

		try {
			$result = $importer->import_single( $page, $context );
		} catch ( \Throwable $e ) {
			$result = array(
				'post_id'  => 0,
				'title'    => isset( $page['post']['post_title'] ) ? (string) $page['post']['post_title'] : '',
				'error'    => $e->getMessage(),
				'warnings' => array(),
			);
		}

		$result['new_id'] = (int) $result['post_id'];
		$result['errors'] = null === $result['error'] ? array() : array( (string) $result['error'] );

		if ( $result['new_id'] && ! empty( $page['id'] ) ) {
			$context['id_map'][ (int) $page['id'] ] = $result['new_id'];
		}

		/**
		 * Fires after a page is imported, or failed to import.
		 *
		 * @param int   $new_id  New post ID, 0 on failure.
		 * @param array $page    Normalised page.
		 * @param array $result  Result row: new_id, warnings, errors, post_id, title, error.
		 * @param array $context Shared import state; `options` holds this call's import options.
		 */
		do_action( 'synwp_ct_after_import_page', $result['new_id'], $page, $result, array_merge( $context, array( 'options' => $importer->options ) ) );

		return $result;
	}

	/**
	 * Sets up URL replacement and same-site detection for a file's source.
	 * Runs once per source.
	 *
	 * @param array $source Normalised `source` block.
	 */
	private function prepare_source( array $source ) {
		$source = wp_parse_args(
			$source,
			array(
				'site_url' => '',
				'home_url' => '',
			)
		);

		$source['replace_urls'] = (bool) $this->options['replace_urls'];

		if ( $this->prepared_source === $source ) {
			return;
		}

		$this->prepared_source = $source;
		$this->media->set_allowed_hosts( array( $source['site_url'], $source['home_url'] ) );
		$this->same_site    = self::same_url( $source['home_url'], home_url() );
		$this->url_replacer = null;

		if ( $this->options['replace_urls'] ) {
			$map = array();
			if ( '' !== $source['site_url'] ) {
				$map[ $source['site_url'] ] = site_url();
			}
			if ( '' !== $source['home_url'] ) {
				$map[ $source['home_url'] ] = home_url();
			}
			$this->url_replacer = SynWP_CT_Tree::build_url_replacer( $map );
		}
	}

	/**
	 * Imports one page.
	 *
	 * @param array $page    Normalised page.
	 * @param array $context Shared import state; `media_map` is updated.
	 * @return array Result row.
	 */
	private function import_single( array $page, array &$context ) {
		$warnings  = array();
		$post      = $page['post'];
		$overwrite = self::MODE_OVERWRITE === $this->options['mode'];
		$result    = array(
			'post_id'  => 0,
			'title'    => $post['post_title'],
			'error'    => null,
			'warnings' => array(),
		);

		// Where does the page go?
		if ( $overwrite ) {
			$target = get_post( (int) $this->options['target_id'] );

			if ( ! $target || 'trash' === $target->post_status || ! current_user_can( 'edit_post', $target->ID ) ) {
				$result['error'] = __( 'The page or post to overwrite does not exist or you cannot edit it.', 'synapsewp-content-transfer-for-elementor' );
				return $result;
			}

			$post_type = $target->post_type;
		} else {
			$target    = null;
			$post_type = $this->resolve_post_type( $post['post_type'], $warnings );

			if ( null === $post_type ) {
				$result['error'] = __( 'You are not allowed to create content of this type.', 'synapsewp-content-transfer-for-elementor' );
				return $result;
			}
		}

		$status = $this->resolve_status( $post['post_status'], $post_type, $target, $warnings );

		// Media: map every old URL to an attachment on this site.
		$media_map         = array();
		$attachment_id_map = array();
		$new_media         = array();
		$media_list        = $page['media'];

		if ( $page['elementor'] ) {
			// Also catch any image the exporter didn't list.
			foreach ( SynWP_CT_Tree::collect_media( array( $page['elementor']['data'], $page['elementor']['page_settings'] ) ) as $found ) {
				$media_list[] = $found;
			}
		}

		foreach ( $media_list as $item ) {
			if ( isset( $media_map[ $item['url'] ] ) ) {
				continue;
			}

			$resolved = $this->media->resolve( $item['url'], $item['alt'] );

			if ( is_wp_error( $resolved ) ) {
				/* translators: 1: image URL, 2: error message. */
				$warnings[] = sprintf( __( 'Image could not be imported, original URL kept: %1$s (%2$s)', 'synapsewp-content-transfer-for-elementor' ), $item['url'], $resolved->get_error_message() );
				self::log( sprintf( 'Media import failed for %s: %s', $item['url'], $resolved->get_error_message() ) );
			} elseif ( is_array( $resolved ) ) {
				$media_map[ $item['url'] ]            = $resolved;
				$context['media_map'][ $item['url'] ] = $resolved['id'];
				if ( $item['id'] ) {
					$attachment_id_map[ $item['id'] ] = $resolved['id'];
				}
				if ( $resolved['new'] ) {
					$new_media[] = $resolved['id'];
				}
			}
		}

		$featured_id = 0;
		if ( $page['featured_image'] ) {
			$resolved = $this->media->resolve( $page['featured_image']['url'], $page['featured_image']['alt'], $page['featured_image']['title'] );

			if ( is_array( $resolved ) ) {
				$featured_id = $resolved['id'];
				if ( $resolved['new'] ) {
					$new_media[] = $resolved['id'];
				}
			} else {
				$reason = is_wp_error( $resolved ) ? $resolved->get_error_message() : __( 'image import is turned off', 'synapsewp-content-transfer-for-elementor' );
				/* translators: 1: image URL, 2: reason. */
				$warnings[] = sprintf( __( 'Featured image was not set: %1$s (%2$s)', 'synapsewp-content-transfer-for-elementor' ), $page['featured_image']['url'], $reason );
				if ( is_wp_error( $resolved ) ) {
					self::log( sprintf( 'Featured image import failed for %s: %s', $page['featured_image']['url'], $resolved->get_error_message() ) );
				}
			}
		}

		// Transform the content: new media, this site's URLs, fresh element IDs.
		$elements = $page['elementor'] ? $page['elementor']['data'] : array();
		$settings = $page['elementor'] ? $page['elementor']['page_settings'] : array();
		$content  = $post['post_content'];
		$excerpt  = $post['post_excerpt'];
		$meta     = $page['meta'];

		$media_url_map = array();
		foreach ( $media_map as $old_url => $new ) {
			if ( $old_url !== $new['url'] ) {
				$media_url_map[ $old_url ] = $new['url'];
			}
		}

		$replacers = array_filter( array( SynWP_CT_Tree::build_url_replacer( $media_url_map ), $this->url_replacer ) );

		$elements = SynWP_CT_Tree::rewrite_media( $elements, $media_map );
		$settings = SynWP_CT_Tree::rewrite_media( $settings, $media_map );
		$elements = SynWP_CT_Tree::rewrite_attachment_ids( $elements, $attachment_id_map );
		$settings = SynWP_CT_Tree::rewrite_attachment_ids( $settings, $attachment_id_map );

		foreach ( $replacers as $replacer ) {
			$elements = SynWP_CT_Tree::replace_urls( $elements, $replacer );
			$settings = SynWP_CT_Tree::replace_urls( $settings, $replacer );
			$content  = SynWP_CT_Tree::replace_urls( $content, $replacer );
			$excerpt  = SynWP_CT_Tree::replace_urls( $excerpt, $replacer );
			$meta     = SynWP_CT_Tree::replace_urls( $meta, $replacer );
		}

		$elements = SynWP_CT_Tree::regenerate_ids( $elements );

		// Create or update the post. wp_insert_post() expects slashed data.
		$postarr = array(
			'post_title'     => $post['post_title'],
			'post_content'   => $content,
			'post_excerpt'   => $excerpt,
			'post_status'    => $status,
			'menu_order'     => $post['menu_order'],
			'comment_status' => in_array( $post['comment_status'], array( 'open', 'closed' ), true ) ? $post['comment_status'] : get_default_comment_status( $post_type ),
		);

		if ( $target ) {
			$postarr['ID'] = $target->ID;
		} else {
			$postarr['post_type']   = $post_type;
			$postarr['post_name']   = sanitize_title( $post['post_name'] );
			$postarr['post_author'] = get_current_user_id();
		}

		/**
		 * Filters the post fields before the post is created or updated, for
		 * example to set the parent, author or date. Values are unslashed.
		 *
		 * @param array $postarr Arguments for wp_insert_post() / wp_update_post().
		 * @param array $page    Normalised page.
		 * @param array $options Import options.
		 * @param array $context Shared import state.
		 */
		$postarr = (array) apply_filters( 'synwp_ct_import_postarr', $postarr, $page, $this->options, $context );

		$post_id = $target ? wp_update_post( wp_slash( $postarr ), true ) : wp_insert_post( wp_slash( $postarr ), true );

		if ( is_wp_error( $post_id ) ) {
			$result['error'] = $post_id->get_error_message();
			return $result;
		}

		$post_id           = (int) $post_id;
		$result['post_id'] = $post_id;
		$result['title']   = get_the_title( $post_id );

		SynWP_CT_Media::attach( $new_media, $post_id );

		if ( $target ) {
			self::delete_elementor_meta( $post_id );
		}

		$this->save_page_template( $post_id, $post_type, $post['page_template'], (bool) $target, $warnings );

		if ( $page['elementor'] ) {
			$this->save_elementor( $post_id, $post_type, $page['elementor'], $elements, $settings, $warnings );
		}

		$this->save_meta( $post_id, $meta );

		if ( $featured_id ) {
			set_post_thumbnail( $post_id, $featured_id );
		} elseif ( $target && ! $page['featured_image'] ) {
			delete_post_thumbnail( $post_id );
		}

		$this->save_terms( $post_id, $post_type, $page['terms'], $warnings );

		if ( $page['elementor'] ) {
			$warnings = array_merge( $warnings, SynWP_CT_Warnings::for_page( $elements, $settings, $content, $this->same_site ) );
		}

		$result['warnings'] = array_values( array_unique( $warnings ) );

		return $result;
	}

	/**
	 * Picks the post type for a new post.
	 *
	 * @param string $requested Post type from the file.
	 * @param array  $warnings  Warnings, appended to.
	 * @return string|null Null when the user can't create anything suitable.
	 */
	private function resolve_post_type( $requested, array &$warnings ) {
		foreach ( array_unique( array( $requested, 'page' ) ) as $candidate ) {
			$object = post_type_exists( $candidate ) ? get_post_type_object( $candidate ) : null;

			if ( $object && SynWP_CT_Plugin::is_supported_post_type( $candidate ) && current_user_can( $object->cap->create_posts ) ) {
				if ( $candidate !== $requested ) {
					/* translators: %s: post type name. */
					$warnings[] = sprintf( __( 'Post type "%s" is not available here (or you cannot create it), so a page was created instead.', 'synapsewp-content-transfer-for-elementor' ), $requested );
				}
				return $candidate;
			}
		}

		return null;
	}

	/**
	 * Picks the post status.
	 *
	 * @param string       $exported  Status in the file.
	 * @param string       $post_type Destination post type.
	 * @param WP_Post|null $target    Post being overwritten, if any.
	 * @param array        $warnings  Warnings, appended to.
	 * @return string
	 */
	private function resolve_status( $exported, $post_type, $target, array &$warnings ) {
		if ( self::STATUS_SOURCE !== $this->options['status'] ) {
			// Default: new pages are drafts; overwritten pages keep their status.
			return $target ? $target->post_status : 'draft';
		}

		if ( ! in_array( $exported, array( 'publish', 'private', 'pending', 'draft' ), true ) ) {
			/* translators: %s: post status. */
			$warnings[] = sprintf( __( 'Exported status "%s" cannot be imported, so it was saved as a draft.', 'synapsewp-content-transfer-for-elementor' ), $exported );
			return 'draft';
		}

		$object = get_post_type_object( $post_type );
		if ( in_array( $exported, array( 'publish', 'private' ), true ) && ! current_user_can( $object->cap->publish_posts ) ) {
			$warnings[] = __( 'You cannot publish this type of content, so it was saved as pending review.', 'synapsewp-content-transfer-for-elementor' );
			return 'pending';
		}

		return $exported;
	}

	/**
	 * Sets `_wp_page_template`, but only to a template this site actually has.
	 *
	 * The template name is used to locate a PHP file, so an unknown value is
	 * never written.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 * @param string $template  Template from the file.
	 * @param bool   $overwrite Whether an existing post is being overwritten.
	 * @param array  $warnings  Warnings, appended to.
	 */
	private function save_page_template( $post_id, $post_type, $template, $overwrite, array &$warnings ) {
		if ( '' === $template || 'default' === $template ) {
			if ( $overwrite ) {
				delete_post_meta( $post_id, '_wp_page_template' );
			}
			return;
		}

		$available = wp_get_theme()->get_page_templates( get_post( $post_id ), $post_type );

		if ( isset( $available[ $template ] ) ) {
			update_post_meta( $post_id, '_wp_page_template', $template );
			return;
		}

		/* translators: %s: page template file name. */
		$warnings[] = sprintf( __( 'Page template "%s" does not exist on this site, so the default template is used.', 'synapsewp-content-transfer-for-elementor' ), $template );

		if ( $overwrite ) {
			delete_post_meta( $post_id, '_wp_page_template' );
		}
	}

	/**
	 * Saves Elementor data, preferring Elementor's document API.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 * @param array  $info      Normalised `elementor` block.
	 * @param array  $elements  Transformed elements.
	 * @param array  $settings  Transformed page settings.
	 * @param array  $warnings  Warnings, appended to.
	 */
	private function save_elementor( $post_id, $post_type, array $info, array $elements, array $settings, array &$warnings ) {
		$template_type = '' !== $info['template_type'] ? $info['template_type'] : ( 'page' === $post_type ? 'wp-page' : 'wp-post' );

		// Elementor reads these to decide which document class to load.
		update_post_meta( $post_id, '_elementor_edit_mode', $info['edit_mode'] );
		update_post_meta( $post_id, '_elementor_template_type', $template_type );

		$saved = false;

		if ( 'builder' === $info['edit_mode'] && SynWP_CT_Elementor::is_active() ) {
			$unregistered = self::unregistered_types( $elements );

			if ( $unregistered ) {
				// Elementor's save drops elements it can't instantiate, so write the raw data instead.
				$warnings[] = __( 'Because some widgets are not available here, the Elementor data was stored directly instead of through Elementor\'s save, so those widgets are kept and will reappear once their plugin is active.', 'synapsewp-content-transfer-for-elementor' );
			} elseif ( ! SynWP_CT_Elementor::is_enabled_for_post_type( $post_type ) ) {
				/* translators: %s: post type name. */
				$warnings[] = sprintf( __( 'The Elementor plugin is not enabled for "%s" on this site (Elementor → Settings → General → Post Types).', 'synapsewp-content-transfer-for-elementor' ), $post_type );
			} else {
				$saved = SynWP_CT_Elementor::save_document( $post_id, $elements, $settings );

				if ( is_wp_error( $saved ) ) {
					self::log( sprintf( 'Elementor document save failed for post %d: %s', $post_id, $saved->get_error_message() ) );
					$saved = false;
				}
			}
		}

		if ( ! $saved ) {
			// wp_slash() is required: update_post_meta() unslashes, which would corrupt the JSON.
			update_post_meta( $post_id, '_elementor_data', wp_slash( wp_json_encode( $elements ) ) );
		}

		update_post_meta( $post_id, '_elementor_edit_mode', $info['edit_mode'] );
		update_post_meta( $post_id, '_elementor_template_type', $template_type );
		update_post_meta( $post_id, '_elementor_version', '' !== $info['version'] ? $info['version'] : (string) SynWP_CT_Elementor::version() );

		if ( $settings ) {
			update_post_meta( $post_id, '_elementor_page_settings', wp_slash( $settings ) );
		} else {
			delete_post_meta( $post_id, '_elementor_page_settings' );
		}
	}

	/**
	 * Element and widget types in the tree that aren't registered here.
	 *
	 * @param array $elements Elementor elements.
	 * @return string[]
	 */
	private static function unregistered_types( array $elements ) {
		$missing = array();

		SynWP_CT_Tree::walk_elements(
			$elements,
			function ( $element ) use ( &$missing ) {
				$el_type     = isset( $element['elType'] ) && is_string( $element['elType'] ) ? $element['elType'] : '';
				$widget_type = isset( $element['widgetType'] ) && is_string( $element['widgetType'] ) ? $element['widgetType'] : null;
				$name        = 'widget' === $el_type ? (string) $widget_type : $el_type;

				if ( '' !== $name && false === SynWP_CT_Elementor::is_registered( $el_type, $widget_type ) ) {
					$missing[ $name ] = $name;
				}
			}
		);

		return array_values( $missing );
	}

	/**
	 * Removes all Elementor meta (data, settings and caches) from a post.
	 *
	 * @param int $post_id Post ID.
	 */
	private static function delete_elementor_meta( $post_id ) {
		foreach ( array_keys( (array) get_post_meta( $post_id ) ) as $key ) {
			if ( is_string( $key ) && 0 === strpos( $key, '_elementor_' ) ) {
				delete_post_meta( $post_id, $key );
			}
		}
	}

	/**
	 * Restores the generic meta from the file. The blocklist is applied again
	 * here, so a hand-edited file can't smuggle in excluded keys.
	 *
	 * @param int   $post_id Post ID.
	 * @param array $meta    Meta key => list of values.
	 */
	private function save_meta( $post_id, array $meta ) {
		foreach ( $meta as $key => $values ) {
			if ( SynWP_CT_Plugin::is_meta_key_excluded( $key ) ) {
				continue;
			}

			if ( ! is_array( $values ) || ! SynWP_CT_Tree::is_list( $values ) ) {
				$values = array( $values );
			}

			delete_post_meta( $post_id, $key );

			foreach ( $values as $value ) {
				if ( null !== $value ) {
					// Stored via maybe_serialize(), so a string that looks serialized stays a plain string.
					add_post_meta( $post_id, $key, wp_slash( $value ) );
				}
			}
		}
	}

	/**
	 * Assigns terms, creating missing ones when allowed.
	 *
	 * @param int    $post_id   Post ID.
	 * @param string $post_type Post type.
	 * @param array  $terms     Taxonomy => list of slugs.
	 * @param array  $warnings  Warnings, appended to.
	 */
	private function save_terms( $post_id, $post_type, array $terms, array &$warnings ) {
		foreach ( $terms as $taxonomy => $slugs ) {
			if ( ! taxonomy_exists( $taxonomy ) || ! is_object_in_taxonomy( $post_type, $taxonomy ) ) {
				/* translators: %s: taxonomy name. */
				$warnings[] = sprintf( __( 'Taxonomy "%s" does not exist here for this post type; its terms were skipped.', 'synapsewp-content-transfer-for-elementor' ), $taxonomy );
				continue;
			}

			$taxonomy_object = get_taxonomy( $taxonomy );
			if ( ! current_user_can( $taxonomy_object->cap->assign_terms ) ) {
				/* translators: %s: taxonomy name. */
				$warnings[] = sprintf( __( 'You cannot assign "%s" terms; they were skipped.', 'synapsewp-content-transfer-for-elementor' ), $taxonomy );
				continue;
			}

			$term_ids = array();
			foreach ( $slugs as $slug ) {
				$slug = sanitize_title( $slug );
				if ( '' === $slug ) {
					continue;
				}

				$term = get_term_by( 'slug', $slug, $taxonomy );
				if ( $term ) {
					$term_ids[] = (int) $term->term_id;
					continue;
				}

				if ( ! current_user_can( $taxonomy_object->cap->edit_terms ) ) {
					/* translators: 1: term slug, 2: taxonomy name. */
					$warnings[] = sprintf( __( 'Term "%1$s" (%2$s) does not exist and you cannot create it.', 'synapsewp-content-transfer-for-elementor' ), $slug, $taxonomy );
					continue;
				}

				$created = wp_insert_term( ucwords( str_replace( '-', ' ', $slug ) ), $taxonomy, array( 'slug' => $slug ) );
				if ( is_wp_error( $created ) ) {
					/* translators: 1: term slug, 2: error message. */
					$warnings[] = sprintf( __( 'Term "%1$s" could not be created: %2$s', 'synapsewp-content-transfer-for-elementor' ), $slug, $created->get_error_message() );
				} else {
					$term_ids[] = (int) $created['term_id'];
				}
			}

			wp_set_object_terms( $post_id, $term_ids, $taxonomy, false );
		}
	}

	/**
	 * Logs to the PHP error log when debug logging is on.
	 *
	 * @param string $message Message.
	 */
	private static function log( $message ) {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( '[synapsewp-content-transfer-for-elementor] ' . $message ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log
		}
	}

	/**
	 * Whether two URLs point at the same site, ignoring scheme and trailing slash.
	 *
	 * @param string $a URL.
	 * @param string $b URL.
	 * @return bool
	 */
	private static function same_url( $a, $b ) {
		$normalise = function ( $url ) {
			return strtolower( untrailingslashit( preg_replace( '#^https?:#i', '', (string) $url ) ) );
		};

		return '' !== $a && $normalise( $a ) === $normalise( $b );
	}

	/**
	 * A string field from an array, or ''.
	 *
	 * @param array  $source Array.
	 * @param string $key    Key.
	 * @return string
	 */
	private static function string_or_empty( array $source, $key ) {
		return isset( $source[ $key ] ) && is_scalar( $source[ $key ] ) ? (string) $source[ $key ] : '';
	}

	/**
	 * An http(s) URL field from an array, or ''.
	 *
	 * @param array  $source Array.
	 * @param string $key    Key.
	 * @return string
	 */
	private static function url_or_empty( array $source, $key ) {
		$url = self::string_or_empty( $source, $key );

		return preg_match( '#^https?://[^\s]+$#i', $url ) ? $url : '';
	}
}
