<?php
/**
 * AI App Onsite - Shared Response Formatter
 *
 * Provides a single canonical formatting pipeline for AI provider responses.
 * Used by both Free and Premium handler paths so that response rendering is
 * consistent regardless of active provider, model, or license tier.
 *
 * Pipeline: Raw provider text → htmlspecialchars → Markdown→HTML → wp_kses
 *
 * @package AI_App_Onsite
 * @since   1.3.0
 */

if ( ! function_exists( 'ai_app_onsite_format_ai_response_html' ) ) {
	/**
	 * Convert a raw AI response (plain text / Markdown) into safe HTML.
	 *
	 * Supported formatting:
	 *  - Headings          # through ######
	 *  - Bold              **text** and __text__
	 *  - Italic            *text* and _text_
	 *  - Inline code       `code`
	 *  - Bullet lists      - item, * item, • item
	 *  - Ordered lists     1. item, 2) item
	 *  - Nested lists      indented sub-items (one level)
	 *  - Markdown links    [text](https://…)
	 *  - Paragraphs        blank-line separated blocks
	 *  - Pre-existing HTML passed through wp_kses with safe subset
	 *
	 * @param string $text Raw response content from any AI provider.
	 * @return string Sanitised HTML ready for innerHTML / email / PDF.
	 */
	function ai_app_onsite_format_ai_response_html( string $text ): string {
		$text = trim( str_replace( [ "\r\n", "\r" ], "\n", $text ) );
		if ( $text === '' ) {
			return '';
		}

		$allowed_html = ai_app_onsite_get_response_allowed_html();

		// ── If the model already returned HTML, keep the safe subset intact. ──
		if ( $text !== wp_strip_all_tags( $text ) ) {
			return wp_kses( $text, $allowed_html );
		}

		// ── Escape raw text for safe HTML construction. ──
		$escaped = htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );

		// ── Inline Markdown formatting (order matters: bold before italic). ──
		// Bold
		$escaped = preg_replace( '/\*\*(.+?)\*\*/s', '<strong>$1</strong>', $escaped );
		$escaped = preg_replace( '/__(.+?)__/s', '<strong>$1</strong>', $escaped );
		// Italic (look-arounds prevent matching inside bold markers)
		$escaped = preg_replace( '/(?<!\*)\*(?!\*)(.+?)(?<!\*)\*(?!\*)/s', '<em>$1</em>', $escaped );
		$escaped = preg_replace( '/(?<!_)_(?!_)(.+?)(?<!_)_(?!_)/s', '<em>$1</em>', $escaped );
		// Inline code
		$escaped = preg_replace( '/`([^`]+)`/', '<code>$1</code>', $escaped );
		// Markdown links [text](url) – only http/https URLs
		$escaped = preg_replace(
			'/\[([^\]]+)\]\((https?:\/\/[^\s)]+)\)/',
			'<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>',
			$escaped
		);

		// ── Block-level conversion (headings, lists, paragraphs). ──
		$lines      = explode( "\n", $escaped );
		$html_lines = [];
		$list_stack = []; // Tracks nesting: e.g. ['ol', 'ul']

		$close_all = static function () use ( &$html_lines, &$list_stack ) {
			while ( ! empty( $list_stack ) ) {
				$html_lines[] = '</' . array_pop( $list_stack ) . '>';
			}
		};

		foreach ( $lines as $line ) {
			$trimmed = trim( $line );

			// Blank line → close any open lists.
			if ( $trimmed === '' ) {
				$close_all();
				continue;
			}

			// ── Headings ──
			if ( preg_match( '/^(#{1,6})\s+(.+)$/', $trimmed, $hm ) ) {
				$close_all();
				$level        = strlen( $hm[1] );
				$html_lines[] = "<h{$level}>{$hm[2]}</h{$level}>";
				continue;
			}

			// ── Indentation depth (for nested lists). ──
			$indent_chars = 0;
			if ( preg_match( '/^(\s+)/', $line, $im ) ) {
				$indent_chars = strlen( str_replace( "\t", '    ', $im[1] ) );
			}
			$depth             = ( $indent_chars >= 2 ) ? 1 : 0;
			$target_stack_size = $depth + 1;

			// ── Bullet list ──
			if ( preg_match( '/^\s*(?:[-*\x{2022}])\s+(.+)$/u', $line, $bm ) ) {
				// Close deeper nesting
				while ( count( $list_stack ) > $target_stack_size ) {
					$html_lines[] = '</' . array_pop( $list_stack ) . '>';
				}
				// Switch list type if needed at same depth
				if ( count( $list_stack ) === $target_stack_size && end( $list_stack ) !== 'ul' ) {
					$html_lines[] = '</' . array_pop( $list_stack ) . '>';
					$html_lines[] = '<ul>';
					$list_stack[] = 'ul';
				}
				// Open lists to reach target depth
				while ( count( $list_stack ) < $target_stack_size ) {
					$html_lines[] = '<ul>';
					$list_stack[] = 'ul';
				}
				$html_lines[] = '<li>' . trim( $bm[1] ) . '</li>';
				continue;
			}

			// ── Ordered list ──
			if ( preg_match( '/^\s*\d+[.)]\s+(.+)$/', $line, $om ) ) {
				while ( count( $list_stack ) > $target_stack_size ) {
					$html_lines[] = '</' . array_pop( $list_stack ) . '>';
				}
				if ( count( $list_stack ) === $target_stack_size && end( $list_stack ) !== 'ol' ) {
					$html_lines[] = '</' . array_pop( $list_stack ) . '>';
					$html_lines[] = '<ol>';
					$list_stack[] = 'ol';
				}
				while ( count( $list_stack ) < $target_stack_size ) {
					$html_lines[] = '<ol>';
					$list_stack[] = 'ol';
				}
				$html_lines[] = '<li>' . trim( $om[1] ) . '</li>';
				continue;
			}

			// ── Regular text → paragraph ──
			$close_all();
			$html_lines[] = '<p>' . $trimmed . '</p>';
		}

		$close_all();

		return wp_kses( implode( "\n", $html_lines ), $allowed_html );
	}
}

