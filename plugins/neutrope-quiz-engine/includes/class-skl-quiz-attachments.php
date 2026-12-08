<?php
/**
 * Images held as media library attachments.
 *
 * A question can point at an image by attachment ID instead of by URL. The ID
 * is resolved to a URL when the quiz data is built, so a site that moves or
 * renames a file, or serves it from somewhere else, keeps working.
 *
 * **An ID that cannot be used does not fall back to the URL field.** Falling
 * back would quietly serve an image the site has taken down, which is the
 * opposite of what an operator asked for by taking it down. The slot is left
 * empty instead and reported, so the site can drop the question with
 * `ntqengine_skip_question` when the picture is what the question is about.
 *
 * Alternative text and credits are never read from the attachment. The one on
 * the attachment was written for the media library, where naming the subject
 * is the point; in a quiz that same sentence can give the answer away. The
 * question's own fields are the only source, and nothing is generated.
 *
 * @package Neutrope\QuizEngine
 */

namespace Neutrope\QuizEngine;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Resolves attachment IDs to image URLs.
 */
class Attachments {

	/**
	 * Meta key for the question image attachment ID.
	 */
	const QUESTION_ID = 'ql_question_image_id';

	/**
	 * Meta key for the explanation image attachment ID.
	 */
	const EXPLANATION_ID = 'ql_explanation_image_id';

	/**
	 * Meta key for the per-choice attachment IDs, keyed `choice_1`..`choice_N`.
	 */
	const CHOICE_IDS = 'ql_choice_image_ids';

	/**
	 * Set meta key holding the image size to serve.
	 */
	const SIZE_META = 'ql_set_image_size';

	/**
	 * Image size used when a set has not chosen one.
	 */
	const DEFAULT_SIZE = 'large';

	/**
	 * Decides what one image slot resolves to.
	 *
	 * Kept free of WordPress calls so the rule itself can be read and tested on
	 * its own. The caller supplies what it found.
	 *
	 * @param int         $attachment_id Attachment ID stored on the question, zero when none.
	 * @param bool        $usable        Whether that attachment exists, is an image and may be shown.
	 * @param string      $resolved_url  URL resolved from the attachment, empty when it could not be.
	 * @param string      $fallback_url  URL stored on the question itself.
	 * @return array{url:string,unavailable:bool}
	 */
	public static function decide( $attachment_id, $usable, $resolved_url, $fallback_url ) {
		$attachment_id = (int) $attachment_id;
		$fallback_url  = trim( (string) $fallback_url );

		// 添付IDを入れていない問題は、これまでどおり URL だけを見る。
		if ( $attachment_id <= 0 ) {
			return array(
				'url'         => $fallback_url,
				'unavailable' => false,
			);
		}

		$resolved_url = trim( (string) $resolved_url );
		if ( $usable && '' !== $resolved_url ) {
			return array(
				'url'         => $resolved_url,
				'unavailable' => false,
			);
		}

		// **URL へ戻さない。** 使えない添付を指している事実をそのまま伝える。
		return array(
			'url'         => '',
			'unavailable' => true,
		);
	}

	/**
	 * Tells whether an attachment may be shown on the front end.
	 *
	 * Follows WordPress's own view of an attachment rather than a bare
	 * "is it published" test: an attachment stored as `inherit` takes the
	 * status of the post it is attached to, so one attached to a draft is not
	 * public, while an unattached one is.
	 *
	 * @param int $attachment_id Attachment ID.
	 * @return bool
	 */
	public static function is_usable( $attachment_id ) {
		$attachment_id = (int) $attachment_id;
		if ( $attachment_id <= 0 ) {
			return false;
		}

		$post = get_post( $attachment_id );
		if ( ! $post || 'attachment' !== $post->post_type ) {
			return false;
		}

		if ( ! wp_attachment_is_image( $attachment_id ) ) {
			return false;
		}

		return is_post_publicly_viewable( $post );
	}

	/**
	 * Sanitizes a stored image size name.
	 *
	 * @param mixed $raw Stored or submitted value.
	 * @return string
	 */
	public static function image_size( $raw ) {
		$raw = is_string( $raw ) ? trim( $raw ) : '';
		if ( '' === $raw ) {
			return self::DEFAULT_SIZE;
		}

		$allowed = self::size_choices();

		return in_array( $raw, $allowed, true ) ? $raw : self::DEFAULT_SIZE;
	}

	/**
	 * Lists the image sizes a set may choose.
	 *
	 * @return array<int,string>
	 */
	public static function size_choices() {
		$sizes = get_intermediate_image_sizes();
		$sizes = is_array( $sizes ) ? array_values( array_filter( array_map( 'strval', $sizes ) ) ) : array();
		$sizes[] = 'full';
		if ( ! in_array( self::DEFAULT_SIZE, $sizes, true ) ) {
			$sizes[] = self::DEFAULT_SIZE;
		}

		return array_values( array_unique( $sizes ) );
	}

	/**
	 * Resolves one image slot to a URL.
	 *
	 * @param int    $attachment_id Attachment ID stored on the question.
	 * @param string $fallback_url  URL stored on the question itself.
	 * @param string $size          Image size to serve.
	 * @param string $slot          Which image this is: question, explanation or choice_N.
	 * @param int    $post_id       Question post ID.
	 * @return array{url:string,unavailable:bool}
	 */
	public static function resolve( $attachment_id, $fallback_url, $size, $slot, $post_id ) {
		/**
		 * Filter the attachment ID used for one image slot.
		 *
		 * A multilingual site can return the ID of the translated attachment
		 * here. The plugin does no translation of its own.
		 *
		 * @param int    $attachment_id Attachment ID stored on the question.
		 * @param string $slot          question, explanation or choice_N.
		 * @param int    $post_id       Question post ID.
		 */
		$attachment_id = (int) apply_filters( 'ntqengine_attachment_id', (int) $attachment_id, (string) $slot, (int) $post_id );

		if ( $attachment_id <= 0 ) {
			return self::decide( 0, false, '', $fallback_url );
		}

		/**
		 * Filter the image size used for one image slot.
		 *
		 * @param string $size    Size name.
		 * @param string $slot    question, explanation or choice_N.
		 * @param int    $post_id Question post ID.
		 */
		$size = (string) apply_filters( 'ntqengine_attachment_image_size', (string) $size, (string) $slot, (int) $post_id );

		$usable = self::is_usable( $attachment_id );
		$url    = '';
		if ( $usable ) {
			$src = wp_get_attachment_image_url( $attachment_id, $size );
			$url = is_string( $src ) ? $src : '';
		}

		return self::decide( $attachment_id, $usable, $url, $fallback_url );
	}

	/**
	 * Reads the per-choice attachment IDs.
	 *
	 * @param int $post_id Question post ID.
	 * @return array<string,int>
	 */
	public static function choice_ids( $post_id ) {
		$stored = get_post_meta( (int) $post_id, self::CHOICE_IDS, true );
		$stored = is_array( $stored ) ? $stored : array();

		$ids = array();
		foreach ( $stored as $key => $value ) {
			if ( is_string( $key ) && 1 === preg_match( '/\Achoice_[1-9][0-9]*\z/D', $key ) ) {
				$ids[ $key ] = max( 0, (int) $value );
			}
		}

		return $ids;
	}
}
