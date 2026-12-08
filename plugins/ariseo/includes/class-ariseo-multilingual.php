<?php
/**
 * AriLanguages, Polylang and WPML support.
 *
 * Polylang and WPML translate text fields and templates through wpml-config.xml.
 * AriLanguages does not read that file: AriSEO registers its text settings as strings
 * (Languages → Strings) and translates them on the front end itself.
 * This class also handles per-language home URLs, og:locale:alternate, translating IDs
 * when a post is copied into a new language, and refreshing the settings cache when the
 * language is known.
 *
 * Polylang functions used (all public API, checked against Polylang 3.9.1, and provided by
 * AriLanguages 1.3.1 while its Compatibility setting is on): pll_languages_list,
 * pll_current_language, pll_home_url, pll_get_post_translations, pll_get_term_translations,
 * pll_get_term, pll_get_post, pll_register_string, pll__.
 * AriLanguages differences handled here: pll_languages_list( fields '' ) returns arrays, not
 * objects; it has no pll_language_defined or pll_translate_*_meta hooks (arilang_copy_post
 * is used instead).
 *
 * @package AriSEO
 */

defined( 'ABSPATH' ) || exit;

/**
 * Multilingual helpers.
 */
class AriSEO_Multilingual {

	/**
	 * Settings that hold text visitors read, so translators need them.
	 * Matches the admin-texts list in wpml-config.xml.
	 */
	const TEXT_KEYS = array( 'home_title', 'home_desc', 'org_name', 'author_title', 'author_desc', 'date_title', 'search_title', 'notfound_title', 'bc_home', 'bc_prefix', 'llms_intro' );

	/**
	 * Hook in.
	 */
	public static function init() {
		// Translated settings only apply once the language is known: re-read them then.
		add_action( 'pll_language_defined', array( 'AriSEO_Options', 'flush' ), 6 );
		add_action( 'change_locale', array( 'AriSEO_Options', 'flush' ) );
		add_action( 'wpml_language_has_switched', array( 'AriSEO_Options', 'flush' ) );

		// IDs copied into a new translation must point at the translated term or image.
		add_filter( 'pll_translate_post_meta', array( __CLASS__, 'translate_meta' ), 10, 3 );
		add_filter( 'pll_translate_term_meta', array( __CLASS__, 'translate_meta' ), 10, 3 );
		add_action( 'arilang_copy_post', array( __CLASS__, 'arilang_copy_post' ), 10, 4 );

		if ( is_admin() ) {
			add_action( 'admin_init', array( __CLASS__, 'seed_translatable_settings' ) );
			add_action( 'admin_init', array( __CLASS__, 'register_strings' ) );
		} else {
			// AriLanguages: translate AriSEO's text settings, and re-read them once the URL's language is known.
			add_filter( 'option_' . AriSEO_Options::OPTION, array( __CLASS__, 'translate_settings' ) );
			add_action( 'wp', array( __CLASS__, 'flush_for_arilanguages' ), 0 );
		}
	}

