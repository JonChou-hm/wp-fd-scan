<?php
/**
 * Shared behaviour of the dispatcher, uploader and poller.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Api\ApiError;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Api\RateLimit;
use TagDuck\Connection\ConnectionTester;
use TagDuck\Db\Job;
use TagDuck\Db\JobRepository;
use TagDuck\Options;

defined( 'ABSPATH' ) || exit;

/**
 * Holds the helpers every background action needs: gates, rate-limit
 * pacing, scheduling, moving a job's images between states, stall rules and
 * the common reaction to API errors of an unsent job.
 */
abstract class Worker {

	public const HOOK_DISPATCH = 'tagduck_dispatch';
	public const HOOK_UPLOAD   = 'tagduck_upload';
	public const HOOK_POLL     = 'tagduck_poll';
	public const HOOK_CANCEL   = 'tagduck_cancel_remote';

	/** Default seconds without progress after which a job is stalled (filter `tagduck_stall_threshold`). */
	public const STALL_THRESHOLD = HOUR_IN_SECONDS;

	/**
	 * Constructor.
	 *
	 * @param Runtime $rt Services.
	 */
	public function __construct( protected Runtime $rt ) {}

	/**
	 * Whether the global hard gates are open.
	 *
	 * @return bool
	 */
	protected function gates_open(): bool {
		return $this->rt->gates->is_open();
	}

	/**
	 * Seconds left of a rate-limit pause.
	 *
	 * @return int
	 */
	protected function pacing_wait(): int {
		$until = (int) get_transient( Options::RATE_WAIT );

		return max( 0, $until - $this->rt->now() );
	}

	/**
	 * Remembers a pause when the rate-limit headers ask for one.
	 *
	 * @param RateLimit $rate_limit Headers of the last response.
	 * @return void
	 */
	protected function note_rate_limit( RateLimit $rate_limit ): void {
		$now  = $this->rt->now();
		$wait = $this->rt->limiter->wait_seconds( $rate_limit, $now );
		if ( $wait > 0 ) {
			set_transient( Options::RATE_WAIT, $now + $wait, $wait );
		}
	}

	/**
	 * Seconds without progress after which a job counts as stalled.
	 *
	 * @return int
	 */
	protected function stall_threshold(): int {
		/**
		 * Filters the stall threshold in seconds (default one hour; lower it to test the stall rule).
		 *
		 * @param int $seconds Seconds without progress.
		 */
		$seconds = apply_filters( 'tagduck_stall_threshold', self::STALL_THRESHOLD );

		return max( 1, (int) $seconds );
	}

	/**
	 * Whether the job made no progress for the threshold.
	 *
	 * @param Job $job Job.
	 * @return bool
	 */
	protected function is_stalled( Job $job ): bool {
		return ( $this->rt->now() - $job->progress_at() ) >= $this->stall_threshold();
	}

	/**
	 * Schedules the dispatcher no later than `$delay` seconds from now. A pending run that is
	 * already due earlier stays, and a pending run due later (a deliberate backoff) is only
	 * replaced when the new time is earlier.
	 *
	 * @param int $delay Seconds from now.
	 * @return void
	 */
	protected function schedule_dispatch( int $delay = 0 ): void {
		$this->rt->scheduler->ensure_by( $this->rt->now() + max( 0, $delay ), self::HOOK_DISPATCH );
	}

	/**
	 * Makes sure the watchdog is scheduled (call wherever work for the engine appears).
	 *
	 * @return void
	 */
	protected function ensure_watchdog(): void {
		$this->rt->scheduler->ensure( $this->rt->now() + Watchdog::INTERVAL, Watchdog::HOOK );
	}

	/**
	 * (Re)schedules the uploader of a job.
	 *
	 * @param int $job_id Local job id.
	 * @param int $delay  Seconds from now.
	 * @return void
	 */
	protected function schedule_upload( int $job_id, int $delay = 0 ): void {
		$this->rt->scheduler->replace( $this->rt->now() + max( 0, $delay ), self::HOOK_UPLOAD, array( $job_id ) );
	}

