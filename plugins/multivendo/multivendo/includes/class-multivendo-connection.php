<?php
/**
 * The store's connection to MultiVendo.
 *
 * @package MultiVendo
 */

defined( 'ABSPATH' ) || exit;

/**
 * Holds the connection MultiVendo pushed after the merchant approved access
 * (instance id + site secret) and signs every request the plugin makes to
 * MultiVendo with that secret.
 */
class MultiVendo_Connection {

	const OPTION = 'multivendo_connection';

	/**
	 * The stored connection, or null when the store is not connected.
	 *
	 * @return array{instance_id: string, site_secret: string, api_url: string, app_url: string, connected_at: int}|null
	 */
	public static function get() {
		$connection = get_option( self::OPTION );

		if ( ! is_array( $connection ) || empty( $connection['instance_id'] ) || empty( $connection['site_secret'] ) ) {
			return null;
		}

		return $connection;
	}

	/**
	 * @param array<string, mixed> $connection Connection pushed by MultiVendo.
	 */
	public static function save( array $connection ) {
		update_option(
			self::OPTION,
			array(
				'instance_id'  => sanitize_text_field( $connection['instance_id'] ),
				'site_secret'  => (string) $connection['site_secret'],
				'api_url'      => esc_url_raw( $connection['api_url'] ),
				'app_url'      => esc_url_raw( $connection['app_url'] ),
				'connected_at' => time(),
			),
			false
		);
	}

	public static function forget() {
		delete_option( self::OPTION );
	}

	/**
	 * Base URL of the MultiVendo API.
	 */
	public static function api_url() {
		$connection = self::get();

		return untrailingslashit( $connection && ! empty( $connection['api_url'] ) ? $connection['api_url'] : MULTIVENDO_API_URL );
	}

	/**
	 * Where "Connect" sends the merchant: MultiVendo forwards them to this
	 * store's WooCommerce approval screen.
	 */
	public static function connect_url() {
		return add_query_arg( 'store_url', rawurlencode( home_url( '/' ) ), self::api_url() . '/woo/connect' );
	}

	/**
	 * Signature parameters for $purpose ("sso", "activated", ...).
	 *
	 * @param string $purpose What the request is for.
	 * @return array{instance_id: string, ts: string, nonce: string, sig: string}|null
	 */
	public static function signed( $purpose ) {
		$connection = self::get();

		if ( ! $connection ) {
			return null;
		}

		$ts    = (string) time();
		$nonce = wp_generate_password( 32, false, false );
		$data  = implode( "\n", array( $connection['instance_id'], $purpose, $ts, $nonce ) );

		return array(
			'instance_id' => $connection['instance_id'],
			'ts'          => $ts,
			'nonce'       => $nonce,
			'sig'         => rtrim( strtr( base64_encode( hash_hmac( 'sha256', $data, $connection['site_secret'], true ) ), '+/', '-_' ), '=' ), // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode
		);
	}

	/**
	 * One-time link that logs the current administrator into the dashboard.
	 */
	public static function dashboard_url() {
		$signed = self::signed( 'sso' );

		return $signed ? add_query_arg( array_map( 'rawurlencode', $signed ), self::api_url() . '/woo/app' ) : '';
	}

	/**
	 * Tell MultiVendo the plugin was activated, deactivated or deleted.
	 *
	 * @param string $event    activated | deactivated | uninstalled.
	 * @param bool   $blocking Wait for the answer (uninstall runs once, last).
	 */
	public static function notify( $event, $blocking = false ) {
		$signed = self::signed( $event );

		if ( ! $signed ) {
			return;
		}

		wp_remote_post(
			self::api_url() . '/woo/plugin/event',
			array(
				'timeout'  => $blocking ? 10 : 3,
				'blocking' => $blocking,
				'headers'  => array( 'Content-Type' => 'application/json' ),
				'body'     => wp_json_encode( array_merge( $signed, array( 'event' => $event ) ) ),
			)
		);
	}
}
