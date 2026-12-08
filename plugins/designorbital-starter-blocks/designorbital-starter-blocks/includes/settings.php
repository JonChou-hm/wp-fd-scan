<?php
/**
 * Plugin settings and what the editor needs to know about them.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the settings shown on the admin page.
 *
 * @return array Settings.
 */
function dosb_get_settings() {
	return array(
		'showToolbarButton' => (bool) get_option( 'dosb_show_toolbar_button', 1 ),
		'breakpoints'       => dosb_get_breakpoints(),
	);
}

/**
 * Passes the toolbar button setting to the Design Library script.
 */
function dosb_add_editor_settings() {
	$handle = generate_block_asset_handle( 'designorbital-starter-blocks/design-library', 'editorScript' );

	if ( wp_script_is( $handle, 'registered' ) ) {
		wp_add_inline_script( $handle, 'window.dosbEditor = ' . wp_json_encode( dosb_get_settings() ) . ';', 'before' );
	}
}
add_action( 'enqueue_block_editor_assets', 'dosb_add_editor_settings' );
