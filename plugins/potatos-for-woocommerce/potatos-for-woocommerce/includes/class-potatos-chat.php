<?php
/**
 * The website chat bubble: one script tag in the footer of every front-end page.
 *
 * @package PotatOS_For_WooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Potatos_Chat {

	/** Register the footer hook. */
	public static function init() {
		add_action( 'wp_footer', array( __CLASS__, 'print_script' ), 100 );
	}

	/** Print the script tag when the chat is on and has a key. */
	public static function print_script() {
		if ( is_admin() || is_feed() || ! Potatos_Settings::chat_enabled() ) {
			return;
		}
		$key = Potatos_Settings::chat_key();
		if ( '' === $key ) {
			return;
		}
		$attributes = array(
			'src'      => Potatos_Settings::chat_script_url(),
			'data-key' => $key,
			'async'    => true,
		);
		if ( 0 === strpos( determine_locale(), 'bn' ) ) {
			$attributes['data-lang'] = 'bn';
		}
		wp_print_script_tag( $attributes );
	}
}
