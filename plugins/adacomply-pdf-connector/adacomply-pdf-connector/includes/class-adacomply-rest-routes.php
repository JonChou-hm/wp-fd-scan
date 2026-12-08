<?php
/**
 * Registers the adacomply/v1 REST routes.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Routes are public at the WordPress level; each callback checks the HMAC itself.
 * They work with pretty permalinks (/wp-json/...) and plain ones (?rest_route=...).
 */
final class ADAComply_Rest_Routes {

	const NAMESPACE_V1 = 'adacomply/v1';

	/**
	 * Hooked to rest_api_init.
	 */
	public static function register() {
		register_rest_route(
			self::NAMESPACE_V1,
			'/receive',
			array(
				array(
					'methods'             => WP_REST_Server::READABLE,
					'callback'            => array( 'ADAComply_Receive_Controller', 'health' ),
					'permission_callback' => '__return_true',
				),
				array(
					'methods'             => WP_REST_Server::CREATABLE,
					'callback'            => array( 'ADAComply_Receive_Controller', 'receive' ),
					'permission_callback' => '__return_true',
				),
			)
		);
		register_rest_route(
			self::NAMESPACE_V1,
			'/pdfs',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( 'ADAComply_Pdf_List', 'authorize' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'expires' => array( 'type' => 'string' ),
					'sig'     => array( 'type' => 'string' ),
				),
			)
		);
	}
}
