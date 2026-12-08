<?php
namespace FlowAssistantSEO;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Access {

	/**
	 * True when the Pro modules are installed (full version). The free version has no Pro folder.
	 */
	public static function pro() {
		return defined( 'FLOW_ASSISTANT_SEO_PRO' ) && FLOW_ASSISTANT_SEO_PRO;
	}

	public static function can_generate() {
		if ( ! is_user_logged_in() || ! current_user_can( 'edit_posts' ) ) {
			return false;
		}
		$allowed = (array) Settings::get()['allowed_roles'];
		// A super admin of a network has no role on each site: they count as administrators.
		if ( is_super_admin() && in_array( 'administrator', $allowed, true ) ) {
			return true;
		}
		return (bool) array_intersect( (array) wp_get_current_user()->roles, $allowed );
	}
}
