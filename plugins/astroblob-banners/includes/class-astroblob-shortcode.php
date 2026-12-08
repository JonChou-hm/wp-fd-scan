<?php
/**
 * [astroblob_banner] shortcode.
 *
 * @package AstroBlob_Banners
 */

defined( 'ABSPATH' ) || exit;

/**
 * Registers the shortcode and hands attributes to the renderer.
 */
final class Astroblob_Shortcode {

	/**
	 * Shortcode tag.
	 */
	const TAG = 'astroblob_banner';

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
	 * Empty defaults mean "use the plugin settings"; the renderer validates
	 * every value against its allowlist.
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function render( $atts ) {
		$atts = shortcode_atts(
			array(
				'format'      => '',
				'theme'       => '',
				'title'       => '',
				'description' => '',
				'button'      => '',
				'align'       => '',
				'new_tab'     => 'yes',
				'campaign'    => '',
				'font'        => '',
				'text_size'   => '',
			),
			is_array( $atts ) ? $atts : array(),
			self::TAG
		);

		return Astroblob_Renderer::render( $atts );
	}
}
