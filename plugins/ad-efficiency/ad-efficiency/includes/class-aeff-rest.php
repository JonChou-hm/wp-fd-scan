<?php
/**
 * REST API for Ad-Efficiency: discovery, reading leads, writing back Google
 * Ads upload results.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes under /wp-json/ad-efficiency/v1. Ad-Efficiency's servers call them
 * with the site key (AEFF_Connection), as the plugin's restricted service
 * user (AEFF_Service), never as the user who approved, over HTTPS only. Every reply is JSON; errors are
 * {"code","message"} and nothing else. No CORS headers are sent: these are
 * server to server calls.
 */
class AEFF_REST {

	/**
	 * Namespace.
	 */
	const NS = 'ad-efficiency/v1';

	/**
	 * Requests per user and minute before 429.
	 */
	const RATE_LIMIT = 300;

	/**
	 * Default and highest page size.
	 */
	const DEFAULT_LIMIT = 100;
	const MAX_LIMIT     = 500;

	/**
	 * Error messages, by code. Anything else is reported by its status only.
	 */
	const MESSAGES = array(
		'https_required'   => 'This API is only available over HTTPS.',
		'unauthorized'     => 'Authentication is required.',
		'forbidden'        => 'This user may not use the Ad-Efficiency API.',
		'not_found'        => 'Not found.',
		'invalid_request'  => 'The request is not valid.',
		'invalid_cursor'   => 'The cursor is not valid.',
		'invalid_limit'    => 'The limit must be a whole number from 1 to 500.',
		'conflict'         => 'A lead already uploaded cannot be marked as refused.',
		'not_uploaded'     => 'Only an uploaded lead can be marked as retracted.',
		'retracted'        => 'A retracted lead cannot change any more.',
		'rate_limited'     => 'Too many requests. Try again in a minute.',
		'aeff_scope'       => 'This application password was made for an earlier version of Ad-Efficiency and is no longer accepted. Connect the site again from Ad-Efficiency.',
		'lead_capture_off' => 'Lead capture is not set up on this site.',
		'content_off'      => 'Product content editing is not turned on in the Ad-Efficiency plugin settings.',
		'pages_off'        => 'Pages are not turned on in the Ad-Efficiency plugin settings.',
		'page_tests_off'   => 'Page tests are not turned on in the Ad-Efficiency plugin settings.',
		'cannot_edit'      => 'This user may not edit these products, so no page test was started, changed or stopped.',
		'changed'          => 'The product or page changed since the change was proposed. Nothing was written.',
		'changed_since'    => 'The product or page changed since this change was applied, so it was not undone.',
		'busy'             => 'Another change to this product or page is being written. Try again in a minute.',
		'already_applied'  => 'This change was already applied.',
		'already_undone'   => 'This change was already undone.',
		'not_our_blocks'   => 'The page holds blocks Ad-Efficiency did not add, so it was not changed. Nothing was written.',
		'unchanged'        => 'The page already has this status, or its status was set by hand. Nothing was written.',
		'trash_off'        => 'The site has its trash turned off, so the page was kept. Nothing was changed.',
		'no_reviews'       => 'The product has no approved reviews to show. Nothing was written.',
		'setting_up'       => 'The plugin is still setting up its restricted user after an update. Try again in a minute.',
		'internal_error'   => 'Something went wrong.',
	);

	/**
	 * Generic code per HTTP status.
	 */
	const STATUS_CODES = array(
		400 => 'invalid_request',
		401 => 'unauthorized',
		403 => 'forbidden',
		404 => 'not_found',
		405 => 'not_found',
		409 => 'conflict',
		429 => 'rate_limited',
		500 => 'internal_error',
		503 => 'setting_up',
	);

	/**
	 * Hook in.
	 */
	public function hook() {
		add_action( 'rest_api_init', AEFF_Guard::wrap( array( $this, 'register' ), 'rest_register' ) );
		add_filter( 'rest_post_dispatch', AEFF_Guard::wrap( array( $this, 'shape_errors' ), 'rest_shape_errors' ), 10, 3 );
		add_filter( 'rest_pre_serve_request', AEFF_Guard::wrap( array( $this, 'no_cors' ), 'rest_no_cors' ), 20, 4 );
	}

