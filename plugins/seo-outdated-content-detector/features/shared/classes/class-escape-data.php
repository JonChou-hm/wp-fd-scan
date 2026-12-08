<?php
namespace SEO_OCD\escape;

	defined( 'ABSPATH' ) || exit;

class Escape_Data {

	public static function e_esc_html( $data ) {
		echo \esc_html( $data );
	}

	public static function e_esc_js( $data ) {
		echo \esc_js( $data );
	}

	public static function esc_html( $data ) {
		return \esc_html( $data );
	}

	public static function esc_js( $data ) {
		return \esc_js( $data );
	}

}
