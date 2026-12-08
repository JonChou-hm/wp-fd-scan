<?php
/**
 * The one public route: while a store admin is connecting, the Webnotics CRO Audit service reads
 * the challenge from here to confirm this plugin runs on this site.
 *
 * @package Webnotics_CRO_Audit_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * GET /wp-json/auditra-cro/v1/challenge
 */
class Auditra_Cro_Rest {

	const NS = 'auditra-cro/v1';

	/**
	 * Registers the routes.
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register' ) );
		add_filter( 'rest_post_dispatch', array( __CLASS__, 'no_cache' ), 10, 3 );
	}

	/**
	 * Answers from these routes belong to one store and change often, so they are never
	 * cached: not by the browser, and not by a host page cache that ignores the login.
	 *
	 * @param WP_HTTP_Response $response Result to send.
	 * @param WP_REST_Server   $server   REST server.
	 * @param WP_REST_Request  $request  Request.
	 * @return WP_HTTP_Response
	 */
	public static function no_cache( $response, $server, $request ) {
		if ( $response instanceof WP_HTTP_Response && 0 === strpos( (string) $request->get_route(), '/' . self::NS . '/' ) ) {
			foreach ( wp_get_nocache_headers() as $name => $value ) {
				if ( is_string( $value ) && '' !== $value ) {
					$response->header( $name, $value );
				}
			}
			$response->header( 'Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0, private' );
		}
		return $response;
	}

	/**
	 * Route registration.
	 */
	public static function register() {
		self::register_admin_routes();
		register_rest_route(
			self::NS,
			'/challenge',
			array(
				'methods'             => 'GET',
				'callback'            => array( __CLASS__, 'challenge' ),
				// Public on purpose: the service calls it without a login. It only answers
				// for the ten minutes after an admin pressed Connect, and the value is single use.
				'permission_callback' => '__return_true',
			)
		);
	}

