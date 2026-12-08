<?php
namespace AcademyWebhooks\Authorization;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

use WP_REST_Posts_Controller;
use WP_Error;

class WebHookController extends WP_REST_Posts_Controller {

	public function __construct() {
		parent::__construct( 'academy_webhook' );
	}

	public function get_item_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	public function get_items_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	public function create_item_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	public function update_item_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	public function delete_item_permissions_check( $request ) {
		return $this->check_academy_course_action( $request, __FUNCTION__ );
	}

	private function check_academy_course_action( $request, $perm_method ) {

		if ( ! is_user_logged_in() ) {
			return new WP_Error( 'unauthorized', __( 'Unauthorized.', 'academy' ), [ 'status' => 401 ] );
		}

		// Webhooks are a site-wide integration and carry delivery secrets, so
		// they are limited to administrators. Holding manage_academy_instructor
		// (every instructor) is not enough. Academy Pro's role-permission addon
		// grants staff members the `academy.webhooks` capability explicitly.
		if ( current_user_can( 'manage_options' ) || current_user_can( 'academy.webhooks' ) ) {
			return true;
		}

		return new WP_Error( 'rest_forbidden', __( 'Sorry, you are not allowed to manage webhooks.', 'academy' ), [ 'status' => rest_authorization_required_code() ] );
	}
}
