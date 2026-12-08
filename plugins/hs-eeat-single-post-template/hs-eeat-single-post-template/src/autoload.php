<?php
/**
 * Class autoloader.
 *
 * Maps a class name to a file in src/, one class per file:
 *   HelloSatya\EEATPostTemplate\Plugin          → src/Plugin.php
 *   HelloSatya\EEATPostTemplate\Admin\Settings  → src/Admin/Settings.php
 *
 * @package HelloSatya\EEATPostTemplate
 */

defined( 'ABSPATH' ) || exit;

spl_autoload_register(
	static function ( $class_name ) {
		$prefix = 'HelloSatya\\EEATPostTemplate\\';

		if ( 0 !== strpos( $class_name, $prefix ) ) {
			return;
		}

		$relative = str_replace( '\\', '/', substr( $class_name, strlen( $prefix ) ) );
		$file     = __DIR__ . '/' . $relative . '.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}
);
