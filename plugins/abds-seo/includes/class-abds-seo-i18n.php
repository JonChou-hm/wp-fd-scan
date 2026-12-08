<?php
/**
 * Loads the plugin text domain for translation.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Internationalization bootstrap.
 */
class ABDS_SEO_I18n {

	/**
	 * Our React script handles that carry translatable JS strings.
	 */
	const SCRIPT_HANDLES = array( 'abds-seo-admin', 'abds-seo-editor' );

	/**
	 * Serves the plugin's bundled JS translations for our own script handles.
	 *
	 * WordPress locates a script's JSON by an md5 of the script's URL-relative
	 * path, which is install-path dependent. We ship one combined catalogue
	 * (languages/abds-seo-{locale}.json) and redirect the lookup to it for our
	 * handles, so the JS UI translates regardless of where the plugin lives.
	 * Only redirects when a bundled catalogue exists for the active locale; any
	 * other locale/handle keeps WordPress's default resolution untouched.
	 *
	 * @param string|false $file   Default translation file path.
	 * @param string       $handle Script handle.
	 * @param string       $domain Text domain.
	 * @return string|false
	 */
	public function filter_script_translation_file( $file, $handle, $domain ) {
		if ( 'abds-seo' !== $domain || ! in_array( $handle, self::SCRIPT_HANDLES, true ) ) {
			return $file;
		}

		$candidate = ABDS_SEO_PLUGIN_DIR . 'languages/abds-seo-' . determine_locale() . '.json';

		return file_exists( $candidate ) ? $candidate : $file;
	}
}