	/**
	 * (Re)schedules the poller of a job.
	 *
	 * @param int $job_id Local job id.
	 * @param int $delay  Seconds from now.
	 * @return void
	 */
	protected function schedule_poll( int $job_id, int $delay = 0 ): void {
		$this->rt->scheduler->replace( $this->rt->now() + max( 0, $delay ), self::HOOK_POLL, array( $job_id ) );
	}

	/**
	 * Images of a job that have not reached a final state.
	 *
	 * @param Job $job Job.
	 * @return list<int>
	 */
	protected function unfinished_ids( Job $job ): array {
		return $this->rt->attachments->ids_for_job( $job->id, array( State::SENDING, State::PROCESSING ) );
	}

	/**
	 * The plan batch limit of the last `/me` result, if still cached.
	 *
	 * @return int|null
	 */
	protected function cached_batch_limit(): ?int {
		$cached = $this->rt->tester->cached();
		$data   = ( null !== $cached && isset( $cached['data'] ) && is_array( $cached['data'] ) ) ? $cached['data'] : array();

		return isset( $data['planBatchLimit'] ) && is_numeric( $data['planBatchLimit'] ) ? (int) $data['planBatchLimit'] : null;
	}

	/**
	 * Marks an image canceled and detaches it from its job.
	 *
	 * @param int $id Attachment ID.
	 * @return void
	 */
	protected function mark_canceled( int $id ): void {
		$this->rt->attachments->set_state( $id, State::CANCELED );
		$this->rt->attachments->clear_error( $id );
		$this->rt->attachments->clear_job( $id );
	}

	/**
	 * Gives an image an error and detaches it from its job. An older suggestion stays.
	 *
	 * @param int    $id      Attachment ID.
	 * @param string $code    Machine code.
	 * @param string $message Readable message.
	 * @return void
	 */
	protected function mark_error( int $id, string $code, string $message ): void {
		$this->rt->attachments->set_state( $id, State::ERROR );
		$this->rt->attachments->set_error( $id, $code, $message, $this->rt->now() );
		$this->rt->attachments->clear_job( $id );
	}

	/**
	 * Marks an image skipped with a reason and detaches it from its job.
	 *
	 * @param int    $id     Attachment ID.
	 * @param string $reason Messages::* code.
	 * @return void
	 */
	protected function mark_skipped( int $id, string $reason ): void {
		$this->rt->attachments->set_state( $id, State::SKIPPED );
		$this->rt->attachments->set_error( $id, $reason, Messages::skip_message( $reason ), $this->rt->now() );
		$this->rt->attachments->clear_job( $id );
	}

	/**
	 * Sends an image back to the queue.
	 *
	 * @param int  $id            Attachment ID.
	 * @param bool $count_requeue Whether this counts as "TagDuck lost the image" (second time becomes an error).
	 * @return void
	 */
	protected function mark_requeued( int $id, bool $count_requeue ): void {
		if ( $count_requeue ) {
			$times = $this->rt->attachments->requeues( $id ) + 1;
			if ( $times >= 2 ) {
				$this->mark_error( $id, 'requeue_failed', Messages::image_error( 'requeue_failed' ) );
				return;
			}
			$this->rt->attachments->set_requeues( $id, $times );
		}
		$this->rt->attachments->set_state( $id, State::QUEUED );
		$this->rt->attachments->clear_job( $id );
	}

	/**
	 * Sends every unfinished image of a job back to the queue.
	 *
	 * @param Job  $job           Job.
	 * @param bool $count_requeue See mark_requeued().
	 * @return void
	 */
	protected function requeue_unfinished( Job $job, bool $count_requeue = false ): void {
		foreach ( $this->unfinished_ids( $job ) as $id ) {
			$this->mark_requeued( $id, $count_requeue );
		}
	}

	/**
	 * Gives every unfinished image of a job an error.
	 *
	 * @param Job    $job     Job.
	 * @param string $code    Machine code.
	 * @param string $message Readable message.
	 * @return void
	 */
	protected function error_unfinished( Job $job, string $code, string $message ): void {
		foreach ( $this->unfinished_ids( $job ) as $id ) {
			$this->mark_error( $id, $code, $message );
		}
	}

