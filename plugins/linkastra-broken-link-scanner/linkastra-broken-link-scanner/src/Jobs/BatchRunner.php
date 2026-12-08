<?php
/**
 * Runs one bounded slice of work (a "tick"): read posts, then check links.
 *
 * @package Linkastra
 */

namespace Linkastra\BrokenLinkScanner\Jobs;

use Linkastra\BrokenLinkScanner\Content\PostLinkExtractor;
use Linkastra\BrokenLinkScanner\Content\PostSource;
use Linkastra\BrokenLinkScanner\Database\JobRepository;
use Linkastra\BrokenLinkScanner\Database\LinkRepository;
use Linkastra\BrokenLinkScanner\Database\UrlRepository;
use Linkastra\BrokenLinkScanner\Http\CheckResult;
use Linkastra\BrokenLinkScanner\Http\InternalResolver;
use Linkastra\BrokenLinkScanner\Http\UrlCheckService;
use Linkastra\BrokenLinkScanner\Settings;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Job engine worker (ADR-009). Called by WP-Cron, WP-CLI and the admin screen;
 * all use the same code path.
 *
 * Guarantees:
 * - One worker at a time (Lease); a dead worker's lease expires and work resumes.
 * - Bounded: stops at the time budget, the item limits, or 80 % of memory_limit.
 * - Resumable and idempotent: the post cursor and counters move in one
 *   statement after each post; a post interrupted half-way is re-read from
 *   scratch (its partial link rows are deleted first), so nothing is counted twice
 *   or skipped.
 * - Responsive: pause/cancel are honoured between items.
 * - Polite: at most N requests per host per tick. Own-site links are checked inside WordPress
 *   (no request) and are not limited per host.
 */
final class BatchRunner {

	const PHASE_EXTRACT = 'extract';
	const PHASE_CHECK   = 'check';

	/**
	 * Own-site links checked inside WordPress per batch, as a multiple of urls_per_batch.
	 */
	const INSIDE_FACTOR = 20;

	/**
	 * Database object.
	 *
	 * @var \wpdb|object
	 */
	private $wpdb;

	/**
	 * Collaborators.
	 *
	 * @var array{jobs:JobRepository, manager:JobManager, links:LinkRepository, urls:UrlRepository, posts:PostSource, extractor:PostLinkExtractor, checker:UrlCheckService, lease:Lease}
	 */
	private $deps;

	/**
	 * Clock: callable(): int.
	 *
	 * @var callable
	 */
	private $clock;

	/**
	 * Memory ceiling in bytes (0 = none).
	 *
	 * @var int
	 */
	private $memory_ceiling;

	/**
	 * Constructor.
	 *
	 * @param \wpdb|object|null $wpdb  Database object.
	 * @param array             $deps  Optional collaborators (tests): jobs, manager, links, urls, posts, extractor, checker, lease.
	 * @param callable|null     $clock Clock (tests).
	 */
	public function __construct( $wpdb = null, array $deps = array(), $clock = null ) {
		$this->wpdb  = null === $wpdb ? $GLOBALS['wpdb'] : $wpdb;
		$this->clock = $clock ? $clock : 'time';

		$jobs = isset( $deps['jobs'] ) ? $deps['jobs'] : new JobRepository( $this->wpdb );
		$urls = isset( $deps['urls'] ) ? $deps['urls'] : new UrlRepository( $this->wpdb );

		$this->deps = array(
			'jobs'      => $jobs,
			'urls'      => $urls,
			'manager'   => isset( $deps['manager'] ) ? $deps['manager'] : new JobManager( $this->wpdb, $jobs ),
			'links'     => isset( $deps['links'] ) ? $deps['links'] : new LinkRepository( $this->wpdb ),
			'posts'     => isset( $deps['posts'] ) ? $deps['posts'] : new PostSource( $this->wpdb ),
			'extractor' => isset( $deps['extractor'] ) ? $deps['extractor'] : new PostLinkExtractor(),
			'checker'   => isset( $deps['checker'] ) ? $deps['checker'] : new UrlCheckService( $urls ),
			'lease'     => isset( $deps['lease'] ) ? $deps['lease'] : new Lease( $this->wpdb, Lease::DEFAULT_TTL, $this->clock ),
		);

		$limit                = function_exists( 'wp_convert_hr_to_bytes' ) ? wp_convert_hr_to_bytes( (string) ini_get( 'memory_limit' ) ) : -1;
		$this->memory_ceiling = $limit > 0 ? (int) ( $limit * 0.8 ) : 0;
	}

