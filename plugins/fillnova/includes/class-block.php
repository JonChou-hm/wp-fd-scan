<?php
/**
 * Shortcode + Gutenberg block.
 *
 * @package Fillnova
 */

defined( 'ABSPATH' ) || exit;

/**
 * Fillnova_Block
 */
class Fillnova_Block {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_shortcode( 'fillnova', array( __CLASS__, 'shortcode' ) );
		add_action( 'init', array( __CLASS__, 'register_block' ) );
	}

	/**
	 * [fillnova id="123" title="no"].
	 *
	 * @param array $atts Attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		$atts = shortcode_atts(
			array(
				'id'    => 0,
				'title' => 'no',
			),
			$atts,
			'fillnova'
		);
		return Fillnova_Renderer::render( absint( $atts['id'] ), array( 'title' => 'yes' === $atts['title'] ) );
	}

	/**
	 * Register the block.
	 */
	public static function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}
		wp_register_script(
			'fillnova-block',
			FILLNOVA_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-api-fetch', 'wp-i18n' ),
			FILLNOVA_VERSION,
			true
		);
		wp_register_style( 'fillnova-block-editor', FILLNOVA_URL . 'assets/css/fillnova.css', array(), fillnova_asset_ver( 'assets/css/fillnova.css' ) );
		wp_localize_script(
			'fillnova-block',
			'FillnovaBlock',
			array(
				'newUrl' => admin_url( 'admin.php?page=fillnova-new' ),
			)
		);

		register_block_type(
			'fillnova/form',
			array(
				'api_version'     => 2,
				'editor_script'   => 'fillnova-block',
				'editor_style'    => 'fillnova-block-editor',
				'attributes'      => array(
					'formId'    => array(
						'type'    => 'number',
						'default' => 0,
					),
					'showTitle' => array(
						'type'    => 'boolean',
						'default' => false,
					),
				),
				'render_callback' => function ( $attrs ) {
					if ( empty( $attrs['formId'] ) ) {
						return '';
					}
					return Fillnova_Renderer::render( (int) $attrs['formId'], array( 'title' => ! empty( $attrs['showTitle'] ) ) );
				},
			)
		);
	}
}
