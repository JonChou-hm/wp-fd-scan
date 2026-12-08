<?php
/**
 * Polylang compatibility.
 *
 * Plugin: Polylang / Polylang Pro
 * URL:    https://wordpress.org/plugins/polylang/
 *
 * Deal translations are resolved by Lite's i18n layer
 * (includes/i18n/class-language-compat.php). This class only makes sure the
 * Polylang locale wins for deal content and exposes the current language to
 * dynamic tags. DealPulse stores deals in custom tables, so no post type
 * needs to be registered with Polylang.
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Polylang compatibility.
 */
class WPEXT_Dealpulse_Compatibility_Polylang extends WPEXT_Dealpulse_Compatibility {

	/**
	 * {@inheritDoc}
	 */
	public function is_active(): bool {
		return defined( 'POLYLANG_VERSION' ) || function_exists( 'pll_current_language' );
	}

	/**
	 * {@inheritDoc}
	 */
	public function init(): void {
		add_filter( 'wpext_dealpulse_current_locale', array( $this, 'resolve_polylang_locale' ), 10, 1 );
		add_filter( 'wpext_dealpulse_dynamic_tag_context', array( $this, 'inject_polylang_context' ), 10, 1 );
	}

	/**
	 * Use the Polylang locale for deal content.
	 *
	 * @param string $locale Locale.
	 * @return string
	 */
	public function resolve_polylang_locale( $locale ) {
		if ( function_exists( 'pll_current_language' ) ) {
			$lang = pll_current_language( 'locale' );
			if ( is_string( $lang ) && '' !== $lang ) {
				return $lang;
			}
		}

		return $locale;
	}

	/**
	 * Add `current_language` (slug) to the dynamic tag context.
	 *
	 * @param array<string, mixed> $context Context.
	 * @return array<string, mixed>
	 */
	public function inject_polylang_context( $context ) {
		if ( is_array( $context ) && function_exists( 'pll_current_language' ) ) {
			$context['current_language'] = (string) pll_current_language( 'slug' );
		}

		return $context;
	}
}
