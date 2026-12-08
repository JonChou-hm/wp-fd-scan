<?php
/**
 * The SiteAdapter REST surface (§4). Ports Conductor's src/adapter contract:
 * 6 article methods + site-config, plus a Bearer-guarded /redirects resource
 * for fix tasks (§6). Honors If-Match (412, no body), Idempotency-Key
 * (success-only replay), X-Editor, and emits ETag/X-Revision-Id on every
 * read/write. 404 ⇒ null body. Errors are sanitized (never leak the key).
 *
 * @package Frontpagely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FRONTPAGELY_Rest_Adapter {

	/**
	 * Register every route under the frontpagely/v1 namespace.
	 */
	public static function register() {
		$auth = array( 'FRONTPAGELY_Auth', 'verify_bearer' );

		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/articles',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_articles' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_article' ),
					'permission_callback' => $auth,
				),
			)
		);

		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/articles/(?P<id>[A-Za-z0-9_\-]+)',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'get_article' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'PATCH',
					'callback'            => array( __CLASS__, 'update_article' ),
					'permission_callback' => $auth,
				),
			)
		);

		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/articles/(?P<id>[A-Za-z0-9_\-]+)/publish',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'publish_article' ),
				'permission_callback' => $auth,
			)
		);

		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/articles/(?P<id>[A-Za-z0-9_\-]+)/unpublish',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'unpublish_article' ),
				'permission_callback' => $auth,
			)
		);

		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/site-config',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'site_config' ),
				'permission_callback' => $auth,
			)
		);

		// Redirects resource (fix tasks) — §6.
		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/redirects',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => array( __CLASS__, 'list_redirects' ),
					'permission_callback' => $auth,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'create_redirect' ),
					'permission_callback' => array( __CLASS__, 'can_write_redirects' ),
				),
			)
		);
		register_rest_route(
			FRONTPAGELY_REST_NS,
			'/redirects/(?P<id>\d+)',
			array(
				'methods'             => 'DELETE',
				'callback'            => array( __CLASS__, 'delete_redirect' ),
				'permission_callback' => array( __CLASS__, 'can_write_redirects' ),
			)
		);
	}

	// -------------------------------------------------------------- articles

	/**
	 * GET /articles
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function list_articles( $request ) {
		$out = FRONTPAGELY_Content::list_articles(
			array(
				'status' => self::valid_status( (string) $request->get_param( 'status' ) ),
				'cursor' => (string) $request->get_param( 'cursor' ),
			)
		);
		return new WP_REST_Response( $out, 200 );
	}

	/**
	 * GET /articles/{id} — 404 ⇒ null body.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function get_article( $request ) {
		$id      = self::post_id( $request );
		$article = $id ? FRONTPAGELY_Content::get( $id ) : null;
		if ( null === $article ) {
			return self::not_found();
		}
		return self::with_revision( new WP_REST_Response( $article, 200 ), $article['revision_id'] );
	}

	/**
	 * POST /articles — createArticle. 201 + ETag + body {id, revision_id, last_editor}.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function create_article( $request ) {
		$idem   = self::idem_key( $request );
		$locked = ( '' !== $idem ) ? FRONTPAGELY_Auth::idem_lock( $idem ) : false;

		try {
			if ( '' !== $idem ) {
				$hit = FRONTPAGELY_Auth::idem_lookup( $idem );
				if ( $hit ) {
					return self::replay( $hit, 'create' );
				}
			}

			$input = self::json_body( $request );

			try {
				$result = FRONTPAGELY_Content::create( $input, array( 'editor' => self::editor( $request ) ) );
			} catch ( FRONTPAGELY_Adapter_Exception $e ) {
				return self::error( $e );
			}

			if ( '' !== $idem ) {
				FRONTPAGELY_Auth::idem_record( $idem, (int) $result['id'], 'create', 201 );
			}
			return self::with_revision( new WP_REST_Response( $result, 201 ), $result['revision_id'] );
		} finally {
			if ( $locked ) {
				FRONTPAGELY_Auth::idem_unlock( $idem );
			}
		}
	}

	/**
	 * PATCH /articles/{id} — updateArticle. 412 (no body) on conflict.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function update_article( $request ) {
		$id = self::post_id( $request );
		if ( ! $id ) {
			return self::not_found();
		}

		$idem   = self::idem_key( $request );
		$locked = ( '' !== $idem ) ? FRONTPAGELY_Auth::idem_lock( $idem ) : false;

		try {
			if ( '' !== $idem ) {
				$hit = FRONTPAGELY_Auth::idem_lookup( $idem );
				if ( $hit ) {
					return self::replay( $hit, 'update' );
				}
			}

			$patch = self::json_body( $request );

			try {
				$result = FRONTPAGELY_Content::update(
					$id,
					$patch,
					array(
						'editor'   => self::editor( $request ),
						'if_match' => self::if_match( $request ),
					)
				);
			} catch ( FRONTPAGELY_Adapter_Exception $e ) {
				return self::error( $e );
			}

			if ( ! empty( $result['conflict'] ) ) {
				return self::conflict();
			}

			if ( '' !== $idem ) {
				FRONTPAGELY_Auth::idem_record( $idem, $id, 'update', 200 );
			}
			return self::with_revision( new WP_REST_Response( self::strip_conflict( $result ), 200 ), $result['revision_id'] );
		} finally {
			if ( $locked ) {
				FRONTPAGELY_Auth::idem_unlock( $idem );
			}
		}
	}

	/**
	 * POST /articles/{id}/publish — body-less. Returns {id, canonical_url, url, revision_id}.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function publish_article( $request ) {
		$id = self::post_id( $request );
		if ( ! $id ) {
			return self::not_found();
		}

		$idem   = self::idem_key( $request );
		$locked = ( '' !== $idem ) ? FRONTPAGELY_Auth::idem_lock( $idem ) : false;

		try {
			if ( '' !== $idem ) {
				$hit = FRONTPAGELY_Auth::idem_lookup( $idem );
				if ( $hit ) {
					return self::replay( $hit, 'publish' );
				}
			}

			try {
				$result = FRONTPAGELY_Content::publish(
					$id,
					array(
						'editor'   => self::editor( $request ),
						'if_match' => self::if_match( $request ),
					)
				);
			} catch ( FRONTPAGELY_Adapter_Exception $e ) {
				return self::error( $e );
			}

			if ( ! empty( $result['conflict'] ) ) {
				return self::conflict();
			}

			if ( '' !== $idem ) {
				FRONTPAGELY_Auth::idem_record( $idem, $id, 'publish', 200 );
			}
			return self::with_revision( new WP_REST_Response( self::strip_conflict( $result ), 200 ), $result['revision_id'] );
		} finally {
			if ( $locked ) {
				FRONTPAGELY_Auth::idem_unlock( $idem );
			}
		}
	}

	/**
	 * POST /articles/{id}/unpublish — body-less. Back to draft, clears canonical.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response|WP_Error
	 */
	public static function unpublish_article( $request ) {
		$id = self::post_id( $request );
		if ( ! $id ) {
			return self::not_found();
		}

		$idem   = self::idem_key( $request );
		$locked = ( '' !== $idem ) ? FRONTPAGELY_Auth::idem_lock( $idem ) : false;

		try {
			if ( '' !== $idem ) {
				$hit = FRONTPAGELY_Auth::idem_lookup( $idem );
				if ( $hit ) {
					return self::replay( $hit, 'unpublish' );
				}
			}

			try {
				$result = FRONTPAGELY_Content::unpublish(
					$id,
					array(
						'editor'   => self::editor( $request ),
						'if_match' => self::if_match( $request ),
					)
				);
			} catch ( FRONTPAGELY_Adapter_Exception $e ) {
				return self::error( $e );
			}

			if ( ! empty( $result['conflict'] ) ) {
				return self::conflict();
			}

			if ( '' !== $idem ) {
				FRONTPAGELY_Auth::idem_record( $idem, $id, 'unpublish', 200 );
			}
			return self::with_revision( new WP_REST_Response( self::strip_conflict( $result ), 200 ), $result['revision_id'] );
		} finally {
			if ( $locked ) {
				FRONTPAGELY_Auth::idem_unlock( $idem );
			}
		}
	}

	/**
	 * GET /site-config — getSiteConfig. Frontpagely-defined payload (§4).
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function site_config( $request ) {
		$categories = array();
		foreach ( get_terms( array( 'taxonomy' => 'category', 'hide_empty' => false, 'number' => 200 ) ) as $term ) {
			if ( $term instanceof WP_Term ) {
				$categories[] = array( 'id' => $term->term_id, 'name' => $term->name, 'slug' => $term->slug );
			}
		}

		$post_types = array();
		foreach ( get_post_types( array( 'public' => true ), 'names' ) as $pt ) {
			$post_types[] = $pt;
		}

		$payload = array(
			'name'              => get_bloginfo( 'name' ),
			'description'       => get_bloginfo( 'description' ),
			'base_url'          => untrailingslashit( home_url() ),
			'rest_url'          => rest_url( FRONTPAGELY_REST_NS ),
			'post_types'        => array_values( $post_types ),
			'default_post_type' => FRONTPAGELY_Content::default_post_type(),
			'categories'        => $categories,
			'seo_plugin'        => FRONTPAGELY_SEO::detect_seo_plugin(),
			'timezone'          => wp_timezone_string(),
			'wp_version'        => get_bloginfo( 'version' ),
			'plugin_version'    => FRONTPAGELY_VERSION,
			'entity_id'         => (string) FRONTPAGELY_Settings::get( 'entity_id', '' ),
			'features'          => FRONTPAGELY_Settings::get( 'features', array() ),
			'apply'             => array(
				'enabled' => (bool) FRONTPAGELY_Settings::get( 'apply_enabled', false ),
				'kinds'   => FRONTPAGELY_Settings::get( 'apply_kinds', array() ),
			),
		);

		return new WP_REST_Response( $payload, 200 );
	}

	// ------------------------------------------------------------- redirects

	/**
	 * Permission for POST /redirects and DELETE /redirects/{id}: a valid site key
	 * AND the site owner's "Allow approved fixes" master switch AND the redirect
	 * fix permission, the same gate the /apply/redirect route uses.
	 *
	 * @param WP_REST_Request $request
	 * @return true|WP_Error
	 */
	public static function can_write_redirects( $request ) {
		$auth = FRONTPAGELY_Auth::verify_bearer( $request );
		if ( true !== $auth ) {
			return $auth;
		}
		$kinds = (array) FRONTPAGELY_Settings::get( 'apply_kinds', array() );
		if ( ! (bool) FRONTPAGELY_Settings::get( 'apply_enabled', false ) || empty( $kinds['redirect'] ) ) {
			return new WP_Error(
				'frontpagely_fix_not_permitted',
				esc_html__( 'The site owner has not allowed Frontpagely to change redirects on this site.', 'frontpagely' ),
				array( 'status' => 403 )
			);
		}
		return true;
	}

	/**
	 * GET /redirects
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function list_redirects( $request ) {
		return new WP_REST_Response( array( 'items' => FRONTPAGELY_SEO::list_redirects() ), 200 );
	}

	/**
	 * POST /redirects — { from, to, code }.
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function create_redirect( $request ) {
		$body = self::json_body( $request );
		$res  = FRONTPAGELY_SEO::add_redirect(
			(string) ( $body['from'] ?? '' ),
			(string) ( $body['to'] ?? '' ),
			(int) ( $body['code'] ?? 301 )
		);
		if ( is_wp_error( $res ) ) {
			return new WP_REST_Response(
				array( 'error' => $res->get_error_code(), 'message' => $res->get_error_message() ),
				400
			);
		}
		return new WP_REST_Response( $res, 201 );
	}

	/**
	 * DELETE /redirects/{id}
	 *
	 * @param WP_REST_Request $request
	 * @return WP_REST_Response
	 */
	public static function delete_redirect( $request ) {
		$ok = FRONTPAGELY_SEO::delete_redirect( (int) $request->get_param( 'id' ) );
		return new WP_REST_Response( array( 'deleted' => (bool) $ok ), $ok ? 200 : 404 );
	}

	// ------------------------------------------------------------- replay

	/**
	 * Rebuild the success response for an idempotency hit from the live post (§8).
	 *
	 * @param array  $hit {article_id, op, status}
	 * @param string $expected_op
	 * @return WP_REST_Response
	 */
	private static function replay( array $hit, $expected_op ) {
		$post_id = (int) $hit['article_id'];
		$rev     = FRONTPAGELY_Content::revision_id( $post_id );

		if ( 'publish' === $expected_op ) {
			$post      = get_post( $post_id );
			$canonical = $post ? (string) get_post_meta( $post_id, FRONTPAGELY_META_CANONICAL, true ) : '';
			if ( '' === $canonical && $post && 'publish' === $post->post_status ) {
				$canonical = (string) get_permalink( $post );
			}
			$body = array(
				'id'            => (string) $post_id,
				'canonical_url' => $canonical,
				'url'           => $canonical,
				'revision_id'   => $rev,
			);
		} else {
			$body = array(
				'id'          => (string) $post_id,
				'revision_id' => $rev,
				'last_editor' => FRONTPAGELY_Content::last_editor( $post_id ),
			);
		}

		$status = ( 'create' === $expected_op ) ? 201 : 200;
		return self::with_revision( new WP_REST_Response( $body, $status ), $rev );
	}

	/**
	 * Never let a host page cache keep a frontpagely/v1 response.
	 *
	 * Bearer requests are not WordPress logins, so core sends no no-cache headers
	 * and hosts that cache /wp-json/ (Kinsta: s-maxage=2592000) kept serving an old
	 * GET /articles/{id}. Its stale revision_id made every If-Match update fail
	 * with 412, even right after a fresh read.
	 *
	 * @param WP_REST_Response|WP_HTTP_Response|mixed $response
	 * @param WP_REST_Server                         $server
	 * @param WP_REST_Request                        $request
	 * @return mixed
	 */
	public static function no_store( $response, $server, $request ) {
		if ( ! ( $response instanceof WP_HTTP_Response ) || ! is_object( $request ) ) {
			return $response;
		}
		$route = (string) $request->get_route();
		if ( 0 !== strpos( $route, '/' . FRONTPAGELY_REST_NS ) ) {
			return $response;
		}
		$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		$response->header( 'Pragma', 'no-cache' );
		$response->header( 'Expires', 'Wed, 11 Jan 1984 05:00:00 GMT' );
		// Vary: * makes every cache (nginx, Varnish, CDN edges) treat the response
		// as unshareable even where it ignores Cache-Control on /wp-json/.
		$response->header( 'Vary', '*' );
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true );
		}
		return $response;
	}

	// -------------------------------------------------------------- helpers

	/**
	 * @param WP_REST_Response $response
	 * @param string           $revision_id
	 * @return WP_REST_Response
	 */
	private static function with_revision( $response, $revision_id ) {
		$revision_id = (string) $revision_id;
		if ( '' !== $revision_id ) {
			$response->header( 'ETag', self::quote_etag( $revision_id ) );
			$response->header( 'X-Revision-Id', $revision_id );
		}
		return $response;
	}

	/**
	 * Quote a revision id as an RFC 9110 strong ETag ("r_xxx").
	 *
	 * nginx's gzip filter drops a bare (unquoted) ETag, and Kinsta's edge strips
	 * ETag outright, so X-Revision-Id (bare) and the body's revision_id stay the
	 * reliable sources. If-Match accepts the quoted or bare form.
	 *
	 * @param string $revision_id
	 * @return string
	 */
	public static function quote_etag( $revision_id ) {
		$revision_id = trim( (string) $revision_id, " \t\"" );
		return '"' . $revision_id . '"';
	}

	/**
	 * 404 with a null body (adapter treats it as "absent").
	 *
	 * @return WP_REST_Response
	 */
	private static function not_found() {
		return new WP_REST_Response( null, 404 );
	}

	/**
	 * 412 conflict with no body.
	 *
	 * @return WP_REST_Response
	 */
	private static function conflict() {
		return new WP_REST_Response( null, 412 );
	}

	/**
	 * Sanitized error response (never surfaces the key or raw internals).
	 *
	 * @param FRONTPAGELY_Adapter_Exception $e
	 * @return WP_REST_Response
	 */
	private static function error( $e ) {
		$status = $e->status >= 400 ? $e->status : 500;
		if ( 404 === $status ) {
			return self::not_found();
		}
		FRONTPAGELY_Logger::log( 'adapter.error', array( 'object_type' => 'adapter', 'detail' => array( 'status' => $status, 'message' => FRONTPAGELY_Logger::redact( $e->getMessage() ) ) ) );
		return new WP_REST_Response(
			array( 'error' => 'adapter_error', 'message' => __( 'The request could not be completed.', 'frontpagely' ) ),
			$status
		);
	}

	/**
	 * @param array $result
	 * @return array Without the internal conflict flag.
	 */
	private static function strip_conflict( array $result ) {
		unset( $result['conflict'] );
		return $result;
	}

	/**
	 * Numeric post id from the route, or 0 when malformed.
	 *
	 * @param WP_REST_Request $request
	 * @return int
	 */
	private static function post_id( $request ) {
		$raw = (string) $request->get_param( 'id' );
		return ctype_digit( $raw ) ? (int) $raw : 0;
	}

	/**
	 * Decoded JSON body as an array (empty on none).
	 *
	 * @param WP_REST_Request $request
	 * @return array
	 */
	private static function json_body( $request ) {
		$params = $request->get_json_params();
		return is_array( $params ) ? $params : array();
	}

	/**
	 * @param WP_REST_Request $request
	 * @return string generator|operator
	 */
	private static function editor( $request ) {
		$e = strtolower( trim( (string) $request->get_header( 'x-editor' ) ) );
		return ( 'operator' === $e ) ? 'operator' : 'generator';
	}

	/**
	 * @param WP_REST_Request $request
	 * @return string Normalized If-Match ('' when absent).
	 */
	private static function if_match( $request ) {
		return FRONTPAGELY_Auth::normalize_if_match( (string) $request->get_header( 'if-match' ) );
	}

	/**
	 * @param WP_REST_Request $request
	 * @return string
	 */
	private static function idem_key( $request ) {
		return trim( (string) $request->get_header( 'idempotency-key' ) );
	}

	/**
	 * @param string $status
	 * @return string|null Valid adapter status or null.
	 */
	private static function valid_status( $status ) {
		$status = strtolower( trim( $status ) );
		return in_array( $status, array( 'draft', 'review', 'published', 'archived' ), true ) ? $status : null;
	}
}