	/**
	 * Run one tick.
	 *
	 * @param array $limits Overrides (WP-CLI, tests): seconds, posts, urls, per_host.
	 * @return array{status:string, job_id:int, posts:int, urls:int, more:bool, stopped_by:string}
	 */
	public function tick( array $limits = array() ) {
		$result = array(
			'status'     => 'idle',
			'job_id'     => 0,
			'posts'      => 0,
			'urls'       => 0,
			'more'       => false,
			'stopped_by' => '',
			'requests'   => 0,
		);

		$lease = $this->deps['lease'];

		if ( ! $lease->acquire() ) {
			$result['status'] = 'locked';
			$result['more']   = true;
			return $result;
		}

		try {
			$job = $this->deps['manager']->active();

			if ( ! $job ) {
				// No scan running: handle due rechecks (confirmations, back-offs, manual rechecks).
				$limits           = $this->limits( array(), $limits );
				$checked          = $this->check_batch( $this->deps['urls']->due_referenced( $this->now_sql(), self::candidates( $limits ) ), $limits, 0, $result );
				$result['urls']   = $checked;
				$result['more']   = array() !== $this->deps['urls']->due_referenced( $this->now_sql(), 1 );
				$result['status'] = 'idle';
				return $result;
			}

			$result['job_id'] = (int) $job->id;

			if ( JobRepository::STATUS_PAUSED === $job->status ) {
				$result['status'] = 'paused';
				return $result;
			}

			if ( JobRepository::STATUS_QUEUED === $job->status ) {
				$this->deps['jobs']->set_status( (int) $job->id, JobRepository::STATUS_RUNNING );
			}

			$limits = $this->limits( JobManager::job_settings( $job ), $limits );
			$phase  = isset( $job->phase ) && self::PHASE_CHECK === $job->phase ? self::PHASE_CHECK : self::PHASE_EXTRACT;

			if ( self::PHASE_EXTRACT === $phase ) {
				$phase = $this->extract_batch( $job, $limits, $result );
			}

			if ( self::PHASE_CHECK === $phase && '' === $result['stopped_by'] ) {
				$due = $this->deps['urls']->due_for_job( (int) $job->id, $this->now_sql(), self::candidates( $limits ) );

				if ( array() === $due ) {
					$this->complete( (int) $job->id );
					$result['status'] = 'completed';
					return $result;
				}

				$result['urls'] += $this->check_batch( $due, $limits, (int) $job->id, $result );
			}

			$status           = $this->deps['jobs']->status_of( (int) $job->id );
			$result['status'] = JobRepository::STATUS_RUNNING === $status ? 'running' : $status;
			$result['more']   = JobRepository::STATUS_RUNNING === $status;

			return $result;
		} finally {
			$lease->release();
		}//end try
	}

	/**
	 * Run ticks until the active job is finished (WP-CLI, tests). Not for web requests.
	 *
	 * @param array    $limits    Tick limits.
	 * @param int      $max_ticks Safety stop.
	 * @param callable $on_tick   Optional callback( array $tick_result ).
	 * @return array Last tick result.
	 */
	public function run_until_done( array $limits = array(), $max_ticks = 100000, $on_tick = null ) {
		$last = array();

		for ( $i = 0; $i < $max_ticks; $i++ ) {
			$last = $this->tick( $limits );

			if ( $on_tick ) {
				call_user_func( $on_tick, $last );
			}

			if ( in_array( $last['status'], array( 'completed', 'cancelled', 'paused', 'idle', 'locked', 'failed' ), true ) ) {
				break;
			}
		}

		return $last;
	}

