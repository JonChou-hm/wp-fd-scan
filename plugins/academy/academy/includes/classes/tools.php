<?php
namespace Academy\Classes;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tools {

	private function get_memory_limit() {
		// WP memory limit.
		$wp_memory_limit = WP_MEMORY_LIMIT;
		if ( function_exists( 'memory_get_usage' ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged
			$wp_memory_limit = max( $wp_memory_limit, @ini_get( 'memory_limit' ) );
		}
		return $wp_memory_limit;
	}

	private function get_curl_version() {
		$curl_version = '';
		if ( function_exists( 'curl_version' ) ) {
			$curl_version = curl_version();
			$curl_version = $curl_version['version'] . ', ' . $curl_version['ssl_version'];
		}
		return $curl_version;
	}

	/**
	 * Current theme as "Name – version", or an empty string for no parent.
	 *
	 * @param \WP_Theme|false $theme Theme object.
	 * @return string
	 */
	private function get_theme_label( $theme ) {
		if ( ! $theme instanceof \WP_Theme ) {
			return '';
		}
		return trim( $theme->get( 'Name' ) . ' – ' . $theme->get( 'Version' ) );
	}

	public function get_wordpress_environment_status() {
		$theme  = wp_get_theme();
		$parent = $theme->parent();

		return array(
			'home_url'                  => get_option( 'home' ),
			'site_url'                  => get_option( 'siteurl' ),
			'wp_version'                => get_bloginfo( 'version' ),
			'academy_version'           => ACADEMY_VERSION,
			'academy_db_version'        => get_option( 'academy_db_version', '' ),
			'academy_pro_version'       => defined( 'ACADEMY_PRO_VERSION' ) ? ACADEMY_PRO_VERSION : '',
			'current_theme'             => $this->get_theme_label( $theme ),
			'parent_theme'              => $this->get_theme_label( $parent ),
			'is_block_theme'            => wp_is_block_theme(),
			'wp_multisite'              => is_multisite(),
			'wp_memory_limit'           => $this->get_memory_limit(),
			'wp_max_memory_limit'       => defined( 'WP_MAX_MEMORY_LIMIT' ) ? WP_MAX_MEMORY_LIMIT : '',
			'wp_max_upload_size'        => size_format( wp_max_upload_size() ),
			'wp_debug_mode'             => ( defined( 'WP_DEBUG' ) && WP_DEBUG ),
			'wp_cron'                   => ! ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ),
			'wp_caching'                => defined( 'WP_CACHE' ) && WP_CACHE,
			'language'                  => get_locale(),
			'user_language'             => get_user_locale(),
			'timezone'                  => wp_timezone_string(),
			'external_object_cache'     => (bool) wp_using_ext_object_cache(),
		);
	}

	public function get_server_environment_status() {
		// phpcs:disable
		global $wpdb;
		return array(
			'server_info'               => isset( $_SERVER['SERVER_SOFTWARE'] ) ? sanitize_text_field( wp_unslash( $_SERVER['SERVER_SOFTWARE'] ) ) : '',
			'php_version'               => phpversion(),
			'php_post_max_size'         => @ini_get( 'post_max_size' ),
			'php_max_execution_time'    => @ini_get( 'max_execution_time' ),
			'php_max_input_vars'        => @ini_get( 'max_input_vars' ),
			'curl_version'              => $this->get_curl_version(),
			'suhosin_installed'         => extension_loaded( 'suhosin' ),
			'max_upload_size'           => wp_max_upload_size(),
			'mysql_version'             => $wpdb->db_version(),
			'default_timezone'          => date_default_timezone_get(),
			'fsockopen_or_curl_enabled' => ( function_exists( 'fsockopen' ) || function_exists( 'curl_init' ) ),
			'soapclient_enabled'        => class_exists( 'SoapClient' ),
			'domdocument_enabled'       => class_exists( 'DOMDocument' ),
			'gzip_enabled'              => is_callable( 'gzopen' ),
			'mbstring_enabled'          => extension_loaded( 'mbstring' ),
		);
		// phpcs:enable
	}
}
