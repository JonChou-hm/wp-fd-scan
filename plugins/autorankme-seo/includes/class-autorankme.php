<?php
/**
 * Bootstrap class for the AutoRankMe SEO plugin.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Plugin {

	/**
	 * Initialise the plugin: load admin page, REST endpoints.
	 *
	 * Class name matches the "autorankme" prefix used across every
	 * other class in this codebase (Autorankme_*). Previously named
	 * ARM_Plugin — renamed in v0.9.2 per wp.org review feedback
	 * because a 3-letter prefix is not unique enough.
	 */
	public static function init() {
		if ( is_admin() ) {
			Autorankme_Settings_Page::init();
		}
		add_action( 'rest_api_init', array( 'Autorankme_REST_Controller', 'register_routes' ) );
		// Render-time meta injector — emits <meta description>, OG tags,
		// canonical when no other SEO plugin is detected. Closes the
		// "fixes succeed but never appear on the rendered page" gap on
		// fresh WP installs that don't run Yoast/RankMath/etc.
		Autorankme_Meta_Injector::init();
	}

	/**
	 * Helper: get the saved API token from options.
	 */
	public static function get_token() {
		return get_option( 'autorankme_api_token', '' );
	}

	/**
	 * Helper: get the AutoRankMe site_id this WP install is registered as.
	 */
	public static function get_site_id() {
		return get_option( 'autorankme_site_id', '' );
	}

	/**
	 * Helper: is the plugin connected to AutoRankMe?
	 */
	public static function is_connected() {
		return ! empty( self::get_token() ) && ! empty( self::get_site_id() );
	}
}
