<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class WGBP_Content_Generator {

	private static $instance = null;

	private $options;

	public static function get_instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	private function __construct() {
		$this->options = get_option( 'wgbp_settings', array() );
	}

	public function refresh_options() {
		$this->options = get_option( 'wgbp_settings', array() );
	}

	/**
	 * Generate a blog post for a given topic.
	 *
	 * @param string $topic The topic title.
	 * @return array|WP_Error Array with 'title' and 'content' keys, or WP_Error.
	 */
	public function generate_blog_post( $topic ) {
		$this->refresh_options();

		if ( ! WGBP_AI::has_key( $this->options ) ) {
			return new WP_Error(
				'no_api_key',
				sprintf(
					/* translators: %s: AI service name (OpenAI or Google Gemini) */
					__( 'The %s API key is not set. Add it in Settings → AI & Writing.', 'webgears-ai-blog-publisher' ),
					WGBP_AI::provider_name( WGBP_AI::provider( $this->options ) )
				)
			);
		}

		$max_tokens    = intval( $this->options['max_tokens'] ?? 4000 );
		$temperature   = floatval( $this->options['temperature'] ?? 0.7 );
		$system_prompt = $this->options['system_prompt'] ?? 'You are a professional SEO blog writer. Write detailed, engaging blog posts with proper HTML formatting.';

		$user_prompt = sprintf(
			/* translators: %s: blog topic */
			__( 'Write a comprehensive, SEO-optimized blog post about: %s

Format your response as JSON with these exact keys:
{
  "title": "Your SEO-optimized post title here",
  "content": "Full HTML post content here"
}

The content should use H2 and H3 subheadings, bullet points, and well-structured paragraphs. Do not include the title in the content.', 'webgears-ai-blog-publisher' ),
			$topic
		);

		$result = WGBP_AI::complete(
			$system_prompt,
			$user_prompt,
			array(
				'max_tokens'  => $max_tokens,
				// Thinking models (GPT-5, o-series, Gemini) spend part of the budget before writing.
				'min_tokens'  => 8000,
				'temperature' => $temperature,
				'json_object' => true,
				'json_schema' => array(
					'type'       => 'OBJECT',
					'properties' => array(
						'title'   => array( 'type' => 'STRING' ),
						'content' => array( 'type' => 'STRING' ),
					),
					'required'   => array( 'title', 'content' ),
				),
			),
			$this->options
		);

		if ( is_wp_error( $result ) ) {
			return $result;
		}

		if ( $result['truncated'] ) {
			return new WP_Error(
				'response_truncated',
				__( 'The AI response was cut off before the post was finished. Raise "Maximum tokens" in Settings → AI & Writing → Advanced and try again.', 'webgears-ai-blog-publisher' )
			);
		}

		$cleaned = $this->clean_ai_response( $result['content'] );

		if ( '' === $cleaned ) {
			return new WP_Error( 'empty_response', __( 'The AI returned an empty response. Try again or choose another model.', 'webgears-ai-blog-publisher' ) );
		}

		$parsed = json_decode( $cleaned, true );
		if ( is_array( $parsed ) && isset( $parsed[0] ) && is_array( $parsed[0] ) ) {
			$parsed = $parsed[0]; // Some models wrap the object in a list.
		}

		if ( json_last_error() !== JSON_ERROR_NONE || empty( $parsed['title'] ) || empty( $parsed['content'] ) ) {
			// Broken JSON must never end up as the post body.
			if ( preg_match( '/^[\[{]/', $cleaned ) ) {
				return new WP_Error( 'invalid_response', __( 'The AI returned an incomplete response. Please try again.', 'webgears-ai-blog-publisher' ) );
			}
			$title   = $topic;
			$content = $cleaned;
		} else {
			$title   = $parsed['title'];
			$content = $parsed['content'];
		}

		return array(
			'title'   => sanitize_text_field( $title ),
			'content' => wp_kses_post( self::maybe_markdown_to_html( $content ) ),
		);
	}

	/**
	 * Some models answer in Markdown although HTML was asked for. Convert it when the
	 * text has no HTML blocks at all; real HTML is left untouched.
	 *
	 * @param string $content Post body.
	 * @return string
	 */
	public static function maybe_markdown_to_html( $content ) {
		$content = trim( (string) $content );
		if ( '' === $content || preg_match( '/<(p|h[1-6]|ul|ol|li|table|blockquote|div|br)\b/i', $content ) ) {
			return $content;
		}

		$lines = explode( "\n", str_replace( array( "\r\n", "\r" ), "\n", $content ) );
		$html  = array();
		$para  = array();
		$list  = '';

		foreach ( $lines as $line ) {
			$line = trim( $line );
			$type = '';
			$m    = array();

			if ( '' !== $line && preg_match( '/^(#{1,6})\s+(.+?)\s*#*$/', $line, $m ) ) {
				$type = 'heading';
			} elseif ( '' !== $line && preg_match( '/^[-*+]\s+(.+)$/', $line, $m ) ) {
				$type = 'ul';
			} elseif ( '' !== $line && preg_match( '/^\d+[.)]\s+(.+)$/', $line, $m ) ) {
				$type = 'ol';
			}

			// A blank line, a heading or a list item ends the current paragraph.
			if ( ( '' === $line || '' !== $type ) && $para ) {
				$html[] = '<p>' . implode( ' ', $para ) . '</p>';
				$para   = array();
			}
			// Anything but an item of the same list ends the current list.
			if ( $list && $type !== $list ) {
				$html[] = '</' . $list . '>';
				$list   = '';
			}

			if ( '' === $line ) {
				continue;
			}
			if ( 'heading' === $type ) {
				// "#" and "##" become H2 (the post title is the H1), "###" H3, deeper H4.
				$level  = min( 4, max( 2, strlen( $m[1] ) ) );
				$html[] = '<h' . $level . '>' . self::markdown_inline( $m[2] ) . '</h' . $level . '>';
			} elseif ( '' !== $type ) {
				if ( ! $list ) {
					$html[] = '<' . $type . '>';
					$list   = $type;
				}
				$html[] = '<li>' . self::markdown_inline( $m[1] ) . '</li>';
			} else {
				$para[] = self::markdown_inline( $line );
			}
		}

		if ( $para ) {
			$html[] = '<p>' . implode( ' ', $para ) . '</p>';
		}
		if ( $list ) {
			$html[] = '</' . $list . '>';
		}

		return implode( "\n", $html );
	}

	/**
	 * Bold, italic and links inside one line of Markdown. Links keep only their text,
	 * so made-up addresses never end up in a post.
	 *
	 * @param string $text One line.
	 * @return string
	 */
	private static function markdown_inline( $text ) {
		$text = preg_replace( '/\*\*(.+?)\*\*/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/__(.+?)__/', '<strong>$1</strong>', $text );
		$text = preg_replace( '/(?<![\*\w])\*(?!\s)(.+?)(?<!\s)\*(?![\*\w])/', '<em>$1</em>', $text );
		$text = preg_replace( '/\[([^\]]+)\]\([^)]*\)/', '$1', $text );
		return $text;
	}

	/**
	 * Strip markdown fences from AI response.
	 *
	 * @param string $response Raw AI response text.
	 * @return string Cleaned response.
	 */
	public function clean_ai_response( $response ) {
		$response = trim( $response );
		$response = preg_replace( '/^```(?:json)?\s*/i', '', $response );
		$response = preg_replace( '/\s*```$/i', '', $response );
		return trim( $response );
	}

	/**
	 * Build the token / temperature part of a Chat Completions request for the given model.
	 * GPT-5 and o-series models reject max_tokens and temperature, and spend part of the
	 * budget on hidden reasoning, so they get max_completion_tokens with a minimum budget.
	 * Public so the Pro add-on can build its requests the same way.
	 *
	 * @param string $model       Model identifier.
	 * @param int    $max_tokens  Requested output budget.
	 * @param float  $temperature Temperature for models that support it.
	 * @param int    $min_tokens  Minimum budget for reasoning models (0 = no minimum).
	 * @return array
	 */
	public static function get_token_params( $model, $max_tokens, $temperature = 0.7, $min_tokens = 0 ) {
		if ( self::is_reasoning_model( $model ) ) {
			return array( 'max_completion_tokens' => max( intval( $max_tokens ), intval( $min_tokens ) ) );
		}

		return array(
			'max_tokens'  => intval( $max_tokens ),
			'temperature' => floatval( $temperature ),
		);
	}

	/**
	 * Check if the given model is a reasoning model (o-series or GPT-5 family).
	 *
	 * @param string $model Model identifier.
	 * @return bool
	 */
	public static function is_reasoning_model( $model ) {
		$reasoning_prefixes = array( 'o1', 'o2', 'o3', 'o4', 'gpt-5' );
		foreach ( $reasoning_prefixes as $prefix ) {
			if ( strpos( $model, $prefix ) === 0 ) {
				return true;
			}
		}
		return false;
	}
}
