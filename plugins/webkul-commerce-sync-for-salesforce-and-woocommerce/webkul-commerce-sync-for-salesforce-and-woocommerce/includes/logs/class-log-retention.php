<?php
/**
 * Daily log purge.
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Logs;

use Webkul\SalesforceConnector\Sync\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * Schedules a recurring Action Scheduler job that removes old logs.
 */
class Log_Retention {

	const HOOK = 'wksfc_purge_logs';

	/**
	 * Hook.
	 */
	public function register() {
		add_action( self::HOOK, array( $this, 'purge' ) );
		add_action( 'action_scheduler_init', array( $this, 'schedule' ) );
	}

	/**
	 * Ensure the job is scheduled.
	 */
	public function schedule() {
		if ( function_exists( 'as_has_scheduled_action' ) && ! as_has_scheduled_action( self::HOOK, array(), Queue::GROUP ) ) {
			as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK, array(), Queue::GROUP );
		}
	}

	/**
	 * Purge.
	 */
	public function purge() {
		$days = (int) wksfc()->settings()->get( 'log_retention_days', 30 );
		if ( $days > 0 ) {
			wksfc()->log_repository()->purge_older_than( $days );
		}
	}
}
