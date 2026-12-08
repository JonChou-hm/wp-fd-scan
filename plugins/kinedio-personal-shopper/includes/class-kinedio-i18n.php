<?php
/**
 * I18n provider factory (filterable for WPML/Polylang).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_I18n
 */
class Kinedio_I18n {

	/**
	 * Cached provider.
	 *
	 * @var Kinedio_I18n_Provider|null
	 */
	private static $provider = null;

	/**
	 * Active provider.
	 *
	 * @return Kinedio_I18n_Provider
	 */
	public static function provider() {
		if ( null === self::$provider ) {
			$default        = new Kinedio_I18n_Noop();
			self::$provider = apply_filters( 'kinedio_i18n_provider', $default );
			if ( ! self::$provider instanceof Kinedio_I18n_Provider ) {
				self::$provider = new Kinedio_I18n_Noop();
			}
		}
		return self::$provider;
	}

	/**
	 * Site default locale (Settings → General → Site Language, or WPLANG in wp-config.php).
	 *
	 * Do not use get_locale() here: on frontend AJAX (notably WP 6.5) the per-request locale
	 * may stay en_US even when the store default is it_IT.
	 *
	 * @return string
	 */
	public static function get_site_default_locale() {
		if ( defined( 'WPLANG' ) && is_string( WPLANG ) && '' !== WPLANG ) {
			return WPLANG;
		}
		$wplang = get_option( 'WPLANG' );
		if ( is_string( $wplang ) && '' !== $wplang ) {
			return $wplang;
		}
		return 'en_US';
	}
}
