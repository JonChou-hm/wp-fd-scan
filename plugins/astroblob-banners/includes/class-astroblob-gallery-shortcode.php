<?php
/**
 * [astroblob_gallery] shortcode.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the gallery shortcode and hands attributes to the gallery renderer.
 */
final class Astroblob_Gallery_Shortcode {

	/**
	 * Shortcode tag.
	 */
	const TAG = 'astroblob_gallery';

	/**
	 * Register the shortcode.
	 *
	 * @return void
	 */
	public static function register() {
		add_shortcode( self::TAG, array( __CLASS__, 'render' ) );
	}

	/**
	 * Shortcode callback.
	 *
	 * Empty defaults mean "use the default for the format or the plugin
	 * settings"; the renderer validates every value against its allowlist.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'format'       => 'grid',
				'sort'         => 'latest',
				'period'       => 'all',
				'count'        => '',
				'columns'      => '3',
				'show_title'   => 'yes',
				'show_details' => 'yes',
				'theme'        => '',
				'title'        => '',
				'campaign'     => '',
				'font'         => '',
				'text_size'    => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		return Astroblob_Gallery_Renderer::render( $atts );
	}
}
