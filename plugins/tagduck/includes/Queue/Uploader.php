<?php
/**
 * `tagduck_upload`: sends the images of one job, then submits it.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Api\ApiError;
use TagDuck\Api\Client;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Db\Job;
use TagDuck\Db\JobRepository;
use TagDuck\Features;
use TagDuck\Library\LibraryQuery;
use TagDuck\Limits;
use TagDuck\Settings;
use TagDuck\Timing;
use TagDuck\Woo\ProductContext;

defined( 'ABSPATH' ) || exit;

/**
 * Time-boxed: starts no new upload once TIME_BOX seconds have passed and
 * re-schedules itself until every image is uploaded. TIME_BOX plus the
 * request timeout of one upload stays within 30 seconds, the usual PHP limit. A pause does not stop it (it finishes the
 * job the dispatcher already created).
 */
class Uploader extends Worker {

	/** Seconds after which a run starts no further upload. */
	public const TIME_BOX = 5;

	/** Request timeout of one background upload in seconds (TIME_BOX + UPLOAD_TIMEOUT <= 30). */
	public const UPLOAD_TIMEOUT = 25;

	/** Re-upload rounds allowed after `upload_incomplete`. */
	public const MAX_REUPLOADS = 3;

	/** How long a job remembers that TagDuck refused the product context (seconds). */
	private const NO_CONTEXT_TTL = DAY_IN_SECONDS;

	/** Default `pollAfterSeconds` when TagDuck does not say. */
	public const DEFAULT_POLL = 10;

	/**
	 * `/me` answer used for the product context during this run.
	 *
	 * @var array<string,mixed>|null
	 */
	private ?array $plan = null;

	/**
	 * Entry point of the `tagduck_upload` action.
	 *
	 * @param int $job_id Local job id.
	 * @return void
	 */
	public function run( int $job_id ): void {
		if ( ! $this->gates_open() ) {
			return;
		}
		$wait = $this->pacing_wait();
		if ( $wait > 0 ) {
			$this->schedule_upload( $job_id, $wait );
			return;
		}
		$job = $this->rt->jobs->find( $job_id );
		if ( null === $job || JobRepository::STATUS_UPLOADING !== $job->status || '' === $job->remote_job_id ) {
			return;
		}
		if ( $this->is_stalled( $job ) ) {
			$this->stall( $job );
			return;
		}
		$client = $this->rt->client();
		if ( null === $client ) {
			return;
		}

		$started = $this->rt->now();
		foreach ( $this->rt->attachments->ids_for_job( $job->id, array( State::SENDING ) ) as $id ) {
			if ( $this->rt->attachments->is_uploaded( $id ) ) {
				continue;
			}
			if ( ( $this->rt->now() - $started ) >= self::TIME_BOX ) {
				$this->schedule_upload( $job->id, 1 );
				return;
			}
			$outcome = $this->upload_one( $client, $job, $id );
			if ( 'stop' === $outcome ) {
				return;
			}
			if ( 'uploaded' === $outcome && $this->pacing_wait() > 0 ) {
				$this->schedule_upload( $job->id, $this->pacing_wait() );
				return;
			}
		}

		$this->submit( $client, $job );
	}

	/**
	 * Uploads one image.
	 *
	 * @param Client $client Client.
	 * @param Job    $job    Job.
	 * @param int    $id     Attachment ID.
	 * @return string 'uploaded', 'skipped' (image handled, carry on) or 'stop' (the run ended).
	 */
	private function upload_one( Client $client, Job $job, int $id ): string {
		if ( ! $this->rt->attachments->exists( $id ) ) {
			$this->rt->attachments->clear_job( $id );
			return 'skipped';
		}
		$file = $this->rt->files->select( $id );
		if ( null === $file['path'] ) {
			$this->mark_skipped( $id, $file['reason'] );
			return 'skipped';
		}

		$context = $this->product_context( $job, $id );
		$result  = $client->upload_image( $job->remote_job_id, $file['path'], (string) $id, $context, Client::MAX_UPLOAD_BYTES_METADATA_ONLY, self::UPLOAD_TIMEOUT, null !== $context );
		if ( $result instanceof ApiError && null !== $context && self::refused_context( $result ) ) {
			// The context is an extra: the plan lost the feature (403) or the limit changed (422). The image must not fail
			// because of it, so it goes again without, and the job stops sending context.
			$this->note_rate_limit( $result->rate_limit );
			set_transient( self::no_context_key( $job->id ), 1, self::NO_CONTEXT_TTL );
			if ( 403 === $result->status ) {
				// The cached plan was wrong: forget it so the next job does not try (and upload the file twice) again.
				$this->rt->tester->clear_cache();
			}
			Timing::event(
				'context_refused',
				array(
					'job'  => $job->id,
					'item' => $id,
					'code' => $result->code,
				)
			);
			$context = null;
			$result  = $client->upload_image( $job->remote_job_id, $file['path'], (string) $id, null, Client::MAX_UPLOAD_BYTES_METADATA_ONLY, self::UPLOAD_TIMEOUT );
		}
		if ( ! $result instanceof ApiError ) {
			$this->note_rate_limit( $result->rate_limit );
			$this->rt->attachments->set_uploaded( $id, true );
			// Only what TagDuck actually received (nothing after a refusal): Review shows it next to the suggestion.
			$this->rt->attachments->set_product_context( $id, $context );
			Timing::event(
				'upload_done',
				array(
					'job'  => $job->id,
					'item' => $id,
				)
			);
			$this->rt->jobs->update(
				$job->id,
				array(
					'last_progress_at' => $this->rt->now(),
					'failures'         => 0,
				)
			);
			return 'uploaded';
		}

		$action = ErrorPolicy::handle( $result );
		$this->note_rate_limit( $result->rate_limit );
		switch ( $action ) {
			case ErrorPolicy::IMAGE_SKIP:
				$this->mark_skipped( $id, self::skip_reason_for( $result ) );
				return 'skipped';
			case ErrorPolicy::IMAGE_ERROR:
				$this->mark_error( $id, $result->code, Messages::image_error( $result->code ) );
				return 'skipped';
			case ErrorPolicy::SMALLER_CHUNK:
				$this->on_batch_limit( $client, $job );
				return 'stop';
			case ErrorPolicy::GO_POLL:
				$this->continue_remote( $job, false );
				return 'stop';
			case ErrorPolicy::FINISH_CANCELED:
				$this->continue_remote( $job, true );
				return 'stop';
			default:
				$this->handle_unsent_error( $job, $result, fn( int $delay ) => $this->schedule_upload( $job->id, $delay ) );
				return 'stop';
		}
	}

