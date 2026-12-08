<?php
/**
 * The address of this site as TagDuck knows it.
 *
 * @package TagDuck
 */

namespace TagDuck;

defined( 'ABSPATH' ) || exit;

/**
 * Canonical site address. `home_url()` must not be used for the site identity: translation plugins (Polylang,
 * WPML, TranslatePress) filter it to the current language (`/en`, `?lang=en`), so it changes with the admin
 * language while the TagDuck API key stays bound to one address.
 */
final class Site {

	/**
	 * The address saved in Settings → General ("Site Address"), without a trailing slash and without any
	 * translation plugin's language part. A path is kept: sites in a subdirectory and multisite subdirectory sites
	 * have their own address, and TagDuck compares it. In order: the WP_HOME constant (single site only, like
	 * WordPress itself), the raw `home` option row (not filtered by `option_home` / `pre_option_home`), the
	 * filtered option.
	 *
	 * @return string E.g. `https://example.com` or `https://example.com/blog`.
	 */
	public static function url(): string {
		$home = '';

		// WordPress applies WP_HOME through `pre_option_home`, which the raw read below skips, so it is read here.
		if ( ! is_multisite() && defined( 'WP_HOME' ) ) {
			$configured = constant( 'WP_HOME' );
			$home       = is_string( $configured ) ? $configured : '';
		}
		if ( '' === trim( $home ) ) {
			$raw  = wp_load_alloptions();
			$home = isset( $raw['home'] ) && is_string( $raw['home'] ) ? $raw['home'] : '';
		}
		if ( '' === trim( $home ) ) {
			$option = get_option( 'home' );
			$home   = is_string( $option ) ? $option : '';
		}
		if ( '' === trim( $home ) ) {
			// No address saved at all (not expected): the best WordPress can tell.
			return untrailingslashit( home_url() );
		}

		return untrailingslashit( trim( $home ) );
	}
}