	/**
	 * Register the routes.
	 */
	public function register() {
		register_rest_route(
			self::NS,
			'/site',
			array(
				'methods'             => 'GET',
				'callback'            => $this->safe( 'site' ),
				'permission_callback' => array( $this, 'can_read_site' ),
			)
		);
		register_rest_route(
			self::NS,
			'/leads',
			array(
				'methods'             => 'GET',
				'callback'            => $this->safe( 'leads' ),
				'permission_callback' => array( $this, 'can_use' ),
			)
		);
		register_rest_route(
			self::NS,
			'/leads/(?P<id>[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12})/google-ads-upload',
			array(
				'methods'             => 'POST',
				'callback'            => $this->safe( 'upload' ),
				'permission_callback' => array( $this, 'can_use' ),
			)
		);
		$this->register_content();
		$this->register_pages();
		$this->register_page_tests();
	}

	/**
	 * The page routes (AEFF_Pages).
	 */
	private function register_pages() {
		$page = '/pages/(?P<id>[1-9][0-9]{0,19})';
		$can  = array( $this, 'can_use_pages' );
		register_rest_route(
			self::NS,
			'/pages',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => $this->safe( 'pages_list' ),
					'permission_callback' => $can,
				),
				array(
					'methods'             => 'POST',
					'callback'            => $this->safe( 'pages_create' ),
					'permission_callback' => $can,
				),
			)
		);
		register_rest_route(
			self::NS,
			$page,
			array(
				'methods'             => 'GET',
				'callback'            => $this->safe( 'pages_get' ),
				'permission_callback' => $can,
			)
		);
		foreach ( array(
			'content' => 'pages_update',
			'status'  => 'pages_status',
			'undo'    => 'pages_undo',
		) as $path => $method ) {
			register_rest_route(
				self::NS,
				$page . '/' . $path,
				array(
					'methods'             => 'POST',
					'callback'            => $this->safe( $method ),
					'permission_callback' => $can,
				)
			);
		}
	}

	/**
	 * Permission for the page routes: as the lead routes, and the site owner
	 * turned pages on.
	 *
	 * @param mixed $request Request.
	 * @return true|WP_Error
	 */
	public function can_use_pages( $request = null ) {
		$ok = $this->can_use( $request );
		if ( true !== $ok ) {
			return $ok;
		}
		if ( ! AEFF_Pages::enabled() ) {
			return self::refuse( 'pages_off', 403 );
		}
		return true;
	}

	/**
	 * A JSON body whose keys are all among $allowed and include $required,
	 * with a change id that is a UUID; null otherwise.
	 *
	 * @param WP_REST_Request $request  Request.
	 * @param string[]        $allowed  Keys allowed.
	 * @param string[]        $required Keys required.
	 * @return array|null
	 */
	private static function change_body( $request, array $allowed, array $required ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || array_diff( array_keys( $body ), $allowed ) || array_diff( $required, array_keys( $body ) ) ) {
			return null;
		}
		if ( ! AEFF_Leads::is_uuid( $body['change_id'] ) ) {
			return null;
		}
		if ( in_array( 'revision', $required, true ) && ( ! is_string( $body['revision'] ) || ! preg_match( '/^[0-9a-f]{32}$/', $body['revision'] ) ) ) {
			return null;
		}
		return $body;
	}

	/**
	 * GET /pages: the pages Ad-Efficiency made.
	 *
	 * @return WP_REST_Response
	 */
	public function pages_list() {
		list( $pages, $more ) = AEFF_Pages::list_pages();
		return new WP_REST_Response(
			array(
				'pages'    => $pages,
				'has_more' => $more,
			),
			200
		);
	}

	/**
	 * GET /pages/<id>: one of them, with its blocks and revision.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function pages_get( $request ) {
		$page = AEFF_Pages::page( $request['id'] );
		return $page ? new WP_REST_Response( AEFF_Pages::describe( $page ), 200 ) : self::error( 'not_found', 404 );
	}

	/**
	 * POST /pages {"change_id", "title", "slug"?, "blocks"}: a new page, as a
	 * draft.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function pages_create( $request ) {
		$body = self::change_body( $request, array( 'change_id', 'title', 'slug', 'blocks' ), array( 'change_id', 'title', 'blocks' ) );
		return $body ? self::content_reply( AEFF_Pages::create( $body ) ) : self::error( 'invalid_request', 400 );
	}

	/**
	 * POST /pages/<id>/content {"change_id", "revision", "blocks", "title"?}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function pages_update( $request ) {
		$page = AEFF_Pages::page( $request['id'] );
		if ( ! $page ) {
			return self::error( 'not_found', 404 );
		}
		$body = self::change_body( $request, array( 'change_id', 'revision', 'blocks', 'title' ), array( 'change_id', 'revision', 'blocks' ) );
		return $body ? self::content_reply( AEFF_Pages::update( $page, $body ) ) : self::error( 'invalid_request', 400 );
	}

	/**
	 * POST /pages/<id>/status {"change_id", "revision", "status": "publish"|"draft"}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function pages_status( $request ) {
		$page = AEFF_Pages::page( $request['id'] );
		if ( ! $page ) {
			return self::error( 'not_found', 404 );
		}
		$body = self::change_body( $request, array( 'change_id', 'revision', 'status' ), array( 'change_id', 'revision', 'status' ) );
		if ( ! $body || ! in_array( $body['status'], array( 'publish', 'draft' ), true ) ) {
			return self::error( 'invalid_request', 400 );
		}
		return self::content_reply( AEFF_Pages::set_status( $page, $body ) );
	}

	/**
	 * POST /pages/<id>/undo {"change_id"}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function pages_undo( $request ) {
		$page = AEFF_Pages::page( $request['id'], true );
		if ( ! $page ) {
			return self::error( 'not_found', 404 );
		}
		$body = self::change_body( $request, array( 'change_id' ), array( 'change_id' ) );
		return $body ? self::content_reply( AEFF_Pages::undo( $page, $body['change_id'] ) ) : self::error( 'invalid_request', 400 );
	}

	/**
	 * The product content routes (AEFF_Content).
	 */
	private function register_content() {
		$product = '/products/(?P<id>[1-9][0-9]{0,19})/content';
		register_rest_route(
			self::NS,
			$product,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => $this->safe( 'content_get' ),
					'permission_callback' => array( $this, 'can_use_content' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => $this->safe( 'content_apply' ),
					'permission_callback' => array( $this, 'can_use_content' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			$product . '/undo',
			array(
				'methods'             => 'POST',
				'callback'            => $this->safe( 'content_undo' ),
				'permission_callback' => array( $this, 'can_use_content' ),
			)
		);
	}

	/**
	 * The page test routes (AEFF_Page_Tests).
	 */
	private function register_page_tests() {
		register_rest_route(
			self::NS,
			'/page-tests',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => $this->safe( 'page_tests_get' ),
					'permission_callback' => array( $this, 'can_use_page_tests' ),
				),
				array(
					'methods'             => 'POST',
					'callback'            => $this->safe( 'page_tests_set' ),
					'permission_callback' => array( $this, 'can_change_page_tests' ),
				),
			)
		);
	}

	/**
	 * Permission to read the page tests (their IDs and counts): as the lead
	 * routes, and the site owner turned page tests on.
	 *
	 * @param mixed $request Request.
	 * @return true|WP_Error
	 */
	public function can_use_page_tests( $request = null ) {
		$ok = $this->can_use( $request );
		if ( true !== $ok ) {
			return $ok;
		}
		if ( ! AEFF_Page_Tests::enabled() ) {
			return self::refuse( 'page_tests_off', 403 );
		}
		return true;
	}

	/**
	 * Permission to start, change or stop page tests, which change what
	 * visitors see on product pages: as reading them, and the user may also
	 * edit products. Each product the request touches is checked again in
	 * page_tests_set() (edit_post on that product).
	 *
	 * @param mixed $request Request.
	 * @return true|WP_Error
	 */
	public function can_change_page_tests( $request = null ) {
		$ok = $this->can_use_page_tests( $request );
		if ( true !== $ok ) {
			return $ok;
		}
		// phpcs:ignore WordPress.WP.Capabilities.Unknown -- WooCommerce's own product capability.
		if ( ! current_user_can( 'edit_products' ) ) {
			return self::refuse( 'cannot_edit', 403 );
		}
		return true;
	}

	/**
	 * GET /page-tests?since=Y-m-d: the running tests' IDs and the counts since
	 * that day (the last 30 days when not given).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function page_tests_get( $request ) {
		$since = $request->get_param( 'since' );
		if ( null === $since ) {
			$since = gmdate( 'Y-m-d', time() - 30 * DAY_IN_SECONDS );
		}
		if ( ! is_string( $since ) || ! preg_match( '/^\d{4}-\d{2}-\d{2}$/', $since ) || ! strtotime( $since . ' 00:00:00 UTC' ) ) {
			return self::error( 'invalid_request', 400 );
		}
		$ids = array();
		foreach ( AEFF_Page_Tests::tests() as $t ) {
			$ids[] = $t['id'];
		}
		return new WP_REST_Response(
			array(
				'running'  => $ids,
				'counts'   => AEFF_Page_Tests::counts( $since ),
				'currency' => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : '',
			),
			200
		);
	}

	/**
	 * POST /page-tests {"tests": [...]}: the tests running from now on, all of
	 * them (an empty list stops every test). Each one was approved in
	 * Ad-Efficiency.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function page_tests_set( $request ) {
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || array( 'tests' ) !== array_keys( $body ) ) {
			return self::error( 'invalid_request', 400 );
		}
		$tests = AEFF_Page_Tests::clean( $body['tests'] );
		if ( null === $tests ) {
			return self::error( 'invalid_request', 400 );
		}
		// Every product whose page this changes (a test started, changed,
		// kept or stopped) must be one this user may edit; otherwise nothing
		// is changed. A product deleted since its test started has no page to
		// change, so it is not checked.
		$touched = array_keys( AEFF_Page_Tests::tests() );
		foreach ( $tests as $t ) {
			$touched[] = (int) $t['product_id'];
		}
		foreach ( array_unique( $touched ) as $pid ) {
			if ( get_post( (int) $pid ) && ! current_user_can( 'edit_post', (int) $pid ) ) {
				return self::error( 'cannot_edit', 403 );
			}
		}
		AEFF_Page_Tests::set( $tests );
		$ids = array();
		foreach ( $tests as $t ) {
			$ids[] = $t['id'];
		}
		return new WP_REST_Response( array( 'running' => $ids ), 200 );
	}

	/**
	 * Permission for the product content routes: as the lead routes, and the
	 * site owner turned product content on.
	 *
	 * @param mixed $request Request.
	 * @return true|WP_Error
	 */
	public function can_use_content( $request = null ) {
		$ok = $this->can_use( $request );
		if ( true !== $ok ) {
			return $ok;
		}
		if ( ! AEFF_Content::enabled() ) {
			return self::refuse( 'content_off', 403 );
		}
		return true;
	}

	/**
	 * A content reply from AEFF_Content's array( status, code or reply ).
	 *
	 * @param array $result Result.
	 * @return WP_REST_Response
	 */
	private static function content_reply( array $result ) {
		return 200 === $result[0] ? new WP_REST_Response( $result[1], 200 ) : self::error( $result[1], $result[0] );
	}

	/**
	 * GET /products/<id>/content: the fields Ad-Efficiency may change, now.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function content_get( $request ) {
		$product = AEFF_Content::product( $request['id'] );
		return $product ? new WP_REST_Response( AEFF_Content::describe( $product ), 200 ) : self::error( 'not_found', 404 );
	}

	/**
	 * POST /products/<id>/content {"change_id", "revision", "changes"}: a
	 * change approved in Ad-Efficiency, written only on the revision it was
	 * proposed on.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function content_apply( $request ) {
		$product = AEFF_Content::product( $request['id'] );
		if ( ! $product ) {
			return self::error( 'not_found', 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || array_diff( array_keys( $body ), array( 'change_id', 'revision', 'changes' ) )
			|| ! isset( $body['change_id'], $body['revision'], $body['changes'] )
			|| ! AEFF_Leads::is_uuid( $body['change_id'] ) || ! is_string( $body['revision'] ) || ! preg_match( '/^[0-9a-f]{32}$/', $body['revision'] ) ) {
			return self::error( 'invalid_request', 400 );
		}
		return self::content_reply( AEFF_Content::apply( $product, $body['changes'], $body['revision'], $body['change_id'] ) );
	}

	/**
	 * POST /products/<id>/content/undo {"change_id"}.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function content_undo( $request ) {
		$product = AEFF_Content::product( $request['id'] );
		if ( ! $product ) {
			return self::error( 'not_found', 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || array( 'change_id' ) !== array_keys( $body ) || ! AEFF_Leads::is_uuid( $body['change_id'] ) ) {
			return self::error( 'invalid_request', 400 );
		}
		return self::content_reply( AEFF_Content::undo( $product, $body['change_id'] ) );
	}

	/**
	 * A route callback that never lets an error out: 500 with no details.
	 *
	 * @param string $method Method name.
	 * @return Closure
	 */
	private function safe( $method ) {
		$self = $this;
		return static function ( $request ) use ( $self, $method ) {
			$response = AEFF_Guard::attempt( array( $self, $method ), 'rest_' . $method, null, array( $request ) );
			return $response instanceof WP_REST_Response ? $response : self::error( 'internal_error', 500 );
		};
	}

	/**
	 * An error reply.
	 *
	 * @param string $code   Code (a key of MESSAGES).
	 * @param int    $status HTTP status.
	 * @return WP_REST_Response
	 */
	public static function error( $code, $status ) {
		return new WP_REST_Response(
			array(
				'code'    => $code,
				'message' => isset( self::MESSAGES[ $code ] ) ? self::MESSAGES[ $code ] : self::MESSAGES['internal_error'],
			),
			$status
		);
	}

	/**
	 * A permission refusal (WP_Error, as permission callbacks return).
	 *
	 * @param string $code   Code.
	 * @param int    $status HTTP status.
	 * @return WP_Error
	 */
	private static function refuse( $code, $status ) {
		return new WP_Error( $code, self::MESSAGES[ $code ], array( 'status' => $status ) );
	}

	/**
	 * Whether this request came over HTTPS, or the site itself runs on this
	 * computer (local tests).
	 *
	 * @return bool
	 */
	public static function secure() {
		if ( is_ssl() ) {
			return true;
		}
		$host = wp_parse_url( home_url(), PHP_URL_HOST );
		return in_array( $host, array( 'localhost', '127.0.0.1', '[::1]', '::1' ), true );
	}

	/**
	 * Requests already counted in this PHP request: WordPress calls a route's
	 * permission callback a second time for the Allow header.
	 *
	 * @var array[] Object hash => array( request, result ).
	 */
	private static $counted = array();

	/**
	 * Name of the rate limit counter of a user and minute.
	 *
	 * @param int      $user_id User id.
	 * @param int|null $time    Unix time, or now.
	 * @return string
	 */
	public static function rate_key( $user_id, $time = null ) {
		return 'aeff_rl_' . (int) $user_id . '_' . gmdate( 'YmdHi', null === $time ? time() : (int) $time );
	}

	/**
	 * Count a request against the user's minute; true while under the limit.
	 * A request is counted once, however often its permission is checked.
	 *
	 * The count is one atomic step: the object cache's increment where a
	 * persistent object cache is in use, else a single INSERT ... ON
	 * DUPLICATE KEY UPDATE on a row of the options table (not autoloaded,
	 * never read through get_option(), removed by the daily cleanup).
	 *
	 * @param int        $user_id User id.
	 * @param mixed|null $request The request, when known.
	 * @return bool
	 */
	private static function within_rate_limit( $user_id, $request = null ) {
		global $wpdb;
		$hash = is_object( $request ) ? spl_object_hash( $request ) : '';
		if ( '' !== $hash && isset( self::$counted[ $hash ] ) ) {
			return self::$counted[ $hash ][1];
		}
		$key = self::rate_key( $user_id );
		if ( wp_using_ext_object_cache() ) {
			wp_cache_add( $key, 0, 'aeff', 2 * MINUTE_IN_SECONDS );
			$count = wp_cache_incr( $key, 1, 'aeff' );
		} else {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One atomic counter step; see above.
			$wpdb->query( $wpdb->prepare( "INSERT INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, '1', 'off') ON DUPLICATE KEY UPDATE option_value = option_value + 1", $key ) );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- As above.
			$count = $wpdb->get_var( $wpdb->prepare( "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key ) );
		}
		// A counter that cannot be read counts as over the limit.
		$within = is_numeric( $count ) && (int) $count >= 1 && (int) $count <= self::RATE_LIMIT;
		if ( '' !== $hash ) {
			self::$counted[ $hash ] = array( $request, $within );
		}
		return $within;
	}

	/**
	 * Daily cleanup: counters of past minutes.
	 */
	public static function cleanup() {
		global $wpdb;
		$like = $wpdb->esc_like( 'aeff_rl_' ) . '%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Batched cleanup of the plugin's own counter rows.
		$wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s AND option_name NOT LIKE %s AND option_name NOT LIKE %s LIMIT 1000", $like, '%' . $wpdb->esc_like( '_' . gmdate( 'YmdHi' ) ), '%' . $wpdb->esc_like( '_' . gmdate( 'YmdHi', time() - MINUTE_IN_SECONDS ) ) ) );
	}

	/**
	 * Permission for /site: anyone may learn the plugin version (over
	 * HTTPS); a logged-in user needs the capability for the rest.
	 *
	 * @param mixed $request Request.
	 * @return true|WP_Error
	 */
	public function can_read_site( $request = null ) {
		if ( ! self::secure() ) {
			return self::refuse( 'https_required', 403 );
		}
		if ( ! is_user_logged_in() ) {
			return true;
		}
		return $this->can_use( $request );
	}

	/**
	 * Permission for the lead routes: HTTPS, a logged-in user (the site key)
	 * with the leads capability, within the rate limit.
	 *
	 * @param mixed $request Request.
	 * @return true|WP_Error
	 */
	public function can_use( $request = null ) {
		if ( ! self::secure() ) {
			return self::refuse( 'https_required', 403 );
		}
		if ( ! is_user_logged_in() ) {
			return self::refuse( 'unauthorized', 401 );
		}
		// The site key runs as the service user, whose role has the plugin's
		// own capability (a site may filter the one for its people).
		$cap = AEFF_Connection::keyed_request() ? AEFF_Leads::CAPABILITY : AEFF_Leads::capability();
		if ( ! current_user_can( $cap ) ) {
			return self::refuse( 'forbidden', 403 );
		}
		if ( ! self::within_rate_limit( get_current_user_id(), $request ) ) {
			return self::refuse( 'rate_limited', 429 );
		}
		return true;
	}

	/**
	 * GET /site.
	 *
	 * @return WP_REST_Response
	 */
	public function site() {
		if ( ! is_user_logged_in() ) {
			return new WP_REST_Response( array( 'plugin_version' => AEFF_VERSION ), 200 );
		}
		$statuses = (array) AEFF_Settings::get( 'lead_conversion_statuses' );
		return new WP_REST_Response(
			array(
				'plugin_version'      => AEFF_VERSION,
				'site_name'           => wp_strip_all_tags( (string) get_bloginfo( 'name' ) ),
				'home_url'            => home_url(),
				'timezone'            => wp_timezone_string(),
				'currency'            => AEFF_Leads::currency(),
				'lead_capture'        => (bool) AEFF_Settings::get( 'lead_capture' ),
				'conversion_statuses' => in_array( 'qualified', $statuses, true ) ? array( 'qualified', 'customer' ) : array( 'customer' ),
				'product_content'     => AEFF_Content::enabled(),
				'pages'               => AEFF_Pages::enabled(),
				'page_tests'          => AEFF_Page_Tests::enabled(),
				'seo_plugin'          => AEFF_Content::seo_plugin(),
				'forms_detected'      => AEFF_Lead_Capture::forms_detected(),
				// What the credential of this request can reach: only these
				// routes (the site key, AEFF_Connection), or everything its
				// user can (a logged-in user in the browser).
				'credential_scope'    => AEFF_Connection::keyed_request() ? self::NS : 'full',
			),
			200
		);
	}

	/**
	 * The cursor after a change number. Opaque to the caller.
	 *
	 * @param int $seq Change number.
	 * @return string
	 */
	public static function cursor( $seq ) {
		return rtrim( strtr( base64_encode( 'v2.' . (int) $seq ), '+/', '-_' ), '=' ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- An opaque cursor, not obfuscation.
	}

	/**
	 * Decode a cursor to the change number it stands after.
	 *
	 * A cursor from before change numbers (v1: a time and a lead id) counts
	 * as the start, so the caller reads every lead again and loses none; it
	 * matches them by id.
	 *
	 * @param string $cursor Cursor.
	 * @return int|null Change number, or null when the cursor is not valid.
	 */
	public static function decode_cursor( $cursor ) {
		if ( ! is_string( $cursor ) || strlen( $cursor ) > 80 || ! preg_match( '/^[A-Za-z0-9_-]+$/', $cursor ) ) {
			return null;
		}
		$raw = base64_decode( strtr( $cursor, '-_', '+/' ), true ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- An opaque cursor, not obfuscation.
		if ( ! is_string( $raw ) ) {
			return null;
		}
		if ( preg_match( '/^v2\.(0|[1-9][0-9]{0,17})$/', $raw, $m ) ) {
			return (int) $m[1];
		}
		if ( preg_match( '/^v1\.([0-9]{1,11})\.([0-9a-f-]{36})$/', $raw, $m ) && AEFF_Leads::is_uuid( $m[2] ) ) {
			return 0;
		}
		return null;
	}

	/**
	 * GET /leads?since=<cursor>&limit=<1..500>: leads in the order of their
	 * last change (its change number), after the cursor.
	 *
	 * Guarantee: every change is delivered at least once to a caller that
	 * keeps following next_cursor. Only changes up to the high-water mark are
	 * served (see AEFF_Leads::high_water()): while a change has taken its
	 * number and not yet reached its lead row, newer changes wait behind it,
	 * so the cursor never passes a change that has yet to appear. A lead that
	 * changes again moves to its new number and is delivered again; the
	 * caller matches leads by id.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function leads( $request ) {
		global $wpdb;
		$limit = $request->get_param( 'limit' );
		if ( null === $limit ) {
			$limit = self::DEFAULT_LIMIT;
		} elseif ( ! is_string( $limit ) || ! preg_match( '/^[0-9]{1,3}$/', $limit ) || (int) $limit < 1 || (int) $limit > self::MAX_LIMIT ) {
			return self::error( 'invalid_limit', 400 );
		}
		$limit = (int) $limit;
		$since = $request->get_param( 'since' );
		$after = 0;
		$given = null !== $since && '' !== $since;
		if ( $given ) {
			$after = self::decode_cursor( $since );
			if ( null === $after ) {
				return self::error( 'invalid_cursor', 400 );
			}
		}
		$until = AEFF_Leads::high_water();
		if ( null === $until ) {
			return self::error( 'internal_error', 500 );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table, read fresh.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE seq > %d AND seq <= %d ORDER BY seq ASC LIMIT %d', AEFF_Leads::table(), $after, $until, $limit + 1 ), ARRAY_A );
		if ( '' !== (string) $wpdb->last_error || ! is_array( $rows ) ) {
			return self::error( 'internal_error', 500 );
		}
		$has_more = count( $rows ) > $limit;
		$rows     = array_slice( $rows, 0, $limit );
		$leads    = array_map( array( 'AEFF_Leads', 'to_contract' ), $rows );
		if ( $rows ) {
			$last = end( $rows );
			$next = self::cursor( (int) $last['seq'] );
		} else {
			$next = $given ? self::cursor( $after ) : null;
		}
		return new WP_REST_Response(
			array(
				'leads'       => $leads,
				'next_cursor' => $next,
				'has_more'    => $has_more,
			),
			200
		);
	}

	/**
	 * Parse an RFC 3339 time to a MySQL UTC datetime.
	 *
	 * @param mixed $value Value.
	 * @return string|null
	 */
	public static function parse_time( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/^([0-9]{4})-([0-9]{2})-([0-9]{2})T([0-9]{2}):([0-9]{2}):([0-9]{2})(\.[0-9]{1,6})?(Z|[+-][0-9]{2}:[0-9]{2})$/', $value, $m ) ) {
			return null;
		}
		if ( ! checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) || (int) $m[4] > 23 || (int) $m[5] > 59 || (int) $m[6] > 59 ) {
			return null;
		}
		try {
			$time = new DateTimeImmutable( $value );
		} catch ( Exception $e ) {
			return null;
		}
		$unix = $time->getTimestamp();
		if ( $unix < 946684800 || $unix > time() + DAY_IN_SECONDS ) {
			return null;
		}
		return AEFF_Leads::datetime( $unix );
	}

	/**
	 * POST /leads/<id>/google-ads-upload: Ad-Efficiency's upload result. Only
	 * the upload fields change; every field is checked and anything else is
	 * refused with 400. An uploaded lead cannot become refused, only an
	 * uploaded lead can become retracted, and a retracted lead is final: 409
	 * otherwise, lead unchanged.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public function upload( $request ) {
		$row = AEFF_Leads::find( (string) $request['id'] );
		if ( ! $row ) {
			return self::error( 'not_found', 404 );
		}
		$body = $request->get_json_params();
		if ( ! is_array( $body ) || array() === $body || array_keys( $body ) === range( 0, count( $body ) - 1 ) ) {
			return self::error( 'invalid_request', 400 );
		}
		$allowed = array( 'status', 'at', 'customer_id', 'conversion_action', 'message' );
		if ( array_diff( array_keys( $body ), $allowed ) ) {
			return self::error( 'invalid_request', 400 );
		}
		foreach ( array( 'status', 'at', 'customer_id', 'conversion_action' ) as $key ) {
			if ( ! isset( $body[ $key ] ) || ! is_string( $body[ $key ] ) ) {
				return self::error( 'invalid_request', 400 );
			}
		}
		$message = array_key_exists( 'message', $body ) ? $body['message'] : null;
		$at      = self::parse_time( $body['at'] );
		$valid   = in_array( $body['status'], AEFF_Leads::UPLOAD_STATUSES, true )
			&& null !== $at
			&& preg_match( '/^[0-9]{10}$/', $body['customer_id'] )
			&& preg_match( '/^customers\/[0-9]{10}\/conversionActions\/[0-9]{1,20}$/', $body['conversion_action'] )
			&& ( null === $message || ( is_string( $message ) && self::length( $message ) <= 300 && ! preg_match( '/[\x00-\x1F\x7F]/', $message ) && wp_check_invalid_utf8( $message ) === $message ) );
		if ( ! $valid ) {
			return self::error( 'invalid_request', 400 );
		}
		// Which upload statuses the lead may have now, checked in the UPDATE
		// itself so a concurrent change cannot slip in between. A retracted
		// lead is in none of them.
		$from    = array(
			'uploaded'  => array( 'none', 'uploaded', 'refused' ),
			'refused'   => array( 'none', 'refused' ),
			'retracted' => array( 'uploaded' ),
		);
		$from    = $from[ $body['status'] ];
		$changed = AEFF_Leads::set_upload(
			$row['lead_id'],
			array(
				'status'            => $body['status'],
				'at'                => $at,
				'customer_id'       => $body['customer_id'],
				'conversion_action' => $body['conversion_action'],
				'message'           => null === $message || '' === $message ? null : $message,
			),
			$from
		);
		$row     = false === $changed ? null : AEFF_Leads::find( $row['lead_id'] );
		if ( ! $row ) {
			return self::error( 'internal_error', 500 );
		}
		if ( 1 === $changed ) {
			return new WP_REST_Response( AEFF_Leads::to_contract( $row ), 200 );
		}
		if ( 'retracted' === $row['upload_status'] ) {
			return self::error( 'retracted', 409 );
		}
		if ( 'retracted' === $body['status'] ) {
			return self::error( 'not_uploaded', 409 );
		}
		if ( ! in_array( $row['upload_status'], $from, true ) ) {
			return self::error( 'conflict', 409 );
		}
		// The lead was in an allowed status and still nothing was written
		// (the write came too late for its change number): the caller tries again.
		return self::error( 'internal_error', 500 );
	}

	/**
	 * Character length of a string.
	 *
	 * @param string $text Text.
	 * @return int
	 */
	private static function length( $text ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $text, 'UTF-8' ) : strlen( $text );
	}

	/**
	 * Whether a request is for this plugin's namespace.
	 *
	 * @param mixed $request Request.
	 * @return bool
	 */
	private static function ours( $request ) {
		return $request instanceof WP_REST_Request && self::in_namespace( $request->get_route() );
	}

	/**
	 * Whether a REST route is this plugin's namespace or below it.
	 *
	 * @param mixed $route Route.
	 * @return bool
	 */
	public static function in_namespace( $route ) {
		$route = is_string( $route ) ? '/' . ltrim( $route, '/' ) : '';
		return '/' . self::NS === $route || 0 === strpos( $route, '/' . self::NS . '/' );
	}

	/**
	 * Every error reply of this namespace, including WordPress's own (a wrong
	 * application password, an unknown route), becomes {"code","message"}
	 * with this plugin's own wording.
	 *
	 * @param mixed $response Response.
	 * @param mixed $server   Server.
	 * @param mixed $request  Request.
	 * @return mixed
	 */
	public function shape_errors( $response, $server = null, $request = null ) {
		unset( $server );
		if ( ! self::ours( $request ) || ! $response instanceof WP_HTTP_Response ) {
			return $response;
		}
		$status = (int) $response->get_status();
		if ( $status < 400 ) {
			return $response;
		}
		$data = $response->get_data();
		$code = is_array( $data ) && isset( $data['code'] ) && is_string( $data['code'] ) ? $data['code'] : '';
		if ( ! isset( self::MESSAGES[ $code ] ) ) {
			$code = isset( self::STATUS_CODES[ $status ] ) ? self::STATUS_CODES[ $status ] : 'internal_error';
		}
		if ( ! isset( self::STATUS_CODES[ $status ] ) ) {
			$status = $status >= 500 ? 500 : 400;
		}
		$response->set_status( $status );
		if ( 503 === $status ) {
			$response->header( 'Retry-After', '60' );
		}
		$response->set_data(
			array(
				'code'    => $code,
				'message' => self::MESSAGES[ $code ],
			)
		);
		return $response;
	}

	/**
	 * No CORS headers on this namespace: only servers call it.
	 *
	 * @param mixed $served  Whether the request was served.
	 * @param mixed $result  Result.
	 * @param mixed $request Request.
	 * @param mixed $server  Server.
	 * @return mixed
	 */
	public function no_cors( $served, $result = null, $request = null, $server = null ) {
		unset( $result, $server );
		if ( self::ours( $request ) && ! headers_sent() ) {
			foreach ( array( 'Access-Control-Allow-Origin', 'Access-Control-Allow-Methods', 'Access-Control-Allow-Credentials', 'Access-Control-Allow-Headers', 'Access-Control-Expose-Headers' ) as $header ) {
				header_remove( $header );
			}
		}
		return $served;
	}
}
