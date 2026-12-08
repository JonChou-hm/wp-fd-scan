<?php
/**
 * REST routes under /wp-json/kairopop/v1 (docs/baglanti-sozlesmesi.md §3, §5.1).
 *
 * @package Kairopop
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the plugin's REST routes.
 */
class Kairopop_Rest {

	const NAMESPACE_V1 = 'kairopop/v1';

	/**
	 * API route prefixes the admin may reach through the proxy.
	 */
	/**
	 * Marks a proxied file response for serve_raw().
	 */
	const RAW_HEADER = 'X-Kairopop-Raw';

	const ADMIN_PREFIXES = array(
		'activities',
		'campaigns',
		'companion',
		'designs',
		'discounts',
		'embed-status',
		'experiments',
		'store',
		'templates',
		'billing',
		'integrations',
		'design-assets',
		'agent',
	);

	/**
	 * Hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );
		add_filter( 'rest_pre_serve_request', array( __CLASS__, 'serve_raw' ), 99, 2 );
	}

	/**
	 * Registers routes.
	 *
	 * @return void
	 */
	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/connect/verify',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'Kairopop_Connection', 'verify' ),
				// Public on purpose: the Kairopop API calls it while an admin connects the
				// store. It changes nothing and answers only for the pending connect_id, with
				// an HMAC proof; any other request gets a 404.
				'permission_callback' => '__return_true',
				'args'                => array(
					'connect_id' => array(
						'type'     => 'string',
						'required' => true,
					),
				),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/storefront/(?P<path>config|events|leads|leads/[0-9a-f\-]{36}/step|code)',
			array(
				'methods'             => array( 'GET', 'POST' ),
				'callback'            => array( __CLASS__, 'proxy_storefront' ),
				// Shoppers, signed in or not, like Shopify's App Proxy: no capability, but writes need the page's nonce.
				'permission_callback' => array( __CLASS__, 'storefront_permission' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			'/api/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( __CLASS__, 'status' ),
				'permission_callback' => array( 'Kairopop_Signer', 'verify' ),
			)
		);

