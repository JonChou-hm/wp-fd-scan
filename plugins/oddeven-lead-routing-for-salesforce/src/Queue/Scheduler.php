<?php
/**
 * Action Scheduler wrapper.
 *
 * @package OddevenLeadRouting
 */

declare( strict_types = 1 );

namespace OddevenLeadRouting\Queue;

defined( 'ABSPATH' ) || exit;

/**
 * The only file in this plugin that talks to Action Scheduler.
 *
 * Two reasons it is confined here, and both are load bearing:
 *
 * 1. **Version negotiation.** Action Scheduler ships inside many plugins, and the
 *    newest copy on the site wins. If WooCommerce is installed, the code answering
 *    `as_schedule_single_action()` may not be the copy in our vendor directory. Only
 *    the function-level API is a stable contract across versions, and one wrapper
 *    means one place to guard with `function_exists()`.
 * 2. **We never query its tables.** Queue state lives in our own submissions table,
 *    which is the source of truth for counts, attempts and retry times. Action
 *    Scheduler is a way to run something later, not a place to keep records.
 *
 * Both rules are enforced by the `as-api-confined` and `as-no-direct-tables` posture
 * checks.
 */
final class Scheduler {

	/**
	 * Hook fired for each queued submission.
	 */
	public const HOOK_DISPATCH = 'lbsf_dispatch_submission';

	/**
	 * Hook fired for the daily retention sweep.
	 */
	public const HOOK_RETENTION = 'lbsf_retention_sweep';

	/**
	 * Group every scheduled action belongs to, so they can be found and cleared.
	 */
	public const GROUP = 'oddeven-lead-routing';

	/**
	 * Load the bundled Action Scheduler.
	 *
	 * Called from the plugin bootstrap rather than a hook, because Action Scheduler
	 * registers its own `plugins_loaded` callbacks and must be present before that
	 * fires.
	 *
	 * @param string $plugin_dir Absolute path of the plugin directory, trailing slash.
	 * @return void
	 */
	public static function load( string $plugin_dir ): void {
		$file = $plugin_dir . 'vendor/woocommerce/action-scheduler/action-scheduler.php';

		if ( is_readable( $file ) ) {
			require_once $file;
		}
	}

	/**
	 * Whether Action Scheduler is available.
	 *
	 * @return bool
	 */
	public function is_available(): bool {
		return function_exists( 'as_schedule_single_action' ) && function_exists( 'as_has_scheduled_action' );
	}

	/**
	 * Queue a submission for delivery as soon as a worker is free.
	 *
	 * @param string $uuid Submission uuid.
	 * @return bool True when the action was queued.
	 */
	public function enqueue( string $uuid ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		if ( $this->is_scheduled( $uuid ) ) {
			// Already queued. Scheduling it twice would have two workers race for the
			// same row, and the loser would simply waste a claim.
			return true;
		}

		return 0 !== (int) as_enqueue_async_action( self::HOOK_DISPATCH, array( $uuid ), self::GROUP );
	}

	/**
	 * Queue a submission for delivery at a given time.
	 *
	 * @param string $uuid      Submission uuid.
	 * @param int    $timestamp Unix timestamp to run at.
	 * @return bool True when the action was scheduled.
	 */
	public function schedule_at( string $uuid, int $timestamp ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		return 0 !== (int) as_schedule_single_action( $timestamp, self::HOOK_DISPATCH, array( $uuid ), self::GROUP );
	}

	/**
	 * Whether a submission already has a scheduled action.
	 *
	 * @param string $uuid Submission uuid.
	 * @return bool
	 */
	public function is_scheduled( string $uuid ): bool {
		if ( ! $this->is_available() ) {
			return false;
		}

		return (bool) as_has_scheduled_action( self::HOOK_DISPATCH, array( $uuid ), self::GROUP );
	}

	/**
	 * Recurring work is scheduled and running on time.
	 */
	public const RECURRING_OK = 'ok';

	/**
	 * The action does not exist at all: nothing scheduled it, or something cancelled it.
	 */
	public const RECURRING_MISSING = 'missing';

