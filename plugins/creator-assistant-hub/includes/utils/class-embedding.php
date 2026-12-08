<?php
/**
 * Embedding.
 *
 * @package CreatorAssistantHub
 */

declare( strict_types=1 );

namespace CreatorAssistantHub\Utils;

use CreatorAssistantHub\Clients\OpenAi_Client;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Text embedding and chunking utilities built on top of the OpenAI Embeddings API.
 */
class Embedding {

	/**
	 * Generates a vector representation of the given text using the OpenAI embedding functionality.
	 *
	 * @param string $text The input text to be vectorized.
	 *
	 * @return array The vector representation of the provided text.
	 */
	public static function text( string $text ): ?array {
		return OpenAi_Client::embedding( $text );
	}

	/**
	 * Splits a given text into chunks based on the specified word length.
	 * Optionally allows overlapping of words between consecutive chunks
	 * and merges the last chunk if it is too short.
	 *
	 * @param string $text The input text to be split into chunks.
	 * @param int    $chunk_word_length The number of words per chunk (default 200).
	 * @param bool   $overlap_word Whether to allow overlapping of words between chunks (default false).
	 * @param float  $merge_threshold The fraction of chunk_word_length under which the last chunk is merged (default 0.3).
	 *
	 * @return array An array of text chunks, each containing the specified number of words.
	 */
	public static function chunk_text_by_words(
		string $text,
		int $chunk_word_length = 200,
		bool $overlap_word = false,
		float $merge_threshold = 0.3
	): array {

		$overlap_word_length = 0;
		if ( $overlap_word ) {
			$overlap_word_length = self::recommend_overlap_words( $chunk_word_length );
		}

		// Normalise text.
		$text = trim( preg_replace( '/\s+/', ' ', $text ) );
		if ( '' === $text ) {
			return array();
		}

		// Split into words.
		$words       = preg_split( '/\s+/', $text );
		$total_words = count( $words );
		$chunks      = array();

		// Sanitise parameters.
		if ( $chunk_word_length <= 0 ) {
			$chunk_word_length = 100;
		}
		if ( $overlap_word_length < 0 ) {
			$overlap_word_length = 0;
		}
		if ( $overlap_word_length >= $chunk_word_length ) {
			$overlap_word_length = (int) floor( $chunk_word_length / 2 );
		}

		$step = $chunk_word_length - $overlap_word_length;

		// Build chunks.
		for ( $i = 0; $i < $total_words; $i += $step ) {
			$chunk_words = array_slice( $words, $i, $chunk_word_length );
			if ( empty( $chunk_words ) ) {
				continue;
			}
			$chunks[] = implode( ' ', $chunk_words );
		}

		// Merge the last chunk if it is too short.
		if ( count( $chunks ) > 1 ) {
			$last_chunk = end( $chunks );
			$last_len   = str_word_count( $last_chunk );

			if ( $last_len < $chunk_word_length * $merge_threshold ) {
				// Remove any leading overlap from the short chunk.
				$last_words = preg_split( '/\s+/', $last_chunk );
				if ( $overlap_word_length > 0 && $last_len > $overlap_word_length ) {
					$last_words = array_slice( $last_words, $overlap_word_length );
				}

				// Append only the new part.
				$chunks[ count( $chunks ) - 2 ] .= ' ' . implode( ' ', $last_words );
				array_pop( $chunks ); // Remove the last chunk.
			}
		}

		return $chunks;
	}

	/**
	 * Estimates a safe overlap size given a chunk size (in words).
	 *
	 * Uses both a percentage ratio and sentence coverage, with consistent bounds.
	 *
	 * @param int   $chunk_words       Total words in a chunk.
	 * @param float $ratio             Fraction of the chunk to use as overlap (default 20 %).
	 * @param int   $avg_sentence_words Average number of words per sentence.
	 * @param int   $sentences_to_cover Number of sentences the overlap should cover.
	 * @param int   $overlap_min       Minimum overlap in words.
	 * @param int   $overlap_max       Maximum overlap in words.
	 *
	 * @return int Recommended overlap word count.
	 */
	private static function recommend_overlap_words(
		int $chunk_words,
		float $ratio = 0.20,
		int $avg_sentence_words = 22,
		int $sentences_to_cover = 2,
		int $overlap_min = 20,
		int $overlap_max = 80
	): int {
		if ( $chunk_words <= 0 ) {
			$chunk_words = 200;
		}

		// Compute candidates.
		$by_ratio     = intval( $chunk_words * $ratio );
		$by_sentences = $sentences_to_cover * $avg_sentence_words;

		// Take the largest (better boundary coverage).
		$overlap = max( $by_ratio, $by_sentences );

		// Do not exceed a percentage of the chunk size (35 % safety cap).
		$max_by_ratio = intval( $chunk_words * 0.35 );
		$overlap      = min( $overlap, $max_by_ratio );

		// Apply absolute min/max bounds.
		return max( $overlap_min, min( $overlap, $overlap_max ) );
	}
}
