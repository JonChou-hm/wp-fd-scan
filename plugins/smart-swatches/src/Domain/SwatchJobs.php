<?php
/**
 * Batch jobs of the Setup Wizard (docs/redevelopment/PLAN.md Phase 11; appendix C §7.4): colours
 * from term names and images from variations, for every chosen attribute, in small batches.
 *
 * A job is an option (`smart_swatches_job_{id}`) with its tasks and a cursor per task. Two things
 * advance it, sharing one lock so a batch never runs twice:
 * - the wizard page, which asks for the next batch while it is open (real progress, no cron needed);
 * - Action Scheduler (bundled with WooCommerce), which keeps going after the page is left
 *   ("You can leave this page; it finishes in the background").
 *
 * @package smart-swatches
 * @since   2.0.0
 */

namespace ShapedPlugin\SmartSwatches\Domain;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Swatch jobs.
 */
final class SwatchJobs {

	/**
	 * Option prefix, Action Scheduler hook and group.
	 */
	const PREFIX = 'smart_swatches_job_';
	const HOOK   = 'smart_swatches_run_job';
	const GROUP  = 'smart-swatches';

	/**
	 * Terms per batch.
	 */
	const BATCH = 200;

	/**
	 * Seconds a batch may hold the lock.
	 */
	const LOCK = 60;

	/**
	 * Register the Action Scheduler handler.
	 */
	public static function init() {
		add_action( self::HOOK, array( __CLASS__, 'run_scheduled' ) );
	}

	/**
	 * Create a job and hand it to Action Scheduler.
	 *
	 * @param array[] $tasks [ { attribute, kind: colors|images } ].
	 * @return array Job (see self::progress()).
	 */
	public static function create( array $tasks ) {
		$job = array(
			'id'      => strtolower( wp_generate_password( 12, false ) ),
			'created' => time(),
			'tasks'   => array(),
		);
		foreach ( $tasks as $task ) {
			// for_attribute() answers a WP_Error for a missing attribute (deleted, or a bad id).
			$store = TermStore::for_attribute( (int) $task['attribute'] );
			if ( ! $store || is_wp_error( $store ) || ! in_array( $task['kind'], array( 'colors', 'images' ), true ) ) {
				continue;
			}
			$total          = (int) wp_count_terms(
				array(
					'taxonomy'   => $store->attribute()['slug'],
					'hide_empty' => false,
				)
			);
			$job['tasks'][] = array(
				'attribute' => (int) $task['attribute'],
				'kind'      => $task['kind'],
				'total'     => $total,
				'done'      => 0,
				'matched'   => 0,
				'unmatched' => 0,
				'linked'    => 0,
			);
		}
		self::save( $job );
		if ( ! self::finished( $job ) ) {
			self::schedule( $job['id'] );
		}
		return self::progress( $job );
	}

	/**
	 * A job.
	 *
	 * @param string $id Job id.
	 * @return array|null
	 */
	public static function get( $id ) {
		$job = get_option( self::PREFIX . sanitize_key( $id ) );
		return is_array( $job ) ? $job : null;
	}

	/**
	 * Run the next batch (when no other run holds the job) and report progress.
	 *
	 * @param string $id    Job id.
	 * @param int    $limit Terms in this batch.
	 * @return array|null Progress, null for an unknown job.
	 */
	public static function run( $id, $limit = self::BATCH ) {
		$job = self::get( $id );
		if ( ! $job ) {
			return null;
		}
		$lock = $job['id'];
		if ( self::finished( $job ) || ! self::lock( $lock ) ) {
			return self::progress( $job );
		}
		// Re-read inside the lock: another run may have just saved, or the wizard replaced the job.
		$job = self::get( $id );
		if ( ! $job ) {
			self::unlock( $lock );
			return null;
		}
		$left = max( 1, (int) $limit );
		foreach ( $job['tasks'] as $index => $task ) {
			if ( $left <= 0 ) {
				break;
			}
			if ( $task['done'] >= $task['total'] ) {
				continue;
			}
			// Deleted since the job was created: nothing left to fill, the task is done.
			$store = TermStore::for_attribute( $task['attribute'] );
			if ( ! $store || is_wp_error( $store ) ) {
				$job['tasks'][ $index ]['done'] = $task['total'];
				continue;
			}
			if ( 'colors' === $task['kind'] ) {
				$batch                               = $store->fill_colors( $task['done'], $left );
				$job['tasks'][ $index ]['matched']   = $task['matched'] + $batch['matched'];
				$job['tasks'][ $index ]['unmatched'] = $task['unmatched'] + $batch['unmatched'];
			} else {
				$batch                            = $store->fill_images( $task['done'], $left );
				$job['tasks'][ $index ]['linked'] = $task['linked'] + $batch['filled'];
			}
			$job['tasks'][ $index ]['total'] = $batch['total'];
			$job['tasks'][ $index ]['done']  = $batch['done'] ? $batch['total'] : $batch['next'];
			$left                           -= max( 1, $batch['processed'] );
		}
		self::save( $job );
		self::unlock( $job['id'] );
		return self::progress( $job );
	}

	/**
	 * Action Scheduler: one batch, then the next one is queued until the job is finished.
	 *
	 * @param string $id Job id.
	 */
	public static function run_scheduled( $id ) {
		$progress = self::run( $id );
		if ( $progress && ! $progress['finished'] ) {
			self::schedule( $id );
		}
	}

	/**
	 * Progress: { id, total, done, finished, matched, unmatched, linked }.
	 *
	 * @param array $job Job.
	 * @return array
	 */
	public static function progress( array $job ) {
		$out = array(
			'id'        => $job['id'],
			'total'     => 0,
			'done'      => 0,
			'finished'  => self::finished( $job ),
			'matched'   => 0,
			'unmatched' => 0,
			'linked'    => 0,
		);
		foreach ( $job['tasks'] as $task ) {
			$out['total']     += $task['total'];
			$out['done']      += min( $task['done'], $task['total'] );
			$out['matched']   += $task['matched'];
			$out['unmatched'] += $task['unmatched'];
			$out['linked']    += $task['linked'];
		}
		return $out;
	}

	/**
	 * Whether every task is done.
	 *
	 * @param array $job Job.
	 * @return bool
	 */
	private static function finished( array $job ) {
		foreach ( $job['tasks'] as $task ) {
			if ( $task['done'] < $task['total'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Save a job.
	 *
	 * @param array $job Job.
	 */
	private static function save( array $job ) {
		update_option( self::PREFIX . $job['id'], $job, false );
	}

	/**
	 * Queue the next batch with Action Scheduler (when WooCommerce provides it).
	 *
	 * @param string $id Job id.
	 */
	private static function schedule( $id ) {
		if ( function_exists( 'as_enqueue_async_action' ) ) {
			as_enqueue_async_action( self::HOOK, array( $id ), self::GROUP );
		}
	}

	/**
	 * Take the job's lock (add_option is atomic); a stale lock is taken over.
	 *
	 * @param string $id Job id.
	 * @return bool
	 */
	private static function lock( $id ) {
		$name = self::PREFIX . $id . '_lock';
		if ( add_option( $name, time(), '', false ) ) {
			return true;
		}
		if ( (int) get_option( $name ) < time() - self::LOCK ) {
			update_option( $name, time(), false );
			return true;
		}
		return false;
	}

	/**
	 * Release the job's lock.
	 *
	 * @param string $id Job id.
	 */
	private static function unlock( $id ) {
		delete_option( self::PREFIX . $id . '_lock' );
	}
}