if ( ! function_exists( 'ai_app_onsite_get_response_allowed_html' ) ) {
	/**
	 * Return the wp_kses allowed-HTML array used by the response formatter.
	 *
	 * Centralised so that email, stats, and PDF paths use the same allowlist.
	 *
	 * @return array
	 */
	function ai_app_onsite_get_response_allowed_html(): array {
		return [
			'a'          => [ 'href' => true, 'target' => true, 'rel' => true ],
			'strong'     => [],
			'b'          => [],
			'em'         => [],
			'i'          => [],
			'u'          => [],
			'br'         => [],
			'p'          => [],
			'ul'         => [],
			'ol'         => [],
			'li'         => [],
			'blockquote' => [],
			'h1'         => [],
			'h2'         => [],
			'h3'         => [],
			'h4'         => [],
			'h5'         => [],
			'h6'         => [],
			'code'       => [],
		];
	}
}

if ( ! function_exists( 'ai_app_onsite_apply_anchor_links' ) ) {
	/**
	 * Replace configured anchor-text keywords in HTML with links.
	 *
	 * @param string $html         Formatted HTML string.
	 * @param array  $anchor_texts Array of ['anchor_text' => …, 'link_url' => …].
	 * @return string HTML with anchor links applied.
	 */
	function ai_app_onsite_apply_anchor_links( string $html, array $anchor_texts ): string {
		if ( empty( $anchor_texts ) ) {
			return $html;
		}
		foreach ( $anchor_texts as $map ) {
			if ( empty( $map['anchor_text'] ) || empty( $map['link_url'] ) ) {
				continue;
			}
			$anchor = preg_quote( $map['anchor_text'], '/' );
			$url    = esc_url( $map['link_url'] );

			$html = preg_replace_callback(
				'/' . $anchor . '/i',
				static function ( $matches ) use ( $url ) {
					return '<a href="' . $url . '" target="_blank" rel="noopener noreferrer">' . $matches[0] . '</a>';
				},
				$html
			);
		}
		return $html;
	}
}

if ( ! function_exists( 'ai_app_onsite_truncate_words' ) ) {
	/**
	 * Truncate plain text to a given word count with ellipsis.
	 *
	 * @param string $text       Raw text (tags are stripped internally).
	 * @param int    $word_limit Maximum number of words.
	 * @return string Truncated plain text.
	 */
	function ai_app_onsite_truncate_words( string $text, int $word_limit = 100 ): string {
		$text = wp_strip_all_tags( $text );
		if ( $word_limit < 1 ) {
			return trim( $text );
		}

		$tokens = preg_split( '/(\s+)/u', $text, -1, PREG_SPLIT_DELIM_CAPTURE );
		if ( ! $tokens ) {
			return trim( $text );
		}

		$count  = 0;
		$output = '';
		foreach ( $tokens as $token ) {
			if ( trim( $token ) === '' ) {
				$output .= $token;
				continue;
			}
			$count++;
			if ( $count > $word_limit ) {
				$output = rtrim( $output ) . ' ...';
				break;
			}
			$output .= $token;
		}

		return trim( $output );
	}
}

