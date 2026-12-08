<?php
/**
 * Feature: remove the login language dropdown.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Login;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Removes the language dropdown from the login screen.
 *
 * The site's available languages are not affected.
 *
 * @since 0.5.0
 */
final class DisableLoginLanguageSwitch implements FeatureInterface {

	/**
	 * Filters login_display_language_dropdown to false.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'login_display_language_dropdown', '__return_false' );
	}
}