	/**
	 * Admin routes used by the plugin's screen. The browser never sees the API key: these
	 * routes check the user and the REST nonce, then call the service from PHP.
	 */
	public static function register_admin_routes() {
		$admin = array( __CLASS__, 'can_manage' );
		$id    = '(?P<id>[a-z0-9]{10,40})';
		register_rest_route(
			self::NS,
			'/audits',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => self::proxy( 'GET', '/api/woo/audits' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'POST',
					'callback'            => fn() => self::proxy( 'POST', '/api/woo/audits', array() ),
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/audits/' . $id,
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn( $req ) => self::proxy( 'GET', '/api/woo/audits/' . $req['id'] ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'act' ),
					'permission_callback' => $admin,
					'args'                => array(
						'intent' => array(
							'required' => true,
							'type'     => 'string',
							'enum'     => array( 'start', 'stop', 'resume' ),
						),
						'paths'  => array(
							'type'     => 'array',
							'items'    => array( 'type' => 'string' ),
							'maxItems' => 500,
						),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/billing',
			array(
				array(
					'methods'             => 'GET',
					'callback'            => fn() => self::proxy( 'GET', '/api/woo/billing' ),
					'permission_callback' => $admin,
				),
				array(
					'methods'             => 'POST',
					'callback'            => array( __CLASS__, 'save_billing' ),
					'permission_callback' => $admin,
				),
			)
		);
		register_rest_route(
			self::NS,
			'/plans',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => self::proxy( 'GET', '/api/woo/plans' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/checkout',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'checkout' ),
				'permission_callback' => $admin,
				'args'                => array(
					'kind'  => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'plan', 'pack' ),
					),
					'plan'  => array(
						'type' => 'string',
						'enum' => array( 'STARTER', 'GROWTH', 'SCALE' ),
					),
					'pages' => array( 'type' => 'integer' ),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/portal',
			array(
				'methods'             => 'POST',
				'callback'            => fn() => self::proxy( 'POST', '/api/woo/portal', array( 'returnUrl' => Auditra_Cro_Admin::screen_url( 'billing' ) ) ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/invoices',
			array(
				'methods'             => 'GET',
				'callback'            => fn() => self::proxy( 'GET', '/api/woo/invoices' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/invoices/' . $id,
			array(
				'methods'             => 'GET',
				'callback'            => fn( $req ) => self::proxy( 'GET', '/api/woo/invoices/' . $req['id'] ),
				'permission_callback' => $admin,
			)
		);
		// The review question: kept in this user's meta, never sent to the service.
		register_rest_route(
			self::NS,
			'/review/seen',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'review_seen' ),
				'permission_callback' => $admin,
			)
		);
		register_rest_route(
			self::NS,
			'/review',
			array(
				'methods'             => 'POST',
				'callback'            => array( __CLASS__, 'review_answer' ),
				'permission_callback' => $admin,
				'args'                => array(
					'answer' => array(
						'required' => true,
						'type'     => 'string',
						'enum'     => array( 'review', 'later', 'never' ),
					),
				),
			)
		);
		register_rest_route(
			self::NS,
			'/audits/' . $id . '/report',
			array(
				'methods'             => 'GET',
				'callback'            => fn( $req ) => self::proxy( 'GET', '/api/woo/audits/' . $req['id'] . '/report' ),
				'permission_callback' => $admin,
			)
		);
	}

	/**
	 * Only store managers, and only while connected.
	 *
	 * @return bool|WP_Error
	 */
	public static function can_manage() {
		if ( ! current_user_can( Auditra_Cro_Admin::CAPABILITY ) ) {
			return false;
		}
		if ( ! Auditra_Cro_Api::is_connected() ) {
			return new WP_Error( 'auditra_cro_not_connected', __( 'Connect your store first.', 'webnotics-cro-audit-for-woocommerce' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Start, stop or resume an audit.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function act( $req ) {
		$body = array( 'intent' => $req['intent'] );
		if ( 'start' === $req['intent'] ) {
			$body['paths'] = array_values( array_map( 'strval', (array) $req['paths'] ) );
		}
		return self::proxy( 'POST', '/api/woo/audits/' . $req['id'], $body );
	}

	/**
	 * This user opened a finished report. Safe to call again: only the first time is kept.
	 *
	 * @return WP_REST_Response
	 */
	public static function review_seen() {
		Auditra_Cro_Admin::review_seen();
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * This user's answer to the review question: review, later or never.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response
	 */
	public static function review_answer( $req ) {
		Auditra_Cro_Admin::review_answer( (string) $req['answer'] );
		return new WP_REST_Response( array( 'ok' => true ), 200 );
	}

	/**
	 * Stripe Checkout for a plan or a credit pack. Returns the Stripe page to open.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function checkout( $req ) {
		$body = array(
			'kind'      => $req['kind'],
			'returnUrl' => Auditra_Cro_Admin::screen_url( 'billing' ),
		);
		if ( 'plan' === $req['kind'] ) {
			$body['plan'] = (string) $req['plan'];
		} else {
			$body['pages'] = (int) $req['pages'];
		}
		return self::proxy( 'POST', '/api/woo/checkout', $body );
	}

	/**
	 * Billing details for invoices. The service checks every field.
	 *
	 * @param WP_REST_Request $req Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function save_billing( $req ) {
		$body = array();
		foreach ( array( 'name', 'email', 'gstin', 'line1', 'line2', 'city', 'postalCode', 'country', 'stateCode' ) as $field ) {
			$body[ $field ] = sanitize_text_field( (string) $req->get_param( $field ) );
		}
		return self::proxy( 'POST', '/api/woo/billing', $body );
	}

	/**
	 * Passes a call through to the service and its answer back to the screen.
	 *
	 * @param string     $method GET or POST.
	 * @param string     $path   Service path.
	 * @param array|null $body   JSON body.
	 * @return WP_REST_Response|WP_Error
	 */
	private static function proxy( $method, $path, $body = null ) {
		$res = Auditra_Cro_Api::request( $method, $path, $body );
		if ( is_wp_error( $res ) ) {
			$status = (int) $res->get_error_data();
			if ( 401 === $status ) {
				Auditra_Cro_Api::forget();
			}
			return new WP_Error( 'auditra_cro_service', $res->get_error_message(), array( 'status' => $status >= 400 ? $status : 502 ) );
		}
		return new WP_REST_Response( $res, 200 );
	}

	/**
	 * The pending challenge, or 404 when no connection is in progress.
	 *
	 * @return WP_REST_Response
	 */
	public static function challenge() {
		$challenge = get_transient( Auditra_Cro_Api::CHALLENGE );
		if ( ! is_string( $challenge ) || '' === $challenge ) {
			return new WP_REST_Response( array( 'error' => 'no_pending_connection' ), 404 );
		}
		return new WP_REST_Response( array( 'challenge' => $challenge ), 200 );
	}
}
