<?php
/**
 * Third-party multilingual plugin compatibility (WPML, Polylang, etc.).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Detects languages from popular multilingual plugins.
 */
class WPEXT_Dealpulse_Locale_Compat {

	/**
	 * Summary.
	 * @return void
	 */
	public static function init() {
		add_filter( 'wpext_dealpulse_deal_languages', array( __CLASS__, 'filter_languages' ), 5 );
		add_filter( 'wpext_dealpulse_current_locale', array( __CLASS__, 'filter_current_locale' ), 5 );
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	public static function get_provider_languages() {
		if ( class_exists( 'WPEXT_Dealpulse_Language_Compat' ) ) {
			return WPEXT_Dealpulse_Language_Compat::get_available_languages();
		}

		return array();
	}

	/**
	 * Summary.
	 * @param string $plugin_file Plugin bootstrap relative to wp-content/plugins.
	 * @return bool
	 */
	public static function is_plugin_file_active( $plugin_file ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $plugin_file ) || is_plugin_active_for_network( $plugin_file );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_wpml_active() {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_polylang_active() {
		return function_exists( 'pll_languages_list' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_translatepress_active() {
		return class_exists( 'TRP_Translate_Press' ) && self::is_plugin_file_active( 'translatepress-multilingual/index.php' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_weglot_active() {
		return function_exists( 'weglot_get_service' ) && self::is_plugin_file_active( 'weglot/weglot.php' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_linguise_active() {
		return class_exists( '\Linguise\WordPress\Helper' ) && self::is_plugin_file_active( 'linguise/linguise.php' );
	}

	/**
	 * Summary.
	 * @param array<string, string> $languages Languages.
	 * @return array<string, string>
	 */
	public static function filter_languages( $languages ) {
		$detected = self::get_provider_languages();
		if ( ! empty( $detected ) ) {
			return $detected;
		}
		return $languages;
	}

	/**
	 * Summary.
	 * @param string $locale Current locale.
	 * @return string
	 */
	public static function filter_current_locale( $locale ) {
		if ( class_exists( 'WPEXT_Dealpulse_Language_Compat' ) ) {
			$detected = WPEXT_Dealpulse_Language_Compat::get_current_language();
			if ( $detected ) {
				return $detected;
			}
		}

		/**
		 * Filter resolved storefront locale.
		 *
		 * @param string $locale Locale code.
		 */
		return apply_filters( 'wpext_dealpulse_compat_current_locale', $locale );
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	public static function languages_wpml() {
		if ( ! defined( 'ICL_SITEPRESS_VERSION' ) || ! function_exists( 'icl_get_languages' ) ) {
			return array();
		}

		$raw = icl_get_languages( 'skip_missing=0' );
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$map = array();
		foreach ( $raw as $lang ) {
			if ( empty( $lang['code'] ) ) {
				continue;
			}
			$code  = WPEXT_Dealpulse_Locale_Registry::normalize_locale( $lang['code'] );
			$label = '';
			if ( ! empty( $lang['native_name'] ) ) {
				$label = sanitize_text_field( $lang['native_name'] );
			} elseif ( ! empty( $lang['english_name'] ) ) {
				$label = sanitize_text_field( $lang['english_name'] );
			} else {
				$label = WPEXT_Dealpulse_Locale_Registry::get_native_language_label( $code );
			}
			$map[ $code ] = $label;
		}

		return $map;
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	public static function languages_polylang() {
		if ( ! function_exists( 'pll_languages_list' ) ) {
			return array();
		}

		$locales = pll_languages_list( array( 'fields' => 'locale' ) );
		$names   = pll_languages_list( array( 'fields' => 'name' ) );
		$map     = array();

		if ( ! is_array( $locales ) ) {
			return array();
		}

		foreach ( $locales as $i => $wp_locale ) {
			$code         = WPEXT_Dealpulse_Locale_Registry::normalize_locale( $wp_locale );
			$label        = isset( $names[ $i ] ) && $names[ $i ]
				? sanitize_text_field( $names[ $i ] )
				: WPEXT_Dealpulse_Locale_Registry::get_native_language_label( $code );
			$map[ $code ] = $label;
		}

		return $map;
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	public static function languages_translatepress() {
		if ( ! class_exists( 'TRP_Translate_Press' ) ) {
			return array();
		}

		$settings = get_option( 'trp_settings', array() );
		if ( empty( $settings['translation-languages'] ) || ! is_array( $settings['translation-languages'] ) ) {
			return array();
		}

		$map       = array();
		$published = isset( $settings['publish-languages'] ) ? $settings['publish-languages'] : $settings['translation-languages'];

		foreach ( $published as $wp_locale ) {
			$code         = WPEXT_Dealpulse_Locale_Registry::normalize_locale( $wp_locale );
			$map[ $code ] = WPEXT_Dealpulse_Locale_Registry::get_native_language_label( $code );
		}

		return $map;
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	public static function languages_weglot() {
		if ( ! function_exists( 'weglot_get_service' ) ) {
			return array();
		}

		try {
			$request = weglot_get_service( 'Request_Url_Service_Weglot' );
			if ( ! $request || ! method_exists( $request, 'get_current_language' ) ) {
				return array();
			}
		} catch ( Exception $e ) { // phpcs:ignore Generic.CodeAnalysis.EmptyStatement.DetectedCatch
			return array();
		}

		// Weglot exposes languages via option — basic fallback.
		$option = get_option( 'weglot_version' );
		if ( ! $option ) {
			return array();
		}

		/**
		 * Allow Weglot integrators to supply language map.
		 *
		 * @param array<string, string> $map Empty default.
		 */
		return apply_filters( 'wpext_dealpulse_weglot_languages', array() );
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	public static function languages_linguise() {
		if ( ! self::is_linguise_active() ) {
			return array();
		}

		$linguise_options = get_option( 'linguise_options', array() );
		if ( empty( $linguise_options ) || ! is_array( $linguise_options ) ) {
			return array();
		}

		$enabled = isset( $linguise_options['enabled_languages'] ) && is_array( $linguise_options['enabled_languages'] )
			? $linguise_options['enabled_languages']
			: array();
		$default = isset( $linguise_options['default_language'] ) ? $linguise_options['default_language'] : '';
		$codes   = array_filter( array_unique( array_merge( array( $default ), $enabled ) ) );

		if ( count( $codes ) < 2 ) {
			return array();
		}

		$lang_infos = \Linguise\WordPress\Helper::getLanguagesInfos();

		$map = array();
		foreach ( $codes as $code ) {
			if ( ! is_string( $code ) || '' === $code ) {
				continue;
			}
			$normalized = WPEXT_Dealpulse_Locale_Registry::normalize_locale( $code );
			if ( $lang_infos && isset( $lang_infos->$code ) && ! empty( $lang_infos->$code->name ) ) {
				$map[ $normalized ] = sanitize_text_field( $lang_infos->$code->name );
			} else {
				$map[ $normalized ] = WPEXT_Dealpulse_Locale_Registry::get_native_language_label( $normalized );
			}
		}

		return $map;
	}

	/**
	 * Summary.
	 * @param array<string, string> $map Raw map.
	 * @return array<string, string>
	 */
	private static function sanitize_language_map( $map ) {
		$clean = array();
		foreach ( $map as $locale => $label ) {
			$code = WPEXT_Dealpulse_Locale_Registry::normalize_locale( $locale );
			if ( '' === $code ) {
				continue;
			}
			$clean[ $code ] = sanitize_text_field( (string) $label );
		}
		return $clean;
	}
}
