<?php
/**
 * The queue as seen by the UI: queue images, pause, resume, cancel, status.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Access;
use TagDuck\Api\ApiError;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Db\JobRepository;
use TagDuck\Options;
use TagDuck\Settings;
use TagDuck\Timing;

defined( 'ABSPATH' ) || exit;

/**
 * Every operation here is local except canceling jobs that TagDuck already
 * holds. Whoever calls it checks the capability (Access::CAP; per attachment `edit_post` is checked in enqueue(); the capability itself requires `upload_files`).
 */
class Manager extends Worker {

	/** Safety limit of the "Cancel all" loop (500 images per round). */
	private const CANCEL_MAX_ROUNDS = 200;

	/**
	 * Seconds to wait before retry 1, 2 and 3 of a failed remote cancel (1 / 5 / 15 minutes). A job TagDuck still
	 * holds as open blocks a `too_many_open_jobs` slot (Free has two), so it is worth a few more tries.
	 */
	public const CANCEL_RETRY_DELAYS = array( 60, 300, 900 );

	/**
	 * While the global gates are closed (no key, key rejected, plugin blocked) a remote cancel is not dropped but tried
	 * again every 15 minutes, at most 672 times (7 days: TagDuck expires the job by then anyway).
	 */
	public const CANCEL_GATE_DELAY = 15 * MINUTE_IN_SECONDS;

	/** Most deferrals of one remote cancel (see CANCEL_GATE_DELAY). */
	public const CANCEL_GATE_MAX = 672;

	/**
	 * Eligibility rules.
	 *
	 * @var Eligibility
	 */
	private Eligibility $eligibility;

	/**
	 * Constructor.
	 *
	 * @param Runtime|null     $rt          Services.
	 * @param Eligibility|null $eligibility Eligibility rules.
	 */
	public function __construct( ?Runtime $rt = null, ?Eligibility $eligibility = null ) {
		$rt = $rt ?? new Runtime();
		parent::__construct( $rt );
		$this->eligibility = $eligibility ?? new Eligibility( $rt->attachments, $rt->files );
	}

	/**
	 * Queues images with the current generation defaults as their request snapshot.
	 *
	 * Per attachment the user needs `edit_post`. Unsupported / missing / too
	 * large files are stored as `skipped`; the other skips leave no trace.
	 *
	 * @param int[]                                                            $ids      Attachment IDs.
	 * @param array{context:string,keywords:list<string>,language:string}|null $snapshot Per-batch request (already normalised); null = the Settings defaults.
	 * @return array{queued:int,skipped:array<string,int>,replaced:int} skipped: reason code => count; replaced: queued images that already had a suggestion (the new one replaces it).
	 */
	public function enqueue( array $ids, ?array $snapshot = null ): array {
		if ( null === $snapshot ) {
			$settings = Settings::get();
			$snapshot = JobRepository::normalize_snapshot( $settings['context'], $settings['keywords'], $settings['language'] );
		}
		$queued   = 0;
		$replaced = 0;
		$skipped  = array();
		$now      = $this->rt->now();

		foreach ( array_values( array_unique( array_map( 'intval', $ids ) ) ) as $id ) {
			if ( $id < 1 || ! current_user_can( 'edit_post', $id ) ) {
				$skipped[ Messages::NO_PERMISSION ] = ( $skipped[ Messages::NO_PERMISSION ] ?? 0 ) + 1;
				continue;
			}
			$check = $this->eligibility->evaluate( $id );
			if ( ! $check['eligible'] ) {
				$reason = $check['reason'];
				if ( Eligibility::is_persisted_skip( $reason ) ) {
					$this->rt->attachments->set_state( $id, State::SKIPPED );
					$this->rt->attachments->set_error( $id, $reason, Messages::skip_message( $reason ), $now );
					$this->rt->attachments->clear_job( $id );
				}
				$skipped[ $reason ] = ( $skipped[ $reason ] ?? 0 ) + 1;
				continue;
			}
			// An older suggestion stays until the new one arrives.
			if ( null !== $this->rt->attachments->suggestion( $id ) ) {
				++$replaced;
			}
			$this->rt->attachments->set_request( $id, $snapshot );
			$this->rt->attachments->set_state( $id, State::QUEUED );
			$this->rt->attachments->clear_error( $id );
			$this->rt->attachments->clear_job( $id );
			$this->rt->attachments->set_requeues( $id, 0 );
			++$queued;
		}

		if ( $queued > 0 ) {
			Timing::event(
				'user_start',
				array(
					'count'  => $queued,
					'reason' => 'library',
				)
			);
			$this->kick();
		}

		return array(
			'queued'   => $queued,
			'skipped'  => $skipped,
			'replaced' => $replaced,
		);
	}

