<?php
/**
 * `tagduck_dispatch`: turns queued images into a TagDuck job (spec §4.5).
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Api\ApiError;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Api\RateLimit;
use TagDuck\Db\Job;
use TagDuck\Db\JobRepository;
use TagDuck\Languages;
use TagDuck\Limits;
use TagDuck\Timing;

defined( 'ABSPATH' ) || exit;

/**
 * One instance at a time (lock). Creates at most one job per run and only
 * while no earlier job is still being sent, so quota reservation (at submit)
 * always sees the previous job. A pause stops only this class, and only the
 * creation of NEW jobs: a job already in `creating` is still sent (it is
 * idempotent and already counted), and the stall rule keeps running.
 */
class Dispatcher extends Worker {

	/** Queued images inspected per run when grouping by request snapshot. */
	public const MAX_SCAN = 500;

	/** Seconds after which `/me` is read again. */
	public const ME_MAX_AGE = 60;

	/**
	 * Entry point of the `tagduck_dispatch` action.
	 *
	 * @return void
	 */
	public function run(): void {
		if ( ! $this->gates_open() ) {
			return;
		}
		$wait = $this->pacing_wait();
		if ( $wait > 0 ) {
			$this->schedule_dispatch( $wait );
			return;
		}
		if ( ! $this->rt->lock->acquire( $this->rt->now() ) ) {
			// Another run is active; make sure a wake-up follows in case it already looked at the queue.
			$this->rt->scheduler->ensure( $this->rt->now() + 20, self::HOOK_DISPATCH );
			return;
		}
		try {
			$this->dispatch();
		} finally {
			$this->rt->lock->release();
		}
	}

	/**
	 * The actual work, under the lock.
	 *
	 * @return void
	 */
	private function dispatch(): void {
		$this->sweep();
		$this->reconcile();

		// One unsent job at a time.
		foreach ( $this->rt->jobs->active() as $job ) {
			if ( JobRepository::STATUS_UPLOADING === $job->status ) {
				$this->rt->scheduler->ensure( $this->rt->now(), self::HOOK_UPLOAD, array( $job->id ) );
				return;
			}
			if ( JobRepository::STATUS_CREATING === $job->status ) {
				$this->send_create( $job );
				return;
			}
		}

		// A pause blocks creating NEW jobs only.
		if ( $this->rt->pause->is_paused() ) {
			return;
		}

		$queued = $this->rt->attachments->ids_in_states( array( State::QUEUED ), self::MAX_SCAN );
		if ( array() === $queued ) {
			return;
		}

		$me = $this->read_me();
		if ( null === $me ) {
			return;
		}
		$limit = $me['planBatchLimit'];
		if ( null === $limit || $limit < 1 ) {
			$this->retry_later( ApiError::INVALID_RESPONSE );
			return;
		}
		$this->rt->engine->reset_failures();

		// Nothing left in the quota at all: pause until the user resumes.
		if ( null !== $me['totalRemaining'] && $me['totalRemaining'] <= 0 ) {
			$this->rt->pause->pause( Pause::QUOTA, $me['available'], $me['totalRemaining'], '', $this->rt->now() );
			return;
		}
		// Quota exists but is reserved by jobs in flight: wait for them (or a delay), do not pause.
		if ( null !== $me['available'] && $me['available'] <= 0 ) {
			$this->schedule_dispatch( Backoff::DEFAULT_WAIT );
			return;
		}

		$chunk = $limit;
		if ( null !== $me['available'] ) {
			$chunk = min( $chunk, $me['available'] );
		}
		$cap = $this->rt->engine->effective_cap( $limit );
		if ( null !== $cap ) {
			$chunk = min( $chunk, $cap );
		}

		$group = $this->first_group( $queued, $me['contextMaxLength'] );
		if ( null === $group ) {
			// Only images without a readable request were found (they are errors now); look again.
			$this->schedule_dispatch();
			return;
		}
		$ids    = array_slice( $group['ids'], 0, max( 1, $chunk ) );
		$job_id = $this->rt->jobs->create( $group['snapshot'], count( $ids ), wp_generate_uuid4(), $this->rt->now() );
		if ( $job_id < 1 ) {
			$this->retry_later( 'job_not_saved' );
			return;
		}
		foreach ( $ids as $id ) {
			$this->rt->attachments->set_job( $id, $job_id );
			$this->rt->attachments->set_state( $id, State::SENDING );
		}

		$job = $this->rt->jobs->find( $job_id );
		if ( null !== $job ) {
			$this->send_create( $job );
		}
	}

