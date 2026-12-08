<?php
/**
 * Fired during plugin activation.
 *
 * This class defines all code necessary to run during the plugin's activation.
 *
 * @since      2.0.0
 * @package    Arik_Admin_Screen_Customizer
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The activator class.
 */
class ArikASC_Activator {

	/**
	 * The main activation method.
	 *
	 * Sets up the default options on a first install and stores the plugin
	 * version so the upgrade routine can run later. Existing settings are
	 * never overwritten.
	 *
	 * @since 2.0.0
	 */
	public static function activate() {
		$option_name = defined( 'ARIKASC_OPTION_NAME' ) ? ARIKASC_OPTION_NAME : 'arikasc_options';
		$existing    = get_option( $option_name, false );

		$default_options = [
			'login_bg_color'           => '#F0F0F1',
			'login_form_bg_color'      => '#ffffff',
			'login_form_border_color'  => '#c3c4c7',
			'login_form_border_width'  => 1,
			'login_form_border_radius' => 4,
		];

		if ( false === $existing || ! is_array( $existing ) ) {
			add_option( $option_name, $default_options );
		} else {
			// Fill in any default that has never been saved, keep everything else.
			$merged = array_merge( $default_options, $existing );
			if ( $merged !== $existing ) {
				update_option( $option_name, $merged );
			}
		}

		update_option( 'arikasc_version', defined( 'ARIKASC_VERSION' ) ? ARIKASC_VERSION : '2.0.2' );
	}
}