	/**
	 * Wakes the dispatcher unless a run is already scheduled (it may be waiting out a backoff on purpose).
	 *
	 * @return void
	 */
	public function kick(): void {
		$this->rt->scheduler->ensure( $this->rt->now(), self::HOOK_DISPATCH );
		$this->ensure_watchdog();
		// Do not wait for the next WP-Cron tick: the dispatch -> upload -> submit chain runs in one async queue run.
		$this->rt->scheduler->kick();
	}

	/**
	 * Wakes everything now: dispatcher, uploaders and pollers of open jobs (after Resume or a new key,
	 * when earlier runs may have ended at a closed gate).
	 *
	 * @return void
	 */
	public function kick_all(): void {
		$this->schedule_dispatch();
		$this->ensure_watchdog();
		foreach ( $this->rt->jobs->active() as $job ) {
			if ( JobRepository::STATUS_SUBMITTED === $job->status ) {
				$this->schedule_poll( $job->id );
			} elseif ( JobRepository::STATUS_UPLOADING === $job->status ) {
				$this->schedule_upload( $job->id );
			}
		}
		$this->rt->scheduler->kick();
	}

	/**
	 * Manual pause (only the dispatcher stops).
	 *
	 * @return void
	 */
	public function pause(): void {
		$this->rt->pause->pause( Pause::MANUAL, null, null, '', $this->rt->now() );
	}

	/**
	 * Resume: lifts any pause (manual, quota or error) and wakes the engine.
	 *
	 * @return void
	 */
	public function resume(): void {
		$this->rt->pause->resume();
		$this->rt->engine->reset_failures();
		$this->rt->tester->clear_cache();
		$this->kick_all();
	}

	/**
	 * Cancel all: queued images are canceled; jobs TagDuck already holds are canceled
	 * there (best effort, by a background action, never in this request) and the poller
	 * collects what still finishes (those images become suggestions, the quota is spent).
	 *
	 * With `$author` only that user's images are canceled: their queued images, and their images inside jobs. A job
	 * that still carries somebody else's unfinished images keeps running for them (the canceled images are just
	 * detached from it; a result TagDuck still returns for them is ignored); the remote job is canceled only when
	 * no one else's image is left in it.
	 *
	 * @param int|null $author User ID to limit the cancel to (null = everyone's images).
	 * @return array{queued:int,jobs:int} Images canceled locally, jobs canceled / being canceled.
	 */
	public function cancel_all( ?int $author = null ): array {
		$canceled = 0;
		for ( $round = 0; $round < self::CANCEL_MAX_ROUNDS; ++$round ) {
			$ids = $this->rt->attachments->ids_in_states( array( State::QUEUED ), 500, $author );
			if ( array() === $ids ) {
				break;
			}
			foreach ( $ids as $id ) {
				$this->mark_canceled( $id );
				++$canceled;
			}
		}

		$jobs = 0;
		foreach ( $this->rt->jobs->active() as $job ) {
			if ( null !== $author ) {
				$all  = $this->unfinished_ids( $job );
				$mine = array_values( array_filter( $all, fn( int $id ): bool => $this->rt->attachments->author( $id ) === $author ) );
				if ( array() === $mine ) {
					continue;
				}
				if ( count( $mine ) < count( $all ) ) {
					// Somebody else's images still ride in this job: only detach the caller's.
					foreach ( $mine as $id ) {
						$this->mark_canceled( $id );
					}
					++$jobs;
					continue;
				}
			}
			++$jobs;
			if ( $job->is_unsent() ) {
				foreach ( $this->unfinished_ids( $job ) as $id ) {
					$this->mark_canceled( $id );
				}
				$this->end_job( $job, JobRepository::STATUS_CANCELED, 'canceled_by_user' );
				$this->rt->scheduler->unschedule_all( self::HOOK_UPLOAD, array( $job->id ) );
				$this->schedule_remote_cancel( $job->remote_job_id );
				continue;
			}
			$this->schedule_remote_cancel( $job->remote_job_id );
			$this->schedule_poll( $job->id );
		}

		return array(
			'queued' => $canceled,
			'jobs'   => $jobs,
		);
	}

