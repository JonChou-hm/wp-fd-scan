<?php
defined( 'ABSPATH' ) || exit;

/**
 * Small wrapper around the WordPress Filesystem API (WP_Filesystem) for the few files
 * Primo touches: calendar-invite attachments, the private import folder, uploaded CSVs.
 */
class Primores_Files {

	/** @return WP_Filesystem_Base|null */
	public static function fs() {
		global $wp_filesystem;
		if ( ! $wp_filesystem ) {
			if ( ! function_exists( 'WP_Filesystem' ) ) {
				require_once ABSPATH . 'wp-admin/includes/file.php';
			}
			WP_Filesystem();
		}
		return $wp_filesystem ?: null;
	}

	public static function put( $path, $contents ) {
		$fs = self::fs();
		return $fs ? (bool) $fs->put_contents( $path, $contents, FS_CHMOD_FILE ) : false;
	}

	public static function get( $path ) {
		$fs = self::fs();
		return $fs && $fs->exists( $path ) ? $fs->get_contents( $path ) : false;
	}

	public static function exists( $path ) {
		$fs = self::fs();
		return $fs ? $fs->exists( $path ) : false;
	}

	public static function remove_dir( $path ) {
		$fs = self::fs();
		return $fs ? $fs->rmdir( $path, true ) : false;
	}
}
