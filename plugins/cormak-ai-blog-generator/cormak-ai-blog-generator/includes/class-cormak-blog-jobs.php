<?php
/**
 * Batches started from this site and their import settings. WP-Cron picks up
 * finished articles, so closing the browser tab never loses a batch.
 *
 * @package CormakBlog
 */

defined( 'ABSPATH' ) || exit;

/**
 * Local list of Cormak jobs (the queue itself lives in Cormak).
 */
class Cormak_Blog_Jobs {

	const OPTION     = 'cormak_blog_jobs';
	const CRON_HOOK  = 'cormak_blog_sync';
	const SCHEDULE   = 'cormak_blog_five_minutes';
	const MAX_KEPT   = 60;
	const RUN_BUDGET = 40;

	public static function init() {
		add_filter( 'cron_schedules', array( __CLASS__, 'schedules' ) ); // phpcs:ignore WordPress.WP.CronInterval.CronSchedulesInterval -- 5 minutes, only while a batch is waiting for import.
		add_action( self::CRON_HOOK, array( __CLASS__, 'sync' ) );
	}

	public static function schedules( $schedules ) {
		$schedules[ self::SCHEDULE ] = array(
			'interval' => 5 * MINUTE_IN_SECONDS,
			'display'  => __( 'Every 5 minutes (Cormak Blog Generator)', 'cormak-ai-blog-generator' ),
		);
		return $schedules;
	}

	public static function all() {
		$jobs = get_option( self::OPTION );
		return is_array( $jobs ) ? $jobs : array();
	}

	public static function get( $job_id ) {
		$jobs = self::all();
		return $jobs[ $job_id ] ?? null;
	}

	/** Remember a job started (or opened) here, with how its articles become posts. */
	public static function track( $job_id, array $options, $user_id ) {
		$jobs = self::all();
		$jobs[ $job_id ] = array(
			'options' => $options,
			'user'    => (int) $user_id,
			'created' => $jobs[ $job_id ]['created'] ?? time(),
			'done'    => false,
		);
		uasort(
			$jobs,
			static function ( $a, $b ) {
				return $b['created'] <=> $a['created'];
			}
		);
		update_option( self::OPTION, array_slice( $jobs, 0, self::MAX_KEPT, true ), false );
		self::ensure_cron();
	}

	public static function mark_done( $job_id ) {
		$jobs = self::all();
		if ( isset( $jobs[ $job_id ] ) ) {
			$jobs[ $job_id ]['done'] = true;
			update_option( self::OPTION, $jobs, false );
		}
	}

	private static function waiting() {
		return array_filter(
			self::all(),
			static function ( $job ) {
				return empty( $job['done'] ) && ! empty( $job['options']['auto_import'] ) && $job['created'] > time() - 7 * DAY_IN_SECONDS;
			}
		);
	}

	public static function ensure_cron() {
		if ( self::waiting() && ! wp_next_scheduled( self::CRON_HOOK ) ) {
			wp_schedule_event( time() + MINUTE_IN_SECONDS, self::SCHEDULE, self::CRON_HOOK );
		}
	}

	/** Import finished articles of a job when it is set to auto-import. Returns the import results. */
	public static function import_ready( $job_id, array $articles, $budget_seconds = 25 ) {
		$job = self::get( $job_id );
		if ( ! $job || empty( $job['options']['auto_import'] ) ) {
			return array();
		}
		$ids = array();
		foreach ( $articles as $article ) {
			if ( 'complete' === ( $article['status'] ?? '' ) ) {
				$ids[] = (string) $article['id'];
			}
		}
		$local = Cormak_Blog_Importer::local_posts( $ids );
		$ids   = array_values( array_diff( $ids, array_keys( $local ) ) );
		if ( ! $ids ) {
			return array();
		}
		$start   = microtime( true );
		$results = array();
		foreach ( array_chunk( $ids, 2 ) as $chunk ) {
			$results += Cormak_Blog_Importer::import_many( $chunk, $job['options'], $job['user'] );
			if ( microtime( true ) - $start > $budget_seconds ) {
				break;
			}
		}
		return $results;
	}

	/** WP-Cron: follow every waiting job until all of its articles are posts. */
	public static function sync() {
		if ( ! Cormak_Blog_Client::is_connected() ) {
			return;
		}
		$start = microtime( true );
		foreach ( self::waiting() as $job_id => $job ) {
			if ( microtime( true ) - $start > self::RUN_BUDGET ) {
				break;
			}
			$response = Cormak_Blog_Client::call(
				array(
					'action' => 'job',
					'job_id' => $job_id,
				),
				20
			);
			if ( is_wp_error( $response ) ) {
				break;
			}
			if ( 404 === $response['status'] ) {
				self::mark_done( $job_id );
				continue;
			}
			if ( 200 !== $response['status'] ) {
				continue;
			}
			$articles = (array) ( $response['body']['articles'] ?? array() );
			self::import_ready( $job_id, $articles, max( 5, self::RUN_BUDGET - ( microtime( true ) - $start ) ) );
			$finished = ! empty( $response['body']['job']['done'] ) || 'cancelled' === ( $response['body']['job']['status'] ?? '' );
			if ( $finished ) {
				$complete = array();
				foreach ( $articles as $article ) {
					if ( 'complete' === ( $article['status'] ?? '' ) ) {
						$complete[] = (string) $article['id'];
					}
				}
				if ( count( Cormak_Blog_Importer::local_posts( $complete ) ) >= count( $complete ) ) {
					self::mark_done( $job_id );
				}
			}
		}
		if ( ! self::waiting() ) {
			wp_clear_scheduled_hook( self::CRON_HOOK );
		}
	}
}
