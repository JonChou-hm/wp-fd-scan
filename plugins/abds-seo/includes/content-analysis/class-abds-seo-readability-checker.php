<?php
/**
 * Pure-PHP readability heuristics (sentence/paragraph length). No WP
 * function calls, so it is unit testable in isolation from WordPress.
 *
 * Works for both Ukrainian and English text since it relies only on
 * Unicode-aware whitespace/punctuation splitting, not language-specific
 * dictionaries.
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Scores text readability from sentence and paragraph length.
 */
class ABDS_SEO_Readability_Checker {

	const LONG_SENTENCE_WORD_THRESHOLD  = 25;
	const LONG_PARAGRAPH_WORD_THRESHOLD = 150;

	/**
	 * Analyzes readability of the given text.
	 *
	 * @param string $html_or_text Post content, HTML or plain text.
	 * @return array{score:int, avg_sentence_length:float, long_sentences:int, long_paragraphs:int, issues:array<int,string>}
	 */
	public function analyze( string $html_or_text ): array {
		$plain = $this->strip_html( $html_or_text );

		$sentence_lengths  = array_map( array( $this, 'word_count' ), $this->split_sentences( $plain ) );
		$paragraph_lengths = array_map( array( $this, 'word_count' ), $this->split_paragraphs( $html_or_text ) );

		$long_sentences  = count( array_filter( $sentence_lengths, fn( $len ) => $len > self::LONG_SENTENCE_WORD_THRESHOLD ) );
		$long_paragraphs = count( array_filter( $paragraph_lengths, fn( $len ) => $len > self::LONG_PARAGRAPH_WORD_THRESHOLD ) );

		$avg_sentence_length = $sentence_lengths ? array_sum( $sentence_lengths ) / count( $sentence_lengths ) : 0.0;

		$issues = array();
		if ( $long_sentences > 0 ) {
			$issues[] = 'long_sentences';
		}
		if ( $long_paragraphs > 0 ) {
			$issues[] = 'long_paragraphs';
		}

		$score  = 100;
		$score -= min( 40, $long_sentences * 5 );
		$score -= min( 30, $long_paragraphs * 10 );
		$score  = max( 0, $score );

		return array(
			'score'               => $score,
			'avg_sentence_length' => round( $avg_sentence_length, 1 ),
			'long_sentences'      => $long_sentences,
			'long_paragraphs'     => $long_paragraphs,
			'issues'              => $issues,
		);
	}

	/**
	 * Splits plain text into sentences on sentence-ending punctuation.
	 *
	 * @param string $text Plain text (no HTML).
	 * @return string[] Sentences.
	 */
	protected function split_sentences( string $text ): array {
		if ( '' === $text ) {
			return array();
		}

		$parts = preg_split( '/(?<=[.!?…])\s+/u', $text );

		return array_values( array_filter( array_map( 'trim', $parts ) ) );
	}

	/**
	 * Splits HTML into paragraphs, using <p> tags when present and falling
	 * back to blank-line splitting otherwise.
	 *
	 * @param string $html Post content, HTML or plain text.
	 * @return string[] Paragraph contents.
	 */
	protected function split_paragraphs( string $html ): array {
		if ( preg_match_all( '/<p[^>]*>(.*?)<\/p>/is', $html, $matches ) && ! empty( $matches[1] ) ) {
			return $matches[1];
		}

		return array_values( array_filter( array_map( 'trim', preg_split( '/\n\s*\n/', $html ) ) ) );
	}

	/**
	 * Unicode-safe word count for a fragment of text.
	 *
	 * @param string $text Text (may contain HTML) to count words in.
	 * @return int Number of whitespace-separated tokens.
	 */
	protected function word_count( string $text ): int {
		$text = $this->strip_html( $text );

		if ( '' === $text ) {
			return 0;
		}

		return count( preg_split( '/\s+/u', $text ) );
	}

	/**
	 * Strips HTML down to plain, whitespace-normalized text.
	 *
	 * Tags are replaced with a single space, not removed outright — removing
	 * them outright (as bare strip_tags() does) glues adjacent block-level
	 * text together with no separator, e.g. "...word.</p><p>Next..." becomes
	 * "...word.Next..." with no space after the period. That silently merges
	 * what should be separate sentences/paragraphs into one run-on sentence
	 * for split_sentences() (which splits on whitespace *following*
	 * sentence-ending punctuation), undercounting long sentences whenever
	 * paragraphs are back-to-back with no whitespace between them.
	 * <script>/<style> blocks are dropped including their content first —
	 * their code shouldn't be counted as prose at all, the way
	 * wp_strip_all_tags() does. Reimplemented locally rather than calling
	 * wp_strip_all_tags() directly to keep this class free of WordPress
	 * function calls (see the file docblock: it's unit tested without
	 * bootstrapping WP).
	 *
	 * @param string $text Text that may contain HTML.
	 * @return string Plain text, tags replaced with spaces, whitespace collapsed and trimmed.
	 */
	protected function strip_html( string $text ): string {
		$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', ' ', $text );
		$text = (string) preg_replace( '/<[^>]*>/', ' ', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}
}