	/**
	 * POST /jobs for a job in status `creating`. The body is rebuilt from the
	 * stored columns and the stored uuid is the Idempotency-Key, so a retry
	 * after a lost response returns the same remote job.
	 *
	 * @param Job $job Job.
	 * @return void
	 */
	private function send_create( Job $job ): void {
		$client = $this->rt->client();
		if ( null === $client ) {
			return;
		}
		$result = $client->create_job( JobRepository::create_body( $job->snapshot(), $job->mode ), $job->uuid );
		if ( $result instanceof ApiError ) {
			$this->handle_unsent_error( $job, $result, fn( int $delay ) => $this->schedule_dispatch( $delay ) );
			return;
		}
		$this->note_rate_limit( $result->rate_limit );

		$remote = $result->data['id'] ?? null;
		if ( ! is_string( $remote ) || '' === $remote ) {
			$this->handle_unsent_error(
				$job,
				new ApiError( ApiError::INVALID_RESPONSE, $result->status, '', array(), $result->rate_limit ),
				fn( int $delay ) => $this->schedule_dispatch( $delay )
			);
			return;
		}

		$this->rt->jobs->update(
			$job->id,
			array(
				'remote_job_id'    => $remote,
				'status'           => JobRepository::STATUS_UPLOADING,
				'failures'         => 0,
				'last_error'       => '',
				'last_progress_at' => $this->rt->now(),
			)
		);
		Timing::event(
			'job_created',
			array(
				'job'        => $job->id,
				'remote_job' => $remote,
				'count'      => $job->image_count,
			)
		);
		$this->schedule_upload( $job->id );
	}

	/**
	 * `/me` for sizing the chunk. Returns null when the run must stop (a retry is already scheduled).
	 *
	 * @return array{planBatchLimit:int|null,available:int|null,totalRemaining:int|null,contextMaxLength:int}|null
	 */
	private function read_me(): ?array {
		$me = $this->rt->tester->fresh( self::ME_MAX_AGE );
		if ( empty( $me['ok'] ) ) {
			$error = isset( $me['error'] ) && is_array( $me['error'] ) ? $me['error'] : array();
			$code  = isset( $error['code'] ) && is_string( $error['code'] ) ? $error['code'] : ApiError::NETWORK_ERROR;
			$api   = new ApiError(
				$code,
				isset( $error['status'] ) && is_numeric( $error['status'] ) ? (int) $error['status'] : 0,
				isset( $error['message'] ) && is_string( $error['message'] ) ? $error['message'] : '',
				array(),
				new RateLimit( null, null, null, isset( $error['retryAfter'] ) && is_numeric( $error['retryAfter'] ) ? (int) $error['retryAfter'] : null )
			);
			$this->handle_me_error( $api );
			return null;
		}

		$data = isset( $me['data'] ) && is_array( $me['data'] ) ? $me['data'] : array();
		$num  = static fn( $value ): ?int => is_numeric( $value ) ? (int) $value : null;

		return array(
			'planBatchLimit'   => $num( $data['planBatchLimit'] ?? null ),
			'available'        => $num( $data['available'] ?? null ),
			'totalRemaining'   => $num( $data['totalRemaining'] ?? null ),
			'contextMaxLength' => Limits::normalize( $data['limits'] ?? null )['contextMaxLength'],
		);
	}

	/**
	 * Reaction to a failed `/me` call.
	 *
	 * @param ApiError $error Error rebuilt from the tester's payload (side effects were applied by the tester).
	 * @return void
	 */
	private function handle_me_error( ApiError $error ): void {
		switch ( ErrorPolicy::classify( $error ) ) {
			case ErrorPolicy::HARD_STOP:
				$this->on_hard_stop( $error );
				return;
			case ErrorPolicy::WAIT_RETRY_AFTER:
				$this->schedule_dispatch( max( $error->retry_after() ?? Backoff::DEFAULT_WAIT, $this->pacing_wait() ) );
				return;
			default:
				$this->retry_later( $error->code );
		}
	}

