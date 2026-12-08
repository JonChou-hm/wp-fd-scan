<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Records Action Scheduler outcomes into the same runs table as WP-Cron events.
 *
 * Action Scheduler is a second queue running alongside WP-Cron on any WooCommerce site, and it
 * is invisible to everything else in this plugin: its actions are not WP-Cron events, they never
 * pass through do_action_ref_array() on a scheduled hook, and a store can be failing thousands
 * of them a day while the WP-Cron screens stay green.
 *
 * The default mode is `failures`, and the reason it can safely be a default rather than an
 * opt-in is worth stating, because the obvious objection - "a busy store runs six figures of
 * actions a day" - applies only to `all`:
 *
 *   Action Scheduler has already solved the durability problem that this plugin's insert-at-open
 *   design exists to solve. It runs its own ActionScheduler_FatalErrorMonitor, so a failed action
 *   arrives here as a FINISHED event with the exception already attached
 *   (ActionScheduler_Abstract_QueueRunner::handle_action_error) or as a shutdown notification
 *   with the error attached (ActionScheduler_FatalErrorMonitor::handle_unexpected_shutdown).
 *   There is nothing to make durable, so `failures` needs no before/after bracket and writes no
 *   row per action - only from the two failure hooks. A store running 100,000 actions a day
 *   produces tens of rows. There is no volume bomb outside `all`.
 *
 * `all` adds the bracket and one row per action, and its setting description says so in the
 * numbers, so that choice is informed rather than discovered through a full database.
 *
 * This class writes cronmon_runs rows and nothing else. It deliberately does NOT touch
 * cronmon_hooks: that table's rows are per distinct WP-Cron event and are read by the Events
 * screen, the orphan verdict and the pinned-time lookup, all of which work from the cron option
 * - where an Action Scheduler action never appears. Keyed by action id, every action would have
 * added a permanent row that nothing could ever join to and that nothing would ever read, which
 * on a store running six figures of actions a day is a table growing by a row per action.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Recorder_AS
{
	/** @var CRONMON_Store */
	protected $oStore;

	/** @var array In 'all' mode: action id => array('peak_mark', 'started', 'queries', 'memory'). */
	protected $aOpen = array();

	/**
	 * Keeps the store. Attaches nothing since 1.4.0: CRONMON_Boot::init() decides whether Action
	 * Scheduler is present, run recording is on and as_mode is not 'off', and registers the hooks.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Store $oStore The store that owns the runs table.
	 * @return void
	 */
	public function __construct($oStore)
	{
		$this->oStore = $oStore;
	}

	/**
	 * Writes one already-final row for an action that threw or died.
	 *
	 * There is no open/close pair to bracket here - the action is over by the time either hook
	 * fires - so this inserts a finished row rather than opening one.
	 *
	 * Both hooks land here because the only real difference between them is the shape of the
	 * second argument, and normalising that once is better than branching at two call sites:
	 *
	 *   action_scheduler_failed_execution     ($action_id, Exception $e, $context)
	 *   action_scheduler_unexpected_shutdown  ($action_id, array $error)
	 *
	 * @since 1.0.0
	 *
	 * @param int    $iActionId Action Scheduler's own action id.
	 * @param mixed  $mError    An Exception, or an error_get_last()-shaped array.
	 * @param string $sContext  Execution context ('WP Cron', 'Async Request', 'WP CLI'...).
	 * @return void
	 */
	public function record_failure($iActionId, $mError, $sContext = '')
	{
		$iActionId = (int) $iActionId;
		$aError    = self::normalise_error($mError);
		$aMeta     = $this->action_meta($iActionId);
		$fNow      = microtime(true);

		// In 'all' mode the open bracket already timed this action, and a throwing action fires
		// action_scheduler_failed_execution without ever firing action_scheduler_after_execute -
		// so the real start time is sitting in aOpen while the row would otherwise record the END
		// time as the start. The failure row is the one row that matters most here.
		$aOpen = $this->aOpen[$iActionId] ?? null;

		unset($this->aOpen[$iActionId]);

		$aFields = array(
			'request_id'   => CRONMON_Recorder::current_request_id(),
			'hook'         => $aMeta['hook'],
			// Action Scheduler actions have an id, not a serialised argument set. Storing the id
			// here keeps one column meaning "which instance of this hook" across both queues.
			'args_hash'    => (string) $iActionId,
			'scheduled_at' => $aMeta['scheduled_at'],
			'started_at'   => is_array($aOpen) ? $aOpen['started'] : $fNow,
			'status'       => CRONMON_Store::STATUS_FATAL,
			'error_type'   => $aError['type'],
			'error_count'  => 1,
			'error_message' => $aError['message'].('' === $sContext ? '' : ' [context: '.$sContext.']'),
		);

		// The key is omitted rather than set to null when nothing timed the action: close_run()
		// casts whatever it is given, so a null duration would be written as the number 0 and
		// read as an action that finished instantly.
		if(is_array($aOpen))
		{
			$aFields['duration'] = $fNow - $aOpen['started'];

			CRONMON_Recorder::release_peak($aOpen['peak_mark']);
		}

		$this->oStore->insert_run($aFields);
	}

	/**
	 * Starts timing an action. Only registered in 'all' mode.
	 *
	 * The action_scheduler_before_execute hook passes only the id and the context - no action object - so
	 * nothing that needs the hook name can happen here. That is deliberate on their side and
	 * convenient on ours: the expensive store lookup waits until close, where the object is
	 * handed over for free.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $iActionId Action id.
	 * @param string $sContext  Execution context.
	 * @return void
	 */
	public function open_action($iActionId, $sContext = '')
	{
		// Reset per action, as CRONMON_Recorder::open_bracket() does per event: without it the
		// figure is the request-wide peak, so every action after a heavy one shows the heavy one.
		// Through the recorder's helper, so the enclosing cron run keeps the peak this discards.
		$iPeakMark = CRONMON_Recorder::reset_peak();

		$this->aOpen[(int) $iActionId] = array(
			'peak_mark' => $iPeakMark,
			'started'   => microtime(true),
			'queries'   => isset($GLOBALS['wpdb']) ? (int) $GLOBALS['wpdb']->num_queries : 0,
			// Baseline for the "memory added" figure, taken after the reset above; see
			// CRONMON_Recorder::open_bracket() for why the baseline is subtracted.
			'memory'    => memory_get_usage(false),
		);
	}

	/**
	 * Writes the row for a completed action. Only registered in 'all' mode.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $iActionId Action id.
	 * @param mixed  $oAction   The ActionScheduler_Action, handed over by the hook.
	 * @param string $sContext  Execution context.
	 * @return void
	 */
	public function close_action($iActionId, $oAction = null, $sContext = '')
	{
		$iActionId = (int) $iActionId;

		if(!isset($this->aOpen[$iActionId]))
		{
			return;
		}

		$aOpen = $this->aOpen[$iActionId];

		unset($this->aOpen[$iActionId]);

		$sHook = '';

		if(is_object($oAction) && method_exists($oAction, 'get_hook'))
		{
			$sHook = (string) $oAction->get_hook();
		}

		if('' === $sHook)
		{
			$sHook = $this->action_meta($iActionId)['hook'];
		}

		$this->oStore->insert_run(array(
			'request_id'   => CRONMON_Recorder::current_request_id(),
			'hook'         => $sHook,
			'args_hash'    => (string) $iActionId,
			'scheduled_at' => 0,
			'started_at'   => $aOpen['started'],
			'duration'     => microtime(true) - $aOpen['started'],
			'memory_peak'  => max(0, CRONMON_Recorder::peak_since($aOpen['peak_mark']) - (int) ($aOpen['memory'] ?? 0)),
			'queries'      => max(0, (isset($GLOBALS['wpdb']) ? (int) $GLOBALS['wpdb']->num_queries : 0) - $aOpen['queries']),
			'status'       => CRONMON_Store::STATUS_OK,
		));

		CRONMON_Recorder::release_peak($aOpen['peak_mark']);
	}

	/**
	 * Forgets an opened action that Action Scheduler ended without running. Only registered in 'all' mode.
	 *
	 * After action_scheduler_before_execute, Action Scheduler can still decide not to run the
	 * action - no longer pending (execution_ignored), corrupt (canceled_corrupted_action), or a
	 * throw inside either (failed_validation) - and then fires neither after_execute nor
	 * failed_execution. Without this its peak mark stays open and release_peak() keeps one logged
	 * peak per later run for the life of the process. Writes no row: nothing ran.
	 *
	 * @since 2.0.0
	 *
	 * @param int $iActionId Action id.
	 * @return void
	 */
	public function drop_action($iActionId)
	{
		$iActionId = (int) $iActionId;

		if(!isset($this->aOpen[$iActionId]))
		{
			return;
		}

		$iPeakMark = $this->aOpen[$iActionId]['peak_mark'];

		unset($this->aOpen[$iActionId]);

		CRONMON_Recorder::release_peak($iPeakMark);
	}

	/**
	 * The hook name and scheduled time behind an action id.
	 *
	 * Every call is wrapped, because by the time a failure hook fires the action may already
	 * have been deleted by another process, and Action Scheduler's store throws rather than
	 * returning null. A logging path that can itself fatal is worse than one that reports
	 * "unknown".
	 *
	 * @since 1.5.1
	 *
	 * @param int $iActionId Action id.
	 * @return array array('hook' => string, 'scheduled_at' => int)
	 */
	protected function action_meta($iActionId)
	{
		$aOut = array('hook' => 'action_scheduler_unknown_action', 'scheduled_at' => 0);

		try
		{
			$oAction = ActionScheduler::store()->fetch_action((int) $iActionId);

			if(!is_object($oAction) || !method_exists($oAction, 'get_hook'))
			{
				return $aOut;
			}

			$sHook = (string) $oAction->get_hook();

			if('' !== $sHook)
			{
				$aOut['hook'] = $sHook;
			}

			$oSchedule = method_exists($oAction, 'get_schedule') ? $oAction->get_schedule() : null;

			if(is_object($oSchedule) && method_exists($oSchedule, 'get_date'))
			{
				$oDate = $oSchedule->get_date();

				if(is_object($oDate) && method_exists($oDate, 'getTimestamp'))
				{
					$aOut['scheduled_at'] = (int) $oDate->getTimestamp();
				}
			}
		}
		catch(Throwable $oError)
		{
			// Deliberately swallowed. See the docblock.
			return $aOut;
		}

		return $aOut;
	}

	/**
	 * Flattens either failure shape into one message and one error level.
	 *
	 * Pure, so the two-shapes-one-row decision can be asserted rather than trusted.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mError An Exception/Throwable, or an error_get_last()-shaped array.
	 * @return array array('type' => int, 'message' => string)
	 */
	public static function normalise_error($mError)
	{
		if($mError instanceof Throwable)
		{
			// Action Scheduler rethrows a failed action wrapped in its own exception, whose file and
			// line are its queue runner's. The innermost one is where the action actually failed.
			while($mError->getPrevious() instanceof Throwable)
			{
				$mError = $mError->getPrevious();
			}

			return array(
				// An uncaught exception ends the request the same way E_ERROR does, and the
				// runs table stores a PHP error level, not an exception class.
				'type'    => E_ERROR,
				'message' => CRONMON_Store::truncate_message(get_class($mError).': '.$mError->getMessage().' in '.$mError->getFile().':'.$mError->getLine()),
			);
		}

		if(is_array($mError))
		{
			$sMessage = isset($mError['message']) ? (string) $mError['message'] : '';

			if(isset($mError['file']))
			{
				$sMessage .= ' in '.$mError['file'].':'.(isset($mError['line']) ? $mError['line'] : 0);
			}

			return array(
				'type'    => isset($mError['type']) ? (int) $mError['type'] : E_ERROR,
				'message' => CRONMON_Store::truncate_message($sMessage),
			);
		}

		return array(
			'type'    => E_ERROR,
			'message' => CRONMON_Store::truncate_message(is_scalar($mError) ? (string) $mError : 'Action Scheduler reported a failure with no message.'),
		);
	}
}