	/**
	 * Which multilingual plugin is active.
	 *
	 * While Polylang is still active next to AriLanguages (its migration mode), the pll_
	 * functions are Polylang's own, so Polylang is reported.
	 *
	 * @return string arilanguages|polylang|wpml|''
	 */
	public static function plugin() {
		$pll = function_exists( 'pll_languages_list' ) && function_exists( 'pll_current_language' );
		if ( $pll && defined( 'ARILANG_VERSION' ) && ! defined( 'POLYLANG_VERSION' ) ) {
			return 'arilanguages';
		}
		if ( $pll ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		return '';
	}

	/**
	 * Display name of the active multilingual plugin.
	 *
	 * @return string
	 */
	public static function plugin_name() {
		$names = array(
			'arilanguages' => 'AriLanguages',
			'polylang'     => 'Polylang',
			'wpml'         => 'WPML',
		);
		$id = self::plugin();
		return isset( $names[ $id ] ) ? $names[ $id ] : '';
	}

	/**
	 * Whether languages are read through the Polylang functions (Polylang or AriLanguages).
	 *
	 * @return bool
	 */
	public static function uses_pll() {
		return in_array( self::plugin(), array( 'arilanguages', 'polylang' ), true );
	}

	/**
	 * AriLanguages is active but its Compatibility setting is off, so AriSEO cannot see
	 * the languages: worth telling the owner.
	 *
	 * @return bool
	 */
	public static function arilanguages_unreachable() {
		return defined( 'ARILANG_VERSION' ) && ! defined( 'POLYLANG_VERSION' ) && ! function_exists( 'pll_languages_list' );
	}

	/**
	 * Active languages.
	 *
	 * @return array slug => [ locale, home ].
	 */
	public static function languages() {
		if ( ! self::uses_pll() ) {
			return array();
		}
		$out = array();
		foreach ( (array) pll_languages_list( array( 'fields' => '' ) ) as $lang ) {
			// Polylang returns objects, AriLanguages arrays.
			$lang = is_array( $lang ) ? (object) $lang : $lang;
			if ( ! is_object( $lang ) || empty( $lang->slug ) ) {
				continue;
			}
			// Polylang hides inactive languages from visitors; leave them out too.
			if ( isset( $lang->active ) && false === $lang->active ) {
				continue;
			}
			$locale             = ! empty( $lang->facebook ) ? (string) $lang->facebook : ( isset( $lang->locale ) ? (string) $lang->locale : '' );
			$out[ $lang->slug ] = array(
				'locale' => self::og_locale( $locale ),
				'home'   => (string) pll_home_url( $lang->slug ),
			);
		}
		return $out;
	}

	/**
	 * Home URL in the current language (or the given one).
	 *
	 * @param string $lang Language slug.
	 * @return string
	 */
	public static function home_url( $lang = '' ) {
		if ( self::uses_pll() ) {
			$url = (string) pll_home_url( $lang );
			if ( '' !== $url ) {
				return $url;
			}
		}
		return home_url( '/' );
	}

	/**
	 * Home URLs for every language, for the sitemap.
	 *
	 * @return string[]
	 */
	public static function home_urls() {
		$langs = self::languages();
		if ( ! $langs ) {
			return array( home_url( '/' ) );
		}
		return array_values( array_unique( wp_list_pluck( $langs, 'home' ) ) );
	}

	/**
	 * Turn a WordPress locale into the form Open Graph expects (language_TERRITORY).
	 *
	 * @param string $locale Locale such as nb_NO or de_DE_formal.
	 * @return string
	 */
	public static function og_locale( $locale ) {
		$locale = (string) $locale;
		if ( preg_match( '/^([a-z]{2,3})_([A-Z]{2})/', $locale, $m ) ) {
			return $m[1] . '_' . $m[2];
		}
		return $locale;
	}

	/**
	 * Locales of the other languages this page exists in, for og:locale:alternate.
	 *
	 * @param array $ctx Page context from AriSEO_Context.
	 * @return string[]
	 */
	public static function alternate_locales( $ctx ) {
		$langs   = self::languages();
		$current = self::uses_pll() ? (string) pll_current_language() : '';
		if ( ! $langs || '' === $current ) {
			return array();
		}

		$slugs = array();
		$kind  = isset( $ctx['kind'] ) ? $ctx['kind'] : '';
		if ( 'front' === $kind ) {
			$slugs = array_keys( $langs ); // Every language has a home page.
		} elseif ( in_array( $kind, array( 'singular', 'blog' ), true ) && ! empty( $ctx['post'] ) ) {
			$slugs = array_keys( (array) pll_get_post_translations( (int) $ctx['post']->ID ) );
		} elseif ( 'term' === $kind && ! empty( $ctx['term'] ) ) {
			$slugs = array_keys( (array) pll_get_term_translations( (int) $ctx['term']->term_id ) );
		}

		$out = array();
		foreach ( $slugs as $slug ) {
			if ( $slug !== $current && isset( $langs[ $slug ] ) ) {
				$out[] = $langs[ $slug ]['locale'];
			}
		}
		$mine = isset( $langs[ $current ] ) ? $langs[ $current ]['locale'] : '';
		// Two languages can share a locale; list each once, never the page's own.
		return array_values( array_diff( array_unique( $out ), array( $mine ) ) );
	}

	/**
	 * When Polylang copies AriSEO fields into a new translation, point stored IDs
	 * at the translated category and image.
	 *
	 * @param mixed  $value Meta value.
	 * @param string $key   Meta key.
	 * @param string $lang  Target language slug.
	 * @return mixed
	 */
	public static function translate_meta( $value, $key, $lang ) {
		if ( '_ariseo_primary_term' === $key && function_exists( 'pll_get_term' ) && (int) $value ) {
			$translated = (int) pll_get_term( (int) $value, $lang );
			// No translated category yet: drop the primary term rather than point at another language.
			return $translated ? $translated : '';
		}
		if ( '_ariseo_og_image_id' === $key && function_exists( 'pll_get_post' ) && (int) $value ) {
			$translated = (int) pll_get_post( (int) $value, $lang );
			// Media is often not translated: then the same image is the right one.
			return $translated ? $translated : $value;
		}
		return $value;
	}

	/**
	 * AriLanguages copies custom fields into a new translation as they are (it has no
	 * meta translation filter): point the copied IDs at the translated term and image.
	 *
	 * @param int   $from Source post.
	 * @param int   $to   New translation.
	 * @param array $lang Target language (slug, ...).
	 * @param bool  $all  True when the translation was just created.
	 */
	public static function arilang_copy_post( $from, $to, $lang, $all ) {
		$slug = is_array( $lang ) && isset( $lang['slug'] ) ? (string) $lang['slug'] : ( is_string( $lang ) ? $lang : '' );
		if ( ! $all || '' === $slug || ! $to ) {
			return;
		}
		foreach ( array( '_ariseo_primary_term', '_ariseo_og_image_id' ) as $key ) {
			$value = get_post_meta( (int) $to, $key, true );
			if ( '' === $value || false === $value ) {
				continue;
			}
			$new = self::translate_meta( $value, $key, $slug );
			if ( '' === $new ) {
				delete_post_meta( (int) $to, $key );
			} elseif ( (string) $new !== (string) $value ) {
				update_post_meta( (int) $to, $key, $new );
			}
		}
	}

	/**
	 * AriLanguages: list AriSEO's text settings under Languages → Strings (group "AriSEO").
	 * Registered from admin requests only; AriLanguages stores the list.
	 */
	public static function register_strings() {
		if ( 'arilanguages' !== self::plugin() || ! current_user_can( 'manage_options' ) || ! function_exists( 'pll_register_string' ) ) {
			return;
		}
		$saved = AriSEO_Options::saved(); // The original text, never a translation.
		foreach ( self::text_setting_keys() as $key ) {
			$value = (string) ( array_key_exists( $key, $saved ) ? $saved[ $key ] : AriSEO_Options::get( $key ) );
			if ( '' !== trim( $value ) ) {
				pll_register_string( self::string_label( $key ), $value, 'AriSEO', in_array( $key, array( 'llms_intro', 'home_desc', 'author_desc' ), true ) || '_desc' === substr( $key, -5 ) );
			}
		}
	}

	/**
	 * Readable label for a text setting on the Strings screen.
	 *
	 * @param string $key Setting key.
	 * @return string
	 */
	public static function string_label( $key ) {
		$labels = array(
			'home_title'     => __( 'Home page title', 'ariseo' ),
			'home_desc'      => __( 'Home page description', 'ariseo' ),
			'org_name'       => __( 'Organisation name', 'ariseo' ),
			'author_title'   => __( 'Author archive title', 'ariseo' ),
			'author_desc'    => __( 'Author archive description', 'ariseo' ),
			'date_title'     => __( 'Date archive title', 'ariseo' ),
			'search_title'   => __( 'Search results title', 'ariseo' ),
			'notfound_title' => __( 'Page not found title', 'ariseo' ),
			'bc_home'        => __( 'Breadcrumb: home label', 'ariseo' ),
			'bc_prefix'      => __( 'Breadcrumb: prefix', 'ariseo' ),
			'llms_intro'     => __( 'llms.txt introduction', 'ariseo' ),
		);
		if ( isset( $labels[ $key ] ) ) {
			return $labels[ $key ];
		}
		if ( preg_match( '/^(pt|ptarchive|tax)_(.+)_(title|desc)$/', $key, $m ) ) {
			$object = 'tax' === $m[1] ? get_taxonomy( $m[2] ) : get_post_type_object( $m[2] );
			$name   = $object && ! empty( $object->labels->singular_name ) ? $object->labels->singular_name : $m[2];
			if ( 'ptarchive' === $m[1] ) {
				/* translators: %s: post type name */
				$name = sprintf( __( '%s archive', 'ariseo' ), $name );
			}
			/* translators: %s: post type, archive or taxonomy name */
			return sprintf( 'title' === $m[3] ? __( '%s: title template', 'ariseo' ) : __( '%s: description template', 'ariseo' ), $name );
		}
		return $key;
	}

	/**
	 * AriLanguages: translate AriSEO's text settings into the visitor's language.
	 * (Polylang and WPML do this themselves from wpml-config.xml.)
	 *
	 * @param mixed $settings Stored settings.
	 * @return mixed
	 */
	public static function translate_settings( $settings ) {
		if ( AriSEO_Options::$raw || ! is_array( $settings ) || 'arilanguages' !== self::plugin() || ! function_exists( 'pll__' ) ) {
			return $settings;
		}
		foreach ( self::text_setting_keys() as $key ) {
			if ( isset( $settings[ $key ] ) && is_string( $settings[ $key ] ) && '' !== $settings[ $key ] ) {
				$settings[ $key ] = (string) pll__( $settings[ $key ] );
			}
		}
		return $settings;
	}

	/**
	 * Settings read before AriLanguages knew the language hold the default language's text.
	 */
	public static function flush_for_arilanguages() {
		if ( 'arilanguages' === self::plugin() ) {
			AriSEO_Options::flush();
		}
	}

	/**
	 * Polylang can only offer a setting for translation once it is stored. Store the
	 * defaults of AriSEO's text settings once, so they show up in Strings translations.
	 */
	public static function seed_translatable_settings() {
		if ( 'polylang' !== self::plugin() || ! current_user_can( 'manage_options' ) ) {
			return;
		}
		$keys = self::text_setting_keys();
		// Re-check only when the list changes (a new post type or taxonomy appears).
		$hash = md5( implode( ',', $keys ) );
		if ( get_option( 'ariseo_ml_seeded' ) === $hash ) {
			return;
		}
		$saved   = AriSEO_Options::saved();
		$missing = array();
		foreach ( $keys as $key ) {
			if ( ! array_key_exists( $key, $saved ) ) {
				$missing[ $key ] = AriSEO_Options::get( $key );
			}
		}
		if ( $missing ) {
			AriSEO_Options::update( $missing );
		}
		// Mark done only when the stored settings now hold every key.
		if ( ! array_diff_key( $missing, AriSEO_Options::saved() ) ) {
			update_option( 'ariseo_ml_seeded', $hash, false );
		}
	}

	/**
	 * Every text setting translators may need, including per type and per taxonomy templates.
	 *
	 * @return string[]
	 */
	public static function text_setting_keys() {
		$keys = self::TEXT_KEYS;
		foreach ( AriSEO_Options::post_types() as $type => $obj ) {
			$keys[] = "pt_{$type}_title";
			$keys[] = "pt_{$type}_desc";
			if ( ! empty( $obj->has_archive ) ) {
				$keys[] = "ptarchive_{$type}_title";
				$keys[] = "ptarchive_{$type}_desc";
			}
		}
		foreach ( array_keys( AriSEO_Options::taxonomies() ) as $tax ) {
			$keys[] = "tax_{$tax}_title";
			$keys[] = "tax_{$tax}_desc";
		}
		sort( $keys );
		return $keys;
	}
}