	/**
	 * Ends a job.
	 *
	 * @param Job    $job    Job.
	 * @param string $status JobRepository::STATUS_*.
	 * @param string $error  Last error text.
	 * @return void
	 */
	protected function end_job( Job $job, string $status, string $error = '' ): void {
		// A user cancel may have closed the job while this run still held an older copy of it.
		$current = $this->rt->jobs->find( $job->id );
		if ( null !== $current && JobRepository::STATUS_CANCELED === $current->status && JobRepository::STATUS_CANCELED !== $status ) {
			return;
		}
		$this->rt->jobs->update(
			$job->id,
			array(
				'status'       => $status,
				'next_poll_at' => null,
				'last_error'   => $error,
			)
		);
	}

	/**
	 * Cancels the remote job as a courtesy (frees the "open jobs" slot). Errors are ignored.
	 *
	 * @param Job $job Job.
	 * @return void
	 */
	protected function abandon_remote( Job $job ): void {
		if ( '' === $job->remote_job_id || ! $this->gates_open() ) {
			return;
		}
		$client = $this->rt->client();
		if ( null === $client ) {
			return;
		}
		$result = $client->cancel_job( $job->remote_job_id );
		if ( $result instanceof ApiError ) {
			ErrorPolicy::apply_side_effects( $result );
			return;
		}
		$this->note_rate_limit( $result->rate_limit );
	}

	/**
	 * A job without progress for too long.
	 * - Sent job: its images become errors ("stalled"), the remote job is canceled best-effort.
	 * - Unsent job: failed, its images go back to the queue.
	 *
	 * @param Job $job Job.
	 * @return void
	 */
	protected function stall( Job $job ): void {
		if ( $job->is_unsent() ) {
			$this->requeue_unfinished( $job );
			$this->end_job( $job, JobRepository::STATUS_FAILED, 'stalled' );
		} else {
			$this->error_unfinished( $job, 'stalled', Messages::image_error( 'stalled' ) );
			$this->end_job( $job, JobRepository::STATUS_STALLED, 'stalled' );
		}
		$this->abandon_remote( $job );
		$this->schedule_dispatch();
	}

	/**
	 * A hard stop that no flag represents (a plugin bug such as `client_header_required`, or a 401 with a code
	 * the plugin does not know): pause the dispatcher with reason `error`, so the engine never freezes silently.
	 * Rejected keys and blocked clients are already flags that close the gates.
	 *
	 * @param ApiError $error Error.
	 * @return bool Whether the dispatcher was paused (false when a flag already closes the gates).
	 */
	protected function on_hard_stop( ApiError $error ): bool {
		if ( 426 === $error->status || in_array( $error->code, ErrorPolicy::REJECTING_CODES, true ) ) {
			return false;
		}
		$this->rt->pause->pause( Pause::ERROR, null, null, ConnectionTester::describe( $error ), $this->rt->now() );

		return true;
	}

	/**
	 * Hard stop of a job step: pauses (see on_hard_stop()) and, because the watchdog keeps retrying
	 * the job while paused, applies the stall rule so it cannot call the API forever.
	 *
	 * @param Job      $job   Job.
	 * @param ApiError $error Error.
	 * @return void
	 */
	protected function hard_stop_job( Job $job, ApiError $error ): void {
		if ( $this->on_hard_stop( $error ) && $this->is_stalled( $job ) ) {
			$this->stall( $job );
		}
	}

