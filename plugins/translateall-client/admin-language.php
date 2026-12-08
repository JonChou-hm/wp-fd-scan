<?php
defined( 'ABSPATH' ) || exit;

/**
 * Resolve TranslateAll admin strings for the site's language without switching
 * the WordPress dashboard, the user's profile, or the public page language.
 */
function ledtranslate_admin_translation( $translated, $text, $domain ) {
	if ( ! is_admin() ) {
		return $translated;
	}
	$locale = ledtranslate_primary_locale();
	if ( ! preg_match( '/^[a-zA-Z0-9]+(?:[_-][a-zA-Z0-9]+)*$/D', $locale ) ) {
		return $text;
	}

	$controller = WP_Translation_Controller::get_instance();
	if ( $controller->get_locale() === $locale && $translated !== $text ) {
		return $translated;
	}

	static $loaded = array();
	if ( ! isset( $loaded[ $domain ][ $locale ] ) ) {
		$plugin = 'translateall-client' === $domain ? __DIR__ :
			( defined( 'LEDTRANSLATE_PRO_PLUGIN' ) ? dirname( WP_PLUGIN_DIR . '/' . LEDTRANSLATE_PRO_PLUGIN ) : '' );
		$directories = array( WP_LANG_DIR . '/plugins' );
		if ( $plugin ) {
			$directories[] = $plugin . '/languages';
		}
		$parts = explode( '_', str_replace( '-', '_', $locale ) );
		// Traditional Chinese uses a distinct shared pack in Hong Kong and Taiwan.
		$candidates = array( $locale );
		if ( in_array( $locale, array( 'zh_TW', 'zh_HK', 'zh_Hant' ), true ) ) {
			$candidates[] = 'zh_Hant';
		}
		while ( count( $parts ) > 1 ) {
			array_pop( $parts );
			$candidates[] = implode( '_', $parts );
		}
		if ( 'nl' === $parts[0] ) {
			$candidates[] = 'nl_NL';
		}
		foreach ( array_unique( $candidates ) as $candidate ) {
			foreach ( $directories as $directory ) {
				$prefix = $directory . '/' . $domain . '-' . $candidate;
				foreach ( array( '.l10n.php', '.mo' ) as $extension ) {
					if ( is_file( $prefix . $extension ) && $controller->load_file( $prefix . $extension, $domain, $locale ) ) {
						break;
					}
				}
			}
		}
		$loaded[ $domain ][ $locale ] = true;
	}
	$value = $controller->translate( $text, '', $domain, $locale );
	return false === $value ? $text : $value;
}

add_filter( 'gettext_translateall-client', 'ledtranslate_admin_translation', 10, 3 );
add_filter( 'gettext_translateall-pro', 'ledtranslate_admin_translation', 10, 3 );
