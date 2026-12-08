<?php // phpcs:ignore Class file names should be based on the class name with "class-" prepended.
if ( ! defined( 'ABSPATH' ) ) {
/**
 * class-wpext-dealpulse-api-loader.
 *
 * @package WPEXT_Dealpulse
 */
	exit;
}

/**
 * Registers {@see WPEXT_DEALPULSE_API_Base} subclasses.
 *
 * @package WPEXT_Dealpulse
 */
class WPEXT_DEALPULSE_API_Loader {

	public const REST_NAMESPACE = 'wpext-dealpulse/v1';

	/**
	 * Summary.
	 * @var self|null
	 */
	private static $ins = null;

	/**
	 * Summary.
	 * @var array<string, array<string, WPEXT_DEALPULSE_API_Base>>
	 */
	private static $registered_apis = array();

	/**
	 * Summary.
	 * @return self
	 */
	public static function get_instance() {
		if ( null === self::$ins ) {
			self::$ins = new self();
		}

		return self::$ins;
	}

	/**
	 * Summary.
	 * @param class-string<WPEXT_DEALPULSE_API_Base> $api_class Class name.
	 * @return void
	 */
	public static function register( $api_class ) {
		if ( ! class_exists( $api_class ) || ! is_subclass_of( $api_class, 'WPEXT_DEALPULSE_API_Base' ) ) {
			return;
		}

		if ( ! method_exists( $api_class, 'get_instance' ) ) {
			return;
		}

		/** @var WPEXT_DEALPULSE_API_Base $api_obj */
		$api_obj = $api_class::get_instance();

		if ( empty( $api_obj->route ) ) {
			return;
		}

		$slug = strtolower( $api_class );
		$slug = preg_replace( '/^wpext_dealpulse_api_/', '', $slug );
		if ( '' === $slug ) {
			return;
		}

		if ( ! isset( self::$registered_apis[ $api_obj->route ] ) ) {
			self::$registered_apis[ $api_obj->route ] = array();
		}

		self::$registered_apis[ $api_obj->route ][ $slug ] = $api_obj;
	}

	/**
	 * Summary.
	 * @return void
	 */
	public static function register_routes() {
		foreach ( self::$registered_apis as $route => $registered_api ) {
			if ( empty( $registered_api ) ) {
				continue;
			}

			$api_group = array_map(
				static function ( $api ) {
					/** @var WPEXT_DEALPULSE_API_Base $api */
					if ( empty( $api->method ) ) {
						return false;
					}

					$route_args = array(
						'methods'             => $api->method,
						'callback'            => array( $api, 'api_call' ),
						'permission_callback' => array( $api, 'rest_public_permission_callback' ),
					);

					if ( false === $api->public_api ) {
						$route_args['permission_callback'] = array( $api, 'rest_permission_callback' );
					}

					if ( is_array( $api->request_args ) && ! empty( $api->request_args ) ) {
						$route_args['args'] = $api->request_args;
					}

					return $route_args;
				},
				$registered_api
			);

			$api_group = array_values( array_filter( $api_group ) );

			if ( ! empty( $api_group ) ) {
				register_rest_route( self::REST_NAMESPACE, $route, $api_group );
			}
		}

		/**
		 * Summary.
		 * @param array<string, array<string, WPEXT_DEALPULSE_API_Base>> $registered_apis Registered.
		 */
		do_action( 'wpext_dealpulse_api_routes_registered', self::$registered_apis );
	}
}

add_action( 'rest_api_init', array( 'WPEXT_DEALPULSE_API_Loader', 'register_routes' ) );