	/**
	 * Common reaction to an API error of an unsent job (creating, uploading, submitting).
	 *
	 * @param Job      $job        Job.
	 * @param ApiError $error      Error.
	 * @param callable $reschedule Called with the number of seconds after which the same step is retried.
	 * @return void
	 */
	protected function handle_unsent_error( Job $job, ApiError $error, callable $reschedule ): void {
		$action = ErrorPolicy::handle( $error );
		$this->note_rate_limit( $error->rate_limit );

		switch ( $action ) {
			case ErrorPolicy::HARD_STOP:
				$this->hard_stop_job( $job, $error );
				return;
			case ErrorPolicy::WAIT_RETRY_AFTER:
				$reschedule( max( $error->retry_after() ?? Backoff::DEFAULT_WAIT, $this->pacing_wait() ) );
				return;
			case ErrorPolicy::BACKOFF:
				$failures = $job->failures + 1;
				$this->rt->jobs->update(
					$job->id,
					array(
						'failures'   => $failures,
						'last_error' => $error->code,
					)
				);
				$reschedule( max( Backoff::delay( $failures ), $this->pacing_wait() ) );
				return;
			case ErrorPolicy::PAUSE_QUOTA:
				$this->stop_for_quota( $job, $error );
				return;
			case ErrorPolicy::SMALLER_CHUNK:
				$this->shrink_chunk( $job );
				return;
			case ErrorPolicy::REQUEUE_IMAGES:
				$this->requeue_unfinished( $job, true );
				$this->end_job( $job, JobRepository::STATUS_FAILED, $error->code );
				$this->schedule_dispatch();
				return;
			case ErrorPolicy::IMAGES_ERROR:
				$this->fail_snapshot( $job, $error );
				return;
			default:
				$code = ErrorPolicy::FEATURE_UNAVAILABLE === $action ? 'feature_not_in_plan' : $error->code;
				$this->error_unfinished( $job, $code, Messages::job_error( $error ) );
				$this->end_job( $job, JobRepository::STATUS_FAILED, $error->code );
				$this->abandon_remote( $job );
				$this->schedule_dispatch();
		}
	}

	/**
	 * 402 insufficient_quota: images back to the queue, job failed, dispatcher paused (manual resume).
	 *
	 * @param Job      $job   Job.
	 * @param ApiError $error Error carrying `available`.
	 * @return void
	 */
	protected function stop_for_quota( Job $job, ApiError $error ): void {
		$available = isset( $error->extra['available'] ) && is_numeric( $error->extra['available'] ) ? (int) $error->extra['available'] : null;
		$this->requeue_unfinished( $job );
		$this->end_job( $job, JobRepository::STATUS_FAILED, $error->code );
		$this->abandon_remote( $job );
		$this->rt->pause->pause( Pause::QUOTA, $available, null, '', $this->rt->now() );
		$this->rt->tester->clear_cache();
	}

	/**
	 * 422 batch_limit_exceeded without anything usable sent: smaller chunk next time.
	 *
	 * @param Job $job Job.
	 * @return void
	 */
	protected function shrink_chunk( Job $job ): void {
		$count = count( $this->unfinished_ids( $job ) );
		$this->rt->engine->set_batch_cap( intdiv( max( 2, $count ), 2 ), $this->cached_batch_limit() );
		$this->rt->tester->clear_cache();
		$this->requeue_unfinished( $job );
		$this->end_job( $job, JobRepository::STATUS_FAILED, 'batch_limit_exceeded' );
		$this->abandon_remote( $job );
		$this->schedule_dispatch();
	}

	/**
	 * 422 invalid_language / invalid_field / unknown_field: every image of this request snapshot gets a readable error (no retry loop).
	 *
	 * @param Job      $job   Job.
	 * @param ApiError $error Error.
	 * @return void
	 */
	protected function fail_snapshot( Job $job, ApiError $error ): void {
		if ( ErrorPolicy::needs_language_refresh( $error ) ) {
			$this->rt->tester->clear_cache();
			$this->rt->tester->test();
		}
		$message = Messages::job_error( $error );
		$this->error_unfinished( $job, $error->code, $message );
		foreach ( $this->rt->attachments->ids_in_states( array( State::QUEUED ), Dispatcher::MAX_SCAN ) as $id ) {
			$request = $this->rt->attachments->request( $id );
			if ( null !== $request && Dispatcher::hash_of( $request ) === $job->request_hash ) {
				$this->mark_error( $id, $error->code, $message );
			}
		}
		$this->end_job( $job, JobRepository::STATUS_FAILED, $error->code );
		$this->abandon_remote( $job );
		$this->schedule_dispatch();
	}
}
