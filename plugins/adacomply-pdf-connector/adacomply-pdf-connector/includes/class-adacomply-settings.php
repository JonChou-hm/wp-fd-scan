<?php
/**
 * Reads and writes the connection options.
 *
 * @package ADAComply_PDF_Connector
 */

defined( 'ABSPATH' ) || exit;

/**
 * Connection settings. All options are stored with autoload off.
 */
final class ADAComply_Settings {

	const CLIENT_ID        = 'adacomply_client_id';
	const SECRET           = 'adacomply_secret';
	const PREVIOUS_SECRET  = 'adacomply_previous_secret';
	const DASHBOARD_URL    = 'adacomply_dashboard_url';
	const CONNECTED_AT     = 'adacomply_connected_at';
	const DEFAULT_API_BASE = 'https://adacomplypdf.com';

	/**
	 * ADAComply API base URL. Override with the ADACOMPLY_API_BASE constant.
	 *
	 * @return string
	 */
	public static function api_base() {
		$base = defined( 'ADACOMPLY_API_BASE' ) ? (string) ADACOMPLY_API_BASE : self::DEFAULT_API_BASE;
		return untrailingslashit( $base );
	}

	/**
	 * Whether a secret is stored.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return '' !== self::secret();
	}

	/**
	 * Current shared secret.
	 *
	 * @return string
	 */
	public static function secret() {
		return (string) get_option( self::SECRET, '' );
	}

	/**
	 * Secrets that are accepted now: current, then previous (key rotation).
	 *
	 * @return string[]
	 */
	public static function accepted_secrets() {
		$secrets = array( self::secret(), (string) get_option( self::PREVIOUS_SECRET, '' ) );
		return array_values( array_unique( array_filter( $secrets, 'strlen' ) ) );
	}

	/**
	 * ADAComply dashboard ID.
	 *
	 * @return int
	 */
	public static function client_id() {
		return (int) get_option( self::CLIENT_ID, 0 );
	}

	/**
	 * Dashboard link.
	 *
	 * @return string
	 */
	public static function dashboard_url() {
		return (string) get_option( self::DASHBOARD_URL, '' );
	}

	/**
	 * Base URL ADAComply calls. Routes are /receive and /pdfs under it.
	 *
	 * @return string
	 */
	public static function connector_url() {
		return untrailingslashit( rest_url( 'adacomply/v1' ) );
	}

	/**
	 * Save a new connection. Keeps the old secret as the previous secret.
	 *
	 * @param int    $client_id     Dashboard ID.
	 * @param string $secret        Shared secret.
	 * @param string $dashboard_url Dashboard link.
	 */
	public static function save_connection( $client_id, $secret, $dashboard_url ) {
		$old = self::secret();
		if ( '' !== $old && ! hash_equals( $old, $secret ) ) {
			update_option( self::PREVIOUS_SECRET, $old, false );
		}
		update_option( self::CLIENT_ID, (int) $client_id, false );
		update_option( self::SECRET, $secret, false );
		update_option( self::DASHBOARD_URL, $dashboard_url, false );
		update_option( self::CONNECTED_AT, time(), false );
	}

	/**
	 * Remove every connection option. Backups and post meta stay.
	 */
	public static function delete_all() {
		foreach ( self::option_names() as $name ) {
			delete_option( $name );
		}
	}

	/**
	 * All option names this plugin owns.
	 *
	 * @return string[]
	 */
	public static function option_names() {
		return array( self::CLIENT_ID, self::SECRET, self::PREVIOUS_SECRET, self::DASHBOARD_URL, self::CONNECTED_AT );
	}
}
