<?php
/**
 * Gutenberg block "skeduvo/booking".
 *
 * The block is dynamic: the editor only collects the options and the markup is
 * produced on the server by the existing shortcode renderer, so both entry
 * points always emit the same embed.
 *
 * @package Skeduvo_Booking
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class Skeduvo_Block
 */
class Skeduvo_Block {

	/**
	 * Block name, also used in block.json.
	 */
	const NAME = 'skeduvo/booking';

	/**
	 * Singleton instance.
	 *
	 * @var Skeduvo_Block|null
	 */
	private static $instance = null;

	/**
	 * Get the singleton.
	 *
	 * @return Skeduvo_Block
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Register hooks.
	 */
	public function hooks() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the block from its metadata folder.
	 */
	public function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		register_block_type(
			SKEDUVO_BOOKING_PATH . 'blocks/booking',
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Server-side render: map block attributes onto shortcode attributes.
	 *
	 * @param array $attributes Block attributes.
	 * @return string
	 */
	public function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();

		$atts = array(
			'slug'        => isset( $attributes['slug'] ) ? (string) $attributes['slug'] : '',
			'theme'       => isset( $attributes['theme'] ) ? (string) $attributes['theme'] : '',
			'color'       => isset( $attributes['color'] ) ? (string) $attributes['color'] : '',
			'lang'        => isset( $attributes['lang'] ) ? (string) $attributes['lang'] : '',
			'height'      => isset( $attributes['height'] ) ? (string) $attributes['height'] : '',
			'hide_header' => ! empty( $attributes['hideHeader'] ) ? 'true' : '',
		);

		return Skeduvo_Shortcode::instance()->render( $atts );
	}
}
