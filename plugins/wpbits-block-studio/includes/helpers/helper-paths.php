<?php
/**
 * Path Helper Functions
 *
 * Helper functions for managing file and directory paths.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

// Exit if accessed directly.
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Get the uploads directory for the plugin.
 *
 * @return string Uploads directory path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_uploads_dir() {
	$upload_dir = wp_upload_dir();
	$wpbs_dir   = trailingslashit( $upload_dir['basedir'] ) . 'wpbits-block-studio';

	if ( ! file_exists( $wpbs_dir ) ) {
		wp_mkdir_p( $wpbs_dir );
	}

	return $wpbs_dir;
}

/**
 * Get the theme blocks directory.
 *
 * @param string $block_namespace Optional. Block namespace.
 * @return string Theme blocks directory path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_theme_blocks_dir( $block_namespace = '' ) {
	$theme_dir  = \get_stylesheet_directory();
	$blocks_dir = \trailingslashit( $theme_dir ) . 'blocks';

	if ( ! empty( $block_namespace ) ) {
		$blocks_dir = \trailingslashit( $blocks_dir ) . \sanitize_key( $block_namespace );
	}

	return $blocks_dir;
}

/**
 * Get the plugin blocks directory.
 *
 * @param string $plugin_slug Plugin slug.
 * @param string $block_namespace Optional. Block namespace.
 * @return string Plugin blocks directory path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_plugin_blocks_dir( $plugin_slug, $block_namespace = '' ) {
	$plugin_dir = WP_PLUGIN_DIR . '/' . $plugin_slug;
	$blocks_dir = \trailingslashit( $plugin_dir ) . 'blocks';

	if ( ! empty( $block_namespace ) ) {
		$blocks_dir = \trailingslashit( $blocks_dir ) . \sanitize_key( $block_namespace );
	}

	return $blocks_dir;
}

/**
 * Ensure a directory exists.
 *
 * @param string $path Directory path.
 * @return bool True if directory exists or was created successfully.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_ensure_directory( $path ) {
	if ( file_exists( $path ) && is_dir( $path ) ) {
		return true;
	}

	return wp_mkdir_p( $path );
}

/**
 * Sanitize a file path.
 *
 * Securely sanitizes file paths and prevents path traversal attacks.
 *
 * @param string $path Path to sanitize.
 * @return string|false Sanitized path or false if path is invalid.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_sanitize_path( $path ) {
	// Remove null bytes.
	$path = str_replace( chr( 0 ), '', $path );

	// Normalize path separators.
	$path = str_replace( array( '\\', '//' ), '/', $path );

	// Remove all traversal attempts (repeatedly until none remain).
	while ( false !== strpos( $path, '..' ) ) {
		$path = str_replace( '..', '', $path );
	}

	// Normalize slashes.
	$path = preg_replace( '#/+#', '/', $path );

	// If relative path, make absolute.
	if ( 0 !== strpos( $path, '/' ) ) {
		$path = trailingslashit( ABSPATH ) . ltrim( $path, '/' );
	}

	// Validate final path is within ABSPATH.
	$real_path = realpath( $path );
	if ( false === $real_path ) {
		// Path doesn't exist - check parent directory.
		$parent      = dirname( $path );
		$real_parent = realpath( $parent );
		if ( false === $real_parent || 0 !== strpos( $real_parent, realpath( ABSPATH ) ) ) {
			return false;
		}
		return $path;
	}

	// Verify path is within ABSPATH.
	if ( 0 !== strpos( $real_path, realpath( ABSPATH ) ) ) {
		return false;
	}

	return $real_path;
}

/**
 * Get the schemas directory.
 *
 * @return string Schemas directory path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_schemas_dir() {
	$schemas_dir = trailingslashit( wpbs_get_uploads_dir() ) . 'schemas';

	if ( ! file_exists( $schemas_dir ) ) {
		wp_mkdir_p( $schemas_dir );
	}

	return $schemas_dir;
}

/**
 * Get the exports directory.
 *
 * @return string Exports directory path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_exports_dir() {
	$exports_dir = trailingslashit( wpbs_get_uploads_dir() ) . 'exports';

	if ( ! file_exists( $exports_dir ) ) {
		wp_mkdir_p( $exports_dir );
	}

	return $exports_dir;
}

/**
 * Get the temp directory.
 *
 * @return string Temp directory path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_temp_dir() {
	$temp_dir = trailingslashit( wpbs_get_uploads_dir() ) . 'temp';

	if ( ! file_exists( $temp_dir ) ) {
		wp_mkdir_p( $temp_dir );
	}

	return $temp_dir;
}

/**
 * Get plugin directory URL.
 *
 * @return string Plugin directory URL.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_plugin_url() {
	return plugin_dir_url( dirname( __DIR__ ) );
}

/**
 * Get plugin directory path.
 *
 * @return string Plugin directory path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_plugin_path() {
	return plugin_dir_path( dirname( __DIR__ ) );
}

/**
 * Get relative path from absolute path.
 *
 * @param string $absolute_path Absolute path.
 * @param string $base_path Base path to calculate relative to.
 * @return string Relative path.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_relative_path( $absolute_path, $base_path = ABSPATH ) {
	$absolute_path = str_replace( '\\', '/', $absolute_path );
	$base_path     = str_replace( '\\', '/', $base_path );

	return str_replace( trailingslashit( $base_path ), '', $absolute_path );
}

/**
 * Check if a path is within WordPress installation.
 *
 * @param string $path Path to check.
 * @return bool True if path is within WordPress installation.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_is_valid_path( $path ) {
	$real_path = realpath( $path );

	if ( false === $real_path ) {
		return false;
	}

	$abspath = realpath( ABSPATH );

	return 0 === strpos( $real_path, $abspath );
}

/**
 * Get file extension from path.
 *
 * @param string $path File path.
 * @return string File extension.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_file_extension( $path ) {
	return strtolower( pathinfo( $path, PATHINFO_EXTENSION ) );
}

/**
 * Get filename without extension.
 *
 * @param string $path File path.
 * @return string Filename without extension.
 */
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
function wpbs_get_filename_without_extension( $path ) {
	return pathinfo( $path, PATHINFO_FILENAME );
}