	/**
	 * Read posts until the batch limits are reached.
	 *
	 * @param object $job    Job row.
	 * @param array  $limits Limits.
	 * @param array  $result Tick result (by reference).
	 * @return string Phase after this batch.
	 */
	private function extract_batch( $job, array $limits, array &$result ) {
		$job_id = (int) $job->id;
		$cursor = (int) $job->cursor_post_id;
		$ids    = $this->deps['posts']->next_ids( $cursor, $limits['posts'] );

		if ( array() === $ids ) {
			$this->deps['jobs']->update_progress( $job_id, array( 'phase' => self::PHASE_CHECK ) );
			return self::PHASE_CHECK;
		}

		foreach ( $ids as $post_id ) {
			$stop = $this->should_stop( $job_id, $limits );

			if ( '' !== $stop ) {
				$result['stopped_by'] = $stop;
				return self::PHASE_EXTRACT;
			}

			$this->process_post( $job_id, (int) $post_id );
			++$result['posts'];

			if ( 0 === $result['posts'] % 5 ) {
				$this->deps['lease']->renew();
			}
		}

		// If this batch was the last one, switch phases now rather than on the next tick.
		if ( array() === $this->deps['posts']->next_ids( (int) end( $ids ), 1 ) ) {
			$this->deps['jobs']->update_progress( $job_id, array( 'phase' => self::PHASE_CHECK ) );
			return self::PHASE_CHECK;
		}

		$result['stopped_by'] = 'post_limit';

		return self::PHASE_EXTRACT;
	}

	/**
	 * Extract and record one post's links. Idempotent per (job, post).
	 *
	 * @param int $job_id  Job ID.
	 * @param int $post_id Post ID.
	 * @return void
	 */
	private function process_post( $job_id, $post_id ) {
		$now    = $this->now_sql();
		$errors = 0;
		$found  = 0;

		// A post interrupted half-way on a previous tick is re-read from scratch.
		$this->deps['links']->delete_for_job_post( $job_id, $post_id );

		try {
			foreach ( $this->deps['extractor']->get_urls_from_post( $post_id ) as $link ) {
				$url_id = $this->deps['urls']->find_or_create( $link->url, $now );

				if ( $url_id > 0 ) {
					$this->deps['links']->record( $job_id, $url_id, $post_id, $link->anchor_text, $link->context, $now, $link->occurrences, $link->source );
					++$found;
				}
			}
		} catch ( \Throwable $e ) {
			// One bad post must not stop the scan; it is counted and skipped.
			$errors = 1;
		}

		$this->deps['jobs']->advance_post( $job_id, $post_id, $found, $errors );

		// Long CLI runs: keep the runtime object cache from growing.
		if ( function_exists( 'wp_cache_flush_runtime' ) && defined( 'WP_CLI' ) && WP_CLI ) {
			wp_cache_flush_runtime();
		}
	}

	/**
	 * Check due URLs with a per-host limit.
	 *
	 * @param object[] $candidates Due rows (id, url, host), oldest first.
	 * @param array    $limits     Limits.
	 * @param int      $job_id     Job ID (0 when no scan is running).
	 * @param array    $result     Tick result (by reference).
	 * @return int URLs checked.
	 */
	private function check_batch( array $candidates, array $limits, $job_id, array &$result ) {
		$per_host = array();
		$checked  = 0;
		$requests = 0;
		$inside   = 0;
		$checker  = $this->deps['checker'];

		foreach ( $candidates as $row ) {
			// Links to this site are checked inside WordPress (no request): they do not count
			// against the per-site politeness limit, only against a generous per-batch cap.
			$own = method_exists( $checker, 'is_own_url' ) && $checker->is_own_url( (string) $row->url );

			if ( ( $own && $inside >= $limits['urls'] * self::INSIDE_FACTOR ) || ( ! $own && $requests >= $limits['urls'] ) ) {
				$result['stopped_by'] = 'url_limit';
				if ( $own ) {
					break;
				}
				continue;
			}

			$stop = $this->should_stop( $job_id, $limits );

			if ( '' !== $stop ) {
				$result['stopped_by'] = $stop;
				break;
			}

			$host = (string) $row->host;

			if ( ! $own && isset( $per_host[ $host ] ) && $per_host[ $host ] >= $limits['per_host'] ) {
				continue;
				// Politeness: this host waits for the next tick.
			}

			$check = $checker->check( (int) $row->id, (int) call_user_func( $this->clock ) );
			++$checked;

			if ( $own && $check instanceof CheckResult && InternalResolver::METHOD === $check->method ) {
				++$inside;
			} else {
				$per_host[ $host ] = isset( $per_host[ $host ] ) ? $per_host[ $host ] + 1 : 1;
				++$requests;
				++$result['requests'];
			}

			if ( $job_id ) {
				$this->deps['jobs']->add_checked( $job_id, 1 );
			}

			$this->deps['lease']->renew();
		}//end foreach

		return $checked;
	}