	/**
	 * Backoff 1/2/5/15 min for the dispatcher's own calls.
	 *
	 * @param string $reason Reason (for tests / debugging).
	 * @return void
	 */
	private function retry_later( string $reason ): void {
		unset( $reason );
		$this->schedule_dispatch( max( Backoff::delay( $this->rt->engine->bump_failures() ), $this->pacing_wait() ) );
	}

	/**
	 * Groups queued images by request snapshot and returns the group of the oldest image.
	 * Images without a stored request become errors.
	 *
	 * @param int[] $queued       Queued image IDs, oldest first.
	 * @param int   $context_max  TagDuck's maximum context length; images whose snapshot is over it fail here (no API call, no quota).
	 * @return array{snapshot:array{context:string,keywords:list<string>,language:string},ids:list<int>}|null
	 */
	private function first_group( array $queued, int $context_max ): ?array {
		$first = null;
		$ids   = array();
		// One query for the post meta of all scanned images instead of one per image.
		update_meta_cache( 'post', $queued );
		foreach ( $queued as $id ) {
			$request = $this->rt->attachments->request( $id );
			if ( null === $request ) {
				$this->mark_error( $id, 'request_missing', __( 'The queue request of this image is missing. Queue it again.', 'tagduck' ) );
				continue;
			}
			$snapshot = self::resolve_snapshot( $request );
			if ( mb_strlen( $snapshot['context'] ) > $context_max ) {
				// TagDuck would answer 422 invalid_field. A readable, retryable error instead (shorten and describe again).
				$this->mark_error( $id, 'context_too_long', Messages::context_too_long( $context_max ) );
				continue;
			}
			$hash = JobRepository::request_hash( $snapshot );
			if ( null === $first ) {
				$first = array(
					'hash'     => $hash,
					'snapshot' => $snapshot,
				);
			}
			if ( $hash === $first['hash'] ) {
				$ids[] = $id;
			}
		}

		return null === $first ? null : array(
			'snapshot' => $first['snapshot'],
			'ids'      => $ids,
		);
	}

	/**
	 * The snapshot that is sent: normalised, an empty language replaced by the default (an empty language is never sent).
	 *
	 * @param array{context:string,keywords:list<string>,language:string} $request Snapshot as stored on the image.
	 * @return array{context:string,keywords:list<string>,language:string}
	 */
	public static function resolve_snapshot( array $request ): array {
		$language = '' !== trim( $request['language'] ) ? trim( $request['language'] ) : Languages::default_code();

		return JobRepository::normalize_snapshot( $request['context'], $request['keywords'], $language );
	}

	/**
	 * Request hash of a stored snapshot (after language resolution).
	 *
	 * @param array{context:string,keywords:list<string>,language:string} $request Snapshot as stored on the image.
	 * @return string
	 */
	public static function hash_of( array $request ): string {
		return JobRepository::request_hash( self::resolve_snapshot( $request ) );
	}

	/**
	 * Stall rule for jobs that were never fully sent.
	 *
	 * @return void
	 */
	private function sweep(): void {
		foreach ( $this->rt->jobs->active() as $job ) {
			if ( $job->is_unsent() && $this->is_stalled( $job ) ) {
				$this->stall( $job );
			}
		}
	}

	/**
	 * Images in `sending` / `processing` whose job is gone or finished go back to the queue.
	 *
	 * @return void
	 */
	private function reconcile(): void {
		$live = array();
		foreach ( $this->rt->jobs->active() as $job ) {
			$live[ $job->id ] = true;
		}
		foreach ( $this->rt->attachments->ids_in_states( array( State::SENDING, State::PROCESSING ), self::MAX_SCAN ) as $id ) {
			$job_id = $this->rt->attachments->job_id( $id );
			if ( $job_id < 1 || ! isset( $live[ $job_id ] ) ) {
				$this->mark_requeued( $id, false );
			}
		}
	}
}
