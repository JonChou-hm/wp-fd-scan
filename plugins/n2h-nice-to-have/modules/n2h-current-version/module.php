<?php
/**
 * Current Version module.
 *
 * @package N2hWpPlugins
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( defined( 'ZOUINC_CURRENT_VERSION_LOADED' ) ) {
	return;
}

define( 'ZOUINC_CURRENT_VERSION_LOADED', true );

add_filter( 'update_footer', 'zouinc_current_version_append_current_version', 20 );

/**
 * Append the installed WordPress version when a core update is available.
 *
 * @param string $content Default admin footer update text.
 * @return string
 */
function zouinc_current_version_append_current_version( $content ) {
	if ( ! current_user_can( 'update_core' ) || ! function_exists( 'get_preferred_from_update_core' ) ) {
		return $content;
	}

	$update = get_preferred_from_update_core();

	if ( ! is_object( $update ) || ! isset( $update->response ) || 'upgrade' !== $update->response ) {
		return $content;
	}

	$current_version = get_bloginfo( 'version', 'display' );

	$current_version_text = sprintf(
		/* translators: %s: currently installed WordPress version. */
		esc_html__( 'Current version: %s', 'n2h-nice-to-have' ),
		esc_html( $current_version )
	);

	return '<span class="n2h-current-version-current-version" style="display: block; text-align: right;">' . $current_version_text . '</span>' . $content;
}
