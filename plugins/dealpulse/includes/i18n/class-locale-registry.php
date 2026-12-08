<?php
/**
 * Deal locale registry — languages list, validation, defaults.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves available deal languages for admin + storefront.
 */
class WPEXT_Dealpulse_Locale_Registry {

	/**
	 * Summary.
	 * @return string Site default locale (e.g. en_US → en).
	 */
	public static function get_default_locale() {
		$locale    = determine_locale();
		$short     = self::normalize_locale( $locale );
		$languages = self::detect_languages();

		if ( ! empty( $languages ) && ! isset( $languages[ $short ] ) ) {
			foreach ( array_keys( $languages ) as $code ) {
				if ( 0 === strpos( $code, $short ) || 0 === strpos( $short, $code ) ) {
					$short = $code;
					break;
				}
			}
		}

		/**
		 * Filter default deal locale.
		 *
		 * @param string $short Short locale code.
		 * @param string $locale Full WP locale.
		 */
		return apply_filters( 'wpext_dealpulse_default_locale', $short, $locale );
	}

	/**
	 * Summary.
	 * @return array<string, string> locale => label
	 */
	public static function get_languages() {
		$languages = self::detect_languages();

		if ( empty( $languages ) ) {
			$default   = self::get_default_locale();
			$languages = array(
				$default => self::get_language_label( $default ),
			);
		}

		/**
		 * Filter available deal languages.
		 *
		 * @param array<string, string> $languages Locale => label.
		 */
		return apply_filters( 'wpext_dealpulse_deal_languages', $languages );
	}

	/**
	 * Summary.
	 * @return bool True when a multilingual plugin supplies 2+ languages.
	 */
	public static function has_multilingual_provider() {
		if ( class_exists( 'WPEXT_Dealpulse_Language_Compat' ) ) {
			return WPEXT_Dealpulse_Language_Compat::is_multilingual_active();
		}

		$detected = array();

		if ( class_exists( 'WPEXT_Dealpulse_Locale_Compat' ) ) {
			$detected = WPEXT_Dealpulse_Locale_Compat::get_provider_languages();
		}

		/**
		 * Filter raw provider language map before enabling multilingual UI.
		 *
		 * @param array<string, string> $detected Locale => label from plugins.
		 */
		$detected = apply_filters( 'wpext_dealpulse_detected_languages', $detected );

		return count( $detected ) > 1;
	}

	/**
	 * Summary.
	 * @return bool
	 */
	public static function is_multilingual_enabled() {
		$languages = self::get_languages();

		/**
		 * Force-enable/disable multilingual UI.
		 *
		 * @param bool                  $enabled   Enabled flag.
		 * @param array<string, string> $languages Languages.
		 */
		return (bool) apply_filters(
			'wpext_dealpulse_multilingual_enabled',
			self::has_multilingual_provider(),
			$languages
		);
	}

	/**
	 * Resolve locale from REST/admin request; null when multilingual UI is off.
	 *
	 * @param string|null $locale Requested locale.
	 * @return string|null
	 */
	public static function resolve_request_locale( $locale = null ) {
		if ( ! self::is_multilingual_enabled() ) {
			return null;
		}

		if ( null === $locale || '' === $locale ) {
			return null;
		}

		return self::resolve_locale( $locale );
	}

	/**
	 * Summary.
	 * @param string|null $locale Requested locale.
	 * @return string Sanitized locale that exists in registry.
	 */
	public static function resolve_locale( $locale = null ) {
		$languages = self::get_languages();
		$default   = self::get_default_locale();

		if ( null === $locale || '' === $locale ) {
			$locale = $default;
		}

		$locale = self::normalize_locale( $locale );

		if ( ! isset( $languages[ $locale ] ) ) {
			// Try matching language prefix (en_US → en).
			foreach ( array_keys( $languages ) as $code ) {
				if ( 0 === strpos( $code, $locale ) || 0 === strpos( $locale, $code ) ) {
					return $code;
				}
			}
			return $default;
		}

		return $locale;
	}