	/**
	 * Per-image context of a WooCommerce product image, built now (fresh product name). Null when the module does not
	 * apply: no WooCommerce, the setting is off, the plan lacks the feature (or is unknown: never provoke a 403), TagDuck
	 * already refused it for this job, or the image is no product image.
	 *
	 * @param Job $job Job.
	 * @param int $id  Attachment ID.
	 * @return string|null
	 */
	private function product_context( Job $job, int $id ): ?string {
		if ( ! Settings::woo_context() || ! LibraryQuery::woo_active() || false !== get_transient( self::no_context_key( $job->id ) ) ) {
			return null;
		}
		// `/me` is read at most once per run (a failing API must not be asked for every image).
		$this->plan ??= $this->rt->tester->cached() ?? $this->rt->tester->fresh();
		$payload      = $this->plan;
		if ( ! Features::per_image_context_from_payload( $payload ) ) {
			return null;
		}
		$texts = $this->context_builder()->for_images( array( $id ), Limits::from_payload( $payload )['perImageContextMaxLength'] );

		return $texts[ $id ] ?? null;
	}

	/**
	 * Builder of the product context (a seam for tests).
	 *
	 * @return ProductContext
	 */
	protected function context_builder(): ProductContext {
		return new ProductContext();
	}

	/**
	 * Whether TagDuck refused the upload because of the per-image context.
	 *
	 * @param ApiError $error Error.
	 * @return bool
	 */
	private static function refused_context( ApiError $error ): bool {
		if ( 403 === $error->status && 'feature_not_in_plan' === $error->code ) {
			return true;
		}

		// A 422 names the failed value; only one about the context is ours (not, say, a bad client reference).
		return 422 === $error->status && 'invalid_field' === $error->code && false !== stripos( $error->message, 'context' ); // Also matches `perImageContextAppend`.
	}

	/**
	 * Transient that remembers, per job, that the context is refused.
	 *
	 * @param int $job_id Local job id.
	 * @return string
	 */
	private static function no_context_key( int $job_id ): string {
		return 'tagduck_nocontext_' . $job_id;
	}

