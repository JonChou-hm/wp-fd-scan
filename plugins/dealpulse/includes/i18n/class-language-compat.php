<?php
/**
 * Unified language compatibility layer for multilingual plugins.
 *
 * Abstracts detection of WPML, Polylang, TranslatePress, Weglot, Linguise
 * Into a single class. Provides helper methods for language detection and
 * ID translation across all supported multilingual plugins.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Language compatibility layer.
 */
class WPEXT_Dealpulse_Language_Compat {

	/**
	 * Summary.
	 * @var string|null Cached current language.
	 */
	private static $current_language = false;

	/**
	 * Summary.
	 * @var string|null Cached default language.
	 */
	private static $default_language = false;

	/**
	 * Summary.
	 * @var array<string, string>|null Cached available languages.
	 */
	private static $available_languages = false;

	/**
	 * Summary.
	 * @var string|null Cached active provider slug.
	 */
	private static $active_provider = false;

	/**
	 * Detect which multilingual plugin is active.
	 *
	 * @return string|null Provider slug or null if no multilingual plugin.
	 */
	public static function get_active_provider() {
		if ( false !== self::$active_provider ) {
			return self::$active_provider;
		}

		$providers = array(
			'wpml'           => array( __CLASS__, 'is_wpml' ),
			'polylang'       => array( __CLASS__, 'is_polylang' ),
			'translatepress' => array( __CLASS__, 'is_translatepress' ),
			'weglot'         => array( __CLASS__, 'is_weglot' ),
			'linguise'       => array( __CLASS__, 'is_linguise' ),
		);

		/**
		 * Register custom multilingual providers.
		 *
		 * @param array<string, callable> $providers Provider slug => detection callback.
		 */
		$providers = apply_filters( 'wpext_dealpulse_language_providers', $providers );

		foreach ( $providers as $slug => $callback ) {
			if ( is_callable( $callback ) && call_user_func( $callback ) ) {
				self::$active_provider = $slug;
				return $slug;
			}
		}

		self::$active_provider = null;
		return null;
	}

	/**
	 * Whether any multilingual plugin is active with multiple languages.
	 *
	 * @return bool
	 */
	public static function is_multilingual_active() {
		return count( self::get_available_languages() ) > 1;
	}

	/**
	 * Get the current frontend language code.
	 *
	 * @return string|null Language code, or null when monolingual.
	 */
	public static function get_current_language() {
		if ( false !== self::$current_language ) {
			return self::$current_language;
		}

		$provider = self::get_active_provider();
		$language = null;

		switch ( $provider ) {
			case 'wpml':
				if ( defined( 'ICL_LANGUAGE_CODE' ) && ICL_LANGUAGE_CODE ) {
					$language = ICL_LANGUAGE_CODE;
				}
				break;

			case 'polylang':
				if ( function_exists( 'pll_current_language' ) ) {
					$language = pll_current_language( 'locale' );
				}
				break;

			case 'translatepress':
				if ( class_exists( 'TRP_Translate_Press' ) && function_exists( 'trp_get_current_language' ) ) {
					$language = trp_get_current_language();
				}
				break;

			case 'weglot':
				if ( function_exists( 'weglot_get_current_language' ) ) {
					$language = weglot_get_current_language();
				}
				break;

			case 'linguise':
				$language = self::detect_linguise_language();
				break;
		}

		/**
		 * Filter the current language code.
		 *
		 * @param string|null $language Language code.
		 * @param string|null $provider Active provider slug.
		 */
		$language = apply_filters( 'wpext_dealpulse_current_language', $language, $provider );

		if ( $language && class_exists( 'WPEXT_Dealpulse_Locale_Registry' ) ) {
			$language = WPEXT_Dealpulse_Locale_Registry::normalize_locale( $language );
		}

		self::$current_language = $language;
		return $language;
	}

