<?php
/**
 * Theme Integration Loader
 *
 * Auto-detects the active WordPress theme and loads the corresponding
 * integration module. Uses theme-specific hooks for native search form
 * replacement instead of generic CSS selectors.
 *
 * To add support for a new theme:
 * 1. Create includes/integrations/themes/class-neuroon-theme-{slug}.php
 * 2. Implement a class with a static init() method
 * 3. Add the slug => class mapping to $theme_map below
 *
 * Developers can add custom theme support via filter:
 *   add_filter( 'neuroon_theme_integrations', function( $map ) {
 *       $map['my-theme'] = 'My_Theme_Neuroon_Integration';
 *       return $map;
 *   });
 *
 * @package Neuroon_Search
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Theme_Loader {

	/**
	 * Map of theme template slug => integration class name.
	 * Child themes resolve to their parent template automatically.
	 */
	private static $theme_map = array(
		'electro'       => 'Neuroon_Theme_Electro',
		'flatsome'      => 'Neuroon_Theme_Flatsome',
		'woodmart'      => 'Neuroon_Theme_Woodmart',
		'astra'         => 'Neuroon_Theme_Astra',
		'oceanwp'       => 'Neuroon_Theme_Oceanwp',
		'porto'         => 'Neuroon_Theme_Porto',
		'generatepress' => 'Neuroon_Theme_Generatepress',
		'divi'          => 'Neuroon_Theme_Divi',
		'avada'         => 'Neuroon_Theme_Avada',
		'storefront'    => 'Neuroon_Theme_Storefront',
	);

	private static $detected_theme = null;

	public static function replaces_native_search() {
		return Neuroon_Widget_Seamless::is_enabled() && function_exists( 'neuroon_search_is_active' ) && neuroon_search_is_active();
	}

	/**
	 * Initialize theme integration.
	 */
	public static function init() {
		if ( ! self::replaces_native_search() ) {
			return;
		}

		$theme_slug = self::detect_theme();
		self::$detected_theme = $theme_slug;

		$map = apply_filters( 'neuroon_theme_integrations', self::$theme_map );

		if ( ! isset( $map[ $theme_slug ] ) ) {
			return;
		}

		$class = $map[ $theme_slug ];
		$safe_slug = sanitize_file_name( $theme_slug );
		$file  = NEUROON_PLUGIN_DIR . 'includes/integrations/themes/class-neuroon-theme-' . $safe_slug . '.php';

		if ( ! file_exists( $file ) ) {
			return;
		}

		require_once $file;

		if ( class_exists( $class ) && method_exists( $class, 'init' ) ) {
			$class::init();
		}
	}

	/**
	 * Detect active theme template slug.
	 * Resolves child themes to parent template.
	 *
	 * @return string Theme template slug (lowercase).
	 */
	private static function detect_theme() {
		$theme = wp_get_theme();
		return strtolower( $theme->get_template() );
	}

	/**
	 * Get the detected theme slug (for admin display).
	 *
	 * @return string|null
	 */
	public static function get_detected_theme() {
		return self::$detected_theme;
	}

	/**
	 * Check if the active theme has a native integration module.
	 *
	 * @return bool
	 */
	public static function has_theme_integration() {
		$slug = self::$detected_theme ?? strtolower( wp_get_theme()->get_template() );
		$map  = apply_filters( 'neuroon_theme_integrations', self::$theme_map );
		return isset( $map[ $slug ] );
	}
}