	/**
	 * Summary.
	 * @param string $locale Raw locale.
	 * @return string
	 */
	public static function normalize_locale( $locale ) {
		$locale = sanitize_text_field( (string) $locale );
		$locale = str_replace( '_', '-', $locale );

		if ( preg_match( '/^([a-z]{2})(-[a-z]{2})?$/i', $locale, $matches ) ) {
			$base = strtolower( $matches[1] );
			if ( ! empty( $matches[2] ) ) {
				return $base . '-' . strtoupper( substr( $matches[2], 1 ) );
			}
			return $base;
		}

		return sanitize_key( $locale );
	}

	/**
	 * Compare locales in a language-aware way.
	 *
	 * @param string $locale_a Locale code.
	 * @param string $locale_b Locale code.
	 * @return bool
	 */
	public static function locales_match( $locale_a, $locale_b ) {
		$locale_a = self::normalize_locale( $locale_a );
		$locale_b = self::normalize_locale( $locale_b );

		if ( '' === $locale_a || '' === $locale_b ) {
			return false;
		}

		if ( $locale_a === $locale_b ) {
			return true;
		}

		return 0 === strpos( $locale_a, $locale_b ) || 0 === strpos( $locale_b, $locale_a );
	}

	/**
	 * Summary.
	 * @param string      $locale   Locale code.
	 * @param string|null $in_locale Display language (defaults to English).
	 * @return string
	 */
	public static function get_language_label( $locale, $in_locale = null ) {
		$locale = self::normalize_locale( $locale );

		if ( null === $in_locale ) {
			$in_locale = 'en';
		}
		$in_locale = self::normalize_locale( $in_locale );

		if ( function_exists( 'locale_get_display_name' ) ) {
			$wp_locale = str_replace( '-', '_', $locale );
			$in_wp     = str_replace( '-', '_', $in_locale );
			$label     = locale_get_display_name( $wp_locale, $in_wp );
			if ( $label && $label !== $wp_locale ) {
				return $label;
			}
		}

		return self::get_language_label_fallback( $locale );
	}

	/**
	 * Language name in its own locale (e.g. fr → Français, de → Deutsch).
	 *
	 * @param string $locale Locale code.
	 * @return string
	 */
	public static function get_native_language_label( $locale ) {
		return self::get_language_label( $locale, $locale );
	}

	/**
	 * Summary.
	 * @param string $locale Locale code.
	 * @return string
	 */
	private static function get_language_label_fallback( $locale ) {
		$native = array(
			'en' => 'English',
			'de' => 'Deutsch',
			'fr' => 'Français',
			'es' => 'Español',
			'it' => 'Italiano',
			'nl' => 'Nederlands',
			'pt' => 'Português',
			'ur' => 'اردو',
			'ar' => 'العربية',
			'af' => 'Afrikaans',
		);

		$locale = self::normalize_locale( $locale );
		$base   = strtok( $locale, '-' );

		if ( isset( $native[ $locale ] ) ) {
			return $native[ $locale ];
		}
		if ( $base && isset( $native[ $base ] ) ) {
			return $native[ $base ];
		}

		return strtoupper( $locale );
	}

	/**
	 * Summary.
	 * @return array<string, string>
	 */
	private static function detect_languages() {
		$languages = array();

		if ( class_exists( 'WPEXT_Dealpulse_Locale_Compat' ) ) {
			$languages = WPEXT_Dealpulse_Locale_Compat::get_provider_languages();
		}

		if ( ! empty( $languages ) ) {
			return $languages;
		}

		return array();
	}

	/**
	 * Summary.
	 * @return array<string, mixed>
	 */
	public static function export_for_admin() {
		$default   = self::get_default_locale();
		$languages = array(
			$default => self::get_native_language_label( $default ),
		);
		$labels    = array();

		foreach ( array_keys( $languages ) as $code ) {
			$labels[ $code ] = self::get_native_language_label( $code );
		}

		return array(
			'enabled'        => false,
			'default_locale' => $default,
			'languages'      => $labels,
		);
	}

	/**
	 * Sort language list so default locale is first.
	 *
	 * @param array<string, string> $languages Locale => label.
	 * @return array<string, string>
	 */
	private static function sort_languages_by_default( $languages ) {
		$default = self::get_default_locale();
		if ( isset( $languages[ $default ] ) ) {
			$sorted = array( $default => $languages[ $default ] );
			foreach ( $languages as $code => $label ) {
				if ( $code === $default ) {
					continue;
				}
				$sorted[ $code ] = $label;
			}
			return $sorted;
		}
		return $languages;
	}
}
