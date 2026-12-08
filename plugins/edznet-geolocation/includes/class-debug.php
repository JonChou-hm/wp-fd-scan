<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EDZNET_Geo_Debug {

	const ENABLED_OPTION = 'edznet_geo_debug_enabled';
	const LOG_OPTION     = 'edznet_geo_debug_log';
	const MAX_ENTRIES    = 300;

	public static function is_enabled() {
		return (bool) get_option( self::ENABLED_OPTION, 0 );
	}

	public static function log( $message ) {
		if ( ! self::is_enabled() ) {
			return;
		}

		$entries   = get_option( self::LOG_OPTION, array() );
		$entries[] = '[' . current_time( 'mysql' ) . '] ' . $message;

		if ( count( $entries ) > self::MAX_ENTRIES ) {
			$entries = array_slice( $entries, -1 * self::MAX_ENTRIES );
		}

		update_option( self::LOG_OPTION, $entries, false );
	}

	public static function get_entries() {
		return get_option( self::LOG_OPTION, array() );
	}

	public static function clear() {
		delete_option( self::LOG_OPTION );
	}
}
