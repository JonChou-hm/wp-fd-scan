<?php
/**
 * Google Sheets connection: Apps Script web app URL, shared secret, tab name.
 *
 * @package AppWizards\OrdersToGoogleSheets
 */

namespace AppWizards\OrdersToGoogleSheets;

defined( 'ABSPATH' ) || exit;

/**
 * Connection settings.
 */
class Connection {

	const MASK = '••••';

	/**
	 * Shared secret, created on first use.
	 *
	 * @return string
	 */
	public static function secret() {
		$secret = (string) get_option( 'otgs_secret', '' );
		if ( '' === $secret ) {
			$secret = self::regenerate_secret();
		}
		return $secret;
	}

	/**
	 * New secret. The sheet's script must be updated afterwards.
	 *
	 * @return string
	 */
	public static function regenerate_secret() {
		$secret = wp_generate_password( 40, false, false );
		update_option( 'otgs_secret', $secret, false );
		return $secret;
	}

	/**
	 * Web app URL.
	 *
	 * @return string
	 */
	public static function url() {
		return (string) get_option( 'otgs_webapp_url', '' );
	}

	/**
	 * Sheet tab name.
	 *
	 * @return string
	 */
	public static function sheet() {
		$name = trim( (string) get_option( 'otgs_sheet_name', 'Orders' ) );
		return '' !== $name ? $name : 'Orders';
	}

	/**
	 * Whether a URL is a deployed Apps Script web app.
	 *
	 * @param string $url URL.
	 * @return bool
	 */
	public static function valid_url( $url ) {
		return (bool) preg_match( '#^https://script\.google\.com/(a/[A-Za-z0-9.-]+/)?macros/s/[A-Za-z0-9_-]{20,}/exec$#', (string) $url );
	}

	/**
	 * Masked URL for display.
	 *
	 * @return string
	 */
	public static function masked_url() {
		$url = self::url();
		return '' === $url ? '' : substr( $url, 0, 46 ) . self::MASK . '/exec';
	}

	/**
	 * Whether the store is connected.
	 *
	 * @return bool
	 */
	public static function connected() {
		return self::valid_url( self::url() );
	}

	/**
	 * The script to paste into the sheet, with this store's secret filled in.
	 *
	 * @return string
	 */
	public static function script() {
		$template = file_get_contents( OTGS_PATH . 'assets/apps-script/Code.gs' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents
		return str_replace( '{{SECRET}}', self::secret(), (string) $template );
	}
}
