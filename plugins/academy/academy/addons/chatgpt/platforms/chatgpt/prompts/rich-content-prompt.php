<?php
namespace AcademyChatgpt\Platforms\Chatgpt\Prompts;

use AcademyChatgpt\Platforms\Chatgpt\Messages\{ RichContentSystemMessage, UserMessage };
if ( ! defined( 'ABSPATH' ) ) {
	exit();
}

/**
 * Generates HTML for rich-text editors (lesson body, course description, announcement, quiz and question descriptions).
 */
class RichContentPrompt extends Abstracts\Prompt {
	protected array $message_classes = [
		RichContentSystemMessage::class,
		UserMessage::class,
	];

	/**
	 * Returns safe HTML. Models sometimes wrap HTML in a ```html fence or a
	 * full document, or answer in plain text; all three are handled.
	 *
	 * @param mixed $content
	 * @return string
	 */
	public function format_response( $content ) {
		$html = trim( (string) $content );

		// ```html ... ``` around the whole answer.
		if ( preg_match( '/^```[a-zA-Z]*\s*\n(.*)\n```$/s', $html, $matches ) ) {
			$html = trim( $matches[1] );
		}

		// A full document: keep only what is inside <body>.
		if ( preg_match( '/<body[^>]*>(.*)<\/body>/is', $html, $matches ) ) {
			$html = trim( $matches[1] );
		}

		// wp_kses_post() drops these tags but keeps their text; drop it too.
		$html = (string) preg_replace( '#<(script|style)\b[^>]*>.*?</\1\s*>#is', '', $html );

		// No tags at all: turn blank-line-separated text into paragraphs.
		if ( wp_strip_all_tags( $html ) === $html ) {
			$html = wpautop( esc_html( $html ) );
		}

		return trim( wp_kses_post( $html ) );
	}
}
