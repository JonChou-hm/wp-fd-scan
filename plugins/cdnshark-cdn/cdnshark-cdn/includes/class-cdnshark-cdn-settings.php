<?php
/**
 * Plugin settings: one option array; the token may instead come from
 * wp-config.php (CDNSHARK_CDN_TOKEN).
 *
 * @package CDNShark_CDN
 */

defined( 'ABSPATH' ) || exit;

/**
 * Reads, normalises and saves the plugin's settings and connection state.
 */
class CDNShark_CDN_Settings {

	const OPTION     = 'cdnshark_cdn_settings';
	const CONNECTION = 'cdnshark_cdn_connection';

	/**
	 * Defaults for a fresh install.
	 *
	 * @return array<string, mixed>
	 */
	public static function defaults() {
		return array(
			'token'         => '',
			// Purge a post's pages when it, or a comment on it, changes.
			'purge_content' => true,
			// Purge everything when the theme, menus, widgets, Customizer or
			// permalinks change: these show on every page.
			'purge_site'    => true,
			// Purge everything after plugins, themes or WordPress are updated.
			'purge_updates' => true,
			// Replace the CDN edge's IP with the visitor's. Off until the owner
			// turns it on: it changes what every other plugin sees.
			'real_ip'       => false,
		);
	}

	/**
	 * All settings, merged over the defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function all() {
		$saved = get_option( self::OPTION, array() );

		return array_merge( self::defaults(), is_array( $saved ) ? $saved : array() );
	}

	/**
	 * One setting.
	 *
	 * @param string $key Setting name.
	 * @return mixed
	 */
	public static function get( $key ) {
		$all = self::all();

		return isset( $all[ $key ] ) ? $all[ $key ] : null;
	}

	/** True when the token is set in wp-config.php rather than on the page. */
	public static function token_from_config() {
		return defined( 'CDNSHARK_CDN_TOKEN' ) && '' !== (string) CDNSHARK_CDN_TOKEN;
	}

	/** The API token (wp-config.php wins). */
	public static function token() {
		return self::token_from_config() ? (string) CDNSHARK_CDN_TOKEN : (string) self::get( 'token' );
	}

	/**
	 * Result of the last connection check: ok, message, domain, checked_at.
	 *
	 * @return array<string, mixed>
	 */
	public static function connection() {
		$c = get_option( self::CONNECTION, array() );

		return is_array( $c ) ? $c : array();
	}

	/** The CDNShark domain this site belongs to, once connected. */
	public static function domain() {
		$c = self::connection();

		return ! empty( $c['ok'] ) && ! empty( $c['domain'] ) ? (string) $c['domain'] : '';
	}

	/** Connected: a token, and the last check matched this site to a domain. */
	public static function is_connected() {
		return '' !== self::token() && '' !== self::domain();
	}

	/**
	 * This site's hostname, lower-case, from the Site Address setting.
	 *
	 * @return string
	 */
	public static function site_host() {
		return strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
	}

	/**
	 * Sanitize the settings form. An empty token field keeps the stored token:
	 * the field never shows the token back.
	 *
	 * @param mixed $input Raw form input.
	 * @return array<string, mixed>
	 */
	public static function sanitize( $input ) {
		$input   = is_array( $input ) ? $input : array();
		$current = self::all();
		$out     = self::defaults();

		$token        = isset( $input['token'] ) ? trim( sanitize_text_field( wp_unslash( $input['token'] ) ) ) : '';
		$out['token'] = '' !== $token ? $token : (string) $current['token'];
		if ( ! empty( $input['forget_token'] ) ) {
			$out['token'] = '';
		}

		foreach ( array( 'purge_content', 'purge_site', 'purge_updates', 'real_ip' ) as $key ) {
			$out[ $key ] = ! empty( $input[ $key ] );
		}

		return $out;
	}
}
