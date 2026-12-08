<?php
/**
 * Shared reaction to TagDuck API errors (spec §6).
 *
 * @package TagDuck
 */

namespace TagDuck\Api;

use TagDuck\Options;
use TagDuck\Version\ClientStatus;

defined( 'ABSPATH' ) || exit;

/**
 * Two jobs:
 * 1. Global side effects (rejected-key flag, blocked flag), used by every
 *    caller of the API (Test connection now, background jobs later).
 * 2. Classification: what a background worker should do next. The caller
 *    performs the action; this class only decides.
 */
final class ErrorPolicy {

	/** Global stop: no further API calls until the user fixes it. */
	public const HARD_STOP = 'hard_stop';

	/** Transient problem (network, 5xx, 503 queue_unavailable): retry with backoff 1/2/5/15 min. */
	public const BACKOFF = 'backoff';

	/**
	 * 429: wait `Retry-After` (see ApiError::retry_after()), then retry.
	 * Note: `too_many_open_jobs` may come without a Retry-After header or body
	 * value, so the dispatcher needs its own default wait when retry_after() is null.
	 */
	public const WAIT_RETRY_AFTER = 'wait_retry_after';

	/** Images of this request snapshot get an error; no retry loop (job failed). */
	public const IMAGES_ERROR = 'images_error';

	/** 422 batch_limit_exceeded: retry with a smaller chunk. */
	public const SMALLER_CHUNK = 'smaller_chunk';

	/** Per-image rejection (size, format, unreadable, too small): image skipped with a reason. */
	public const IMAGE_SKIP = 'image_skip';

	/** 409 client_ref_conflict, 404 image_not_found: that image gets an error (the job itself is fine). */
	public const IMAGE_ERROR = 'image_error';

	/** 409 upload_incomplete: re-upload the images that have no file, then submit again. */
	public const REUPLOAD_MISSING = 'reupload_missing';

	/** 409 job_already_submitted: carry on with polling. */
	public const GO_POLL = 'go_poll';

	/** 409 job_canceled: finish the job as canceled. */
	public const FINISH_CANCELED = 'finish_canceled';

	/** 403 feature_not_in_plan: job failed, no retry (show an upgrade hint). */
	public const FEATURE_UNAVAILABLE = 'feature_unavailable';

	/** 402 insufficient_quota: images back to queued, job failed, pause dispatching (manual resume). */
	public const PAUSE_QUOTA = 'pause_quota';

	/** 404 job_not_found / 410 job_expired: unfinished images back to queued (a second failure makes them errors). */
	public const REQUEUE_IMAGES = 'requeue_images';

	/** Anything else (client bug, unexpected 4xx): job failed, no retry. */
	public const JOB_FAILED = 'job_failed';

	/** Stored in `tagduck_key_rejected`: the key / account / site binding cannot be used. */
	public const REJECTING_CODES = array(
		'invalid_api_key',
		'api_key_revoked',
		'account_disabled',
		'site_mismatch',
		'site_header_required',
	);

	/** Codes that only mean "the site binding is wrong" (notice names the canonical site address). */
	public const SITE_CODES = array( 'site_mismatch', 'site_header_required' );

	/**
	 * Persists the global flags for an error.
	 *
	 * @param ApiError $error Error.
	 * @return void
	 */
	public static function apply_side_effects( ApiError $error ): void {
		if ( in_array( $error->code, self::REJECTING_CODES, true ) ) {
			update_option( Options::KEY_REJECTED, $error->code, false );
		}
		if ( 426 === $error->status ) {
			ClientStatus::mark_blocked();
		}
	}

	/**
	 * Applies side effects, then classifies.
	 *
	 * @param ApiError $error Error.
	 * @return string One of the action constants.
	 */
	public static function handle( ApiError $error ): string {
		self::apply_side_effects( $error );

		return self::classify( $error );
	}

	/**
	 * Whether the error stops all API activity.
	 *
	 * @param ApiError $error Error.
	 * @return bool
	 */
	public static function is_hard_stop( ApiError $error ): bool {
		return self::HARD_STOP === self::classify( $error );
	}

	/**
	 * Whether an `invalid_language` error means the stored language list is stale.
	 *
	 * @param ApiError $error Error.
	 * @return bool
	 */
	public static function needs_language_refresh( ApiError $error ): bool {
		return 'invalid_language' === $error->code;
	}

	/**
	 * Decides what a worker should do after this error.
	 *
	 * @param ApiError $error Error.
	 * @return string One of the action constants.
	 */
	public static function classify( ApiError $error ): string {
		$code   = $error->code;
		$status = $error->status;

		// Local file problems (never reached the API).
		if ( ApiError::FILE_UNREADABLE === $code || ApiError::FILE_TOO_LARGE === $code ) {
			return self::IMAGE_SKIP;
		}

		// Global stops first: they win over everything else.
		if ( 426 === $status || 'client_version_unsupported' === $code || 401 === $status || in_array( $code, self::REJECTING_CODES, true ) ) {
			return self::HARD_STOP;
		}
		if ( in_array( $code, array( 'client_header_required', 'unknown_client' ), true ) ) {
			// Plugin bug: every further call would fail the same way.
			return self::HARD_STOP;
		}

		if ( 'queue_unavailable' === $code ) {
			return self::BACKOFF;
		}
		if ( 429 === $status ) {
			return self::WAIT_RETRY_AFTER;
		}
		if ( $error->is_transient() || in_array( $code, array( ApiError::UNEXPECTED_REDIRECT, ApiError::INVALID_RESPONSE ), true ) ) {
			return self::BACKOFF;
		}

		switch ( $code ) {
			case 'invalid_language':
			case 'invalid_field':
			case 'unknown_field':
				return self::IMAGES_ERROR;
			case 'batch_limit_exceeded':
				return self::SMALLER_CHUNK;
			case 'invalid_file':
			case 'image_too_small':
			case 'file_too_large':
			case 'unsupported_format':
				return self::IMAGE_SKIP;
			case 'client_ref_conflict':
			case 'image_not_found':
				// image_not_found is a 404 about one image, not about the job: never requeue the whole job.
				return self::IMAGE_ERROR;
			case 'upload_incomplete':
				return self::REUPLOAD_MISSING;
			case 'job_already_submitted':
				return self::GO_POLL;
			case 'job_canceled':
				return self::FINISH_CANCELED;
			case 'feature_not_in_plan':
				return self::FEATURE_UNAVAILABLE;
			case 'insufficient_quota':
				return self::PAUSE_QUOTA;
			case 'job_not_found':
			case 'job_expired':
				return self::REQUEUE_IMAGES;
		}

		// Status fallbacks for responses without a known code.
		if ( 413 === $status || 415 === $status ) {
			return self::IMAGE_SKIP;
		}
		if ( 404 === $status || 410 === $status ) {
			return self::REQUEUE_IMAGES;
		}
		if ( 402 === $status ) {
			return self::PAUSE_QUOTA;
		}

		return self::JOB_FAILED;
	}
}
