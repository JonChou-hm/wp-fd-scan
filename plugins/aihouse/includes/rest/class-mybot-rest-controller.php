<?php
/**
 * Registers every REST route under the mybot/v1 namespace.
 *
 * @package AI House
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class MYBOT_REST_Controller
 */
class MYBOT_REST_Controller {

	/**
	 * Registers the routes.
	 *
	 * @return void
	 */
	public function register_routes() {
		$chat   = new MYBOT_REST_Chat();
		$config = new MYBOT_REST_Config();
		$index  = new MYBOT_REST_Index();

		$chat->register();
		$config->register();
		$index->register();

		$knowledge = new MYBOT_REST_Knowledge();
		$knowledge->register();

		$support = new MYBOT_REST_Support();
		$support->register();

		$attachment = new MYBOT_REST_Attachment();
		$attachment->register();

		$contact = new MYBOT_REST_Contact();
		$contact->register();

		$search = new MYBOT_REST_Search();
		$search->register();
	}

	/**
	 * Verifies the nonce for public endpoints.
	 *
	 * @param WP_REST_Request $request The request.
	 * @return true|WP_Error
	 */
	public static function public_permission( $request ) {
		return mybot()->security->verify_rest( $request );
	}

	/**
	 * Administrators only.
	 *
	 * @return true|WP_Error
	 */
	public static function admin_permission() {
		return mybot()->security->verify_admin();
	}
}
