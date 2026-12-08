<?php
/**
 * Language Helper.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use SitePress;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Provides language-detection helpers for Polylang, WPML, and the WordPress locale.
 */
class Language_Helper {

	/**
	 * Returns the current frontend language code.
	 *
	 * Uses Polylang or WPML current-language API when available,
	 * falls back to the site default language.
	 *
	 * @return string Language code (e.g. "en", "it").
	 */
	public static function get_lang_code(): string {

		// Polylang.
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language( 'slug' );
			if ( ! empty( $lang ) ) {
				return $lang;
			}
		}

		// WPML.
		if ( has_filter( 'wpml_current_language' ) ) {
			$lang = apply_filters( 'wpml_current_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party WPML hook.
			if ( ! empty( $lang ) && 'all' !== $lang ) {
				return $lang;
			}
		}

		return self::get_default_lang_code();
	}

	/**
	 * Returns the site default language code.
	 *
	 * Uses Polylang or WPML default-language API when available,
	 * falls back to the WordPress locale.
	 *
	 * @return string Language code (e.g. "en", "it").
	 */
	public static function get_default_lang_code(): string {

		// Polylang.
		if ( function_exists( 'pll_default_language' ) ) {
			$lang = pll_default_language( 'slug' );
			if ( ! empty( $lang ) ) {
				return $lang;
			}
		}

		// WPML.
		if ( has_filter( 'wpml_default_language' ) ) {
			$lang = apply_filters( 'wpml_default_language', null ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- third-party WPML hook.
			if ( ! empty( $lang ) ) {
				return $lang;
			}
		}

		return substr( get_locale(), 0, 2 );
	}

	/**
	 * Returns the language assigned to a post.
	 *
	 * Supports Polylang and WPML.
	 * Fallback: site default language.
	 *
	 * @param int $post_id The post ID.
	 *
	 * @return string Language code (e.g. "en", "it").
	 */
	public static function get_post_language( int $post_id ): string {

		// Polylang.
		if ( function_exists( 'pll_get_post_language' ) ) {
			$lang = pll_get_post_language( $post_id, 'slug' );
			if ( ! empty( $lang ) ) {
				return $lang;
			}
		}

		// WPML — modern API.
		if ( function_exists( 'wpml_get_language_information' ) ) {
			$info = wpml_get_language_information( null, $post_id );
			if ( ! empty( $info['language_code'] ) ) {
				return $info['language_code'];
			}
		}

		// WPML — classic API.
		if ( function_exists( 'icl_object_id' ) && defined( 'ICL_SITEPRESS_VERSION' ) ) {
			global $sitepress;

			if ( $sitepress instanceof SitePress ) { // @phpstan-ignore class.notFound
				$lang = $sitepress->get_language_for_element( // @phpstan-ignore class.notFound
					$post_id,
					'post_' . get_post_type( $post_id )
				);

				if ( ! empty( $lang ) ) {
					return $lang;
				}
			}
		}

		return self::get_default_lang_code();
	}

	/**
	 * Whether the current admin user's locale is Italian.
	 *
	 * @return bool
	 */
	public static function is_user_locale_italian(): bool {
		return strncmp( get_user_locale(), 'it', 2 ) === 0;
	}
}
