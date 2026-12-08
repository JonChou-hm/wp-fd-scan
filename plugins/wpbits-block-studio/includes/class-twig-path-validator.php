<?php
/**
 * Twig Path Validator
 *
 * Validates file paths for Twig template inclusion to prevent path traversal attacks.
 * Manages allowed directory whitelist and provides path security checks.
 *
 * @package WPBitsBlockStudio
 * @since 1.0.0
 */

namespace WPBitsBlockStudio;

use WPBitsBlockStudio\Traits\Singleton;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Twig_Path_Validator
 *
 * Validates and secures file paths for Twig template inclusion.
 */
class Twig_Path_Validator {
	use Singleton;

	/**
	 * Cache for validated paths during request
	 *
	 * @var array
	 */
	private $validated_paths = array();

	/**
	 * Validate include path against security rules
	 *
	 * @param string $path File path to validate.
	 * @return array Validation result with valid status and error message.
	 */
	public function validate_include_path( $path ) {
		// Check cache first.
		$cache_key = md5( $path );

		if ( isset( $this->validated_paths[ $cache_key ] ) ) {
			return $this->validated_paths[ $cache_key ];
		}

		// Perform validation.
		$result = $this->perform_validation( $path );

		// Cache result.
		$this->validated_paths[ $cache_key ] = $result;

		return $result;
	}

	/**
	 * Perform comprehensive path validation
	 *
	 * @param string $path File path to validate.
	 * @return array Validation result.
	 */
	private function perform_validation( $path ) {
		// Check for empty path.
		if ( empty( $path ) ) {
			return array(
				'valid' => false,
				'error' => __( 'Path cannot be empty.', 'wpbits-block-studio' ),
			);
		}

		// Check for path traversal attempts.
		if ( $this->is_path_traversal( $path ) ) {
			return array(
				'valid' => false,
				'error' => __( 'Path traversal detected. Relative paths with ".." are not allowed.', 'wpbits-block-studio' ),
			);
		}

		// Normalize the path.
		$normalized_path = $this->normalize_path( $path );

		// Check if path is within allowed directories.
		if ( ! $this->is_path_allowed( $normalized_path ) ) {
			return array(
				'valid' => false,
				'error' => __( 'Path is not within allowed directories.', 'wpbits-block-studio' ),
			);
		}

		// Check if file exists (optional, but recommended).
		if ( ! file_exists( $normalized_path ) ) {
			return array(
				'valid' => false,
				'error' => __( 'File does not exist.', 'wpbits-block-studio' ),
			);
		}

		// All checks passed.
		return array(
			'valid' => true,
			'error' => '',
		);
	}

