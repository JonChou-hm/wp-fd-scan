<?php
/**
 * Four dynamic blocks, rendered on the server by the shortcode handlers (one renderer for both).
 *
 * @package Astro96_API
 */

defined( 'ABSPATH' ) || exit;

/**
 * Blocks: astro96/panchang, astro96/horoscope, astro96/kundli, astro96/match.
 */
class Astro96_Blocks {

	/** Hooks. */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
	}

	/** Register the editor script and the blocks. */
	public static function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'astro96-blocks',
			ASTRO96_URL . 'assets/blocks.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			ASTRO96_VERSION,
			true
		);
		wp_set_script_translations( 'astro96-blocks', 'astro96-api' );
		$common = array(
			'editor_script' => 'astro96-blocks',
			'style'         => 'astro96',
		);
		if ( ! wp_style_is( 'astro96', 'registered' ) ) {
			wp_register_style( 'astro96', ASTRO96_URL . 'assets/astro96.css', array(), ASTRO96_VERSION );
		}

		register_block_type(
			'astro96/panchang',
			$common + array(
				'attributes'      => array(
					'place' => array( 'type' => 'string', 'default' => '' ),
					'lat'   => array( 'type' => 'string', 'default' => '' ),
					'lon'   => array( 'type' => 'string', 'default' => '' ),
					'tz'    => array( 'type' => 'string', 'default' => '' ),
				),
				'render_callback' => static function ( $attrs ) {
					return Astro96_Shortcodes::panchang( array_filter( (array) $attrs, 'strlen' ) );
				},
			)
		);
		register_block_type(
			'astro96/horoscope',
			$common + array(
				'attributes'      => array(
					'sign'   => array( 'type' => 'string', 'default' => 'aries' ),
					'period' => array( 'type' => 'string', 'default' => 'daily' ),
				),
				'render_callback' => static function ( $attrs ) {
					return Astro96_Shortcodes::horoscope( (array) $attrs );
				},
			)
		);
		register_block_type(
			'astro96/kundli',
			$common + array(
				'attributes'      => array( 'style' => array( 'type' => 'string', 'default' => '' ) ),
				'render_callback' => static function ( $attrs ) {
					return Astro96_Shortcodes::kundli( (array) $attrs );
				},
			)
		);
		register_block_type(
			'astro96/match',
			$common + array(
				'render_callback' => static function () {
					return Astro96_Shortcodes::match();
				},
			)
		);
	}
}
