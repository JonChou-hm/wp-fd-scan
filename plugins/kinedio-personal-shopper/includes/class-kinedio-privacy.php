<?php
/**
 * Suggested privacy policy text for store owners (Settings → Privacy).
 *
 * @package Kinedio
 */

defined( 'ABSPATH' ) || exit;

/**
 * Class Kinedio_Privacy
 */
class Kinedio_Privacy {

	/**
	 * Init hooks.
	 *
	 * @return void
	 */
	public static function init() {
		add_action( 'admin_init', array( __CLASS__, 'register_policy_content' ) );
	}

	/**
	 * Register suggested privacy policy content in the WordPress Privacy Policy Guide.
	 *
	 * @return void
	 */
	public static function register_policy_content() {
		if ( ! function_exists( 'wp_add_privacy_policy_content' ) ) {
			return;
		}

		$content = self::get_policy_content();
		if ( '' === $content ) {
			return;
		}

		wp_add_privacy_policy_content(
			__( 'Kinedio Personal Shopper for WooCommerce', 'kinedio-personal-shopper' ),
			wp_kses_post( $content )
		);
	}

	/**
	 * HTML suggested for the store privacy policy.
	 *
	 * @return string
	 */
	private static function get_policy_content() {
		$anthropic_privacy = 'https://www.anthropic.com/legal/privacy';
		$anthropic_terms   = 'https://www.anthropic.com/legal/consumer-terms';

		$content  = '<p>' . __( 'This site uses an AI shopping assistant chat. When a visitor sends a message, the message and the conversation for the current browsing session are transmitted to Anthropic (Claude API) so the assistant can generate a reply.', 'kinedio-personal-shopper' ) . '</p>';
		$content .= '<p>' . __( 'To answer product questions, the plugin may also send catalog context (such as product names, descriptions, prices, attributes, and taxonomy terms) and the contents of the visitor\'s WooCommerce session cart.', 'kinedio-personal-shopper' ) . '</p>';
		$content .= '<p>' . __( 'The plugin does not send WordPress account credentials or WooCommerce order data to Anthropic. On the visitor\'s device, the chat conversation is kept in memory for the current page load only; the plugin does not use cookies, localStorage, or sessionStorage for chat history.', 'kinedio-personal-shopper' ) . '</p>';
		$content .= '<p>' . __( 'Optional voice dictation uses the browser\'s built-in Web Speech API. The plugin does not receive or store microphone audio. After the visitor taps the microphone and grants permission, the browser may send audio to the browser vendor for transcription (for example Google in Chrome or Edge, and Apple in Safari). The transcript is placed in the chat input; if the visitor sends it, it is processed like a typed message.', 'kinedio-personal-shopper' ) . '</p>';
		$content .= '<p>' . __( 'Please ask visitors not to enter unnecessary personal or sensitive information in the chat.', 'kinedio-personal-shopper' ) . '</p>';
		$content .= '<p>' . sprintf(
			/* translators: 1: opening anchor tag, 2: closing anchor tag, 3: opening anchor tag, 4: closing anchor tag. */
			__( 'Anthropic processes this data under its own policies. See Anthropic\'s %1$sterms of service%2$s and %3$sprivacy policy%4$s.', 'kinedio-personal-shopper' ),
			'<a href="' . esc_url( $anthropic_terms ) . '" target="_blank" rel="noopener noreferrer">',
			'</a>',
			'<a href="' . esc_url( $anthropic_privacy ) . '" target="_blank" rel="noopener noreferrer">',
			'</a>'
		) . '</p>';

		return $content;
	}
}
