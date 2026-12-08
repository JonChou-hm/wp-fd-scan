<?php
/**
 * The plugin's protected folder inside wp-content/uploads.
 *
 * @package Hosturia\Builder
 */

declare(strict_types=1);

namespace Hosturia\Builder\Core;

defined( 'ABSPATH' ) || exit;

/**
 * Creates and protects uploads/hosturia-builder/{css,logs}.
 *
 * The folder never holds PHP files: listing is blocked with an empty index.html,
 * and .htaccess blocks script execution (css) or all access (logs).
 */
final class UploadsDirectory {

	public const CSS     = 'css';
	public const WIDGETS = 'widgets';

	private const HTACCESS = array(
		self::CSS     => "<FilesMatch \"\\.(?i:php|phtml|phar|pl|py|cgi|sh)$\">\nRequire all denied\n</FilesMatch>\nOptions -Indexes\n",
		// File widgets (widget.json + template.html) are read by PHP only.
		self::WIDGETS => "Require all denied\nOptions -Indexes\n",
	);

	/**
	 * Absolute base path, for example /var/www/wp-content/uploads/hosturia-builder.
	 */
	public function base_path(): string {
		$uploads = wp_upload_dir( null, false );

		return trailingslashit( $uploads['basedir'] ) . Config::get( 'uploads_dir' );
	}

	/**
	 * Public base URL of the folder.
	 */
	public function base_url(): string {
		$uploads = wp_upload_dir( null, false );

		return set_url_scheme( trailingslashit( $uploads['baseurl'] ) . Config::get( 'uploads_dir' ) );
	}

	/**
	 * Absolute path of a sub folder.
	 *
	 * @param string $sub One of the class constants.
	 */
	public function path( string $sub ): string {
		return $this->base_path() . '/' . $sub;
	}

	/**
	 * Public URL of a sub folder.
	 *
	 * @param string $sub One of the class constants.
	 */
	public function url( string $sub ): string {
		return $this->base_url() . '/' . $sub;
	}

	/**
	 * Create a sub folder with its protection files. Safe to call many times.
	 *
	 * @param string $sub One of the class constants.
	 * @return bool True when the folder exists and is writable.
	 */
	public function ensure( string $sub ): bool {
		$dir = $this->path( $sub );

		if ( ! wp_mkdir_p( $dir ) ) {
			return false;
		}

		$filesystem = $this->filesystem();
		if ( null === $filesystem ) {
			return false;
		}

		// An empty index in the plugin folder and in each sub folder: no file listing on hosts that allow it.
		foreach ( array( $this->base_path(), $dir ) as $folder ) {
			if ( ! $filesystem->exists( $folder . '/index.html' ) ) {
				$filesystem->put_contents( $folder . '/index.html', '', FS_CHMOD_FILE );
			}
		}

		if ( isset( self::HTACCESS[ $sub ] ) && ! $filesystem->exists( $dir . '/.htaccess' ) ) {
			$filesystem->put_contents( $dir . '/.htaccess', self::HTACCESS[ $sub ], FS_CHMOD_FILE );
		}

		return $filesystem->is_writable( $dir );
	}

	/**
	 * Remove the whole plugin folder (used on uninstall).
	 */
	public function remove_all(): void {
		$filesystem = $this->filesystem();

		// Hosts that need FTP credentials for plugins still let PHP delete what PHP wrote in uploads.
		if ( null === $filesystem ) {
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-base.php';
			require_once ABSPATH . 'wp-admin/includes/class-wp-filesystem-direct.php';
			$filesystem = new \WP_Filesystem_Direct( null );
		}

		if ( $filesystem->exists( $this->base_path() ) ) {
			$filesystem->delete( $this->base_path(), true );
		}
	}

	/**
	 * Direct filesystem access, or null when the host needs FTP credentials.
	 *
	 * @return \WP_Filesystem_Base|null
	 */
	public function filesystem(): ?\WP_Filesystem_Base {
		global $wp_filesystem;

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		if ( 'direct' !== get_filesystem_method() ) {
			return null;
		}

		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base ) {
			WP_Filesystem();
		}

		return $wp_filesystem instanceof \WP_Filesystem_Base ? $wp_filesystem : null;
	}
}
