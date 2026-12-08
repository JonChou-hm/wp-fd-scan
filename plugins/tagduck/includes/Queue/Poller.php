<?php
/**
 * `tagduck_poll`: collects the results of one submitted job.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Api\ApiError;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Api\Response;
use TagDuck\Db\Job;
use TagDuck\Db\JobRepository;
use TagDuck\Options;
use TagDuck\Timing;

defined( 'ABSPATH' ) || exit;

/**
 * Runs even while the dispatcher is paused (results of work already paid for
 * must be collected). Only the global hard gates stop it.
 */
class Poller extends Worker {

	/** Poll delay when TagDuck gives no `pollAfterSeconds` but images are still pending. */
	public const FALLBACK_POLL = 60;

	/** Lifetime of the per-job poll lock in seconds (one GET /jobs/{id} round trip plus applying it). */
	public const LOCK_TTL = 30;

	/** Seconds after which an Action Scheduler poll retries when a live refresh holds the job lock. */
	public const LOCK_RETRY = 5;

	/** Most jobs one live refresh request polls (it blocks while TagDuck answers). */
	public const MAX_LIVE_JOBS = 3;

	/** Seconds after which one live refresh request starts no further TagDuck call (each call may take up to 10 s). */
	public const LIVE_BUDGET = 12;

	/**
	 * Entry point of the `tagduck_poll` action.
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
			$this->schedule_poll( $job_id, $wait );
			return;
		}
		$lock = self::lock_for( $job_id );
		if ( ! $lock->acquire( $this->rt->now() ) ) {
			// A live refresh is polling this very job right now; it reschedules the next poll itself, this is the safety net.
			$this->schedule_poll( $job_id, self::LOCK_RETRY );
			return;
		}
		try {
			$this->poll_once( $job_id );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Live poll for the open Library screen: collects the results of every submitted job whose stored state is older
	 * than TagDuck's `pollAfterSeconds` (never faster), at most MAX_LIVE_JOBS per call and no new
	 * poll once LIVE_BUDGET seconds of the request have passed.
	 *
	 * @return int Number of jobs TagDuck was asked about.
	 */
	public function refresh_active(): int {
		$polled  = 0;
		$started = $this->rt->now();
		foreach ( $this->rt->jobs->active() as $job ) {
			if ( ( $this->rt->now() - $started ) >= self::LIVE_BUDGET ) {
				break;
			}
			if ( JobRepository::STATUS_SUBMITTED !== $job->status ) {
				continue;
			}
			if ( 'polled' === $this->refresh( $job->id ) ) {
				++$polled;
				if ( $polled >= self::MAX_LIVE_JOBS ) {
					break;
				}
			}
		}

		return $polled;
	}

	/**
	 * Live poll of one job. Same code path as the Action Scheduler poll (poll_once()), but only when the stored state
	 * is stale, no rate-limit pause is running and nobody else is polling the job.
	 *
	 * @param int $job_id Local job id.
	 * @return string `polled`, or why not: `closed`, `idle`, `fresh`, `rate_limited`, `locked`.
	 */
	public function refresh( int $job_id ): string {
		$outcome = $this->try_refresh( $job_id );
		if ( Timing::enabled() ) {
			Timing::event(
				'live_poll',
				array(
					'job'    => $job_id,
					'reason' => $outcome,
				)
			);
		}

		return $outcome;
	}

	/**
	 * Guards of refresh().
	 *
	 * @param int $job_id Local job id.
	 * @return string See refresh().
	 */
	private function try_refresh( int $job_id ): string {
		if ( ! $this->gates_open() ) {
			return 'closed';
		}
		$job = $this->rt->jobs->find( $job_id );
		if ( ! $this->is_pollable( $job ) ) {
			return 'idle';
		}
		if ( ! $this->is_stale( $job ) ) {
			return 'fresh';
		}
		if ( $this->pacing_wait() > 0 ) {
			return 'rate_limited';
		}
		$lock = self::lock_for( $job_id );
		if ( ! $lock->acquire( $this->rt->now() ) ) {
			return 'locked';
		}
		try {
			// Another process may have polled between the first check and the lock.
			if ( ! $this->is_stale( $this->rt->jobs->find( $job_id ) ) ) {
				return 'fresh';
			}
			$this->poll_once( $job_id );
		} finally {
			$lock->release();
		}

		return 'polled';
	}

