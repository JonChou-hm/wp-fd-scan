<?php
/**
 * Choice images for photo-style questions.
 *
 * A choice can carry an image alongside, or instead of, its text. The image
 * URL and its alternative text are kept in their own meta arrays rather than
 * inside the choice string, because the choice string is reused verbatim as
 * the recorded answer and in the review sheet. Markup placed in the string
 * would leak into both.
 *
 * This class only assembles the list. Rendering, escaping and rights checks
 * happen elsewhere.
 *
 * The meta arrays are keyed `choice_1`..`choice_N`, the same keys as the choice
 * text, so a later field for one more piece of per-choice data — a source
 * credit, for instance — is another array with the same keys rather than a
 * change to this one.
 *
 * @package Neutrope\QuizEngine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Builds the ordered choice list, with each choice's image.
 */
class ChoiceImages {

	/**
	 * Meta key holding the per-choice image URLs.
	 */
	const URL_META = 'ql_choice_image_urls';

	/**
	 * Meta key holding the per-choice image alternative texts.
	 */
	const ALT_META = 'ql_choice_image_alts';

	/**
	 * Collects choice_1..choice_N into an ordered list.
	 *
	 * A choice counts as present when it has text **or** an image URL, so a
	 * picture-only choice is not dropped. Entries keep their order, which is
	 * what `ql_correct` indexes into.
	 *
	 * @param array $choices Choice text, keyed `choice_1`..`choice_N`.
	 * @param array $urls    Image URLs, keyed the same way.
	 * @param array $alts    Image alternative texts, keyed the same way.
	 * @param int   $max     Highest choice number to look at.
	 * @return array<int,array{text:string,image_url:string,image_alt:string}>
	 */
	public static function collect( $choices, $urls, $alts, $max ) {
		$choices = is_array( $choices ) ? $choices : array();
		$urls    = is_array( $urls ) ? $urls : array();
		$alts    = is_array( $alts ) ? $alts : array();
		$max     = (int) $max;

		$list = array();
		for ( $i = 1; $i <= $max; $i++ ) {
			$key = 'choice_' . $i;

			$text = array_key_exists( $key, $choices ) ? (string) $choices[ $key ] : '';
			$url  = array_key_exists( $key, $urls ) ? trim( (string) $urls[ $key ] ) : '';
			$alt  = array_key_exists( $key, $alts ) ? (string) $alts[ $key ] : '';

			if ( '' === trim( $text ) && '' === $url ) {
				continue;
			}

			$list[] = array(
				'text'      => $text,
				'image_url' => $url,
				'image_alt' => $alt,
			);
		}

		return $list;
	}

	/**
	 * Picks the text that stands for a choice in records and the review sheet.
	 *
	 * A picture-only choice has no text of its own, so its alternative text is
	 * used. The result is never null, because the recorded answer, the
	 * completion event and Pro's history all read it as a string.
	 *
	 * @param array $choice One entry from collect().
	 * @return string
	 */
	public static function label( $choice ) {
		if ( ! is_array( $choice ) ) {
			return '';
		}

		$text = isset( $choice['text'] ) ? (string) $choice['text'] : '';
		if ( '' !== trim( $text ) ) {
			return $text;
		}

		return isset( $choice['image_alt'] ) ? (string) $choice['image_alt'] : '';
	}

	/**
	 * Tells whether any choice in the list carries an image.
	 *
	 * Used to keep the payload identical to the previous one when no choice
	 * has an image, so sites that do not use the feature see no change.
	 *
	 * @param array $list Result of collect().
	 * @return bool
	 */
	public static function has_any_image( $list ) {
		foreach ( (array) $list as $choice ) {
			if ( is_array( $choice ) && '' !== trim( (string) ( $choice['image_url'] ?? '' ) ) ) {
				return true;
			}
		}

		return false;
	}
}
