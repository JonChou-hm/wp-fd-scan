<?php
/**
 * GET /smie/v1/status — informații despre mediu (versiuni, limita de upload).
 *
 * @package SavuMarius\ImportExport
 */

namespace SavuMarius\ImportExport\Rest;

use SavuMarius\ImportExport\Install\Schema;
use SavuMarius\ImportExport\Plugin;
use WP_REST_Response;
use WP_REST_Server;

defined( 'ABSPATH' ) || exit;

/**
 * Starea plugin-ului și a serverului.
 */
class StatusController extends Controller {

	/**
	 * Înregistrează rutele.
	 */
	public function register_routes() {
		register_rest_route(
			self::NAMESPACE,
			'/status',
			array(
				'methods'             => WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_status' ),
				'permission_callback' => array( $this, 'permission_check' ),
			)
		);
	}

	/**
	 * Răspunsul.
	 *
	 * @return WP_REST_Response
	 */
	public function get_status() {
		return new WP_REST_Response(
			array(
				'plugin_version'   => Plugin::VERSION,
				'db_version'       => (int) get_option( Schema::OPTION, 0 ),
				'php_version'      => PHP_VERSION,
				'wp_version'       => get_bloginfo( 'version' ),
				'wc_version'       => defined( 'WC_VERSION' ) ? WC_VERSION : '',
				'max_upload_bytes' => (int) wp_max_upload_size(),
				'xlsx_supported'   => class_exists( 'ZipArchive' ) && class_exists( 'XMLReader' ),
				'action_scheduler' => function_exists( 'as_enqueue_async_action' ),
			)
		);
	}
}
