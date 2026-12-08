<?php
/**
 * Gutenberg block "photoproof.io gallery" (no build step: plain JavaScript in blocks/gallery/editor.js).
 *
 * @package Photoproof
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the block and renders it on the server with the same code as the shortcode.
 */
final class Photoproof_Block {

	/**
	 * Register the block type.
	 *
	 * @return void
	 */
	public static function register() {
		wp_register_style( 'photoproof', PHOTOPROOF_URL . 'assets/css/photoproof.css', array(), PHOTOPROOF_VERSION );
		register_block_type(
			PHOTOPROOF_DIR . 'blocks/gallery',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_assets' ) );
	}

	/**
	 * Load the editor translations.
	 *
	 * @return void
	 */
	public static function editor_assets() {
		$handle = generate_block_asset_handle( 'photoproof/gallery', 'editorScript' );
		wp_set_script_translations( $handle, 'proovora-client-galleries', PHOTOPROOF_DIR . 'languages' );
	}

	/**
	 * Server-side render.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render( $attributes ) {
		return Photoproof_Render::gallery( is_array( $attributes ) ? $attributes : array() );
	}
}
