<?php
/**
 * Gutenberg block registration.
 *
 * Thin wrapper around the existing shortcode renderer: the block is dynamic and
 * its render_callback delegates to Kinedio_Frontend::shortcode(), so markup,
 * sanitization, asset enqueue (style + script + localize) and the chat template
 * are reused without duplication. The block is an editor-friendly alternative to
 * the [kinedio_chat] shortcode (inline mode only — the floating chat stays
 * configured globally from the admin).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Block
 */
class Kinedio_Block {

	/**
	 * Instance.
	 *
	 * @var self|null
	 */
	private static $instance = null;

	/**
	 * Instance.
	 *
	 * @return self
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Init.
	 *
	 * @return void
	 */
	public function init() {
		add_action( 'init', array( $this, 'register' ) );
	}

	/**
	 * Register the block type and its editor assets.
	 *
	 * @return void
	 */
	public function register() {
		if ( ! function_exists( 'register_block_type' ) ) {
			return;
		}

		$block_dir = KINEDIO_PLUGIN_DIR . 'blocks/chat';
		if ( ! is_dir( $block_dir ) ) {
			return;
		}

		// Editor script (vanilla JS, no build step) with explicit WP package deps.
		wp_register_script(
			'kinedio-chat-block-editor',
			KINEDIO_PLUGIN_URL . 'blocks/chat/index.js',
			array( 'wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n' ),
			KINEDIO_VERSION,
			true
		);

		// Link target for the editor "style is global" notice (Appearance settings tab).
		wp_localize_script(
			'kinedio-chat-block-editor',
			'kinedioChatBlock',
			array(
				'appearanceUrl' => admin_url( 'admin.php?page=kinedio-personal-shopper&tab=appearance' ),
			)
		);

		// Reuse the front-end chat stylesheet so the editor preview matches the
		// real chat (chat.css ships its own :root color/radius defaults).
		wp_register_style(
			'kinedio-chat-block-editor',
			KINEDIO_PLUGIN_URL . 'assets/css/chat.css',
			array(),
			KINEDIO_VERSION
		);
		wp_add_inline_style( 'kinedio-chat-block-editor', $this->editor_preview_css() );

		if ( function_exists( 'wp_set_script_translations' ) ) {
			wp_set_script_translations(
				'kinedio-chat-block-editor',
				'kinedio-personal-shopper',
				KINEDIO_PLUGIN_DIR . 'languages'
			);
		}

		register_block_type(
			$block_dir,
			array(
				'render_callback' => array( $this, 'render' ),
			)
		);
	}

	/**
	 * Server-side render: delegate to the shortcode renderer (single source of truth).
	 *
	 * @param array $attributes Block attributes (title, title_fullscreen, title_heading, button_text, welcome_message, placeholder).
	 * @return string
	 */
	public function render( $attributes ) {
		if ( ! is_array( $attributes ) ) {
			$attributes = array();
		}
		// shortcode_atts() inside shortcode() keeps only known keys, applies the
		// translated defaults and sanitizes — empty block values fall back cleanly.
		return Kinedio_Frontend::instance()->shortcode( $attributes );
	}

	/**
	 * Editor-only tweaks for the static preview (keeps it visually inert).
	 *
	 * @return string
	 */
	private function editor_preview_css() {
		return '.kinedio-chat-block-editor .kinedio-chat{pointer-events:none;}'
			. '.kinedio-chat-block-editor__hint{padding:16px;color:#50575e;font-style:italic;}';
	}
}