	/**
	 * The action exists but is late enough that the queue is not being run.
	 */
	public const RECURRING_OVERDUE = 'overdue';

	/**
	 * How late a recurring action may be before it counts as overdue, as a multiple of
	 * its own interval.
	 *
	 * Action Scheduler runs off WP-Cron, which on a quiet site fires only when somebody
	 * visits, so a job being a little late is ordinary. Missing an entire further
	 * interval is not.
	 */
	private const OVERDUE_GRACE_INTERVALS = 1;

	/**
	 * Recurring work this plugin expects to exist, and how often it should run.
	 *
	 * The declared list, and the reason the Site Health test can be written once and
	 * never revisited: a scheduler added later appears here, and the test starts
	 * covering it without being touched. Interval is in seconds, and is what decides
	 * how late is too late.
	 */
	public const RECURRING = array(
		self::HOOK_RETENTION => DAY_IN_SECONDS,
	);

	/**
	 * State of each expected recurring action.
	 *
	 * The Site Health test cannot ask Action Scheduler this itself: its public
	 * functions are confined to this class, so that a bundled copy winning version
	 * negotiation is a problem in one file rather than several.
	 *
	 * @return array<string, string> Hook to one of the RECURRING_* constants.
	 */
	public function recurring_status(): array {
		$status = array();

		foreach ( self::RECURRING as $hook => $interval ) {
			$status[ (string) $hook ] = $this->hook_status( (string) $hook, (int) $interval );
		}

		return $status;
	}

	/**
	 * State of one recurring hook.
	 *
	 * Deliberately not `as_next_scheduled_action()`. For a recurring action that
	 * function reports the next occurrence its schedule computes, which is in the
	 * future even when the stored action is days overdue and nothing has run it -- so
	 * a stalled queue looks perfectly healthy through it. Asking the store for pending
	 * actions dated in the past is the question actually worth asking.
	 *
	 * @param string $hook     Hook name.
	 * @param int    $interval Expected interval in seconds.
	 * @return string One of the RECURRING_* constants.
	 */
	private function hook_status( string $hook, int $interval ): string {
		if ( ! function_exists( 'as_get_scheduled_actions' ) ) {
			return self::RECURRING_MISSING;
		}

		// 'pending' is Action Scheduler's own status literal. Used as a string rather
		// than through ActionScheduler_Store so this does not break if the copy that
		// wins version negotiation moves the class.
		$query = array(
			'hook'     => $hook,
			'group'    => self::GROUP,
			'status'   => 'pending',
			'per_page' => 1,
		);

		$pending = as_get_scheduled_actions( $query, 'ids' );

		if ( ! is_array( $pending ) || array() === $pending ) {
			return self::RECURRING_MISSING;
		}

		$query['date']         = gmdate( 'Y-m-d H:i:s', time() - ( $interval * self::OVERDUE_GRACE_INTERVALS ) );
		$query['date_compare'] = '<=';

		$overdue = as_get_scheduled_actions( $query, 'ids' );

		return is_array( $overdue ) && array() !== $overdue ? self::RECURRING_OVERDUE : self::RECURRING_OK;
	}

	/**
	 * Ensure the daily retention sweep is scheduled.
	 *
	 * @return void
	 */
	public function ensure_retention_sweep(): void {
		if ( ! $this->is_available() || ! function_exists( 'as_schedule_recurring_action' ) ) {
			return;
		}

		if ( (bool) as_has_scheduled_action( self::HOOK_RETENTION, array(), self::GROUP ) ) {
			return;
		}

		as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, self::HOOK_RETENTION, array(), self::GROUP );
	}

	/**
	 * Cancel every action this plugin scheduled.
	 *
	 * Used on deactivation, so a deactivated plugin stops consuming worker time.
	 *
	 * @return void
	 */
	public function clear_all(): void {
		if ( ! function_exists( 'as_unschedule_all_actions' ) ) {
			return;
		}

		as_unschedule_all_actions( self::HOOK_DISPATCH, array(), self::GROUP );
		as_unschedule_all_actions( self::HOOK_RETENTION, array(), self::GROUP );
	}
}
