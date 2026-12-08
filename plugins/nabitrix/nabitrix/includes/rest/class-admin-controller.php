<?php
/**
 * Base for administrator-only REST controllers.
 *
 * @package Nabitrix
 */

namespace Nabitrix\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * Shared namespace, permission check and argument definitions.
 */
abstract class Admin_Controller {

	/**
	 * Route namespace shared by all Nabitrix routes.
	 */
	const REST_NAMESPACE = 'nabitrix/v1';

	/**
	 * Registers this controller's routes.
	 *
	 * @return void
	 */
	abstract public function register_routes();

	/**
	 * Permission check: administrators only. WordPress turns `false` into 401 (logged out) or 403.
	 *
	 * @return bool
	 */
	public function can_manage() {
		return current_user_can( 'manage_options' );
	}

	/**
	 * Argument definition for the `range` parameter.
	 *
	 * @return array
	 */
	protected function range_arg() {
		return array(
			'type'              => 'integer',
			'default'           => 30,
			'enum'              => \Nabitrix\Stats_Repository::ALLOWED_RANGES,
			'sanitize_callback' => 'absint',
			'validate_callback' => 'rest_validate_request_arg',
		);
	}
}
