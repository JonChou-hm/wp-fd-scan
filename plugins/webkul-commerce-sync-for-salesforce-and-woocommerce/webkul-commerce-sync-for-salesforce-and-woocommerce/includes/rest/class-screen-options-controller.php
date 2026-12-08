<?php
/**
 * Screen Options endpoint (per-user table columns and items per page).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

use Webkul\SalesforceConnector\Admin\Screen_Options;

defined( 'ABSPATH' ) || exit;

/**
 * POST /wksfc/v1/screen-options.
 */
class Screen_Options_Controller extends Rest_Controller {

	/**
	 * Register routes.
	 */
	public function register_routes() {
		$this->route(
			'/screen-options',
			array(
				'GET'  => array( 'get_items' ),
				'POST' => array(
					'save_item',
					array(
						'table'    => array(
							'type'              => 'string',
							'required'          => true,
							'maxLength'         => 40,
							'sanitize_callback' => 'sanitize_key',
						),
						'hidden'   => array(
							'type'     => 'array',
							'default'  => array(),
							'maxItems' => Screen_Options::MAX_HIDDEN,
							'items'    => array(
								'type'      => 'string',
								'maxLength' => 40,
							),
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => Screen_Options::DEFAULT_PER_PAGE,
							'minimum' => 1,
							'maximum' => Screen_Options::MAX_PER_PAGE,
						),
					),
				),
			)
		);
	}

	/**
	 * GET – every table's preferences for the current user.
	 *
	 * @return \WP_REST_Response
	 */
	public function get_items() {
		return rest_ensure_response( (object) Screen_Options::get() );
	}

	/**
	 * POST – save one table's preferences.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function save_item( \WP_REST_Request $request ) {
		$saved = Screen_Options::save( $request['table'], (array) $request['hidden'], (int) $request['per_page'] );
		if ( is_wp_error( $saved ) ) {
			return $this->error( $saved );
		}
		return rest_ensure_response( $saved );
	}
}