	/**
	 * Detect Linguise language with multi-level fallback.
	 *
	 * Linguise is a JS/DOM-level translator that doesn't set WP constants.
	 * REST API requests need extra fallback paths.
	 *
	 * @return string|null
	 */
	private static function detect_linguise_language() {
		if ( ! class_exists( '\Linguise\WordPress\Helper' ) ) {
			return null;
		}

		$linguise = \Linguise\WordPress\Helper::getLanguage();

		if ( ! $linguise && ! empty( $_SERVER['HTTP_REFERER'] ) ) {
			$referrer_url = sanitize_text_field( wp_unslash( $_SERVER['HTTP_REFERER'] ) );
			if ( method_exists( '\Linguise\WordPress\Helper', 'getLanguageFromUrl' ) ) {
				$linguise = \Linguise\WordPress\Helper::getLanguageFromUrl( $referrer_url );
			} elseif ( method_exists( '\Linguise\WordPress\Helper', 'getLanguageFromReferer' ) ) {
				$linguise = \Linguise\WordPress\Helper::getLanguageFromReferer();
			}
		}

		if ( ! $linguise && ! empty( $_COOKIE['linguise_language'] ) ) {
			$linguise = sanitize_text_field( wp_unslash( $_COOKIE['linguise_language'] ) );
		}

		return ! empty( $linguise ) ? $linguise : null;
	}

	/**
	 * Get all available languages from the active multilingual plugin.
	 *
	 * @return array<string, string> Locale code => language label.
	 */
	public static function get_available_languages() {
		if ( false !== self::$available_languages ) {
			return self::$available_languages;
		}

		$provider  = self::get_active_provider();
		$languages = array();

		switch ( $provider ) {
			case 'wpml':
				$languages = self::languages_wpml();
				break;

			case 'polylang':
				$languages = self::languages_polylang();
				break;

			case 'translatepress':
				$languages = self::languages_translatepress();
				break;

			case 'weglot':
				$languages = self::languages_weglot();
				break;

			case 'linguise':
				$languages = self::languages_linguise();
				break;
		}

		/**
		 * Filter available languages.
		 *
		 * @param array<string, string> $languages Locale code => label.
		 * @param string|null           $provider  Active provider slug.
		 */
		$languages = apply_filters( 'wpext_dealpulse_languages', $languages, $provider );

		self::$available_languages = $languages;
		return $languages;
	}

	/**
	 * Get the default (site) language code.
	 *
	 * @return string
	 */
	public static function get_default_language() {
		if ( false !== self::$default_language ) {
			return self::$default_language;
		}

		$languages = self::get_available_languages();
		$provider  = self::get_active_provider();

		if ( ! empty( $languages ) ) {
			$default = array_keys( $languages )[0];
		} else {
			$locale = determine_locale();
			if ( class_exists( 'WPEXT_Dealpulse_Locale_Registry' ) ) {
				$default = WPEXT_Dealpulse_Locale_Registry::normalize_locale( $locale );
			} else {
				$default = str_replace( '_', '-', $locale );
				if ( preg_match( '/^([a-z]{2})(-[a-z]{2})?$/i', $default, $m ) ) {
					$default = strtolower( $m[1] ) . ( ! empty( $m[2] ) ? '-' . strtoupper( substr( $m[2], 1 ) ) : '' );
				}
			}
		}

		/**
		 * Filter the default language code.
		 *
		 * @param string      $default  Default language code.
		 * @param string|null $provider Active provider slug.
		 */
		$default = apply_filters( 'wpext_dealpulse_default_language', $default, $provider );

		self::$default_language = $default;
		return $default;
	}

	/**
	 * Convert a translated post/product ID to the original ID.
	 *
	 * Safe to call when no multilingual plugin is active (returns input unchanged).
	 *
	 * @param int         $post_id  Translated post/product ID.
	 * @param string|null $language Target language (default: site default).
	 * @return int Original post ID.
	 */
	public static function get_original_post_id( $post_id, $language = null ) {
		$post_id  = absint( $post_id );
		$provider = self::get_active_provider();

		if ( null === $language ) {
			$language = self::get_default_language();
		}

		switch ( $provider ) {
			case 'wpml':
				$post_type = get_post_type( $post_id );
				if ( $post_type && function_exists( 'icl_object_id' ) ) {
					$original = icl_object_id( $post_id, $post_type, true, $language );
					if ( $original ) {
						return $original;
					}
				}
				break;

			case 'polylang':
				if ( function_exists( 'pll_get_post' ) ) {
					$original = pll_get_post( $post_id, $language );
					if ( $original ) {
						return $original;
					}
				}
				break;
		}

		return $post_id;
	}