/**
 * Get the output directory for generated blocks.
 *
 * Returns the output directory under the WordPress uploads directory.
 *
 * @return string Output directory path (absolute).
 */
if ( ! function_exists( 'wpbs_get_output_directory' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	function wpbs_get_output_directory() {
		$upload_dir = wp_upload_dir();
		if ( ! empty( $upload_dir['error'] ) || empty( $upload_dir['basedir'] ) ) {
			return '';
		}

		$default_output_dir = trailingslashit( $upload_dir['basedir'] . '/wpbits-block-studio/blocks' );

		/**
		 * Filters the generated block output directory.
		 *
		 * Extensions may override this with a custom output directory.
		 *
		 * @param string $default_output_dir Default output directory.
		 */
		return apply_filters( 'wpbs_output_directory', $default_output_dir );
	}
}

/**
 * Get the output directory URL for generated blocks.
 *
 * Returns the URL to the output directory for accessing generated block assets.
 *
 * @return string Output directory URL.
 */
if ( ! function_exists( 'wpbs_get_output_directory_url' ) ) {
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound
	function wpbs_get_output_directory_url() {
		$output_dir = wp_normalize_path( wpbs_get_output_directory() );
		if ( empty( $output_dir ) ) {
			return '';
		}

		// If it's in the uploads directory, use wp_upload_dir.
		$upload_dir = wp_upload_dir();
		if ( empty( $upload_dir['error'] ) ) {
			$upload_basedir = wp_normalize_path( $upload_dir['basedir'] );
			if ( 0 === strpos( $output_dir, $upload_basedir ) ) {
				$relative_path = str_replace( $upload_basedir, '', $output_dir );
				return trailingslashit( $upload_dir['baseurl'] ) . ltrim( $relative_path, '/' );
			}
		}

		/**
		 * Filters the generated block output directory URL.
		 *
		 * Extensions may resolve custom output directories that are inside the
		 * WordPress installation.
		 *
		 * @param string $output_url Default output URL.
		 * @param string $output_dir Absolute output directory.
		 */
		return apply_filters( 'wpbs_output_directory_url', '', $output_dir );
	}
}
