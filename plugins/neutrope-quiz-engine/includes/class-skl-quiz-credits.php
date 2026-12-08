<?php
/**
 * Image credits.
 *
 * A credit is the text a site must display for an image, plus an optional link
 * to the licence or the source page. The site decides what the text says and
 * whether a licence requires it; this class only carries the text and the link
 * and says where they may be shown.
 *
 * The text is kept apart from the link so that the anchor is built by the
 * plugin and escaped on output. A credit string is never allowed to carry
 * markup of its own.
 *
 * Credits belong to the display, not to the attempt: they are never added to
 * the recorded answers.
 *
 * @package Neutrope\QuizEngine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Collects and sanitizes image credits.
 */
class Credits {

	/**
	 * Meta key for the question image credit text.
	 */
	const QUESTION_TEXT = 'ql_question_image_credit';

	/**
	 * Meta key for the question image credit link.
	 */
	const QUESTION_URL = 'ql_question_image_credit_url';

	/**
	 * Meta key for the explanation image credit text.
	 */
	const EXPLANATION_TEXT = 'ql_explanation_image_credit';

	/**
	 * Meta key for the explanation image credit link.
	 */
	const EXPLANATION_URL = 'ql_explanation_image_credit_url';

	/**
	 * Meta key for the per-choice credit texts, keyed `choice_1`..`choice_N`.
	 */
	const CHOICE_TEXT = 'ql_choice_image_credits';

	/**
	 * Meta key for the per-choice credit links, keyed the same way.
	 */
	const CHOICE_URL = 'ql_choice_image_credit_urls';

	/**
	 * Set meta key holding where credits may be shown.
	 */
	const DISPLAY_META = 'ql_set_credit_display';

	/**
	 * Where credits may be shown.
	 *
	 * figure       the credit sits under its own image
	 * after_answer no credit is shown while answering; they are listed with
	 *              the explanation and in the review sheet
	 * off          the quiz shows no credit; the site displays them itself,
	 *              from the quiz data or from for_set()
	 */
	const DISPLAY_MODES = array( 'figure', 'after_answer', 'off' );

	/**
	 * Default display mode.
	 */
	const DEFAULT_DISPLAY = 'figure';

	/**
	 * Sanitizes one display mode.
	 *
	 * @param mixed $raw Stored or submitted value.
	 * @return string
	 */
	public static function display_mode( $raw ) {
		$raw = is_string( $raw ) ? $raw : '';
		return in_array( $raw, self::DISPLAY_MODES, true ) ? $raw : self::DEFAULT_DISPLAY;
	}

	/**
	 * Builds one credit from a text and a link.
	 *
	 * The text is what gets displayed, so a link on its own is not a credit:
	 * there would be nothing to show. Returns null when there is no text.
	 *
	 * @param mixed $text Credit text.
	 * @param mixed $url  Licence or source URL.
	 * @return array{text:string,url:string}|null
	 */
	public static function pair( $text, $url ) {
		$text = sanitize_text_field( (string) $text );
		if ( '' === trim( $text ) ) {
			return null;
		}

		return array(
			'text' => $text,
			// JSON の値なので HTML entity 化しない。href は JS 側で escHtml()
			// を通す（画像URLと同じ扱い）。
			'url'  => esc_url_raw( trim( (string) $url ) ),
		);
	}

	/**
	 * Reads one post's question image credit.
	 *
	 * @param int $post_id Question post ID.
	 * @return array{text:string,url:string}|null
	 */
	public static function question( $post_id ) {
		return self::pair(
			get_post_meta( (int) $post_id, self::QUESTION_TEXT, true ),
			get_post_meta( (int) $post_id, self::QUESTION_URL, true )
		);
	}

	/**
	 * Reads one post's explanation image credit.
	 *
	 * @param int $post_id Question post ID.
	 * @return array{text:string,url:string}|null
	 */
	public static function explanation( $post_id ) {
		return self::pair(
			get_post_meta( (int) $post_id, self::EXPLANATION_TEXT, true ),
			get_post_meta( (int) $post_id, self::EXPLANATION_URL, true )
		);
	}

