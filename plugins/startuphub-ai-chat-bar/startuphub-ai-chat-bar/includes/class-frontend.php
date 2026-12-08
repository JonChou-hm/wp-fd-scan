<?php
/**
 * Front end: one small script and stylesheet, loaded only where the bar shows.
 *
 * @package StartupHub_AI_Chat_Bar
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Front-end assets.
 */
class Askdock_Frontend {

	/**
	 * Hooks.
	 */
	public static function init() {
		add_action( 'wp_enqueue_scripts', array( __CLASS__, 'assets' ) );
	}

	/**
	 * Enqueue where the settings say the bar belongs.
	 */
	public static function assets() {
		$s = Askdock_Settings::all();
		if ( empty( $s['enabled'] ) || is_admin() || is_feed() || is_preview() ) {
			return;
		}
		if ( 'singular' === $s['where'] && ! is_singular() ) {
			return;
		}

		wp_enqueue_style( 'askdock-front', plugins_url( 'assets/front.css', ASKDOCK_PLUGIN_FILE ), array(), askdock_asset_ver( 'assets/front.css' ) );
		wp_enqueue_script(
			'askdock-front',
			plugins_url( 'assets/front.js', ASKDOCK_PLUGIN_FILE ),
			array(),
			askdock_asset_ver( 'assets/front.js' ),
			array(
				'in_footer' => true,
				'strategy'  => 'defer',
			)
		);

		$has_key_web = '' !== (string) $s['api_key'] && ! empty( $s['web_search'] );
		$label       = '' !== (string) $s['label'] ? (string) $s['label'] : ( is_singular() ? __( 'Ask about this page', 'startuphub-ai-chat-bar' ) : __( 'Search or ask', 'startuphub-ai-chat-bar' ) );
		$config = array(
			'ask'      => esc_url_raw( rest_url( 'askdock/v1/ask' ) ),
			'search'   => esc_url_raw( rest_url( 'askdock/v1/search' ) ),
			'position' => $s['position'],
			'size'     => $s['size'],
			'web'      => $has_key_web,
			'voice'    => ! empty( $s['voice'] ),
			'answers'  => '' !== (string) $s['api_key'],
			'singular' => is_singular(),
			'i18n'     => array(
				'label'       => $label,
				'title'       => get_bloginfo( 'name' ),
				'placeholder' => __( 'Ask a question or search', 'startuphub-ai-chat-bar' ),
				'send'        => __( 'Ask', 'startuphub-ai-chat-bar' ),
				'close'       => __( 'Close', 'startuphub-ai-chat-bar' ),
				'expand'      => __( 'Expand to full page', 'startuphub-ai-chat-bar' ),
				'sources'     => __( 'Sources', 'startuphub-ai-chat-bar' ),
				'fromPage'    => __( 'This page', 'startuphub-ai-chat-bar' ),
				'fromSite'    => __( 'On this site', 'startuphub-ai-chat-bar' ),
				'fromWeb'     => __( 'Web', 'startuphub-ai-chat-bar' ),
				'readNext'    => __( 'Read next', 'startuphub-ai-chat-bar' ),
				'askNext'     => __( 'Ask next', 'startuphub-ai-chat-bar' ),
				'web'         => __( 'Web', 'startuphub-ai-chat-bar' ),
				'webOn'       => __( 'Searching the web too', 'startuphub-ai-chat-bar' ),
				'webTitle'    => __( 'Also search the web', 'startuphub-ai-chat-bar' ),
				'mic'         => __( 'Speak your question', 'startuphub-ai-chat-bar' ),
				'listening'   => __( 'Listening', 'startuphub-ai-chat-bar' ),
				'copy'        => __( 'Copy', 'startuphub-ai-chat-bar' ),
				'copied'      => __( 'Copied', 'startuphub-ai-chat-bar' ),
				'searching'   => __( 'Searching the web', 'startuphub-ai-chat-bar' ),
				'shrink'      => __( 'Shrink', 'startuphub-ai-chat-bar' ),
				'thinking'    => __( 'Reading the page', 'startuphub-ai-chat-bar' ),
				'onSite'      => __( 'On this site', 'startuphub-ai-chat-bar' ),
				'none'        => __( 'Nothing on this site matches that.', 'startuphub-ai-chat-bar' ),
				'unavailable' => __( 'An answer is not available right now. Here is what the site has on it.', 'startuphub-ai-chat-bar' ),
				'failed'      => __( 'That did not go through. Try again.', 'startuphub-ai-chat-bar' ),
				'summarise'   => __( 'Summarise this page', 'startuphub-ai-chat-bar' ),
				'keyPoints'   => __( 'What are the key points?', 'startuphub-ai-chat-bar' ),
				'explain'     => __( 'Explain this simply', 'startuphub-ai-chat-bar' ),
			),
		);
		wp_add_inline_script( 'askdock-front', 'window.ASKDOCK = ' . wp_json_encode( $config ) . ';', 'before' );
	}
}
