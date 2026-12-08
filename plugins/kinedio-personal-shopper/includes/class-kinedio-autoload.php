<?php
/**
 * Autoloader for plugin classes.
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Autoload
 */
class Kinedio_Autoload {

	/**
	 * Register autoloader.
	 *
	 * @return void
	 */
	public static function register() {
		spl_autoload_register( array( __CLASS__, 'load' ) );
	}

	/**
	 * Load class file.
	 *
	 * @param string $class_name Class name.
	 * @return void
	 */
	public static function load( $class_name ) {
		if ( 0 !== strpos( $class_name, 'Kinedio_' ) ) {
			return;
		}

		$tail = substr( $class_name, 8 ); // After "Kinedio_".

		if ( 0 === strpos( $tail, 'I18n_' ) ) {
			$sub  = substr( $tail, 5 ); // After "I18n_".
			$slug = self::camel_to_kebab( $sub );
			$path = KINEDIO_PLUGIN_DIR . 'includes/i18n/class-kinedio-i18n-' . $slug . '.php';
			if ( is_readable( $path ) ) {
				require_once $path;
			}
			return;
		}

		if ( 0 === strpos( $tail, 'Turn_' ) ) {
			$slug         = self::camel_to_kebab( $tail );
			$default_path = KINEDIO_PLUGIN_DIR . 'includes/class-kinedio-' . $slug . '.php';
			if ( is_readable( $default_path ) ) {
				require_once $default_path;
				return;
			}
			$path = KINEDIO_PLUGIN_DIR . 'includes/class-kinedio-turn-progress.php';
			if ( is_readable( $path ) ) {
				require_once $path;
			}
			return;
		}

		if ( 0 === strpos( $tail, 'Tool_' ) ) {
			$sub  = substr( $tail, 5 ); // After "Tool_".
			$slug = self::camel_to_kebab( $sub );
			$path = KINEDIO_PLUGIN_DIR . 'includes/tools/class-kinedio-tool-' . $slug . '.php';
			if ( is_readable( $path ) ) {
				require_once $path;
			}
			return;
		}

		$slug = self::camel_to_kebab( $tail );
		$path = KINEDIO_PLUGIN_DIR . 'includes/class-kinedio-' . $slug . '.php';
		if ( is_readable( $path ) ) {
			require_once $path;
		}
	}

	/**
	 * CamelCase segments to kebab-case (Search_Catalog → search-catalog).
	 *
	 * @param string $name Class tail.
	 * @return string
	 */
	private static function camel_to_kebab( $name ) {
		$parts = explode( '_', $name );
		$parts = array_map( 'strtolower', $parts );
		return implode( '-', $parts );
	}
}
