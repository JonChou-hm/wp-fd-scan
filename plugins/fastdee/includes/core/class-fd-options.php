<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class FdOptions {

	public static function getOptions( $option = false ) {
		$fd_options = get_option( 'fd_settings' );

		if ( $option ) {
			if ( is_array( $fd_options ) ) {
				return array_key_exists( $option, $fd_options ) ? $fd_options[ $option ] : null;
			}

			return false;
		}

		return $fd_options;
	}

	public static function get_usuario_email() {
		return FdOptions::getOptions( 'fd_usuario_email' );
	}

	public static function bool_has_email() {
		return (bool) FdOptions::getOptions( 'fd_usuario_email' );
	}
}