<?php
/**
 * Dynamic block astroblob/gallery.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the gallery block from block.json and renders it with the gallery renderer.
 */
final class Astroblob_Gallery_Block {

	/**
	 * Editor script handle (referenced from block.json).
	 */
	const EDITOR_SCRIPT = 'astroblob-gallery-editor';

	/**
	 * Register the editor script and the block type.
	 *
	 * @return void
	 */
	public static function register() {
		wp_register_script(
			self::EDITOR_SCRIPT,
			ASTROBLOB_BANNERS_URL . 'blocks/gallery/index.js',
			array( 'wp-blocks', 'wp-block-editor', 'wp-components', 'wp-element', 'wp-i18n', 'wp-server-side-render' ),
			ASTROBLOB_BANNERS_VERSION,
			true
		);
		wp_set_script_translations( self::EDITOR_SCRIPT, 'astroblob-banners', ASTROBLOB_BANNERS_DIR . 'languages' );

		$settings = Astroblob_Options::get();

		// Expose allowed values, labels and defaults to the editor (no API data).
		wp_add_inline_script(
			self::EDITOR_SCRIPT,
			'window.astroblobGalleryEditor = ' . wp_json_encode(
				array(
					'formats'  => Astroblob_Options::gallery_format_labels(),
					'sorts'    => Astroblob_Options::gallery_sort_labels(),
					'periods'  => Astroblob_Options::gallery_period_labels(),
					'themes'   => Astroblob_Options::theme_labels(),
					'fonts'    => Astroblob_Options::font_labels(),
					'sizes'    => Astroblob_Options::text_size_labels(),
					'counts'   => Astroblob_Options::gallery_default_counts(),
					'maxCount' => Astroblob_Gallery::MAX_LIMIT,
					'defaults' => array(
						'theme'     => $settings['theme'],
						'campaign'  => $settings['campaign'],
						'font'      => $settings['gallery_font'],
						'text_size' => $settings['gallery_text_size'],
					),
				)
			) . ';',
			'before'
		);

		register_block_type(
			ASTROBLOB_BANNERS_DIR . 'blocks/gallery',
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
			'format'   => 'format',
			'sort'     => 'sort',
			'period'   => 'period',
			'count'    => 'count',
			'columns'  => 'columns',
			'theme'    => 'theme',
			'title'    => 'title',
			'campaign' => 'campaign',
			'font'     => 'font',
			'textSize' => 'text_size',
		);

		$atts = array();
		foreach ( $map as $from => $to ) {
			if ( isset( $attributes[ $from ] ) && is_scalar( $attributes[ $from ] ) ) {
				$atts[ $to ] = (string) $attributes[ $from ];
			}
		}
		$atts['show_title']   = ( ! isset( $attributes['showTitle'] ) || $attributes['showTitle'] ) ? 'yes' : 'no';
		$atts['show_details'] = ( ! isset( $attributes['showDetails'] ) || $attributes['showDetails'] ) ? 'yes' : 'no';

		return Astroblob_Gallery_Renderer::render( $atts );
	}
}