	/**
	 * Whether a job is submitted and has a remote id.
	 *
	 * @param Job|null $job Job.
	 * @return bool
	 */
	private function is_pollable( ?Job $job ): bool {
		return null !== $job && JobRepository::STATUS_SUBMITTED === $job->status && '' !== $job->remote_job_id;
	}

	/**
	 * Whether the job can be polled and its stored state is at least `pollAfterSeconds` old. `next_poll_at`
	 * is "last successful poll + max(pollAfterSeconds, Retry-After, pacing)" or the deliberate backoff after a failure,
	 * so honouring it keeps both the server pacing and the 1/2/5/15 minute backoff.
	 *
	 * @param Job|null $job Job.
	 * @return bool
	 */
	private function is_stale( ?Job $job ): bool {
		return null !== $job && $this->is_pollable( $job ) && ( null === $job->next_poll_at || $job->next_poll_at <= $this->rt->now() );
	}

	/**
	 * The lock of one job's poll.
	 *
	 * @param int $job_id Local job id.
	 * @return Lock
	 */
	public static function lock_for( int $job_id ): Lock {
		return new Lock( Options::POLL_LOCK_PREFIX . 'job_' . $job_id, self::LOCK_TTL );
	}

	/**
	 * The one implementation of "ask TagDuck about the job and apply the answer" (Action Scheduler poll and live
	 * poll). The caller holds the job lock. Applying is idempotent: only images still sending / processing for this
	 * job change, and a closed job is never reopened.
	 *
	 * @param int $job_id Local job id.
	 * @return void
	 */
	private function poll_once( int $job_id ): void {
		$job = $this->rt->jobs->find( $job_id );
		if ( null === $job || ! $this->is_pollable( $job ) ) {
			return;
		}
		$client = $this->rt->client();
		if ( null === $client ) {
			return;
		}

		$result = $client->get_job( $job->remote_job_id );
		if ( Timing::enabled() ) {
			$this->log_poll( $job, $result );
		}
		if ( $result instanceof ApiError ) {
			$this->on_error( $job, $result );
			return;
		}
		$this->note_rate_limit( $result->rate_limit );
		$this->on_success( $job, $result->data, $result->rate_limit->retry_after );
	}

