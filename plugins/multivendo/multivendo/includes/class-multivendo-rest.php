<?php
/**
 * REST route MultiVendo calls right after the merchant approved access.
 *
 * @package MultiVendo
 */

defined( 'ABSPATH' ) || exit;

/**
 * POST /wp-json/multivendo/v1/connection
 *
 * MultiVendo calls it with the WooCommerce API keys the merchant just
 * approved (HTTP Basic auth), so only MultiVendo can hand the store its
 * connection. The answer tells MultiVendo the store name and admin email.
 */
class MultiVendo_Rest {

	const NAMESPACE_V1 = 'multivendo/v1';

	public static function init() {
		add_action( 'rest_api_init', array( __CLASS__, 'register_routes' ) );

		// WooCommerce only authenticates its API keys on its own routes; this
		// makes it authenticate them on ours too.
		add_filter( 'woocommerce_rest_is_request_to_rest_api', array( __CLASS__, 'authenticate_our_routes' ) );
	}

	/**
	 * @param bool $is_rest_api Whether WooCommerce treats the request as its API.
	 * @return bool
	 */
	public static function authenticate_our_routes( $is_rest_api ) {
		if ( $is_rest_api ) {
			return true;
		}

		$uri = isset( $_SERVER['REQUEST_URI'] ) ? esc_url_raw( wp_unslash( $_SERVER['REQUEST_URI'] ) ) : '';

		return false !== strpos( $uri, trailingslashit( rest_get_url_prefix() ) . self::NAMESPACE_V1 . '/' )
			|| false !== strpos( $uri, 'rest_route=/' . self::NAMESPACE_V1 . '/' )
			|| false !== strpos( $uri, 'rest_route=%2F' . str_replace( '/', '%2F', self::NAMESPACE_V1 ) );
	}

	public static function register_routes() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/connection',
			array(
				'methods'             => WP_REST_Server::CREATABLE,
				'callback'            => array( __CLASS__, 'save_connection' ),
				'permission_callback' => static function () {
					return current_user_can( 'manage_woocommerce' );
				},
				'args'                => array(
					'instance_id' => array(
						'type'     => 'string',
						'required' => true,
						'pattern'  => '^[A-Za-z0-9-]{8,64}$',
					),
					'site_secret' => array(
						'type'      => 'string',
						'required'  => true,
						'minLength' => 32,
					),
					'api_url'     => array(
						'type'     => 'string',
						'format'   => 'uri',
						'required' => true,
					),
					'app_url'     => array(
						'type'     => 'string',
						'format'   => 'uri',
						'required' => true,
					),
				),
			)
		);
	}

	/**
	 * @param WP_REST_Request $request Request.
	 * @return WP_REST_Response
	 */
	public static function save_connection( $request ) {
		MultiVendo_Connection::save(
			array(
				'instance_id' => $request['instance_id'],
				'site_secret' => $request['site_secret'],
				'api_url'     => $request['api_url'],
				'app_url'     => $request['app_url'],
			)
		);

		return rest_ensure_response(
			array(
				'site_name'      => get_bloginfo( 'name' ),
				'home_url'       => home_url( '/' ),
				'admin_email'    => get_option( 'admin_email' ),
				'wp_version'     => get_bloginfo( 'version' ),
				'wc_version'     => defined( 'WC_VERSION' ) ? WC_VERSION : null,
				'php_version'    => PHP_VERSION,
				'plugin_version' => MULTIVENDO_VERSION,
				'currency'       => function_exists( 'get_woocommerce_currency' ) ? get_woocommerce_currency() : null,
				'hpos'           => class_exists( \Automattic\WooCommerce\Utilities\OrderUtil::class ) && \Automattic\WooCommerce\Utilities\OrderUtil::custom_orders_table_usage_is_enabled(),
			)
		);
	}
}
