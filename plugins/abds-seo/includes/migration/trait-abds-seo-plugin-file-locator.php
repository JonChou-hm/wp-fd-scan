<?php
/**
 * Shared helper for migration adapters: finds the currently-active plugin
 * file for a known main-file basename (e.g. "wp-seo.php"), regardless of
 * which folder it's installed under.
 *
 * A hardcoded "vendor-slug/main-file.php" path breaks whenever the plugin
 * isn't installed under its canonical WordPress.org folder name — which
 * happens, for example, when it's installed from a direct zip URL whose
 * filename becomes the folder name (as with wp-env's remote "plugins"
 * entries, e.g. a folder named "seo-by-rank-math.latest-stable" instead of
 * "seo-by-rank-math"). Matching by the main file's basename against the
 * live `active_plugins` list is resilient to that.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Shared plugin-file lookup used by all migration adapters.
 */
trait ABDS_SEO_Plugin_File_Locator {

	/**
	 * Finds the currently-active plugin file whose basename matches the
	 * given main file, regardless of the containing folder's name.
	 *
	 * @param string $main_file_basename Main plugin file basename, e.g. "wp-seo.php".
	 * @return string|null The matching "folder/file.php" path, or null if not active.
	 */
	protected function find_active_plugin_file( string $main_file_basename ): ?string {
		$active_plugins = (array) get_option( 'active_plugins', array() );

		if ( is_multisite() ) {
			$active_plugins = array_merge( $active_plugins, array_keys( (array) get_site_option( 'active_sitewide_plugins', array() ) ) );
		}

		foreach ( $active_plugins as $plugin_file ) {
			if ( basename( $plugin_file ) === $main_file_basename ) {
				return $plugin_file;
			}
		}

		return null;
	}
}