	/**
	 * Builds the per-choice credits in the order ChoiceImages::collect() used.
	 *
	 * @param array $choices Choice text, keyed `choice_1`..`choice_N`.
	 * @param array $texts   Credit texts, keyed the same way.
	 * @param array $urls    Credit links, keyed the same way.
	 * @param int   $max     Highest choice number to look at.
	 * @return array<int,array{text:string,url:string}|null>
	 */
	public static function for_choices( $choices, $texts, $urls, $max ) {
		$choices = is_array( $choices ) ? $choices : array();
		$texts   = is_array( $texts ) ? $texts : array();
		$urls    = is_array( $urls ) ? $urls : array();

		$list = array();
		for ( $i = 1; $i <= (int) $max; $i++ ) {
			$key = 'choice_' . $i;
			if ( ! array_key_exists( $key, $choices ) ) {
				continue;
			}
			$list[ $key ] = self::pair(
				array_key_exists( $key, $texts ) ? $texts[ $key ] : '',
				array_key_exists( $key, $urls ) ? $urls[ $key ] : ''
			);
		}

		return $list;
	}

	/**
	 * Tells whether a list holds at least one credit.
	 *
	 * Used to keep the quiz data identical to the previous one when a site
	 * enters no credit at all.
	 *
	 * @param array $list Credits, with nulls for the entries that have none.
	 * @return bool
	 */
	public static function has_any( $list ) {
		foreach ( (array) $list as $credit ) {
			if ( is_array( $credit ) && '' !== trim( (string) ( $credit['text'] ?? '' ) ) ) {
				return true;
			}
		}

		return false;
	}

	/**
	 * Lists every credit a quiz set would display, for a standing credits
	 * section or a separate list page.
	 *
	 * Reads published questions in the set's certifications and bank, the same
	 * membership the runtime uses, but without the per-attempt selection: the
	 * result covers every question the set can ask, not one attempt's draw.
	 * Entries keep no answer information.
	 *
	 * @param int $set_id Quiz set post ID.
	 * @return array<int,array{question_id:int,question_title:string,source:string,text:string,url:string}>
	 */
	public static function for_set( $set_id ) {
		$set_id = (int) $set_id;
		$set    = get_post( $set_id );
		if ( ! $set || 'ntqengine_quiz_set' !== $set->post_type ) {
			return array();
		}

		$cert_ids = wp_get_object_terms( $set_id, 'ntqengine_cert', array( 'fields' => 'ids' ) );
		if ( is_wp_error( $cert_ids ) || ! $cert_ids ) {
			return array();
		}

		$tax_query = array(
			array(
				'taxonomy' => 'ntqengine_cert',
				'field'    => 'term_id',
				'terms'    => array_map( 'intval', $cert_ids ),
			),
		);

		$bank = (string) get_post_meta( $set_id, 'ql_set_question_bank', true );
		if ( '' !== trim( $bank ) ) {
			$tax_query[] = array(
				'taxonomy' => 'ntqengine_bank',
				'field'    => 'slug',
				'terms'    => array( $bank ),
			);
		}
		if ( count( $tax_query ) > 1 ) {
			$tax_query['relation'] = 'AND';
		}

		$question_ids = get_posts(
			array(
				'post_type'              => 'ntqengine_question',
				'post_status'            => 'publish',
				'posts_per_page'         => -1,
				'fields'                 => 'ids',
				'orderby'                => 'ID',
				'order'                  => 'ASC',
				'tax_query'              => $tax_query, // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query
				'no_found_rows'          => true,
				'update_post_term_cache' => false,
			)
		);

		$rows = array();
		foreach ( $question_ids as $question_id ) {
			$question_id = (int) $question_id;
			$title       = get_the_title( $question_id );

			$found = array( 'question' => self::question( $question_id ) );

			$choice_credits = self::for_choices(
				get_post_meta( $question_id, 'ql_choices', true ),
				get_post_meta( $question_id, self::CHOICE_TEXT, true ),
				get_post_meta( $question_id, self::CHOICE_URL, true ),
				10
			);
			foreach ( $choice_credits as $key => $credit ) {
				$found[ $key ] = $credit;
			}

			$found['explanation'] = self::explanation( $question_id );

			foreach ( $found as $source => $credit ) {
				if ( ! is_array( $credit ) ) {
					continue;
				}
				$rows[] = array(
					'question_id'    => $question_id,
					'question_title' => $title,
					'source'         => (string) $source,
					'text'           => $credit['text'],
					'url'            => $credit['url'],
				);
			}
		}

		/**
		 * Filter the credits collected for one quiz set.
		 *
		 * Sites can use this to add credits held outside the question meta, or
		 * to drop ones they display elsewhere.
		 *
		 * @param array $rows   Collected credits.
		 * @param int   $set_id Quiz set post ID.
		 */
		return apply_filters( 'ntqengine_set_credits', $rows, $set_id );
	}
}
