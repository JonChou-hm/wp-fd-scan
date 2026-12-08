<?php
/**
 * Follows a submitted import until TagDuck has processed every photo.
 *
 * @package TagDuck
 */

namespace TagDuck\Import;

use TagDuck\Api\ApiError;
use TagDuck\Api\ErrorPolicy;
use TagDuck\Api\Response;
use TagDuck\Options;
use TagDuck\Queue\Backoff;
use TagDuck\Queue\Lock;
use TagDuck\Queue\Messages;
use TagDuck\Queue\Poller;
use TagDuck\Queue\Runtime;
use TagDuck\Timing;

defined( 'ABSPATH' ) || exit;

/**
 * Entry point of the `tagduck_import_poll` Action Scheduler action. Polls `GET /jobs/{id}`, writes each
 * photo's result (final file name, description, keywords, location, error) to the items table, backs off on
 * transient failures (1/2/5/15 minutes), obeys Retry-After and the pacing the other workers share, and gives
 * up after an hour without progress. Independent of the metadata-only queue: it never pauses or wakes it.
 */
class ImportPoller {

	public const HOOK = 'tagduck_import_poll';

	/** Seconds after submit until the first poll when the submit response has no `pollAfterSeconds`. */
	public const FIRST_POLL = 10;

	/** Longest first-poll delay taken from the server (seconds). */
	public const MAX_FIRST_POLL = 300;

	/** Seconds until the next look while the API gates are closed (no call is made meanwhile). */
	public const CLOSED_RETRY = 900;

	/** Lifetime of the per-import poll lock in seconds. */
	public const LOCK_TTL = 30;

	/** Seconds after which an Action Scheduler poll retries when a live refresh holds the lock. */
	public const LOCK_RETRY = 5;

	/** Poll interval when TagDuck gives none. */
	public const FALLBACK_POLL = 30;

	/**
	 * Delay of the first poll: `pollAfterSeconds` of the submit response (1 s to MAX_FIRST_POLL), else FIRST_POLL.
	 *
	 * @param mixed $data Decoded submit response.
	 * @return int Seconds.
	 */
	public static function first_poll_delay( $data ): int {
		if ( is_array( $data ) && isset( $data['pollAfterSeconds'] ) && is_numeric( $data['pollAfterSeconds'] ) ) {
			return min( self::MAX_FIRST_POLL, max( 1, (int) $data['pollAfterSeconds'] ) );
		}

		return self::FIRST_POLL;
	}

	/**
	 * Services.
	 *
	 * @var Runtime
	 */
	private Runtime $rt;

	/**
	 * Tables.
	 *
	 * @var ImportRepository
	 */
	private ImportRepository $repo;

	/**
	 * Constructor.
	 *
	 * @param Runtime|null          $rt   Services.
	 * @param ImportRepository|null $repo Tables.
	 */
	public function __construct( ?Runtime $rt = null, ?ImportRepository $repo = null ) {
		$this->rt   = $rt ?? new Runtime();
		$this->repo = $repo ?? new ImportRepository();
	}

	/**
	 * One poll.
	 *
	 * @param int $import_id Import id.
	 * @return void
	 */
	public function run( int $import_id ): void {
		$this->retention();
		if ( ! $this->rt->gates->is_open() ) {
			// Keys and plugin versions can be fixed later: keep a slow poll alive instead of stranding the import.
			$open = $this->repo->find( $import_id );
			if ( null !== $open && Status::PROCESSING === $open['status'] ) {
				$this->schedule( $import_id, self::CLOSED_RETRY );
			}
			return;
		}
		$wait = $this->pacing_wait();
		if ( $wait > 0 ) {
			$this->schedule( $import_id, $wait );
			return;
		}
		$lock = self::lock_for( $import_id );
		if ( ! $lock->acquire( $this->rt->now() ) ) {
			// A live refresh is polling this very import right now; it reschedules the next poll itself, this is the safety net.
			$this->schedule( $import_id, self::LOCK_RETRY );
			return;
		}
		try {
			$this->poll_once( $import_id );
		} finally {
			$lock->release();
		}
	}

	/**
	 * Live poll for the open Import screen. Same code path as the Action Scheduler poll (poll_once()), but only when
	 * the stored state is at least `pollAfterSeconds` old (`next_poll_at`: last poll + server pacing, or a deliberate
	 * backoff), no rate-limit pause is running and nobody else is polling the import.
	 *
	 * @param int $import_id Import id.
	 * @return string `polled`, or why not: `closed`, `idle`, `fresh`, `rate_limited`, `locked`.
	 */
	public function refresh( int $import_id ): string {
		$outcome = $this->try_refresh( $import_id );
		if ( Timing::enabled() ) {
			Timing::event(
				'live_poll',
				array(
					'import' => $import_id,
					'reason' => $outcome,
				)
			);
		}

		return $outcome;
	}