	/**
	 * Check if path contains traversal attempts
	 *
	 * Detects:
	 * - Relative paths with ../
	 * - Absolute paths (Unix: /, Windows: C:\)
	 * - URL schemes (http://, file://, etc.)
	 *
	 * @param string $path File path.
	 * @return bool True if path traversal detected.
	 */
	public function is_path_traversal( $path ) {
		// Check for relative path traversal.
		if ( strpos( $path, '..' ) !== false ) {
			return true;
		}

		// Check for absolute Unix paths.
		if ( strpos( $path, '/' ) === 0 ) {
			return true;
		}

		// Check for absolute Windows paths (C:\, D:\, etc.).
		if ( preg_match( '/^[a-zA-Z]:[\\\\\/]/', $path ) ) {
			return true;
		}

		// Check for URL schemes.
		if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9+.-]*:\/\//', $path ) ) {
			return true;
		}

		// Check for protocol wrappers (php://, file://, data://, etc.).
		if ( preg_match( '/^[a-zA-Z][a-zA-Z0-9+.-]*:/', $path ) ) {
			return true;
		}

		// Check for null bytes (path truncation attack).
		if ( strpos( $path, "\0" ) !== false ) {
			return true;
		}

		return false;
	}

	/**
	 * Get allowed directories for file inclusion
	 *
	 * @return array Array of allowed directory paths.
	 */
	public function get_allowed_directories() {
		$security_manager = Twig_Security_Manager::instance();
		$policy           = $security_manager->get_security_policy();

		// Get allowed directories from policy.
		$allowed_dirs = isset( $policy['allowed_directories'] ) && \is_array( $policy['allowed_directories'] )
			? $policy['allowed_directories']
			: array();

		// Ensure default template directory is always included if file inclusion is enabled.
		if ( isset( $policy['file_inclusion_enabled'] ) && $policy['file_inclusion_enabled'] ) {
			$default_dir = WPBS_PLUGIN_DIR . 'templates/twig-includes/';
			if ( ! in_array( $default_dir, $allowed_dirs, true ) ) {
				$allowed_dirs[] = $default_dir;
			}
		}

		/**
		 * Filter allowed directories for Twig file inclusion.
		 *
		 * This filter allows developers to add additional directories where
		 * Twig templates can include files from. Only applies when file
		 * inclusion is enabled in the security policy.
		 *
		 * WARNING: Only add directories that contain trusted template files.
		 * Allowing user-writable directories can introduce security vulnerabilities.
		 *
		 * @since 1.0.0
		 *
		 * @param array $allowed_dirs Array of absolute directory paths.
		 *
		 * @example
		 * ```php
		 * add_filter( 'wpbs_twig_allowed_directories', function( $dirs ) {
		 *     // Add theme's twig-includes directory
		 *     $dirs[] = get_stylesheet_directory() . '/twig-includes/';
		 *     return $dirs;
		 * } );
		 * ```
		 */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
		return \apply_filters( 'wpbs_twig_allowed_directories', $allowed_dirs );
	}

	/**
	 * Add allowed directory
	 *
	 * @param string $directory Directory path to add.
	 * @return bool Success status.
	 */
	public function add_allowed_directory( $directory ) {
		// Validate directory exists.
		if ( ! is_dir( $directory ) ) {
			return false;
		}

		// Normalize the directory path.
		$normalized_dir = $this->normalize_path( $directory );

		// Get current allowed directories.
		$security_manager = Twig_Security_Manager::instance();
		$policy           = $security_manager->get_security_policy();

		$allowed_dirs = isset( $policy['allowed_directories'] ) && \is_array( $policy['allowed_directories'] )
			? $policy['allowed_directories']
			: array();

		// Check if already added.
		if ( in_array( $normalized_dir, $allowed_dirs, true ) ) {
			return true;
		}

		// Add to allowed directories.
		$allowed_dirs[] = $normalized_dir;

		// Update policy.
		$result = $security_manager->update_whitelist(
			array(
				'allowed_directories' => $allowed_dirs,
			)
		);

		// Clear validation cache.
		$this->clear_cache();

		return $result['success'];
	}

	/**
	 * Normalize path for consistent comparison
	 *
	 * @param string $path File path.
	 * @return string Normalized path.
	 */
	public function normalize_path( $path ) {
		// Convert backslashes to forward slashes.
		$path = str_replace( '\\', '/', $path );

		// Remove duplicate slashes.
		$path = preg_replace( '#/+#', '/', $path );

		// Resolve realpath if file exists.
		$realpath = realpath( $path );
		if ( $realpath !== false ) {
			$path = $realpath;
		}

		// Convert backslashes to forward slashes again (for Windows).
		$path = str_replace( '\\', '/', $path );

		// Ensure trailing slash for directories.
		if ( is_dir( $path ) && substr( $path, -1 ) !== '/' ) {
			$path .= '/';
		}

		return $path;
	}

	/**
	 * Check if path is within allowed directories
	 *
	 * @param string $path File path.
	 * @return bool True if path is allowed.
	 */
	public function is_path_allowed( $path ) {
		$allowed_dirs = $this->get_allowed_directories();

		// If no allowed directories, deny all.
		if ( empty( $allowed_dirs ) ) {
			return false;
		}

		// Normalize the path.
		$normalized_path = $this->normalize_path( $path );

		// Check if path starts with any allowed directory.
		foreach ( $allowed_dirs as $allowed_dir ) {
			$normalized_dir = $this->normalize_path( $allowed_dir );

			// Check if path is within this directory.
			if ( strpos( $normalized_path, $normalized_dir ) === 0 ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Clear validation cache
	 *
	 * @return void
	 */
	public function clear_cache() {
		$this->validated_paths = array();
	}
}
