<?php
/**
 * Plugin Name: 2o2code Spamless Forms
 * Description: Local, no-API, no-CAPTCHA anti-spam protection for WordPress forms.
 * Version: 1.0.0
 * Requires PHP: 7.4
 * Author: 2o2code
 * Author URI: https://2o2code.com/
 * Text Domain: 2o2code-spamless-forms
 * Domain Path: /languages
 * License: GPL-2.0-or-later
 *
 * @package ZeroSpamForms
 */

defined( 'ABSPATH' ) || exit;

use TwoOTwoCode\ZeroSpamForms\Core\Activator;
use TwoOTwoCode\ZeroSpamForms\Core\Deactivator;
use TwoOTwoCode\ZeroSpamForms\Plugin;

define( 'TWOOTWOCODE_ZSF_VERSION', '1.0.0' );
define( 'TWOOTWOCODE_ZSF_FILE', __FILE__ );
define( 'TWOOTWOCODE_ZSF_PATH', plugin_dir_path( __FILE__ ) );
define( 'TWOOTWOCODE_ZSF_URL', plugin_dir_url( __FILE__ ) );
define( 'TWOOTWOCODE_ZSF_BASENAME', plugin_basename( __FILE__ ) );

if ( ! defined( 'TWOOTWOCODE_ZSF_BUILD_PROFILE' ) ) {
	define( 'TWOOTWOCODE_ZSF_BUILD_PROFILE', 'free' );
}

$twootwocode_zsf_autoload = TWOOTWOCODE_ZSF_PATH . 'vendor/autoload.php';

if ( file_exists( $twootwocode_zsf_autoload ) ) {
	require_once $twootwocode_zsf_autoload;
} elseif ( ! function_exists( 'twootwocode_zsf_autoload' ) ) {
	/**
	 * Minimal package autoloader used when Composer vendor files are absent.
	 *
	 * @param string $class_name Class name.
	 */
	function twootwocode_zsf_autoload( string $class_name ): void {
		$prefix = 'TwoOTwoCode\\ZeroSpamForms\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative_class = substr( $class_name, strlen( $prefix ) );
		$file           = TWOOTWOCODE_ZSF_PATH . 'src/' . str_replace( '\\', '/', $relative_class ) . '.php';

		if ( file_exists( $file ) ) {
			require_once $file;
		}
	}

	spl_autoload_register( 'twootwocode_zsf_autoload' );
}

register_activation_hook(
	__FILE__,
	static function (): void {
		if ( class_exists( Activator::class ) ) {
			Activator::activate();
		}
	}
);

register_deactivation_hook(
	__FILE__,
	static function (): void {
		if ( class_exists( Deactivator::class ) ) {
			Deactivator::deactivate();
		}
	}
);

add_action(
	'plugins_loaded',
	static function (): void {
		if ( class_exists( Plugin::class ) ) {
			( new Plugin() )->boot();
		}
	}
);
