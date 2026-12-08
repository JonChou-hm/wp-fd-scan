<?php
/**
 * Compatibility registry.
 *
 * A single, filterable source of truth for the page builders, themes and
 * widgets that break when their assets are minified, combined or delayed.
 * Every entry is a "profile" describing:
 *   - css: substrings matched against a whole <link> tag. When one matches, the
 *          stylesheet is left byte-for-byte untouched by minify/combine. These
 *          target only the builder's *generated* CSS (rewritten on every edit),
 *          never its static library files, which are safe to optimize.
 *   - js : substrings matched against a whole <script> tag. When one matches,
 *          the script is never delayed-until-interaction (it builds layout or
 *          runs a carousel on load, so delaying it leaves the page broken).
 *
 * Extend or trim any of this without touching a module via the filters:
 *   - `optimazz_compat_profiles`      (the whole registry)
 *   - `optimazz_css_default_exclusions` (final CSS needle list — CssModule)
 *   - `optimazz_never_defer_js`         (final JS needle list — JsModule)
 *
 * @package Optimazz
 */

namespace Optimazz\Core;

defined( 'ABSPATH' ) || exit;

class Compat {

	/**
	 * Known-incompatible profiles, keyed by a stable slug.
	 *
	 * @return array<string,array{css:string[],js:string[]}>
	 */
	public static function profiles() {
		$profiles = array(
			// Elementor / Elementor Pro. Theme Builder header & footer and every
			// page's layout CSS live under uploads/elementor/css/ and are rebuilt
			// on each edit. Its frontend & Swiper carousels init on load.
			'elementor'        => array(
				'css' => array( '/elementor/css/' ),
				'js'  => array( 'elementor/assets/js/frontend', 'elementor-pro/assets/js/', 'elementskit', 'swiper' ),
			),
			// Divi / Extra (Elegant Themes). Dynamic CSS is written to et-cache/;
			// its menus, sliders and toggles break when the script is delayed.
			'divi'             => array(
				'css' => array( '/et-cache/' ),
				'js'  => array( 'et-core', 'divi-custom-script', 'et_pb_' ),
			),
			// Bricks Builder. Generated CSS lives under uploads/bricks/css/.
			'bricks'           => array(
				'css' => array( '/uploads/bricks/css/', '/bricks/css/' ),
				'js'  => array( 'bricks/assets/js' ),
			),
			// Beaver Builder. Per-page CSS is cached under uploads/bb-plugin/cache/.
			'beaver_builder'   => array(
				'css' => array( '/uploads/bb-plugin/cache/' ),
				'js'  => array( 'fl-builder' ),
			),
			// Oxygen Builder. Generated CSS lives under uploads/oxygen/css/.
			'oxygen'           => array(
				'css' => array( '/uploads/oxygen/css/' ),
				'js'  => array(),
			),
			// WPBakery Page Builder (js_composer). Its front-end scripts run row
			// animations / tabs on load.
			'wpbakery'         => array(
				'css' => array(),
				'js'  => array( 'js_composer', 'wpb_' ),
			),
			// Swiper-based feed / gallery widgets whose carousel is built on load
			// (delaying the init leaves a broken vertical stack).
			'wpzoom_instagram' => array(
				'css' => array(),
				'js'  => array( 'instagram-widget-by-wpzoom' ),
			),
		);

		/**
		 * Filter the whole compatibility registry.
		 *
		 * @param array $profiles Map of slug => ['css'=>[], 'js'=>[]].
		 */
		return (array) apply_filters( 'optimazz_compat_profiles', $profiles );
	}

	/**
	 * All CSS needles to leave untouched (generated builder CSS).
	 *
	 * @return string[]
	 */
	public static function css_exclusions() {
		return self::collect( 'css' );
	}

	/**
	 * All JS needles to never delay-until-interaction.
	 *
	 * @return string[]
	 */
	public static function js_never_delay() {
		return self::collect( 'js' );
	}

	/**
	 * Flatten one channel ('css' or 'js') across every profile.
	 *
	 * @param string $channel Channel key.
	 * @return string[]
	 */
	private static function collect( $channel ) {
		$out = array();
		foreach ( self::profiles() as $profile ) {
			if ( ! empty( $profile[ $channel ] ) ) {
				$out = array_merge( $out, (array) $profile[ $channel ] );
			}
		}
		return array_values( array_unique( array_filter( array_map( 'strval', $out ) ) ) );
	}
}
