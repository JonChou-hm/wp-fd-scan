<?php
/**
 * `tagduck_watchdog`: wakes work that lost its Action Scheduler action.
 *
 * @package TagDuck
 */

namespace TagDuck\Queue;

use TagDuck\Db\JobRepository;
use TagDuck\Timing;

defined( 'ABSPATH' ) || exit;

/**
 * A worker that ends at a closed gate (or a failed fatal run) leaves no
 * pending action behind, so the queue would freeze until a user clicks
 * something. The watchdog runs every 5 minutes while there is work, and when
 * the gates are open it makes sure every part of the engine has a pending
 * action: a poll for each `submitted` job, an upload for each `uploading` job
 * and the dispatcher. Existing pending actions (for example a deliberate
 * backoff) are never replaced.
 *
 * Action Scheduler re-creates a recurring action after every run and gives the
 * action no way to end the series, so the watchdog is a single action that
 * schedules its successor only while there is work.
 */
class Watchdog extends Worker {

	public const HOOK     = 'tagduck_watchdog';
	public const INTERVAL = 5 * MINUTE_IN_SECONDS;

	/**
	 * Entry point of the `tagduck_watchdog` action.
	 *
	 * @return void
	 */
	public function run(): void {
		$closed = $this->rt->gates->closed_reason();
		if ( Gates::NOT_CONNECTED === $closed || ! $this->has_work() ) {
			// No key at all: nothing can progress, and saving a key kicks the engine (and this chain) again.
			return;
		}
		// Schedule the successor first: whatever happens below, the chain continues.
		$this->ensure_watchdog();

		if ( '' !== $closed ) {
			return;
		}
		$now = $this->rt->now();
		if ( Timing::enabled() ) {
			Timing::event( 'watchdog_tick', array( 'jobs' => count( $this->rt->jobs->active() ) ) );
		}

		$unsent = false;
		foreach ( $this->rt->jobs->active() as $job ) {
			if ( JobRepository::STATUS_SUBMITTED === $job->status ) {
				$this->rt->scheduler->ensure( $now, self::HOOK_POLL, array( $job->id ) );
			} elseif ( JobRepository::STATUS_UPLOADING === $job->status ) {
				$this->rt->scheduler->ensure( $now, self::HOOK_UPLOAD, array( $job->id ) );
			} elseif ( JobRepository::STATUS_CREATING === $job->status ) {
				$unsent = true;
			}
		}

		$counts = $this->rt->attachments->counts();
		if ( $unsent || ( $counts[ State::QUEUED ] > 0 && ! $this->rt->pause->is_paused() ) || $this->has_orphans( $counts ) ) {
			$this->rt->scheduler->ensure( $now, self::HOOK_DISPATCH );
		}
	}

	/**
	 * Whether anything is still in flight: an active job or an image in queued / sending / processing.
	 * A pause does NOT stop the chain: submitted / uploading jobs and unsent jobs are still served while paused.
	 *
	 * @return bool
	 */
	public function has_work(): bool {
		if ( array() !== $this->rt->jobs->active() ) {
			return true;
		}
		$counts = $this->rt->attachments->counts();

		return ( $counts[ State::QUEUED ] + $counts[ State::SENDING ] + $counts[ State::PROCESSING ] ) > 0;
	}

	/**
	 * Images in sending / processing although no job is active (the dispatcher puts them back in the queue).
	 *
	 * @param array<string,int> $counts Image counts per state.
	 * @return bool
	 */
	private function has_orphans( array $counts ): bool {
		return ( $counts[ State::SENDING ] + $counts[ State::PROCESSING ] ) > 0 && array() === $this->rt->jobs->active();
	}
}
