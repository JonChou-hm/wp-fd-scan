<?php
/**
 * Head data for headless front ends (Next.js, Astro, Nuxt, Faust and others).
 *
 * Three ways in, all off until "Headless sites" is switched on in General:
 * - GET /wp-json/ariseo/v1/head?url=… for any address on the site;
 * - an `ariseo_head` field on posts, pages and terms in the REST API;
 * - an `ariseo` field on WPGraphQL content nodes and terms, plus `ariseoHead(url:)`.
 *
 * Every answer is built by running the same query WordPress would run for that
 * address, so it matches what the theme would print, byte for byte.
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Headless output.
 */
class AriSEO_Headless {

	/**
	 * REST namespace.
	 */
	const NS = 'ariseo/v1';

	/**
	 * Category-base redirect seen while rendering, if any.
	 *
	 * @var string|null
	 */
	private static $category_redirect = null;

	/**
	 * Hooks.
	 */
	public static function init() {
		if ( ! AriSEO_Options::get( 'headless_enabled' ) ) {
			return;
		}
		add_action( 'rest_api_init', array( __CLASS__, 'register_rest' ) );
		add_action( 'graphql_register_types', array( __CLASS__, 'register_graphql' ) );
	}

	/* ------------------------------------------------------------------ */
	/* Building the head                                                  */
	/* ------------------------------------------------------------------ */

	/**
	 * Head data for one address on this site.
	 *
	 * @param string $url Full URL on this site, or a path such as /about/.
	 * @return array|WP_Error {
	 *     @type string     $url         Address the data is for.
	 *     @type int        $status      200, 404, 410, 451, or a redirect code.
	 *     @type string     $redirect    Where a redirect points ('' when none).
	 *     @type string     $title       Document title.
	 *     @type string     $description Meta description.
	 *     @type string     $canonical   Canonical URL.
	 *     @type string     $robots      Robots directives, comma separated.
	 *     @type array      $tags        Meta and link tags as attribute lists (`_tag` is "link" or absent for meta).
	 *     @type array|null $schema      JSON-LD object, or null when schema is off.
	 *     @type array      $breadcrumbs List of [ name, url ].
	 *     @type string     $html        Everything above as HTML for <head>.
	 * }
	 */
	public static function for_url( $url ) {
		if ( ! AriSEO_Compat::output_enabled() ) {
			return new WP_Error( 'ariseo_paused', __( 'AriSEO output is paused while another SEO plugin is active.', 'ariseo' ), array( 'status' => 409 ) );
		}
		$url = self::absolute( $url );
		if ( '' === $url ) {
			return new WP_Error( 'ariseo_bad_url', __( 'The address must be on this site.', 'ariseo' ), array( 'status' => 400 ) );
		}

		$redirect = self::redirect_rule( $url );
		if ( $redirect ) {
			return $redirect;
		}

		$saved = self::swap_in( $url );
		try {
			$data = self::render( $url );
		} finally {
			self::swap_out( $saved );
		}
		/**
		 * Filter the head data sent to headless front ends.
		 *
		 * @param array  $data Head data.
		 * @param string $url  Address.
		 */
		return apply_filters( 'ariseo_headless_head', $data, $url );
	}

