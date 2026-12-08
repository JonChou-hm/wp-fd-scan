<?php
/**
 * Registers REST controllers.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * REST bootstrap.
 */
class Rest_Bootstrap {

	/**
	 * Hook.
	 */
	public function register() {
		add_action( 'rest_api_init', array( $this, 'routes' ) );
	}

	/**
	 * Register routes.
	 */
	public function routes() {
		( new Accounts_Controller() )->register_routes();
		( new Feeds_Controller() )->register_routes();
		( new Sync_Controller() )->register_routes();
		( new Logs_Controller() )->register_routes();
		( new Settings_Controller() )->register_routes();
		( new Screen_Options_Controller() )->register_routes();

		/**
		 * Register extension REST routes (Pro uses its own namespace).
		 *
		 * @since 1.0.0
		 */
		do_action( 'wksfc_register_rest_routes' );
	}
}