	/**
	 * Submits the job once every image is uploaded.
	 *
	 * @param Client $client Client.
	 * @param Job    $job    Job.
	 * @return void
	 */
	private function submit( Client $client, Job $job ): void {
		$ids = $this->rt->attachments->ids_for_job( $job->id, array( State::SENDING ) );
		if ( array() === $ids ) {
			$this->end_job( $job, JobRepository::STATUS_FAILED, 'no_images' );
			$this->abandon_remote( $job );
			$this->schedule_dispatch();
			return;
		}
		$this->rt->jobs->update( $job->id, array( 'image_count' => count( $ids ) ) );

		$result = $client->submit_job( $job->remote_job_id );
		if ( ! $result instanceof ApiError ) {
			$this->note_rate_limit( $result->rate_limit );
			$poll_after = isset( $result->data['pollAfterSeconds'] ) && is_numeric( $result->data['pollAfterSeconds'] ) ? max( 1, (int) $result->data['pollAfterSeconds'] ) : self::DEFAULT_POLL;
			$now        = $this->rt->now();
			$this->rt->jobs->update(
				$job->id,
				array(
					'status'           => JobRepository::STATUS_SUBMITTED,
					'submitted_at'     => $now,
					'last_progress_at' => $now,
					'next_poll_at'     => $now + $poll_after,
					'failures'         => 0,
					'last_error'       => '',
				)
			);
			foreach ( $ids as $id ) {
				$this->rt->attachments->set_state( $id, State::PROCESSING );
			}
			Timing::event(
				'job_submitted',
				array(
					'job'        => $job->id,
					'remote_job' => $job->remote_job_id,
					'count'      => count( $ids ),
					'poll_after' => $poll_after,
				)
			);
			$this->rt->tester->clear_cache();
			$this->rt->engine->reset_failures();
			$this->schedule_poll( $job->id, $poll_after );
			$this->schedule_dispatch();
			return;
		}

		$action = ErrorPolicy::handle( $result );
		$this->note_rate_limit( $result->rate_limit );
		switch ( $action ) {
			case ErrorPolicy::REUPLOAD_MISSING:
				if ( $job->reuploads >= self::MAX_REUPLOADS ) {
					$this->error_unfinished( $job, 'upload_failed', Messages::image_error( 'upload_failed' ) );
					$this->end_job( $job, JobRepository::STATUS_FAILED, $result->code );
					$this->abandon_remote( $job );
					$this->schedule_dispatch();
					return;
				}
				foreach ( $ids as $id ) {
					$this->rt->attachments->set_uploaded( $id, false );
				}
				$this->rt->jobs->update( $job->id, array( 'reuploads' => $job->reuploads + 1 ) );
				$this->schedule_upload( $job->id );
				return;
			case ErrorPolicy::GO_POLL:
				$this->continue_remote( $job, false );
				return;
			case ErrorPolicy::FINISH_CANCELED:
				$this->continue_remote( $job, true );
				return;
			default:
				$this->handle_unsent_error( $job, $result, fn( int $delay ) => $this->schedule_upload( $job->id, $delay ) );
		}
	}

	/**
	 * `409 job_already_submitted` / `job_canceled`: TagDuck already holds the
	 * job. Uploaded images are followed by the poller (it reports their final
	 * state), the rest goes back to the queue, or is canceled when the job was.
	 *
	 * @param Job  $job      Job.
	 * @param bool $canceled Whether TagDuck says the job was canceled.
	 * @return void
	 */
	private function continue_remote( Job $job, bool $canceled ): void {
		$uploaded = 0;
		foreach ( $this->rt->attachments->ids_for_job( $job->id, array( State::SENDING ) ) as $id ) {
			if ( $this->rt->attachments->is_uploaded( $id ) ) {
				$this->rt->attachments->set_state( $id, State::PROCESSING );
				++$uploaded;
			} elseif ( $canceled ) {
				$this->mark_canceled( $id );
			} else {
				$this->mark_requeued( $id, false );
			}
		}
		if ( 0 === $uploaded ) {
			$this->end_job( $job, $canceled ? JobRepository::STATUS_CANCELED : JobRepository::STATUS_FAILED, $canceled ? 'job_canceled' : 'job_already_submitted' );
			$this->schedule_dispatch();
			return;
		}
		$now = $this->rt->now();
		$this->rt->jobs->update(
			$job->id,
			array(
				'status'           => JobRepository::STATUS_SUBMITTED,
				'submitted_at'     => $job->submitted_at ?? $now,
				'last_progress_at' => $now,
				'next_poll_at'     => $now,
				'failures'         => 0,
			)
		);
		$this->schedule_poll( $job->id );
	}

	/**
	 * `422 batch_limit_exceeded` while uploading: keep what is already uploaded, send the rest later with a smaller chunk.
	 *
	 * @param Client $client Client.
	 * @param Job    $job    Job.
	 * @return void
	 */
	private function on_batch_limit( Client $client, Job $job ): void {
		$uploaded = 0;
		$rest     = array();
		foreach ( $this->rt->attachments->ids_for_job( $job->id, array( State::SENDING ) ) as $id ) {
			if ( $this->rt->attachments->is_uploaded( $id ) ) {
				++$uploaded;
			} else {
				$rest[] = $id;
			}
		}
		if ( 0 === $uploaded ) {
			$this->shrink_chunk( $job );
			return;
		}
		foreach ( $rest as $id ) {
			$this->mark_requeued( $id, false );
		}
		$this->rt->engine->set_batch_cap( $uploaded, $this->cached_batch_limit() );
		$this->rt->tester->clear_cache();
		$this->submit( $client, $job );
	}

	/**
	 * Skip reason for a per-image upload error.
	 *
	 * @param ApiError $error Error.
	 * @return string Messages::* code.
	 */
	public static function skip_reason_for( ApiError $error ): string {
		if ( 'image_too_small' === $error->code ) {
			return Messages::TOO_SMALL;
		}
		if ( ApiError::FILE_TOO_LARGE === $error->code || 'file_too_large' === $error->code || 413 === $error->status ) {
			return Messages::TOO_LARGE;
		}
		if ( 'unsupported_format' === $error->code || 415 === $error->status ) {
			return Messages::UNSUPPORTED_FORMAT;
		}
		if ( ApiError::FILE_UNREADABLE === $error->code ) {
			return Messages::FILE_MISSING;
		}

		return Messages::INVALID_FILE;
	}
}