	/**
	 * Guards of refresh().
	 *
	 * @param int $import_id Import id.
	 * @return string See refresh().
	 */
	private function try_refresh( int $import_id ): string {
		if ( ! $this->rt->gates->is_open() ) {
			return 'closed';
		}
		$import = $this->repo->find( $import_id );
		if ( null === $import || Status::PROCESSING !== $import['status'] || '' === $import['remote_job_id'] ) {
			return 'idle';
		}
		if ( ! $this->is_stale( $import ) ) {
			return 'fresh';
		}
		if ( $this->pacing_wait() > 0 ) {
			return 'rate_limited';
		}
		$lock = self::lock_for( $import_id );
		if ( ! $lock->acquire( $this->rt->now() ) ) {
			return 'locked';
		}
		try {
			// Another process may have polled between the first check and the lock.
			$again = $this->repo->find( $import_id );
			if ( null === $again || ! $this->is_stale( $again ) ) {
				return 'fresh';
			}
			$this->poll_once( $import_id );
		} finally {
			$lock->release();
		}

		return 'polled';
	}

	/**
	 * Whether the stored state is old enough to ask TagDuck again.
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return bool
	 */
	private function is_stale( array $import ): bool {
		return Status::PROCESSING === $import['status'] && ( null === $import['next_poll_at'] || (int) $import['next_poll_at'] <= $this->rt->now() );
	}

	/**
	 * The lock of one import's poll.
	 *
	 * @param int $import_id Import id.
	 * @return Lock
	 */
	public static function lock_for( int $import_id ): Lock {
		return new Lock( Options::POLL_LOCK_PREFIX . 'import_' . $import_id, self::LOCK_TTL );
	}

	/**
	 * The one implementation of "ask TagDuck about the import and apply the answer" (Action Scheduler poll and live
	 * poll). The caller holds the import lock. Applying is idempotent: photos already stored are left alone and a
	 * closed import is never reopened.
	 *
	 * @param int $import_id Import id.
	 * @return void
	 */
	private function poll_once( int $import_id ): void {
		$import = $this->repo->find( $import_id );
		if ( null === $import || Status::PROCESSING !== $import['status'] || '' === $import['remote_job_id'] ) {
			return;
		}
		$client = $this->rt->client();
		if ( null === $client ) {
			return;
		}
		$result = $client->get_job( $import['remote_job_id'] );
		if ( Timing::enabled() ) {
			$this->log_poll( $import_id, $result );
		}
		// The person may have canceled or dismissed the import while the request was running: that wins.
		$fresh = $this->repo->find( $import_id );
		if ( null === $fresh || Status::PROCESSING !== $fresh['status'] ) {
			return;
		}
		$import = $fresh;
		if ( $result instanceof ApiError ) {
			$this->on_error( $import, $result );
			return;
		}
		$this->note_rate_limit( $result->rate_limit );
		$this->on_success( $import, $result->data, $result->rate_limit->retry_after );
	}

