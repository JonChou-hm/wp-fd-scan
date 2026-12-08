<?php
/**
 * REST access to FAQ posts, used by the block editor to list them.
 *
 * FAQs have no pages of their own, so visitors get no list of them: reading is limited to
 * users who can edit content. Writing keeps the checks of the parent class.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class OliForge_FAQ_REST_Controller extends WP_REST_Posts_Controller {

	public function get_items_permissions_check( $request ) {
		$allowed = $this->check_reader();
		return is_wp_error( $allowed ) ? $allowed : parent::get_items_permissions_check( $request );
	}

	public function get_item_permissions_check( $request ) {
		$allowed = $this->check_reader();
		return is_wp_error( $allowed ) ? $allowed : parent::get_item_permissions_check( $request );
	}

	private function check_reader() {
		if ( current_user_can( 'edit_posts' ) ) {
			return true;
		}
		return new WP_Error(
			'rest_forbidden',
			__( 'You are not allowed to list FAQs.', 'oliforge-faq' ),
			array( 'status' => rest_authorization_required_code() )
		);
	}
}
