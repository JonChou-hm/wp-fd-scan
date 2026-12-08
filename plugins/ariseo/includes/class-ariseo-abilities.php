<?php
/**
 * WordPress Abilities API: lets AI assistants and other tools read and edit SEO fields.
 *
 * Off by default (AriSEO → Dashboard → Features). Every ability checks the same capability WordPress uses for the
 * matching screen, so an assistant acting for a user can do no more than that user can.
 * Works with WordPress 6.9 and later; older sites simply do not get the abilities.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Abilities.
 */
class AriSEO_Abilities {

	/**
	 * Post and term fields as named to tools, mapped to AriSEO meta keys.
	 */
	const FIELDS = array(
		'seo_title'        => 'title',
		'meta_description' => 'desc',
		'focus_keyphrase'  => 'focus',
		'canonical_url'    => 'canonical',
		'robots'           => 'noindex',
		'social_title'     => 'og_title',
		'social_description' => 'og_desc',
		'breadcrumb_title' => 'bc_title',
	);

	/**
	 * Robots field values as named to tools.
	 */
	const ROBOTS = array(
		'default' => '',
		'noindex' => '1',
		'index'   => '2',
	);

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! function_exists( 'wp_register_ability' ) || ! AriSEO_Options::get( 'abilities_enabled' ) ) {
			return;
		}
		add_action( 'wp_abilities_api_categories_init', array( __CLASS__, 'register_category' ) );
		add_action( 'wp_abilities_api_init', array( __CLASS__, 'register' ) );
	}

	/**
	 * Whether this WordPress has the Abilities API.
	 *
	 * @return bool
	 */
	public static function supported() {
		return function_exists( 'wp_register_ability' );
	}

	/**
	 * Category for AriSEO's abilities (required before WordPress 7.2).
	 */
	public static function register_category() {
		if ( ! function_exists( 'wp_register_ability_category' ) ) {
			return; // Abilities API categories arrived in WordPress 6.9.
		}
		wp_register_ability_category(
			'ariseo',
			array(
				'label'       => __( 'SEO (AriSEO)', 'ariseo' ),
				'description' => __( 'Read and edit search titles, descriptions and other SEO fields.', 'ariseo' ),
			)
		);
	}

	/**
	 * Shared meta: shown to REST and MCP clients, with behaviour hints.
	 *
	 * @param bool $readonly   Changes nothing.
	 * @param bool $idempotent Same input, same result.
	 * @return array
	 */
	private static function meta( $readonly, $idempotent = true ) {
		return array(
			'public'       => true,
			'show_in_rest' => true,
			'annotations'  => array(
				'readonly'    => $readonly,
				'destructive' => false,
				'idempotent'  => $idempotent,
			),
		);
	}

	/**
	 * JSON Schema for the editable fields.
	 *
	 * @return array
	 */
	private static function field_schema() {
		return array(
			'seo_title'          => array(
				'type'        => 'string',
				'description' => sprintf( /* translators: 1: the %title% variable, 2: the %sitename% variable */ __( 'Title shown in search results. May use variables such as %1$s and %2$s. Empty uses the template.', 'ariseo' ), '%title%', '%sitename%' ),
			),
			'meta_description'   => array(
				'type'        => 'string',
				'description' => __( 'Description shown in search results, about 150 characters. Empty uses the template.', 'ariseo' ),
			),
			'focus_keyphrase'    => array( 'type' => 'string' ),
			'canonical_url'      => array(
				'type'        => 'string',
				'description' => __( 'Only when another address holds the original. Empty uses the page itself.', 'ariseo' ),
			),
			'robots'             => array(
				'type'        => 'string',
				'enum'        => array_keys( self::ROBOTS ),
				'description' => __( 'default follows the site setting; noindex hides the page from search; index shows it.', 'ariseo' ),
			),
			'social_title'       => array( 'type' => 'string' ),
			'social_description' => array( 'type' => 'string' ),
			'breadcrumb_title'   => array( 'type' => 'string' ),
		);
	}

	/**
	 * Register the abilities.
	 */
	public static function register() {
		$fields = self::field_schema();
		$seo    = array(
			'type'       => 'object',
			'properties' => array_merge(
				$fields,
				array(
					'url'                => array( 'type' => 'string' ),
					'search_title'       => array(
						'type'        => 'string',
						'description' => __( 'The title search engines get, with templates filled in.', 'ariseo' ),
					),
					'search_description' => array( 'type' => 'string' ),
					'indexed'            => array( 'type' => 'boolean' ),
				)
			),
		);

		wp_register_ability(
			'ariseo/get-post-seo',
			array(
				'label'               => __( 'Get SEO fields of a post or page', 'ariseo' ),
				'description'         => __( 'Returns the SEO title, meta description, focus keyphrase, canonical URL and robots setting of one post, page or product, plus the title and description search engines actually get.', 'ariseo' ),
				'category'            => 'ariseo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $seo,
				'permission_callback' => array( __CLASS__, 'can_edit_post' ),
				'execute_callback'    => array( __CLASS__, 'get_post_seo' ),
				'meta'                => self::meta( true ),
			)
		);

		wp_register_ability(
			'ariseo/update-post-seo',
			array(
				'label'               => __( 'Update SEO fields of a post or page', 'ariseo' ),
				'description'         => __( 'Sets any of the SEO title, meta description, focus keyphrase, canonical URL, robots setting, social title and description, and breadcrumb title of one post. Fields left out are not changed; an empty string clears a field.', 'ariseo' ),
				'category'            => 'ariseo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array_merge( array( 'post_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), $fields ),
					'required'             => array( 'post_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $seo,
				'permission_callback' => array( __CLASS__, 'can_edit_post' ),
				'execute_callback'    => array( __CLASS__, 'update_post_seo' ),
				'meta'                => self::meta( false ),
			)
		);

		wp_register_ability(
			'ariseo/get-term-seo',
			array(
				'label'               => __( 'Get SEO fields of a category or tag', 'ariseo' ),
				'description'         => __( 'Returns the SEO fields of one category, tag or other term archive.', 'ariseo' ),
				'category'            => 'ariseo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array( 'term_id' => array( 'type' => 'integer', 'minimum' => 1 ) ),
					'required'             => array( 'term_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $seo,
				'permission_callback' => array( __CLASS__, 'can_edit_term' ),
				'execute_callback'    => array( __CLASS__, 'get_term_seo' ),
				'meta'                => self::meta( true ),
			)
		);

		wp_register_ability(
			'ariseo/update-term-seo',
			array(
				'label'               => __( 'Update SEO fields of a category or tag', 'ariseo' ),
				'description'         => __( 'Sets SEO fields of one term archive. Fields left out are not changed; an empty string clears a field.', 'ariseo' ),
				'category'            => 'ariseo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array_merge( array( 'term_id' => array( 'type' => 'integer', 'minimum' => 1 ) ), $fields ),
					'required'             => array( 'term_id' ),
					'additionalProperties' => false,
				),
				'output_schema'       => $seo,
				'permission_callback' => array( __CLASS__, 'can_edit_term' ),
				'execute_callback'    => array( __CLASS__, 'update_term_seo' ),
				'meta'                => self::meta( false ),
			)
		);

		wp_register_ability(
			'ariseo/list-missing-seo',
			array(
				'label'               => __( 'List pages missing an SEO title or description', 'ariseo' ),
				'description'         => __( 'Lists published posts of one type that have no SEO title or no meta description written, or share one with another page. Use it to find work, then update-post-seo to fix each page.', 'ariseo' ),
				'category'            => 'ariseo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'post_type' => array(
							'type'    => 'string',
							'default' => 'page',
						),
						'missing'   => array(
							'type'    => 'string',
							'enum'    => array( 'title', 'description', 'duplicate_title', 'duplicate_description' ),
							'default' => 'description',
						),
						'page'      => array(
							'type'    => 'integer',
							'minimum' => 1,
							'default' => 1,
						),
					),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'total' => array( 'type' => 'integer' ),
						'page'  => array( 'type' => 'integer' ),
						'pages' => array( 'type' => 'integer' ),
						'items' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'post_id'            => array( 'type' => 'integer' ),
									'title'              => array( 'type' => 'string' ),
									'url'                => array( 'type' => 'string' ),
									'search_title'       => array( 'type' => 'string' ),
									'search_description' => array( 'type' => 'string' ),
								),
							),
						),
					),
				),
				'permission_callback' => array( __CLASS__, 'can_list' ),
				'execute_callback'    => array( __CLASS__, 'list_missing' ),
				'meta'                => self::meta( true ),
			)
		);

		wp_register_ability(
			'ariseo/get-settings',
			array(
				'label'               => __( 'Get AriSEO settings', 'ariseo' ),
				'description'         => __( 'Returns the title and description templates, business details and other settings that update-settings may change.', 'ariseo' ),
				'category'            => 'ariseo',
				'input_schema'        => array(
					'type'                 => 'object',
					'additionalProperties' => false,
				),
				'output_schema'       => array( 'type' => 'object' ),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'execute_callback'    => array( __CLASS__, 'get_settings' ),
				'meta'                => self::meta( true ),
			)
		);

		wp_register_ability(
			'ariseo/update-settings',
			array(
				'label'               => __( 'Update AriSEO settings', 'ariseo' ),
				'description'         => __( 'Changes title and description templates, the separator, business details, social profiles and return policy. Settings that can hide the site from search (indexing, sitemap, robots.txt) are not available here.', 'ariseo' ),
				'category'            => 'ariseo',
				'input_schema'        => array(
					'type'                 => 'object',
					'properties'           => array(
						'settings' => array(
							'type'        => 'object',
							'description' => __( 'Setting names and new values, as returned by get-settings.', 'ariseo' ),
						),
					),
					'required'             => array( 'settings' ),
					'additionalProperties' => false,
				),
				'output_schema'       => array(
					'type'       => 'object',
					'properties' => array(
						'updated' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
						'refused' => array(
							'type'  => 'array',
							'items' => array( 'type' => 'string' ),
						),
					),
				),
				'permission_callback' => array( __CLASS__, 'can_manage' ),
				'execute_callback'    => array( __CLASS__, 'update_settings' ),
				'meta'                => self::meta( false ),
			)
		);
	}

	// ------------------------------------------------------------- Permissions

	/**
	 * The user may edit this post.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	public static function can_edit_post( $input = array() ) {
		$id = isset( $input['post_id'] ) ? absint( $input['post_id'] ) : 0;
		return $id > 0 && get_post( $id ) instanceof WP_Post && AriSEO_Roles::can_edit_seo( $id );
	}

	/**
	 * The user may edit this term.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	public static function can_edit_term( $input = array() ) {
		$id = isset( $input['term_id'] ) ? absint( $input['term_id'] ) : 0;
		return $id > 0 && get_term( $id ) instanceof WP_Term && current_user_can( 'edit_term', $id );
	}

	/**
	 * The user may edit posts of the type asked for.
	 *
	 * @param array $input Input.
	 * @return bool
	 */
	public static function can_list( $input = array() ) {
		$type = get_post_type_object( isset( $input['post_type'] ) ? (string) $input['post_type'] : 'page' );
		return $type && current_user_can( $type->cap->edit_posts );
	}

	/**
	 * The user manages the site.
	 *
	 * @return bool
	 */
	public static function can_manage() {
		return current_user_can( 'manage_options' );
	}

	// --------------------------------------------------------------- Execution

	/**
	 * Fields of a post or term as tools see them.
	 *
	 * @param callable $read Reads one AriSEO meta key.
	 * @param array    $ctx  Context (title, desc, url, noindex).
	 * @return array
	 */
	private static function describe( $read, array $ctx ) {
		$out = array();
		foreach ( self::FIELDS as $name => $key ) {
			$value        = (string) $read( $key );
			$out[ $name ] = 'robots' === $name ? (string) array_search( $value, self::ROBOTS, true ) : $value;
		}
		$out['url']                = (string) $ctx['url'];
		$out['search_title']       = (string) $ctx['title'];
		$out['search_description'] = (string) $ctx['desc'];
		$out['indexed']            = empty( $ctx['noindex'] );
		return $out;
	}

	/**
	 * Values from input, as AriSEO meta keys.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	private static function changes( $input ) {
		$out = array();
		foreach ( self::FIELDS as $name => $key ) {
			if ( ! array_key_exists( $name, (array) $input ) ) {
				continue;
			}
			$value = $input[ $name ];
			if ( 'robots' === $name ) {
				if ( ! array_key_exists( (string) $value, self::ROBOTS ) ) {
					return new WP_Error( 'ariseo_bad_robots', __( 'robots must be default, noindex or index.', 'ariseo' ), array( 'status' => 400 ) );
				}
				$value = self::ROBOTS[ (string) $value ];
			}
			$out[ $key ] = is_scalar( $value ) ? (string) $value : '';
		}
		return $out;
	}

	/**
	 * Read a post.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function get_post_seo( $input = array() ) {
		$post = get_post( absint( $input['post_id'] ) );
		return self::describe(
			function ( $key ) use ( $post ) {
				return AriSEO_Meta::post( $post->ID, $key );
			},
			AriSEO_Context::for_post( $post, array( 'kind' => 'singular' ) )
		);
	}

	/**
	 * Update a post.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_post_seo( $input = array() ) {
		$changes = self::changes( $input );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		$id = absint( $input['post_id'] );
		foreach ( $changes as $key => $value ) {
			AriSEO_Meta::save_post_field( $id, $key, $value );
		}
		if ( $changes && class_exists( 'AriSEO_Sitemap' ) ) {
			AriSEO_Sitemap::bump( $id );
		}
		clean_post_cache( $id );
		return self::get_post_seo( array( 'post_id' => $id ) );
	}

	/**
	 * Read a term.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function get_term_seo( $input = array() ) {
		$term = get_term( absint( $input['term_id'] ) );
		return self::describe(
			function ( $key ) use ( $term ) {
				return AriSEO_Meta::term( $term->term_id, $key );
			},
			AriSEO_Context::for_term( $term, array( 'kind' => 'term' ) )
		);
	}

	/**
	 * Update a term.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function update_term_seo( $input = array() ) {
		$changes = self::changes( $input );
		if ( is_wp_error( $changes ) ) {
			return $changes;
		}
		$id = absint( $input['term_id'] );
		foreach ( $changes as $key => $value ) {
			if ( in_array( $key, AriSEO_Meta::term_fields(), true ) ) {
				AriSEO_Meta::save_term_field( $id, $key, $value );
			}
		}
		clean_term_cache( $id );
		return self::get_term_seo( array( 'term_id' => $id ) );
	}

	/**
	 * Pages that need work.
	 *
	 * @param array $input Input.
	 * @return array|WP_Error
	 */
	public static function list_missing( $input = array() ) {
		if ( ! class_exists( 'AriSEO_Bulk' ) ) {
			require_once ARISEO_DIR . 'admin/class-ariseo-editor.php';
			require_once ARISEO_DIR . 'admin/class-ariseo-bulk.php';
		}
		$type = isset( $input['post_type'] ) ? (string) $input['post_type'] : 'page';
		if ( ! isset( AriSEO_Bulk::post_types()[ $type ] ) ) {
			return new WP_Error( 'ariseo_bad_type', __( 'That post type has no SEO fields.', 'ariseo' ), array( 'status' => 400 ) );
		}
		$show = array(
			'title'                 => 'no_title',
			'description'           => 'no_desc',
			'duplicate_title'       => 'dup_title',
			'duplicate_description' => 'dup_desc',
		);
		$missing = isset( $input['missing'], $show[ $input['missing'] ] ) ? $input['missing'] : 'description';
		$page    = isset( $input['page'] ) ? max( 1, absint( $input['page'] ) ) : 1;
		$result  = AriSEO_Bulk::query( $type, $show[ $missing ], $page );
		if ( ! empty( $result['error'] ) ) {
			return new WP_Error( 'ariseo_query_failed', __( 'The list could not be read. Try again.', 'ariseo' ), array( 'status' => 500 ) );
		}
		$items = array();
		foreach ( $result['posts'] as $post ) {
			if ( ! current_user_can( 'edit_post', $post->ID ) ) {
				continue;
			}
			$ctx     = AriSEO_Context::for_post( $post, array( 'kind' => 'singular' ) );
			$items[] = array(
				'post_id'            => (int) $post->ID,
				'title'              => get_the_title( $post ),
				'url'                => (string) get_permalink( $post ),
				'search_title'       => (string) $ctx['title'],
				'search_description' => (string) $ctx['desc'],
			);
		}
		return array(
			'total' => (int) $result['total'],
			'page'  => $page,
			'pages' => (int) ceil( $result['total'] / AriSEO_Bulk::PER_PAGE ),
			'items' => $items,
		);
	}

	/**
	 * Whether tools may change a setting. Anything that can hide the site from search,
	 * change what is crawled, delete data or send data elsewhere stays on the settings screen.
	 *
	 * @param string $key Setting name.
	 * @return bool
	 */
	public static function editable_setting( $key ) {
		if ( preg_match( '/^(pt_.+_(title|desc|schema)|tax_.+_(title|desc)|ptarchive_.+_(title|desc))$/', $key ) ) {
			return true;
		}
		$allowed = array( 'separator', 'home_title', 'home_desc', 'kg_type', 'org_name', 'org_logo_id', 'social_profiles', 'twitter_site', 'default_og_image_id', 'author_title', 'author_desc', 'date_title', 'search_title', 'notfound_title', 'bc_sep', 'bc_home', 'bc_prefix', 'llms_intro', 'img_alt_template' );
		return in_array( $key, $allowed, true ) || 0 === strpos( $key, 'local_' ) && 'local_enabled' !== $key || 0 === strpos( $key, 'shop_return_' );
	}

	/**
	 * Names of the settings tools may change on this site, including the per-type templates
	 * that only exist as defaults until someone saves them.
	 *
	 * @return string[]
	 */
	public static function setting_keys() {
		$keys = array_keys( AriSEO_Options::all() );
		foreach ( array_keys( AriSEO_Options::post_types() ) as $type ) {
			array_push( $keys, 'pt_' . $type . '_title', 'pt_' . $type . '_desc', 'pt_' . $type . '_schema' );
		}
		foreach ( array_keys( AriSEO_Options::taxonomies() ) as $tax ) {
			array_push( $keys, 'tax_' . $tax . '_title', 'tax_' . $tax . '_desc' );
		}
		$keys = array_values( array_unique( array_filter( $keys, array( __CLASS__, 'editable_setting' ) ) ) );
		sort( $keys );
		return $keys;
	}

	/**
	 * Settings tools may read and change.
	 *
	 * @return array
	 */
	public static function get_settings() {
		$out = array();
		foreach ( self::setting_keys() as $key ) {
			$out[ $key ] = AriSEO_Options::get( $key );
		}
		return $out;
	}

	/**
	 * Change settings, cleaned as the settings screen cleans them.
	 *
	 * @param array $input Input.
	 * @return array
	 */
	public static function update_settings( $input = array() ) {
		if ( ! class_exists( 'AriSEO_Admin' ) ) {
			require_once ARISEO_DIR . 'admin/class-ariseo-admin.php';
		}
		$updates = array();
		$refused = array();
		$keys    = self::setting_keys();
		foreach ( isset( $input['settings'] ) && is_array( $input['settings'] ) ? $input['settings'] : array() as $key => $value ) {
			$key = sanitize_key( (string) $key );
			if ( ! in_array( $key, $keys, true ) || ! is_scalar( $value ) ) {
				$refused[] = $key;
				continue;
			}
			$updates[ $key ] = AriSEO_Admin::sanitize_value( $key, $value );
		}
		if ( $updates ) {
			AriSEO_Options::update( $updates );
		}
		return array(
			'updated' => array_keys( $updates ),
			'refused' => $refused,
		);
	}
}
