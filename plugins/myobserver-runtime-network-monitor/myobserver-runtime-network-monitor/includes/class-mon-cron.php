<?php
/**
 * Queue processing with WP-Cron.
 *
 * @package MyObserverNetwork
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class MyObserver_Network_Cron {
	/**
	 * Singleton instance.
	 *
	 * @var MyObserver_Network_Cron|null
	 */
	private static $instance = null;

	/**
	 * Get singleton instance.
	 *
	 * @return MyObserver_Network_Cron
	 */
	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Constructor.
	 */
	private function __construct() {
		add_filter( 'cron_schedules', array( $this, 'add_schedules' ) );
		add_action( 'init', array( $this, 'ensure_schedule' ) );
		add_action( MyObserver_Network_Identifiers::queue_cron_hook(), array( $this, 'process_queue' ) );
		add_action( 'shutdown', array( $this, 'maybe_spawn_async_processor' ), 1 );
	}

	/**
	 * Add custom cron schedule.
	 *
	 * @param array $schedules Existing schedules.
	 * @return array
	 */
	public function add_schedules( $schedules ) {
		$schedules[ MyObserver_Network_Identifiers::queue_cron_schedule() ] = array(
			'interval' => 300,
			'display'  => __( 'Every 5 minutes (MyObserver)', 'myobserver-runtime-network-monitor' ),
		);

		return $schedules;
	}

	/**
	 * Ensure queue processor is scheduled.
	 *
	 * @return void
	 */
	public function ensure_schedule() {
		if ( ! wp_next_scheduled( MyObserver_Network_Identifiers::queue_cron_hook() ) ) {
			wp_schedule_event( time() + 60, MyObserver_Network_Identifiers::queue_cron_schedule(), MyObserver_Network_Identifiers::queue_cron_hook() );
		}
	}

	/**
	 * Process queue batch and index to Vektor.
	 *
	 * @return void
	 */
	public function process_queue() {
		// Never let normal page requests block on Vektor indexing.
		$is_cli = defined( 'WP_CLI' ) && WP_CLI;
		if ( ! wp_doing_cron() && ! $is_cli ) {
			return;
		}

		$settings = MyObserver_Network_Vektor::settings();
		$batch_size = intval( $settings['index_batch_size'] ?? 50 );
		if ( $batch_size < 1 ) {
			$batch_size = 50;
		}

		// Only process embedding/analyzer calls when provider keys are configured.
		if ( ! MyObserver_Network_Access::llm_calls_allowed( class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::embeddings_provider() : '' ) ) {
			return;
		}

		$batch = MyObserver_Network_Queue::pop_batch( $batch_size );
		if ( empty( $batch ) ) {
			return;
		}

		$failed = array();
		foreach ( $batch as $item ) {
			$ok = MyObserver_Network_Vektor::index_log( $item );
			if ( ! $ok ) {
				$failed[] = $item;
				continue;
			}
			MyObserver_Network_Queue::mark_embedded( (string) ( $item['id'] ?? '' ) );

			// Optional BYOK LLM enrichment of indexed rows.
			if ( MyObserver_Network_Access::llm_calls_allowed( class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::chat_provider() : '' ) && MyObserver_Network_Agent::is_enabled() ) {
				$group_key = class_exists( 'MyObserver_Network_Analysis_Cache' ) ? MyObserver_Network_Analysis_Cache::key_for_network_row( $item ) : '';
				$cached = ( '' !== $group_key && class_exists( 'MyObserver_Network_Analysis_Cache' ) ) ? MyObserver_Network_Analysis_Cache::get( $group_key ) : array();

				if ( ! empty( $cached ) ) {
					$cached['ok']        = true;
					$cached['cache_hit'] = true;
					$cached['group_key'] = $group_key;
					MyObserver_Network_Queue::mark_analyzed( (string) ( $item['id'] ?? '' ), $cached );
				} else {
					$analysis = MyObserver_Network_Agent::analyze_log( $item );
					if ( ! empty( $analysis['ok'] ) ) {
						$analysis['cache_hit'] = false;
						$analysis['group_key'] = $group_key;
						MyObserver_Network_Queue::mark_analyzed( (string) ( $item['id'] ?? '' ), $analysis );

						if ( '' !== $group_key && class_exists( 'MyObserver_Network_Analysis_Cache' ) ) {
							MyObserver_Network_Analysis_Cache::put( $group_key, $analysis );
						}
					}
				}
			}
		}

		foreach ( $failed as $item ) {
			MyObserver_Network_Queue::append( $item );
		}

		// Optional integration: analyze grouped runtime errors (if runtime plugin is installed) using the same BYOK AI.
		if ( apply_filters( 'myobserver_network_runtime_error_ai_enabled', true ) && class_exists( 'MyObserver_Network_Runtime_Error_Analyzer' ) ) {
			if ( MyObserver_Network_Access::llm_calls_allowed( class_exists( 'MyObserver_Network_Agent' ) ? MyObserver_Network_Agent::chat_provider() : '' ) && MyObserver_Network_Agent::is_enabled() ) {
				MyObserver_Network_Runtime_Error_Analyzer::process( 5 );
			}
		}
	}

	/**
	 * Trigger cron spawn asynchronously when queue has work.
	 *
	 * @return void
	 */
	public function maybe_spawn_async_processor() {
		if ( wp_doing_cron() ) {
			return;
		}
		if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) {
			return;
		}
		if ( MyObserver_Network_Queue::count() < 1 ) {
			return;
		}
		if ( ! wp_next_scheduled( MyObserver_Network_Identifiers::queue_cron_hook() ) ) {
			wp_schedule_single_event( time() + 1, MyObserver_Network_Identifiers::queue_cron_hook() );
		}
		if ( function_exists( 'spawn_cron' ) ) {
			spawn_cron( time() );
		}
	}
}
