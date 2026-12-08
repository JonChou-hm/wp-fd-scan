<?php
/**
 * Pure string-processing logic for keyword frequency/placement checks.
 * Deliberately has zero WordPress function calls so it can be unit
 * tested without bootstrapping WP (per the brief's quality requirements).
 *
 * @package ABDS_SEO
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Keyword frequency/placement helpers used by ABDS_SEO_Content_Analyzer.
 */
class ABDS_SEO_Keyword_Extractor {

	/**
	 * Lowercases and collapses whitespace for case/whitespace-insensitive comparisons.
	 *
	 * @param string $text Text to normalize.
	 * @return string Normalized text.
	 */
	public function normalize( string $text ): string {
		$text = mb_strtolower( $text, 'UTF-8' );
		$text = (string) preg_replace( '/\s+/u', ' ', $text );
		return trim( $text );
	}

	/**
	 * Unicode-safe word count. str_word_count() is not reliable for
	 * Cyrillic text, so whitespace tokenizing is used instead.
	 *
	 * @param string $text Text (may contain HTML) to count words in.
	 * @return int Number of whitespace-separated tokens.
	 */
	public function word_count( string $text ): int {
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
	 * "...word.Next..." with no space after the period, silently merging
	 * text that should stay separated. <script>/<style> blocks are dropped
	 * including their content first — their code shouldn't be counted as
	 * prose at all, the way wp_strip_all_tags() does. Reimplemented locally
	 * rather than calling wp_strip_all_tags() directly to keep this class
	 * free of WordPress function calls (see the file docblock: it's unit
	 * tested without bootstrapping WP).
	 *
	 * Public because ABDS_SEO_Internal_Links_Service needs the same "prose
	 * a reader actually sees" reduction before counting keyword mentions —
	 * a second implementation would drift from this one's careful handling
	 * of block boundaries and script/style content.
	 *
	 * @param string $text Text that may contain HTML.
	 * @return string Plain text, tags replaced with spaces, whitespace collapsed and trimmed.
	 */
	public function strip_html( string $text ): string {
		$text = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', ' ', $text );
		$text = (string) preg_replace( '/<[^>]*>/', ' ', $text );
		return trim( (string) preg_replace( '/\s+/u', ' ', $text ) );
	}

	/**
	 * Counts case-insensitive occurrences of a keyword within a text.
	 *
	 * @param string $text    Text to search in.
	 * @param string $keyword Keyword (or phrase) to search for.
	 * @return int Number of occurrences; 0 for an empty keyword.
	 */
	public function count_occurrences( string $text, string $keyword ): int {
		if ( '' === trim( $keyword ) ) {
			return 0;
		}

		return substr_count( $this->normalize( $text ), $this->normalize( $keyword ) );
	}

	/**
	 * Whether a keyword appears at least once in a text.
	 *
	 * @param string $haystack Text to search in.
	 * @param string $keyword  Keyword (or phrase) to search for.
	 * @return bool True if found.
	 */
	public function contains( string $haystack, string $keyword ): bool {
		return $this->count_occurrences( $haystack, $keyword ) > 0;
	}

	/**
	 * Keyword density as a percentage of total words, counting each
	 * occurrence as the keyword's own word count (so multi-word keywords
	 * aren't diluted against the single-word total).
	 *
	 * @param string $text    Text to analyze.
	 * @param string $keyword Focus keyword (or phrase).
	 * @return float Density percentage, 0.0-100.0.
	 */
	public function density( string $text, string $keyword ): float {
		$total_words = $this->word_count( $text );

		if ( 0 === $total_words || '' === trim( $keyword ) ) {
			return 0.0;
		}

		$keyword_words = max( 1, $this->word_count( $keyword ) );
		$occurrences   = $this->count_occurrences( $text, $keyword );

		return round( ( $occurrences * $keyword_words / $total_words ) * 100, 2 );
	}

	/**
	 * Returns the first N whitespace-separated words of a text.
	 *
	 * @param string $text Text (may contain HTML).
	 * @param int    $n    Number of words to return.
	 * @return string The first N words, space-joined.
	 */
	public function first_words( string $text, int $n ): string {
		$text  = $this->strip_html( $text );
		$words = '' === $text ? array() : preg_split( '/\s+/u', $text );

		return implode( ' ', array_slice( $words, 0, $n ) );
	}

	/**
	 * Whether a URL slug (hyphen-separated) contains the keyword, allowing
	 * for the keyword's spaces being represented as hyphens in the slug.
	 *
	 * @param string $slug    URL slug to check.
	 * @param string $keyword Focus keyword (or phrase).
	 * @return bool True if the slug contains a hyphenated form of the keyword.
	 */
	public function slug_contains_keyword( string $slug, string $keyword ): bool {
		$keyword = trim( $keyword );

		if ( '' === $keyword ) {
			return false;
		}

		$normalized_keyword = str_replace( ' ', '-', $this->normalize( $keyword ) );
		$normalized_slug    = mb_strtolower( $slug, 'UTF-8' );

		return false !== strpos( $normalized_slug, $normalized_keyword );
	}
}
