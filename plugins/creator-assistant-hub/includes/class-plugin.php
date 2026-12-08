<?php
/**
 * Plugin.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Plugin class.
 */
class Plugin {

	/**
	 * Initializes the plugin by registering activation and deactivation hooks.
	 *
	 * This method sets up the plugin by determining the plugin's name and file path,
	 * and then registers the provided callbacks for the activation and deactivation events.
	 *
	 * @param string $file The main file of the plugin, typically passed as __FILE__.
	 * @param array  $args An optional array of arguments providing callbacks:
	 *                     - 'install_plugin': (callable) A callback function to be executed on plugin activation.
	 *                     - 'uninstall_plugin': (callable) A callback function to be executed on plugin deactivation.
	 *
	 * @return void
	 */
	public static function init( string $file, array $args = array() ): void {
		$plugin_name = basename( dirname( $file ) );

		$plugin_file_path = plugin_dir_path( $file ) . $plugin_name . '.php';

		if ( isset( $args['install_plugin'] ) && is_callable( $args['install_plugin'] ) ) {
			register_activation_hook(
				$plugin_file_path,
				$args['install_plugin']
			);
		}

		if ( isset( $args['uninstall_plugin'] ) && is_callable( $args['uninstall_plugin'] ) ) {
			register_deactivation_hook(
				$plugin_file_path,
				$args['uninstall_plugin']
			);
		}
	}

	/**
	 * Logs a message to the error log if WP_DEBUG is enabled.
	 *
	 * This method checks if the WP_DEBUG constant is defined and set to true. If so, it logs the provided text
	 * message using the error_log function.
	 *
	 * @param string $text The message to log to the error log.
	 *
	 * @return void
	 */
	public static function log( string $text ): void {
		if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
			error_log( $text ); // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- intentional debug-only logging, guarded by WP_DEBUG.
		}
	}

	/**
	 * Registers an autoloader function for dynamically loading classes based on a specified namespace and base directory.
	 *
	 * @param string $plugin_namespace The namespace prefix for the classes to be autoloaded.
	 * @param string $plugin_file The file path used to determine the base directory for autoloading.
	 *
	 * @return void
	 */
	public static function autoload_register( string $plugin_namespace, string $plugin_file ) {
		$base_dir = plugin_dir_path( $plugin_file ) . 'includes/';

		$plugin_namespace = rtrim( $plugin_namespace, '\\' ) . '\\';

		spl_autoload_register(
			function ( $class_namespace ) use ( $plugin_namespace, $base_dir ) {
				if ( strpos( $class_namespace, $plugin_namespace ) !== 0 ) {
					return;
				}

				$relative_namespace = substr( $class_namespace, strlen( $plugin_namespace ) );
				$path               = str_replace( '\\', '/', $relative_namespace );
				$path               = strtolower( str_replace( '_', '-', $path ) );
				$parts              = explode( '/', $path );
				$filename           = array_pop( $parts );
				$file_path          = $base_dir . implode( '/', $parts ) . '/class-' . $filename . '.php';

				if ( file_exists( $file_path ) ) {
					require_once $file_path; // phpcs:ignore WordPressVIPMinimum.Files.IncludingFile.UsingVariable -- PSR-4 autoloader: path is derived deterministically from the class namespace and validated by file_exists().
				}
			}
		);
	}

	/**
	 * Runs a callback on the `init` hook, or immediately if `init` has already fired.
	 *
	 * Centralises the "defer until the theme is set up" guard used by registration
	 * logic that depends on wp_is_block_theme() but runs as early as plugins_loaded.
	 * Both the Hub and its add-ons rely on this single implementation instead of
	 * duplicating the did_action() check at every call site.
	 *
	 * @param callable $callback Callback to run at init (or immediately when init already fired).
	 *
	 * @return void
	 */
	public static function run_at_init( callable $callback ): void {
		if ( did_action( 'init' ) ) {
			$callback();

			return;
		}

		add_action( 'init', $callback );
	}
}