	/**
	 * How many due rows to consider per batch: enough for own-site links checked inside WordPress.
	 *
	 * @param array $limits Limits.
	 * @return int
	 */
	private static function candidates( array $limits ) {
		return max( $limits['urls'] * 5, $limits['urls'] * self::INSIDE_FACTOR + $limits['urls'] * 5 );
	}

	/**
	 * Why the tick should stop now ('' = keep going).
	 *
	 * @param int   $job_id Job ID (0 = none).
	 * @param array $limits Limits incl. deadline.
	 * @return string
	 */
	private function should_stop( $job_id, array $limits ) {
		if ( microtime( true ) >= $limits['deadline'] ) {
			return 'time_limit';
		}

		if ( $this->memory_ceiling > 0 && memory_get_usage() >= $this->memory_ceiling ) {
			return 'memory_limit';
		}

		if ( $job_id ) {
			$status = $this->deps['jobs']->status_of( $job_id );

			if ( JobRepository::STATUS_RUNNING !== $status ) {
				return 'status_' . $status;
			}
		}

		return '';
	}

	/**
	 * Mark a job completed.
	 *
	 * @param int $job_id Job ID.
	 * @return void
	 */
	private function complete( $job_id ) {
		$this->deps['jobs']->set_status( $job_id, JobRepository::STATUS_COMPLETED );
		$this->deps['jobs']->update_progress(
			$job_id,
			array(
				'phase'   => 'done',
				'summary' => wp_json_encode( ( new \Linkastra\BrokenLinkScanner\Reports\ReportRepository( $this->wpdb ) )->snapshot( $job_id ) ),
			)
		);

		/**
		 * Fires when a scan job has finished.
		 *
		 * @param int $job_id Job ID.
		 */
		do_action( 'linkastra_bls_job_completed', $job_id );
	}

	/**
	 * Effective limits: job snapshot → settings, then explicit overrides.
	 *
	 * @param array $snapshot  Job settings snapshot.
	 * @param array $overrides Overrides.
	 * @return array{seconds:int, posts:int, urls:int, per_host:int, deadline:float}
	 */
	private function limits( array $snapshot, array $overrides ) {
		$limits = array(
			'seconds'  => isset( $snapshot['batch_seconds'] ) ? (int) $snapshot['batch_seconds'] : (int) Settings::get( 'batch_seconds' ),
			'posts'    => isset( $snapshot['posts_per_batch'] ) ? (int) $snapshot['posts_per_batch'] : (int) Settings::get( 'posts_per_batch' ),
			'urls'     => isset( $snapshot['urls_per_batch'] ) ? (int) $snapshot['urls_per_batch'] : (int) Settings::get( 'urls_per_batch' ),
			'per_host' => isset( $snapshot['requests_per_host'] ) ? (int) $snapshot['requests_per_host'] : (int) Settings::get( 'requests_per_host' ),
		);

		foreach ( array( 'seconds', 'posts', 'urls', 'per_host' ) as $key ) {
			if ( isset( $overrides[ $key ] ) ) {
				$limits[ $key ] = (int) $overrides[ $key ];
			}
			$limits[ $key ] = max( 1, $limits[ $key ] );
		}

		$limits['deadline'] = microtime( true ) + $limits['seconds'];

		return $limits;
	}

	/**
	 * Current time as MySQL UTC datetime.
	 *
	 * @return string
	 */
	private function now_sql() {
		return gmdate( 'Y-m-d H:i:s', (int) call_user_func( $this->clock ) );
	}
}
