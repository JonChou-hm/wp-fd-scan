<?php

class EZond_Data_Studio_System_Requirements {

	const TRANSIENT_NAME = 'ezond-data-studio-failed-requirementes';

	public static function check() {

		global $wp_version;

		if ( false === version_compare( PHP_VERSION, '5.4', '>=' ) ) {
			set_transient( self::TRANSIENT_NAME, 'Your PHP version too old. Upgrade to PHP 5.4 or latter' );

			return false;
		}

		if ( ( false === isset( $wp_version ) ) || ( false === version_compare( $wp_version, '3.6', '>=' ) ) ) {
			set_transient( self::TRANSIENT_NAME, 'You Wordpress version too old. Upgrade to Wordpress 3.6 or latter' );

			return false;
		}

		return true;
	}

	public static function display_error() {

		$message = get_transient( self::TRANSIENT_NAME );

		if ( is_string( $message ) && ( 0 < strlen( $message ) ) ) {
			printf( '<div class="notice notice-error is-dismissible"><p>%s</p></div>', $message );
		}
	}
}