	/**
	 * Turn a path or URL into a full URL on this site, or '' when it is elsewhere.
	 *
	 * @param string $url URL or path.
	 * @return string
	 */
	public static function absolute( $url ) {
		$url = trim( (string) $url );
		if ( '' === $url || preg_match( '/[\x00-\x1f\x7f]/', $url ) ) {
			return '';
		}
		if ( '/' === $url[0] && ( ! isset( $url[1] ) || '/' !== $url[1] ) ) {
			$base = wp_parse_url( home_url( '/' ) );
			$path = isset( $base['path'] ) ? $base['path'] : '/';
			// A path already inside a sub-folder install keeps its folder.
			if ( '/' !== $path && 0 === strpos( $url, rtrim( $path, '/' ) . '/' ) ) {
				$url = substr( $url, strlen( rtrim( $path, '/' ) ) );
			}
			$url = home_url( $url );
		}
		$parts = wp_parse_url( $url );
		if ( empty( $parts['host'] ) || empty( $parts['scheme'] ) || ! in_array( strtolower( $parts['scheme'] ), array( 'http', 'https' ), true ) ) {
			return '';
		}
		$hosts = array( strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) ) );
		foreach ( AriSEO_Multilingual::home_urls() as $home ) {
			$hosts[] = strtolower( (string) wp_parse_url( $home, PHP_URL_HOST ) );
		}
		return in_array( strtolower( $parts['host'] ), $hosts, true ) ? $url : '';
	}

	/**
	 * An AriSEO redirect rule for this address, as head data.
	 *
	 * @param string $url URL.
	 * @return array|null
	 */
	private static function redirect_rule( $url ) {
		if ( ! AriSEO_Options::get( 'redirects_enabled' ) ) {
			return null;
		}
		$path  = AriSEO_Redirects::normalize( $url );
		$query = AriSEO_Redirects::normalize_query( (string) wp_parse_url( $url, PHP_URL_QUERY ) );
		$row   = '' !== $path ? AriSEO_Redirects::find( $path, $query ) : null;
		if ( ! $row ) {
			return null;
		}
		$by_query = false !== strpos( (string) $row['source'], '?' );
		$code = (int) $row['code'];
		if ( 410 === $code || 451 === $code ) {
			return self::empty_data( $url, $code, '' );
		}
		$target = AriSEO_Redirects::target_url( $row['target'] );
		if ( '' === $target || ( $by_query ? AriSEO_Redirects::source_key( $target ) === $row['source'] : AriSEO_Redirects::normalize( $target ) === $path ) ) {
			return null;
		}
		return self::empty_data( $url, in_array( $code, array( 301, 302, 307, 308 ), true ) ? $code : 301, $target );
	}

	/**
	 * Data for an address that has no page of its own.
	 *
	 * @param string $url      URL.
	 * @param int    $status   HTTP status.
	 * @param string $redirect Redirect target.
	 * @return array
	 */
	private static function empty_data( $url, $status, $redirect ) {
		return array(
			'url'         => $url,
			'status'      => $status,
			'redirect'    => $redirect,
			'title'       => '',
			'description' => '',
			'canonical'   => '',
			'robots'      => '',
			'tags'        => array(),
			'schema'      => null,
			'breadcrumbs' => array(),
			'html'        => '',
		);
	}

	/**
	 * Point WordPress at another address, the way a front-end request would.
	 *
	 * @param string $url URL.
	 * @return array Saved state for swap_out().
	 */
	private static function swap_in( $url ) {
		global $wp, $wp_query, $wp_the_query, $post;
		// phpcs:disable WordPress.Security.NonceVerification.Recommended, WordPress.WP.GlobalVariablesOverride.Prohibited -- read-only simulation of a page view; restored in swap_out().
		$saved = array(
			'wp'        => $wp,
			'query'     => $wp_query,
			'the_query' => $wp_the_query,
			'post'      => $post,
			'get'       => $_GET,
			'uri'       => isset( $_SERVER['REQUEST_URI'] ) ? $_SERVER['REQUEST_URI'] : null, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- restored as it was.
			'qs'        => isset( $_SERVER['QUERY_STRING'] ) ? $_SERVER['QUERY_STRING'] : null, // phpcs:ignore WordPress.Security.ValidatedSanitizedInput -- restored as it was.
		);
		$parts = wp_parse_url( $url );
		$query = isset( $parts['query'] ) ? (string) $parts['query'] : '';
		$path  = isset( $parts['path'] ) ? (string) $parts['path'] : '/';
		// The path is relative to the host, so a sub-folder install keeps its folder in REQUEST_URI.
		$_SERVER['REQUEST_URI']  = $path . ( '' !== $query ? '?' . $query : '' );
		$_SERVER['QUERY_STRING'] = $query;
		$get                     = array();
		wp_parse_str( $query, $get );
		$_GET = $get;
		// phpcs:enable

		$wp_query     = new WP_Query();
		$wp_the_query = $wp_query;
		$wp           = new WP();

		self::$category_redirect = null;
		$saved['permalinks'] = false !== has_filter( 'request', array( 'AriSEO_Permalinks', 'request' ) );
		remove_filter( 'request', array( 'AriSEO_Permalinks', 'request' ) );
		add_filter( 'request', array( __CLASS__, 'catch_category_redirect' ), 0 );
		AriSEO_Context::reset();
		AriSEO_Breadcrumbs::reset();
		return $saved;
	}

	/**
	 * Put the real request back.
	 *
	 * @param array $saved State from swap_in().
	 */
	private static function swap_out( $saved ) {
		global $wp, $wp_query, $wp_the_query, $post;
		// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- restoring the values saved in swap_in().
		$wp           = $saved['wp'];
		$wp_query     = $saved['query'];
		$wp_the_query = $saved['the_query'];
		$post         = $saved['post'];
		$_GET         = $saved['get'];
		if ( null === $saved['uri'] ) {
			unset( $_SERVER['REQUEST_URI'] );
		} else {
			$_SERVER['REQUEST_URI'] = $saved['uri'];
		}
		if ( null === $saved['qs'] ) {
			unset( $_SERVER['QUERY_STRING'] );
		} else {
			$_SERVER['QUERY_STRING'] = $saved['qs'];
		}
		// phpcs:enable
		remove_filter( 'request', array( __CLASS__, 'catch_category_redirect' ), 0 );
		if ( $saved['permalinks'] ) {
			add_filter( 'request', array( 'AriSEO_Permalinks', 'request' ) );
		}
		AriSEO_Context::reset();
		AriSEO_Breadcrumbs::reset();
		if ( $post instanceof WP_Post ) {
			setup_postdata( $post );
		}
	}

	/**
	 * Note an old /category/… address instead of redirecting the API request.
	 *
	 * @param array $query_vars Parsed request.
	 * @return array
	 */
	public static function catch_category_redirect( $query_vars ) {
		$target = AriSEO_Permalinks::redirect_target( $query_vars );
		if ( null !== $target ) {
			self::$category_redirect = $target;
		}
		unset( $query_vars[ AriSEO_Permalinks::REDIRECT_VAR ] );
		return $query_vars;
	}

	/**
	 * Run the query for the swapped-in address and collect the head.
	 *
	 * @param string $url URL.
	 * @return array
	 */
	private static function render( $url ) {
		global $wp;
		$wp->parse_request();
		if ( null !== self::$category_redirect ) {
			return self::empty_data( $url, 301, self::$category_redirect );
		}
		$wp->query_posts();
		$wp->handle_404();
		$wp->register_globals();

		// Front-end filters are added on the `wp` action, which an API request never reaches.
		if ( false === has_filter( 'pre_get_document_title', array( 'AriSEO_Head', 'document_title' ) ) ) {
			AriSEO_Head::init();
		}

		$ctx    = AriSEO_Context::current();
		$robots = self::robots_string();
		$tags   = AriSEO_Head::tags();
		$title  = wp_get_document_title();
		$schema = null;
		if ( AriSEO_Options::get( 'schema_enabled' ) ) {
			$graph = AriSEO_Schema::graph();
			if ( ! empty( $graph ) ) {
				$schema = array(
					'@context' => 'https://schema.org',
					'@graph'   => $graph,
				);
			}
		}
		$crumbs = array();
		foreach ( AriSEO_Breadcrumbs::trail() as $crumb ) {
			$crumbs[] = array(
				'name' => (string) $crumb['label'],
				'url'  => (string) $crumb['url'],
			);
		}

		ob_start();
		echo '<title>' . esc_html( $title ) . "</title>\n";
		if ( '' !== $robots ) {
			echo '<meta name="robots" content="' . esc_attr( $robots ) . "\" />\n";
		}
		AriSEO_Head::output();
		$html = (string) ob_get_clean();

		return array(
			'url'         => $url,
			'status'      => is_404() ? 404 : 200,
			'redirect'    => '',
			'title'       => html_entity_decode( $title, ENT_QUOTES, 'UTF-8' ),
			'description' => (string) $ctx['desc'],
			'canonical'   => (string) $ctx['canonical'],
			'robots'      => $robots,
			'tags'        => array_values( $tags ),
			'schema'      => $schema,
			'breadcrumbs' => $crumbs,
			'html'        => trim( $html ) . "\n",
		);
	}

	/**
	 * Robots directives the theme would print, as one string.
	 *
	 * @return string
	 */
	private static function robots_string() {
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- reads WordPress core's own wp_robots filter; AriSEO adds its directives at priority 20.
		$robots = apply_filters( 'wp_robots', array() );
		$out    = array();
		foreach ( (array) $robots as $directive => $value ) {
			if ( is_string( $value ) ) {
				$out[] = $directive . ':' . $value;
			} elseif ( $value ) {
				$out[] = $directive;
			}
		}
		return implode( ', ', $out );
	}

	/* ------------------------------------------------------------------ */
	/* REST API                                                           */
	/* ------------------------------------------------------------------ */

	/**
	 * Route and fields.
	 */
	public static function register_rest() {
		register_rest_route(
			self::NS,
			'/head',
			array(
				'methods'             => WP_REST_Server::READABLE,
				// The same data any visitor gets by opening the page.
				'permission_callback' => '__return_true',
				'callback'            => array( __CLASS__, 'rest_head' ),
				'args'                => array(
					'url' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		$schema = array(
			'description' => __( 'SEO head for this item, as AriSEO prints it on the page.', 'ariseo' ),
			'type'        => 'object',
			// Not in the editor's "edit" context, so the block editor does not pay for it.
			'context'     => array( 'view', 'embed' ),
			'readonly'    => true,
		);
		foreach ( AriSEO_Options::post_types() as $name => $obj ) {
			if ( ! empty( $obj->show_in_rest ) ) {
				register_rest_field(
					$name,
					'ariseo_head',
					array(
						'get_callback' => array( __CLASS__, 'rest_post_field' ),
						'schema'       => $schema,
					)
				);
			}
		}
		foreach ( AriSEO_Options::taxonomies() as $name => $obj ) {
			if ( ! empty( $obj->show_in_rest ) ) {
				register_rest_field(
					$name,
					'ariseo_head',
					array(
						'get_callback' => array( __CLASS__, 'rest_term_field' ),
						'schema'       => $schema,
					)
				);
			}
		}
	}

	/**
	 * GET /ariseo/v1/head?url=…
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function rest_head( WP_REST_Request $request ) {
		$data = self::cached( (string) $request->get_param( 'url' ) );
		return is_wp_error( $data ) ? $data : rest_ensure_response( $data );
	}

	/**
	 * Address of a post the current user may read, or ''.
	 *
	 * @param int $id Post ID.
	 * @return string
	 */
	public static function post_url( $id ) {
		$post = get_post( $id );
		if ( ! $post || ! is_post_publicly_viewable( $post ) ) {
			return '';
		}
		return (string) get_permalink( $post );
	}

	/**
	 * Address of a term on a public taxonomy, or ''.
	 *
	 * @param int $id Term ID.
	 * @return string
	 */
	public static function term_url( $id ) {
		$term = get_term( (int) $id );
		if ( ! $term instanceof WP_Term || ! is_taxonomy_viewable( $term->taxonomy ) ) {
			return '';
		}
		$link = get_term_link( $term );
		return is_wp_error( $link ) ? '' : (string) $link;
	}

	/**
	 * `ariseo_head` on posts.
	 *
	 * @param array $item REST item.
	 * @return array|null
	 */
	public static function rest_post_field( $item, $field = '', $request = null ) {
		if ( ! self::wanted( $request ) ) {
			return null;
		}
		$url  = self::post_url( isset( $item['id'] ) ? (int) $item['id'] : 0 );
		$data = '' !== $url ? self::cached( $url ) : null;
		return is_array( $data ) ? $data : null;
	}

	/**
	 * `ariseo_head` on terms.
	 *
	 * @param array $item REST item.
	 * @return array|null
	 */
	public static function rest_term_field( $item, $field = '', $request = null ) {
		if ( ! self::wanted( $request ) ) {
			return null;
		}
		$url  = self::term_url( isset( $item['id'] ) ? (int) $item['id'] : 0 );
		$data = '' !== $url ? self::cached( $url ) : null;
		return is_array( $data ) ? $data : null;
	}

	/**
	 * Whether a REST request should get the head field. Each head is a whole simulated page
	 * load, so a list (posts?per_page=100) only gets it when `_fields` asks for it by name.
	 *
	 * @param WP_REST_Request|null $request Request.
	 * @return bool
	 */
	public static function wanted( $request ) {
		if ( ! $request instanceof WP_REST_Request ) {
			return true;
		}
		$params = $request->get_url_params();
		if ( ! empty( $params['id'] ) ) {
			return true;
		}
		$fields = wp_parse_list( (string) $request->get_param( '_fields' ) );
		return in_array( 'ariseo_head', $fields, true );
	}

	/**
	 * Head data for visitors, cached for five minutes and dropped when content or settings
	 * change (the sitemap version). Signed-in editors see their focus keyphrase, so they are
	 * never served from the cache.
	 *
	 * @param string $url Address.
	 * @return array|WP_Error
	 */
	public static function cached( $url ) {
		if ( is_user_logged_in() ) {
			return self::for_url( $url );
		}
		$key  = 'ariseo_head_' . md5( $url . '|' . (string) get_option( AriSEO_Sitemap::VERSION_OPTION, '' ) );
		$data = get_transient( $key );
		if ( is_array( $data ) ) {
			return $data;
		}
		$data = self::for_url( $url );
		if ( is_array( $data ) ) {
			set_transient( $key, $data, 5 * MINUTE_IN_SECONDS );
		}
		return $data;
	}

	/* ------------------------------------------------------------------ */
	/* WPGraphQL                                                          */
	/* ------------------------------------------------------------------ */

	/**
	 * Types and fields for WPGraphQL 2.x.
	 */
	public static function register_graphql() {
		if ( ! function_exists( 'register_graphql_object_type' ) ) {
			return;
		}
		register_graphql_object_type(
			'AriSEOBreadcrumb',
			array(
				'description' => __( 'One step of the breadcrumb trail.', 'ariseo' ),
				'fields'      => array(
					'name' => array( 'type' => 'String' ),
					'url'  => array( 'type' => 'String' ),
				),
			)
		);
		register_graphql_object_type(
			'AriSEOHead',
			array(
				'description' => __( 'SEO head from AriSEO.', 'ariseo' ),
				'fields'      => array(
					'url'            => array( 'type' => 'String' ),
					'status'         => array( 'type' => 'Int' ),
					'redirect'       => array( 'type' => 'String' ),
					'title'          => array( 'type' => 'String' ),
					'description'    => array( 'type' => 'String' ),
					'canonical'      => array( 'type' => 'String' ),
					'robots'         => array( 'type' => 'String' ),
					'schema'         => array(
						'type'        => 'String',
						'description' => __( 'JSON-LD as a JSON string.', 'ariseo' ),
					),
					'breadcrumbs'    => array( 'type' => array( 'list_of' => 'AriSEOBreadcrumb' ) ),
					'fullHead'       => array(
						'type'        => 'String',
						'description' => __( 'Everything as HTML for <head>.', 'ariseo' ),
					),
					'focusKeyphrase' => array(
						'type'        => 'String',
						'description' => __( 'Only for users who can edit the item.', 'ariseo' ),
					),
					'score'          => array(
						'type'        => 'Int',
						'description' => __( 'Only for users who can edit the item.', 'ariseo' ),
					),
				),
			)
		);
		register_graphql_field(
			'ContentNode',
			'ariseo',
			array(
				'type'        => 'AriSEOHead',
				'description' => __( 'SEO head from AriSEO.', 'ariseo' ),
				'resolve'     => function ( $source ) {
					$id = isset( $source->databaseId ) ? (int) $source->databaseId : 0;
					return AriSEO_Headless::graphql_data( AriSEO_Headless::post_url( $id ), 'post', $id );
				},
			)
		);
		register_graphql_field(
			'TermNode',
			'ariseo',
			array(
				'type'        => 'AriSEOHead',
				'description' => __( 'SEO head from AriSEO.', 'ariseo' ),
				'resolve'     => function ( $source ) {
					$id = isset( $source->databaseId ) ? (int) $source->databaseId : 0;
					return AriSEO_Headless::graphql_data( AriSEO_Headless::term_url( $id ), 'term', $id );
				},
			)
		);
		register_graphql_field(
			'RootQuery',
			'ariseoHead',
			array(
				'type'        => 'AriSEOHead',
				'description' => __( 'SEO head from AriSEO for any address on the site.', 'ariseo' ),
				'args'        => array(
					'url' => array(
						'type'        => array( 'non_null' => 'String' ),
						'description' => __( 'Full URL or path, such as /about/.', 'ariseo' ),
					),
				),
				'resolve'     => function ( $root, $args ) {
					return AriSEO_Headless::graphql_data( isset( $args['url'] ) ? (string) $args['url'] : '', '', 0 );
				},
			)
		);
	}

	/**
	 * Head data shaped for GraphQL.
	 *
	 * @param string $url  Address.
	 * @param string $kind 'post', 'term' or '' (no editorial fields).
	 * @param int    $id   Object ID for the editorial fields.
	 * @return array|null
	 */
	public static function graphql_data( $url, $kind, $id ) {
		$data = '' !== $url ? self::for_url( $url ) : null;
		if ( ! is_array( $data ) ) {
			return null;
		}
		$out = array(
			'url'            => $data['url'],
			'status'         => $data['status'],
			'redirect'       => $data['redirect'],
			'title'          => $data['title'],
			'description'    => $data['description'],
			'canonical'      => $data['canonical'],
			'robots'         => $data['robots'],
			'schema'         => null === $data['schema'] ? null : wp_json_encode( $data['schema'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ),
			'breadcrumbs'    => $data['breadcrumbs'],
			'fullHead'       => $data['html'],
			'focusKeyphrase' => null,
			'score'          => null,
		);
		// Editorial data is for the people who write the content, like the post meta it comes from.
		if ( 'post' === $kind && current_user_can( 'edit_post', $id ) ) {
			$out['focusKeyphrase'] = (string) get_post_meta( $id, '_ariseo_focus', true );
			$out['score']          = (int) get_post_meta( $id, '_ariseo_score', true );
		} elseif ( 'term' === $kind && current_user_can( 'edit_term', $id ) ) {
			$out['focusKeyphrase'] = (string) get_term_meta( $id, '_ariseo_focus', true );
		}
		return $out;
	}
}