	/**
	 * Timing log only: one line per poll with the remote status, `lastProgressAt` and `pollAfterSeconds`.
	 *
	 * @param int               $import_id Import id.
	 * @param Response|ApiError $result    Result of GET /jobs/{id}.
	 * @return void
	 */
	private function log_poll( int $import_id, $result ): void {
		if ( $result instanceof ApiError ) {
			Timing::event(
				'import_poll',
				array(
					'import' => $import_id,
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
			if ( 'done' === $status && isset( $image['clientRef'] ) && is_scalar( $image['clientRef'] ) && ctype_digit( (string) $image['clientRef'] ) ) {
				$done[] = (int) $image['clientRef'];
			}
		}
		Timing::event(
			'import_poll',
			array(
				'import'           => $import_id,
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
	 * @param array<string,mixed> $import ImportRow.
	 * @param ApiError            $error  Error.
	 * @return void
	 */
	private function on_error( array $import, ApiError $error ): void {
		$action = ErrorPolicy::handle( $error );
		$this->note_rate_limit( $error->rate_limit );

		if ( ErrorPolicy::HARD_STOP === $action ) {
			// Rejected key / unsupported plugin: the gates are closed now; the screen explains it. Nothing more to do here.
			$this->repo->update( $import['id'], array( 'last_error' => $error->code ) );
			$this->schedule( $import['id'], self::CLOSED_RETRY );
			return;
		}
		if ( ErrorPolicy::REQUEUE_IMAGES === $action ) {
			// 404 / 410: TagDuck no longer has the job.
			$this->finish_items( $import['id'], 'job_expired', Messages::image_error( 'stalled' ) );
			$this->repo->update_while(
				$import['id'],
				Status::PROCESSING,
				array(
					'status'       => 'job_expired' === $error->code ? Status::EXPIRED : Status::FAILED,
					'last_error'   => $error->code,
					'next_poll_at' => null,
				)
			);
			return;
		}
		if ( $this->stalled( $import ) ) {
			$this->stall( $import );
			return;
		}
		if ( ErrorPolicy::WAIT_RETRY_AFTER === $action ) {
			$delay = max( $error->retry_after() ?? Backoff::DEFAULT_WAIT, $this->pacing_wait() );
		} else {
			$failures = $import['failures'] + 1;
			$this->repo->update(
				$import['id'],
				array(
					'failures'   => $failures,
					'last_error' => $error->code,
				)
			);
			$delay = max( Backoff::delay( $failures ), $this->pacing_wait() );
		}
		$this->schedule( $import['id'], $delay );
	}

	/**
	 * A successful poll.
	 *
	 * @param array<string,mixed> $import      ImportRow.
	 * @param array<string,mixed> $data        Job object.
	 * @param int|null            $retry_after `Retry-After` header.
	 * @return void
	 */
	private function on_success( array $import, array $data, ?int $retry_after ): void {
		$now    = $this->rt->now();
		$by_ref = array();
		foreach ( $this->repo->items( $import['id'] ) as $item ) {
			$by_ref[ (string) $item['id'] ] = $item;
		}
		$rename   = ! array_key_exists( 'rename', $import['settings'] ) || ! empty( $import['settings']['rename'] );
		$pending  = 0;
		$bad      = 0;
		$progress = false;
		$images   = isset( $data['images'] ) && is_array( $data['images'] ) ? $data['images'] : array();

		foreach ( $images as $image ) {
			if ( ! is_array( $image ) ) {
				continue;
			}
			$status = isset( $image['status'] ) && is_string( $image['status'] ) ? $image['status'] : '';
			if ( in_array( $status, array( 'pending', 'processing' ), true ) ) {
				++$pending;
			}
			$ref = isset( $image['clientRef'] ) ? (string) $image['clientRef'] : '';
			if ( ! isset( $by_ref[ $ref ] ) ) {
				continue;
			}
			$item_id = $by_ref[ $ref ]['id'];
			if ( Status::ITEM_DISMISSED === $by_ref[ $ref ]['status'] ) {
				// Removed by the user: it still counts as a failed photo for the import's final status, but never comes back.
				if ( in_array( $status, array( 'error', 'moderation_rejected' ), true ) ) {
					++$bad;
					$progress = true;
				}
				continue;
			}
			$remote = isset( $image['id'] ) && is_string( $image['id'] ) ? mb_substr( $image['id'], 0, 64 ) : '';
			switch ( $status ) {
				case 'done':
					if ( ! self::has_description( $image ) ) {
						$this->mark_error( $item_id, 'processing_failed', Messages::image_error( 'processing_failed' ), $remote );
						++$bad;
					} else {
						$this->store_result( $by_ref[ $ref ], $image, $remote, $rename );
					}
					$progress = true;
					break;
				case 'error':
				case 'moderation_rejected':
					$error   = isset( $image['error'] ) && is_array( $image['error'] ) ? $image['error'] : array();
					$code    = 'moderation_rejected' === $status ? 'moderation_rejected' : ( isset( $error['code'] ) && is_string( $error['code'] ) ? $error['code'] : 'processing_failed' );
					$message = isset( $error['message'] ) && is_string( $error['message'] ) ? sanitize_text_field( $error['message'] ) : '';
					if ( in_array( $code, ErrorPolicy::REJECTING_CODES, true ) ) {
						ErrorPolicy::apply_side_effects( new ApiError( $code, 0, $message ) );
					}
					$this->mark_error( $item_id, $code, Messages::image_error( $code, $message ), $remote, 'moderation_rejected' === $status ? Status::ITEM_MODERATION : Status::ITEM_ERROR );
					++$bad;
					$progress = true;
					break;
				case 'canceled':
					$this->repo->update_item( $item_id, array( 'status' => Status::ITEM_CANCELED ) );
					++$bad;
					$progress = true;
					break;
				case 'processing':
					$this->repo->update_item( $item_id, array( 'status' => Status::ITEM_PROCESSING ) );
					break;
				default:
					break;
			}
		}

		$api_progress = isset( $data['lastProgressAt'] ) && is_string( $data['lastProgressAt'] ) ? strtotime( $data['lastProgressAt'] ) : false;
		$last         = max( (int) $import['last_progress_at'], false === $api_progress ? 0 : $api_progress, $progress ? $now : 0 );
		$api_status   = isset( $data['status'] ) && is_string( $data['status'] ) ? $data['status'] : '';

		if ( 'expired' === $api_status ) {
			$this->finish_items( $import['id'], 'job_expired', Messages::image_error( 'stalled' ) );
			$this->repo->update_while(
				$import['id'],
				Status::PROCESSING,
				array(
					'status'       => Status::EXPIRED,
					'last_error'   => 'job_expired',
					'next_poll_at' => null,
				)
			);
			return;
		}

		if ( 0 === $pending ) {
			$this->repo->update_while(
				$import['id'],
				Status::PROCESSING,
				array(
					'status'           => self::final_status( $api_status, $bad ),
					'last_progress_at' => $last,
					'failures'         => 0,
					'last_error'       => '',
					'next_poll_at'     => null,
				)
			);
			$this->rt->tester->clear_cache();
			return;
		}

		if ( ( $now - $last ) >= $this->stall_threshold() ) {
			$this->stall( $import );
			return;
		}
		$poll_after = isset( $data['pollAfterSeconds'] ) && is_numeric( $data['pollAfterSeconds'] ) ? max( 1, (int) $data['pollAfterSeconds'] ) : self::FALLBACK_POLL;
		$delay      = max( $poll_after, $retry_after ?? 0, $this->pacing_wait() );
		$this->repo->update(
			$import['id'],
			array(
				'last_progress_at' => $last,
				'failures'         => 0,
				'last_error'       => '',
			)
		);
		$this->schedule( $import['id'], $delay );
	}

	/**
	 * Final local status of a finished import.
	 *
	 * @param string $api_status Job status from TagDuck.
	 * @param int    $bad        Photos that ended in error or canceled in this poll.
	 * @return string
	 */
	public static function final_status( string $api_status, int $bad ): string {
		if ( 'canceled' === $api_status ) {
			return Status::CANCELED;
		}
		if ( 'partial_error' === $api_status || $bad > 0 ) {
			return Status::PARTIAL_ERROR;
		}

		return Status::DONE;
	}

	/**
	 * Writes the result of a finished photo.
	 *
	 * A photo that is already stored is left alone: the person may have edited it since, and a repeated
	 * poll must not bring back TagDuck's text.
	 *
	 * @param array<string,mixed> $item   ItemRow.
	 * @param array<string,mixed> $image   API image.
	 * @param string              $remote  Remote image id.
	 * @param bool                $rename  Whether the import renames files (off = the original names are kept).
	 * @return void
	 */
	private function store_result( array $item, array $image, string $remote, bool $rename ): void {
		if ( Status::ITEM_DONE === $item['status'] ) {
			return;
		}
		$item_id  = $item['id'];
		$keywords = array();
		foreach ( isset( $image['keywords'] ) && is_array( $image['keywords'] ) ? $image['keywords'] : array() as $keyword ) {
			if ( is_string( $keyword ) ) {
				$keyword = trim( mb_substr( sanitize_text_field( $keyword ), 0, 50 ) );
				if ( '' !== $keyword && count( $keywords ) < 50 ) {
					$keywords[] = $keyword;
				}
			}
		}
		$lat = isset( $image['latitude'] ) && is_numeric( $image['latitude'] ) ? (float) $image['latitude'] : null;
		$lng = isset( $image['longitude'] ) && is_numeric( $image['longitude'] ) ? (float) $image['longitude'] : null;
		$this->repo->update_item(
			$item_id,
			array(
				'status'          => Status::ITEM_DONE,
				'remote_image_id' => $remote,
				'error_code'      => '',
				'error_message'   => '',
				// Without renaming TagDuck still made an AI name; it is ignored and the original name is kept (as .jpg).
				'final_filename'  => $rename
					? ( isset( $image['filename'] ) && is_string( $image['filename'] ) ? mb_substr( sanitize_file_name( $image['filename'] ), 0, 190 ) : '' )
					: FileNames::from_original( $item['original_name'] ),
				'description'     => mb_substr( trim( sanitize_text_field( (string) $image['description'] ) ), 0, 2000 ),
				'keywords'        => $keywords,
				'latitude'        => null !== $lat && null !== $lng && abs( $lat ) <= 90 && abs( $lng ) <= 180 ? $lat : null,
				'longitude'       => null !== $lat && null !== $lng && abs( $lat ) <= 90 && abs( $lng ) <= 180 ? $lng : null,
			)
		);
		Timing::event(
			'result_written',
			array(
				'import' => $item['import_id'],
				'item'   => $item_id,
				'status' => 'done',
			)
		);
	}

	/**
	 * Marks a photo failed.
	 *
	 * @param int    $item_id Item id.
	 * @param string $code    Machine code.
	 * @param string $message Readable message.
	 * @param string $remote  Remote image id.
	 * @param string $status  Item status.
	 * @return void
	 */
	private function mark_error( int $item_id, string $code, string $message, string $remote, string $status = Status::ITEM_ERROR ): void {
		$this->repo->update_item(
			$item_id,
			array(
				'status'          => $status,
				'remote_image_id' => $remote,
				'error_code'      => sanitize_text_field( $code ),
				'error_message'   => mb_substr( sanitize_text_field( $message ), 0, 255 ),
			)
		);
		Timing::event(
			'result_written',
			array(
				'item'   => $item_id,
				'status' => $status,
				'reason' => $code,
			)
		);
	}

	/**
	 * Gives every unfinished photo an error.
	 *
	 * @param int    $import_id Import id.
	 * @param string $code      Machine code.
	 * @param string $message   Readable message.
	 * @return void
	 */
	private function finish_items( int $import_id, string $code, string $message ): void {
		foreach ( $this->repo->items( $import_id ) as $item ) {
			if ( in_array( $item['status'], array( Status::ITEM_PENDING, Status::ITEM_PROCESSING, Status::ITEM_UPLOADED ), true ) ) {
				$this->mark_error( $item['id'], $code, $message, $item['remote_image_id'] );
			}
		}
	}

	/**
	 * No progress for too long: the unfinished photos become errors and the remote job is canceled best-effort.
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return void
	 */
	private function stall( array $import ): void {
		$this->finish_items( $import['id'], 'stalled', Messages::image_error( 'stalled' ) );
		$this->repo->update_while(
			$import['id'],
			Status::PROCESSING,
			array(
				'status'       => Status::PARTIAL_ERROR,
				'last_error'   => 'stalled',
				'next_poll_at' => null,
			)
		);
		$client = $this->rt->client();
		if ( null !== $client && '' !== $import['remote_job_id'] ) {
			$result = $client->cancel_job( $import['remote_job_id'] );
			if ( $result instanceof ApiError ) {
				ErrorPolicy::apply_side_effects( $result );
			}
		}
	}

	/**
	 * Whether the import made no progress for the threshold.
	 *
	 * @param array<string,mixed> $import ImportRow.
	 * @return bool
	 */
	private function stalled( array $import ): bool {
		$since = max( (int) $import['last_progress_at'], (int) $import['submitted_at'] );

		return ( $this->rt->now() - $since ) >= $this->stall_threshold();
	}

	/**
	 * Seconds without progress after which an import counts as stalled (same filter as the queue). One hour is
	 * deliberate: TagDuck may retry a transient AI error for up to ~5 minutes per image before failing it, and
	 * `last_progress_at` only moves when a photo finishes, so a few such images in a row still fit comfortably.
	 *
	 * @return int
	 */
	private function stall_threshold(): int {
		return max( 1, (int) apply_filters( 'tagduck_stall_threshold', Poller::STALL_THRESHOLD ) );
	}

	/**
	 * Forgets old local imports, at most once a day (cheap: a transient guards the query).
	 *
	 * @return void
	 */
	private function retention(): void {
		( new ImportRetention( $this->rt, $this->repo ) )->purge_if_due();
	}

	/**
	 * Schedules the next poll.
	 *
	 * @param int $import_id Import id.
	 * @param int $delay     Seconds from now.
	 * @return void
	 */
	private function schedule( int $import_id, int $delay ): void {
		$at = $this->rt->now() + max( 0, $delay );
		$this->repo->update( $import_id, array( 'next_poll_at' => $at ) );
		$this->rt->scheduler->replace( $at, self::HOOK, array( $import_id ) );
	}

	/**
	 * Seconds left of a rate-limit pause.
	 *
	 * @return int
	 */
	private function pacing_wait(): int {
		return max( 0, (int) get_transient( Options::RATE_WAIT ) - $this->rt->now() );
	}

	/**
	 * Remembers a pause the rate-limit headers ask for.
	 *
	 * @param \TagDuck\Api\RateLimit $rate_limit Headers.
	 * @return void
	 */
	private function note_rate_limit( $rate_limit ): void {
		$now  = $this->rt->now();
		$wait = $this->rt->limiter->wait_seconds( $rate_limit, $now );
		if ( $wait > 0 ) {
			set_transient( Options::RATE_WAIT, $now + $wait, $wait );
		}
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
}
