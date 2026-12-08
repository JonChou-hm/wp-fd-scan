<?php
/**
 * Handles connection logic to Batimo.
 *
 * @package Batimo_Connector
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Batimo_Connection
 */
class Batimo_Connection {

	/**
	 * Generate a cryptographically secure random key.
	 *
	 * @return string 64-character hex string (32 bytes).
	 */
	public static function generate_key() {
		return bin2hex( random_bytes( 32 ) );
	}

	/**
	 * Connect the site to Batimo using a connection token.
	 *
	 * @param string $token The connection token from Batimo dashboard.
	 * @return array|WP_Error Result on success, WP_Error on failure.
	 */
	public static function connect( $token ) {
		if ( empty( $token ) ) {
			return new WP_Error( 'batimo_empty_token', __( 'Please enter a valid connection token.', 'batimo-ai' ) );
		}

		// Prevent duplicate connection.
		if ( self::is_connected() ) {
			return new WP_Error( 'batimo_already_connected', __( 'This site is already connected to Batimo. Disconnect first to reconnect.', 'batimo-ai' ) );
		}

		$key          = self::generate_key();
		$site_url     = home_url();
		$rest_api_url = rest_url( 'batimo/v1/' );

		$result = Batimo_Api::connect( $token, $site_url, $key, $rest_api_url );

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		update_option( 'batimo_api_key', $key );
		update_option( 'batimo_connection_status', 'connected' );

		// Clear cached data on reconnect.
		delete_transient( 'batimo_channel_list' );
		delete_transient( 'batimo_webchat_script' );

		return $result;
	}

	/**
	 * Disconnect / reset connection.
	 */
	public static function disconnect() {
		delete_option( 'batimo_api_key' );
		update_option( 'batimo_connection_status', 'disconnected' );
		delete_option( 'batimo_selected_channel' );
		delete_option( 'batimo_webchat_enabled' );
		delete_transient( 'batimo_channel_list' );
		delete_transient( 'batimo_webchat_script' );
	}

	/**
	 * Check if connected.
	 *
	 * @return bool
	 */
	public static function is_connected() {
		return 'connected' === get_option( 'batimo_connection_status', 'disconnected' );
	}
}
