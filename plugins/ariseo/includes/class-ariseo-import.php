<?php
/**
 * Import SEO data from Yoast SEO, Rank Math, All in One SEO, SEOPress, The SEO Framework, SureRank, Slim SEO, SiteSEO, SmartCrawl and SEO Simple Pack.
 *
 * Works whether or not the old plugin is still active. Nothing is deleted from
 * the old plugin, so switching back is always possible.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Importer.
 */
class AriSEO_Import {

	const BATCH = 200;

	/**
	 * Set when a read inside term_data() fails.
	 *
	 * @var bool
	 */
	private static $db_failed = false;

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'wp_ajax_ariseo_import', array( __CLASS__, 'ajax' ) );
	}

	/**
	 * Source definitions.
	 *
	 * Post map: their meta key => [ our field, converter ].
	 *
	 * @return array
	 */
	public static function sources() {
		$seopress_like = function ( $prefix ) {
			return array(
				'_' . $prefix . '_titles_title'                => array( 'title', 'vars' ),
				'_' . $prefix . '_titles_desc'                 => array( 'desc', 'vars' ),
				'_' . $prefix . '_analysis_target_kw'          => array( 'focus', 'first' ),
				'_' . $prefix . '_robots_canonical'            => array( 'canonical', '' ),
				'_' . $prefix . '_robots_index'                => array( 'noindex', 'yes' ),
				'_' . $prefix . '_robots_follow'               => array( 'nofollow', 'yes' ),
				'_' . $prefix . '_social_fb_title'             => array( 'og_title', 'vars' ),
				'_' . $prefix . '_social_fb_desc'              => array( 'og_desc', 'vars' ),
				'_' . $prefix . '_social_fb_img_attachment_id' => array( 'og_image_id', '' ),
				'_' . $prefix . '_social_fb_img'               => array( 'og_image_id', 'image_url' ),
				'_' . $prefix . '_robots_breadcrumbs'          => array( 'bc_title', '' ),
			);
		};
		return array(
			'rankmath'   => array(
				'label'   => 'Rank Math',
				'post'    => array(
					'rank_math_title'                => array( 'title', 'vars' ),
					'rank_math_description'          => array( 'desc', 'vars' ),
					'rank_math_focus_keyword'        => array( 'focus', 'first' ),
					'rank_math_canonical_url'        => array( 'canonical', '' ),
					'rank_math_robots'               => array( 'robots', 'rankmath_robots' ),
					'rank_math_facebook_title'       => array( 'og_title', 'vars' ),
					'rank_math_facebook_description' => array( 'og_desc', 'vars' ),
					'rank_math_facebook_image_id'    => array( 'og_image_id', '' ),
					'rank_math_facebook_image'       => array( 'og_image_id', 'image_url' ),
					'rank_math_breadcrumb_title'     => array( 'bc_title', '' ),
				),
				'primary' => 'rank_math_primary_%s',
				'term'    => 'termmeta',
			),
			'yoast'      => array(
				'label'   => 'Yoast SEO',
				'post'    => array(
					'_yoast_wpseo_title'                 => array( 'title', 'vars' ),
					'_yoast_wpseo_metadesc'              => array( 'desc', 'vars' ),
					'_yoast_wpseo_focuskw'               => array( 'focus', '' ),
					'_yoast_wpseo_focuskeywords'         => array( 'focus_more', 'yoast_keywords' ),
					'_yoast_wpseo_canonical'             => array( 'canonical', '' ),
					'_yoast_wpseo_meta-robots-noindex'   => array( 'noindex', 'yoast_noindex' ),
					'_yoast_wpseo_meta-robots-nofollow'  => array( 'nofollow', 'one' ),
					'_yoast_wpseo_opengraph-title'       => array( 'og_title', 'vars' ),
					'_yoast_wpseo_opengraph-description' => array( 'og_desc', 'vars' ),
					'_yoast_wpseo_opengraph-image-id'    => array( 'og_image_id', '' ),
					'_yoast_wpseo_opengraph-image'       => array( 'og_image_id', 'image_url' ),
					'_yoast_wpseo_bctitle'               => array( 'bc_title', '' ),
					'_yoast_wpseo_schema_page_type'      => array( 'schema', 'yoast_page_type' ),
					'_yoast_wpseo_schema_article_type'   => array( 'schema', 'yoast_article_type' ),
				),
				'primary' => '_yoast_wpseo_primary_%s',
				'term'    => 'yoast_option',
			),
			'aioseo'     => array(
				'label' => 'All in One SEO',
				'post'  => array(
					'_aioseo_title'          => array( 'title', 'vars' ),
					'_aioseo_description'    => array( 'desc', 'vars' ),
					'_aioseo_og_title'       => array( 'og_title', 'vars' ),
					'_aioseo_og_description' => array( 'og_desc', 'vars' ),
					'_aioseop_title'         => array( 'title', 'vars' ),
					'_aioseop_description'   => array( 'desc', 'vars' ),
					'_aioseop_noindex'       => array( 'noindex', 'on' ),
					'_aioseop_nofollow'      => array( 'nofollow', 'on' ),
				),
				'table' => 'aioseo_posts',
				'term'  => '',
			),
			'seopress'   => array(
				'label'   => 'SEOPress',
				'post'    => $seopress_like( 'seopress' ),
				'primary' => '_seopress_robots_primary_cat',
				'term'    => 'termmeta',
			),
			'siteseo'    => array(
				'label'   => 'SiteSEO',
				'post'    => $seopress_like( 'siteseo' ),
				'primary' => '_siteseo_robots_primary_cat',
				'term'    => 'termmeta',
			),
			'tsf'        => array(
				'label'   => 'The SEO Framework',
				'post'    => array(
					'_genesis_title'          => array( 'title', 'tsf_title' ),
					'_genesis_description'    => array( 'desc', 'literal' ),
					'_genesis_canonical_uri'  => array( 'canonical', '' ),
					'_genesis_noindex'        => array( 'noindex', 'tsf_robots' ),
					'_genesis_nofollow'       => array( 'nofollow', 'one' ),
					'_open_graph_title'       => array( 'og_title', 'literal' ),
					'_open_graph_description' => array( 'og_desc', 'literal' ),
					'_social_image_id'        => array( 'og_image_id', '' ),
					'_social_image_url'       => array( 'og_image_id', 'image_url' ),
				),
				'primary' => '_primary_term_%s',
				'term'    => 'tsf_termmeta',
			),
			'surerank'   => array(
				'label' => 'SureRank',
				'post'  => array(
					'surerank_settings_general'       => array(
						'',
						'array',
						array(
							'page_title'       => array( 'title', 'vars' ),
							'page_description' => array( 'desc', 'vars' ),
							'canonical_url'    => array( 'canonical', '' ),
							'focus_keyword'    => array( 'focus', 'first' ),
						),
					),
					'surerank_settings_social'        => array(
						'',
						'array',
						array(
							'facebook_title'       => array( 'og_title', 'vars' ),
							'facebook_description' => array( 'og_desc', 'vars' ),
							'facebook_image_id'    => array( 'og_image_id', '' ),
							'facebook_image_url'   => array( 'og_image_id', 'image_url' ),
						),
					),
					'surerank_settings_post_no_index'  => array( 'noindex', 'yes' ),
					'surerank_settings_post_no_follow' => array( 'nofollow', 'yes' ),
					'surerank_settings_term_no_index'  => array( 'noindex', 'yes' ),
					'surerank_settings_term_no_follow' => array( 'nofollow', 'yes' ),
				),
				'term'  => 'termmeta',
			),
			'slimseo'    => array(
				'label'   => 'Slim SEO',
				'post'    => array(
					'slim_seo' => array(
						'',
						'array',
						array(
							'title'          => array( 'title', 'vars' ),
							'description'    => array( 'desc', 'vars' ),
							'canonical'      => array( 'canonical', '' ),
							'noindex'        => array( 'noindex', 'bool' ),
							'facebook_image' => array( 'og_image_id', 'image_url' ),
						),
					),
				),
				'primary' => '_slim_seo_primary_term_%s',
				'term'    => 'termmeta',
			),
			'smartcrawl' => array(
				'label'   => 'SmartCrawl',
				'post'    => array(
					'_wds_title'                => array( 'title', 'vars' ),
					'_wds_metadesc'             => array( 'desc', 'vars' ),
					'_wds_focus-keywords'       => array( 'focus', 'first' ),
					'_wds_canonical'            => array( 'canonical', '' ),
					'_wds_meta-robots-noindex'  => array( 'noindex', 'bool' ),
					'_wds_meta-robots-nofollow' => array( 'nofollow', 'bool' ),
					'_wds_opengraph'            => array(
						'',
						'array',
						array(
							'title'       => array( 'og_title', 'vars' ),
							'description' => array( 'og_desc', 'vars' ),
						),
					),
				),
				'primary' => 'wds_primary_%s',
				'term'    => 'smartcrawl_option',
			),
			'ssp'        => array(
				'label' => 'SEO Simple Pack',
				'post'  => array(
					'ssp_meta_title'       => array( 'title', 'vars' ),
					'ssp_meta_description' => array( 'desc', 'vars' ),
					'ssp_meta_canonical'   => array( 'canonical', '' ),
					'ssp_meta_robots'      => array( 'robots', 'ssp_robots' ),
					'ssp_meta_image'       => array( 'og_image_id', 'image_url' ),
				),
				'term'  => 'termmeta',
			),
		);
	}

	/**
	 * Count posts with data for each source.
	 *
	 * @return array id => [ label, posts, terms, active ]
	 */
	public static function detect() {
		global $wpdb;
		$cached = get_transient( 'ariseo_import_detect' );
		if ( is_array( $cached ) ) {
			return $cached;
		}
		$active = AriSEO_Compat::active();
		$out    = array();
		foreach ( self::sources() as $id => $src ) {
			$keys  = array_keys( $src['post'] );
			$in    = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- one-off admin count.
			$posts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ) );
			if ( ! empty( $src['table'] ) && self::table_exists( $wpdb->prefix . $src['table'] ) ) {
				$table = $wpdb->prefix . $src['table'];
				$posts = max( $posts, (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM %i WHERE ( title IS NOT NULL AND title <> '' ) OR ( description IS NOT NULL AND description <> '' ) OR ( keyphrases IS NOT NULL AND keyphrases <> '' AND keyphrases <> '{}' ) OR robots_noindex = 1 OR ( canonical_url IS NOT NULL AND canonical_url <> '' )", $table ) ) );
			}
			// phpcs:enable
			$terms = count( self::term_data( $id ) );
			if ( $posts || $terms || isset( $active[ $id ] ) ) {
				$done        = get_option( 'ariseo_imported', array() );
				$out[ $id ] = array(
					'label'    => $src['label'],
					'posts'    => $posts,
					'terms'    => $terms,
					'active'   => isset( $active[ $id ] ),
					'imported' => is_array( $done ) && isset( $done[ $id ] ) ? (int) $done[ $id ] : 0,
				);
			}
		}
		// Do not remember a result built from a failed query.
		if ( '' === $wpdb->last_error ) {
			set_transient( 'ariseo_import_detect', $out, HOUR_IN_SECONDS );
		}
		return $out;
	}

	/**
	 * Whether a database table exists.
	 *
	 * @param string $table Table name.
	 * @return bool
	 */
	private static function table_exists( $table ) {
		global $wpdb;
		// Callers check $wpdb->last_error to tell a failed lookup from a missing table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema check, must not be cached.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * AJAX: run one batch.
	 */
	public static function ajax() {
		check_ajax_referer( 'ariseo_import', 'nonce' );
		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to do this.', 'ariseo' ) ), 403 );
		}
		$source    = isset( $_POST['source'] ) ? sanitize_key( wp_unslash( $_POST['source'] ) ) : '';
		$offset    = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;
		$overwrite = ! empty( $_POST['overwrite'] );
		if ( ! isset( self::sources()[ $source ] ) ) {
			wp_send_json_error( array( 'message' => __( 'Unknown source.', 'ariseo' ) ), 400 );
		}
		$result = self::run( $source, $offset, $overwrite );
		if ( ! empty( $result['error'] ) ) {
			wp_send_json_error( array( 'message' => __( 'The database could not be read, so nothing more was imported. Try again, or ask your host to check the database.', 'ariseo' ) ), 500 );
		}
		wp_send_json_success( $result );
	}

	/**
	 * Import one batch of posts (and all terms and settings with the first batch).
	 *
	 * @param string $source    Source id.
	 * @param int    $offset    Offset.
	 * @param bool   $overwrite Replace existing AriSEO values.
	 * @return array
	 */
	public static function run( $source, $offset = 0, $overwrite = false ) {
		global $wpdb;
		$src    = self::sources()[ $source ];
		$result = array(
			'posts'    => 0,
			'terms'    => 0,
			'settings' => 0,
			'done'     => false,
			'offset'   => $offset,
		);

		if ( 0 === $offset ) {
			self::$db_failed    = false;
			$result['terms']    = self::import_terms( $source, $overwrite );
			if ( self::$db_failed ) {
				$result['error'] = __( 'Reading term data failed.', 'ariseo' );
				return $result;
			}
			$result['settings'] = self::import_settings( $source );
		}

		$keys = array_keys( $src['post'] );
		$in   = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
		$args = array_merge( $keys, array( self::BATCH, $offset ) );
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- batched admin import.
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key IN ($in) ORDER BY post_id ASC LIMIT %d OFFSET %d", $args ) );
		if ( '' !== $wpdb->last_error ) {
			// A failed read must never be reported as a finished import.
			$result['error'] = $wpdb->last_error;
			return $result;
		}

		$table_rows = array();
		$has_table  = ! empty( $src['table'] ) && self::table_exists( $wpdb->prefix . $src['table'] );
		if ( '' !== $wpdb->last_error ) {
			// The table lookup itself failed: stop rather than silently skip the table.
			$result['error'] = $wpdb->last_error;
			return $result;
		}
		if ( $has_table ) {
			$table = $wpdb->prefix . $src['table'];
			$extra = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY post_id ASC LIMIT %d OFFSET %d", $table, self::BATCH, $offset ), ARRAY_A );
			if ( '' !== $wpdb->last_error ) {
				$result['error'] = $wpdb->last_error;
				return $result;
			}
			foreach ( (array) $extra as $row ) {
				$table_rows[ (int) $row['post_id'] ] = $row;
			}
			$ids = array_unique( array_merge( array_map( 'intval', $ids ), array_keys( $table_rows ) ) );
		}
		// phpcs:enable

		foreach ( $ids as $post_id ) {
			$post_id = (int) $post_id;
			if ( ! get_post( $post_id ) ) {
				continue;
			}
			$values = array();
			foreach ( $src['post'] as $their_key => $map ) {
				self::apply_entry( $values, $map, get_post_meta( $post_id, $their_key, true ), $source );
			}
			if ( isset( $table_rows[ $post_id ] ) ) {
				self::apply_aioseo_row( $values, $table_rows[ $post_id ], $post_id );
			}
			if ( ! empty( $src['primary'] ) && empty( $values['primary_term'] ) ) {
				$primary = self::primary_term( $src['primary'], $post_id );
				if ( $primary ) {
					$values['primary_term'] = (string) $primary;
				}
			}
			if ( 'tsf' === $source && ! empty( $values['title'] ) ) {
				$values['title'] = self::tsf_title( $values['title'], '1' === (string) get_post_meta( $post_id, '_tsf_title_no_blogname', true ) );
			}
			if ( self::save( 'post', $post_id, $values, $overwrite ) ) {
				++$result['posts'];
			}
		}

		$result['offset'] = $offset + self::BATCH;
		$result['done']   = count( $ids ) < self::BATCH;
		if ( $result['done'] ) {
			$done            = get_option( 'ariseo_imported', array() );
			$done            = is_array( $done ) ? $done : array();
			$done[ $source ] = time();
			update_option( 'ariseo_imported', $done, false );
			delete_transient( 'ariseo_import_detect' );
			AriSEO_Sitemap::bump();
		}
		return $result;
	}

	/**
	 * Apply one source map entry, unpacking array-valued meta (Slim SEO, SureRank, SmartCrawl).
	 *
	 * @param array  $values Values (by reference).
	 * @param array  $map    Map entry: [ field, converter ] or [ '', 'array', [ subkey => [ field, converter ] ] ].
	 * @param mixed  $raw    Stored value.
	 * @param string $source Source id.
	 */
	private static function apply_entry( array &$values, array $map, $raw, $source ) {
		if ( '' === $raw || null === $raw || array() === $raw || false === $raw ) {
			return;
		}
		if ( 'array' === $map[1] ) {
			$raw = maybe_unserialize( $raw );
			if ( ! is_array( $raw ) ) {
				return;
			}
			foreach ( $map[2] as $sub => $sub_map ) {
				if ( isset( $raw[ $sub ] ) && '' !== $raw[ $sub ] && null !== $raw[ $sub ] ) {
					self::apply( $values, $sub_map[0], $raw[ $sub ], $sub_map[1], $source );
				}
			}
			return;
		}
		self::apply( $values, $map[0], $raw, $map[1], $source );
	}

	/**
	 * Primary term of a post in its main taxonomy, from a key pattern such as rank_math_primary_%s.
	 *
	 * @param string $pattern Meta key pattern (%s = taxonomy) or a fixed key for categories.
	 * @param int    $post_id Post ID.
	 * @return int Term ID, or 0.
	 */
	public static function primary_term( $pattern, $post_id ) {
		$tax = AriSEO_Vars::main_taxonomy( (string) get_post_type( $post_id ) );
		if ( '' === $tax ) {
			return 0;
		}
		if ( false === strpos( $pattern, '%s' ) ) {
			// SEOPress and SiteSEO only store a primary category.
			if ( 'category' !== $tax ) {
				return 0;
			}
			$key = $pattern;
		} else {
			$key = sprintf( $pattern, $tax );
		}
		$raw = get_post_meta( $post_id, $key, true );
		// Values such as 'none' or '' mean no primary term.
		if ( ! is_numeric( $raw ) || (int) $raw <= 0 ) {
			return 0;
		}
		$term = get_term( (int) $raw, $tax );
		return $term instanceof WP_Term ? (int) $term->term_id : 0;
	}

	/**
	 * The SEO Framework adds the site name to custom titles unless told not to; keep that look.
	 *
	 * @param string $title        Imported title.
	 * @param bool   $no_blogname  The post opted out of the site name.
	 * @return string
	 */
	public static function tsf_title( $title, $no_blogname ) {
		$settings = get_option( 'autodescription-site-settings', array() );
		$settings = is_array( $settings ) ? $settings : array();
		if ( $no_blogname || ! empty( $settings['title_rem_additions'] ) ) {
			return $title;
		}
		$left = isset( $settings['title_location'] ) && 'left' === $settings['title_location'];
		return $left ? '%sitename% %sep% ' . $title : $title . ' %sep% %sitename%';
	}

	/**
	 * Convert one value into our values array.
	 *
	 * @param array  $values    Values (by reference).
	 * @param string $field     Our field.
	 * @param mixed  $raw       Their value.
	 * @param string $converter Converter.
	 * @param string $source    Source id.
	 */
	private static function apply( array &$values, $field, $raw, $converter, $source ) {
		switch ( $converter ) {
			case 'vars':
				$value = self::convert_vars( (string) $raw, $source );
				break;
			case 'first':
				// "main, second, third": the first is the focus keyphrase, the rest are related keyphrases.
				$parts = array_values( array_filter( array_map( 'trim', explode( ',', (string) $raw ) ), 'strlen' ) );
				$value = (string) reset( $parts );
				if ( 'focus' === $field && count( $parts ) > 1 ) {
					$values['focus_more'] = AriSEO_Meta::sanitize_phrases( array_slice( $parts, 1 ), $value );
				}
				break;
			case 'yoast_keywords':
				// Yoast SEO Premium: [{"keyword":"…","score":…}, …] as JSON.
				$list  = json_decode( (string) $raw, true );
				$value = is_array( $list ) ? AriSEO_Meta::sanitize_phrases( array_column( array_filter( $list, 'is_array' ), 'keyword' ) ) : '';
				break;
			case 'literal':
			case 'tsf_title':
				// The SEO Framework has no variables, so the text is taken as written.
				$value = (string) $raw;
				break;
			case 'image_url':
				$url   = is_scalar( $raw ) ? trim( (string) $raw ) : '';
				$value = '' !== $url ? (string) attachment_url_to_postid( $url ) : '';
				$value = '0' === $value ? '' : $value;
				break;
			case 'bool':
				$value = ( true === $raw || 1 === $raw || in_array( (string) $raw, array( '1', 'on', 'yes', 'true' ), true ) ) ? '1' : '';
				break;
			case 'ssp_robots':
				$tokens = array_map( 'trim', explode( ',', strtolower( (string) $raw ) ) );
				if ( in_array( 'noindex', $tokens, true ) ) {
					$values['noindex'] = '1';
				}
				if ( in_array( 'nofollow', $tokens, true ) ) {
					$values['nofollow'] = '1';
				}
				return;
			case 'yoast_article_type':
				$map   = array(
					'Article'     => 'Article',
					'BlogPosting' => 'BlogPosting',
					'NewsArticle' => 'NewsArticle',
					'None'        => 'none',
				);
				$value = isset( $map[ (string) $raw ] ) ? $map[ (string) $raw ] : '';
				break;
			case 'one':
				$value = '1' === (string) $raw ? '1' : '';
				break;
			case 'on':
				$value = in_array( (string) $raw, array( 'on', '1', 'yes' ), true ) ? '1' : '';
				break;
			case 'yes':
				$value = 'yes' === (string) $raw ? '1' : '';
				break;
			case 'yoast_noindex':
				$value = '1' === (string) $raw ? '1' : ( '2' === (string) $raw ? '2' : '' );
				break;
			case 'tsf_robots':
				$value = '1' === (string) $raw ? '1' : ( '-1' === (string) $raw ? '2' : '' );
				break;
			case 'yoast_page_type':
				$value = in_array( (string) $raw, array( 'AboutPage', 'ContactPage' ), true ) ? (string) $raw : '';
				break;
			case 'rankmath_robots':
				$list = maybe_unserialize( $raw );
				$list = is_array( $list ) ? $list : array();
				// Rank Math writes ['index'] on every migrated post, so only an explicit noindex counts.
				if ( in_array( 'noindex', $list, true ) ) {
					$values['noindex'] = '1';
				}
				if ( in_array( 'nofollow', $list, true ) ) {
					$values['nofollow'] = '1';
				}
				return;
			default:
				$value = is_scalar( $raw ) ? (string) $raw : '';
		}
		if ( '' !== $value && ( ! isset( $values[ $field ] ) || '' === $values[ $field ] ) ) {
			$values[ $field ] = $value;
		}
	}

	/**
	 * Values from an All in One SEO 4 table row.
	 *
	 * @param array $values Values (by reference).
	 * @param array $row    Row.
	 */
	private static function apply_aioseo_row( array &$values, array $row, $post_id = 0 ) {
		$map = array(
			'title'          => 'title',
			'description'    => 'desc',
			'og_title'       => 'og_title',
			'og_description' => 'og_desc',
		);
		foreach ( $map as $col => $field ) {
			if ( ! empty( $row[ $col ] ) ) {
				$values[ $field ] = self::convert_vars( (string) $row[ $col ], 'aioseo' );
			}
		}
		if ( ! empty( $row['canonical_url'] ) ) {
			$values['canonical'] = (string) $row['canonical_url'];
		}
		// AIOSEO 5.0 keeps the focus keyphrase in its own column; older rows use the JSON.
		if ( ! empty( $row['focus_keyword'] ) ) {
			$values['focus'] = (string) $row['focus_keyword'];
		} elseif ( ! empty( $row['keyphrases'] ) ) {
			$kp = json_decode( (string) $row['keyphrases'], true );
			if ( is_array( $kp ) && ! empty( $kp['focus']['keyphrase'] ) ) {
				$values['focus'] = (string) $kp['focus']['keyphrase'];
			}
		}
		// Additional keyphrases (AIOSEO Pro) are in the JSON in every version.
		if ( ! empty( $row['keyphrases'] ) ) {
			$kp = json_decode( (string) $row['keyphrases'], true );
			if ( is_array( $kp ) && ! empty( $kp['additional'] ) && is_array( $kp['additional'] ) ) {
				$extra = array_column( array_filter( $kp['additional'], 'is_array' ), 'keyphrase' );
				$more  = AriSEO_Meta::sanitize_phrases( $extra, isset( $values['focus'] ) ? $values['focus'] : '' );
				if ( '' !== $more ) {
					$values['focus_more'] = $more;
				}
			}
		}
		if ( isset( $row['robots_default'] ) && '0' === (string) $row['robots_default'] ) {
			// Custom robots: noindex, or an explicit "index" when noindex is off.
			$values['noindex'] = ! empty( $row['robots_noindex'] ) ? '1' : '2';
			if ( ! empty( $row['robots_nofollow'] ) ) {
				$values['nofollow'] = '1';
			}
		}
		$custom = ! isset( $row['og_image_type'] ) || 'custom_image' === $row['og_image_type'];
		if ( $custom && ! empty( $row['og_image_custom_url'] ) ) {
			$att = attachment_url_to_postid( (string) $row['og_image_custom_url'] );
			if ( $att ) {
				$values['og_image_id'] = (string) $att;
			}
		}
		if ( ! empty( $row['primary_term'] ) && $post_id ) {
			$pt  = json_decode( (string) $row['primary_term'], true );
			$tax = AriSEO_Vars::main_taxonomy( (string) get_post_type( $post_id ) );
			if ( is_array( $pt ) && $tax && ! empty( $pt[ $tax ] ) && get_term( (int) $pt[ $tax ], $tax ) instanceof WP_Term ) {
				$values['primary_term'] = (string) (int) $pt[ $tax ];
			}
		}
	}

	/**
	 * Save values to a post or term.
	 *
	 * @param string $type      post|term.
	 * @param int    $id        Object ID.
	 * @param array  $values    Values.
	 * @param bool   $overwrite Replace existing.
	 * @return bool Whether anything was written.
	 */
	private static function save( $type, $id, array $values, $overwrite ) {
		$written = false;
		$allowed = 'term' === $type ? array_flip( AriSEO_Meta::term_fields() ) : AriSEO_Meta::fields();
		// Related keyphrases belong with the focus keyphrase: a post that keeps its own focus keyphrase keeps its own list too.
		if ( 'post' === $type && ! $overwrite && '' !== AriSEO_Meta::post( $id, 'focus' ) ) {
			unset( $values['focus_more'] );
		}
		// A new focus keyphrase replaces the old related keyphrases, even when the source has none.
		if ( 'post' === $type && $overwrite && ! empty( $values['focus'] ) && empty( $values['focus_more'] ) ) {
			AriSEO_Meta::save_post_field( $id, 'focus_more', '' );
		}
		foreach ( $values as $field => $value ) {
			if ( ! isset( $allowed[ $field ] ) || '' === (string) $value ) {
				continue;
			}
			$current = 'term' === $type ? AriSEO_Meta::term( $id, $field ) : AriSEO_Meta::post( $id, $field );
			if ( '' !== $current && ! $overwrite ) {
				continue;
			}
			if ( 'term' === $type ) {
				AriSEO_Meta::save_term_field( $id, $field, $value );
			} else {
				AriSEO_Meta::save_post_field( $id, $field, $value );
			}
			$written = true;
		}
		return $written;
	}

	/**
	 * Term data from a source: term_id => values.
	 *
	 * @param string $source Source.
	 * @return array
	 */
	public static function term_data( $source ) {
		global $wpdb;
		$out = array();
		$src = self::sources()[ $source ];

		if ( 'yoast_option' === $src['term'] ) {
			$option = get_option( 'wpseo_taxonomy_meta', array() );
			if ( ! is_array( $option ) ) {
				return $out;
			}
			foreach ( $option as $taxonomy => $terms ) {
				if ( ! is_array( $terms ) ) {
					continue;
				}
				foreach ( $terms as $term_id => $data ) {
					if ( ! is_array( $data ) ) {
						continue;
					}
					$v = array();
					$m = array(
						'wpseo_title'                => 'title',
						'wpseo_desc'                 => 'desc',
						'wpseo_focuskw'              => 'focus',
						'wpseo_canonical'            => 'canonical',
						'wpseo_opengraph-title'      => 'og_title',
						'wpseo_opengraph-description' => 'og_desc',
						'wpseo_opengraph-image-id'   => 'og_image_id',
						'wpseo_bctitle'              => 'bc_title',
					);
					foreach ( $m as $their => $ours ) {
						if ( ! empty( $data[ $their ] ) ) {
							$v[ $ours ] = in_array( $ours, array( 'title', 'desc', 'og_title', 'og_desc' ), true ) ? self::convert_vars( (string) $data[ $their ], 'yoast' ) : (string) $data[ $their ];
						}
					}
					if ( isset( $data['wpseo_noindex'] ) ) {
						if ( 'noindex' === $data['wpseo_noindex'] ) {
							$v['noindex'] = '1';
						} elseif ( 'index' === $data['wpseo_noindex'] ) {
							$v['noindex'] = '2';
						}
					}
					if ( $v ) {
						$out[ (int) $term_id ] = $v;
					}
				}
			}
			return $out;
		}

		if ( 'termmeta' === $src['term'] ) {
			$keys = array();
			foreach ( $src['post'] as $their => $map ) {
				$keys[] = $their;
			}
			$in = implode( ',', array_fill( 0, count( $keys ), '%s' ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- admin import.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT term_id, meta_key, meta_value FROM {$wpdb->termmeta} WHERE meta_key IN ($in) AND meta_value <> ''", $keys ), ARRAY_A );
			if ( '' !== $wpdb->last_error ) {
				self::$db_failed = true;
			}
			foreach ( (array) $rows as $row ) {
				$map = $src['post'][ $row['meta_key'] ];
				$tid = (int) $row['term_id'];
				if ( ! isset( $out[ $tid ] ) ) {
					$out[ $tid ] = array();
				}
				self::apply_entry( $out[ $tid ], $map, $row['meta_value'], $source );
			}
			return array_filter( $out );
		}

		if ( 'smartcrawl_option' === $src['term'] ) {
			$option = get_option( 'wds_taxonomy_meta', array() );
			foreach ( is_array( $option ) ? $option : array() as $terms ) {
				foreach ( is_array( $terms ) ? $terms : array() as $term_id => $data ) {
					if ( ! is_array( $data ) ) {
						continue;
					}
					$v = array();
					foreach ( array(
						'wds_title'     => array( 'title', 'vars' ),
						'wds_desc'      => array( 'desc', 'vars' ),
						'wds_canonical' => array( 'canonical', '' ),
						'wds_noindex'   => array( 'noindex', 'bool' ),
						'wds_nofollow'  => array( 'nofollow', 'bool' ),
					) as $their => $map ) {
						self::apply_entry( $v, $map, isset( $data[ $their ] ) ? $data[ $their ] : '', $source );
					}
					if ( $v ) {
						$out[ (int) $term_id ] = $v;
					}
				}
			}
			return $out;
		}

		if ( 'tsf_termmeta' === $src['term'] ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- admin import.
			$rows = $wpdb->get_results( "SELECT term_id, meta_value FROM {$wpdb->termmeta} WHERE meta_key = 'autodescription-term-settings'", ARRAY_A );
			if ( '' !== $wpdb->last_error ) {
				self::$db_failed = true;
			}
			foreach ( (array) $rows as $row ) {
				$data = maybe_unserialize( $row['meta_value'] );
				if ( ! is_array( $data ) ) {
					continue;
				}
				$v = array();
				foreach ( array(
					'description'    => 'desc',
					'canonical'      => 'canonical',
					'og_title'       => 'og_title',
					'og_description' => 'og_desc',
					'social_image_id' => 'og_image_id',
				) as $their => $ours ) {
					if ( ! empty( $data[ $their ] ) ) {
						$v[ $ours ] = (string) $data[ $their ];
					}
				}
				if ( ! empty( $data['doctitle'] ) ) {
					$v['title'] = self::tsf_title( (string) $data['doctitle'], ! empty( $data['title_no_blog_name'] ) );
				}
				if ( empty( $v['og_image_id'] ) && ! empty( $data['social_image_url'] ) ) {
					$att = attachment_url_to_postid( (string) $data['social_image_url'] );
					if ( $att ) {
						$v['og_image_id'] = (string) $att;
					}
				}
				if ( isset( $data['noindex'] ) && 1 === (int) $data['noindex'] ) {
					$v['noindex'] = '1';
				} elseif ( isset( $data['noindex'] ) && -1 === (int) $data['noindex'] ) {
					$v['noindex'] = '2';
				}
				if ( isset( $data['nofollow'] ) && 1 === (int) $data['nofollow'] ) {
					$v['nofollow'] = '1';
				}
				if ( $v ) {
					$out[ (int) $row['term_id'] ] = $v;
				}
			}
		}
		return $out;
	}

	/**
	 * Import term data.
	 *
	 * @param string $source    Source.
	 * @param bool   $overwrite Replace existing.
	 * @return int Terms written.
	 */
	private static function import_terms( $source, $overwrite ) {
		$count = 0;
		foreach ( self::term_data( $source ) as $term_id => $values ) {
			if ( ! get_term( $term_id ) ) {
				continue;
			}
			if ( self::save( 'term', $term_id, $values, $overwrite ) ) {
				++$count;
			}
		}
		return $count;
	}

	/**
	 * Copy site settings that AriSEO leaves empty: verification codes, social profiles, separator.
	 *
	 * @param string $source Source.
	 * @return int Settings filled.
	 */
	public static function import_settings( $source ) {
		$found = array();
		if ( 'yoast' === $source ) {
			$wpseo  = (array) get_option( 'wpseo', array() );
			$titles = (array) get_option( 'wpseo_titles', array() );
			$social = (array) get_option( 'wpseo_social', array() );
			$found  = array(
				'verify_google'    => isset( $wpseo['googleverify'] ) ? $wpseo['googleverify'] : '',
				'verify_bing'      => isset( $wpseo['msverify'] ) ? $wpseo['msverify'] : '',
				'verify_yandex'    => isset( $wpseo['yandexverify'] ) ? $wpseo['yandexverify'] : '',
				'verify_baidu'     => isset( $wpseo['baiduverify'] ) ? $wpseo['baiduverify'] : '',
				'verify_pinterest' => isset( $social['pinterestverify'] ) ? $social['pinterestverify'] : '',
				'twitter_site'     => isset( $social['twitter_site'] ) ? $social['twitter_site'] : '',
				'org_name'         => isset( $titles['company_name'] ) ? $titles['company_name'] : '',
				'org_logo_id'      => isset( $titles['company_logo_id'] ) ? $titles['company_logo_id'] : 0,
			);
			$profiles = array();
			if ( ! empty( $social['facebook_site'] ) ) {
				$profiles[] = $social['facebook_site'];
			}
			if ( ! empty( $social['other_social_urls'] ) && is_array( $social['other_social_urls'] ) ) {
				$profiles = array_merge( $profiles, $social['other_social_urls'] );
			}
			$found['social_profiles'] = implode( "\n", $profiles );
			$seps                     = array(
				'sc-dash'   => '-',
				'sc-ndash'  => '–',
				'sc-mdash'  => '—',
				'sc-middot' => '·',
				'sc-bull'   => '•',
				'sc-pipe'   => '|',
				'sc-raquo'  => '»',
				'sc-tilde'  => '~',
			);
			if ( isset( $titles['separator'], $seps[ $titles['separator'] ] ) ) {
				$found['separator'] = $seps[ $titles['separator'] ];
			}
			$found['strip_category_base'] = ! empty( $titles['stripcategorybase'] ) ? '1' : '';
		} elseif ( 'rankmath' === $source ) {
			$general = (array) get_option( 'rank-math-options-general', array() );
			$titles  = (array) get_option( 'rank-math-options-titles', array() );
			$found   = array(
				'verify_google'    => isset( $general['google_verify'] ) ? $general['google_verify'] : '',
				'verify_bing'      => isset( $general['bing_verify'] ) ? $general['bing_verify'] : '',
				'verify_yandex'    => isset( $general['yandex_verify'] ) ? $general['yandex_verify'] : '',
				'verify_baidu'     => isset( $general['baidu_verify'] ) ? $general['baidu_verify'] : '',
				'verify_pinterest' => isset( $general['pinterest_verify'] ) ? $general['pinterest_verify'] : '',
				'twitter_site'     => isset( $titles['twitter_author_names'] ) ? $titles['twitter_author_names'] : '',
				'org_name'         => isset( $titles['knowledgegraph_name'] ) ? $titles['knowledgegraph_name'] : '',
				'separator'        => isset( $titles['title_separator'] ) ? html_entity_decode( (string) $titles['title_separator'], ENT_QUOTES, 'UTF-8' ) : '',
			);
			$profiles = array();
			if ( ! empty( $titles['social_url_facebook'] ) ) {
				$profiles[] = $titles['social_url_facebook'];
			}
			if ( ! empty( $titles['social_additional_profiles'] ) ) {
				$profiles = array_merge( $profiles, preg_split( '/[\r\n]+/', (string) $titles['social_additional_profiles'] ) );
			}
			$found['social_profiles'] = implode( "\n", array_filter( array_map( 'trim', $profiles ) ) );
			if ( ! empty( $titles['knowledgegraph_logo_id'] ) ) {
				$found['org_logo_id'] = $titles['knowledgegraph_logo_id'];
			}
			$found = array_merge( $found, self::rankmath_local( $titles ) );
			$found['strip_category_base'] = isset( $general['strip_category_base'] ) && 'on' === $general['strip_category_base'] ? '1' : '';
		} elseif ( 'seopress' === $source || 'siteseo' === $source ) {
			$p      = $source;
			$adv    = (array) get_option( $p . '_advanced_option_name', array() );
			$social = (array) get_option( $p . '_social_option_name', array() );
			$titles = (array) get_option( $p . '_titles_option_name', array() );
			$get    = function ( $arr, $key ) {
				return isset( $arr[ $key ] ) && is_scalar( $arr[ $key ] ) ? (string) $arr[ $key ] : '';
			};
			$found  = array(
				'verify_google'    => $get( $adv, $p . '_advanced_advanced_google' ),
				'verify_bing'      => $get( $adv, $p . '_advanced_advanced_bing' ),
				'verify_yandex'    => $get( $adv, $p . '_advanced_advanced_yandex' ),
				'verify_pinterest' => $get( $adv, $p . '_advanced_advanced_pinterest' ),
				'verify_baidu'     => $get( $adv, $p . '_advanced_advanced_baidu' ),
				'org_name'         => $get( $social, $p . '_social_knowledge_name' ),
				'org_logo_id'      => attachment_url_to_postid( $get( $social, $p . '_social_knowledge_img' ) ),
				'twitter_site'     => $get( $social, $p . '_social_accounts_twitter' ),
				'separator'        => html_entity_decode( $get( $titles, $p . '_titles_sep' ), ENT_QUOTES, 'UTF-8' ),
			);
			$profiles = array();
			foreach ( array( 'facebook', 'instagram', 'youtube', 'linkedin', 'pinterest' ) as $net ) {
				$profiles[] = $get( $social, $p . '_social_accounts_' . $net );
			}
			$profiles                 = array_merge( $profiles, preg_split( '/[\r\n]+/', $get( $social, $p . '_social_accounts_extra' ) ) );
			$found['social_profiles'] = implode( "\n", array_filter( array_map( 'trim', $profiles ) ) );
			$found['strip_category_base'] = '' !== $get( $adv, $p . '_advanced_advanced_category_url' ) ? '1' : '';
		} elseif ( 'aioseo' === $source ) {
			$opts  = json_decode( (string) get_option( 'aioseo_options', '' ), true );
			$opts  = is_array( $opts ) ? $opts : array();
			$dig   = function ( $path ) use ( $opts ) {
				$node = $opts;
				foreach ( explode( '.', $path ) as $part ) {
					if ( ! is_array( $node ) || ! isset( $node[ $part ] ) ) {
						return '';
					}
					$node = $node[ $part ];
				}
				return is_scalar( $node ) ? (string) $node : '';
			};
			$found = array(
				'verify_google'    => $dig( 'webmasterTools.google' ),
				'verify_bing'      => $dig( 'webmasterTools.bing' ),
				'verify_yandex'    => $dig( 'webmasterTools.yandex' ),
				'verify_baidu'     => $dig( 'webmasterTools.baidu' ),
				'verify_pinterest' => $dig( 'webmasterTools.pinterest' ),
				'separator'        => html_entity_decode( $dig( 'searchAppearance.global.separator' ), ENT_QUOTES, 'UTF-8' ),
				'org_name'         => $dig( 'searchAppearance.global.schema.organizationName' ),
				'org_logo_id'      => attachment_url_to_postid( $dig( 'searchAppearance.global.schema.organizationLogo' ) ),
			);
			$urls     = isset( $opts['social']['profiles']['urls'] ) && is_array( $opts['social']['profiles']['urls'] ) ? $opts['social']['profiles']['urls'] : array();
			$profiles = array_filter( array_map( 'strval', array_filter( $urls, 'is_scalar' ) ) );
			$extra    = $dig( 'social.profiles.additionalUrls' );
			$found['social_profiles'] = implode( "\n", array_filter( array_map( 'trim', array_merge( $profiles, preg_split( '/[\r\n]+/', $extra ) ) ) ) );
		} elseif ( 'tsf' === $source ) {
			$set   = (array) get_option( 'autodescription-site-settings', array() );
			$get   = function ( $key ) use ( $set ) {
				return isset( $set[ $key ] ) && is_scalar( $set[ $key ] ) ? (string) $set[ $key ] : '';
			};
			$seps  = array(
				'hyphen' => '-',
				'dash'   => '-',
				'pipe'   => '|',
				'ndash'  => '–',
				'mdash'  => '—',
				'bull'   => '•',
				'middot' => '·',
				'raquo'  => '»',
			);
			$found = array(
				'verify_google'    => $get( 'google_verification' ),
				'verify_bing'      => $get( 'bing_verification' ),
				'verify_yandex'    => $get( 'yandex_verification' ),
				'verify_baidu'     => $get( 'baidu_verification' ),
				'verify_pinterest' => $get( 'pint_verification' ),
				'twitter_site'     => $get( 'twitter_site' ),
				'org_name'         => $get( 'knowledge_name' ),
				'org_logo_id'      => $get( 'knowledge_logo_id' ),
				'separator'        => isset( $seps[ $get( 'title_separator' ) ] ) ? $seps[ $get( 'title_separator' ) ] : '',
			);
			$profiles = array();
			foreach ( array( 'facebook', 'twitter', 'instagram', 'youtube', 'linkedin', 'pinterest', 'tiktok', 'soundcloud', 'tumblr' ) as $net ) {
				$profiles[] = $get( 'knowledge_' . $net );
			}
			$found['social_profiles'] = implode( "\n", array_filter( array_map( 'trim', $profiles ) ) );
		}

		$saved   = AriSEO_Options::saved();
		$updates = array();
		foreach ( $found as $key => $value ) {
			$value = is_scalar( $value ) ? trim( (string) $value ) : '';
			if ( '' === $value || '0' === $value ) {
				continue;
			}
			if ( 'separator' === $key && ! in_array( $value, AriSEO_Options::separators(), true ) ) {
				continue;
			}
			if ( ! empty( $saved[ $key ] ) && ( 'separator' !== $key ) ) {
				continue;
			}
			if ( 'separator' === $key && isset( $saved['separator'] ) ) {
				continue;
			}
			$updates[ $key ] = 'org_logo_id' === $key ? absint( $value ) : AriSEO_Meta::sanitize_template( $value, true );
		}
		if ( isset( $updates['strip_category_base'] ) ) {
			$updates['strip_category_base'] = 1;
			update_option( 'ariseo_flush_rules', 1, false );
		}
		if ( $updates ) {
			AriSEO_Options::update( $updates );
		}
		return count( $updates );
	}

	/**
	 * Rank Math Local SEO settings as AriSEO local business settings.
	 *
	 * @param array $titles The rank-math-options-titles option.
	 * @return array AriSEO settings.
	 */
	public static function rankmath_local( array $titles ) {
		$out  = array();
		$type = isset( $titles['local_business_type'] ) ? (string) $titles['local_business_type'] : '';
		$kind = isset( $titles['knowledgegraph_type'] ) ? (string) $titles['knowledgegraph_type'] : '';
		if ( 'person' === $kind ) {
			$out['kg_type'] = 'person';
			return $out;
		}
		if ( '' === $type || 'Organization' === $type ) {
			return $out;
		}
		$out['local_enabled'] = '1';
		$out['local_type']    = array_key_exists( $type, AriSEO_Options::local_types() ) ? $type : 'LocalBusiness';

		$address = isset( $titles['local_address'] ) && is_array( $titles['local_address'] ) ? $titles['local_address'] : array();
		foreach ( array(
			'streetAddress'   => 'local_street',
			'addressLocality' => 'local_city',
			'addressRegion'   => 'local_region',
			'postalCode'      => 'local_postcode',
			'addressCountry'  => 'local_country',
		) as $their => $ours ) {
			if ( ! empty( $address[ $their ] ) && is_scalar( $address[ $their ] ) ) {
				$out[ $ours ] = (string) $address[ $their ];
			}
		}
		if ( ! empty( $titles['phone_numbers'] ) && is_array( $titles['phone_numbers'] ) ) {
			$first = reset( $titles['phone_numbers'] );
			if ( is_array( $first ) && ! empty( $first['number'] ) ) {
				$out['local_phone'] = (string) $first['number'];
			}
		}
		if ( ! empty( $titles['price_range'] ) ) {
			$out['local_price'] = (string) $titles['price_range'];
		}
		if ( ! empty( $titles['email'] ) && is_email( (string) $titles['email'] ) ) {
			$out['local_email'] = (string) $titles['email'];
		}
		if ( ! empty( $titles['geo'] ) && preg_match( '/^\s*(-?[\d.]+)\s*,\s*(-?[\d.]+)\s*$/', (string) $titles['geo'], $m ) ) {
			$out['local_lat'] = $m[1];
			$out['local_lng'] = $m[2];
		}
		if ( ! empty( $titles['opening_hours'] ) && is_array( $titles['opening_hours'] ) ) {
			$lines = array();
			foreach ( $titles['opening_hours'] as $slot ) {
				if ( ! is_array( $slot ) || empty( $slot['day'] ) || empty( $slot['time'] ) ) {
					continue;
				}
				$time = str_replace( ' ', '', (string) $slot['time'] );
				if ( preg_match( '/^\d{1,2}[:.]\d{2}-\d{1,2}[:.]\d{2}$/', $time ) ) {
					$lines[] = substr( (string) $slot['day'], 0, 2 ) . ' ' . $time;
				}
			}
			if ( $lines ) {
				$out['local_hours'] = implode( "\n", $lines );
			}
		}
		return $out;
	}

	/**
	 * Convert another plugin's template variables to AriSEO variables.
	 *
	 * @param string $text   Text.
	 * @param string $source Source.
	 * @return string
	 */
	public static function convert_vars( $text, $source ) {
		$text = (string) $text;
		if ( 'aioseo' === $source ) {
			$map  = array(
				'post_title'      => '%title%',
				'separator_sa'    => '%sep%',
				'site_title'      => '%sitename%',
				'tagline'         => '%tagline%',
				'post_excerpt'    => '%excerpt%',
				'post_content'    => '%excerpt%',
				'category_title'  => '%term%',
				'taxonomy_title'  => '%term%',
				'categories'      => '%categories%',
				'author_name'     => '%author%',
				'author_first_name' => '%author%',
				'current_year'    => '%currentyear%',
				'current_month'   => '%currentmonth%',
				'post_date'       => '%date%',
				'page_number'     => '%page%',
				'permalink'       => '',
				'search_term'     => '%searchphrase%',
				'parent_title'    => '%parent_title%',
			);
			$text = preg_replace_callback(
				'/#custom_field-([A-Za-z0-9_\-]+)/',
				function ( $m ) {
					return '%cf_' . sanitize_key( $m[1] ) . '%';
				},
				$text
			);
			$map['post_excerpt_only'] = '%excerpt_only%';
			$map['tag_title']         = '%term%';
			$map['post_tags']         = '%tags%';
			// Unknown AIOSEO tags are dropped rather than printed as text.
			return preg_replace_callback(
				'/#([a-z][a-z_]*)/',
				function ( $m ) use ( $map ) {
					return isset( $map[ $m[1] ] ) ? $map[ $m[1] ] : '';
				},
				$text
			);
		}

		if ( 'slimseo' === $source ) {
			// Slim SEO uses Twig-like {{ post.title }} placeholders.
			$twig = array(
				'post.title'       => '%title%',
				'post.excerpt'     => '%excerpt%',
				'post.content'     => '%excerpt%',
				'post.date'        => '%date%',
				'post.modified'    => '%modified%',
				'post.categories'  => '%categories%',
				'post.tags'        => '%tags%',
				'post.author'      => '%author%',
				'term.name'        => '%term%',
				'term.description' => '%term_description%',
				'author.display_name' => '%author%',
				'site.title'       => '%sitename%',
				'site.description' => '%tagline%',
				'sep'              => '%sep%',
				'page'             => '%page%',
				'current.year'     => '%currentyear%',
			);
			return preg_replace_callback(
				'/\{\{\s*([a-z_.]+)\s*\}\}/',
				function ( $m ) use ( $twig ) {
					return isset( $twig[ $m[1] ] ) ? $twig[ $m[1] ] : '';
				},
				$text
			);
		}

		if ( 'ssp' === $source ) {
			// SEO Simple Pack uses %_name_% placeholders.
			$ssp = array(
				'site_title'       => '%sitename%',
				'tagline'          => '%tagline%',
				'sep'              => '%sep%',
				'page_title'       => '%title%',
				'page_contents'    => '%excerpt%',
				'term_name'        => '%term%',
				'term_description' => '%term_description%',
				'cat_name'         => '%term%',
				'tag_name'         => '%term%',
				'tax_name'         => '%term%',
				'author_name'      => '%author%',
				'date'             => '%date%',
				'post_type'        => '%pt_single%',
				'search_phrase'    => '%searchphrase%',
				'page'             => '%page%',
			);
			return preg_replace_callback(
				'/%_([a-z_]+?)_%/',
				function ( $m ) use ( $ssp ) {
					return isset( $ssp[ $m[1] ] ) ? $ssp[ $m[1] ] : '';
				},
				$text
			);
		}

		// Yoast, SEOPress, SiteSEO and SmartCrawl use %%var%%; Rank Math and SureRank use %var%.
		$text = preg_replace( '/%%([a-zA-Z0-9_\-]+)%%/', '%$1%', $text );
		$map  = array(
			'sitedesc'         => 'tagline',
			'sitetitle'        => 'sitename',
			'post_title'       => 'title',
			'post_excerpt'     => 'excerpt',
			'excerpt_only'     => 'excerpt_only',
			'primary_category' => 'category',
			'_category_title'  => 'category',
			'post_category'    => 'category',
			'term_title'       => 'term',
			'category_title'   => 'term',
			'tag_title'        => 'term',
			'name'             => 'author',
			'post_author'      => 'author',
			'author_bio'       => 'author_bio',
			'user_description' => 'author_bio',
			'search_query'     => 'searchphrase',
			'search_keywords'  => 'searchphrase',
			'current_year'     => 'currentyear',
			'currentyear'      => 'currentyear',
			'current_month'    => 'currentmonth',
			'currentmonth'     => 'currentmonth',
			'post_date'        => 'date',
			'post_modified_date' => 'modified',
			'pagenumber'       => 'pagenumber',
			'pagetotal'        => 'pagetotal',
			'current_pagination' => 'page',
			'category_description' => 'term_description',
			'_category_description' => 'term_description',
			'tag_description'  => 'term_description',
			'term_description' => 'term_description',
			'currentdate'      => 'currentdate',
			'current_date'     => 'currentdate',
			'site_name'        => 'sitename',
			'site_description' => 'tagline',
			'separator'        => 'sep',
			'page'             => 'page',
			'tag'              => 'tags',
			'post_tag'         => 'tags',
			'tags'             => 'tags',
			'cpt_plural'       => 'pt_plural',
			'archive_title'    => 'term',
			'org_name'         => 'sitename',
			'parent_title'     => 'parent_title',
			'focuskw'          => 'focuskw',
			'target_keyword'   => 'focuskw',
		);
		$text = preg_replace_callback(
			'/%([a-zA-Z0-9_\-]+)(?:\(([^)]*)\))?%/',
			function ( $m ) use ( $map ) {
				$name = $m[1];
				if ( ( 'customfield' === $name || 'cf' === $name ) && ! empty( $m[2] ) ) {
					return '%cf_' . sanitize_key( $m[2] ) . '%';
				}
				if ( 0 === strpos( $name, 'cf_' ) || 0 === strpos( $name, '_cf_' ) ) {
					return '%cf_' . sanitize_key( ltrim( substr( $name, strpos( $name, 'cf_' ) + 3 ), '_' ) ) . '%';
				}
				if ( isset( $map[ $name ] ) ) {
					return '%' . $map[ $name ] . '%';
				}
				return '%' . $name . '%';
			},
			$text
		);
		return $text;
	}
}