	/**
	 * Schedules the best-effort remote cancel of a job (no HTTP in the current request).
	 *
	 * @param string $remote_job_id TagDuck job id ('' = never created there).
	 * @return void
	 */
	private function schedule_remote_cancel( string $remote_job_id ): void {
		if ( '' !== $remote_job_id ) {
			$this->rt->scheduler->schedule_single( $this->rt->now(), self::HOOK_CANCEL, array( $remote_job_id, 0 ), true );
		}
	}

	/**
	 * Closes every job that is still in flight because the API key was replaced by a different
	 * one or removed: those jobs belong to the old key and can never be collected. Nothing is sent to TagDuck for them
	 * (the new key belongs to another account), and waiting remote cancels are dropped. Their
	 * unfinished images go back to the queue WITHOUT counting as "TagDuck lost the image", and
	 * a one-time admin notice tells that sending them again may use quota again.
	 *
	 * @return int Images put back in the queue.
	 */
	public function close_jobs_for_key_change(): int {
		$returned = 0;
		foreach ( $this->rt->jobs->active() as $job ) {
			foreach ( $this->unfinished_ids( $job ) as $id ) {
				$this->mark_requeued( $id, false );
				++$returned;
			}
			$this->end_job( $job, JobRepository::STATUS_CANCELED, 'key_changed' );
			$this->rt->scheduler->unschedule_all( self::HOOK_UPLOAD, array( $job->id ) );
			$this->rt->scheduler->unschedule_all( self::HOOK_POLL, array( $job->id ) );
		}
		// Waiting remote cancels belong to the old key too: with the new key they would reach another account's jobs.
		// They are dropped, never re-sent (TagDuck's own expiry frees those jobs).
		$this->rt->scheduler->unschedule_all( self::HOOK_CANCEL );
		if ( $returned > 0 ) {
			update_option( Options::KEY_CHANGE_NOTICE, $returned + (int) get_option( Options::KEY_CHANGE_NOTICE, 0 ), false );
		}

		return $returned;
	}

	/**
	 * POST /jobs/{id}/cancel, best effort. Entry point of the `tagduck_cancel_remote` action, shared by "Cancel all"
	 * of the queue and by dismissing an import.
	 *
	 * Retried up to three times (after 1 / 5 / 15 minutes; the attempt counter is the action's second argument) when
	 * the failure may pass: 5xx, 429 (waiting at least `Retry-After`) and network errors. 404 / 410 (TagDuck no
	 * longer has the job), 401 / 403 and every other answer are final. After the last retry it gives up silently —
	 * TagDuck's own expiry frees the slot anyway.
	 *
	 * While the gates are closed nothing is sent and the cancel is not lost: it waits CANCEL_GATE_DELAY and tries again
	 * (the third argument counts those waits, up to CANCEL_GATE_MAX), so the job's open-job slot is freed once TagDuck
	 * can be reached again. These waits do not use up the three retries.
	 *
	 * @param string $remote_job_id TagDuck job id.
	 * @param int    $attempt       Number of retries already made (0 = first try).
	 * @param int    $deferrals     Number of times the cancel already waited for the gates to open.
	 * @return void
	 */
	public function run_remote_cancel( string $remote_job_id, int $attempt = 0, int $deferrals = 0 ): void {
		if ( '' === $remote_job_id ) {
			return;
		}
		$client = $this->gates_open() ? $this->rt->client() : null;
		if ( null === $client ) {
			if ( $deferrals >= 0 && $deferrals < self::CANCEL_GATE_MAX ) {
				$this->rt->scheduler->schedule_single( $this->rt->now() + self::CANCEL_GATE_DELAY, self::HOOK_CANCEL, array( $remote_job_id, max( 0, $attempt ), $deferrals + 1 ), true );
			}
			return;
		}
		$result = $client->cancel_job( $remote_job_id );
		if ( $result instanceof ApiError ) {
			ErrorPolicy::apply_side_effects( $result );
			$this->note_rate_limit( $result->rate_limit );
			$this->retry_remote_cancel( $remote_job_id, $attempt, $result );
			return;
		}
		$this->note_rate_limit( $result->rate_limit );
	}

