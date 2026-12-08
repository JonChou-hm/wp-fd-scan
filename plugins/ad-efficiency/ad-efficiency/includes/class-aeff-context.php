<?php
/**
 * Decides when the plugin may print anything.
 *
 * @package AdEfficiency
 */

defined( 'ABSPATH' ) || exit;

/**
 * Request and visitor checks shared by the tag and the WooCommerce events.
 */
class AEFF_Context {

	/**
	 * Whether the current visitor is tracked at all: a container is set and the
	 * visitor is not a logged-in user with a role the owner chose to skip.
	 *
	 * Does not look at the kind of request, so it can be used while a cart
	 * changes in a Store API or AJAX request.
	 *
	 * @return bool
	 */
	public static function visitor_tracked() {
		if ( '' === AEFF_Settings::container_id() ) {
			return false;
		}
		$skip = (array) AEFF_Settings::get( 'skip_roles' );
		if ( $skip && is_user_logged_in() ) {
			$user = wp_get_current_user();
			if ( array_intersect( $skip, (array) $user->roles ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Whether this request is a front-end page view that may get the tag.
	 *
	 * Nothing is printed in the admin, AJAX, REST, cron, XML-RPC, feeds,
	 * embeds, previews, the Customizer preview, robots.txt, the favicon or
	 * trackbacks.
	 *
	 * @return bool
	 */
	public static function is_page_view() {
		if ( is_admin() || wp_doing_ajax() || wp_doing_cron() || wp_is_json_request() ) {
			return false;
		}
		if ( ( defined( 'REST_REQUEST' ) && REST_REQUEST ) || ( defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST ) || ( defined( 'WP_CLI' ) && WP_CLI ) ) {
			return false;
		}
		if ( is_feed() || is_embed() || is_preview() || is_customize_preview() || is_robots() || is_favicon() || is_trackback() ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether the tag (and the events) should be printed on this request.
	 *
	 * @return bool
	 */
	public static function should_output() {
		$output = self::is_page_view() && self::visitor_tracked();

		/**
		 * Filters whether Ad-Efficiency prints the Tag Manager container and the
		 * dataLayer events on this request.
		 *
		 * @param bool $output Whether to print.
		 */
		return (bool) apply_filters( 'aeff_should_output', $output );
	}

	/**
	 * Whether a request comes from a script on this site's own origin.
	 *
	 * It must carry X-Requested-With: XMLHttpRequest. A page on another
	 * origin can only add that header after a CORS preflight, which this
	 * site never approves. And when the browser says where the request comes
	 * from (Sec-Fetch-Site), that must be the same origin: a sibling
	 * subdomain is same-site and gets the shop's cookies, but not this.
	 *
	 * @return bool
	 */
	public static function is_same_origin_script_request() {
		$requested_with = isset( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_X_REQUESTED_WITH'] ) ) ) : '';
		$fetch_site     = isset( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ? strtolower( sanitize_text_field( wp_unslash( $_SERVER['HTTP_SEC_FETCH_SITE'] ) ) ) : '';
		if ( 'xmlhttprequest' !== $requested_with ) {
			return false;
		}
		return '' === $fetch_site || 'same-origin' === $fetch_site;
	}
}
