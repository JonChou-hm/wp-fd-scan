<?php
/**
 * Read-only data collection, independent of REST transport.
 *
 * @package NeutropeWPAgentBridge
 */

defined( 'ABSPATH' ) || exit;

/**
 * Collect the public site inventory.
 */
final class NWAB_Site_Info {

	/**
	 * Collect public health metadata for the authenticated token.
	 *
	 * @param array $token Authenticated or stored token metadata.
	 *
	 * @return array Requested records or metadata.
	 */
	public function health( array $token ): array {
		return array(
			'status'          => 'ok',
			'plugin_version'  => NWAB_VERSION,
			'namespace'       => NWAB_REST_Controller::NWAB_REST_NAMESPACE,
			'server_time_utc' => gmdate( 'Y-m-d\TH:i:s\Z' ),
			'token'           => array_intersect_key( $token, array_flip( array( 'id', 'label', 'expires_at' ) ) ),
		);
	}

	/**
	 * Collect an inventory without secrets or filesystem paths.
	 *
	 * @return array Requested records or metadata.
	 */
	public function site(): array {
		global $wpdb, $wp_version;
		$theme     = wp_get_theme();
		$constants = array();
		foreach ( array( 'WP_DEBUG', 'WP_DEBUG_LOG', 'WP_DEBUG_DISPLAY', 'SCRIPT_DEBUG', 'WP_CACHE', 'DISALLOW_FILE_EDIT', 'DISALLOW_FILE_MODS', 'AUTOMATIC_UPDATER_DISABLED' ) as $name ) {
			$constants[ $name ] = defined( $name ) && (bool) constant( $name );
		}
		$active = (array) get_option( 'active_plugins', array() );
		if ( is_multisite() ) {
			$active = array_merge( $active, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}
		return array(
			'site'      => array(
				'name'        => NWAB_Sanitizer::redact( (string) get_option( 'blogname', '' ) ),
				'description' => NWAB_Sanitizer::redact( (string) get_option( 'blogdescription', '' ) ),
				'home_url'    => home_url(),
				'site_url'    => site_url(),
				'locale'      => get_locale(),
				'timezone'    => wp_timezone_string(),
				'is_https'    => 'https' === wp_parse_url( home_url(), PHP_URL_SCHEME ),
				'blog_public' => (bool) get_option( 'blog_public', 1 ),
			),
			'wordpress' => array(
				'version'             => $wp_version,
				'is_multisite'        => is_multisite(),
				'environment_type'    => wp_get_environment_type(),
				'permalink_structure' => get_option( 'permalink_structure', '' ),
			),
			'php'       => array(
				'version'            => PHP_VERSION,
				'memory_limit'       => ini_get( 'memory_limit' ),
				'max_execution_time' => ini_get( 'max_execution_time' ),
			),
			'database'  => array(
				'server_version' => $wpdb->db_version(),
				'charset'        => $wpdb->charset,
			),
			'constants' => $constants,
			'theme'     => array(
				'stylesheet' => $theme->get_stylesheet(),
				'template'   => $theme->get_template(),
				'name'       => NWAB_Sanitizer::redact( $theme->get( 'Name' ) ),
				'version'    => $theme->get( 'Version' ),
			),
			'plugins'   => array( 'active_count' => count( array_unique( $active ) ) ),
		);
	}
}
