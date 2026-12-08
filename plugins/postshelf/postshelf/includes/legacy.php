<?php
/**
 * Legacy template function for themes written for WP Show Posts.
 *
 * Loaded only by postshelf_load_legacy_functions() (compat.php), on front-end
 * requests while WP Show Posts is inactive, so it can never clash with the
 * original's own declaration.
 *
 * @package PostShelf
 */

defined( 'ABSPATH' ) || exit;

if ( ! function_exists( 'wpsp_display' ) ) {
	/**
	 * Echo a list. Same signature as WP Show Posts 1.1.6.
	 *
	 * @param int          $id       List ID.
	 * @param array|string $settings Optional overrides (array or query string).
	 */
	function wpsp_display( $id, $settings = '' ) { // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- Legacy name kept on purpose.
		postshelf_display( $id, $settings ? $settings : array() );
	}
}
