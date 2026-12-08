<?php
/**
 * Loads the translations bundled in /languages.
 *
 * WordPress only reads wp-content/languages/plugins/ on its own; it looks in
 * a plugin's own folder only after load_plugin_textdomain(). Language packs
 * from translate.wordpress.org cover a locale only once enough of it is
 * approved there, so until then the bundled files are what users get. The
 * bundled files are complete and reviewed, so they win over a partial pack.
 *
 * @package AI_Visibility
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FOCUAIVI_I18n {

	const DOMAIN = 'focusweb-ai-visibility';

	public static function init() {
		add_action( 'init', array( __CLASS__, 'load' ), 0 );
	}

	/**
	 * Load the bundled .mo for the current locale, if there is one.
	 *
	 * @return bool True when a bundled file was loaded.
	 */
	public static function load() {
		$mofile = self::locate( determine_locale() );
		if ( '' === $mofile ) {
			return false; // No bundled file: WordPress falls back to its language pack, or English.
		}
		return load_textdomain( self::DOMAIN, $mofile );
	}

	/**
	 * Path of the bundled .mo for a locale. An exact match is preferred; any
	 * other region of the same language (es_MX, de_AT, pt_PT, fr_CA, …) falls
	 * back to the bundled file for that language.
	 *
	 * @param string $locale e.g. 'he_IL'.
	 * @return string Absolute path, or '' when the language is not bundled.
	 */
	public static function locate( $locale ) {
		$locale = (string) $locale;
		if ( ! preg_match( '/^([a-z]{2,3})(?:_[A-Za-z0-9]+)*$/', $locale, $m ) ) {
			return '';
		}
		$dir   = FOCUAIVI_PLUGIN_DIR . 'languages/';
		$exact = $dir . self::DOMAIN . '-' . $locale . '.mo';
		if ( is_readable( $exact ) ) {
			return $exact;
		}
		$same_language = glob( $dir . self::DOMAIN . '-' . $m[1] . '_*.mo' );
		if ( $same_language ) {
			sort( $same_language );
			return $same_language[0];
		}
		return '';
	}
}