		register_rest_route(
			self::NAMESPACE_V1,
			// Dots for skin image file names (design-assets/<folder>/<file>.webp).
			'/admin/(?P<path>[A-Za-z0-9_\-/.]+)',
			array(
				'methods'             => array( 'GET', 'POST', 'PUT', 'PATCH', 'DELETE' ),
				'callback'            => array( __CLASS__, 'proxy_admin' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_woocommerce' );
				},
			)
		);
	}

	/**
	 * Storefront proxy access: reads are open, writes (events, leads, codes) need
	 * the wp_rest nonce of the page (Kairopop_Storefront::config() restNonce, sent
	 * as _wpnonce). WordPress itself checks it only for signed-in users.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return true|WP_Error
	 */
	public static function storefront_permission( WP_REST_Request $request ) {
		if ( 'GET' === $request->get_method() ) {
			return true;
		}
		$nonce = (string) $request->get_param( '_wpnonce' );
		if ( '' !== $nonce && false !== wp_verify_nonce( $nonce, 'wp_rest' ) ) {
			return true;
		}
		return new WP_Error( 'rest_cookie_invalid_nonce', __( 'Cookie check failed', 'kairopop' ), array( 'status' => 403 ) );
	}

	/**
	 * Plugin health for the API's embed check (§5.3).
	 *
	 * The plugin itself puts the runtime on the storefront, so a signed answer
	 * means it is installed, active and connected.
	 *
	 * @return WP_REST_Response
	 */
	public static function status() {
		$theme    = wp_get_theme();
		$response = new WP_REST_Response(
			array(
				'plugin_version'  => KAIROPOP_VERSION,
				'runtime_enabled' => true,
				'settings_url'    => admin_url( 'admin.php?page=' . Kairopop_Admin_Page::SLUG ),
				'theme'           => array(
					'name'        => $theme->get( 'Name' ),
					'stylesheet'  => $theme->get_stylesheet(),
					'block_theme' => function_exists( 'wp_is_block_theme' ) && wp_is_block_theme(),
				),
				'cache_plugins'   => self::cache_plugins(),
			)
		);
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Page cache plugins that may serve stale storefront pages.
	 *
	 * @return string[]
	 */
	private static function cache_plugins() {
		$known = array(
			'wp-rocket'         => defined( 'WP_ROCKET_VERSION' ),
			'litespeed-cache'   => defined( 'LSCWP_V' ),
			'w3-total-cache'    => defined( 'W3TC' ),
			'wp-super-cache'    => defined( 'WPCACHEHOME' ),
			'wp-fastest-cache'  => class_exists( 'WpFastestCache' ),
			'sg-cachepress'     => defined( 'SG_OPTIMIZER_VERSION' ),
			'autoptimize'       => defined( 'AUTOPTIMIZE_PLUGIN_VERSION' ),
			'breeze'            => defined( 'BREEZE_VERSION' ),
		);
		return array_keys( array_filter( $known ) );
	}

	/**
	 * Forwards a storefront request to /api/v1/storefront/*, signed with the shopper's IP (§5.2).
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function proxy_storefront( WP_REST_Request $request ) {
		$query = $request->get_query_params();
		unset( $query['_wpnonce'], $query['rest_route'] );

		$result = Kairopop_Api_Client::request(
			$request->get_method(),
			'storefront/' . $request['path'],
			array(
				'body'      => 'POST' === $request->get_method() ? $request->get_body() : null,
				'query'     => http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ),
				'client_ip' => class_exists( 'WC_Geolocation' ) ? WC_Geolocation::get_ip_address() : '',
				'timeout'   => 5,
			)
		);
		if ( is_wp_error( $result ) ) {
			$response = new WP_REST_Response( array( 'code' => 'storefront.unavailable' ), 503 );
		} else {
			$data = $result['data'];
			// No credit link on the shopper's site from this plugin (WordPress.org guideline 10).
			if ( 'config' === $request['path'] && is_array( $data ) ) {
				unset( $data['branding'] );
			}
			$response = new WP_REST_Response( $data, $result['status'] );
		}
		$response->header( 'Cache-Control', 'no-store' );
		return $response;
	}

	/**
	 * Forwards an admin request to the API, signed for the current user.
	 *
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response|WP_Error
	 */
	public static function proxy_admin( WP_REST_Request $request ) {
		$path   = trim( (string) $request['path'], '/' );
		$prefix = strtok( $path, '/' );
		if ( ! in_array( $prefix, self::ADMIN_PREFIXES, true ) || false !== strpos( $path, '..' ) ) {
			return new WP_Error( 'rest_no_route', __( 'No route was found matching the URL and request method.', 'kairopop' ), array( 'status' => 404 ) );
		}

		$query = $request->get_query_params();
		unset( $query['_wpnonce'], $query['rest_route'] );

		$result = Kairopop_Api_Client::request(
			$request->get_method(),
			$path,
			array(
				'body'  => $request->get_body(),
				'query' => http_build_query( $query, '', '&', PHP_QUERY_RFC3986 ),
				'user'  => 'wp:' . get_current_user_id(),
			)
		);
		if ( is_wp_error( $result ) ) {
			$result->add_data( array( 'status' => 502 ) );
			return $result;
		}
		if ( null !== $result['file'] ) {
			$response = new WP_REST_Response( $result['file']['body'], $result['status'] );
			$response->header( 'Content-Type', $result['file']['type'] );
			if ( '' !== $result['file']['disposition'] ) {
				$response->header( 'Content-Disposition', $result['file']['disposition'] );
			}
			$response->header( 'Cache-Control', 'no-store' );
			// Served from the site's origin: never sniffed, and an SVG opened on its own runs nothing.
			$response->header( 'X-Content-Type-Options', 'nosniff' );
			$response->header( 'Content-Security-Policy', "default-src 'none'; style-src 'unsafe-inline'; sandbox" );
			$response->header( self::RAW_HEADER, '1' );
			return $response;
		}
		return new WP_REST_Response( $result['data'], $result['status'] );
	}

	/**
	 * Sends a proxied file as its bytes; the REST server would JSON-encode it.
	 *
	 * @param bool             $served  Whether the request was already served.
	 * @param WP_HTTP_Response $result  Response.
	 * @return bool
	 */
	public static function serve_raw( $served, $result ) {
		if ( $served || ! $result instanceof WP_HTTP_Response ) {
			return $served;
		}
		$headers = $result->get_headers();
		if ( empty( $headers[ self::RAW_HEADER ] ) ) {
			return $served;
		}
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- binary file from the Kairopop API.
		echo $result->get_data();
		return true;
	}
}
