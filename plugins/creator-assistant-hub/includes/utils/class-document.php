<?php
/**
 * Document.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use WP_HTML_Tag_Processor;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Utility methods for HTML parsing and text normalisation.
 */
class Document {
	/**
	 * Returns whether a string contains any HTML tag.
	 *
	 * @param string $text The string to inspect.
	 *
	 * @return bool True if at least one HTML tag is found.
	 */
	public static function contains_html( string $text ): bool {
		$processor = new WP_HTML_Tag_Processor( $text );

		return $processor->next_tag();
	}

	/**
	 * Extracts all readable text from HTML using WP_HTML_Tag_Processor.
	 *
	 * - Strips WordPress shortcodes ([gallery], [embed], etc.)
	 * - Skips the content of non-textual tags (script, style, iframe, etc.)
	 * - Preserves text from every other tag (div, span, p, etc.)
	 * - Returns a clean string ready for embedding or NLP
	 *
	 * Requires WordPress 6.2+.
	 *
	 * @param string $html The HTML string to convert.
	 *
	 * @return string Plain text extracted from the HTML.
	 */
	public static function html_to_text( string $html ): string {
		if ( empty( $html ) ) {
			return '';
		}

		// Strip shortcodes.
		$clean     = strip_shortcodes( $html );
		$processor = new WP_HTML_Tag_Processor( $clean );

		$text      = '';
		$skip_tags = array(
			'SCRIPT',
			'STYLE',
			'NOSCRIPT',
			'IFRAME',
			'OBJECT',
			'EMBED',
			'SVG',
			'CANVAS',
			'META',
			'LINK',
		);

		// Walk all HTML tokens.
		while ( $processor->next_token() ) {
			$token_type = $processor->get_token_type();

			// If it is an opening tag, check whether it should be skipped.
			if ( '#tag' === $token_type ) {
				$tag = strtoupper( $processor->get_token_name() );
				if ( in_array( $tag, $skip_tags, true ) ) {
					// Skip everything up to the closing tag.
					$processor->next_tag( array( 'tag_closers' => 'visit' ) );
					continue;
				}
			}

			// If it is a text node, append it.
			if ( '#text' === $token_type ) {
				$inner_text = $processor->get_modifiable_text();
				if ( ! empty( $inner_text ) ) {
					$text .= ' ' . trim( $inner_text );
				}
			}
		}

		// Normalise whitespace.
		return self::normalize_text( $text );
	}

	/**
	 * Converts HTML to lightweight Markdown, keeping the structure of the
	 * content: headings, paragraphs, lists, blockquotes, code blocks and
	 * tables. Every other tag contributes its text only.
	 *
	 * Used for the text the vectorizers receive. html_to_text() stays the
	 * flat alternative for callers that need a single line of plain text.
	 *
	 * @param string $html The HTML string to convert.
	 *
	 * @return string Markdown extracted from the HTML.
	 */
	public static function html_to_markdown( string $html ): string {
		if ( empty( $html ) ) {
			return '';
		}

		return Html_To_Markdown::convert( strip_shortcodes( $html ) );
	}

	/**
	 * Collapses all whitespace sequences to a single space and trims the result.
	 *
	 * @param string $text The text to normalise.
	 *
	 * @return string Normalised text.
	 */
	public static function normalize_text( string $text ): string {
		return trim( preg_replace( '/\s+/', ' ', $text ) );
	}

	/**
	 * Normalises Markdown without losing its structure.
	 *
	 * Converts Windows line endings and non-breaking spaces, collapses runs of
	 * horizontal whitespace that follow a character (the leading indentation of
	 * nested list items is kept), removes trailing whitespace, keeps at most two
	 * consecutive newlines and trims the result. The content of fenced code
	 * blocks is left untouched: whitespace is meaningful there.
	 *
	 * @param string $text The Markdown text to normalise.
	 *
	 * @return string Normalised Markdown.
	 */
	public static function normalize_markdown( string $text ): string {
		$text = str_replace( array( "\r\n", "\r" ), "\n", $text );

		// Alternating parts: ordinary text at even indexes, fenced blocks at odd
		// ones. A fence is three or more backticks closed by the same number, so
		// a block fenced with four can contain a plain ``` line (see
		// Html_To_Markdown::pre()); splitting on a fixed ``` would pair the
		// wrong delimiters.
		$parts  = array();
		$offset = 0;

		if ( preg_match_all( '/(`{3,}).*?\1/s', $text, $matches, PREG_OFFSET_CAPTURE ) ) {
			foreach ( $matches[0] as $match ) {
				$parts[] = substr( $text, $offset, $match[1] - $offset );
				$parts[] = $match[0];
				$offset  = $match[1] + strlen( $match[0] );
			}
		}

		$parts[] = substr( $text, $offset );

		foreach ( $parts as $index => $part ) {
			if ( 1 === $index % 2 ) {
				continue;
			}

			// A non-breaking space is layout, not content: an empty paragraph
			// from the classic editor is "<p>&nbsp;</p>".
			$part = str_replace( "\xC2\xA0", ' ', $part );
			$part = (string) preg_replace( '/(?<=\S)[ \t]+/', ' ', $part );
			// Trailing whitespace only before a newline: the whitespace before
			// an opening fence (a "> " prefix, a list marker) belongs to its line.
			$part            = (string) preg_replace( '/[ \t]+(?=\n)/', '', $part );
			$parts[ $index ] = (string) preg_replace( '/\n{3,}/', "\n\n", $part );
		}

		return trim( implode( '', $parts ) );
	}

	/**
	 * Joins an array of text parts as separate paragraphs and normalises the
	 * result as Markdown.
	 *
	 * Design decision: parts are joined with a blank line, not a space, so the
	 * structure of each part survives into the text the vectorizers receive.
	 * Joining with a space used to flatten every part into one line.
	 *
	 * @param array $text Array of text strings to join.
	 *
	 * @return string Normalised concatenated text.
	 */
	public static function normalize_array( array $text ): string {
		return self::normalize_markdown( implode( "\n\n", $text ) );
	}
}
