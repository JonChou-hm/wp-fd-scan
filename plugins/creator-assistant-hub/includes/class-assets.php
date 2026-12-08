<?php
/**
 * Assets.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub;

use RuntimeException;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Base class for registering and enqueueing plugin scripts and styles.
 */
abstract class Assets {

	/**
	 * Retrieves metadata for a given asset file, determining whether to use the source or distribution version
	 * based on the SCRIPT_DEBUG constant. The method validates the existence of the required file and returns
	 * details such as the URL, real path, resolved path, and version of the file.
	 *
	 * @param string $file The full path to the plugin file used as a reference point to determine the plugin root directory.
	 * @param string $type The type of asset (e.g., 'css', 'js') to locate within the appropriate asset directories.
	 * @param string $path The relative file path within the `src` or `dist` asset directories.
	 *
	 * @return array An array containing the following keys:
	 *               - 'url' (string): The URL where the asset can be accessed.
	 *               - 'real_path' (string): The full real file path of the selected asset.
	 *               - 'path' (string): The relative path of the selected asset.
	 *               - 'version' (int): The file modification timestamp used for cache busting.
	 *
	 * @throws RuntimeException If the required asset file does not exist in either the `src` or `dist` directory.
	 */
	private static function get_asset_data( string $file, string $type, string $path ): array {
		$plugin_root = trailingslashit( plugin_dir_path( $file ) );

		$path      = ltrim( $path, '/' );
		$src_path  = 'assets/src/' . $type . '/' . $path;
		$dist_path = 'assets/dist/' . $type . '/' . $path;

		$src_filename  = wp_normalize_path( $plugin_root . $src_path );
		$dist_filename = wp_normalize_path( $plugin_root . $dist_path );

		$use_src = defined( 'SCRIPT_DEBUG' ) && SCRIPT_DEBUG;

		// Sass-authored stylesheets have no raw browser-usable equivalent in `src` (the `.scss` file
		// there isn't valid CSS), so dev mode falls back to the compiled `dist` file for them.
		if ( $use_src && 'css' === $type && ! file_exists( $src_filename ) && file_exists( str_replace( '.css', '.scss', $src_filename ) ) ) {
			$use_src = false;
		}

		if ( $use_src ) {
			if ( ! file_exists( $src_filename ) ) {
				throw new RuntimeException( 'Src file not found: ' . esc_html( $src_filename ) );
			}

			$chosen_filename = $src_filename;
			$chosen_path     = $src_path;
		} else {
			if ( ! file_exists( $dist_filename ) ) {
				throw new RuntimeException( 'Dist file not found: ' . esc_html( $dist_filename ) );
			}

			$chosen_filename = $dist_filename;
			$chosen_path     = $dist_path;
		}

		return array(
			'url'       => plugins_url( $chosen_path, $plugin_root . '.' ),
			'real_path' => $chosen_filename,
			'path'      => $chosen_path,
			'version'   => filemtime( $chosen_filename ),
		);
	}

	/**
	 * Registers a JavaScript script with WordPress.
	 *
	 * This function registers a script with a specific handle, file URL, dependencies, and additional arguments.
	 * It retrieves the asset data for the specified script file, merges the provided arguments with default settings,
	 * and invokes the WordPress `wp_register_script` function. Additionally, it adds the physical file path as
	 * custom data for the registered script handle.
	 *
	 * @param string $file The name of the script file to register.
	 * @param string $handle The unique script handle used for referencing in enqueueing or dependencies.
	 * @param string $raw_path The raw filesystem path to the asset root directory.
	 * @param array  $deps Optional. An array of script handles that this script depends on. Default is an empty array.
	 * @param array  $args Optional. An array of additional arguments for script registration, such as 'in_footer' and 'strategy'. Default includes 'in_footer' set to false and 'strategy' set to 'async'.
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function register_script( string $file, string $handle, string $raw_path, array $deps = array(), array $args = array() ): bool {
		$asset_data = self::get_asset_data( $file, 'js', $raw_path );

		$args = array_merge(
			array(
				'in_footer' => false,
				'strategy'  => 'async',
			),
			$args
		);

		$bool       = wp_register_script( $handle, $asset_data['url'], $deps, $asset_data['version'], $args );
		$wp_scripts = wp_scripts();
		$wp_scripts->add_data( $handle, 'path', $asset_data['real_path'] );

		return $bool;
	}

	/**
	 * Registers a CSS style in WordPress with specified dependencies and versioning.
	 *
	 * Uses asset metadata to register a style, and adds additional data such as the file path for enhanced usage.
	 *
	 * @param string $file The name of the file to extract asset data from.
	 * @param string $handle The handle by which the style will be registered in WordPress.
	 * @param string $raw_path The base path to where the asset file is located.
	 * @param array  $deps An array of handles of styles this style depends on. Defaults to an empty array.
	 *
	 * @return bool True on success, false on failure.
	 */
	public static function register_style( string $file, string $handle, string $raw_path, array $deps = array() ): bool {
		$asset_data = self::get_asset_data( $file, 'css', $raw_path );

		$bool = wp_register_style( $handle, $asset_data['url'], $deps, $asset_data['version'] );

		$wp_styles = wp_styles();
		$wp_styles->add_data( $handle, 'path', $asset_data['real_path'] );

		return $bool;
	}

	/**
	 * Enqueues a list of scripts and styles by their handles for use in WordPress.
	 *
	 * @param array $handles An array of handles representing the scripts and styles to enqueue.
	 *
	 * @return void
	 */
	protected static function enqueue( array $handles ): void {
		foreach ( $handles as $handle ) {
			wp_enqueue_script( $handle );
			wp_enqueue_style( $handle );
		}
	}
}
