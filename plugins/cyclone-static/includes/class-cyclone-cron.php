<?php
defined( 'ABSPATH' ) || exit;

/**
 * WP-Cron integration for background queue processing.
 */
class Cyclone_Cron {

	const QUEUE_HOOK  = 'cyclone_static_process_queue';
	const RETRY_HOOK  = 'cyclone_static_requeue_failed';
	const SCHEDULE_ID = 'cyclone_interval';

	public static function register(): void {
		add_action( self::QUEUE_HOOK, [ __CLASS__, 'process_batch' ] );
		add_action( self::RETRY_HOOK, [ 'Cyclone_Queue', 'requeue_failed' ] );
		add_action( 'cyclone_regen_all', [ 'Cyclone_Generator', 'generate_all' ] );
	}

	public static function schedule(): void {
		if ( ! wp_next_scheduled( self::QUEUE_HOOK ) ) {
			wp_schedule_event( time(), self::SCHEDULE_ID, self::QUEUE_HOOK );
		}
		if ( ! wp_next_scheduled( self::RETRY_HOOK ) ) {
			wp_schedule_event( time() + 3600, 'hourly', self::RETRY_HOOK );
		}
	}

	public static function unschedule(): void {
		wp_clear_scheduled_hook( self::QUEUE_HOOK );
		wp_clear_scheduled_hook( self::RETRY_HOOK );
	}

	public static function reschedule(): void {
		self::unschedule();
		self::schedule();
	}

	/**
	 * Process a batch of queued URLs.
	 * Uses a transient mutex to prevent concurrent runs stomping on each other.
	 */
	public static function process_batch( int $override_batch_size = 0 ): array {
		if ( ! Cyclone_Options::is_enabled() ) {
			return [ 'skipped' => true ];
		}

		if ( ! Cyclone_Queue::acquire_mutex() ) {
			return [ 'skipped' => true, 'reason' => 'another batch is in progress' ];
		}

		$batch_size = $override_batch_size > 0
			? $override_batch_size
			: (int) Cyclone_Options::get( 'cron_batch_size', 2 );

		// Delay in milliseconds between requests to avoid saturating PHP workers.
		// Converts to microseconds for usleep().
		$throttle_ms = (int) Cyclone_Options::get( 'cron_throttle_ms', 500 );

		$items = Cyclone_Queue::dequeue_batch( $batch_size );
		$stats = [ 'processed' => 0, 'succeeded' => 0, 'failed' => 0, 'errors' => [] ];

		try {
			foreach ( $items as $index => $item ) {
				// Pause before each request (except the first) so Apache can
				// serve regular visitors between cache generation fetches.
				if ( $index > 0 && $throttle_ms > 0 ) {
					usleep( $throttle_ms * 1000 );
				}

				$stats['processed']++;
				$result = Cyclone_Generator::generate( $item['url'] );

				if ( $result['success'] ) {
					Cyclone_Queue::mark_done( (int) $item['id'] );
					$stats['succeeded']++;
				} else {
					Cyclone_Queue::mark_failed( (int) $item['id'], $result['error'] );
					$stats['failed']++;
					$stats['errors'][] = $result['url'] . ': ' . $result['error'];
				}
			}
		} finally {
			Cyclone_Queue::release_mutex();
		}

		return $stats;
	}
}