	/**
	 * Convert a translated term ID to the current language's term ID.
	 *
	 * Safe to call when no multilingual plugin is active (returns input unchanged).
	 * For DOM-level translators (Linguise, Weglot), returns input unchanged.
	 *
	 * @param int    $term_id  Stored term ID (typically in default language).
	 * @param string $taxonomy Taxonomy slug.
	 * @return int Term ID in the current language.
	 */
	public static function get_current_term_id( $term_id, $taxonomy ) {
		$term_id  = absint( $term_id );
		$provider = self::get_active_provider();

		switch ( $provider ) {
			case 'wpml':
				if ( function_exists( 'icl_object_id' ) ) {
					$current = icl_object_id( $term_id, $taxonomy, true );
					if ( $current ) {
						return (int) $current;
					}
				}
				break;

			case 'polylang':
				$language = self::get_current_language();
				if ( $language && function_exists( 'pll_get_term' ) ) {
					$current = pll_get_term( $term_id, $language );
					if ( $current ) {
						return (int) $current;
					}
				}
				break;
		}

		return $term_id;
	}

	/**
	 * Convert a translated term ID to the original/default language term ID.
	 *
	 * @param int    $term_id  Translated term ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @return int Original term ID.
	 */
	public static function get_original_term_id( $term_id, $taxonomy ) {
		$term_id  = absint( $term_id );
		$language = self::get_default_language();

		return self::get_term_id_in_language( $term_id, $taxonomy, $language );
	}

	/**
	 * Convert a term ID to a specific language.
	 *
	 * @param int    $term_id  Term ID.
	 * @param string $taxonomy Taxonomy slug.
	 * @param string $language Target language code.
	 * @return int Term ID in the target language.
	 */
	public static function get_term_id_in_language( $term_id, $taxonomy, $language ) {
		$term_id  = absint( $term_id );
		$provider = self::get_active_provider();

		switch ( $provider ) {
			case 'wpml':
				if ( function_exists( 'icl_object_id' ) ) {
					$translated = icl_object_id( $term_id, $taxonomy, true, $language );
					if ( $translated ) {
						return (int) $translated;
					}
				}
				break;

			case 'polylang':
				if ( function_exists( 'pll_get_term' ) ) {
					$translated = pll_get_term( $term_id, $language );
					if ( $translated ) {
						return (int) $translated;
					}
				}
				break;
		}

		return $term_id;
	}

	/**
	 * Flush all cached language state. Call when switching language contexts.
	 *
	 * @return void
	 */
	public static function flush_cache() {
		self::$current_language    = false;
		self::$default_language    = false;
		self::$available_languages = false;
		self::$active_provider     = false;
	}

	// -------------------------------------------------------------------------
	// Provider Detection Callbacks.
	// -------------------------------------------------------------------------

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_wpml() {
		return defined( 'ICL_SITEPRESS_VERSION' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_polylang() {
		return function_exists( 'pll_languages_list' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_translatepress() {
		return class_exists( 'TRP_Translate_Press' ) && self::is_plugin_file_active( 'translatepress-multilingual/index.php' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_weglot() {
		return function_exists( 'weglot_get_service' ) && self::is_plugin_file_active( 'weglot/weglot.php' );
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_linguise() {
		return class_exists( '\Linguise\WordPress\Helper' ) && self::is_plugin_file_active( 'linguise/linguise.php' );
	}

	// -------------------------------------------------------------------------
	// Language Extraction Per Provider.
	// -------------------------------------------------------------------------

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	private static function languages_wpml() {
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
	private static function languages_polylang() {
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
	private static function languages_translatepress() {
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
	private static function languages_weglot() {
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

		return apply_filters( 'wpext_dealpulse_weglot_languages', array() );
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	private static function languages_linguise() {
		if ( ! self::is_linguise() ) {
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

	// -------------------------------------------------------------------------
	// Utilities.
	// -------------------------------------------------------------------------

	/**
	 * Check if a plugin file is active.
	 *
	 * @param string $plugin_file Plugin bootstrap relative to wp-content/plugins.
	 * @return bool
	 */
	private static function is_plugin_file_active( $plugin_file ) {
		if ( ! function_exists( 'is_plugin_active' ) ) {
			require_once ABSPATH . 'wp-admin/includes/plugin.php';
		}

		return is_plugin_active( $plugin_file ) || is_plugin_active_for_network( $plugin_file );
	}
}