	/**
	 * Timing log only: one line per poll with the remote status, `lastProgressAt` and `pollAfterSeconds`.
	 *
	 * @param Job               $job    Job.
	 * @param Response|ApiError $result Result of GET /jobs/{id}.
	 * @return void
	 */
	private function log_poll( Job $job, $result ): void {
		if ( $result instanceof ApiError ) {
			Timing::event(
				'poll',
				array(
					'job'    => $job->id,
					'status' => 'error',
					'reason' => $result->code,
				)
			);
			return;
		}
		$data   = $result->data;
		$counts = array();
		$done   = array();
		foreach ( isset( $data['images'] ) && is_array( $data['images'] ) ? $data['images'] : array() as $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}
			$status            = isset( $image['status'] ) && is_string( $image['status'] ) ? $image['status'] : 'unknown';
			$counts[ $status ] = ( $counts[ $status ] ?? 0 ) + 1;
			if ( 'done' === $status && isset( $image['clientRef'] ) && is_string( $image['clientRef'] ) && ctype_digit( $image['clientRef'] ) ) {
				$done[] = (int) $image['clientRef'];
			}
		}
		Timing::event(
			'poll',
			array(
				'job'              => $job->id,
				'status'           => 'ok',
				'api_status'       => $data['status'] ?? null,
				'last_progress_at' => $data['lastProgressAt'] ?? null,
				'poll_after'       => isset( $data['pollAfterSeconds'] ) && is_numeric( $data['pollAfterSeconds'] ) ? (int) $data['pollAfterSeconds'] : null,
				'counts'           => $counts,
				'items'            => $done,
			)
		);
	}

	/**
	 * A failed poll.
	 *
	 * @param Job      $job   Job.
	 * @param ApiError $error Error.
	 * @return void
	 */
	private function on_error( Job $job, ApiError $error ): void {
		$action = ErrorPolicy::handle( $error );
		$this->note_rate_limit( $error->rate_limit );

		if ( ErrorPolicy::HARD_STOP === $action ) {
			$this->hard_stop_job( $job, $error );
			return;
		}
		if ( ErrorPolicy::REQUEUE_IMAGES === $action ) {
			// 404 / 410: TagDuck no longer has the job. Unfinished images return to the pool (a second loss is an error).
			$this->requeue_unfinished( $job, true );
			$this->end_job( $job, 'job_expired' === $error->code ? JobRepository::STATUS_EXPIRED : JobRepository::STATUS_FAILED, $error->code );
			$this->schedule_dispatch();
			return;
		}
		if ( $this->is_stalled( $job ) ) {
			$this->stall( $job );
			return;
		}

		if ( ErrorPolicy::WAIT_RETRY_AFTER === $action ) {
			$delay = max( $error->retry_after() ?? Backoff::DEFAULT_WAIT, $this->pacing_wait() );
		} else {
			// Network, 5xx, 503 and anything unexpected: backoff 1/2/5/15 min; it counts toward the stall rule.
			$failures = $job->failures + 1;
			$this->rt->jobs->update(
				$job->id,
				array(
					'failures'   => $failures,
					'last_error' => $error->code,
				)
			);
			$delay = max( Backoff::delay( $failures ), $this->pacing_wait() );
		}
		$this->rt->jobs->update( $job->id, array( 'next_poll_at' => $this->rt->now() + $delay ) );
		$this->schedule_poll( $job->id, $delay );
	}

	/**
	 * A successful poll.
	 *
	 * @param Job                 $job         Job.
	 * @param array<string,mixed> $data        Job object.
	 * @param int|null            $retry_after `Retry-After` header, if any.
	 * @return void
	 */
	private function on_success( Job $job, array $data, ?int $retry_after ): void {
		$now      = $this->rt->now();
		$images   = isset( $data['images'] ) && is_array( $data['images'] ) ? $data['images'] : array();
		$pending  = 0;
		$progress = false;
		$seen     = array();
		$bad      = 0;

		foreach ( $images as $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}
			$status = isset( $image['status'] ) && is_string( $image['status'] ) ? $image['status'] : '';
			if ( in_array( $status, array( 'pending', 'processing' ), true ) ) {
				++$pending;
			}
			$id = $this->local_id( $image, $job );
			if ( null === $id ) {
				continue;
			}
			$seen[ $id ] = true;
			switch ( $status ) {
				case 'done':
					if ( ! self::has_description( $image ) ) {
						// "Done" without any text is a failed image, never an empty suggestion.
						$this->mark_error( $id, 'processing_failed', Messages::image_error( 'processing_failed' ) );
						++$bad;
					} else {
						$this->store_suggestion( $id, $image, $job, $now );
					}
					$progress = true;
					break;
				case 'error':
				case 'moderation_rejected':
					$error   = isset( $image['error'] ) && is_array( $image['error'] ) ? $image['error'] : array();
					$code    = 'moderation_rejected' === $status ? 'moderation_rejected' : ( isset( $error['code'] ) && is_string( $error['code'] ) ? $error['code'] : 'processing_failed' );
					$message = isset( $error['message'] ) && is_string( $error['message'] ) ? sanitize_text_field( $error['message'] ) : '';
					if ( in_array( $code, ErrorPolicy::REJECTING_CODES, true ) ) {
						// An account-level rejection reported per image closes the gates like it would on any other call.
						ErrorPolicy::apply_side_effects( new ApiError( $code, 0, $message ) );
					}
					$this->mark_error( $id, $code, Messages::image_error( $code, $message ) );
					++$bad;
					$progress = true;
					break;
				case 'canceled':
					$this->mark_canceled( $id );
					++$bad;
					$progress = true;
					break;
				default:
					$this->rt->attachments->set_state( $id, State::PROCESSING );
			}
		}

		$api_progress = isset( $data['lastProgressAt'] ) && is_string( $data['lastProgressAt'] ) ? strtotime( $data['lastProgressAt'] ) : false;
		$last         = max( (int) $job->last_progress_at, false === $api_progress ? 0 : $api_progress, $progress ? $now : 0 );
		$api_status   = isset( $data['status'] ) && is_string( $data['status'] ) ? $data['status'] : '';

		if ( 'expired' === $api_status ) {
			$this->requeue_unfinished( $job, true );
			$this->end_job( $job, JobRepository::STATUS_EXPIRED, 'job_expired' );
			$this->schedule_dispatch();
			return;
		}

		if ( 0 === $pending ) {
			// Images TagDuck did not report cannot be followed any more: back to the pool.
			foreach ( $this->unfinished_ids( $job ) as $id ) {
				if ( ! isset( $seen[ $id ] ) ) {
					$this->mark_requeued( $id, true );
				}
			}
			$this->rt->jobs->update(
				$job->id,
				array(
					'last_progress_at' => $last,
					'failures'         => 0,
				)
			);
			$this->end_job( $job, self::final_status( $api_status, $bad ) );
			$this->rt->tester->clear_cache();
			$this->schedule_dispatch();
			return;
		}

		$poll_after = isset( $data['pollAfterSeconds'] ) && is_numeric( $data['pollAfterSeconds'] ) ? max( 1, (int) $data['pollAfterSeconds'] ) : self::FALLBACK_POLL;
		$delay      = max( $poll_after, $retry_after ?? 0, $this->pacing_wait() );

		if ( ( $now - $last ) >= $this->stall_threshold() ) {
			$this->stall( $job );
			return;
		}
		$this->rt->jobs->update(
			$job->id,
			array(
				'last_progress_at' => $last,
				'failures'         => 0,
				'last_error'       => '',
				'next_poll_at'     => $now + $delay,
			)
		);
		$this->schedule_poll( $job->id, $delay );
	}

	/**
	 * Final local status of a finished job.
	 *
	 * @param string $api_status Job status from TagDuck.
	 * @param int    $bad        Images that ended in error or canceled in this poll.
	 * @return string
	 */
	public static function final_status( string $api_status, int $bad ): string {
		if ( 'canceled' === $api_status ) {
			return JobRepository::STATUS_CANCELED;
		}
		if ( 'partial_error' === $api_status || $bad > 0 ) {
			return JobRepository::STATUS_PARTIAL_ERROR;
		}

		return JobRepository::STATUS_DONE;
	}

	/**
	 * Whether a finished API image carries a usable description.
	 *
	 * @param array<mixed> $image API image.
	 * @return bool
	 */
	private static function has_description( array $image ): bool {
		return isset( $image['description'] ) && is_string( $image['description'] ) && '' !== trim( sanitize_text_field( $image['description'] ) );
	}

	/**
	 * Local attachment ID of an API image, null when it is not (or no longer) waiting for this job.
	 * Images deleted meanwhile and images that moved to another job are ignored.
	 *
	 * @param array<mixed> $image API image.
	 * @param Job          $job   Job.
	 * @return int|null
	 */
	private function local_id( array $image, Job $job ): ?int {
		$ref = $image['clientRef'] ?? null;
		if ( ! is_string( $ref ) || 1 !== preg_match( '/^[0-9]+$/', $ref ) ) {
			return null;
		}
		$id = (int) $ref;
		if ( $id < 1 || ! $this->rt->attachments->exists( $id ) || $this->rt->attachments->job_id( $id ) !== $job->id ) {
			return null;
		}
		if ( ! in_array( $this->rt->attachments->state( $id ), array( State::SENDING, State::PROCESSING ), true ) ) {
			return null;
		}

		return $id;
	}

	/**
	 * Stores a finished suggestion (replacing an older one) and ends the image's run.
	 *
	 * @param int          $id    Attachment ID.
	 * @param array<mixed> $image API image.
	 * @param Job          $job   Job.
	 * @param int          $now   Current time.
	 * @return void
	 */
	private function store_suggestion( int $id, array $image, Job $job, int $now ): void {
		$this->rt->attachments->set_suggestion(
			$id,
			array(
				'description' => $image['description'] ?? '',
				'keywords'    => $image['keywords'] ?? array(),
				'language'    => $job->language,
				'remoteJobId' => $job->remote_job_id,
				'generatedAt' => $now,
			)
		);
		$this->rt->attachments->set_state( $id, State::SUGGESTED );
		Timing::event(
			'result_written',
			array(
				'job'    => $job->id,
				'item'   => $id,
				'status' => 'suggested',
			)
		);
		$this->rt->attachments->clear_error( $id );
		$this->rt->attachments->clear_job( $id );
		$this->rt->attachments->set_requeues( $id, 0 );
	}
}
