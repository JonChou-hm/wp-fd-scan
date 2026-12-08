<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Neuroon_Conversion_Session_Channel {

	const SESSION_KEY = 'neuroon_clicks';

	public static function snapshot_from_cookie() {
		if ( ! apply_filters( 'neuroon_conversion_session_channel', true ) ) {
			return;
		}

		if ( is_admin() && ! wp_doing_ajax() ) {
			return;
		}

		if ( ! self::session_available() ) {
			return;
		}

		if ( ! isset( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) ) {
			return;
		}

		$raw    = sanitize_text_field( wp_unslash( $_COOKIE[ Neuroon_Conversion_Tracking::COOKIE_NAME ] ) );
		$result = Neuroon_Click_Attribution_Codec::decode_result( $raw );

		if ( null !== $result['error'] || empty( $result['clicks'] ) ) {
			Neuroon_Conversion_Logger::debug( 'Session snapshot skipped', array( 'error' => $result['error'] ) );
			return;
		}

		WC()->session->set( self::SESSION_KEY, Neuroon_Click_Attribution_Codec::encode( $result['clicks'] ) );
		Neuroon_Conversion_Metrics::increment( 'session_snapshot_written' );
		Neuroon_Conversion_Logger::debug( 'Session snapshot written', array( 'entries' => count( $result['clicks'] ) ) );
	}

	public static function read() {
		if ( ! apply_filters( 'neuroon_conversion_session_channel', true ) ) {
			return array();
		}

		if ( ! self::session_available() ) {
			return array();
		}

		$raw = WC()->session->get( self::SESSION_KEY );
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}

		return Neuroon_Click_Attribution_Codec::decode( $raw );
	}

	public static function remove_attributed( $product_ids ) {
		if ( empty( $product_ids ) || ! self::session_available() ) {
			return;
		}

		$clicks = self::read();
		if ( empty( $clicks ) ) {
			return;
		}

		foreach ( (array) $product_ids as $product_id ) {
			unset( $clicks[ (string) $product_id ] );
		}

		WC()->session->set( self::SESSION_KEY, empty( $clicks ) ? null : Neuroon_Click_Attribution_Codec::encode( $clicks ) );
	}

	private static function session_available() {
		return function_exists( 'WC' ) && null !== WC() && isset( WC()->session ) && null !== WC()->session;
	}
}
