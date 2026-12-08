<?php
/**
 * Detect which page builder / editor is active on the WordPress site.
 *
 * Runs inside WP so we can use accurate signals (constants, defined functions,
 * active plugin list) — far more reliable than guessing from REST API output.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Autorankme_Page_Builder_Detector {

	/**
	 * Detect the active page builder for blog posts.
	 *
	 * @return string One of: gutenberg, classic, wpbakery, elementor, divi
	 */
	public static function detect() {
		// WPBakery (Visual Composer)
		if ( defined( 'WPB_VC_VERSION' ) || class_exists( 'Vc_Manager' ) ) {
			return 'wpbakery';
		}

		// Elementor
		if ( did_action( 'elementor/loaded' ) || defined( 'ELEMENTOR_VERSION' ) ) {
			return 'elementor';
		}

		// Divi (theme or builder plugin)
		if ( defined( 'ET_BUILDER_PLUGIN_ACTIVE' ) || function_exists( 'et_setup_theme' ) ) {
			return 'divi';
		}

		// Classic Editor plugin active
		if ( class_exists( 'Classic_Editor' ) ) {
			return 'classic';
		}

		// Default to Gutenberg (WP 5.0+)
		return 'gutenberg';
	}

	/**
	 * Build a full inventory of the WP install for AutoRankMe to learn from.
	 */
	public static function site_inventory() {
		global $wp_version;

		if ( ! function_exists( 'get_plugins' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		$active_plugins = array();
		foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
			$data = get_plugin_data( WP_PLUGIN_DIR . '/' . $plugin, false, false );
			$active_plugins[] = array(
				'file'    => $plugin,
				'name'    => $data['Name'] ?? $plugin,
				'version' => $data['Version'] ?? '',
			);
		}

		$theme = wp_get_theme();

		$post_counts = array();
		foreach ( get_post_types( array( 'public' => true ) ) as $type ) {
			$counts             = wp_count_posts( $type );
			$post_counts[ $type ] = isset( $counts->publish ) ? (int) $counts->publish : 0;
		}

		return array(
			'wp_version'    => $wp_version,
			'php_version'   => PHP_VERSION,
			'site_url'      => get_site_url(),
			'home_url'      => get_home_url(),
			'admin_email'   => get_option( 'admin_email' ),
			'language'      => get_locale(),
			'theme'         => array(
				'name'       => $theme->get( 'Name' ),
				'version'    => $theme->get( 'Version' ),
				'stylesheet' => $theme->get_stylesheet(),
				'parent'     => $theme->get_template(),
			),
			'page_builder'  => self::detect(),
			'plugins'       => $active_plugins,
			'post_counts'   => $post_counts,
			'plugin_version' => AUTORANKME_VERSION,
		);
	}
}