	/**
	 * Schedules the next try of a failed remote cancel when the failure is the kind that passes.
	 *
	 * @param string   $remote_job_id TagDuck job id.
	 * @param int      $attempt       Retries already made.
	 * @param ApiError $error         The failure.
	 * @return void
	 */
	private function retry_remote_cancel( string $remote_job_id, int $attempt, ApiError $error ): void {
		$retryable = 0 === $error->status || $error->status >= 500 || 429 === $error->status;
		if ( ! $retryable || $attempt < 0 || $attempt >= count( self::CANCEL_RETRY_DELAYS ) ) {
			return;
		}
		$delay = max( self::CANCEL_RETRY_DELAYS[ $attempt ], $error->retry_after() ?? 0, $this->pacing_wait() );
		$this->rt->scheduler->schedule_single( $this->rt->now() + $delay, self::HOOK_CANCEL, array( $remote_job_id, $attempt + 1 ), true );
	}

	/**
	 * Snapshot for the queue page / REST (no API call; quota comes from the cached `/me`).
	 *
	 * @param bool $is_admin Whether the viewer may manage settings (sees why TagDuck is stopped).
	 * @return array<string,mixed>
	 */
	public function status( bool $is_admin ): array {
		$now      = $this->rt->now();
		$counts   = $this->rt->attachments->counts();
		$cached   = $this->rt->tester->cached();
		$data     = ( null !== $cached && isset( $cached['data'] ) && is_array( $cached['data'] ) ) ? $cached['data'] : array();
		$pause    = $this->rt->pause->get();
		$reason   = $this->rt->gates->closed_reason();
		$jobs     = array();
		$statuses = self::job_status_labels();

		foreach ( $this->rt->jobs->active() as $job ) {
			$left   = count( $this->rt->attachments->ids_for_job( $job->id, array( State::SENDING, State::PROCESSING ) ) );
			$jobs[] = array(
				'id'           => $job->id,
				'done'         => max( 0, $job->image_count - $left ),
				'total'        => $job->image_count,
				'status'       => $job->status,
				'statusLabel'  => $statuses[ $job->status ] ?? $job->status,
				'progress'     => sprintf(
					/* translators: 1: images finished, 2: images in the job. */
					__( '%1$d of %2$d', 'tagduck' ),
					max( 0, $job->image_count - $left ),
					$job->image_count
				),
				'lastProgress' => sprintf(
					/* translators: %s: time span such as "5 minutes". */
					__( '%s ago', 'tagduck' ),
					human_time_diff( $job->progress_at(), $now )
				),
			);
		}

		if ( Timing::enabled() ) {
			Timing::event(
				'rest_queue_status',
				array(
					'counts'  => $counts,
					'jobs'    => count( $jobs ),
					'delayed' => $this->rt->scheduler->has_overdue( 5 * MINUTE_IN_SECONDS, $now ),
				)
			);
		}

		return array(
			'counts'     => $counts,
			'jobs'       => $jobs,
			'available'  => isset( $data['available'] ) && is_numeric( $data['available'] ) ? (int) $data['available'] : null,
			'monthly'    => isset( $data['monthlyQuotaRemaining'] ) && is_numeric( $data['monthlyQuotaRemaining'] ) ? (int) $data['monthlyQuotaRemaining'] : null,
			'credits'    => isset( $data['creditBalance'] ) && is_numeric( $data['creditBalance'] ) ? (int) $data['creditBalance'] : null,
			'inFlight'   => isset( $data['inFlight'] ) && is_numeric( $data['inFlight'] ) ? (int) $data['inFlight'] : null,
			'paused'     => null === $pause ? null : array(
				'reason'    => $pause['reason'],
				'available' => $pause['available'],
				'message'   => $this->pause_text( $pause, $is_admin ),
			),
			'stopped'    => '' !== $reason,
			'stopReason' => $is_admin ? $reason : '',
			'stopText'   => $this->stop_text( $reason, $is_admin ),
			'delayed'    => $this->rt->scheduler->has_overdue( 5 * MINUTE_IN_SECONDS, $now ),
			'canControl' => Access::can_control_queue(),
		);
	}

