<?php
/**
 * Gutenberg block — server-side render wrapper.
 *
 * @package MevabiDWP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class Mevabi_DWP_Block {

	/** @var Mevabi_DWP_Shortcode */
	private $shortcode;

	public function __construct( Mevabi_DWP_Shortcode $shortcode ) {
		$this->shortcode = $shortcode;
		add_action( 'init', array( $this, 'register_block' ) );
	}

	public function register_block() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		wp_register_script(
			'mevabi-dwp-block-editor',
			MEVABI_DWP_URL . 'assets/js/block.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			MEVABI_DWP_VERSION,
			true
		);

		wp_set_script_translations( 'mevabi-dwp-block-editor', 'mevabi-daily-word-puzzle', MEVABI_DWP_DIR . 'languages' );

		wp_register_style(
			'mevabi-dwp-block-editor',
			MEVABI_DWP_URL . 'assets/css/block-editor.css',
			array(),
			MEVABI_DWP_VERSION
		);

		register_block_type(
			'mevabi-daily/game',
			array(
				'editor_script'   => 'mevabi-dwp-block-editor',
				'editor_style'    => 'mevabi-dwp-block-editor',
				'render_callback' => array( $this, 'render_callback' ),
				'attributes'      => array(
					'word'    => array( 'type' => 'string', 'default' => '' ),
					'correct' => array( 'type' => 'string', 'default' => '#6aaa64' ),
					'present' => array( 'type' => 'string', 'default' => '#c9b458' ),
					'absent'  => array( 'type' => 'string', 'default' => '#787c7e' ),
				),
			)
		);
	}

	public function render_callback( $attributes ) {
		$word    = strtoupper( preg_replace( '/[^A-Za-zÀ-ÖØ-öø-ÿ]/', '', sanitize_text_field( $attributes['word'] ?? '' ) ) );
		$correct = sanitize_hex_color( $attributes['correct'] ?? '' ) ?: '#6aaa64';
		$present = sanitize_hex_color( $attributes['present'] ?? '' ) ?: '#c9b458';
		$absent  = sanitize_hex_color( $attributes['absent']  ?? '' ) ?: '#787c7e';

		if ( empty( $word ) || mb_strlen( $word ) > MEVABI_DWP_MAX_LETTERS ) {
			return '<p class="mevabi-dwp-error">' . esc_html__( 'Mevabi Daily Word Puzzle: please enter a valid word (1–5 letters) in the block settings.', 'mevabi-daily-word-puzzle' ) . '</p>';
		}

		wp_enqueue_style( 'mevabi-dwp-game' );
		wp_enqueue_script( 'mevabi-dwp-game' );

		return $this->shortcode->build_html( 'mevabi-dwp-' . wp_unique_id(), $word, $correct, $present, $absent );
	}
}