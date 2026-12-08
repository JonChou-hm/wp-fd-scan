<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Brackets every WP-Cron callback and records what it actually did.
 *
 * WordPress fires scheduled events with a bare do_action_ref_array() and offers no before/after
 * hook around an individual event - Trac #28635 proposed one and never landed. So the only place
 * to stand is on the hook itself, with one callback at PHP_INT_MIN that opens a row and one at
 * PHP_INT_MAX that closes it. Everything else in this class exists to make that bracket honest.
 *
 * Three design decisions are load-bearing:
 *
 * 1. **The row is written at OPEN, not at close.** A fatal, an out-of-memory kill or a
 *    max_execution_time timeout never reaches the close bracket. If the INSERT lived there, the
 *    plugin would lose exactly the events it exists to show, and a crashed run would be
 *    indistinguishable from one that never happened. Instead: INSERT with STATUS_RUNNING at
 *    open, UPDATE by primary key at close. A row still sitting at RUNNING after the request
 *    ended IS the signal.
 *
 * 2. **The event is identified from its own arguments.** WP_Hook::apply_filters() leaves
 *    $args[0] alone during a do_action - the "$args[0] = $value" line is guarded by
 *    "if ( ! $this->doing_action )" (verified, wp-includes/class-wp-hook.php) - and passes the
 *    whole array through untouched whenever accepted_args >= the real count. Registering at
 *    PHP_INT_MAX accepted args therefore makes the brackets' variadic receive exactly the event's
 *    arguments, so md5(serialize()) of them is byte-identical to the key core itself stores the
 *    event under. That is how one firing is tied to one specific scheduled event on a site that
 *    has two events sharing a hook name with different arguments - without it, every feature
 *    keyed on args_hash silently mis-attributes.
 *
 * 3. **The error handler is installed once per request, not per event.** WP Crontrol's hook
 *    pauser calls remove_all_actions() on the hook it is pausing, which takes the PHP_INT_MAX
 *    close bracket with it. A handler installed in the open bracket would then never be
 *    restored and would go on attributing every later warning in the request to a run that
 *    ended. One install, one restore on shutdown, and the currently-open run is an instance
 *    property.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Recorder
{
	/** @var CRONMON_Store */
	protected $oStore;

	/** @var CRONMON_Attribution|null Built on first use; resolution is the one expensive thing here. */
	protected $oAttribution = null;

	/**
	 * Registration map: "hook|args_hash" => array('hook', 'args_hash', 'timestamp', 'schedule',
	 * 'interval', 'alias').
	 *
	 * This is where scheduled_at and interval_secs come from, and it has to be built before the
	 * loop starts. wp-cron.php reschedules AND unschedules each event before it calls
	 * do_action_ref_array(), so by the time a bracket fires the event is already gone from
	 * _get_cron_array() and cannot be looked up.
	 *
	 * The map is keyed by the hash a firing can present and carries the CANONICAL args_hash - the
	 * key core stores the event under - in the entry, because those two are not always the same
	 * hash. See args_hashes(). Alias entries are flagged so the due set counts each event once.
	 *
	 * @var array
	 */
	protected $aScheduled = array();

	/** @var array Ordered list of array('timestamp','hook','args_hash') that were due this request. */
	protected $aDueSet = array();

	/** @var array Currently open runs, keyed "hook|depth". */
	protected $aOpen = array();

	/** @var array Per-hook recursion depth. The same hook can fire again from inside its own callback. */
	protected $aDepth = array();

	/** @var string Key into $aOpen for the run an error should be attributed to. */
	protected $sCurrentKey = '';

	/** @var bool */
	protected $bSnapshotted = false;

	/** @var bool */
	protected $bRegistered = false;

	/** @var bool */
	protected $bHandlerInstalled = false;

	/** @var bool */
	protected $bHandlerRestored = false;

	/** @var callable|null Whatever set_error_handler() returned, so Query Monitor keeps working. */
	protected $mPrevHandler = null;

	/** @var string */
	protected $sRequestId = '';

	/** @var int How many runs opened in this request. Zero means we were a lock loser, not a starver. */
	protected $iOpenedCount = 0;

	/**
	 * "hook|args_hash" of every event whose bracket fired here, whether or not the row was written.
	 *
	 * The row is the usual evidence that an event ran, but open_run() returns 0 when the INSERT
	 * fails - and reconciling against the table alone would then diagnose a database problem as
	 * starvation. Counted, not flagged: two events can fire under one key (N-26, see
	 * reconcile_due_set()), and one firing must not cover both.
	 *
	 * @var array<string,int>
	 */
	protected $aFired = array();

	/** @var array<string,array> Paused hook => callback names observed before its first suppression. */
	protected $aPausedCallbacks = array();

	/**
	 * The peak each reset_peak() discarded, in order. Static: the Action Scheduler recorder resets
	 * the same process-wide peak.
	 *
	 * @var int[]
	 */
	protected static $aPeaks = array();

	/**
	 * The mark of $aPeaks[0]: how many logged peaks release_peak() has already dropped.
	 *
	 * @var int
	 */
	protected static $iPeakBase = 0;

	/**
	 * Mark => how many open runs hold it. Logged peaks below the lowest one are dropped.
	 *
	 * @var array<int,int>
	 */
	protected static $aOpenMarks = array();

	/**
	 * Most STARVED rows one request may write.
	 *
	 * A storm site can have tens of thousands of events due in a request that has already lost
	 * the lock, and writing a row for each - on every cron request until the storm clears - is
	 * the monitor causing the outage. Past this the count is recorded as one overflow row instead.
	 */
	const STARVED_MAX = 500;

	/**
	 * Takes the store and nothing else.
	 *
	 * Attaches no hooks since 1.4.0. All four - pre_get_ready_cron_jobs, shutdown, cronmon_log,
	 * and the WP-CLI 'init' registration - are attached by CRONMON_Boot, which is loaded on every
	 * request and forwards here only once the callback has fired and its guard has passed. That
	 * inverts what this constructor used to be: it ran on EVERY request, front-end page views
	 * included, because the bootstrap could not know yet whether this was a cron request. Now the
	 * class is not read at all until something proves it is needed.
	 *
	 * The reasoning the old comment carried is not gone, it moved with the code: see
	 * cronmon_recorder() for why the anchor cannot be registered from CRONMON_Main or behind a
	 * wp_doing_cron() check at load time, and CRONMON_Boot::pre_get_ready_cron_jobs() for why
	 * checking wp_doing_cron() inside the callback is a different and safe thing.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Store $oStore The store that owns the two custom tables.
	 * @return void
	 */
	public function __construct($oStore)
	{
		$this->oStore = $oStore;
	}

	/**
	 * Records the set of events core is about to run, then hands the filter value back untouched.
	 *
	 * Returning anything non-null from this filter short-circuits wp_get_ready_cron_jobs() and
	 * stops cron dead site-wide, so this must always return $mPre exactly as received. That is
	 * the single most dangerous line in the plugin.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mPre Filter value. Null unless another plugin is short-circuiting.
	 * @return mixed The unmodified $mPre.
	 */
	public function snapshot_due_set($mPre)
	{
		// _wp_cron() calls wp_get_ready_cron_jobs() on ordinary front-end requests too, just to
		// decide whether to spawn. DOING_CRON is only defined by wp-cron.php itself, so this is
		// the test for "core is about to actually run these" on every real cron path. The
		// bSnapshotted flag makes it idempotent, because another plugin may call
		// wp_get_ready_cron_jobs() again in the same request.
		if(null !== $mPre || !wp_doing_cron() || $this->bSnapshotted)
		{
			return $mPre;
		}

		$this->bSnapshotted = true;
		$this->maybe_register_brackets();

		$fNow = microtime(true);

		foreach($this->aScheduled as $aEvent)
		{
			// Alias entries are the same event reachable under a second hash, so counting them
			// would starve one event twice. See args_hashes().
			if($aEvent['timestamp'] > $fNow || !empty($aEvent['alias']))
			{
				continue;
			}

			$this->aDueSet[] = array(
				'timestamp' => $aEvent['timestamp'],
				'hook'      => $aEvent['hook'],
				'args_hash' => $aEvent['args_hash'],
			);
		}

		return $mPre;
	}

	/**
	 * The up to three hashes a scheduled event can be identified by: stored, list form and PHP 8 repacked form.
	 *
	 * Core keys the cron array with md5(serialize($args)) over the argument array exactly as it
	 * was handed to wp_schedule_event(). do_action_ref_array() then passes those arguments to the
	 * callbacks through call_user_func_array(), which drops integer keys: the bracket's variadic
	 * collects them as a 0-indexed LIST, so an event scheduled with integer keys that are not a
	 * list is stored under one hash and fires under another. array_filter() on an id list
	 * produces exactly that: array_filter(array(0, 7, 0, 9)) keeps keys 1 and 3, core stores it as
	 * c9eb2511b831541bdbab7137b74a4459 and the bracket sees 9f41117ca3eda33723128af7d8ad1901.
	 * String keys are different by PHP version: PHP 8 passes them as named arguments, which the
	 * variadic receives with their keys intact; PHP 7.4 drops them like integer keys, so the
	 * list-form hash is the one that matches there. On PHP 8 a string-keyed array therefore
	 * matches the stored hash only when it has no integer keys: array(1 => 'a', 'k' => 'b') reaches
	 * the variadic as array(0 => 'a', 'k' => 'b') - integer keys renumbered, string keys kept -
	 * which is exactly what array_merge() makes of it, and which neither of the other two hashes is.
	 *
	 * Without the matching one registered the open bracket bails, the event is never recorded, and
	 * - because it IS in the due set - it is written a false STARVED row on every cron request
	 * that runs it.
	 *
	 * Pure, so the hashes can be asserted rather than found on a live site.
	 *
	 * @since 1.0.0
	 * @since 2.0.0 $sStored added; a list returns before the second hash.
	 * @since 2.0.0 The PHP 8 repacked form (array_merge()) added when it differs from both others.
	 *
	 * @param mixed       $aArgs   The event's argument array, as stored in the cron option.
	 * @param string|null $sStored The cron array key core already stores the event under, which is
	 *                             md5(serialize($aArgs)); passed so it is not hashed a second time.
	 * @return string[] The stored hash first, then the list-form hash and the PHP 8 repacked-form
	 *                  hash, each only when it is not already in the list.
	 */
	public static function args_hashes($aArgs, $sStored = null)
	{
		$aArgs = is_array($aArgs) ? $aArgs : array();
		$aList = array_values($aArgs);

		$aOut = array(is_string($sStored) ? $sStored : md5(serialize($aArgs)));

		// A list re-packs to itself, so its list-form hash is the stored one: nothing to hash.
		if($aList === $aArgs)
		{
			return $aOut;
		}

		foreach(array($aList, array_merge($aArgs)) as $aForm)
		{
			$sHash = md5(serialize($aForm));

			if(!in_array($sHash, $aOut, true))
			{
				$aOut[] = $sHash;
			}
		}

		return $aOut;
	}

	/**
	 * Resets the memory peak for a run about to open, keeping the peak it discards.
	 *
	 * memory_reset_peak_usage() is process-wide, so a run opened inside another - an Action
	 * Scheduler action inside the action_scheduler_run_queue cron event, or a cron hook fired from
	 * a callback - wipes the peak the outer run's close reads. Every reset logs that peak first, and
	 * peak_since() folds back the ones logged while the outer run was open. The mark stays open until
	 * release_peak(), which drops the logged peaks no open run can still need.
	 *
	 * Calls no WordPress function. Below PHP 8.2 there is no reset, nothing is logged, and
	 * peak_since() is the plain peak.
	 *
	 * @since 2.0.0
	 *
	 * @return int The mark the run hands to peak_since() and release_peak() at close.
	 */
	public static function reset_peak()
	{
		if(function_exists('memory_reset_peak_usage'))
		{
			self::$aPeaks[] = memory_get_peak_usage(false);
			memory_reset_peak_usage();
		}

		$iMark = self::$iPeakBase + count(self::$aPeaks);

		self::$aOpenMarks[$iMark] = (self::$aOpenMarks[$iMark] ?? 0) + 1;

		return $iMark;
	}

	/**
	 * The memory peak since a run's reset_peak(), including the peaks later resets discarded.
	 *
	 * @since 2.0.0
	 *
	 * @param int $iMark What reset_peak() returned when the run opened.
	 * @return int Bytes.
	 */
	public static function peak_since($iMark)
	{
		return max(array_merge(array(memory_get_peak_usage(false)), array_slice(self::$aPeaks, max(0, (int) $iMark - self::$iPeakBase))));
	}

	/**
	 * Closes a run's mark and drops the logged peaks below the lowest mark still open.
	 *
	 * S-27b: without it the log grows by one int per run or action for the life of the process, which
	 * a long `wp action-scheduler run` worker never ends. Call it once per reset_peak(), after the
	 * run's peak_since() or when the run is dropped without one.
	 *
	 * Calls no WordPress function.
	 *
	 * @since 2.0.0
	 *
	 * @param int $iMark What reset_peak() returned when the run opened.
	 * @return void
	 */
	public static function release_peak($iMark)
	{
		$iMark = (int) $iMark;

		if(isset(self::$aOpenMarks[$iMark]) && --self::$aOpenMarks[$iMark] < 1)
		{
			unset(self::$aOpenMarks[$iMark]);
		}

		// ponytail: a run that is never closed (a callback that throws past its bracket and the
		// process carries on) keeps its mark open, and every peak logged after it stays.
		$iKeep = self::$aOpenMarks ? min(array_keys(self::$aOpenMarks)) : self::$iPeakBase + count(self::$aPeaks);

		if($iKeep > self::$iPeakBase)
		{
			self::$aPeaks    = array_slice(self::$aPeaks, $iKeep - self::$iPeakBase);
			self::$iPeakBase = $iKeep;
		}
	}

	/**
	 * Whether run history is switched on.
	 *
	 * The Run History screen owns this switch, and turning it off is a real trade rather than a
	 * cosmetic one: the bracket is what measures a run, so with it off there are no rows, no
	 * durations, no per-hook counters - and no fatal, killed, drift or starvation alert either,
	 * because all four are raised from inside the bracket. The overdue alert still works: it reads
	 * the cron array from an ordinary request and never needs a run to have happened.
	 *
	 * Fails open. This is reached from inside the cron path, where the cost of guessing wrong in
	 * the other direction is a site that silently stops recording because a class did not load.
	 *
	 * Public because it is the master switch over everything sourced from recorded runs, not just
	 * over this class: CRONMON_Boot::init() asks before it hooks the Action Scheduler queue, and the
	 * screens ask before they show a number that can no longer move.
	 *
	 * One line since 1.4.0. The decision moved to CRONMON_Boot, which is always loaded and can
	 * therefore be asked before this class is parsed - that is the whole point of asking it. The
	 * answer is unchanged: CRONMON_Settings::all() is array_merge(defaults(), the option) with no
	 * filter and no sanitisation, so reading the option directly returns the same value, and the
	 * old class_exists('CRONMON_Settings') fail-open is gone with the class load it guarded.
	 *
	 * Every caller inside this plugin now asks CRONMON_Boot::recording() instead, because calling
	 * it here loads 58 KB to reach a forwarder - which is how a site with recording switched OFF
	 * ended up parsing the recorder anyway. This is kept because it is the documented name of the
	 * switch across two releases; nothing left in this plugin points readers at it any more.
	 *
	 * @since 1.3.0
	 *
	 * @return bool True unless the setting says otherwise.
	 */
	public static function recording()
	{
		return CRONMON_Boot::recording();
	}

	/**
	 * Builds the registration map and attaches the brackets. Idempotent.
	 *
	 * Called from snapshot_due_set() on every real cron path, and from 'init' under WP-CLI.
	 * Enumerates the whole cron array rather than only the due set, precisely so the WP-CLI
	 * path - which has no due set at all - still resolves scheduled_at for the event it runs.
	 *
	 * Brackets are registered once per distinct HOOK NAME, not once per event: a storm of ten
	 * thousand single events on one hook is still two add_action() calls.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function maybe_register_brackets()
	{
		// The master switch, checked here because this is the one place both the cron path and the
		// WP-CLI path pass through: with recording off no bracket is ever attached, so no callback
		// is wrapped, no row is written and nothing is measured. Not checked in the constructor,
		// which runs at file-load time on every request, long before CRONMON_Settings exists.
		if(!self::recording())
		{
			return;
		}

		if($this->bRegistered)
		{
			return;
		}

		$this->bRegistered = true;

		$aCron     = _get_cron_array();
		$aHooks    = array();
		$aExcluded = CRONMON_Boot::excluded_hooks();

		foreach($aCron as $mTimestamp => $aCronHooks)
		{
			if(!is_array($aCronHooks))
			{
				continue;
			}

			foreach($aCronHooks as $sHook => $aKeys)
			{
				if(!is_array($aKeys) || in_array($sHook, $aExcluded, true))
				{
					continue;
				}

				foreach($aKeys as $sArgsHash => $aLeaf)
				{
					$sKey = $sHook.'|'.$sArgsHash;

					// First occurrence wins, and the pair is COLLAPSED here: a (hook, args) pair
					// genuinely scheduled at two due timestamps produces one due entry, and both
					// firings therefore record the earlier scheduled_at. Core keeps the cron array
					// sorted by timestamp ascending (uksort with strnatcasecmp in
					// wp_schedule_event), so the first occurrence is the one core runs first,
					// which is the right scheduled_at for the first firing and slightly early for
					// the second. Keying the map by timestamp as well would fix the lateness
					// figure for the duplicate's second run and cost every bracket a wider
					// lookup; duplicates are a finding this plugin reports, not a state to
					// optimise for.
					$bNew = !isset($this->aScheduled[$sKey]);

					if($bNew)
					{
						$this->aScheduled[$sKey] = array(
							'hook'      => $sHook,
							'args_hash' => (string) $sArgsHash,
							'timestamp' => (int) $mTimestamp,
							'schedule'  => isset($aLeaf['schedule']) ? $aLeaf['schedule'] : false,
							'interval'  => isset($aLeaf['interval']) ? (int) $aLeaf['interval'] : null,
							'alias'     => false,
						);
					}

					// The same entry under the list-form hash and the PHP 8 repacked-form
					// (array_merge()) hash, so an event scheduled with a non-list argument array
					// still resolves when it fires. args_hashes() carries
					// the reasoning. The canonical args_hash stays the one core stored, so every
					// row this writes still joins to the Events screen.
					$aRowHashes = array();

					foreach(self::args_hashes(isset($aLeaf['args']) ? $aLeaf['args'] : array(), (string) $sArgsHash) as $sAliasHash)
					{
						$sAlias = $sHook.'|'.$sAliasHash;

						if(!isset($this->aScheduled[$sAlias]))
						{
							$this->aScheduled[$sAlias]          = $this->aScheduled[$sKey];
							$this->aScheduled[$sAlias]['alias'] = true;
						}

						$aRowHashes[] = $this->aScheduled[$sAlias]['args_hash'];
					}

					// N-26: an alias already taken by an earlier event on this hook - array(1 => 'x')
					// after array('x') - means this event's firing is recorded under THAT event's
					// hash. Kept only for such an event, so reconcile_due_set() can count the
					// firing for it instead of writing a false STARVED row.
					$aRowHashes = array_values(array_unique($aRowHashes));

					if($bNew && count($aRowHashes) > 1)
					{
						$this->aScheduled[$sKey]['row_hashes'] = $aRowHashes;
					}

					$aHooks[$sHook] = true;
				}
			}
		}

		foreach(array_keys($aHooks) as $sHook)
		{
			// PHP_INT_MIN, not 0. WP Crontrol's hook pauser registers at -99999 and calls
			// remove_all_actions(current_filter()), which would take a bracket at 0 with it and
			// leave the run open forever.
			//
			// accepted_args = PHP_INT_MAX, not 20: WP_Hook passes the whole argument array for
			// any accepted_args >= the real count, so this costs nothing and removes a ceiling
			// on how many arguments an event can carry and still be correlated.
			add_action($sHook, array($this, 'open_bracket'), PHP_INT_MIN, PHP_INT_MAX);
			add_action($sHook, array($this, 'close_bracket'), PHP_INT_MAX, PHP_INT_MAX);
		}

		$this->install_error_handler();

		// CRONMON_Main only requires the attribution resolver in wp-admin, and a cron request is
		// not an admin request. Reflection is only ever needed from inside a bracket, so the
		// parse is paid here - where this request has just committed to recording events - rather
		// than on every front-end page view.
		require_once dirname(__FILE__).'/../attribution/class--attribution.php';

		// Same reasoning as the attribution require immediately above: this method runs inside
		// the cron request itself, which does not go through CRONMON_Main's admin bootstrap, and
		// open_bracket() reads CRONMON_Pauser::is_paused() on every bracketed hook that fires
		// after this point. Required once per request here rather than once per hook.
		require_once dirname(__FILE__).'/../control/class--pauser.php';

		// The cron array is already in hand, so this is the cheapest possible moment to notice
		// that a recurring event appeared or disappeared. One option read and one md5 on a
		// site where nothing changed; a write only when something did.
		$oChangelog = new CRONMON_Changelog();
		$oChangelog->record($aCron);
	}

	/**
	 * Attaches a note from a running callback to the run being recorded.
	 *
	 * Hooked to the cronmon_log action. Silently ignored outside an open run - a plugin that
	 * logs from an admin request or from a hook this plugin is not bracketing has nowhere to
	 * put it, and an error there would be noise in somebody else's request.
	 *
	 * Bounded twice: entries per run and characters per entry. The stored column has a cap of
	 * its own on top, so a loop that logs a million lines costs the run its last few notes and
	 * nothing else.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mMessage A string, or anything wp_json_encode() can represent.
	 * @return void
	 */
	public function log_context($mMessage)
	{
		if('' === $this->sCurrentKey || !isset($this->aOpen[$this->sCurrentKey]))
		{
			return;
		}

		if(count($this->aOpen[$this->sCurrentKey]['context']) >= 50)
		{
			return;
		}

		$sMessage = is_scalar($mMessage) ? (string) $mMessage : wp_json_encode($mMessage);

		$this->aOpen[$this->sCurrentKey]['context'][] = array(
			't' => round(microtime(true) - $this->aOpen[$this->sCurrentKey]['started'], 3),
			'm' => CRONMON_Store::truncate_message($sMessage, 500),
		);
	}

	/**
	 * Opens a run record for the cron event that is about to fire.
	 *
	 * Collects its arguments in a variadic: they are whatever the event was scheduled with, and
	 * their serialisation is the event's identity. A variadic, not func_get_args() on an empty
	 * signature, because PHP 8 passes string-keyed cron args as named arguments and a method with
	 * no matching parameter throws "Unknown named parameter" - killing the event it brackets.
	 *
	 * Untrusted: $aArgs is third-party scheduled data. It is only serialised and hashed, and the
	 * hash is used as a lookup key into $this->aScheduled; nothing else reads it.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed ...$aArgs The event's arguments, keys preserved for named (string-keyed) ones.
	 * @return void
	 */
	public function open_bracket(...$aArgs)
	{
		$sHook = current_filter();
		$sKey  = $sHook.'|'.md5(serialize($aArgs));

		// Not every firing of a cron hook is a cron run. Some plugins do_action() their own
		// cron hook from admin or AJAX code, and under WP-CLI any command may fire anything. If
		// this exact (hook, args) pair was not scheduled when the brackets were registered, it
		// was not a scheduled event and recording it would be a lie.
		if(!isset($this->aScheduled[$sKey]))
		{
			return;
		}

		// The hash core stored the event under, which is not always the hash it fired with.
		$sArgsHash = $this->aScheduled[$sKey]['args_hash'];

		// Per-run peak memory is only meaningful if the request-wide peak is reset first;
		// memory_get_peak_usage() is monotonic across a request, so without this the first heavy
		// event taints every figure after it. PHP 8.2+ only - the floor is 7.4, and below 8.2 the
		// stored figure is the request's running peak, which the Runs screen labels as such.
		//
		// The reset is process-wide, not per-event: anything reading memory_get_peak_usage()
		// later in the same cron request - Query Monitor, New Relic, a profiler - sees the value
		// from this reset rather than the request's true high-water mark. Per-event resolution is
		// worth that to a plugin whose job is saying which event cost what. An enclosing run keeps
		// its own peak: see reset_peak().
		$iPeakMark = self::reset_peak();

		$iDepth              = isset($this->aDepth[$sHook]) ? $this->aDepth[$sHook] + 1 : 1;
		$this->aDepth[$sHook] = $iDepth;

		$bPaused = CRONMON_Pauser::is_paused($sHook);

		// suppress_hook() empties the hook for the rest of the request, so a second due event of a
		// paused hook would observe zero callbacks and record that as a changed, empty set. The set
		// seen before the first suppression is still the truth about who listens on this hook.
		$aCallbacks = $bPaused && isset($this->aPausedCallbacks[$sHook]) ? $this->aPausedCallbacks[$sHook] : $this->observed_callbacks($sHook);
		$iCallbacks = count($aCallbacks);

		// The row it fetched is kept: record_hook_state() needs the same row at close and nothing
		// writes to it in between, so re-reading it was a fifth query per event for no new fact.
		$aState = $this->maybe_flag_drift($sHook, $sArgsHash, $this->aScheduled[$sKey]);

		$fStarted = microtime(true);

		$iId = $this->oStore->open_run(array(
			'request_id'     => $this->request_id(),
			'hook'           => $sHook,
			'args_hash'      => $sArgsHash,
			'scheduled_at'   => $this->aScheduled[$sKey]['timestamp'],
			'started_at'     => $fStarted,
			'callback_count' => $iCallbacks,
			'status'         => CRONMON_Store::STATUS_RUNNING,
		));

		// Only a real row counts towards "this request opened something". A failed INSERT means
		// there is no row to reconcile against, and counting it would let a database problem be
		// reported as starvation.
		if($iId > 0)
		{
			$this->iOpenedCount++;
		}

		// Recorded either way: the bracket fired, so the event was not starved whatever the
		// database did.
		// Keyed by the stored hook, as get_run_keys_by_request() returns it, so the union matches.
		$sFired                = CRONMON_Store::stored_hook($sHook).'|'.$sArgsHash;
		$this->aFired[$sFired] = ($this->aFired[$sFired] ?? 0) + 1;

		$this->aOpen[$sHook.'|'.$iDepth] = array(
			'id'        => $iId,
			'key'       => $sKey,
			'hook'      => $sHook,
			'args_hash' => $sArgsHash,
			'state'     => $aState,
			'started'   => $fStarted,
			// Read AFTER our own INSERT so the plugin's own write is not charged to the callback.
			'queries'   => $this->query_count(),
			// memory_reset_peak_usage() resets the peak to CURRENT usage, which on a loaded
			// WordPress is tens of megabytes before the callback runs a line. The peak alone
			// would therefore read "80 MB" for every event; the figure worth storing is how far
			// above this baseline the callback pushed it.
			'memory'    => memory_get_usage(false),
			'peak_mark' => $iPeakMark,
			'callbacks' => $aCallbacks,
			// Bounded running summary, not a growing list - see handle_error() for why. The four
			// keys are the only facts most_severe_error_from_summary() and the schema's one error
			// row ever need: the running worst type (by error_severity_rank()), the running count,
			// and the FIRST error's own message/file/line.
			'errors'    => array('count' => 0, 'worst_type' => null, 'worst_rank' => -1, 'first' => null),
			'context'   => array(),
			'parent_key' => $this->sCurrentKey,
			// Set below, never here: this is the initial shape, so the key always exists and
			// close_bracket() never has to guess whether it was omitted or genuinely false.
			'paused'    => false,
		);

		$this->sCurrentKey = $sHook.'|'.$iDepth;

		// Suppression happens here rather than in a separate low-priority callback because this
		// is the only place that knows which callbacks on this hook are ours.
		//
		// Indexed by $this->sCurrentKey, not $sKey: $sKey is the "hook|args_hash" registration
		// map key used to look this event up in $this->aScheduled, while $this->aOpen is keyed
		// "hook|depth" - the slot just written above. Writing to the wrong key would silently
		// strand this flag where close_bracket() never looks for it.
		if($bPaused)
		{
			$this->aOpen[$this->sCurrentKey]['paused'] = true;

			$this->aPausedCallbacks[$sHook] = $aCallbacks;

			$this->suppress_hook($sHook);
		}
	}

	/**
	 * Removes every callback on a paused hook except this plugin's own two brackets, leaving
	 * both of them exactly where they were.
	 *
	 * NOT remove_all_actions() plus re-adding the close bracket. That was tried and is wrong:
	 * WP_Hook::remove_all_filters() empties $priorities outright, so
	 * WP_Hook::resort_active_iterations() takes its "no priorities left" branch and blanks every
	 * running iteration - the do_action() loop this very callback is executing inside of - so a
	 * close bracket re-added afterwards never runs; add_filter()'s own re-entry guard
	 * ("if(false === $current) continue") refuses to revive an iteration that has already ended.
	 * remove_all_actions() in wp-includes/plugin.php compounds it by unset()-ing $wp_filter[$hook]
	 * entirely once has_filters() is false, so add_action() then builds a brand-new WP_Hook object
	 * that the do_action_ref_array() already in flight never touches. Confirmed against this
	 * site's own wp-includes/class-wp-hook.php with a throwaway probe before this was written -
	 * see the 1.7/1.8 report.
	 *
	 * This instead calls WP_Hook::remove_filter() once per unwanted callback, which is the path
	 * WP_Hook itself keeps safe to call mid-iteration: removing the last entry in a priority
	 * bucket calls resort_active_iterations() with that priority already gone from $priorities,
	 * which reseats the running iterator's pointer rather than discarding it. Also correct where
	 * a per-priority remove_all_actions($hook, $priority) skipping PHP_INT_MIN/PHP_INT_MAX would
	 * not be: a third-party callback that happens to share PHP_INT_MIN or PHP_INT_MAX with one of
	 * our own brackets is still identified and removed, because the test is object identity
	 * against $this - the same test observed_callbacks() uses to count "how many are mine" -
	 * not which priority bucket a callback sits in.
	 *
	 * ponytail: known ceiling, one callback wide. WP_Hook::apply_filters() iterates the current
	 * priority bucket with "foreach($this->callbacks[$priority] as $the_)", and PHP hands that
	 * foreach a copy of the bucket. A third-party callback registered on this same hook, at the
	 * same priority the open bracket runs at (PHP_INT_MIN), *after* that bracket has already been
	 * entered, is therefore unset here and still runs once from the copy the loop is walking. Every
	 * higher priority is re-read on the next do-while iteration and is suppressed correctly, so the
	 * ceiling is exactly that one bucket, exactly that one firing, and only for a callback added
	 * mid-firing - which in practice means a callback that registers itself from inside another
	 * callback on the same hook. Verified against this site's own wp-includes/class-wp-hook.php.
	 * The upgrade path is a different suppression mechanism, not a patch to this one: nothing
	 * WP_Hook exposes can reach into a foreach already in progress. If that single case ever
	 * matters, suppression has to move to something that gates the callbacks rather than removes
	 * them - a filter on the hook's arguments, or refusing the firing outright before do_action.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sHook Hook to suppress for the rest of this firing.
	 * @return void
	 */
	protected function suppress_hook($sHook)
	{
		if(!isset($GLOBALS['wp_filter'][$sHook]) || !($GLOBALS['wp_filter'][$sHook] instanceof WP_Hook))
		{
			return;
		}

		$oHook = $GLOBALS['wp_filter'][$sHook];

		// Snapshotted first: removing entries from $oHook->callbacks while iterating that same
		// array would be mutating the structure being walked.
		$aSnapshot = $oHook->callbacks;

		foreach($aSnapshot as $iPriority => $aBucket)
		{
			if(!is_array($aBucket))
			{
				continue;
			}

			foreach($aBucket as $aEntry)
			{
				if(!isset($aEntry['function']))
				{
					continue;
				}

				// Ours. Left alone regardless of priority.
				if(is_array($aEntry['function']) && isset($aEntry['function'][0]) && $aEntry['function'][0] === $this)
				{
					continue;
				}

				$oHook->remove_filter($sHook, $aEntry['function'], $iPriority);
			}
		}
	}

	/**
	 * Closes the run record after the cron event's callbacks have returned.
	 *
	 * Variadic for the same reason as open_bracket(). Untrusted: $aArgs, only hashed into a lookup
	 * key that must already exist in $this->aScheduled.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed ...$aArgs The event's arguments, keys preserved for named (string-keyed) ones.
	 * @return void
	 */
	public function close_bracket(...$aArgs)
	{
		$sHook = current_filter();
		$sKey  = $sHook.'|'.md5(serialize($aArgs));

		if(!isset($this->aScheduled[$sKey]) || !isset($this->aDepth[$sHook]))
		{
			return;
		}

		$sArgsHash = $this->aScheduled[$sKey]['args_hash'];

		$iDepth = $this->aDepth[$sHook];
		$sSlot  = $sHook.'|'.$iDepth;

		if(!isset($this->aOpen[$sSlot]))
		{
			return;
		}

		$aRun = $this->aOpen[$sSlot];

		unset($this->aOpen[$sSlot]);

		$this->aDepth[$sHook] = $iDepth - 1;

		if($this->aDepth[$sHook] < 1)
		{
			unset($this->aDepth[$sHook]);
		}

		// Restore the actual parent, including when a callback invoked a different cron hook.
		$sParentKey = $aRun['parent_key'];
		$this->sCurrentKey = isset($this->aOpen[$sParentKey]) ? $sParentKey : '';

		// Defence in depth. The open and close guards are symmetric today, so this cannot fire -
		// but if they ever desynchronise, closing this run would stamp another run's timing onto
		// it and leave the real one orphaned at RUNNING, which is worse than not closing it.
		if($aRun['args_hash'] !== $sArgsHash)
		{
			self::release_peak($aRun['peak_mark']);

			return;
		}

		$aError   = self::most_severe_error_from_summary($aRun['errors']);
		$iCbCount = count($aRun['callbacks']);
		$iStatus  = self::resolve_status($iCbCount, $aError['count'] > 0, !empty($aRun['paused']));
		$fNow     = microtime(true);

		$aClose = array(
			'duration' => $fNow - $aRun['started'],
			// The false form, not true: memory_get_peak_usage(true) reports in 2 MB allocator
			// chunks, which is useless at per-event resolution.
			// Peak minus the usage at open: what the callback ADDED, which is the number that
			// distinguishes one event from another. See the note where 'memory' is captured.
			'memory_peak'   => max(0, self::peak_since($aRun['peak_mark']) - (int) $aRun['memory']),
			'queries'       => max(0, $this->query_count() - $aRun['queries']),
			'status'        => $iStatus,
			'error_type'    => $aError['type'],
			'error_count'   => $aError['count'],
			'error_message' => $aError['message'],
		);

		self::release_peak($aRun['peak_mark']);

		// Only when a callback actually said something: the column stays NULL on the common
		// path rather than being written as an empty string on every run.
		if($aRun['context'])
		{
			// The list, not its JSON: close_run() caps it by notes so the stored JSON stays whole.
			$aClose['context'] = $aRun['context'];
		}

		$this->oStore->close_run($aRun['id'], $aClose);

		// No alert is fired from here on purpose. A cleanly closed run is at worst a WARNING,
		// and notices are far too frequent to page anyone about - an alert channel that cries
		// wolf gets muted, which costs the user the fatal alerts too. A callback-less hook is a
		// finding for the Events screen, not for 3am. Fatals are raised in on_shutdown().
		$this->record_hook_state($aRun, $iStatus, $iCbCount, $fNow);
	}

	/**
	 * Updates the per-(hook, args) counters and the latest observed callback set.
	 *
	 * The counters live on cronmon_hooks rather than being derived from cronmon_runs because run
	 * rows are pruned: a daily event would lose its "observed 14 times, 0 callbacks" evidence
	 * long before it accumulated, and that evidence is the whole basis of the orphan verdict.
	 *
	 * Reflection is expensive, so the observed callback set is only re-resolved when its cheap
	 * signature changes. On a stable site that happens once, ever, per event.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aRun      The popped $aOpen entry, including the hooks row read at open.
	 * @param int   $iStatus   Resolved status.
	 * @param int   $iCbCount  Real callback count.
	 * @param float $fNow      Close time.
	 * @return void
	 */
	protected function record_hook_state($aRun, $iStatus, $iCbCount, $fNow)
	{
		$aScheduled = isset($this->aScheduled[$aRun['key']]) ? $this->aScheduled[$aRun['key']] : array();

		$aFields = array(
			'runs_total'   => 1,
			'runs_with_cb' => $iCbCount > 0 ? 1 : 0,
			'runs_failed'  => CRONMON_Store::STATUS_FATAL === $iStatus ? 1 : 0,
			'last_started' => $aRun['started'],
			'interval_secs' => isset($aScheduled['interval']) ? $aScheduled['interval'] : null,
		);

		$sSignature = CRONMON_Attribution::signature($aRun['callbacks']);

		// The row the open bracket already read. Nothing writes to it between open and close, so
		// re-selecting it here was a duplicate query on the path that runs inside the cron lock
		// window this plugin's own Health screen warns about.
		$aState = $aRun['state'];

		if(!is_array($aState) || !isset($aState['callbacks']) || $sSignature !== $this->stored_signature($aState))
		{
			$aFields['callbacks']  = wp_json_encode(array('signature' => $sSignature, 'names' => $aRun['callbacks']));
			$aFields['components'] = wp_json_encode($this->resolve_components($aRun['hook']));
			$aFields['observed_at'] = $fNow;

			// Only when there was a previous set to differ from. A first observation is not a
			// change, and stamping it would date every hook on the site to the day this plugin
			// was installed - which would make the column a lie on exactly the sites where it
			// matters most.
			if(is_array($aState) && isset($aState['callbacks']) && '' !== (string) $aState['callbacks'])
			{
				$aFields['callbacks_changed_at'] = microtime(true);
				// The verdict counts runs under the set now registered, not under one that is gone.
				$aFields['restart_counters']     = true;
			}
		}

		$this->oStore->upsert_hook($aRun['hook'], $aRun['args_hash'], $aFields);
	}

	/**
	 * Reads the callback signature out of a stored hooks row.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aState Row from CRONMON_Store::get_hook_state().
	 * @return string Empty string when there is nothing stored yet.
	 */
	protected function stored_signature($aState)
	{
		if(!isset($aState['callbacks']) || '' === $aState['callbacks'])
		{
			return '';
		}

		$aDecoded = json_decode($aState['callbacks'], true);

		return isset($aDecoded['signature']) ? (string) $aDecoded['signature'] : '';
	}

	/**
	 * Resolves a hook's registered callbacks to the plugins, themes or core files that own them.
	 *
	 * Reads $wp_filter fresh rather than reusing the raw callables the open bracket saw. Two
	 * reasons: holding references to other plugins' objects for the length of a callback keeps
	 * alive whatever they expected to be able to free, and if the callback set really did change
	 * mid-run then the set at close is the more truthful one to record.
	 *
	 * This is the expensive path - it reflects - which is why the caller only reaches it when
	 * the cheap signature changed.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sHook Hook the callbacks are registered on.
	 * @return array Component strings.
	 */
	protected function resolve_components($sHook)
	{
		if(null === $this->oAttribution)
		{
			$this->oAttribution = new CRONMON_Attribution();
		}

		$aResolved = $this->oAttribution->resolve($sHook);

		return isset($aResolved['components']) ? $aResolved['components'] : array();
	}

	/**
	 * Compares this run's gap against the event's own interval and flags drift.
	 *
	 * One comparison at the moment the late run opens, rather than an analysis of a series -
	 * which would need retained rows, and retention deletes them. last_started and interval_secs
	 * both live on cronmon_hooks precisely so this check survives pruning.
	 *
	 * The interval comes from the in-memory registration map where there is one, and from the
	 * stored interval_secs column otherwise. The column is the fallback that makes this work on
	 * the WP-CLI path, where "wp cron event run" fires the hook without wp-cron.php's own
	 * reschedule having filled the map - and it is the reason the column is written at all.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sHook      Hook name.
	 * @param string $sArgsHash  md5(serialize($args)).
	 * @param array  $aScheduled The registration map entry.
	 * @return array|null The hooks row it read, so the caller can reuse it at close.
	 */
	protected function maybe_flag_drift($sHook, $sArgsHash, $aScheduled)
	{
		$aState = $this->oStore->get_hook_state($sHook, $sArgsHash);

		$iInterval = empty($aScheduled['interval'])
			? (int) (is_array($aState) ? ($aState['interval_secs'] ?? 0) : 0)
			: (int) $aScheduled['interval'];

		// A first-ever run has no gap to measure, and inventing one would alert on every newly
		// scheduled event. A single event has no interval to drift from at all.
		if($iInterval < 1 || !is_array($aState) || empty($aState['last_started']))
		{
			return $aState;
		}

		$aDrift = CRONMON_Alerts::detect_drift(microtime(true) - (float) $aState['last_started'], $iInterval);

		if(null === $aDrift)
		{
			return $aState;
		}

		/**
		 * Fires when a scheduled event opens later than its own interval allows for.
		 *
		 * @since 1.0.0
		 *
		 * @param array $aPayload Alert payload; see CRONMON_Alerts for the shape.
		 */
		do_action('cronmon_alert', array(
			'event'      => 'drift',
			'hook'       => $sHook,
			'args_hash'  => $sArgsHash,
			'started_at' => microtime(true),
			'duration'   => null,
			'gap'        => $aDrift['gap'],
			'expected'   => $aDrift['expected'],
			'late_by'    => $aDrift['late_by'],
		));

		return $aState;
	}

	/**
	 * Records a non-fatal PHP error against whichever run is currently open.
	 *
	 * Two things here are deliberate and each one is a bug if changed:
	 *
	 * 1. It never returns TRUE on its own account. Returning true suppresses PHP's own handling,
	 *    which would silence the site's error_log and break other people's debugging. When a
	 *    previous handler existed (Query Monitor installs one) it is called and its verdict is
	 *    returned, so that tool keeps seeing everything it saw before.
	 * 2. It records rather than throwing. Action Scheduler converts errors to exceptions, but it
	 *    owns the try/catch around its own execute(). Core's do_action_ref_array() cannot be
	 *    wrapped, so a throw here would become an uncaught fatal and would take the rest of the
	 *    cron queue down with it.
	 *
	 * It does not call PHP's error-reporting level function, in either direction: the
	 * wordpress.org review rejects that call outright. Instead should_record() decides, from
	 * WP_DEBUG alone, whether this level is one WordPress itself would report - E_ALL when it is
	 * true, otherwise core's own production mask. A level outside that mask is skipped here but
	 * is always still passed to chain_error(), so Query Monitor and any other previous handler
	 * keep seeing it. The handler stays registered for E_ALL (see install_error_handler()) so
	 * that chaining keeps working for every level regardless of this decision.
	 *
	 * @-silenced errors inside the mask are still recorded: PHP calls this handler for them on
	 * every version (PHP 8 only changed what error_reporting() returns inside it), and PHP's own
	 * reporting of them is unaffected either way.
	 *
	 * E_ERROR, E_PARSE and E_COMPILE_ERROR never reach here; those are the shutdown path.
	 *
	 * @since 1.0.0
	 *
	 * @param int    $iErrno   Error level.
	 * @param string $sErrstr  Error message.
	 * @param string $sErrfile File the error was raised in.
	 * @param int    $iErrline Line the error was raised on.
	 * @return mixed The previous handler's result unchanged - PHP's normal handler runs only when it
	 *               is exactly false, so a null from a handler that swallowed the error stays
	 *               swallowed - else false so PHP's normal handler still runs.
	 */
	public function handle_error($iErrno, $sErrstr, $sErrfile = '', $iErrline = 0)
	{
		$bDebug = defined('WP_DEBUG') && WP_DEBUG;

		if('' !== $this->sCurrentKey && isset($this->aOpen[$this->sCurrentKey])
			&& self::should_record($iErrno, $bDebug))
		{
			// Bounded the same way log_context() is capped at 50: a callback that raises one
			// warning per loop iteration must not grow this per-run buffer without limit, or a
			// monitoring plugin becomes the reason the cron request runs out of memory.
			// The error row only ever needs the worst type, the total count and the FIRST message -
			// see most_severe_error_from_summary() - so that running summary is all that is kept
			// here, updated in place, instead of an entry per error.
			$aErrors = $this->aOpen[$this->sCurrentKey]['errors'] + array(
				'count'      => 0,
				'worst_type' => null,
				'worst_rank' => -1,
				'first'      => null,
			);

			$aErrors['count']++;

			// First rather than worst: the first error in a callback is usually the cause and the
			// rest are its consequences.
			if(null === $aErrors['first'])
			{
				$aErrors['first'] = array(
					'message' => $sErrstr,
					'file'    => $sErrfile,
					'line'    => $iErrline,
				);
			}

			$iRank = self::error_severity_rank($iErrno);

			if($iRank > $aErrors['worst_rank'])
			{
				$aErrors['worst_rank'] = $iRank;
				$aErrors['worst_type'] = (int) $iErrno;
			}

			$this->aOpen[$this->sCurrentKey]['errors'] = $aErrors;
		}

		// Every argument PHP passed, not the four named ones: on PHP 7.4 a fifth ($errcontext)
		// arrives, and a previous handler that declares it required throws without it.
		return $this->chain_error(func_get_args());
	}

	/**
	 * Whether WordPress itself would report a given PHP error level.
	 *
	 * With WP_DEBUG true, core leaves every level reporting, so this is E_ALL. With it false,
	 * wp_debug_mode() (wp-includes/load.php) narrows PHP's error-reporting level to a fixed
	 * production mask before any plugin runs, and that mask is reproduced here rather than read
	 * back, since reading it is exactly the call the wordpress.org review forbids.
	 *
	 * @since 1.5.2
	 *
	 * @param int  $iErrno The error level a handler was called with.
	 * @param bool $bDebug Whether WP_DEBUG is on.
	 * @return bool True if that level is one WordPress itself would report.
	 */
	public static function should_record($iErrno, $bDebug)
	{
		if($bDebug)
		{
			return true;
		}

		$iProductionMask = E_CORE_ERROR | E_CORE_WARNING | E_COMPILE_ERROR | E_ERROR | E_WARNING
			| E_PARSE | E_USER_ERROR | E_USER_WARNING | E_RECOVERABLE_ERROR;

		return 0 !== ((int) $iErrno & $iProductionMask);
	}

	/**
	 * Hands the error to whichever handler was installed before ours, or declines it.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aArgs Exactly what PHP passed to handle_error().
	 * @return mixed Whatever the previous handler returned, uncast, or false when there was none.
	 *               Only false lets PHP's own handler run on, which is how the site keeps its
	 *               debug.log - and a previous handler's null must stay null, not become false.
	 */
	protected function chain_error($aArgs)
	{
		if(is_callable($this->mPrevHandler))
		{
			return call_user_func_array($this->mPrevHandler, $aArgs);
		}

		return false;
	}

	/**
	 * Installs the request-scoped error handler exactly once.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	protected function install_error_handler()
	{
		if($this->bHandlerInstalled)
		{
			return;
		}

		$this->bHandlerInstalled = true;

		// Keep the return value. Query Monitor installs its own handler to collect PHP errors,
		// and replacing it without chaining silently blinds that tool for the whole cron request.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- not debug code: attributing PHP errors to the cron callback that raised them is this plugin's core feature. The handler chains to $this->mPrevHandler and returns that handler's own verdict unchanged, or false when there is none, so it never suppresses PHP's own reporting on its own account, and restore_error_handler() puts the previous handler back on 'shutdown'.
		$this->mPrevHandler = set_error_handler(array($this, 'handle_error'));
	}

	/**
	 * Classifies every run still open, reconciles the due set, and restores the error handler.
	 *
	 * Uses add_action('shutdown') rather than register_shutdown_function(): core registers its
	 * own fatal handler first in wp-settings.php and does not exit(), so do_action('shutdown')
	 * still fires and error_get_last() is still populated. Using the action also means not
	 * fighting core's ordering, and it keeps working when WP_DISABLE_FATAL_ERROR_HANDLER has
	 * removed core's handler entirely.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function on_shutdown()
	{
		$this->restore_error_handler();

		if(!$this->bRegistered)
		{
			return;
		}

		$aFatal = error_get_last();
		$bFatal = (null !== $aFatal && (int) $aFatal['type'] & self::fatal_types());

		foreach($this->aOpen as $sSlot => $aRun)
		{
			// A run still open at shutdown either died in its callback, had its close bracket
			// removed by a hook pauser calling remove_all_actions(), or had a callback that
			// called exit. The presence of a fatal separates the first from the rest.
			$iStatus = $bFatal ? CRONMON_Store::STATUS_FATAL : CRONMON_Store::STATUS_INTERRUPTED;

			$aFields = array('status' => $iStatus);

			if($bFatal)
			{
				$aFields['error_type']    = (int) $aFatal['type'];
				$aFields['error_count']   = 1;
				$aFields['error_message'] = $aFatal['message'].' in '.$aFatal['file'].':'.$aFatal['line'];
			}

			$this->oStore->close_run($aRun['id'], $aFields);

			$this->oStore->upsert_hook($aRun['hook'], $aRun['args_hash'], array(
				'runs_total'   => 1,
				// Deliberately NOT bumped for an interrupted run. WP Crontrol's pauser is itself
				// a registered callback, so a paused hook would otherwise count as "observed
				// with callbacks" and earn a false "cron-only, do not delete" verdict.
				'runs_failed'  => $bFatal ? 1 : 0,
				'last_started' => $aRun['started'],
			));

			if($bFatal)
			{
				/** This action is documented in inc/recorder/class--recorder.php */
				do_action('cronmon_alert', array(
					'event'      => 'fatal',
					'hook'       => $aRun['hook'],
					'args_hash'  => $aRun['args_hash'],
					'started_at' => $aRun['started'],
					'duration'   => microtime(true) - $aRun['started'],
					'message'    => $aFields['error_message'],
				));
			}

			unset($this->aOpen[$sSlot]);
		}

		$this->reconcile_due_set();
	}

	/**
	 * Writes STARVED rows for events that were due in this request and never opened here.
	 *
	 * Only when at least one run actually opened. wp-cron.php takes the due-set snapshot first,
	 * then checks the lock and returns if another process holds it - and 'shutdown' still fires. A request that ran nothing was a lock LOSER, not a starver, and
	 * writing the whole due set as STARVED there would invent a starvation event on every
	 * concurrent cron hit. The real case is a request that opened one slow run and then lost
	 * the lock.
	 *
	 * What STARVED means matters too, and it is narrower than it sounds: the events are still in
	 * the cron option, because core unschedules one at a time, so the process that takes the
	 * lock will normally run them. STARVED is "deferred to another process", and the Health
	 * screen resolves each one against a later run of the same event before saying anything.
	 *
	 * Bounded on both axes, because the site this plugin exists to diagnose is the one with the
	 * runaway scheduler: at most STARVED_MAX rows, written by one multi-row INSERT rather than by
	 * an INSERT and an UPDATE per event, in a request that has usually just lost the cron lock.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	protected function reconcile_due_set()
	{
		if($this->iOpenedCount < 1 || !$this->aDueSet)
		{
			return;
		}

		$sRequestId = $this->request_id();

		// The table says what got a row; aFired says what actually fired. They differ only when
		// an INSERT failed, and only the union avoids calling that starvation. aFired's counts win
		// over the table's flags (true counts as one firing).
		$aRan = $this->aFired + $this->oStore->get_run_keys_by_request($sRequestId);

		$aRows     = array();
		$iOverflow = 0;

		foreach($this->aDueSet as $aDue)
		{
			// N-26: array('x') and array(1 => 'x') on one hook both fire as array('x') and are both
			// recorded under the hash of whichever cron order registered first, so which of the
			// two ran cannot be told. Each firing therefore covers exactly one due event: its own
			// hash first, then the hash its firing is recorded under (row_hashes on its own
			// registration entry, set only for such an event). Core runs them in the same cron
			// order the due set follows, so when only one fired it is the earlier one, and the
			// later one is still STARVED.
			$sStoredHook = CRONMON_Store::stored_hook($aDue['hook']);
			$bRan        = false;

			foreach($this->aScheduled[$aDue['hook'].'|'.$aDue['args_hash']]['row_hashes'] ?? array($aDue['args_hash']) as $sRowHash)
			{
				$sRanKey = $sStoredHook.'|'.$sRowHash;

				if(!empty($aRan[$sRanKey]))
				{
					$aRan[$sRanKey] = (int) $aRan[$sRanKey] - 1;
					$bRan           = true;

					break;
				}
			}

			if($bRan)
			{
				continue;
			}

			if(count($aRows) >= self::STARVED_MAX)
			{
				$iOverflow++;

				continue;
			}

			$aRows[] = array(
				'request_id'   => $sRequestId,
				'hook'         => $aDue['hook'],
				'args_hash'    => $aDue['args_hash'],
				'scheduled_at' => $aDue['timestamp'],
				'started_at'   => microtime(true),
			);
		}

		if($iOverflow > 0)
		{
			// One synthetic row so that anyone reading the table can tell the list was truncated
			// rather than complete. Without it a capped storm looks like a 500-event starvation,
			// which is a different and much less alarming finding than the real one. The count
			// travels in args_hash as plain digits, because the row has nowhere else to put a
			// number; char(32) holds them as it holds Action Scheduler's action ids, and
			// CRONMON_Inspector::starvation_report() reads it back as the overflow figure.
			$aRows[] = array(
				'request_id'   => $sRequestId,
				'hook'         => CRONMON_Store::STARVED_OVERFLOW_HOOK,
				'args_hash'    => (string) $iOverflow,
				'scheduled_at' => 0,
				'started_at'   => microtime(true),
			);
		}

		if($aRows)
		{
			$this->oStore->insert_starved_batch($aRows);
		}
	}

	/**
	 * Pops our error handler, once.
	 *
	 * The restore_error_handler() call removes the TOP handler, which is ours only if nothing was
	 * installed after us. At shutdown that is a harmless imprecision - the chaining in
	 * handle_error() is what actually protects other tools, not this call.
	 *
	 * @since 1.5.1
	 *
	 * @return void
	 */
	protected function restore_error_handler()
	{
		if(!$this->bHandlerInstalled || $this->bHandlerRestored)
		{
			return;
		}

		$this->bHandlerRestored = true;
		restore_error_handler();
	}

	/**
	 * The identity of this cron request.
	 *
	 * Prefers WordPress's own cron lock key, because that makes the lock-handover delay a
	 * subtraction rather than a guess: two request ids that are both lock keys are both
	 * sprintf('%.22F', microtime(true)) strings, so B minus A is exactly how long the next cron
	 * process took to pick up the work the slow one left behind.
	 *
	 * Three sources, because no single one covers every path:
	 *
	 * - $GLOBALS['doing_wp_cron'] when wp-cron.php was hit directly, where it runs at file scope
	 *   and its locals ARE globals.
	 * - $_GET['doing_wp_cron'] on the loopback path spawn_cron() creates.
	 * - the doing_cron transient under ALTERNATE_WP_CRON, where spawn_cron() require_once's
	 *   wp-cron.php from INSIDE the function - so $doing_wp_cron there is a function local and
	 *   never reaches $GLOBALS at all. Verified in wp-includes/cron.php.
	 *
	 * Validated in every case, and none of the three is trusted. Inside wp-cron.php the global is
	 * copied from $_GET before its lock check, so it can still be arbitrary request input. The
	 * $_GET branch is reached only OUTSIDE wp-cron.php (inside it the global is always set), where
	 * nothing in core has looked at the value at all.
	 *
	 * @since 1.5.1
	 *
	 * @return string The sanitised lock key, memoised on the instance. Never empty: when none of
	 *                the three sources has one, current_request_id() substitutes a random id so
	 *                rows still group by request, they just cannot be compared across requests.
	 */
	protected function request_id()
	{
		if('' === $this->sRequestId)
		{
			$this->sRequestId = self::current_request_id();
		}

		return $this->sRequestId;
	}

	/**
	 * The cron lock key for this request, resolved once and cached.
	 *
	 * Static so the Action Scheduler recorder groups its rows under the same request id as the
	 * WP-Cron recorder does - an Action Scheduler queue run usually happens inside a cron
	 * request, and having the two disagree about which request they were part of would make the
	 * Run History screen unreadable at exactly the moment it matters.
	 *
	 * @since 1.0.0
	 *
	 * @return string The lock key when this is a cron request, otherwise unlocked_request_id()'s
	 *                random id - the WP-CLI case, which takes no lock and so starves nothing.
	 */
	public static function current_request_id()
	{
		static $sCached = '';

		if('' !== $sCached)
		{
			return $sCached;
		}

		$sId = '';

		if(isset($GLOBALS['doing_wp_cron']))
		{
			$sId = self::sanitize_request_id($GLOBALS['doing_wp_cron']);
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- core's cron lock key parameter, not this plugin's form input, so there is no nonce to check. It is read only to label the request. This branch runs only outside wp-cron.php, so nothing in core has validated it: it is untrusted, and sanitize_request_id() below rejects anything not shaped like a lock key.
		if('' === $sId && isset($_GET['doing_wp_cron']))
		{
			// Untrusted request input: sanitized by sanitize_text_field() in this statement, then
			// sanitize_request_id() returns '' unless it is exactly core's lock-key shape.
			// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- same reasoning as the isset() above.
			$sId = self::sanitize_request_id(sanitize_text_field(wp_unslash($_GET['doing_wp_cron'])));
		}

		if('' === $sId)
		{
			// The transient is only this request's own lock while this request is cron. Under
			// WP-CLI (which defines DOING_CRON for "wp cron event run") or an Action Scheduler
			// async request it is another process's lock key, or a dead request's.
			$bCron = wp_doing_cron() && !(defined('WP_CLI') && WP_CLI);
			$sId   = self::unlocked_request_id($bCron ? get_transient('doing_cron') : false, $bCron, uniqid('', true));
		}

		$sCached = $sId;

		return $sCached;
	}

	/**
	 * The callback names registered on a hook, excluding this plugin's own brackets.
	 *
	 * Counted by identity rather than by assuming two, because a hook pauser may already have
	 * removed the close bracket by the time the open bracket runs.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sHook Hook name.
	 * @return array Callback name strings.
	 */
	protected function observed_callbacks($sHook)
	{
		if(!isset($GLOBALS['wp_filter'][$sHook]) || !isset($GLOBALS['wp_filter'][$sHook]->callbacks))
		{
			return array();
		}

		$aNames = array();

		foreach($GLOBALS['wp_filter'][$sHook]->callbacks as $aBucket)
		{
			if(!is_array($aBucket))
			{
				continue;
			}

			foreach($aBucket as $aEntry)
			{
				if(!isset($aEntry['function']))
				{
					continue;
				}

				if(is_array($aEntry['function']) && isset($aEntry['function'][0]) && $aEntry['function'][0] === $this)
				{
					continue;
				}

				$aNames[] = CRONMON_Attribution::callback_name($aEntry['function']);
			}
		}

		return $aNames;
	}

	/**
	 * The current query counter, or 0 when $wpdb is not available.
	 *
	 * @since 1.5.1
	 *
	 * @return int $wpdb->num_queries as it stands right now. Read once at open and once at close;
	 *             the difference is what the callback cost. Not gated on SAVEQUERIES: that constant
	 *             controls whether the query *text* is kept, and the counter runs regardless.
	 */
	protected function query_count()
	{
		return isset($GLOBALS['wpdb']) ? (int) $GLOBALS['wpdb']->num_queries : 0;
	}

	/**
	 * The error levels that mean the request is over.
	 *
	 * E_STRICT is deliberately absent and E_USER_ERROR present: a callback calling trigger_error()
	 * at E_USER_ERROR level ends the request just as surely as an undefined function does.
	 *
	 * @since 1.0.0
	 *
	 * @return int Bitmask.
	 */
	public static function fatal_types()
	{
		return E_ERROR | E_PARSE | E_CORE_ERROR | E_COMPILE_ERROR | E_USER_ERROR | E_RECOVERABLE_ERROR;
	}

	/**
	 * Ranks a PHP error level by how much it matters, highest first.
	 *
	 * Numeric order will not do: E_ERROR is 1 and E_DEPRECATED is 8192, so sorting by the
	 * constant would call a deprecation notice the most serious thing that happened.
	 *
	 * @since 1.0.0
	 *
	 * @param int $iErrno A PHP error level.
	 * @return int Higher is more severe. 0 for anything unrecognised.
	 */
	public static function error_severity_rank($iErrno)
	{
		$aRanks = array(
			E_ERROR             => 100,
			E_CORE_ERROR        => 95,
			E_COMPILE_ERROR     => 95,
			E_PARSE             => 95,
			E_USER_ERROR        => 90,
			E_RECOVERABLE_ERROR => 85,
			E_WARNING           => 70,
			E_CORE_WARNING      => 68,
			E_COMPILE_WARNING   => 68,
			E_USER_WARNING      => 65,
			E_NOTICE            => 50,
			E_USER_NOTICE       => 45,
			E_DEPRECATED        => 30,
			E_USER_DEPRECATED   => 25,
			// E_STRICT, referenced by value because the constant itself is deprecated in
			// PHP 8.4 and naming it would raise the very kind of notice this plugin reports.
			2048                => 20,
		);

		$iErrno = (int) $iErrno;

		return isset($aRanks[$iErrno]) ? $aRanks[$iErrno] : 0;
	}

	/**
	 * Reduces the bounded running summary handle_error() builds to the one row the schema holds.
	 *
	 * One row cannot carry a hundred warnings, and a child table for them would double the write
	 * cost of the common case to serve the rare one. Instead: the highest severity seen, how many
	 * there were, and the FIRST message - first rather than worst, because the first error in a
	 * callback is usually the cause and the rest are its consequences. This reads the three facts
	 * open_bracket()/handle_error() already kept: the running worst type, the running count, and
	 * the first error's own message/file/line.
	 *
	 * @since 1.5.4
	 *
	 * @param array $aSummary array('count', 'worst_type', 'first') as built by handle_error().
	 * @return array array('type' => int|null, 'count' => int, 'message' => string)
	 */
	public static function most_severe_error_from_summary($aSummary)
	{
		if(!is_array($aSummary) || empty($aSummary['count']))
		{
			return array('type' => null, 'count' => 0, 'message' => '');
		}

		$aFirst = isset($aSummary['first']) && is_array($aSummary['first']) ? $aSummary['first'] : array();

		return array(
			'type'    => isset($aSummary['worst_type']) ? $aSummary['worst_type'] : null,
			'count'   => (int) $aSummary['count'],
			'message' => self::format_error_message($aFirst),
		);
	}

	/**
	 * Formats the message column most_severe_error_from_summary() writes: the error's own
	 * message, with file and line appended when there is a file.
	 *
	 * @since 1.5.4
	 *
	 * @param array $aFirst array('message', 'file', 'line') for a single error entry.
	 * @return string
	 */
	protected static function format_error_message($aFirst)
	{
		$sMessage = isset($aFirst['message']) ? (string) $aFirst['message'] : '';

		if(isset($aFirst['file']) && '' !== $aFirst['file'])
		{
			$sMessage .= ' in '.$aFirst['file'].':'.(isset($aFirst['line']) ? $aFirst['line'] : 0);
		}

		return $sMessage;
	}

	/**
	 * The status a run gets once its callbacks have run, or been suppressed.
	 *
	 * Extracted out of close_bracket() (where it was a direct call to this same logic under the
	 * name classify_status()) so it can be asserted in isolation, and extended with the paused
	 * case that classify_status() had no way to express. Order matters and is deliberately
	 * fixed, highest priority first:
	 *
	 * 1. PAUSED - nothing that ran can have run, so this outranks every other signal including
	 *    an error count. A paused hook still has real callbacks registered; it is not the same
	 *    finding as NO_CALLBACK.
	 * 2. NO_CALLBACK - a hook with no callbacks cannot have raised a warning of its own, and
	 *    NO_CALLBACK is the more useful finding of the two. Unchanged from 1.0.
	 * 3. WARNING - unchanged from 1.0.
	 * 4. OK - unchanged from 1.0.
	 *
	 * @since 1.0.0 as classify_status($iCallbackCount, $iErrorCount).
	 * @since 1.1.0 renamed resolve_status(), $iErrorCount replaced by $bHasError, $bPaused added.
	 *
	 * @param int  $iCallbackCount Real callbacks that were registered.
	 * @param bool $bHasError      Whether any error was recorded during the run.
	 * @param bool $bPaused        Whether this plugin suppressed the hook's callbacks this firing.
	 * @return int One of the CRONMON_Store::STATUS_* constants.
	 */
	public static function resolve_status($iCallbackCount, $bHasError, $bPaused = false)
	{
		if($bPaused)
		{
			return CRONMON_Store::STATUS_PAUSED;
		}

		if((int) $iCallbackCount === 0)
		{
			return CRONMON_Store::STATUS_NO_CALLBACK;
		}

		if($bHasError)
		{
			return CRONMON_Store::STATUS_WARNING;
		}

		return CRONMON_Store::STATUS_OK;
	}

	/**
	 * The request id when neither $GLOBALS nor $_GET carried a lock key.
	 *
	 * The doing_cron transient only in a cron request, else a random id prefixed so it is never
	 * numeric: the Health screen subtracts numeric ids as lock-key timestamps, and a bare md5 such
	 * as "7e91..." reads as 7e91 seconds. 36 characters, inside the varchar(40) column.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed  $mTransient The doing_cron transient, or false when it was not read.
	 * @param bool   $bCron      Whether this request is cron and not WP-CLI.
	 * @param string $sEntropy   Unique per request, ie uniqid('', true).
	 * @return string The lock key, or 'req-' followed by an md5.
	 */
	public static function unlocked_request_id($mTransient, $bCron, $sEntropy)
	{
		$sId = $bCron ? self::sanitize_request_id($mTransient) : '';

		return '' !== $sId ? $sId : 'req-'.md5((string) $sEntropy);
	}

	/**
	 * Accepts a cron lock key only in the exact shape core creates, and rejects anything else.
	 *
	 * Core makes the key with sprintf('%.22F', microtime(true)): digits, one dot, digits. A value
	 * of any other shape did not come from core and is not a lock key, so it is refused outright
	 * rather than corrected - stripping it down to its digits would invent an id nobody issued.
	 *
	 * Untrusted: $mRaw may be raw request input ($_GET / $GLOBALS['doing_wp_cron']) or a
	 * transient. Stopped by: is_scalar(), an anchored safelist regex (\z, so no trailing newline),
	 * and a length cap at the varchar(40) column - over-long is rejected, never truncated.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mRaw Whatever was found.
	 * @return string The key unchanged, or '' when it is not a lock key.
	 */
	public static function sanitize_request_id($mRaw)
	{
		if(!is_scalar($mRaw))
		{
			return '';
		}

		$sRaw = (string) $mRaw;

		if(40 < strlen($sRaw) || 1 !== preg_match('/^\d{1,20}\.\d{1,22}\z/', $sRaw))
		{
			return '';
		}

		return $sRaw;
	}

	/**
	 * Which mechanism is running cron on this site.
	 *
	 * Surfaced on the Health screen so a site whose cron is driven by WP-CLI shows that, rather
	 * than leaving the user to wonder why the numbers look the way they do.
	 *
	 * @since 1.0.0
	 *
	 * @return string One of 'cli', 'alternate', 'normal'.
	 */
	public static function runner()
	{
		if(defined('WP_CLI') && WP_CLI)
		{
			return 'cli';
		}

		if(defined('ALTERNATE_WP_CRON') && ALTERNATE_WP_CRON)
		{
			return 'alternate';
		}

		return 'normal';
	}
}
