<?php
/**
 * Dynamic block astroblob/banner.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the block from block.json and renders it with the shared renderer.
 */
final class Astroblob_Block {

	/**
	 * Editor script handle (referenced from block.json).
	 */
	const EDITOR_SCRIPT = 'astroblob-banner-editor';

	/**
	 * Register the editor script and the block type.
	 *
	 * @return void
	 */
	public static function register() {
		wp_register_script(
			self::EDITOR_SCRIPT,
			ASTROBLOB_BANNERS_URL . 'blocks/banner/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			ASTROBLOB_BANNERS_VERSION,
			true
		);
		wp_set_script_translations( self::EDITOR_SCRIPT, 'astroblob-banners', ASTROBLOB_BANNERS_DIR . 'languages' );

		$settings = Astroblob_Options::get();
		$copy     = Astroblob_Renderer::default_copy();

		// Expose allowed values, labels and placeholders to the editor (no API data).
		wp_add_inline_script(
			self::EDITOR_SCRIPT,
			'window.astroblobBannerEditor = ' . wp_json_encode(
				array(
					'formats'      => Astroblob_Options::format_labels(),
					'themes'       => Astroblob_Options::theme_labels(),
					'fonts'        => Astroblob_Options::font_labels(),
					'textSizes'    => Astroblob_Options::text_size_labels(),
					'defaults'     => array(
						'format'    => $settings['format'],
						'theme'     => $settings['theme'],
						'campaign'  => $settings['campaign'],
						'font'      => $settings['font'],
						'text_size' => $settings['text_size'],
					),
					'placeholders' => $copy,
				)
			) . ';',
			'before'
		);

		register_block_type(
			ASTROBLOB_BANNERS_DIR . 'blocks/banner',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Map block attributes (camelCase) to renderer attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();

		$map = array(
			'format'      => 'format',
			'theme'       => 'theme',
			'title'       => 'title',
			'description' => 'description',
			'buttonText'  => 'button',
			'bannerAlign' => 'align',
			'campaign'    => 'campaign',
			'font'        => 'font',
			'textSize'    => 'text_size',
		);

		$atts = array();
		foreach ( $map as $from => $to ) {
			if ( isset( $attributes[ $from ] ) && is_scalar( $attributes[ $from ] ) ) {
				$atts[ $to ] = (string) $attributes[ $from ];
			}
		}
		$atts['new_tab'] = ( ! isset( $attributes['newTab'] ) || $attributes['newTab'] ) ? 'yes' : 'no';

		return Astroblob_Renderer::render( $atts );
	}
}
