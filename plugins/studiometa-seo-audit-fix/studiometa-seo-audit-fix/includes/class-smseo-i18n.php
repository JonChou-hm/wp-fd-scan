<?php
/**
 * Locale detection, bridging whichever translation plugin the site uses.
 *
 * The multilingual positioning only works if the plugin can actually tell
 * which language a page is in. There is no WordPress core answer to that
 * question for a multilingual site, so this bridges Polylang, WPML and
 * TranslatePress, and falls back to URL shape.
 *
 * Getting this wrong is not cosmetic. A French page scored against the English
 * rule pack is told its title is too long at the wrong threshold, gets its
 * readability measured with a formula that does not apply, and has none of the
 * checks that matter for Bill 96 run against it.
 *
 * @package StudioMeta_SEO_Audit_Fix
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class SMSEO_I18n {

	/**
	 * Locales with a native rule pack on the backend.
	 *
	 * Anything else is audited with the English pack and told so, rather than
	 * silently scored against rules that do not apply to it.
	 */
	const SUPPORTED = array( 'en', 'fr-CA', 'fa-IR' );

	/** The site's own primary locale, as a BCP-47 tag. */
	public static function primary_locale() {
		$wp_locale = get_locale();
		return self::normalise( $wp_locale );
	}

	/**
	 * Map a WordPress locale to BCP-47.
	 *
	 * fr_CA becomes fr-CA and stays distinct from fr: the Québec rule pack and
	 * the Bill 96 report key off the region subtag, and collapsing it would
	 * lose the entire feature for the customers it was built for.
	 */
	public static function normalise( $locale ) {
		$locale = str_replace( '_', '-', (string) $locale );
		if ( '' === $locale ) {
			return 'en';
		}

		$parts = explode( '-', $locale );
		$lang   = strtolower( $parts[0] );
		$region = isset( $parts[1] ) ? strtoupper( substr( $parts[1], 0, 2 ) ) : '';

		if ( 'fa' === $lang ) {
			return 'fa-IR';
		}
		if ( 'fr' === $lang ) {
			// Plain 'fr' is treated as Québec French. For a France-based
			// customer the Québec checks are advisory noise; for a Québec
			// customer, falling back to English would drop the only checks
			// that matter to them legally. The second failure is much worse.
			return 'CA' === $region || '' === $region ? 'fr-CA' : 'fr-' . $region;
		}
		if ( 'en' === $lang ) {
			return 'en';
		}

		return $region ? $lang . '-' . $region : $lang;
	}

	public static function is_supported( $locale ) {
		return in_array( self::normalise( $locale ), self::SUPPORTED, true );
	}

	/** Which translation plugin is active, or '' for none. */
	public static function detect_plugin() {
		if ( function_exists( 'pll_languages_list' ) ) {
			return 'polylang';
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			return 'wpml';
		}
		if ( class_exists( 'TRP_Translate_Press' ) ) {
			return 'translatepress';
		}
		if ( defined( 'WEGLOT_VERSION' ) ) {
			return 'weglot';
		}
		return '';
	}

	/**
	 * The locale set to send to the backend.
	 *
	 * Shape matches the site_locales table: locale, strategy, host,
	 * path_prefix, is_primary, source.
	 */
	public static function site_locales() {
		$plugin = self::detect_plugin();

		switch ( $plugin ) {
			case 'polylang':
				return self::polylang_locales();
			case 'wpml':
				return self::wpml_locales();
			case 'translatepress':
				return self::translatepress_locales();
			default:
				return array(
					array(
						'locale'      => self::primary_locale(),
						'strategy'    => 'none',
						'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
						'path_prefix' => null,
						'is_primary'  => true,
						'source'      => '',
					),
				);
		}
	}

	private static function polylang_locales() {
		$out     = array();
		$default = function_exists( 'pll_default_language' ) ? pll_default_language( 'slug' ) : '';
		$langs   = pll_languages_list( array( 'fields' => '' ) );

		foreach ( (array) $langs as $lang ) {
			// Polylang exposes the URL strategy in its options; reading the
			// home_url of each language is more reliable than reproducing the
			// option logic, which differs across major versions.
			$url    = is_object( $lang ) && method_exists( $lang, 'get_home_url' ) ? $lang->get_home_url() : home_url();
			$slug   = is_object( $lang ) ? $lang->slug : (string) $lang;
			$locale = is_object( $lang ) && ! empty( $lang->locale ) ? $lang->locale : $slug;

			$host = wp_parse_url( $url, PHP_URL_HOST );
			$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );

			$out[] = array(
				'locale'      => self::normalise( $locale ),
				'strategy'    => $host !== wp_parse_url( home_url(), PHP_URL_HOST ) ? 'subdomain' : ( $path ? 'path' : 'none' ),
				'host'        => $host,
				'path_prefix' => $path ? $path : null,
				'is_primary'  => $slug === $default,
				'source'      => 'polylang',
			);
		}
		return $out;
	}

	private static function wpml_locales() {
		$out  = array();
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a third-party (WPML) hook
		$list = apply_filters( 'wpml_active_languages', null, array( 'skip_missing' => 0 ) );
		if ( ! is_array( $list ) ) {
			return $out;
		}
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a third-party (WPML) hook
		$default = apply_filters( 'wpml_default_language', null );

		foreach ( $list as $code => $lang ) {
			$url  = isset( $lang['url'] ) ? $lang['url'] : home_url();
			$host = wp_parse_url( $url, PHP_URL_HOST );
			$path = trim( (string) wp_parse_url( $url, PHP_URL_PATH ), '/' );

			$out[] = array(
				'locale'      => self::normalise( isset( $lang['default_locale'] ) ? $lang['default_locale'] : $code ),
				'strategy'    => $host !== wp_parse_url( home_url(), PHP_URL_HOST ) ? 'domain' : ( $path ? 'path' : 'none' ),
				'host'        => $host,
				'path_prefix' => $path ? $path : null,
				'is_primary'  => $code === $default,
				'source'      => 'wpml',
			);
		}
		return $out;
	}

	private static function translatepress_locales() {
		$settings = get_option( 'trp_settings', array() );
		$default  = isset( $settings['default-language'] ) ? $settings['default-language'] : get_locale();
		$langs    = isset( $settings['translation-languages'] ) ? (array) $settings['translation-languages'] : array( $default );
		$slugs    = isset( $settings['url-slugs'] ) ? (array) $settings['url-slugs'] : array();

		// "Use a subdirectory for the default language": every page of the
		// default language then lives under its prefix too (/fa/ on
		// rds-persian.ca), and the Languages tab listed it as the bare domain.
		$default_prefixed = isset( $settings['add-subdirectory-to-default-language'] ) && 'yes' === $settings['add-subdirectory-to-default-language'];

		$out = array();
		foreach ( $langs as $lang ) {
			$is_default = ( $lang === $default );
			$prefixed   = ! $is_default || $default_prefixed;
			$out[]      = array(
				'locale'      => self::normalise( $lang ),
				// TranslatePress always uses a path prefix, and omits it for
				// the default language unless configured otherwise.
				'strategy'    => $prefixed ? 'path' : 'none',
				'host'        => wp_parse_url( home_url(), PHP_URL_HOST ),
				'path_prefix' => $prefixed ? ( isset( $slugs[ $lang ] ) ? $slugs[ $lang ] : $lang ) : null,
				'is_primary'  => $is_default,
				'source'      => 'translatepress',
			);
		}
		return $out;
	}

	/**
	 * Translations TranslatePress holds for any of these texts, by language.
	 *
	 * Changing an original title or description orphans its translation: on
	 * rds-persian.ca a new Persian title for /fa/alvand/ made the French view
	 * show it in Persian, where "Découvrez Alvand — ..." had been. Only
	 * translations someone made or accepted count (status 1 or 2).
	 *
	 * @param string[] $texts Candidate originals.
	 * @return array<string,string> language code => translated text.
	 */
	public static function translations_of( array $texts ) {
		if ( 'translatepress' !== self::detect_plugin() ) {
			return array();
		}
		$texts = array_values( array_unique( array_filter( array_map( 'trim', $texts ), 'strlen' ) ) );
		if ( ! $texts ) {
			return array();
		}
		global $wpdb;
		$settings = get_option( 'trp_settings', array() );
		$default  = strtolower( (string) ( $settings['default-language'] ?? '' ) );
		$langs    = (array) ( $settings['translation-languages'] ?? array() );
		$out      = array();
		foreach ( $langs as $lang ) {
			$lang = strtolower( (string) $lang );
			if ( '' === $default || $lang === $default || ! preg_match( '/^[a-z_]+$/', $default . $lang ) ) {
				continue;
			}
			$table = $wpdb->prefix . 'trp_dictionary_' . $default . '_' . $lang;
			$place = implode( ',', array_fill( 0, count( $texts ), '%s' ) );
			// The table name goes in as an identifier (%i, WordPress 6.2+); only
			// the number of %s placeholders is built.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- TranslatePress's own table, named from its settings and checked above.
			$found = $wpdb->get_var( $wpdb->prepare( "SELECT translated FROM %i WHERE status <> 0 AND translated <> '' AND original IN ({$place}) LIMIT 1", array_merge( array( $table ), $texts ) ) );
			if ( is_string( $found ) && '' !== $found ) {
				$out[ $lang ] = $found;
			}
		}
		return $out;
	}

	/**
	 * What a title or description change would cost the translated views, in
	 * one sentence, or '' when nothing is lost.
	 *
	 * @param array $draft A draft from the service (field, before_value, wp_post_id).
	 */
	public static function translation_note( array $draft ) {
		$field = (string) ( $draft['field'] ?? '' );
		if ( ! in_array( $field, array( 'title', 'meta_description' ), true ) ) {
			return '';
		}
		$before = (string) ( $draft['before_value'] ?? '' );
		$texts  = array( $before, (string) preg_split( '/\s[|\-–—]\s/u', $before )[0] );
		// The post's name counts only when the search title is built from it
		// (/fa/alvand/); a custom title (/fa/supporters/) does not show it.
		if ( 'title' === $field && ! empty( $draft['wp_post_id'] ) ) {
			$name = trim( (string) get_the_title( (int) $draft['wp_post_id'] ) );
			if ( '' !== $name && false !== strpos( $before, $name ) ) {
				$texts[] = $name;
			}
		}
		// A title or description written for each translated language here
		// is what those pages show, whatever happens to the original.
		if ( ! empty( $draft['wp_post_id'] ) && 'translatepress' === self::detect_plugin() ) {
			$settings = get_option( 'trp_settings', array() );
			$others   = array_diff( (array) ( $settings['translation-languages'] ?? array() ), array( $settings['default-language'] ?? '' ) );
			$over     = self::overrides( (int) $draft['wp_post_id'] );
			$covered  = $others && ! array_filter(
				$others,
				static function ( $l ) use ( $over, $field ) {
					return empty( $over[ $l ][ $field ] );
				}
			);
			if ( $covered ) {
				return '';
			}
		}
		$found = self::translations_of( $texts );
		if ( ! $found ) {
			// No translation stored: the translated pages show the original
			// as it is. For a title that is what searchers in that language
			// read (on rds-persian.ca the Persian pages' titles are French and
			// serve the French pages too), so the change reaches them as well.
			if ( 'title' === $field && 'translatepress' === self::detect_plugin() ) {
				return __( 'The translated pages show this title as it is (TranslatePress has no translation of it). After this change they show the new title too, until you translate it in TranslatePress.', 'studiometa-seo-audit-fix' );
			}
			return '';
		}
		$parts = array();
		foreach ( $found as $lang => $text ) {
			$short   = function_exists( 'mb_strimwidth' ) ? mb_strimwidth( wp_strip_all_tags( $text ), 0, 70, '…' ) : $text;
			$parts[] = strtoupper( strtok( $lang, '_' ) ) . ': «' . $short . '»';
		}
		return sprintf(
			/* translators: %s: languages and their current translated text */
			__( 'The translated pages show a translation of the current text (%s). After this change they show the new text untranslated until you translate it in TranslatePress.', 'studiometa-seo-audit-fix' ),
			implode( ' · ', $parts )
		);
	}

	// ── Search title and description per language ─────────────────────────
	//
	// TranslatePress translates what the SEO plugin prints only with its paid
	// SEO Pack; without it every translated page shows the original title and
	// description in search results (8 French pages on rds-persian.ca showed
	// Persian). The owner writes them here and this plugin hands them to Yoast
	// or Rank Math when the page is viewed in that language.

	const OVERRIDE_KEY = '_smseo_i18n_seo';

	/** TranslatePress language of the current front-end request, or ''. */
	public static function current_language() {
		global $TRP_LANGUAGE; // phpcs:ignore WordPress.NamingConventions.ValidVariableName -- TranslatePress's global.
		return is_string( $TRP_LANGUAGE ) ? $TRP_LANGUAGE : '';
	}

	/** @return array<string,array{title?:string,meta_description?:string}> */
	public static function overrides( $post_id ) {
		$all = get_post_meta( (int) $post_id, self::OVERRIDE_KEY, true );
		return is_array( $all ) ? $all : array();
	}

	public static function set_override( $post_id, $lang, $title, $meta ) {
		$all          = self::overrides( $post_id );
		$entry        = array_filter(
			array(
				'title'            => sanitize_text_field( (string) $title ),
				'meta_description' => sanitize_text_field( (string) $meta ),
			),
			'strlen'
		);
		$all[ $lang ] = $entry;
		$all          = array_filter( $all );
		if ( $all ) {
			update_post_meta( (int) $post_id, self::OVERRIDE_KEY, $all );
		} else {
			delete_post_meta( (int) $post_id, self::OVERRIDE_KEY );
		}
	}

	/** The override for this request's language, if the page has one. */
	private static function override_now( $field ) {
		if ( ! class_exists( 'TRP_Translate_Press' ) ) {
			return '';
		}
		$lang = self::current_language();
		if ( '' === $lang || ! is_singular() ) {
			return '';
		}
		$settings = get_option( 'trp_settings', array() );
		if ( $lang === ( $settings['default-language'] ?? '' ) ) {
			return '';
		}
		$all = self::overrides( get_queried_object_id() );
		return (string) ( $all[ $lang ][ $field ] ?? '' );
	}

	public static function filter_title( $title ) {
		$ours = self::override_now( 'title' );
		return '' !== $ours ? $ours : $title;
	}

	public static function filter_description( $desc ) {
		$ours = self::override_now( 'meta_description' );
		return '' !== $ours ? $ours : $desc;
	}

	/**
	 * Always registered: this plugin loads before TranslatePress, so asking
	 * whether it is active here answered no and the filters never ran. The
	 * check happens per request, in override_now().
	 */
	public static function register_public() {
		foreach ( array( 'wpseo_title', 'wpseo_opengraph_title', 'rank_math/frontend/title' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'filter_title' ), 20 );
		}
		foreach ( array( 'wpseo_metadesc', 'wpseo_opengraph_desc', 'rank_math/frontend/description' ) as $hook ) {
			add_filter( $hook, array( __CLASS__, 'filter_description' ), 20 );
		}
	}

	/** TranslatePress's code for a locale tag: 'fr-CA' -> 'fr_CA'. */
	public static function trp_code( $locale ) {
		$settings = get_option( 'trp_settings', array() );
		foreach ( (array) ( $settings['translation-languages'] ?? array() ) as $code ) {
			if ( strtolower( str_replace( '_', '-', $code ) ) === strtolower( (string) $locale ) ) {
				return $code;
			}
		}
		return '';
	}

	/** The locale of one post. */
	public static function locale_for_post( $post_id ) {
		if ( function_exists( 'pll_get_post_language' ) ) {
			$lang = pll_get_post_language( $post_id, 'locale' );
			if ( $lang ) {
				return self::normalise( $lang );
			}
		}
		if ( defined( 'ICL_SITEPRESS_VERSION' ) ) {
			// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- a third-party (WPML) hook
			$details = apply_filters( 'wpml_post_language_details', null, $post_id );
			if ( is_array( $details ) && ! empty( $details['locale'] ) ) {
				return self::normalise( $details['locale'] );
			}
		}
		return self::primary_locale();
	}

	/** Whether the admin UI should render right-to-left. */
	public static function is_rtl_locale( $locale ) {
		$lang = strtolower( explode( '-', self::normalise( $locale ) )[0] );
		return in_array( $lang, array( 'fa', 'ar', 'he', 'ur', 'ps', 'dv' ), true );
	}
}
