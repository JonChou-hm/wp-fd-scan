<?php
/**
 * Cron monitor and execution wrapper.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Modules\Cron_Monitor
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

/**
 * Class CLSM_Cron_Monitor
 *
 * Hooks into cron execution flow to track duration and status,
 * and performs periodic missed-run checks.
 */
class CLSM_Cron_Monitor {

	/**
	 * Tracks active cron runs (hook_name => log_id).
	 *
	 * @var array
	 */
	public static $active_runs = array();

	/**
	 * Tracks active cron timers (hook_name => start_time).
	 *
	 * @var array
	 */
	private static $active_timers = array();

	/**
	 * Bootstrap the cron monitoring hooks.
	 */
	public function bootstrap() {
		$cron_array = _get_cron_array();
		if ( ! is_array( $cron_array ) ) {
			return;
		}

		foreach ( $cron_array as $timestamp => $hooks ) {
			foreach ( $hooks as $hook => $data ) {
				// Skip internal hooks to prevent loops
				if ( strpos( $hook, 'clsm_' ) === 0 ) {
					continue;
				}

				if ( ! has_action( $hook, array( $this, 'start_cron_execution' ) ) ) {
					add_action( $hook, array( $this, 'start_cron_execution' ), -9999, 10 );
					add_action( $hook, array( $this, 'finish_cron_execution' ), 999999, 10 );
				}
			}
		}
	}

	/**
	 * Executed right before a cron action runs.
	 */
	public function start_cron_execution() {
		$hook = current_action();
		if ( strpos( $hook, 'clsm_' ) === 0 ) {
			return;
		}

		$args = func_get_args();

		// Find scheduled timestamp in cron array
		$scheduled_timestamp = $this->find_scheduled_timestamp( $hook, $args );

		$log_id = CLSM_Cron_Logger::log_start( $hook, $args, $scheduled_timestamp );

		if ( $log_id ) {
			self::$active_runs[ $hook ]   = $log_id;
			self::$active_timers[ $hook ] = microtime( true );
		}
	}

	/**
	 * Executed right after a cron action completes successfully.
	 */
	public function finish_cron_execution() {
		$hook = current_action();
		if ( ! isset( self::$active_runs[ $hook ] ) ) {
			return;
		}

		$log_id     = self::$active_runs[ $hook ];
		$start_time = self::$active_timers[ $hook ];
		$duration   = microtime( true ) - $start_time;

		CLSM_Cron_Logger::log_finish( $log_id, $duration, 'success' );

		unset( self::$active_runs[ $hook ] );
		unset( self::$active_timers[ $hook ] );
	}

	/**
	 * Helper to find when a cron job was scheduled to run.
	 *
	 * @param string $hook
	 * @param array  $args
	 * @return int Timestamp of schedule or current time if not found.
	 */
	private function find_scheduled_timestamp( $hook, $args ) {
		$cron_array = _get_cron_array();
		if ( ! is_array( $cron_array ) ) {
			return time();
		}

		$args_hash = md5( serialize( $args ) );

		foreach ( $cron_array as $timestamp => $hooks ) {
			if ( isset( $hooks[ $hook ] ) ) {
				foreach ( $hooks[ $hook ] as $key => $data ) {
					$job_args_hash = md5( serialize( $data['args'] ) );
					if ( $job_args_hash === $args_hash ) {
						return $timestamp;
					}
				}
			}
		}

		return time();
	}

	/**
	 * Checks for late/missed cron jobs.
	 * Triggered by the 5-minute background cron `clsm_cron_watch`.
	 */
	public function run_late_jobs_check() {
		$cron_array = _get_cron_array();
		if ( ! is_array( $cron_array ) ) {
			return;
		}

		$now       = time();
		$threshold = 15 * MINUTE_IN_SECONDS; // 15 minutes late default

		foreach ( $cron_array as $timestamp => $hooks ) {
			// If scheduled time is in the future, skip
			if ( $timestamp > $now ) {
				continue;
			}

			// If it's passed by more than the threshold, flag it
			if ( ( $now - $timestamp ) > $threshold ) {
				foreach ( $hooks as $hook => $data ) {
					if ( strpos( $hook, 'clsm_' ) === 0 ) {
						continue;
					}

					// Log it as missed
					$logged = CLSM_Cron_Logger::log_missed( $hook, $timestamp );

					if ( $logged ) {
						// Trigger Alert Manager notification
						CLSM_Alert_Manager::trigger_alert(
							'cron_missed',
							sprintf(
								/* translators: 1: Cron hook name, 2: Scheduled time */
								__( 'Cron event "%1$s" missed its scheduled execution time at %2$s.', 'clicks-site-monitoring-audit-logs' ),
								$hook,
								gmdate( 'Y-m-d H:i:s', $timestamp )
							),
							array(
								'hook_name'      => $hook,
								'scheduled_time' => gmdate( 'Y-m-d H:i:s', $timestamp ),
							)
						);
					}
				}
			}
		}
	}
}



