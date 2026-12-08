<?php
/**
 * Readable texts for skip reasons and image errors.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Api\ApiError;
use TagDuck\Limits;

defined( 'ABSPATH' ) || exit;

/**
 * Codes are stored in post meta / used in redirect URLs; texts are translated here.
 */
final class Messages {

	public const NOT_IMAGE          = 'not_image';
	public const UNSUPPORTED_FORMAT = 'unsupported_format';
	public const FILE_MISSING       = 'file_missing';
	public const TOO_LARGE          = 'too_large';
	public const ALREADY_QUEUED     = 'already_queued';
	public const NO_PERMISSION      = 'no_permission';
	public const TOO_SMALL          = 'image_too_small';
	public const INVALID_FILE       = 'invalid_file';

	/**
	 * Reasons an image is not queued, as short phrases for "N skipped (reasons)".
	 *
	 * @return array<string,string> code => phrase.
	 */
	public static function skip_reasons(): array {
		return array(
			self::NOT_IMAGE          => __( 'not an image', 'tagduck' ),
			self::UNSUPPORTED_FORMAT => __( 'format not supported (JPEG, PNG, WebP, HEIC and AVIF only)', 'tagduck' ),
			self::FILE_MISSING       => __( 'file not found', 'tagduck' ),
			self::TOO_LARGE          => __( 'too large (over 5 MB)', 'tagduck' ),
			self::ALREADY_QUEUED     => __( 'already queued or being processed', 'tagduck' ),
			self::NO_PERMISSION      => __( 'you may not edit it', 'tagduck' ),
			self::TOO_SMALL          => __( 'too small', 'tagduck' ),
			self::INVALID_FILE       => __( 'file could not be read by TagDuck', 'tagduck' ),
		);
	}

	/**
	 * One skip reason as a phrase ('' for unknown codes).
	 *
	 * @param string $code Reason code.
	 * @return string
	 */
	public static function skip_reason( string $code ): string {
		return self::skip_reasons()[ $code ] ?? '';
	}

	/**
	 * Sentence stored with a skipped image.
	 *
	 * @param string $code Reason code.
	 * @return string
	 */
	public static function skip_message( string $code ): string {
		$phrase = self::skip_reason( $code );

		/* translators: %s: reason, e.g. "file not found". */
		return '' === $phrase ? __( 'Skipped.', 'tagduck' ) : sprintf( __( 'Skipped: %s.', 'tagduck' ), $phrase );
	}

	/**
	 * Readable message for an image TagDuck could not process.
	 *
	 * @param string $code    TagDuck code (`image_unreadable`, `processing_failed`, `moderation_rejected`, `stalled`, ...).
	 * @param string $message Message from TagDuck (used only for unknown codes).
	 * @return string
	 */
	public static function image_error( string $code, string $message = '' ): string {
		switch ( $code ) {
			case 'image_unreadable':
				return __( 'TagDuck could not read this image.', 'tagduck' );
			case 'processing_failed':
				return __( 'TagDuck could not describe this image. Queue it again later.', 'tagduck' );
			case 'moderation_rejected':
				return __( 'TagDuck declined to describe this image (content policy).', 'tagduck' );
			case 'account_disabled':
				return __( 'Your TagDuck account is disabled.', 'tagduck' );
			case 'stalled':
				return __( 'TagDuck did not finish this image in time. Queue it again.', 'tagduck' );
			case 'client_ref_conflict':
				return __( 'TagDuck already holds a different file for this image. Queue it again.', 'tagduck' );
			case 'upload_failed':
				return __( 'The image could not be sent to TagDuck. Queue it again.', 'tagduck' );
			case 'requeue_failed':
				return __( 'TagDuck lost this image twice. Queue it again later.', 'tagduck' );
			case 'invalid_language':
				return __( 'The selected output language is not available at TagDuck. Choose another language in the TagDuck settings and queue the image again.', 'tagduck' );
			case 'invalid_field':
				if ( self::mentions_context( $message ) ) {
					return self::context_too_long( Limits::context() );
				}
				// Fall through: the other fields (keywords) share the generic text.
			case 'unknown_field':
				return '' !== $message
					/* translators: %s: message from TagDuck. */
					? sprintf( __( 'TagDuck rejected the context or keywords: %s', 'tagduck' ), $message )
					: __( 'TagDuck rejected the context or keywords. Check them in the TagDuck settings.', 'tagduck' );
			case 'feature_not_in_plan':
				return __( 'This is not included in your TagDuck plan.', 'tagduck' );
			case 'job_failed':
				return __( 'TagDuck could not process this request. Queue it again later.', 'tagduck' );
		}

		return '' !== $message ? $message : __( 'TagDuck could not describe this image.', 'tagduck' );
	}

	/**
	 * Whether a TagDuck validation message is about the context (`context` or `perImageContext`).
	 *
	 * @param string $message Message from TagDuck.
	 * @return bool
	 */
	public static function mentions_context( string $message ): bool {
		return false !== stripos( $message, 'context' );
	}

	/**
	 * The context is over TagDuck's limit.
	 *
	 * @param int $limit Maximum number of characters.
	 * @return string
	 */
	public static function context_too_long( int $limit ): string {
		return sprintf(
			/* translators: %d: maximum number of characters. */
			__( 'Context is longer than %d characters — shorten it and describe again', 'tagduck' ),
			$limit
		);
	}

	/**
	 * Message for an API error that failed a whole job.
	 *
	 * @param ApiError $error Error.
	 * @return string
	 */
	public static function job_error( ApiError $error ): string {
		return self::image_error( $error->code, sanitize_text_field( $error->message ) );
	}
}
