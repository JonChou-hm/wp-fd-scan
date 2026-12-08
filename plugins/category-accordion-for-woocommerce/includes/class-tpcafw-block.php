<?php
/**
 * Registers front-end assets, the Gutenberg block and the shortcode.
 *
 * @package CategoryAccordionForWooCommerce
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Tpcafw_Block {

	const BLOCK_NAME = 'tpcafw/category-accordion';

	/**
	 * Hook everything up.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
		add_shortcode( 'tp_category_accordion', array( __CLASS__, 'shortcode' ) );
	}

	/**
	 * Register assets and the block.
	 */
	public static function register() {
		wp_register_style( 'tpcafw-frontend', TPCAFW_URL . 'assets/css/frontend.css', array(), TPCAFW_VERSION );
		wp_register_script(
			'tpcafw-frontend',
			TPCAFW_URL . 'assets/js/frontend.js',
			array(),
			TPCAFW_VERSION,
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);
		wp_register_script(
			'tpcafw-block-editor',
			TPCAFW_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-components', 'wp-block-editor', 'wp-server-side-render', 'wp-i18n' ),
			TPCAFW_VERSION,
			true
		);

		$attributes = array();
		foreach ( Tpcafw_Options::schema() as $key => $field ) {
			switch ( $field['type'] ) {
				case 'bool':
					$type = 'boolean';
					break;
				case 'number':
				case 'parent':
					$type = 'number';
					break;
				default:
					$type = 'string';
					break;
			}
			// No default here: unset attributes fall back to the global defaults at render time.
			$attributes[ $key ] = array( 'type' => $type );
		}

		register_block_type(
			self::BLOCK_NAME,
			array(
				'api_version'     => 3,
				'title'           => __( 'Category Accordion', 'category-accordion-for-woocommerce' ),
				'description'     => __( 'Show WooCommerce product categories as an expand/collapse accordion.', 'category-accordion-for-woocommerce' ),
				'category'        => 'widgets',
				'icon'            => 'menu',
				'attributes'      => $attributes,
				'render_callback' => array( __CLASS__, 'render_block' ),
				'editor_script'   => 'tpcafw-block-editor',
				'style'           => 'tpcafw-frontend',
			)
		);
	}

	/**
	 * Pass the setting schema to the block editor script.
	 */
	public static function editor_data() {
		$data = array(
			'schema' => Tpcafw_Options::schema_for_js(),
			'groups' => Tpcafw_Options::groups(),
			'block'  => self::BLOCK_NAME,
		);
		wp_add_inline_script( 'tpcafw-block-editor', 'window.tpcafwBlock = ' . wp_json_encode( $data ) . ';', 'before' );
	}

	/**
	 * Block render callback.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public static function render_block( $attributes ) {
		return Tpcafw_Renderer::render( (array) $attributes );
	}

	/**
	 * Shortcode: [tp_category_accordion parent="0" exclude="12,15" show_count="yes" orderby="name"].
	 *
	 * @param array|string $atts Shortcode attributes.
	 * @return string
	 */
	public static function shortcode( $atts ) {
		return Tpcafw_Renderer::render( is_array( $atts ) ? $atts : array() );
	}
}
