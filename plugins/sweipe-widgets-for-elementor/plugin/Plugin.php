<?php
/**
 * The part of the companion plugin's Plugin class the shared code calls.
 *
 * The shared form code hardens its upload directory before writing to it, and in the
 * companion that helper lives on the main Plugin class. This build has no such class —
 * no license screen, no updater, no admin pages — so the one method the shared code
 * calls is provided here, under the same name and namespace.
 *
 * @package SweipeWidgets
 */

namespace MobiusStudio\SweipeWidgets;

/**
 * Companion-class shims.
 */
final class Plugin {

	/**
	 * Drop deny-by-default .htaccess + index.php into a directory under wp-content/uploads to
	 * prevent direct URL execution of anything stored there. Idempotent and cheap (skips writes
	 * if files already exist).
	 *
	 * @param string $dir Absolute path with trailing slash.
	 * @return void
	 */
	public static function harden_uploads_directory( string $dir ): void {
		// Best effort: a folder that is missing or read-only is left as it is, and the caller
		// finds out when it tries to write its own file there.
		if ( ! is_dir( $dir ) || ! wp_is_writable( $dir ) ) {
			return;
		}

		if ( ! function_exists( 'WP_Filesystem' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		global $wp_filesystem;

		if ( ! $wp_filesystem instanceof \WP_Filesystem_Base && ! WP_Filesystem() ) {
			return;
		}

		$htaccess = $dir . '.htaccess';
		if ( ! $wp_filesystem->exists( $htaccess ) ) {
			$rules  = "# Deny direct access — files in this directory should only be served by PHP.\n";
			$rules .= "<IfModule mod_authz_core.c>\n\tRequire all denied\n</IfModule>\n";
			$rules .= "<IfModule !mod_authz_core.c>\n\tDeny from all\n</IfModule>\n";
			$wp_filesystem->put_contents( $htaccess, $rules, FS_CHMOD_FILE );
		}

		$index = $dir . 'index.php';
		if ( ! $wp_filesystem->exists( $index ) ) {
			$wp_filesystem->put_contents( $index, "<?php\n// Silence is golden.\n", FS_CHMOD_FILE );
		}
	}
}
