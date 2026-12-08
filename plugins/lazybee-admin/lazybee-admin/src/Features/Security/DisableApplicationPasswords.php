<?php
/**
 * Feature: disable application passwords.
 *
 * @package Lazybee\Admin
 */

namespace Lazybee\Admin\Features\Security;

use Lazybee\Admin\Features\FeatureInterface;

if ( ! defined( 'ABSPATH' ) ) {
	die();
}

/**
 * Disables WordPress application passwords.
 *
 * @since 0.5.0
 */
final class DisableApplicationPasswords implements FeatureInterface {

	/**
	 * Filters wp_is_application_passwords_available to false.
	 *
	 * @since 0.5.0
	 */
	public function register() {
		add_filter( 'wp_is_application_passwords_available', '__return_false' );
	}
}
