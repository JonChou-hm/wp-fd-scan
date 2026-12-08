<?php
/**
 * Editor-wide additions for the plugin's own blocks: the inserter category
 * logo and the "Need Help?" panel at the end of their settings.
 *
 * The panel shows the same Live Preview and Documentation links as the admin
 * cards, from includes/card-links.php. A block without links gets no panel.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Enqueues the editor script with the help links of each block.
 */
function dosb_enqueue_editor_script() {
	$asset_file = DOSB_DIR . 'build/editor/index.asset.php';

	if ( ! file_exists( $asset_file ) ) {
		return;
	}

	// Blocks only: extension slugs have no namespace.
	$links = array();

	foreach ( array_keys( dosb_get_card_link_list() ) as $id ) {
		if ( false !== strpos( $id, '/' ) ) {
			$block_links = dosb_get_card_links( $id );

			if ( $block_links ) {
				$links[ $id ] = $block_links;
			}
		}
	}

	$asset = require $asset_file;

	wp_enqueue_script(
		'dosb-editor',
		plugin_dir_url( DOSB_FILE ) . 'build/editor/index.js',
		$asset['dependencies'],
		$asset['version'],
		true
	);
	wp_set_script_translations( 'dosb-editor', 'designorbital-starter-blocks' );
	// The category slug comes from here because the Pro build swaps that
	// exact string for its text domain in JavaScript.
	wp_add_inline_script(
		'dosb-editor',
		'window.dosbEditor = ' . wp_json_encode(
			array(
				'category'  => 'designorbital-starter-blocks',
				'helpLinks' => (object) $links,
			)
		) . ';',
		'before'
	);
}
add_action( 'enqueue_block_editor_assets', 'dosb_enqueue_editor_script' );