	/**
	 * Why the dispatcher is paused, in words the viewer may see. Plugin-level
	 * errors are an administrator matter.
	 *
	 * @param array{reason:string,at:int,available:int|null,totalRemaining:int|null,message:string} $pause    Pause.
	 * @param bool                                                                                  $is_admin Whether the viewer manages settings.
	 * @return string
	 */
	private function pause_text( array $pause, bool $is_admin ): string {
		if ( Pause::QUOTA === $pause['reason'] ) {
			return null !== $pause['available']
				? sprintf(
					/* translators: %d: images available in the TagDuck quota right now. */
					_n(
						'TagDuck is paused: not enough TagDuck quota (%d image available right now). Queued images wait. Resume when there is quota again.',
						'TagDuck is paused: not enough TagDuck quota (%d images available right now). Queued images wait. Resume when there is quota again.',
						$pause['available'],
						'tagduck'
					),
					$pause['available']
				)
				: __( 'TagDuck is paused: there is no TagDuck quota left. Queued images wait. Resume when there is quota again.', 'tagduck' );
		}
		if ( Pause::ERROR === $pause['reason'] ) {
			return $is_admin && '' !== $pause['message']
				/* translators: %s: reason. */
				? sprintf( __( 'TagDuck is paused because of a problem: %s', 'tagduck' ), $pause['message'] )
				: __( 'TagDuck is paused: ask a site administrator.', 'tagduck' );
		}

		return __( 'TagDuck is paused. Queued images wait until you resume.', 'tagduck' );
	}

	/**
	 * Text for a closed global gate; non-administrators never see key details.
	 *
	 * @param string $reason   Gates::* reason ('' = open).
	 * @param bool   $is_admin Whether the viewer manages settings.
	 * @return string
	 */
	private function stop_text( string $reason, bool $is_admin ): string {
		if ( '' === $reason || Gates::NOT_CONNECTED === $reason ) {
			return '';
		}

		return $is_admin
			? __( 'TagDuck is stopped until the problem described in the notice above is fixed (see also the TagDuck settings).', 'tagduck' )
			: __( 'TagDuck is paused: ask a site administrator.', 'tagduck' );
	}

	/**
	 * Translated job status labels.
	 *
	 * @return array<string,string>
	 */
	public static function job_status_labels(): array {
		return array(
			JobRepository::STATUS_CREATING      => __( 'Creating', 'tagduck' ),
			JobRepository::STATUS_UPLOADING     => __( 'Sending images', 'tagduck' ),
			JobRepository::STATUS_SUBMITTED     => __( 'Processing', 'tagduck' ),
			JobRepository::STATUS_DONE          => __( 'Done', 'tagduck' ),
			JobRepository::STATUS_PARTIAL_ERROR => __( 'Done with errors', 'tagduck' ),
			JobRepository::STATUS_CANCELED      => __( 'Canceled', 'tagduck' ),
			JobRepository::STATUS_EXPIRED       => __( 'Expired', 'tagduck' ),
			JobRepository::STATUS_STALLED       => __( 'Stalled', 'tagduck' ),
			JobRepository::STATUS_FAILED        => __( 'Failed', 'tagduck' ),
		);
	}
}
