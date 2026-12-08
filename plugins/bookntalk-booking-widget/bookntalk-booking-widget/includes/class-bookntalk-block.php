<?php
/**
 * The "BooknTalk Booking" block. It is dynamic: the editor saves only its attributes and the page is drawn by
 * BooknTalk_Widget::render(), the same code the shortcode uses.
 *
 * @package BooknTalk
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Block registration.
 */
class BooknTalk_Block {

	const EDITOR_HANDLE = 'bookntalk-booking-widget-editor-script';

	/**
	 * Hooks the block in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register' ) );
		add_action( 'enqueue_block_editor_assets', array( __CLASS__, 'editor_data' ) );
	}

	/**
	 * Registers the block from its block.json.
	 */
	public static function register() {
		register_block_type(
			BOOKNTALK_DIR . 'blocks/booking-widget',
			array(
				'render_callback' => array( __CLASS__, 'render' ),
			)
		);
	}

	/**
	 * Draws the block on the page.
	 *
	 * @param array $attributes Block attributes.
	 * @return string Markup.
	 */
	public static function render( $attributes ) {
		$attributes = is_array( $attributes ) ? $attributes : array();
		$markup     = BooknTalk_Widget::render(
			array(
				'event'    => (string) ( $attributes['event'] ?? '' ),
				'tenant'   => '',
				'type'     => (string) ( $attributes['type'] ?? 'inline' ),
				'size'     => (string) ( $attributes['size'] ?? 'standard' ),
				'label'    => (string) ( $attributes['label'] ?? '' ),
				'color'    => (string) ( $attributes['color'] ?? '' ),
				'branding' => (string) ( $attributes['branding'] ?? '' ),
			)
		);
		if ( '' === $markup ) {
			return '';
		}
		// The block's own wrapper, so the theme lays it out like any other block (a bare popup link would not
		// line up with the content column).
		return '<div ' . get_block_wrapper_attributes() . '>' . $markup . '</div>';
	}

	/**
	 * Gives the editor script the origin (for the live preview) and the username from the settings page.
	 */
	public static function editor_data() {
		$data = array(
			'origin'      => BooknTalk_Widget::origin(),
			'username'    => (string) get_option( BooknTalk_Settings::OPTION_USERNAME, '' ),
			'settingsUrl' => admin_url( 'options-general.php?page=' . BooknTalk_Settings::PAGE ),
		);
		wp_add_inline_script( self::EDITOR_HANDLE, 'window.bookntalkBlock = ' . wp_json_encode( $data ) . ';', 'before' );
	}
}
