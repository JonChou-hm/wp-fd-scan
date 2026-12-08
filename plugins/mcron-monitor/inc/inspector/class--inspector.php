<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Everything that can be learned about WP-Cron by reading, without running anything.
 *
 * The cron option's health, genuine duplicate events, whether a scheduled event is an orphan,
 * and what a slow event did to the events queued behind it. Most of it is pure functions over
 * arrays, which is why this class ships before the recorder does: the findings can be asserted
 * in a test rather than inferred from a site that happened to misbehave.
 *
 * The pure/impure split is deliberate and load bearing. The statics take arrays and return
 * arrays, never touch the database or the cron option, and are covered by tests/test-inspector.php
 * with WordPress not loaded. They do call a handful of WordPress helpers for wording and
 * formatting (__(), _n(), number_format_i18n(), size_format(), admin_url(), add_query_arg()), which
 * the tests stub, and paused_hooks() reads one option. The instance methods are the thin
 * WordPress-aware shell that fetches the arrays from the option, the database and
 * $GLOBALS['wp_filter'].
 *
 * Scope: this class reads and judges. The one action it owns is remove_duplicates(), because
 * the removal rules are the detection rules run backwards and splitting them across two files
 * would let them drift apart.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Inspector
{
	/**
	 * Serialised size at which the cron option is worth warning about.
	 *
	 * Not an arbitrary round number: 150 KB is core's own wp_max_autoloaded_option_size default
	 * (wp-includes/option.php), the size limit WordPress applies to every *other* autoloaded
	 * option. It cannot apply to cron, because _set_cron_array() passes literal true for
	 * $autoload, and wp_determine_option_autoload_value() returns 'on' straight out of
	 * is_bool($autoload) - before the wp_default_autoload_value filter that the size check hangs
	 * off ever runs. So the cron option is the one autoloaded option core never size-checks, and
	 * this is the threshold core would have used if it did. Say that in the UI; it turns a
	 * number into an argument.
	 *
	 * The literal is core's exactly - decimal 150000, not the binary 150 KiB - because the UI
	 * cites it as core's own number. An approximation would make that sentence untrue by 3,600
	 * bytes, and the whole value of the claim is that a reader can go and check it.
	 */
	const WARNING_BYTES = 150000;

	/** Past this the option is a performance incident on every request, not a warning. */
	const CRITICAL_BYTES = 500000;

	/**
	 * Where the duplicate guard writes the attempts it rejected.
	 *
	 * Not autoloaded, and capped at BLOCKED_MAX entries. A rejection nobody can see is
	 * indistinguishable from a bug in whichever plugin was doing the scheduling, so the Events
	 * screen reads this and says what it stopped.
	 */
	const BLOCKED_OPTION = 'cronmon_blocked';

	/** Rejections kept. The list is evidence that the guard is working, not an audit trail. */
	const BLOCKED_MAX = 20;

	/**
	 * Runs that must be observed before "safe to delete" is offered.
	 *
	 * Deleting a scheduled event is the only destructive thing this plugin ever recommends, and a
	 * sample of one is not evidence. A hook paused in WP Crontrol, or one whose owning plugin was
	 * deactivated for a single run, is indistinguishable from a genuine orphan on one observation.
	 * Below this the verdict is 'unknown' and says how many more runs it needs - which is a
	 * falsifiable statement in its own right, unlike a premature recommendation.
	 */
	const ORPHAN_MIN_RUNS = 3;

	/**
	 * Maximum removals per confirmed request. The next batch needs a fresh dry run and approval.
	 */
	const BATCH_SIZE = 100;

	/**
	 * Events sharing one second before the Events screen calls it a pile-up.
	 *
	 * Two events at the same second is a coincidence. Three is a pattern - almost always midnight,
	 * because wp_schedule_event() is nearly always handed a whole-hour timestamp - and a pile-up is
	 * what turns one slow callback into a request that overruns WP_CRON_LOCK_TIMEOUT.
	 */
	const PILEUP_MIN = 3;

	/** The "recent" window the trend findings read: the last 24 hours. */
	const TREND_RECENT_SECONDS = DAY_IN_SECONDS;

	/** The "older" window the duration regression compares against: the 7 days before the recent one. */
	const TREND_OLDER_SECONDS = 7 * DAY_IN_SECONDS;

	/** Most run rows the trend findings read per window, newest first. Keeps the Health screen cheap at any row cap. */
	const TREND_MAX_ROWS = 5000;

	/** A hook is flagged when its recent median duration is at least this many times its older median. */
	const REGRESSION_FACTOR = 3;

	/** Successful runs with a duration needed in EACH window before a regression is claimed. */
	const REGRESSION_MIN_RUNS = 10;

	/** A hook is flagged only when its recent median is also at least this many seconds; below it a ratio is millisecond jitter. */
	const REGRESSION_MIN_SECONDS = 0.5;

	/** A hook whose median start is more than this many seconds after it was due is flagged as late. */
	const DRIFT_WARN_SECONDS = 300;

	/**
	 * The same threshold with DISABLE_WP_CRON set. A system cron every 10-15 minutes leaves events a
	 * median of half that interval late by design, so 300 s would warn on every such site forever.
	 */
	const DRIFT_WARN_SECONDS_SYSTEM_CRON = 1800;

	/** Hooks named in one trend finding before the rest are only counted. */
	const TREND_HOOKS_SHOWN = 5;

	/** @var CRONMON_Store Answers for both custom tables. */
	protected $oStore;

	/** @var CRONMON_Attribution|null Resolves callbacks to the plugin, theme or core that owns them. */
	protected $oAttribution;

	/**
	 * Resolved components, "hook" => string[]. Request-scoped, never invalidated.
	 *
	 * Resolving walks $wp_filter and reflects every callback on the hook, and the Events screen
	 * calls it once per event - so a thousand single events on one hook meant a thousand
	 * identical reflection passes before the table had even sorted. The answer is a property of
	 * the hook and cannot change inside one request.
	 *
	 * @var array<string,array>
	 */
	protected $aComponentCache = array();

	/**
	 * Stores the Store and Attribution resolver this instance reads through.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Store            $oStore       The one instance that answers for both tables.
	 * @param CRONMON_Attribution|null $oAttribution Callback ownership resolver, or null outside
	 *                                               wp-admin, where CRONMON_Main does not load it.
	 *                                               Every call to it is guarded with is_object().
	 * @return void
	 */
	public function __construct($oStore, $oAttribution)
	{
		$this->oStore       = $oStore;
		$this->oAttribution = $oAttribution;
	}

	/**
	 * Counts leaf events in a _get_cron_array()-shaped array.
	 *
	 * No type declaration on the parameter on purpose: this is fed straight from get_option('cron')
	 * in places, and a site with a corrupted option must get 0 back rather than a TypeError on
	 * the Health screen.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aCron array($iTimestamp => array($sHook => array($sArgsHash => $aLeaf))).
	 * @return int Number of leaf events. 0 for anything that is not an array.
	 */
	public static function count_events($aCron)
	{
		if(!is_array($aCron))
		{
			return 0;
		}

		$iCount = 0;

		foreach($aCron as $aHooks)
		{
			// get_option('cron') carries a scalar under the 'version' key alongside the
			// timestamps. _get_cron_array() unsets it before returning, but this method is
			// reachable from both, so the skip has to be here.
			if(!is_array($aHooks))
			{
				continue;
			}

			foreach($aHooks as $aKeys)
			{
				if(is_array($aKeys))
				{
					$iCount += count($aKeys);
				}
			}
		}

		return $iCount;
	}

	/**
	 * Grades a serialised option size.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $iBytes LENGTH(option_value) of the cron row.
	 * @return string 'ok', 'warning' at WARNING_BYTES and above, 'critical' at CRITICAL_BYTES and above.
	 */
	public static function severity_for_bytes($iBytes)
	{
		$iBytes = (int) $iBytes;

		if($iBytes >= self::CRITICAL_BYTES)
		{
			return 'critical';
		}

		if($iBytes >= self::WARNING_BYTES)
		{
			return 'warning';
		}

		return 'ok';
	}

	/**
	 * Flattens the cron array into a timestamp-ascending list of events.
	 *
	 * The args_hash is the array key core already stores, never a recomputed md5: recomputing it
	 * would disagree with core the moment a plugin schedules with an object whose serialisation
	 * is not stable, and the disagreement would silently show up as "no duplicates found".
	 *
	 * The args *array* is kept alongside the hash because wp_unschedule_event() recomputes
	 * md5(serialize($args)) internally - hand it a hash and it deletes nothing, without error.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aCron A _get_cron_array()-shaped array.
	 * @return array[] Each: timestamp int, hook string, args_hash string, schedule string|false,
	 *                 args array, interval int|null.
	 */
	public static function group_events($aCron)
	{
		if(!is_array($aCron))
		{
			return array();
		}

		$aEvents = array();

		foreach($aCron as $mTimestamp => $aHooks)
		{
			if(!is_array($aHooks))
			{
				continue;
			}

			foreach($aHooks as $sHook => $aKeys)
			{
				if(!is_array($aKeys))
				{
					continue;
				}

				foreach($aKeys as $sArgsHash => $aLeaf)
				{
					if(!is_array($aLeaf))
					{
						continue;
					}

					$aEvents[] = array(
						'timestamp' => (int) $mTimestamp,
						'hook'      => (string) $sHook,
						'args_hash' => (string) $sArgsHash,
						'schedule'  => $aLeaf['schedule'] ?? false,
						'args'      => is_array($aLeaf['args'] ?? null) ? $aLeaf['args'] : array(),
						'interval'  => $aLeaf['interval'] ?? null,
					);
				}
			}
		}

		usort($aEvents, array(__CLASS__, 'compare_timestamp'));

		return $aEvents;
	}

	/**
	 * Sorts two group_events() rows oldest first.
	 *
	 * A named comparator rather than a closure so the sort order is one thing with one name that
	 * find_duplicates() can reuse. Events sharing a timestamp fall back to hook, then args hash:
	 * PHP's sort is only stable from 8.0, and the plugin supports 7.4, so a tie must never be left
	 * for usort() to settle.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aLeft  One event.
	 * @param array $aRight Another.
	 * @return int Negative, zero or positive in usort()'s convention.
	 */
	protected static function compare_timestamp($aLeft, $aRight)
	{
		return (((int) $aLeft['timestamp']) <=> ((int) $aRight['timestamp']))
			?: strcmp((string) $aLeft['hook'], (string) $aRight['hook'])
			?: strcmp((string) $aLeft['args_hash'], (string) $aRight['args_hash']);
	}

	/**
	 * Finds recurring duplicates: same hook, same args, same schedule.
	 *
	 * Schedule is part of the identity, and that is the whole difference between this and a
	 * naive "two events with the same name" check. An hourly and a daily copy of the same hook
	 * with the same args is the entirely legitimate "6am and 12pm" pattern; calling it a
	 * duplicate and deleting one is data loss the site owner cannot undo. Single events are
	 * excluded: scheduling the same callback and args at two different times can be intentional,
	 * and their shared `false` schedule does not make the later occurrence redundant.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aEvents Output of group_events().
	 * @return array<string,array> Groups of more than one, keyed by the grouping key. Each:
	 *                             key string, hook string, events array (timestamp ascending),
	 *                             keep array (the earliest), remove array (the rest).
	 */
	public static function find_duplicates($aEvents)
	{
		if(!is_array($aEvents))
		{
			return array();
		}

		$aBuckets = array();

		foreach($aEvents as $aEvent)
		{
			if(!is_array($aEvent))
			{
				continue;
			}

			if(false === ($aEvent['schedule'] ?? false))
			{
				continue;
			}

			$sKey = $aEvent['hook'].'|'.$aEvent['args_hash'].'|'.self::schedule_key($aEvent);

			$aBuckets[$sKey][] = $aEvent;
		}

		$aGroups = array();

		foreach($aBuckets as $sKey => $aMembers)
		{
			if(count($aMembers) < 2)
			{
				continue;
			}

			usort($aMembers, array(__CLASS__, 'compare_timestamp'));

			$aGroups[$sKey] = array(
				'key'    => $sKey,
				'hook'   => $aMembers[0]['hook'],
				'events' => $aMembers,
				// The earliest survives, not the latest: it is the one whose next run is soonest,
				// so keeping it is the choice that changes the site's behaviour least.
				'keep'   => $aMembers[0],
				'remove' => array_slice($aMembers, 1),
			);
		}

		return $aGroups;
	}

	/**
	 * The schedule component of a grouping key.
	 *
	 * The value false is what core stores for a single event. It has to become a string before it can
	 * be concatenated into a key, and 'single' is chosen over '' so the key stays readable in a
	 * log line or an AJAX payload. N-15b: an array or object from a corrupt cron option becomes
	 * '(unreadable)' rather than a cast, which warns for an array and throws for an object.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aEvent One group_events() row.
	 * @return string The recurrence name, the literal 'single', or '(unreadable)'. Never ''.
	 */
	protected static function schedule_key($aEvent)
	{
		$mSchedule = $aEvent['schedule'] ?? false;

		if(!is_scalar($mSchedule) && null !== $mSchedule)
		{
			return '(unreadable)';
		}

		return (false === $mSchedule || '' === $mSchedule || null === $mSchedule) ? 'single' : (string) $mSchedule;
	}

	/**
	 * Decides whether a scheduled event still has anyone listening, and says why.
	 *
	 * This is the feature the plugin exists for, and its value is entirely in the fact that the
	 * claim is falsifiable: every label carries the counts it was derived from, so a site owner
	 * can disagree with it on evidence rather than on trust.
	 *
	 * The counts come from cronmon_hooks, not from counting cronmon_runs rows: retention and the
	 * row cap erode run rows, and a daily event would lose its "observed 14 times, 0 callbacks"
	 * evidence before it ever accumulated.
	 *
	 * Order of the checks matters. Present-tense evidence beats history, so 'active' is decided
	 * first; then 'unknown', because a verdict with no observations behind it is a guess and
	 * this method must never produce a delete recommendation from a guess.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $iRunsObserved       cronmon_hooks.runs_total.
	 * @param mixed $iRunsWithCallbacks  cronmon_hooks.runs_with_cb.
	 * @param mixed $aStaticCallbacks    What $GLOBALS['wp_filter'][$sHook] shows from this request,
	 *                                   or null when it was not evaluated. null and empty are the
	 *                                   same answer here, and neither can produce 'active'.
	 * @param mixed $mCallbacksChangedAt Optional. cronmon_hooks.callbacks_changed_at: false when the
	 *                                   caller has not looked (the default - reproduces the wording
	 *                                   from before this parameter existed), null when it looked and
	 *                                   the callback set has never changed since tracking began, or
	 *                                   a timestamp when it has. Strengthens the 'orphaned' label
	 *                                   only when explicitly null; a caller that never asks gets the
	 *                                   claim it asked for and no more.
	 * @return array verdict: 'active'|'unknown'|'cron-only'|'orphaned'. label: translated, with
	 *               its own evidence in it.
	 */
	public static function orphan_verdict($iRunsObserved, $iRunsWithCallbacks, $aStaticCallbacks, $mCallbacksChangedAt = false)
	{
		$iRunsObserved      = (int) $iRunsObserved;
		$iRunsWithCallbacks = (int) $iRunsWithCallbacks;
		$iStatic            = is_array($aStaticCallbacks) ? count($aStaticCallbacks) : 0;

		if($iStatic > 0)
		{
			return array(
				'verdict' => 'active',
				/* translators: %s: number of callbacks registered on the hook in this request. */
				'label'   => sprintf(_n('%s callback is registered on this hook right now', '%s callbacks are registered on this hook right now', $iStatic, 'mcron-monitor'), number_format_i18n($iStatic)),
			);
		}

		if(0 === $iRunsObserved)
		{
			return array(
				'verdict' => 'unknown',
				'label'   => __('Not yet observed - no verdict until this event has run at least once', 'mcron-monitor'),
			);
		}

		if($iRunsWithCallbacks > 0)
		{
			// No minimum here on purpose. "Do not delete" is the safe direction, and a single
			// observation of a live callback is already enough to know the event is not an orphan.
			return array(
				'verdict' => 'cron-only',
				/* translators: %s: number of cron runs in which callbacks were observed. */
				'label'   => sprintf(_n('Callbacks observed during %s cron run - registered only in cron context, do not delete', 'Callbacks observed during %s cron runs - registered only in cron context, do not delete', $iRunsWithCallbacks, 'mcron-monitor'), number_format_i18n($iRunsWithCallbacks)),
			);
		}

		if($iRunsObserved < self::ORPHAN_MIN_RUNS)
		{
			// Observed, but not often enough to recommend deleting anything. This is the only
			// destructive recommendation the plugin makes, and one observation is not evidence:
			// a hook paused in WP Crontrol, or one whose owning plugin happened to be inactive
			// for a single run, looks exactly like a real orphan from a sample of one.
			return array(
				'verdict' => 'unknown',
				'label'   => sprintf(
					/* translators: 1: number of runs observed so far, 2: number of runs needed before a verdict. */
					_n('Observed %1$s time with no callbacks - not enough yet to recommend deleting (needs %2$s)', 'Observed %1$s times with no callbacks - not enough yet to recommend deleting (needs %2$s)', $iRunsObserved, 'mcron-monitor'),
					number_format_i18n($iRunsObserved),
					number_format_i18n(self::ORPHAN_MIN_RUNS)
				),
			);
		}

		if(null === $mCallbacksChangedAt)
		{
			// The stronger claim: not only has nothing answered, the set of callbacks the site
			// registers for this hook has not changed since tracking began, so this is not the
			// coincidence of catching a hook mid-deploy.
			return array(
				'verdict' => 'orphaned',
				/* translators: %s: number of observed runs. */
				'label'   => sprintf(_n('0 callbacks observed across the last %s run, and the callback set has not changed since we started watching - safe to delete', '0 callbacks observed across the last %s runs, and the callback set has not changed since we started watching - safe to delete', $iRunsObserved, 'mcron-monitor'), number_format_i18n($iRunsObserved)),
			);
		}

		return array(
			'verdict' => 'orphaned',
			/* translators: %s: number of observed runs. */
			'label'   => sprintf(_n('0 callbacks observed across the last %s run - safe to delete', '0 callbacks observed across the last %s runs - safe to delete', $iRunsObserved, 'mcron-monitor'), number_format_i18n($iRunsObserved)),
		);
	}

	/**
	 * The paused verdict, naming whichever pauser or pausers are responsible.
	 *
	 * Two independent pausers can suppress the same hook - this plugin's own CRONMON_Pauser and
	 * WP Crontrol's - and a label that named only one when both are true would send whoever reads
	 * it to check the wrong plugin's setting. The verdict itself stays 'paused' regardless: the
	 * one thing both facts share is that no orphan verdict may be drawn while either is true.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $bHere     True when CRONMON_Pauser::is_paused() is true for this hook.
	 * @param mixed $bCrontrol True when the hook is in WP Crontrol's own paused-hook option.
	 * @return array verdict: 'paused'. label: translated, naming whichever pauser(s) are true.
	 */
	public static function paused_verdict($bHere, $bCrontrol)
	{
		if($bHere && $bCrontrol)
		{
			$sLabel = __('Paused here and paused in WP Crontrol - its callbacks are removed before they run, so no verdict can be drawn', 'mcron-monitor');
		}
		elseif($bHere)
		{
			$sLabel = __('Paused here - its callbacks are removed before they run, so no verdict can be drawn', 'mcron-monitor');
		}
		else
		{
			$sLabel = __('Paused in WP Crontrol - its callbacks are removed before they run, so no verdict can be drawn', 'mcron-monitor');
		}

		return array(
			'verdict' => 'paused',
			'label'   => $sLabel,
		);
	}

	/**
	 * Names the plain-English cause of a failed wp-cron.php spawn probe.
	 *
	 * WP Crontrol performs the same probe and reports the raw HTTP code, then stops - this is the
	 * differentiating half of the feature: turning that code into a cause a site owner can act on.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $iCode       The HTTP response code from the probe, or 0 when the request itself
	 *                           failed before a response arrived.
	 * @param mixed $sErrorCode  The WP_Error code string when $iCode is 0, else ''.
	 * @return string Plain-English cause, or '' when the probe succeeded.
	 */
	public static function spawn_diagnosis($iCode, $sErrorCode)
	{
		$iCode = (int) $iCode;

		if(0 === $iCode)
		{
			if('' === (string) $sErrorCode)
			{
				return '';
			}

			return __('The site could not reach itself over HTTP - check for a firewall, security plugin or host restriction blocking loopback requests', 'mcron-monitor');
		}

		switch(true)
		{
			case $iCode < 300:
				return '';

			// Not "a redirect is harmless because the HTTP API follows it": wp_remote_post() follows
			// up to five redirects itself, so a 3xx that survives to be the response code was NOT
			// followed - which means wp-cron.php never executed. Calling that ok is the exact false
			// reassurance this method exists to remove.
			case $iCode < 400:
				return __('The request is being redirected and wp-cron.php never ran - usually a mismatch between the site URL and what the server serves', 'mcron-monitor');

			case 401 === $iCode:
				return __('The request needed HTTP authentication - the usual cause on a staging site protected by a login prompt', 'mcron-monitor');

			case 403 === $iCode:
				return __('Something is refusing the request - a firewall, security plugin or hosting rule is blocking wp-cron.php', 'mcron-monitor');

			case 404 === $iCode:
				return __('wp-cron.php could not be found - check that the file exists at the site root', 'mcron-monitor');

			case $iCode >= 500 && $iCode < 600:
				return __('The server errored while running wp-cron.php - check the PHP error log, which is where the answer is', 'mcron-monitor');

			default:
				/* translators: %d: the unexpected HTTP response code. */
				return sprintf(__('Unexpected HTTP response code: %d', 'mcron-monitor'), $iCode);
		}
	}

	/**
	 * Explains what one slow event did to the events queued behind it in the same request.
	 *
	 * Every field is read with ?? because the caller assembles these rows from a database read
	 * and from live joins, and a healthy request's rows legitimately carry neither ran_later_at
	 * nor handover_delay. A missing key is an answer, not a warning.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aRuns        Run rows of ONE request_id. STARVED rows may carry ran_later_at
	 *                            (float|null); any row may carry handover_delay (float).
	 * @param mixed $iLockTimeout WP_CRON_LOCK_TIMEOUT for the site, in seconds.
	 * @return array culprit array|null, deferred int, unrun int, overrun_by float,
	 *               handover_delay float|null, overflow int (starved events past the recorder's
	 *               row cap, counted in neither deferred nor unrun).
	 */
	public static function starvation_report($aRuns, $iLockTimeout)
	{
		$iLockTimeout = (int) $iLockTimeout;
		$aCulprit     = null;
		$fLongest     = 0.0;
		$iDeferred    = 0;
		$iUnrun       = 0;
		$iOverflow    = 0;
		$fHandover    = null;

		foreach((array) $aRuns as $aRun)
		{
			if(!is_array($aRun))
			{
				continue;
			}

			$fDuration = (float) ($aRun['duration'] ?? 0.0);

			// Longest first, not first-past-the-post: two events can both overrun in one request
			// and the site owner needs the one that cost the most, not the one that ran earliest.
			if($fDuration > $iLockTimeout && $fDuration > $fLongest)
			{
				$fLongest = $fDuration;
				$aCulprit = $aRun;
			}

			if(CRONMON_Store::STATUS_STARVED === (int) ($aRun['status'] ?? -1))
			{
				// The recorder's overflow row is a count, not an event. Rows written before the
				// count was stored as plain digits carry an md5 instead and read as 0.
				if(CRONMON_Store::STARVED_OVERFLOW_HOOK === ($aRun['hook'] ?? ''))
				{
					$sCount     = (string) ($aRun['args_hash'] ?? '');
					$iOverflow += 1 === preg_match('/^\d{1,9}\z/', $sCount) ? (int) $sCount : 0;
				}
				elseif(null === ($aRun['ran_later_at'] ?? null))
				{
					$iUnrun++;
				}
				else
				{
					$iDeferred++;
				}
			}

			if(null === $fHandover && null !== ($aRun['handover_delay'] ?? null))
			{
				$fHandover = (float) $aRun['handover_delay'];
			}
		}

		return array(
			'culprit'        => $aCulprit,
			'deferred'       => $iDeferred,
			'unrun'          => $iUnrun,
			'overrun_by'     => null === $aCulprit ? 0.0 : round($fLongest - $iLockTimeout, 3),
			'handover_delay' => $fHandover,
			'overflow'       => $iOverflow,
		);
	}

	/**
	 * The cron option's size, event count, real autoload state and severity grade.
	 *
	 * The autoload column is read rather than assumed. _set_cron_array() always passes true, so
	 * the answer is all but certain - but "we looked, and the column says on" is a finding the
	 * Health screen can stand behind, where "core always sets it" is a claim about core.
	 *
	 * @since 1.0.0
	 *
	 * @return array bytes int, events int, autoloaded bool, severity string.
	 */
	public function get_option_health()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- LENGTH() and the autoload column are not obtainable through get_option(), which hands back the unserialised value from the alloptions cache; caching the size of the option would defeat the point of measuring it.
		$aRow = $wpdb->get_row(
			$wpdb->prepare('SELECT LENGTH(option_value) AS option_bytes, autoload FROM %i WHERE option_name = %s LIMIT 1', $wpdb->options, 'cron'),
			ARRAY_A
		);

		$iBytes = is_array($aRow) ? (int) $aRow['option_bytes'] : 0;

		return array(
			'bytes'      => $iBytes,
			// 'on' is 6.6+, 'yes' is the pre-6.6 value still present on upgraded sites, 'auto-on'
			// is what the filter path writes, and 'auto' (no explicit choice) autoloads too. The
			// list is core's wp_autoload_values_to_autoload(), restated because that is 6.6+.
			'autoloaded' => is_array($aRow) ? in_array($aRow['autoload'], array('on', 'yes', 'auto-on', 'auto'), true) : false,
			'events'     => self::count_events(_get_cron_array()),
			'severity'   => self::severity_for_bytes($iBytes),
		);
	}

	/**
	 * Why there is nothing for the spawn probe to reach, or '' when probing this site means something.
	 *
	 * Three states, in WP Crontrol's own order and from its own list
	 * (wp-crontrol/src/bootstrap.php:1329-1358 - the guards that sit immediately above the request
	 * this probe was told to match). All three are facts about how the site is configured, not
	 * faults: on every one of them core makes no loopback POST at all, so anything a probe found
	 * would be an accusation about the wrong thing.
	 *
	 * ALTERNATE_WP_CRON is the one that would have hurt. That constant exists precisely for sites
	 * whose loopback is blocked - core redirects the visitor to a ?doing_wp_cron URL and runs
	 * wp-cron.php inline instead - so probing there tells a site whose cron works, in red, that a
	 * firewall is blocking it. Crontrol says nothing of the kind on that install, and two plugins
	 * disagreeing about one site is the support thread the parity mandate was bought to prevent.
	 *
	 * An instance method rather than a static because the statics in this class are pure functions
	 * over arrays by contract; this one reads the environment.
	 *
	 * @since 1.1.0
	 *
	 * @return string One informational sentence, or '' when the loopback spawn is what this site
	 *                really uses and a probe of it is worth making.
	 */
	protected function spawn_manager()
	{
		// Crontrol's list verbatim, so a Cavalcade or Cron Control site gets the same answer from
		// both plugins. Both replace the spawner outright rather than filtering it.
		$aRunners = array(
			'\HM\Cavalcade\Plugin\Job'         => 'Cavalcade',
			'\Automattic\WP\Cron_Control\Main' => 'Cron Control',
		);

		foreach($aRunners as $sClass => $sPlugin)
		{
			if(class_exists($sClass))
			{
				/* translators: %s: the name of the plugin that runs cron on this site. */
				return sprintf(__('WP-Cron spawning is managed by the %s plugin, so there is nothing for this probe to reach.', 'mcron-monitor'), $sPlugin);
			}
		}

		if(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON)
		{
			return __('DISABLE_WP_CRON is set, so nothing on this site spawns wp-cron.php over HTTP. There is nothing to probe, and a failed probe here would be reporting a deliberate configuration as a fault.', 'mcron-monitor');
		}

		if(defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON)
		{
			return __('ALTERNATE_WP_CRON is set, so cron runs inline after a redirect rather than through a loopback request. There is no loopback for this probe to test - which is the whole point of that constant, on a site whose loopback does not work.', 'mcron-monitor');
		}

		return '';
	}

	/**
	 * Asks this site's own wp-cron.php whether it can be reached, and names the cause when it cannot.
	 *
	 * The mechanics are WP Crontrol's, deliberately: the same cron_request filter, the same
	 * https_local_ssl_verify filter, the same 3-second blocking POST. A site that answered our probe
	 * differently from theirs would produce a "your plugin says X, theirs says Y" support thread
	 * that neither plugin could settle. What differs is the return value - spawn_diagnosis() turns
	 * the code into a cause, where Crontrol reports the code and stops.
	 *
	 * This is the only outbound request this plugin makes other than the alert webhook, and unlike
	 * that one it goes to this site's own address and to no third party. Standing rule 1 - nothing
	 * outbound on a request the user did not initiate - is enforced here rather than in the callers,
	 * because here is where it is promised. Every caller is a screen a user opened: the Cron Health
	 * screen, the nonced "Check again" button on it, and the Site Health overdue test.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $bForce True to ignore the cached answer and probe now - the "Check again"
	 *                      button, for a user who has this minute fixed their firewall. Cannot
	 *                      force a probe out of a cron or WP-CLI request; nothing can.
	 * @return array ok bool, code int (0 when no response arrived), reason string (the failure
	 *               cause, '' when ok), note string (why no probe applies here, '' when one did).
	 */
	public function spawn_status($bForce = false)
	{
		// Answered before the cache is even read: a constant is the truth about now, where a cached
		// failure could be from before somebody set it.
		$sNote = $this->spawn_manager();

		if('' !== $sNote)
		{
			return array(
				'ok'     => true,
				'code'   => 0,
				'reason' => '',
				'note'   => $sNote,
			);
		}

		$mCached = get_transient('cronmon_spawn_status');

		// WP-CLI is half of this guard on purpose. The Health screen two files away recommends
		// running cron from a system crontab with `wp cron event run --due-now`, and whether that
		// path defines DOING_CRON is not a question this method should have to depend on - the
		// guard makes it moot. Same two-clause idiom as the duplicate check in guard_schedule().
		$bNoProbe = wp_doing_cron() || (defined('WP_CLI') && WP_CLI);

		// Rebuilt key by key rather than handed back as found: a view indexes all four of these
		// straight off the array, so a transient an object cache or an earlier version left in
		// another shape would turn the Health screen into a row of PHP notices. ok is derived from
		// reason rather than read, so a partial array can never claim health while a cause is
		// printed beside it.
		if(is_array($mCached) && ($bNoProbe || !$bForce))
		{
			$sCachedReason = (string) ($mCached['reason'] ?? '');

			return array(
				'ok'     => '' === $sCachedReason,
				'code'   => (int) ($mCached['code'] ?? 0),
				'reason' => $sCachedReason,
				'note'   => (string) ($mCached['note'] ?? ''),
			);
		}

		// Nothing cached, and no user behind this request. Absence of a probe is absence of a
		// finding, not a claim of health - and nothing is written, so a cron tick or a crontab
		// running WP-CLI can never seed or refresh the cache that the screens read.
		if($bNoProbe)
		{
			return array(
				'ok'     => true,
				'code'   => 0,
				'reason' => '',
				'note'   => '',
			);
		}

		$sDoingWpCron = sprintf('%.22F', microtime(true));

		/** This filter is documented in wp-includes/cron.php */
		// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- this is WordPress core's own "cron_request" filter, applied deliberately (not defined by this plugin) so a site's cron_request filters run identically under our probe and under core's real spawn.
		$aRequest = apply_filters('cron_request', array(
			'url'  => add_query_arg('doing_wp_cron', $sDoingWpCron, site_url('wp-cron.php')),
			'key'  => $sDoingWpCron,
			'args' => array(
				'timeout'   => 3,
				'blocking'  => true,
				/** This filter is documented in wp-includes/http.php */
				// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- this is WordPress core's own "https_local_ssl_verify" filter, applied deliberately (not defined by this plugin) so SSL verification here matches core's real spawn.
				'sslverify' => apply_filters('https_local_ssl_verify', false),
			),
		), $sDoingWpCron);

		// Forced back on after the filter, exactly as core and WP Crontrol do. A site that sets
		// blocking false for the real spawn is asking not to wait for cron; here there would be no
		// response left to judge, and every such site would be told it was fine.
		$aRequest['args']['blocking'] = true;

		$mResponse = wp_remote_post($aRequest['url'], $aRequest['args']);
		$bFailed   = is_wp_error($mResponse);
		$iCode     = $bFailed ? 0 : (int) wp_remote_retrieve_response_code($mResponse);
		$sReason   = self::spawn_diagnosis($iCode, $bFailed ? (string) $mResponse->get_error_code() : '');

		$aStatus = array(
			'ok'     => '' === $sReason,
			'code'   => $iCode,
			'reason' => $sReason,
			'note'   => '',
		);

		// The same hour Crontrol caches for. A loopback request on every Health screen load would
		// be an outbound request the reader did not ask for each time they glanced at the page.
		set_transient('cronmon_spawn_status', $aStatus, HOUR_IN_SECONDS);

		return $aStatus;
	}

	/**
	 * Every scheduled event, decorated with what only this class can work out.
	 *
	 * Adds: duplicate_key (the find_duplicates() group key, or ''), state (the cronmon_hooks row
	 * or null), paused (bool, true when either pauser suppresses this hook), pinned_time (the
	 * pinned time of day, or ''), first_seen (when the changelog first saw the event, or null),
	 * verdict (orphan_verdict(), paused_verdict() or the excluded array) and components (the
	 * owning plugin or theme).
	 *
	 * @since 1.0.0
	 *
	 * @return array[] group_events() rows plus the seven decorations.
	 */
	public function get_events()
	{
		$aCron   = _get_cron_array();
		$aEvents = self::group_events($aCron);
		$aGroups = self::find_duplicates($aEvents);

		// Viewing the screen is as good a moment as a cron request to notice a recurring event
		// that appeared or vanished, and it costs one option read on a site where nothing did.
		$oChangelog = new CRONMON_Changelog();
		$oChangelog->record($aCron);
		$aSeen = $oChangelog->seen();

		// Once, before the loop. A site with a thousand events would otherwise make a thousand
		// queries to render one screen. Gated on tables_exist() here, not in each caller: the
		// Events screen, its CSV export, health_report(), REST and WP-CLI all come through this
		// method, and with cronmon_hooks missing every event simply has no recorded state -
		// the cron option itself is still worth listing, and the missing-tables notice explains why.
		$aStates = $this->oStore->tables_exist() ? $this->oStore->get_all_hook_states() : array();

		// Also once, for the same reason. A hook paused in WP Crontrol has had its callbacks
		// removed by the pauser before our close bracket could see them, so it accumulates
		// "observed, no callbacks" runs and would eventually be recommended for deletion - the
		// one recommendation that must never be wrong. The option is absent on most sites.
		$aPaused = self::paused_hooks();

		// The same list the recorder consults, so the two can never disagree about which hooks are
		// off the record.
		$aExcluded = CRONMON_Boot::excluded_hooks();

		$aDuplicateKeys = array();

		foreach($aGroups as $sGroupKey => $aGroup)
		{
			foreach($aGroup['events'] as $aMember)
			{
				$aDuplicateKeys[$aMember['timestamp'].'|'.$aMember['hook'].'|'.$aMember['args_hash']] = $sGroupKey;
			}
		}

		foreach($aEvents as $iIndex => $aEvent)
		{
			// cronmon_hooks stores the hook cut to its 191-byte column; the duplicate groups and the
			// changelog are keyed by the full hook, so each map is read with the key it was built with.
			$sStateKey = CRONMON_Store::stored_hook($aEvent['hook']).'|'.$aEvent['args_hash'];
			$sEventKey = $aEvent['hook'].'|'.$aEvent['args_hash'];
			$aState    = $aStates[$sStateKey] ?? null;

			// Both pausers are checked, not only Crontrol's: this plugin's own CRONMON_Pauser
			// removes a hook's callbacks exactly the same way, and a hook can be paused by either,
			// both, or neither of them independently.
			$bPausedHere     = CRONMON_Pauser::is_paused($aEvent['hook']);
			$bPausedCrontrol = isset($aPaused[$aEvent['hook']]);

			$aEvents[$iIndex]['duplicate_key'] = $aDuplicateKeys[$aEvent['timestamp'].'|'.$sEventKey] ?? '';
			$aEvents[$iIndex]['state']         = $aState;
			$aEvents[$iIndex]['paused']        = $bPausedHere || $bPausedCrontrol;
			$aEvents[$iIndex]['pinned_time']   = (string) ($aState['pinned_time'] ?? '');
			$aEvents[$iIndex]['first_seen']    = $aSeen[$sEventKey]['first_seen'] ?? null;

			if(in_array($aEvent['hook'], $aExcluded, true))
			{
				// This plugin's own cronmon_prune, and anything a site added to the exclusion
				// filter, is never recorded - so "not yet observed" would be true forever and
				// read as a fault. Say what is actually happening instead.
				$aEvents[$iIndex]['verdict'] = array(
					'verdict' => 'excluded',
					'label'   => __('Excluded from recording by the cronmon_excluded_hooks filter, so no verdict is drawn', 'mcron-monitor'),
				);
			}
			elseif($bPausedHere || $bPausedCrontrol)
			{
				// A suppressed callback is not an absent one. Whichever pauser is responsible, the
				// hook accumulates "observed, no callbacks" runs and would otherwise earn the
				// "safe to delete" verdict that must never be wrong.
				$aEvents[$iIndex]['verdict'] = self::paused_verdict($bPausedHere, $bPausedCrontrol);
			}
			else
			{
				// array_key_exists, not ??: a stored NULL (never changed since tracking began) is
				// a real answer and must reach orphan_verdict() as null, not be coalesced away into
				// the "caller never asked" sentinel.
				$mChangedAt = (is_array($aState) && array_key_exists('callbacks_changed_at', $aState))
					? $aState['callbacks_changed_at']
					: false;

				$aEvents[$iIndex]['verdict'] = self::orphan_verdict(
					(int) ($aState['runs_total'] ?? 0),
					(int) ($aState['runs_with_cb'] ?? 0),
					$this->static_callbacks($aEvent['hook']),
					$mChangedAt
				);
			}
			$aEvents[$iIndex]['components'] = $this->components_for($aEvent['hook'], $aState);
		}

		return $aEvents;
	}

	/**
	 * The callbacks registered on a hook from *this* request, minus this plugin's own.
	 *
	 * Excluding our own matters more than it looks. The recorder brackets every cron hook it
	 * watches, so its callbacks are present on hooks that have no other listener at all - and
	 * counting them would hand every hook on the site an 'active' verdict, which is the one
	 * verdict that must never be wrong in our own favour.
	 *
	 * The exclusion is by name prefix rather than by reflection: everything this plugin registers
	 * carries the CRONMON_/cronmon_ prefix by house rule, so the name is sufficient and no file
	 * lookup is needed for a check that runs once per event on a list screen. CRONMON_Attribution
	 * does the naming: it is the plugin's one implementation of "turn a callable into a readable
	 * string", and a second copy here would be a second place to keep that correct.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sHook Hook name.
	 * @return array Callback names, empty when the hook is bare. Never null: reaching here means
	 *               $GLOBALS['wp_filter'] was evaluated, and "evaluated, found nothing" is real
	 *               evidence where "not evaluated" is not.
	 */
	protected function static_callbacks($sHook)
	{
		if(!isset($GLOBALS['wp_filter'][$sHook]) || !isset($GLOBALS['wp_filter'][$sHook]->callbacks))
		{
			return array();
		}

		$aNames = array();

		foreach((array) $GLOBALS['wp_filter'][$sHook]->callbacks as $aPriority)
		{
			foreach((array) $aPriority as $aRegistered)
			{
				$sName = self::callback_label($aRegistered['function'] ?? null);

				// 'cronmon_', not 'cronmon': every function and class this plugin registers carries
				// the underscore (cronmon_prune, CRONMON_Admin::...), and without it a third-party
				// callback such as cronmonitor_run would be hidden from the verdict too.
				if(0 === stripos($sName, 'cronmon_'))
				{
					continue;
				}

				$aNames[] = $sName;
			}
		}

		return $aNames;
	}

	/**
	 * WP Crontrol's paused hooks, when that plugin is installed and has paused anything.
	 *
	 * One reader for three callers - this class, CRONMON_Runs_Table and the Site Health orphan
	 * test - so the option name and the defensive array check live in one place. A paused hook
	 * has its callbacks removed at priority -99999, after our open bracket and taking our close
	 * bracket with them, so it accumulates "observed, no callbacks" runs and would earn the
	 * "safe to delete" verdict that must never be wrong.
	 *
	 * Read defensively: the option does not exist on most sites, and this plugin does not require
	 * the other one.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,mixed> Hook name => true.
	 */
	public static function paused_hooks()
	{
		$mPaused = get_option('wp_crontrol_paused');

		return is_array($mPaused) ? $mPaused : array();
	}

	/**
	 * A printable name for a callable, enough to tell ours from the site's.
	 *
	 * @since 1.5.1
	 *
	 * @param mixed $mCallback Whatever $wp_filter holds under 'function'.
	 * @return string Never empty.
	 */
	protected static function callback_label($mCallback)
	{
		return (string) CRONMON_Attribution::callback_name($mCallback);
	}

	/**
	 * The components owning a hook's callbacks.
	 *
	 * The stored set is preferred over a live resolve() because it was written by the recorder
	 * from inside a cron run, which is the only context where a cron-only callback is visible at
	 * all. Resolving live is the fallback for events that have never run.
	 *
	 * @since 1.5.1
	 *
	 * @param string     $sHook  Hook name.
	 * @param array|null $aState The cronmon_hooks row, or null.
	 * @return string[] Component names. Empty when the hook has never run and nothing is attached
	 *                  to it right now, which is the input the "orphaned" verdict is built on.
	 */
	protected function components_for($sHook, $aState)
	{
		$mStored = $aState['components'] ?? '';

		if(is_string($mStored) && '' !== $mStored)
		{
			$mDecoded = json_decode($mStored, true);

			if(is_array($mDecoded))
			{
				return $mDecoded;
			}
		}

		if(isset($this->aComponentCache[$sHook]))
		{
			return $this->aComponentCache[$sHook];
		}

		$aComponents = array();

		// null outside wp-admin, where CRONMON_Main does not load the resolver at all.
		if(is_object($this->oAttribution))
		{
			// resolve() returns array('callbacks' => …, 'components' => …, 'signature' => …), so
			// the components key has to be taken out of it. Casting the whole return value would
			// hand the Events screen a nested array where it expects a list of strings, and the
			// only symptom is an "Array to string conversion" notice behind esc_html().
			$aResolved = $this->oAttribution->resolve($sHook);

			$aComponents = isset($aResolved['components']) && is_array($aResolved['components']) ? $aResolved['components'] : array();
		}

		$this->aComponentCache[$sHook] = $aComponents;

		return $aComponents;
	}

	/**
	 * Deletes the 'remove' side of duplicate groups, or reports what it would delete.
	 *
	 * Dry run is the default, and the admin flow posts dry_run=1 first: no bulk destructive
	 * action without the site owner having seen the exact list.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aGroups  find_duplicates() output.
	 * @param mixed $bDryRun  True to plan only.
	 * @return array removed int, failed int, errors string[], remaining int (targets beyond this
	 *               batch), planned array of array(hook, timestamp, args_hash, schedule).
	 */
	public function remove_duplicates($aGroups, $bDryRun = true)
	{
		$aPlanned = array();
		$aTargets = array();

		foreach((array) $aGroups as $aGroup)
		{
			if(!is_array($aGroup))
			{
				continue;
			}

			foreach((array) ($aGroup['remove'] ?? array()) as $aEvent)
			{
				if(!is_array($aEvent))
				{
					continue;
				}

				$aTargets[] = $aEvent;

				$aPlanned[] = array(
					'hook'      => (string) $aEvent['hook'],
					'timestamp' => (int) $aEvent['timestamp'],
					'args_hash' => (string) $aEvent['args_hash'],
					'schedule'  => self::schedule_key($aEvent),
				);
			}
		}

		// One bounded batch per request, each event through wp_unschedule_event() so the
		// pre_unschedule_event filters still fire and every write re-reads the live option.
		$aResult = array(
			'removed'   => 0,
			'failed'    => 0,
			'errors'    => array(),
			'planned'   => array_slice($aPlanned, 0, self::BATCH_SIZE),
			'remaining' => max(0, count($aTargets) - self::BATCH_SIZE),
		);

		$aTargets = array_slice($aTargets, 0, self::BATCH_SIZE);

		if($bDryRun || !$aTargets)
		{
			return $aResult;
		}

		foreach($aTargets as $aEvent)
		{
			// The args ARRAY, never the hash: wp_unschedule_event() recomputes
			// md5(serialize($args)) itself, so a hash unsets a key that does not exist and the
			// function still returns true. This loop never holds a copy of the option across
			// iterations: wp_unschedule_event() calls _get_cron_array() and writes the whole option
			// back on each call, so a stale snapshot cannot undo the removals already made. The
			// read and the write inside one call are not atomic, though, and core offers no lock
			// for them; a cron request writing in that gap can still lose one of the two changes.
			$mRemoved = wp_unschedule_event((int) $aEvent['timestamp'], (string) $aEvent['hook'], $aEvent['args'], true);

			if(is_wp_error($mRemoved))
			{
				$aResult['failed']++;
				$aResult['errors'][] = $mRemoved->get_error_message();
				continue;
			}

			if(false === $mRemoved)
			{
				$aResult['failed']++;
				/* translators: %s: cron hook name. */
				$aResult['errors'][] = sprintf(__('Could not unschedule %s.', 'mcron-monitor'), $aEvent['hook']);
				continue;
			}

			$aResult['removed']++;
		}

		return $aResult;
	}

	/**
	 * The starvation report for the most recent recorded cron request.
	 *
	 * The sentence this is meant to produce, which the view should copy rather than invent:
	 *
	 *   acme_sync ran 74s, over WP_CRON_LOCK_TIMEOUT (60s). 8 events behind it were left for the
	 *   next cron process, which started 15s later; 1 has not run since.
	 *
	 * Not "9 events behind it did not run". Core unschedules one event at a time, so the events
	 * behind the culprit are still in the cron option and the process that takes over the lock
	 * normally runs them. Overstating it here would make the plugin's headline diagnostic the
	 * thing a knowledgeable reader disproves first.
	 *
	 * @since 1.0.0
	 *
	 * @return array starvation_report() output for the latest request_id.
	 */
	public function get_starvation_report()
	{
		// The real constant when the site defines one - sites raise it, and reporting an overrun
		// against 60 on a site that allows 300 would be a false accusation.
		$iLockTimeout = defined('WP_CRON_LOCK_TIMEOUT') ? WP_CRON_LOCK_TIMEOUT : 60;

		// The most recent request that starved something, NOT simply the most recent request.
		// Cron requests are healthy the overwhelming majority of the time, so pinning this to
		// the latest request would leave the Health screen showing an empty starvation section
		// on a site that starves events every hour - the exact site that needs to see it.
		$sRequestId = (string) $this->oStore->get_latest_starved_request_id();

		if('' === $sRequestId)
		{
			$sRequestId = (string) $this->oStore->get_latest_request_id();
		}

		if('' === $sRequestId)
		{
			return self::starvation_report(array(), $iLockTimeout);
		}

		$aRuns       = $this->oStore->get_runs_by_request($sRequestId);
		// Only a lock key is a timestamp. A WP-CLI or other non-cron request id is not, and casting
		// an old bare-md5 one such as "7e91..." would read as 7e91 seconds.
		$fRequestId  = is_numeric($sRequestId) ? (float) $sRequestId : 0.0;
		$fEarliestId = null;
		$fFloor      = null;

		foreach($aRuns as $aRun)
		{
			if(CRONMON_Store::STATUS_STARVED !== (int) ($aRun['status'] ?? -1))
			{
				continue;
			}

			$fStarted = (float) ($aRun['started_at'] ?? 0);

			if(null === $fFloor || $fStarted < $fFloor)
			{
				$fFloor = $fStarted;
			}
		}

		// One grouped query for the whole request rather than one per starved row. Every starved
		// row of a request is written in the same shutdown, so the earliest of them is within
		// microseconds of all the others and serves as the floor for all of them - which is why
		// the results are not re-checked against each row's own start time below.
		$aLater = null === $fFloor ? array() : $this->oStore->get_next_runs_after($fFloor, $sRequestId);

		foreach($aRuns as $iIndex => $aRun)
		{
			if(CRONMON_Store::STATUS_STARVED !== (int) ($aRun['status'] ?? -1))
			{
				continue;
			}

			$aNext = $aLater[((string) ($aRun['hook'] ?? '')).'|'.((string) ($aRun['args_hash'] ?? ''))] ?? null;

			$aRuns[$iIndex]['ran_later_at'] = null === $aNext ? null : $aNext['started_at'];

			if(null === $aNext)
			{
				continue;
			}

			// The takeover process's OWN lock key, not the time it happened to reach this event.
			$fLaterId = is_numeric($aNext['request_id']) ? (float) $aNext['request_id'] : 0.0;

			if($fLaterId > 0 && (null === $fEarliestId || $fLaterId < $fEarliestId))
			{
				$fEarliestId = $fLaterId;
			}
		}

		// Both request ids are cron lock keys, which core writes as sprintf('%.22F', microtime(true)) -
		// timestamps. Subtracting them is exactly how long the next cron process took to take over
		// the lock, with none of the second process's own work included in the figure. That is the
		// difference between a number the user can act on and a number that merely sounds precise.
		if($aRuns && $fRequestId > 0 && null !== $fEarliestId && $fEarliestId > $fRequestId)
		{
			$aRuns[0]['handover_delay'] = $fEarliestId - $fRequestId;
		}

		return self::starvation_report($aRuns, $iLockTimeout);
	}

	/**
	 * Gathers every reading the Cron Health screen and `wp cronmon health` rank, and ranks them.
	 *
	 * One assembly for two consumers. The screen and the CLI used to each build the facts array
	 * themselves, sixty identical lines apart, and the CLI's own docblock says why that matters:
	 * a CLI that disagreed with the screen about what is broken would be worse than no CLI. The
	 * raw parts travel back alongside the ranked report because the screen prints them in its
	 * "All the readings" section and the CLI prints the spawn note.
	 *
	 * This is the one method that makes the plugin's loopback probe happen - through
	 * spawn_status(), which refuses to probe on a cron or WP-CLI request and caches for an hour.
	 * Only call it from a screen or a command a user asked for.
	 *
	 * An instance method, not a static: it reads the store, the option and the environment.
	 *
	 * @since 1.1.0
	 *
	 * @return array report (health_findings() output), health (get_option_health()), starvation
	 *               (get_starvation_report()), spawn (spawn_status()), settings
	 *               (CRONMON_Settings::all()), removed (CRONMON_Changelog::removed()), runs int,
	 *               lock_timeout int, disable_cron bool, alternate bool, tables_exist bool,
	 *               commands string[].
	 */
	public function health_report()
	{
		$aHealth      = $this->get_option_health();
		$aSettings    = CRONMON_Settings::all();
		$bTablesExist = $this->oStore->tables_exist();
		$iRuns        = $bTablesExist ? $this->oStore->count_runs() : 0;
		$iLockTimeout = defined('WP_CRON_LOCK_TIMEOUT') ? (int) WP_CRON_LOCK_TIMEOUT : 60;

		// get_starvation_report() reads cronmon_runs; with the tables missing it gets the same
		// empty report a site with no recorded request gets, and the missing-tables finding speaks.
		$aStarvation = $bTablesExist ? $this->get_starvation_report() : self::starvation_report(array(), $iLockTimeout);
		$bDisableCron = defined('DISABLE_WP_CRON') && DISABLE_WP_CRON;
		$bAlternate   = defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON;
		$aCommands    = CRONMON_Functions::scheduler_commands();

		$oChangelog = new CRONMON_Changelog();
		$aRemoved   = $oChangelog->removed();

		// Standing rule 1: the only outbound request this plugin makes besides the alert webhook.
		// Cached for an hour inside spawn_status(), and no request at all on the sites that do not
		// spawn cron over HTTP, or when no user is behind this one.
		$aSpawn = $this->spawn_status();

		// Only meaningful once there is run history to ask about: with no tables, last_run_at() has
		// nothing to read and a "nothing has run" verdict would accuse a fresh install of the very
		// thing the missing-tables finding already explains, so is_stalled() is never reached.
		$iNow       = time();
		$bRecording = CRONMON_Boot::recording();
		$iLastRun   = $bTablesExist ? $this->oStore->last_run_at() : 0;
		$aCronArray = _get_cron_array();
		$aDueTimes  = is_array($aCronArray) ? array_keys($aCronArray) : array();
		$iOldestDue = empty($aDueTimes) ? $iNow : (int) min($aDueTimes);

		// One extra read of the cron option and one hook-states query, for the orphan count the
		// ranking needs. Nothing else here knows how many events have no callback.
		$iOrphans = 0;

		foreach($this->get_events() as $aEvent)
		{
			if('orphaned' === (string) ($aEvent['verdict']['verdict'] ?? ''))
			{
				$iOrphans++;
			}
		}

		// Seven days, the same window the blame card reads: a p95 sourced from a single day would
		// swing with whichever jobs happened to run yesterday.
		$fDurationP95 = $bTablesExist ? $this->oStore->duration_p95($iNow - (7 * DAY_IN_SECONDS)) : 0.0;

		// Two bounded reads behind the trend findings, one per window, so a busy last day cannot
		// crowd the older window out. Drift only ever looks at the recent one.
		$aTrendRuns = $bTablesExist ? $this->oStore->trend_runs($iNow, self::TREND_RECENT_SECONDS, self::TREND_OLDER_SECONDS, self::TREND_MAX_ROWS) : array('recent' => array(), 'older' => array());

		$aReport = self::health_findings(array(
			'bytes'         => (int) $aHealth['bytes'],
			'severity'      => (string) $aHealth['severity'],
			'events'        => (int) $aHealth['events'],
			'orphans'       => $iOrphans,
			'disable_cron'  => $bDisableCron,
			'alternate'     => $bAlternate,
			'lock_timeout'  => $iLockTimeout,
			'starvation'    => $aStarvation,
			'runs'          => $iRuns,
			'max_rows'      => (int) $aSettings['max_rows'],
			'success_hours' => (int) $aSettings['success_hours'],
			'failure_days'  => (int) $aSettings['failure_days'],
			'removed'       => count($aRemoved),
			'tables_exist'  => $bTablesExist,
			'commands'      => $aCommands,
			// The Health screen's and REST's $bShowPaths gate; WP-CLI prints the lines to its operator.
			'show_commands' => !is_multisite() || is_super_admin() || (defined('WP_CLI') && WP_CLI),
			// Never asked while recording is off. is_stalled() reads "when did anything last run",
			// and with the recorder unhooked that timestamp stops moving whether cron is healthy or
			// dead - so an hour after switching recording off, every site would be told cron had
			// stopped. The finding below says recording is off instead, which is the fact this
			// screen actually knows.
			'stalled'       => $bTablesExist && $bRecording && self::is_stalled($iLastRun, $iOldestDue, $iNow, $bDisableCron),
			'recording'     => $bRecording,
			'spawn_reason'  => (string) ($aSpawn['reason'] ?? ''),
			'duration_p95'  => $fDurationP95,
			'regressions'   => self::duration_regressions(array_merge($aTrendRuns['recent'], $aTrendRuns['older']), $iNow),
			'drift'         => self::schedule_drift($aTrendRuns['recent'], $iNow, $bDisableCron),
		));

		return array(
			'report'       => $aReport,
			'health'       => $aHealth,
			'starvation'   => $aStarvation,
			'spawn'        => $aSpawn,
			'settings'     => $aSettings,
			'removed'      => $aRemoved,
			'runs'         => $iRuns,
			'lock_timeout' => $iLockTimeout,
			'disable_cron' => $bDisableCron,
			'alternate'    => $bAlternate,
			'tables_exist' => $bTablesExist,
			'commands'     => $aCommands,
		);
	}

	/**
	 * Rejects a recurring event whose hook, args and schedule already exist, for the events whose
	 * owner explicitly asked for that.
	 *
	 * The wp_schedule_event() function has no duplicate check of any kind - wp_schedule_single_event() has a
	 * plus/minus ten minute one, this one has none - which is Trac #49693: accepted, parked and
	 * unowned, so core will not be fixing it. The guard is per (hook, args) and never global,
	 * because a hook legitimately scheduled at 6am, 12pm and 6pm is three events with an identical
	 * hook and identical args, and a blanket guard would silently drop two of them.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mPre     Short-circuit value; null means core proceeds.
	 * @param mixed $oEvent   The event object about to be scheduled.
	 * @param mixed $bWpError Whether the caller asked for a WP_Error back.
	 * @return mixed $mPre untouched, or false/WP_Error to reject.
	 */
	public function guard_schedule($mPre, $oEvent, $bWpError)
	{
		// Another plugin is already short-circuiting this. Do not fight it.
		if(null !== $mPre || !is_object($oEvent))
		{
			return $mPre;
		}

		// Single events already have core's plus/minus ten minute duplicate check. N-34: a schedule that
		// is not a name (array or object, from another plugin) cannot be cast; core rejects it later.
		if(!CRONMON_Schedule::is_schedule_name($oEvent->schedule ?? false))
		{
			return $mPre;
		}

		// Never inside a cron run, and never under WP-CLI. wp-cron.php schedules the NEXT
		// occurrence of a recurring event (line 129) before it unschedules the one it is about to
		// run (line 156), so at that moment an identical event genuinely does exist - and a guard
		// firing there would stop every guarded recurring event from ever being scheduled again.
		// ponytail: the cost is that a duplicate scheduled from inside a cron run is not caught.
		// Revisit by comparing the incoming timestamp against the existing one plus its interval
		// if that case is ever seen in the wild.
		if(wp_doing_cron() || (defined('WP_CLI') && WP_CLI))
		{
			return $mPre;
		}

		// I-06: before the schema is installed there is no table to read a guard from, and the
		// query would fail and write an error_log line per scheduled event. The version option is
		// autoloaded, so this costs nothing; cronmon_prune() gates on it the same way.
		if((int) get_option('cronmon_db_version', 0) !== CRONMON_Store::DB_VERSION)
		{
			return $mPre;
		}

		$aArgs = is_array($oEvent->args ?? null) ? $oEvent->args : array();
		$sHook = (string) $oEvent->hook;
		$sHash = md5(serialize($aArgs));

		$aState = $this->oStore->get_hook_state($sHook, $sHash);

		if(empty($aState['dedupe_guard']))
		{
			return $mPre;
		}

		if(!self::exact_match_exists(_get_cron_array(), $sHook, $sHash, (string) $oEvent->schedule))
		{
			return $mPre;
		}

		$this->log_blocked($sHook, $sHash, (string) $oEvent->schedule);

		if(!$bWpError)
		{
			return false;
		}

		// CRONMON_Boot::register() attaches pre_schedule_event on plugin-file load, and that filter
		// fires whenever another plugin schedules something on 'plugins_loaded' - before 'init' and
		// before 'after_setup_theme'. Calling __() at that point makes core's own
		// _load_textdomain_just_in_time() raise a "too early" _doing_it_wrong(), which is worse than
		// usual here: it is a PHP notice fired inside the very request this plugin may be recording,
		// so it can land as a warning against the run it is watching. Fall back to English until the
		// textdomain is safe to load; the normal (post-init) case is unaffected.
		$sMessage = did_action('after_setup_theme')
			? __('An identical recurring event is already scheduled, and Cron Monitor duplicate protection is enabled for it.', 'mcron-monitor')
			: 'An identical recurring event is already scheduled, and Cron Monitor duplicate protection is enabled for it.';

		return new WP_Error('cronmon_duplicate_event', $sMessage);
	}

	/**
	 * Whether the cron array already holds this exact hook, args and schedule.
	 *
	 * Pure, and takes the cron array rather than reading it, so the guard's decision can be
	 * asserted without a database or a WordPress bootstrap.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $aCron     A _get_cron_array()-shaped array.
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)) - core's own key for the event.
	 * @param string $sSchedule Recurrence name.
	 * @return bool True when all three match an existing entry at any timestamp. False for a
	 *              non-array $aCron, so a corrupt option never causes a legitimate schedule to be
	 *              rejected.
	 */
	public static function exact_match_exists($aCron, $sHook, $sArgsHash, $sSchedule)
	{
		if(!is_array($aCron))
		{
			return false;
		}

		foreach($aCron as $aHooks)
		{
			if(!is_array($aHooks) || !isset($aHooks[$sHook][$sArgsHash]) || !is_array($aHooks[$sHook][$sArgsHash]))
			{
				continue;
			}

			// N-33: the cron option is written by any plugin, so a stored schedule can be an array or
			// an object. is_schedule_name() refuses it before the cast, so such an entry never matches.
			$mStored = $aHooks[$sHook][$sArgsHash]['schedule'] ?? false;

			if(CRONMON_Schedule::is_schedule_name($mStored) && (string) $mStored === (string) $sSchedule)
			{
				return true;
			}
		}

		return false;
	}

	/**
	 * Records one rejection for the Events screen to show.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)).
	 * @param string $sSchedule Recurrence name.
	 * @return void
	 */
	protected function log_blocked($sHook, $sArgsHash, $sSchedule)
	{
		// ponytail: read-modify-write, not atomic. This runs from pre_schedule_event on ordinary
		// front-end requests, so two rejections landing at the same instant can both read the same
		// $aBlocked, both append, and the later update_option() silently wins - dropping the
		// earlier row. Accepted: it is a capped diagnostic list on a hot non-admin path, and a lock
		// or a dedicated table would tax every front-end request to save an occasional log row.
		// Upgrade path if lost rows are ever reported: move this to its own table with an
		// auto-increment key, which turns the append into a plain INSERT.
		$mBlocked = get_option(self::BLOCKED_OPTION, array());
		$aBlocked = is_array($mBlocked) ? $mBlocked : array();

		$aBlocked[] = array(
			'hook'      => $sHook,
			'args_hash' => $sArgsHash,
			'schedule'  => $sSchedule,
			'time'      => time(),
		);

		// Newest kept, oldest dropped: a runaway scheduler would otherwise fill the option with
		// thousands of copies of the same rejection, which is the shape of problem this plugin
		// exists to report rather than to reproduce.
		update_option(self::BLOCKED_OPTION, array_slice($aBlocked, -self::BLOCKED_MAX), false);
	}

	/**
	 * Places the scheduled events on a time axis, grouped into one lane per owning component.
	 *
	 * A table can say "34 events" and can say "next run 00:00" on fourteen separate rows without
	 * anybody noticing they are the same 00:00. That pile-up is the thing worth seeing, and it is
	 * only visible once the events are laid out against time - so this returns positions, and the
	 * Events screen draws them.
	 *
	 * Pure, and takes $iNow rather than calling time(): a function whose output depends on the
	 * clock cannot be asserted against.
	 *
	 * @since 1.0.0
	 *
	 * @param array[] $aEvents   Decorated events, as get_events() returns them.
	 * @param int     $iNow      The moment the axis starts at, unix time.
	 * @param int     $iWindow   How many seconds the axis spans.
	 * @param int     $iMaxLanes Lanes to draw before the remainder is merged into one.
	 * @return array window, now, lanes, shown, total, pileups. Lanes carry label, count and events;
	 *               each event carries hook, timestamp, offset (0-100), verdict and overdue.
	 */
	public static function timeline($aEvents, $iNow, $iWindow = DAY_IN_SECONDS, $iMaxLanes = 8)
	{
		$iNow     = (int) $iNow;
		$iWindow  = max(1, (int) $iWindow);
		$aLanes   = array();
		$aAtTime  = array();
		$iShown   = 0;
		$iTotal   = 0;

		foreach((array) $aEvents as $aEvent)
		{
			$iTotal++;
			$iTimestamp = (int) ($aEvent['timestamp'] ?? 0);

			// Past the right-hand edge. Counted in the total, because "34 events, 21 of them in the
			// next day" is a different site from "34 events, all of them in the next day".
			if($iTimestamp > $iNow + $iWindow)
			{
				continue;
			}

			$sVerdict    = (string) ($aEvent['verdict']['verdict'] ?? 'unknown');
			$aComponents = is_array($aEvent['components'] ?? null) ? $aEvent['components'] : array();

			// An orphan's lane is its verdict, not its owner: an event with no callback has no
			// owner to file it under, and grouping the orphans together is what makes four of them
			// scattered across nine components readable as four.
			$sLane = ('orphaned' === $sVerdict)
				? __('Orphaned', 'mcron-monitor')
				: (string) (reset($aComponents) ? reset($aComponents) : __('Not observed yet', 'mcron-monitor'));

			if(!isset($aLanes[$sLane]))
			{
				$aLanes[$sLane] = array('label' => $sLane, 'count' => 0, 'events' => array());
			}

			// An overdue event is pinned to the left edge rather than given a negative offset: it
			// is late, and how late stops mattering once it is late at all.
			$bOverdue = $iTimestamp <= $iNow;

			$aLanes[$sLane]['count']++;
			$aLanes[$sLane]['events'][] = array(
				'hook'      => (string) ($aEvent['hook'] ?? ''),
				'timestamp' => $iTimestamp,
				'offset'    => $bOverdue ? 0.0 : round((($iTimestamp - $iNow) / $iWindow) * 100, 2),
				'verdict'   => $sVerdict,
				'overdue'   => $bOverdue,
			);

			$iShown++;

			if(!$bOverdue)
			{
				$aAtTime[$iTimestamp] = isset($aAtTime[$iTimestamp]) ? $aAtTime[$iTimestamp] + 1 : 1;
			}
		}

		// Busiest lane first, so the one worth reading is not the ninth row down. Equal counts go
		// by label, so the order does not rest on sort stability PHP 7.4 lacks.
		uasort($aLanes, function($aLeft, $aRight)
		{
			return ($aRight['count'] <=> $aLeft['count']) ?: strcasecmp($aLeft['label'], $aRight['label']);
		});

		$aLanes = self::merge_tail_lanes($aLanes, (int) $iMaxLanes);

		$aPileups = array();

		foreach($aAtTime as $iTimestamp => $iCount)
		{
			if($iCount >= self::PILEUP_MIN)
			{
				$aPileups[] = array('timestamp' => (int) $iTimestamp, 'count' => (int) $iCount);
			}
		}

		usort($aPileups, function($aLeft, $aRight)
		{
			return ($aRight['count'] <=> $aLeft['count']) ?: ($aLeft['timestamp'] <=> $aRight['timestamp']);
		});

		return array(
			'window'  => $iWindow,
			'now'     => $iNow,
			'lanes'   => array_values($aLanes),
			'shown'   => $iShown,
			'total'   => $iTotal,
			'pileups' => $aPileups,
		);
	}

	/**
	 * Folds everything past the lane cap into one lane, so a site with thirty plugins still fits.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aLanes    Lanes, already ordered busiest first.
	 * @param int   $iMaxLanes How many to keep before merging.
	 * @return array The kept lanes, plus one merged lane when there was anything to merge.
	 */
	protected static function merge_tail_lanes($aLanes, $iMaxLanes)
	{
		if($iMaxLanes < 1 || count($aLanes) <= $iMaxLanes)
		{
			return $aLanes;
		}

		$aKept  = array_slice($aLanes, 0, $iMaxLanes, true);
		$aTail  = array_slice($aLanes, $iMaxLanes, null, true);
		$aOther = array('label' => '', 'count' => 0, 'events' => array());

		foreach($aTail as $aLane)
		{
			$aOther['count'] += (int) $aLane['count'];
			$aOther['events'] = array_merge($aOther['events'], $aLane['events']);
		}

		/* translators: %s: number of owning components folded into one lane. */
		$aOther['label'] = sprintf(_n('%s other component', '%s other components', count($aTail), 'mcron-monitor'), number_format_i18n(count($aTail)));

		$aKept['cronmon-other'] = $aOther;

		return $aKept;
	}

	/**
	 * Whether cron has stopped running altogether - the one thing WP Crontrol cannot answer because
	 * it keeps no run history.
	 *
	 * A one-hour grace applies to both readings: WP-Cron fires on a page view rather than on a
	 * clock, so a low-traffic site running minutes late is normal operation, and reporting it as a
	 * fault would train the user to ignore the screen.
	 *
	 * Pure: every timestamp is passed in, so this can be asserted against without a database or a
	 * cron option.
	 *
	 * @since 1.1.0
	 *
	 * @param int  $iLastRun     Unix timestamp of the newest recorded run, 0 when nothing has ever run.
	 * @param int  $iOldestDue   Unix timestamp the earliest scheduled event is due. May be in the
	 *                           future, when nothing is due yet.
	 * @param int  $iNow         Unix timestamp of now.
	 * @param bool $bCronDisabled Whether DISABLE_WP_CRON is set - a documented configuration, not a
	 *                            fault, because this request can never see whatever runs cron instead.
	 * @return bool True when cron looks stopped rather than merely quiet.
	 */
	public static function is_stalled($iLastRun, $iOldestDue, $iNow, $bCronDisabled)
	{
		if($bCronDisabled)
		{
			return false;
		}

		$iGrace = HOUR_IN_SECONDS;

		if(($iNow - $iOldestDue) <= $iGrace)
		{
			return false;
		}

		return ($iNow - $iLastRun) > $iGrace;
	}

	/**
	 * Recommends a WP_CRON_LOCK_TIMEOUT, or says the configured value is already fine.
	 *
	 * A p95 comfortably under the configured lock is not evidence the lock is wrong, so this stays
	 * silent unless the p95 is genuinely past it. The recommendation rounds up to the next
	 * 30-second step rather than handing back the raw p95: a value that changes on every
	 * recalculation is not something a site owner can act on, and a round number reads as a
	 * decision rather than a measurement.
	 *
	 * Pure: no WordPress, no database. The p95 and the currently configured value both arrive as
	 * arguments.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $fP95        95th percentile run duration in seconds, or 0.0 when there is no
	 *                           closed-run data to measure it from.
	 * @param mixed $iConfigured The site's current WP_CRON_LOCK_TIMEOUT, in seconds.
	 * @return int|null The recommended timeout in seconds, capped at 600. null when there is no
	 *                  data or the configured value already covers the p95.
	 */
	public static function recommend_lock_timeout($fP95, $iConfigured)
	{
		$fP95        = (float) $fP95;
		$iConfigured = (int) $iConfigured;

		if($fP95 <= 0.0)
		{
			return null;
		}

		$iTimeout = min(600, (int) (ceil($fP95 / 30) * 30));

		// Compared against the value actually returned, not the raw p95: above the 600 cap those
		// two come apart, and comparing against the raw p95 could print a "raise" that is really a
		// no-op or even a reduction against an already-generous configured value.
		return $iTimeout > $iConfigured ? $iTimeout : null;
	}

	/**
	 * The median of a list of numbers.
	 *
	 * Pure: no WordPress, no database.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $aValues Numbers, in any order.
	 * @return float|null The middle value, the mean of the two middle values for an even count, or
	 *                    null for an empty list.
	 */
	public static function median($aValues)
	{
		$aValues = array_map('floatval', array_values((array) $aValues));
		$iCount  = count($aValues);

		if(0 === $iCount)
		{
			return null;
		}

		sort($aValues);

		$iMiddle = intdiv($iCount, 2);

		return 1 === $iCount % 2 ? $aValues[$iMiddle] : ($aValues[$iMiddle - 1] + $aValues[$iMiddle]) / 2;
	}

	/**
	 * The hooks whose recent median run duration is REGRESSION_FACTOR times their older median.
	 *
	 * Recent is the last TREND_RECENT_SECONDS before $fNow; older is the TREND_OLDER_SECONDS before
	 * that. Only STATUS_OK and STATUS_WARNING runs with a duration count - the runs whose callbacks
	 * ran. A paused, starved, killed or interrupted run has no duration that says how long the job
	 * takes, and neither has a NO_CALLBACK run: its microseconds would drag a window's median to
	 * nothing and turn an unchanged job into a thousandfold regression. A hook needs
	 * REGRESSION_MIN_RUNS such runs in each window, so one slow run is never a trend. The ratio is
	 * rounded to six places before the comparison, so a float column's 0.6 against 0.2 reads 3x. The
	 * recent median must also be at least REGRESSION_MIN_SECONDS, so a job that went from 0.8 ms to
	 * 3 ms is not called a regression.
	 *
	 * Pure: no WordPress, no database.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $aRuns Rows of hook, status, started_at, duration, as CRONMON_Store::trend_runs()
	 *                     returns them, both windows together.
	 * @param mixed $fNow  Unix time the windows end at.
	 * @return array[] hook, recent (median seconds), older (median seconds), recent_runs, older_runs,
	 *                 factor. Largest factor first.
	 */
	public static function duration_regressions($aRuns, $fNow)
	{
		$fRecentFrom = (float) $fNow - self::TREND_RECENT_SECONDS;
		$fOlderFrom  = $fRecentFrom - self::TREND_OLDER_SECONDS;
		$aSuccess    = array(CRONMON_Store::STATUS_OK, CRONMON_Store::STATUS_WARNING);
		$aByHook     = array();

		foreach((array) $aRuns as $aRun)
		{
			if(!is_array($aRun) || null === ($aRun['duration'] ?? null) || !in_array((int) ($aRun['status'] ?? -1), $aSuccess, true))
			{
				continue;
			}

			$fStarted = (float) ($aRun['started_at'] ?? 0);

			if($fStarted < $fOlderFrom)
			{
				continue;
			}

			$aByHook[(string) ($aRun['hook'] ?? '')][$fStarted >= $fRecentFrom ? 'recent' : 'older'][] = (float) $aRun['duration'];
		}

		$aFlagged = array();

		foreach($aByHook as $sHook => $aWindows)
		{
			$aRecent = $aWindows['recent'] ?? array();
			$aOlder  = $aWindows['older'] ?? array();

			if(count($aRecent) < self::REGRESSION_MIN_RUNS || count($aOlder) < self::REGRESSION_MIN_RUNS)
			{
				continue;
			}

			$fRecent = self::median($aRecent);
			$fOlder  = self::median($aOlder);

			// An older median of zero has no ratio; "infinitely slower" than nothing is not a regression.
			if($fOlder <= 0.0)
			{
				continue;
			}

			$fFactor = round($fRecent / $fOlder, 6);

			if($fFactor >= self::REGRESSION_FACTOR && $fRecent >= self::REGRESSION_MIN_SECONDS)
			{
				$aFlagged[] = array(
					'hook'        => (string) $sHook,
					'recent'      => $fRecent,
					'older'       => $fOlder,
					'recent_runs' => count($aRecent),
					'older_runs'  => count($aOlder),
					'factor'      => $fFactor,
				);
			}
		}

		usort($aFlagged, function($aLeft, $aRight)
		{
			return ($aRight['factor'] <=> $aLeft['factor']) ?: strcmp($aLeft['hook'], $aRight['hook']);
		});

		return $aFlagged;
	}

	/**
	 * How late each hook starts against its due time over the last TREND_RECENT_SECONDS, counting
	 * OK and WARNING runs only (from trend_runs()).
	 *
	 * health_report(), the only caller, passes trend_runs()' recent window, which holds no other
	 * status, so a hook whose every run fails is never reported late. The lag is started_at -
	 * scheduled_at. A run without a scheduled_at (stored as 0) is ignored, and so is one scheduled
	 * at 1: WP Crontrol's Run now marker, not a due time (core refuses a timestamp below 1), which
	 * would otherwise count as decades late. A STARVED row, should a caller pass one, is ignored
	 * too: it never started, so its started_at is not a start. A negative lag
	 * (a run-now or `wp cron event run` before the due time) is clamped to 0, not ignored: the run
	 * was not late, and a negative value would only pull the median down. A hook is late
	 * when its median lag is above DRIFT_WARN_SECONDS - the sign of traffic-spawned WP-Cron firing
	 * long after events fall due - or, with a system cron, above DRIFT_WARN_SECONDS_SYSTEM_CRON,
	 * because a runner on a fixed interval is late by up to that interval on every event.
	 *
	 * Pure: no WordPress, no database.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $aRuns       Rows of hook, status, started_at, scheduled_at, as the recent window
	 *                           of CRONMON_Store::trend_runs() returns them.
	 * @param mixed $fNow        Unix time the window ends at.
	 * @param bool  $bSystemCron Whether DISABLE_WP_CRON is set, which picks the threshold.
	 * @return array[] hook, runs, median (seconds), worst (seconds), late (bool). Largest median first.
	 */
	public static function schedule_drift($aRuns, $fNow, $bSystemCron = false)
	{
		$fFrom   = (float) $fNow - self::TREND_RECENT_SECONDS;
		$iWarn   = $bSystemCron ? self::DRIFT_WARN_SECONDS_SYSTEM_CRON : self::DRIFT_WARN_SECONDS;
		$aByHook = array();

		foreach((array) $aRuns as $aRun)
		{
			if(!is_array($aRun) || (int) ($aRun['scheduled_at'] ?? 0) <= 1 || CRONMON_Store::STATUS_STARVED === (int) ($aRun['status'] ?? -1))
			{
				continue;
			}

			$fStarted = (float) ($aRun['started_at'] ?? 0);

			if($fStarted >= $fFrom)
			{
				$aByHook[(string) ($aRun['hook'] ?? '')][] = max(0.0, $fStarted - (int) $aRun['scheduled_at']);
			}
		}

		$aDrift = array();

		foreach($aByHook as $sHook => $aLags)
		{
			$fMedian = self::median($aLags);

			$aDrift[] = array(
				'hook'   => (string) $sHook,
				'runs'   => count($aLags),
				'median' => $fMedian,
				'worst'  => max($aLags),
				'late'   => $fMedian > $iWarn,
			);
		}

		usort($aDrift, function($aLeft, $aRight)
		{
			return ($aRight['median'] <=> $aLeft['median']) ?: strcmp($aLeft['hook'], $aRight['hook']);
		});

		return $aDrift;
	}

	/**
	 * Joins per-hook sentences for a trend finding, naming at most TREND_HOOKS_SHOWN hooks.
	 *
	 * @since 2.0.0
	 *
	 * @param string[] $aLines One sentence per hook, worst first.
	 * @return string The first TREND_HOOKS_SHOWN sentences, then a count of the rest.
	 */
	protected static function trend_lines($aLines)
	{
		$iMore = count($aLines) - self::TREND_HOOKS_SHOWN;
		$sText = implode(' ', array_slice($aLines, 0, self::TREND_HOOKS_SHOWN));

		if($iMore > 0)
		{
			$sText .= ' '.sprintf(
				/* translators: %s: number of further hooks not listed. */
				_n('%s more hook is not listed.', '%s more hooks are not listed.', $iMore, 'mcron-monitor'),
				number_format_i18n($iMore)
			);
		}

		return $sText;
	}

	/**
	 * Groups per-hook totals by owning plugin, for "who is using the cron budget" on the Health
	 * screen. Ranked by time, not by run count: a hook that runs rarely but runs long can cost more
	 * than one that runs often and fast, and the budget question is about time.
	 *
	 * Pure: takes the hook totals and the hook-to-owner map as plain arrays, so this can be
	 * asserted against without a database. The caller is responsible for building $aComponents -
	 * in this codebase that means flattening each hook's resolved component list (a string[], since
	 * one hook can carry callbacks from several plugins) down to its first entry, the same
	 * approximation timeline() already makes for the same reason: a single duration measurement
	 * cannot be honestly split between several owners, so the whole of it is charged to the first.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aTotals     One row per hook+args_hash: hook, args_hash, runs, duration, fatals.
	 *                           As CRONMON_Store::hook_totals() returns them.
	 * @param array $aComponents "hook|args_hash" => owner name string. Hooks absent from this map
	 *                           are grouped under "Unattributed" rather than dropped.
	 * @return array[] Rows sorted heaviest first: owner, runs, duration, fatals, percent (of the
	 *                 total duration across every row passed in). Empty when $aTotals is empty or
	 *                 the total duration is zero, rather than dividing by zero.
	 */
	public static function blame_rollup($aTotals, $aComponents)
	{
		$aTotals     = (array) $aTotals;
		$aComponents = (array) $aComponents;
		$fGrandTotal = 0.0;

		foreach($aTotals as $aRow)
		{
			$fGrandTotal += (float) ($aRow['duration'] ?? 0.0);
		}

		if($fGrandTotal <= 0.0)
		{
			return array();
		}

		$aByOwner = array();

		foreach($aTotals as $aRow)
		{
			$sKey   = ($aRow['hook'] ?? '').'|'.($aRow['args_hash'] ?? '');
			$sOwner = isset($aComponents[$sKey]) && '' !== $aComponents[$sKey]
				? (string) $aComponents[$sKey]
				: __('Unattributed', 'mcron-monitor');

			if(!isset($aByOwner[$sOwner]))
			{
				$aByOwner[$sOwner] = array(
					'owner'    => $sOwner,
					'runs'     => 0,
					'duration' => 0.0,
					'fatals'   => 0,
				);
			}

			$aByOwner[$sOwner]['runs']     += (int) ($aRow['runs'] ?? 0);
			$aByOwner[$sOwner]['duration'] += (float) ($aRow['duration'] ?? 0.0);
			$aByOwner[$sOwner]['fatals']   += (int) ($aRow['fatals'] ?? 0);
		}

		foreach($aByOwner as $sOwner => $aRow)
		{
			$aByOwner[$sOwner]['percent'] = ($aRow['duration'] / $fGrandTotal) * 100;
		}

		$aBlame = array_values($aByOwner);

		usort($aBlame, function($aLeft, $aRight)
		{
			return ($aRight['duration'] <=> $aLeft['duration']) ?: strcasecmp($aLeft['owner'], $aRight['owner']);
		});

		return $aBlame;
	}

	/**
	 * Turns the Health screen's readings into a ranked list of what to do about them.
	 *
	 * Every finding carries the evidence it rests on, in the same sentence as the claim. The
	 * ranking is the whole point of the screen: a site with a starved event and a 41 KB cron
	 * option has one problem worth acting on today and one worth acting on eventually, and a
	 * screen that prints both as headings leaves the reader to work out which is which.
	 *
	 * Pure: every number is passed in, so this can be asserted against without a database.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aFacts bytes, severity, events, orphans, disable_cron, alternate, lock_timeout,
	 *                      starvation, runs, max_rows, success_hours, failure_days, removed,
	 *                      tables_exist, recording, commands, show_commands (default true),
	 *                      stalled, spawn_reason, duration_p95, regressions (duration_regressions()
	 *                      output), drift (schedule_drift() output for the same disable_cron).
	 * @return array severity, headline, failing, total, cards, findings.
	 */
	public static function health_findings($aFacts)
	{
		$aCards    = self::health_cards($aFacts);
		$aFindings = array();
		$aStarve   = is_array($aFacts['starvation'] ?? null) ? $aFacts['starvation'] : array();
		$iBehind   = (int) ($aStarve['deferred'] ?? 0) + (int) ($aStarve['unrun'] ?? 0);
		$iOverflow = (int) ($aStarve['overflow'] ?? 0);
		$iOrphans  = (int) ($aFacts['orphans'] ?? 0);
		$iRemoved  = (int) ($aFacts['removed'] ?? 0);

		if(empty($aFacts['tables_exist']))
		{
			$aFindings[] = array(
				'status'   => 'bad',
				'title'    => __('Cron Monitor cannot find its own tables.', 'mcron-monitor'),
				'why'      => __('Nothing is being recorded, so every reading on this screen that comes from the run history is missing rather than reassuring. Deactivate and reactivate the plugin; if the tables still do not appear, the database user is not allowed to create them.', 'mcron-monitor'),
				'commands' => array(),
				'actions'  => array(),
			);
		}

		if(!empty($aFacts['stalled']))
		{
			$sSpawnReason = (string) ($aFacts['spawn_reason'] ?? '');
			$sWhy         = __('Nothing due has run in over an hour. WP-Cron fires on a page view, so this is not a slow site - something has stopped it running at all.', 'mcron-monitor');

			if('' !== $sSpawnReason)
			{
				$sWhy = trim($sWhy.' '.$sSpawnReason);
			}

			$aFindings[] = array(
				'status'   => 'bad',
				'title'    => __('Cron has stopped running.', 'mcron-monitor'),
				'why'      => $sWhy,
				'commands' => array(),
				'actions'  => array(),
			);
		}

		if(isset($aStarve['culprit']) && null !== $aStarve['culprit'])
		{
			$sHook = (string) ($aStarve['culprit']['hook'] ?? '');

			$aFindings[] = array(
				'status' => 'bad',
				'title'  => sprintf(
					/* translators: %s: hook name. */
					__('Stop %s from holding the cron lock.', 'mcron-monitor'),
					$sHook
				),
				'why' => trim(sprintf(
					/* translators: 1: seconds the event ran, 2: WP_CRON_LOCK_TIMEOUT in seconds. */
					__('It ran %1$ss against a WP_CRON_LOCK_TIMEOUT of %2$ss.', 'mcron-monitor'),
					number_format_i18n((float) ($aStarve['culprit']['duration'] ?? 0), 1),
					number_format_i18n((int) ($aFacts['lock_timeout'] ?? 60))
				).' '.sprintf(
					/* translators: %s: number of events left behind. */
					_n('%s event queued behind it was left for the next cron process.', '%s events queued behind it were left for the next cron process.', $iBehind, 'mcron-monitor'),
					number_format_i18n($iBehind)
				).' '.sprintf(
					/* translators: %s: number of those events that have not run since. */
					_n('%s of them has not run since.', '%s of them have not run since.', (int) ($aStarve['unrun'] ?? 0), 'mcron-monitor'),
					number_format_i18n((int) ($aStarve['unrun'] ?? 0))
				).' '.__('Left for the next process, not lost: core unschedules one event at a time.', 'mcron-monitor')
				.($iOverflow > 0 ? ' '.sprintf(
					/* translators: %s: number of starved events past the per-request row cap. */
					_n('%s more starved event was counted but not recorded individually, and is in neither figure.', '%s more starved events were counted but not recorded individually, and are in neither figure.', $iOverflow, 'mcron-monitor'),
					number_format_i18n($iOverflow)
				) : '')),
				'commands' => array(),
				'actions'  => array(
					array(
						'label' => __('Every run of this hook', 'mcron-monitor'),
						'url'   => add_query_arg(array('page' => 'cronmon_runs', 's' => rawurlencode($sHook)), admin_url('tools.php')),
					),
				),
			);
		}

		if(empty($aFacts['disable_cron']))
		{
			// S-06 hides the crontab lines from a multisite reader who is not a network administrator,
			// so the text only points at lines that reader is shown.
			if(!empty($aFacts['alternate']))
			{
				$sWhy = __('ALTERNATE_WP_CRON is on, which moves the spawn into a redirect but leaves it driven by site traffic all the same. A real scheduler is the only thing that makes cron timing predictable.', 'mcron-monitor');
			}
			elseif($aFacts['show_commands'] ?? true)
			{
				$sWhy = __('Cron is spawned by site traffic, so an event due at 03:00 runs whenever somebody next loads a page. Add the define to wp-config.php yourself, then add one of the crontab lines below - this plugin reports on that file and never writes to it.', 'mcron-monitor');
			}
			else
			{
				$sWhy = __('Cron is spawned by site traffic, so an event due at 03:00 runs whenever somebody next loads a page. A network administrator can move it to the server\'s scheduler; the lines to add are shown to them here.', 'mcron-monitor');
			}

			$aFindings[] = array(
				'status'   => 'warn',
				'title'    => __('Run cron from the system scheduler.', 'mcron-monitor'),
				'why'      => $sWhy,
				'commands' => is_array($aFacts['commands'] ?? null) ? $aFacts['commands'] : array(),
				'actions'  => array(),
			);
		}

		$iRecommendedTimeout = self::recommend_lock_timeout((float) ($aFacts['duration_p95'] ?? 0.0), (int) ($aFacts['lock_timeout'] ?? 60));

		if(null !== $iRecommendedTimeout)
		{
			$aFindings[] = array(
				'status' => 'warn',
				'title'  => sprintf(
					/* translators: %d: the recommended WP_CRON_LOCK_TIMEOUT in seconds. */
					__('Raise WP_CRON_LOCK_TIMEOUT to %d seconds.', 'mcron-monitor'),
					$iRecommendedTimeout
				),
				'why' => sprintf(
					/* translators: 1: 95th percentile run duration in seconds, 2: the currently configured lock timeout in seconds. */
					__('The slowest 5%% of runs in the last 7 days took %1$ss or more, against a configured lock of %2$ss. A job that genuinely runs this long is mistaken for a dead process and a second copy is started alongside it. This plugin never writes wp-config.php - add the line yourself.', 'mcron-monitor'),
					number_format_i18n((float) $aFacts['duration_p95'], 1),
					number_format_i18n((int) ($aFacts['lock_timeout'] ?? 60))
				),
				'commands' => array(sprintf("define('WP_CRON_LOCK_TIMEOUT', %d);", $iRecommendedTimeout)),
				'actions'  => array(),
			);
		}

		$aRegressions = is_array($aFacts['regressions'] ?? null) ? $aFacts['regressions'] : array();

		if($aRegressions)
		{
			$aLines = array();

			foreach($aRegressions as $aRegression)
			{
				$iRecentRuns = (int) $aRegression['recent_runs'];
				$iOlderRuns  = (int) $aRegression['older_runs'];

				/* translators: %s: number of runs. */
				$sRecentRuns = sprintf(_n('%s run', '%s runs', $iRecentRuns, 'mcron-monitor'), number_format_i18n($iRecentRuns));
				/* translators: %s: number of runs. */
				$sOlderRuns = sprintf(_n('%s run', '%s runs', $iOlderRuns, 'mcron-monitor'), number_format_i18n($iOlderRuns));

				$aLines[] = sprintf(
					/* translators: 1: hook name, 2: median seconds in the last 24 hours, 3: run count phrase, e.g. "12 runs", 4: median seconds in the 7 days before, 5: run count phrase. */
					__('%1$s: a median of %2$ss over %3$s in the last 24 hours, against %4$ss over %5$s in the 7 days before.', 'mcron-monitor'),
					(string) $aRegression['hook'],
					number_format_i18n((float) $aRegression['recent'], 3),
					$sRecentRuns,
					number_format_i18n((float) $aRegression['older'], 3),
					$sOlderRuns
				);
			}

			$aFindings[] = array(
				'status' => 'warn',
				'title'  => sprintf(
					/* translators: 1: number of hooks, 2: the slowdown factor that flags a hook, e.g. 3. */
					_n('%1$s hook now takes %2$s times as long to run as it did, or longer.', '%1$s hooks now take %2$s times as long to run as they did, or longer.', count($aRegressions), 'mcron-monitor'),
					number_format_i18n(count($aRegressions)),
					number_format_i18n(self::REGRESSION_FACTOR)
				),
				'why' => self::trend_lines($aLines).' '.__('Something the job reads or calls has grown or slowed down - a table, a remote service, a lock. A slower job holds the cron lock longer and pushes the events queued behind it back.', 'mcron-monitor'),
				'commands' => array(),
				'actions'  => array(array('label' => __('Run History', 'mcron-monitor'), 'url' => admin_url('tools.php?page=cronmon_runs'))),
			);
		}

		$aLate = array_values(array_filter(is_array($aFacts['drift'] ?? null) ? $aFacts['drift'] : array(), function($aDrift)
		{
			return !empty($aDrift['late']);
		}));

		if($aLate)
		{
			$aLines = array();

			foreach($aLate as $aDrift)
			{
				$iRuns = (int) $aDrift['runs'];

				/* translators: %s: number of runs. */
				$sRuns = sprintf(_n('%s run', '%s runs', $iRuns, 'mcron-monitor'), number_format_i18n($iRuns));

				$aLines[] = sprintf(
					/* translators: 1: hook name, 2: median seconds late, 3: worst seconds late, 4: run count phrase, e.g. "12 runs". */
					__('%1$s: a median of %2$ss late and at worst %3$ss, over %4$s in the last 24 hours.', 'mcron-monitor'),
					(string) $aDrift['hook'],
					number_format_i18n((float) $aDrift['median']),
					number_format_i18n((float) $aDrift['worst']),
					$sRuns
				);
			}

			$aFindings[] = array(
				'status' => 'warn',
				'title'  => sprintf(
					/* translators: 1: number of hooks, 2: the lateness threshold in seconds. */
					_n('%1$s hook typically starts more than %2$s seconds after it was due.', '%1$s hooks typically start more than %2$s seconds after they were due.', count($aLate), 'mcron-monitor'),
					number_format_i18n(count($aLate)),
					number_format_i18n(empty($aFacts['disable_cron']) ? self::DRIFT_WARN_SECONDS : self::DRIFT_WARN_SECONDS_SYSTEM_CRON)
				),
				'why' => self::trend_lines($aLines).' '.(empty($aFacts['disable_cron'])
					? __('WP-Cron only fires when somebody loads a page, so on a quiet site an event waits for the next visitor. Running cron from the system scheduler makes the timing predictable.', 'mcron-monitor')
					: __('DISABLE_WP_CRON is set, and whatever runs cron instead is firing later than these events were due. Check how often that runner is scheduled, and that each run finishes.', 'mcron-monitor')),
				'commands' => array(),
				'actions'  => array(array('label' => __('Run History', 'mcron-monitor'), 'url' => admin_url('tools.php?page=cronmon_runs'))),
			);
		}

		if('ok' !== (string) ($aFacts['severity'] ?? 'ok'))
		{
			$aFindings[] = array(
				'status' => 'critical' === (string) $aFacts['severity'] ? 'bad' : 'warn',
				'title'  => sprintf(
					/* translators: %s: the serialised size of the cron option, ie "41 KB". */
					__('%s is read from the database on every single request.', 'mcron-monitor'),
					size_format((int) ($aFacts['bytes'] ?? 0))
				),
				'why'      => __('The cron option is autoloaded and core never size-checks it: _set_cron_array() passes a literal true for the autoload argument, so wp_determine_option_autoload_value() returns "on" before the size filter is ever consulted. Removing events is the only thing that makes it smaller.', 'mcron-monitor'),
				'commands' => array(),
				'actions'  => array(
					array('label' => __('Review the scheduled events', 'mcron-monitor'), 'url' => admin_url('tools.php?page=cronmon_events')),
				),
			);
		}

		if($iOrphans > 0)
		{
			$aFindings[] = array(
				'status' => 'warn',
				'title'  => sprintf(
					/* translators: %s: number of scheduled events with no callback. */
					_n('%s scheduled event has no callback behind it.', '%s scheduled events have no callback behind them.', $iOrphans, 'mcron-monitor'),
					number_format_i18n($iOrphans)
				),
				'why'      => __('Each one has been observed running several times with nothing registered to answer it - usually the leftovers of a plugin that was deactivated without unscheduling its jobs. They still cost a slot in every cron request and bytes in the autoloaded option.', 'mcron-monitor'),
				'commands' => array(),
				'actions'  => array(
					array('label' => __('Review the orphans', 'mcron-monitor'), 'url' => admin_url('tools.php?page=cronmon_events')),
				),
			);
		}

		if($iRemoved > 0)
		{
			$aFindings[] = array(
				'status' => 'info',
				'title'  => sprintf(
					/* translators: %s: number of recurring events that disappeared. */
					_n('%s recurring event has disappeared since tracking began.', '%s recurring events have disappeared since tracking began.', $iRemoved, 'mcron-monitor'),
					number_format_i18n($iRemoved)
				),
				'why'      => __('Usually the plugin that owned the event was deactivated. The other possibility is worse: a job that stopped rescheduling itself, which is how a backup silently stops running.', 'mcron-monitor'),
				'commands' => array(),
				'actions'  => array(),
			);
		}

		// Said once, plainly, because several cards below and on the other screens go quiet with it:
		// nothing new is measured, so the stalled check is not run at all, the seven-day budget
		// breakdown has nothing to attribute, and the failure alerts that live inside a recorded run
		// are off. Informational, not a warning - it is a choice the site owner made, not a fault.
		if(!array_key_exists('recording', $aFacts) || !empty($aFacts['recording']))
		{
			// Recording on: nothing to say. The absence of this card is the "all normal" state.
		}
		else
		{
			$aFindings[] = array(
				'status'   => 'info',
				'title'    => __('Run recording is off.', 'mcron-monitor'),
				'why'      => __('No new runs are being measured or stored, so everything here that is sourced from run history is frozen where it stood: when anything last ran, where the cron budget went, and how long it took. The stalled check is not made at all, because it cannot tell a dead cron from a switched-off recorder. Alerts for fatals, killed runs, drift and starvation are off with it; the overdue alert still works, because it reads the schedule rather than the history.', 'mcron-monitor'),
				'commands' => array(),
				'actions'  => array(array('label' => __('Run History', 'mcron-monitor'), 'url' => admin_url('tools.php?page=cronmon_runs'))),
			);
		}

		// prune() deletes successful runs older than success_hours, so at a day or less the older
		// trend window is always empty and duration_regressions() can never flag anything.
		$iTrendHours = (int) ($aFacts['success_hours'] ?? 0);

		if($iTrendHours > 0 && $iTrendHours * HOUR_IN_SECONDS <= self::TREND_RECENT_SECONDS)
		{
			$aFindings[] = array(
				'status' => 'info',
				'title'  => __('Duration trends need successful runs kept for more than a day.', 'mcron-monitor'),
				'why'    => sprintf(
					/* translators: %s: hour count phrase, e.g. "24 hours". */
					__('Successful runs are kept for %s, so none are left from the 7 days before the last 24 hours to compare against, and no slowdown can be flagged.', 'mcron-monitor'),
					/* translators: %s: number of hours. */
					sprintf(_n('%s hour', '%s hours', $iTrendHours, 'mcron-monitor'), number_format_i18n($iTrendHours))
				),
				'commands' => array(),
				'actions'  => array(array('label' => __('Change retention', 'mcron-monitor'), 'url' => admin_url('tools.php?page=cronmon_settings'))),
			);
		}

		if(!empty($aFacts['tables_exist']))
		{
			$iRuns    = (int) ($aFacts['runs'] ?? 0);
			// N-29: no max(1) floor; nothing divides by it, and (int) (0 * 0.9) is 0 like (int) (1 * 0.9).
			$iMaxRows = (int) ($aFacts['max_rows'] ?? 0);
			$bTight   = $iRuns >= (int) ($iMaxRows * 0.9);

			$iHours = (int) ($aFacts['success_hours'] ?? 0);
			$iDays  = (int) ($aFacts['failure_days'] ?? 0);

			/* translators: 1: stored rows, 2: the row cap, which decides the plural. */
			$sRows = sprintf(_n('%1$s of %2$s row', '%1$s of %2$s rows', $iMaxRows, 'mcron-monitor'), number_format_i18n($iRuns), number_format_i18n($iMaxRows));
			/* translators: %s: number of hours. */
			$sHours = sprintf(_n('%s hour', '%s hours', $iHours, 'mcron-monitor'), number_format_i18n($iHours));
			/* translators: %s: number of days. */
			$sDays = sprintf(_n('%s day', '%s days', $iDays, 'mcron-monitor'), number_format_i18n($iDays));

			$aFindings[] = array(
				'status' => $bTight ? 'warn' : 'good',
				'title'  => $bTight
					? __('The run history is at its row cap.', 'mcron-monitor')
					: __('Storage is within its limits.', 'mcron-monitor'),
				'why' => sprintf(
					/* translators: 1: row count phrase, e.g. "120 of 50,000 rows", 2: hour count phrase, e.g. "168 hours", 3: day count phrase, e.g. "14 days". */
					__('%1$s. Successful runs are kept for %2$s and failures for %3$s; once the cap is passed the oldest rows are removed first.', 'mcron-monitor'),
					$sRows,
					$sHours,
					$sDays
				),
				'commands' => array(),
				'actions'  => $bTight
					? array(array('label' => __('Change retention', 'mcron-monitor'), 'url' => admin_url('tools.php?page=cronmon_settings')))
					: array(),
			);
		}

		$aRank    = array('bad' => 0, 'warn' => 1, 'good' => 2, 'info' => 3);
		$iFailing = 0;

		foreach($aFindings as $aFinding)
		{
			if('bad' === $aFinding['status'] || 'warn' === $aFinding['status'])
			{
				$iFailing++;
			}
		}

		// PHP's sort is only stable from 8.0 and the plugin supports 7.4, so usort() alone could
		// reorder equal-rank findings. The explicit index tiebreaker below keeps them in the order
		// they were written in - the starvation finding must always read before the option size.
		$aIndexed = array();

		foreach($aFindings as $iIndex => $aFinding)
		{
			$aIndexed[] = array($aRank[$aFinding['status']], $iIndex, $aFinding);
		}

		usort($aIndexed, function($aLeft, $aRight)
		{
			return ($aLeft[0] <=> $aRight[0]) ?: ($aLeft[1] <=> $aRight[1]);
		});

		$aFindings = array();

		foreach($aIndexed as $aEntry)
		{
			$aFindings[] = $aEntry[2];
		}

		$sSeverity = 'ok';

		foreach($aCards as $aCard)
		{
			if('critical' === $aCard['severity'])
			{
				$sSeverity = 'critical';
				break;
			}

			if('warning' === $aCard['severity'])
			{
				$sSeverity = 'warning';
			}
		}

		// The cards say nothing about a stall - a stalled site still shows a real runner, which is
		// why the Runner card reads "warning" rather than "critical". Without this, the headline
		// would read "Cron works, with caveats." directly above a critical "Cron has stopped
		// running." finding.
		if(!empty($aFacts['stalled']))
		{
			$sSeverity = 'critical';
		}

		$aHeadlines = array(
			'critical' => __('Cron needs attention now.', 'mcron-monitor'),
			'warning'  => __('Cron works, with caveats.', 'mcron-monitor'),
			'ok'       => __('Nothing here needs attention.', 'mcron-monitor'),
		);

		return array(
			'severity' => $sSeverity,
			'headline' => $aHeadlines[$sSeverity],
			'failing'  => $iFailing,
			'total'    => count($aFindings),
			'cards'    => $aCards,
			'findings' => $aFindings,
		);
	}

	/**
	 * Counts the findings a badge should warn about: the ones marked "Needs fixing".
	 *
	 * Pure: takes health_findings()'s own findings array back, so the count a badge shows can be
	 * asserted against without assembling the whole Health screen's facts array - which is the
	 * point, since that assembly is what makes the one outbound request this plugin makes besides
	 * the alert webhook. See CRONMON_Admin::menu_title_with_badge() for why that matters here.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aFindings health_findings()['findings'].
	 * @return int Number of findings whose status is 'bad'.
	 */
	public static function count_critical_findings($aFindings)
	{
		if(!is_array($aFindings))
		{
			return 0;
		}

		$iCount = 0;

		foreach($aFindings as $aFinding)
		{
			if(is_array($aFinding) && 'bad' === ($aFinding['status'] ?? ''))
			{
				$iCount++;
			}
		}

		return $iCount;
	}

	/**
	 * The four readings across the top of the Health screen.
	 *
	 * Split from health_findings() only so that each stays short enough to read in one screen.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aFacts Same array health_findings() takes.
	 * @return array[] id, key, value, meta, severity. The id is the card's anchor: the Run History
	 *                 screen links a starved run to #cronmon-starvation, and that link has to land
	 *                 on something visible rather than inside the collapsed readings.
	 */
	protected static function health_cards($aFacts)
	{
		$aStarve  = is_array($aFacts['starvation'] ?? null) ? $aFacts['starvation'] : array();
		$bStarved = isset($aStarve['culprit']) && null !== $aStarve['culprit'];
		$iBehind  = (int) ($aStarve['deferred'] ?? 0) + (int) ($aStarve['unrun'] ?? 0);
		$iRuns    = (int) ($aFacts['runs'] ?? 0);
		$iMaxRows = max(1, (int) ($aFacts['max_rows'] ?? 1));
		$iEvents  = (int) ($aFacts['events'] ?? 0);
		$iOrphans = (int) ($aFacts['orphans'] ?? 0);

		// Reported against what the site actually does, not against what it could do: a site with
		// DISABLE_WP_CRON set is running cron from somewhere this request cannot see, and calling
		// that a fault would be guessing. ALTERNATE_WP_CRON is still traffic-driven, so it is not
		// the same answer as a real scheduler even though it looks like a deliberate choice.
		if(!empty($aFacts['disable_cron']))
		{
			$aRunner = array(__('External', 'mcron-monitor'), __('DISABLE_WP_CRON is true - not spawned by traffic', 'mcron-monitor'), 'ok');
		}
		elseif(!empty($aFacts['alternate']))
		{
			$aRunner = array(__('Alternate', 'mcron-monitor'), __('ALTERNATE_WP_CRON - still driven by site traffic', 'mcron-monitor'), 'warning');
		}
		else
		{
			$aRunner = array(__('Site traffic', 'mcron-monitor'), __('no scheduler; an event runs when somebody loads a page', 'mcron-monitor'), 'warning');
		}

		return array(
			array(
				'id'       => 'cronmon-cron-option',
				'key'      => __('Cron option', 'mcron-monitor'),
				'value'    => size_format((int) ($aFacts['bytes'] ?? 0)),
				'meta'     => sprintf(
					/* translators: 1: number of scheduled events, 2: number of them with no callback. */
					_n('%1$s event, %2$s orphaned', '%1$s events, %2$s orphaned', $iEvents, 'mcron-monitor'),
					number_format_i18n($iEvents),
					number_format_i18n($iOrphans)
				),
				'severity' => (string) ($aFacts['severity'] ?? 'ok'),
			),
			array(
				'id'       => 'cronmon-runner',
				'key'      => __('Runner', 'mcron-monitor'),
				'value'    => $aRunner[0],
				'meta'     => $aRunner[1],
				'severity' => $aRunner[2],
			),
			array(
				'id'    => 'cronmon-starvation',
				'key'   => __('Starvation', 'mcron-monitor'),
				'value' => $bStarved ? number_format_i18n($iBehind) : number_format_i18n(0),
				'meta'  => $bStarved
					? sprintf(
						/* translators: %s: seconds the culprit event ran for. */
						__('events left behind by one %ss run', 'mcron-monitor'),
						number_format_i18n((float) ($aStarve['culprit']['duration'] ?? 0), 1)
					)
					// Same reasoning as the Storage card just below: 0 runs is not the same claim as
					// "measured plenty of runs and none overran", so it gets its own sentence instead
					// of borrowing the earned-green one.
					: ((0 === $iRuns && !empty($aFacts['tables_exist']))
						? __('no runs recorded yet - WP-Cron fires on the next page view', 'mcron-monitor')
						: __('no recorded request has overrun the lock', 'mcron-monitor')),
				'severity' => $bStarved ? 'critical' : 'ok',
			),
			array(
				'id'    => 'cronmon-storage',
				'key'   => __('Storage', 'mcron-monitor'),
				'value' => number_format_i18n($iRuns),
				// A brand-new install and a stalled site both show 0 here - "0% of the cap" is true
				// of both but reassuring only for the first, so the 0 case says what is needed
				// (WP-Cron has to fire) rather than a percentage nobody asked for yet.
				'meta'  => (0 === $iRuns && !empty($aFacts['tables_exist']))
					? __('no runs recorded yet - WP-Cron fires on the next page view', 'mcron-monitor')
					: sprintf(
						/* translators: 1: percentage of the row cap in use, 2: the row cap. */
						__('run rows - %1$s%% of the %2$s cap', 'mcron-monitor'),
						number_format_i18n(min(100, (int) round(($iRuns / $iMaxRows) * 100))),
						number_format_i18n((int) ($aFacts['max_rows'] ?? 0))
					),
				'severity' => $iRuns >= (int) ($iMaxRows * 0.9) ? 'warning' : 'ok',
			),
		);
	}
}
