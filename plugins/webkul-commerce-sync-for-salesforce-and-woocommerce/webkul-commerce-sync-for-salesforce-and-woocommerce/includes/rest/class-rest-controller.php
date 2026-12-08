<?php
/**
 * Base REST controller.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

use Webkul\SalesforceConnector\Core\Capabilities;

defined( 'ABSPATH' ) || exit;

/**
 * Shared helpers. Every route requires the `manage_wksfc` capability unless stated otherwise.
 */
abstract class Rest_Controller {

	const NS = 'wksfc/v1';

	/**
	 * Register routes.
	 */
	abstract public function register_routes();

	/**
	 * Permission callback.
	 *
	 * @return bool|\WP_Error
	 */
	public function can_manage() {
		if ( Capabilities::current_user_can() ) {
			return true;
		}
		return new \WP_Error( 'rest_forbidden', __( 'You are not allowed to manage the Webkul Commerce Data Sync for Salesforce and WooCommerce.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => rest_authorization_required_code() ) );
	}

	/**
	 * Shorthand to register.
	 *
	 * @param string $route   Route.
	 * @param array  $methods Map method => [callback, args].
	 */
	protected function route( $route, array $methods ) {
		$defs = array();
		foreach ( $methods as $method => $def ) {
			$defs[] = array(
				'methods'             => $method,
				'callback'            => array( $this, $def[0] ),
				'permission_callback' => $def[2] ?? array( $this, 'can_manage' ),
				'args'                => $def[1] ?? array(),
			);
		}
		register_rest_route( self::NS, $route, $defs );
	}

	/**
	 * Integer id arg.
	 *
	 * @return array
	 */
	protected function id_arg() {
		return array(
			'id' => array(
				'type'              => 'integer',
				'required'          => true,
				'sanitize_callback' => 'absint',
			),
		);
	}

	/**
	 * Normalise a WP_Error for REST (adds 400 status when missing).
	 *
	 * @param \WP_Error $error Error.
	 * @param int       $status Status.
	 * @return \WP_Error
	 */
	protected function error( \WP_Error $error, $status = 400 ) {
		$data = $error->get_error_data();
		if ( ! is_array( $data ) || empty( $data['status'] ) || $data['status'] >= 500 || 401 === (int) $data['status'] ) {
			$error->add_data( array_merge( is_array( $data ) ? $data : array(), array( 'status' => $status ) ) );
		}
		return $error;
	}
}
