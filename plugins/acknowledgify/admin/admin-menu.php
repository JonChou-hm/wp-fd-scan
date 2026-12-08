<?php
/**
 * Admin menu registration.
 *
 * @package Acknowledgify
 */

namespace Acknowledgify\Admin;

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Registers the settings page under Settings.
 */
class Menu {

	/**
	 * Add the options page.
	 *
	 * @return void
	 */
	public static function register_admin_menu() {
		add_options_page(
			__( 'Acknowledgify Settings', 'acknowledgify' ),
			__( 'Acknowledgify', 'acknowledgify' ),
			'manage_options',
			'acknowledgify',
			array( Settings::class, 'render_settings_page' )
		);
	}
}

add_action( 'admin_menu', array( Menu::class, 'register_admin_menu' ) );
