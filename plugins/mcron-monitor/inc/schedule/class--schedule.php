<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Pins a recurring event to a time of day in the site's timezone, and keeps it there across
 * daylight-saving changes.
 *
 * WP-Cron is interval-based: a "daily" event runs 86,400 seconds after its last run, which is
 * the same wall-clock time only until the clocks change. After that, the 03:00 report runs at
 * 02:00 or 04:00 for the next six months, and "Summer Time changes execution time of cron jobs"
 * is a perennial support thread. Core has no fix because core has no notion of local time in
 * its scheduler at all.
 *
 * This class hooks pre_reschedule_event - the moment core is about to compute "timestamp plus
 * interval" for a recurring event - and, for events the site owner has pinned, computes the next
 * occurrence in local wall-clock time instead. Returning non-null from that filter short-circuits
 * core entirely, so this class schedules the event itself and hands back the result.
 *
 * Only whole-day intervals can be pinned. "Every 12 hours at 03:00" is a contradiction, and
 * hourly events have no time of day to pin to. The Events screen offers the action only where
 * is_pinnable() says so.
 *
 * Scope: this class owns the pinned_time column's meaning, the wall-clock arithmetic, the
 * pre_reschedule_event filter and the pin/unpin operations. It does not render, and the store
 * owns the column's storage.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Schedule
{
	/** @var CRONMON_Store */
	protected $oStore;

	/**
	 * Pinned events for this request, "hook|args_hash" => "HH:MM". Loaded once, on first use.
	 *
	 * Static, not per instance: the instance hooked to pre_reschedule_event and the instance an
	 * admin action pins through must agree, or an unpin made in one is invisible to the other
	 * for the rest of the request. Every write path resets it.
	 *
	 * @var array|null
	 */
	protected static $aPinned = null;

	/**
	 * Stores the store this class reads pinned times from and writes them back to.
	 *
	 * Registers no hooks itself: pin_reschedule() is attached to pre_reschedule_event by
	 * CRONMON_Boot::register(), since 1.4.0, which is where the wiring lives now.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Store $oStore Owner of the hooks table.
	 * @return void
	 */
	public function __construct($oStore)
	{
		$this->oStore = $oStore;
	}

	/**
	 * Whether an interval has a time of day to pin to.
	 *
	 * Pure. Whole days only: a pinned "twice daily" event would run at 03:00 and 03:00.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $iInterval Seconds between runs.
	 * @return bool True only for a whole number of days. This gates both the pin form and the
	 *              rescheduler, so the two can never disagree about what is pinnable.
	 */
	public static function is_pinnable($iInterval)
	{
		$iInterval = (int) $iInterval;

		return $iInterval >= DAY_IN_SECONDS && 0 === $iInterval % DAY_IN_SECONDS;
	}

	/**
	 * Whether one event on the Events screen can be pinned.
	 *
	 * Pure. A recurring event whose schedule is a usable name and whose interval is_pinnable().
	 * N-15b: a corrupt cron option can hold an array or object as the schedule, which passes
	 * empty() and is then a TypeError as an array offset; the same test column_schedule() uses
	 * keeps such an event from ever offering, or rendering, a pin form.
	 *
	 * @since 2.0.0
	 *
	 * @param array $aItem One decorated event: schedule and interval.
	 * @return bool True only when the pin link and pin form may be shown.
	 */
	public static function is_pinnable_event($aItem)
	{
		return self::is_schedule_name($aItem['schedule'] ?? false) && self::is_pinnable($aItem['interval'] ?? 0);
	}

	/**
	 * Whether a cron entry's schedule is a usable schedule name.
	 *
	 * Pure. The cron option is written by any plugin, so a schedule can be an array or object,
	 * which passes empty() and is then an "Array to string" notice or an Error at a (string) cast.
	 * Every reader that casts a schedule asks this first (N-15b, N-23, N-32).
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mSchedule The schedule value of one cron entry.
	 * @return bool True for a non-empty string or int; false for a one-time event and anything else.
	 */
	public static function is_schedule_name($mSchedule)
	{
		return !empty($mSchedule) && (is_string($mSchedule) || is_int($mSchedule));
	}

	/**
	 * Validates a time-of-day string to exactly "HH:MM", 24-hour.
	 *
	 * Pure. A safelist shape rather than a sanitiser: anything that is not two digits, a colon
	 * and two digits within range is refused outright, because "the nearest legal value" to a
	 * malformed time is a guess that would then run somebody's job at the wrong hour.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $sInput Whatever the form submitted.
	 * @return string "HH:MM", or '' when invalid.
	 */
	public static function parse_time($sInput)
	{
		if(!is_scalar($sInput))
		{
			return '';
		}

		$sInput = trim((string) $sInput);

		if(!preg_match('/^([01][0-9]|2[0-3]):([0-5][0-9])$/', $sInput))
		{
			return '';
		}

		return $sInput;
	}

	/**
	 * The first run after "now" at the pinned time, in local wall-clock terms.
	 *
	 * Pure. Used when a pin is first applied: today at HH:MM if that is still ahead, otherwise
	 * tomorrow at HH:MM. The step is always one day here regardless of the interval - the user
	 * asked for "at 03:00", and making them wait a week for the first one would be perverse.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sTime     "HH:MM".
	 * @param int    $iNow      Unix time.
	 * @param string $sTimezone A PHP timezone identifier, e.g. "Europe/Copenhagen".
	 * @return int Unix time of the first pinned run.
	 */
	public static function first_pinned_run($sTime, $iNow, $sTimezone)
	{
		$oTz  = self::timezone($sTimezone);
		$aHm  = explode(':', $sTime);
		$oNow = (new DateTimeImmutable('@'.(int) $iNow))->setTimezone($oTz);

		$oCandidate = $oNow->setTime((int) $aHm[0], (int) $aHm[1], 0);

		if($oCandidate->getTimestamp() <= (int) $iNow)
		{
			$oCandidate = $oCandidate->modify('+1 day');
		}

		return $oCandidate->getTimestamp();
	}

	/**
	 * The next run after an anchor run, N days later at the pinned time, skipping forward past
	 * "now" in whole steps if the anchor is stale.
	 *
	 * Pure, and the heart of the class. The arithmetic is done on a DateTimeImmutable in the
	 * site's timezone with modify('+N day'), which advances the calendar date and keeps the
	 * wall-clock time - so a 03:00 event stays at 03:00 through a DST change, where core's
	 * "timestamp + 86400" would land it at 02:00 or 04:00.
	 *
	 * When the pinned time does not exist on a given day - the one-hour spring-forward gap - PHP
	 * does not roll it forward to the next valid minute: it SHIFTS it by the DST offset. Verified
	 * for Europe/Copenhagen on 2026-03-29, where a pin at 02:30 yields 03:30, not 03:00. Because
	 * the anchor for the following day's computation is that shifted run, the event stays at
	 * 03:30 for one more cycle and then self-corrects. Twice a year, for a pin inside a
	 * one-hour window, an hour late for two runs - which is the least bad of the answers
	 * available, and is why this is documented rather than worked around.
	 *
	 * The catch-up loop mirrors what core does for a missed recurring event: if the computed
	 * next run is already in the past, keep stepping by the interval until it is not, so a site
	 * that was down for a week does not fire the same event seven times to make up for it.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sTime     "HH:MM".
	 * @param int    $iDays     Interval in whole days.
	 * @param int    $iAnchor   Unix time of the run just completed.
	 * @param int    $iNow      Unix time.
	 * @param string $sTimezone A PHP timezone identifier.
	 * @return int Unix time of the next pinned run.
	 */
	public static function next_pinned_run($sTime, $iDays, $iAnchor, $iNow, $sTimezone)
	{
		$oTz   = self::timezone($sTimezone);
		$aHm   = explode(':', $sTime);
		$iDays = max(1, (int) $iDays);

		$oNext = (new DateTimeImmutable('@'.(int) $iAnchor))
			->setTimezone($oTz)
			->setTime((int) $aHm[0], (int) $aHm[1], 0)
			->modify('+'.$iDays.' day');

		// Bounded: a pathological anchor decades in the past would otherwise loop for a long time
		// one day at a time. 1,000 steps covers nearly three years of daily catch-up; past that
		// the anchor is nonsense and "tomorrow at HH:MM" is the right answer.
		$iGuard = 0;

		while($oNext->getTimestamp() <= (int) $iNow && $iGuard < 1000)
		{
			$oNext = $oNext->modify('+'.$iDays.' day');
			$iGuard++;
		}

		if($oNext->getTimestamp() <= (int) $iNow)
		{
			return self::first_pinned_run($sTime, $iNow, $sTimezone);
		}

		return $oNext->getTimestamp();
	}

	/**
	 * Replaces core's "timestamp + interval" with the pinned wall-clock time, for pinned events.
	 *
	 * Runs on every recurring reschedule during a cron request. The pinned set is loaded once
	 * per request, so an unpinned site pays one indexed query and a hash lookup per event.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed  $mPre     Short-circuit value; null means core proceeds.
	 * @param object $oEvent   hook, timestamp, schedule, args, interval.
	 * @param mixed  $bWpError Whether the caller wants a WP_Error on failure.
	 * @return mixed $mPre untouched, or the result of scheduling the event ourselves.
	 */
	public function pin_reschedule($mPre, $oEvent, $bWpError)
	{
		// Another plugin is already replacing the scheduler. Do not fight it. N-32: a schedule that
		// is not a name (an array or object from a corrupt cron option) is left to core, uncast.
		if(null !== $mPre || !is_object($oEvent) || !self::is_schedule_name($oEvent->schedule ?? false))
		{
			return $mPre;
		}

		$sTime = $this->pinned_time((string) $oEvent->hook, md5(serialize(is_array($oEvent->args ?? null) ? $oEvent->args : array())));

		if('' === $sTime || !self::is_pinnable($oEvent->interval ?? 0))
		{
			return $mPre;
		}

		// Revalidated on the way out of the database, not only on the way in. next_pinned_run()
		// explodes on ':' and indexes [1] with no check of its own, so a hand-edited or corrupted
		// pinned_time would raise "Undefined array key 1" inside a cron request and schedule the
		// job on the hour. Refusing the pin hands the event back to core's own cadence.
		if('' === self::parse_time($sTime))
		{
			return $mPre;
		}

		$iNext = self::next_pinned_run(
			$sTime,
			(int) ((int) $oEvent->interval / DAY_IN_SECONDS),
			(int) $oEvent->timestamp,
			time(),
			wp_timezone()->getName()
		);

		$mResult = wp_schedule_event($iNext, (string) $oEvent->schedule, (string) $oEvent->hook, $oEvent->args, (bool) $bWpError);

		// A non-null return short-circuits core's own reschedule entirely - core checks only
		// "is the filter result still null", not whether we succeeded. If wp_schedule_event() came
		// back false or a WP_Error here (this plugin's own duplicate guard can do that outside cron
		// and WP-CLI requests), returning that failure would leave the event neither rescheduled by
		// us nor by core, so a pinned recurring event would silently stop recurring forever. Handing
		// back $mPre - null, ordinarily - is the only way to let core carry out its own
		// interval-based reschedule instead. The event then keeps recurring, only losing its pinned
		// time for this one cycle, which is a far better failure than one that never runs again.
		if(false === $mResult || is_wp_error($mResult))
		{
			return $mPre;
		}

		return $mResult;
	}

	/**
	 * Pins one scheduled event to a time of day and moves its next run there immediately.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)).
	 * @param string $sTime     "HH:MM", already validated by parse_time().
	 * @param int    $iTimestamp Timestamp of the selected occurrence.
	 * @return true|WP_Error True once the pin is stored and the event moved. A WP_Error when the
	 *                       event is not in the cron option, core refused the reschedule, or the
	 *                       pin itself could not be stored.
	 */
	public function pin($sHook, $sArgsHash, $sTime, $iTimestamp)
	{
		$aEvent = $this->find_event($sHook, $sArgsHash, $iTimestamp);

		if(null === $aEvent)
		{
			return new WP_Error('cronmon_pin_not_found', __('That event is no longer in the cron option.', 'mcron-monitor'));
		}

		if(!self::is_pinnable($aEvent['interval']))
		{
			return new WP_Error('cronmon_pin_interval', __('Only events that recur every whole number of days can be pinned to a time of day.', 'mcron-monitor'));
		}

		$iNext = self::first_pinned_run($sTime, time(), wp_timezone()->getName());

		// Unschedule first, then schedule. The other order would trip this plugin's own
		// duplicate guard on the event, if the site owner has it switched on.
		$mResult = wp_unschedule_event($aEvent['timestamp'], $sHook, $aEvent['args'], true);

		if(is_wp_error($mResult))
		{
			return $mResult;
		}

		$mResult = wp_schedule_event($iNext, $aEvent['schedule'], $sHook, $aEvent['args'], true);

		if(is_wp_error($mResult))
		{
			// Put the original occurrence back, as CRONMON_Control::edit_event() does, so a
			// refused move cannot stop the event for good. find_event() only returns recurring
			// events, so there is no single-event branch here.
			$mRestored = wp_schedule_event($aEvent['timestamp'], $aEvent['schedule'], $sHook, $aEvent['args'], true);

			if(is_wp_error($mRestored) || false === $mRestored)
			{
				return new WP_Error(
					'cronmon_pin_restore_failed',
					sprintf(
						/* translators: 1: reason the pin was refused, 2: hook name that could not be restored. */
						__('The pin failed (%1$s) and the original event for "%2$s" could not be restored either. Reschedule it manually.', 'mcron-monitor'),
						$mResult->get_error_message(),
						$sHook
					)
				);
			}

			return $mResult;
		}

		// Stored only once the event has moved, so a refused move never leaves a pin recorded
		// against an event still running at its old time.
		$bStored       = $this->oStore->set_pinned_time($sHook, $sArgsHash, $sTime);
		self::$aPinned = null;

		if(false === $bStored)
		{
			return new WP_Error('cronmon_pin_store_failed', __('The event was moved to the new time, but the pin could not be saved, so it will drift again. Try pinning it again.', 'mcron-monitor'));
		}

		return true;
	}

	/**
	 * Removes the pin. The event keeps its current next-run time and returns to core's cadence.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)).
	 * @return bool False when the store could not clear the pin.
	 */
	public function unpin($sHook, $sArgsHash)
	{
		$bStored       = $this->oStore->set_pinned_time($sHook, $sArgsHash, null);
		self::$aPinned = null;

		return false !== $bStored;
	}

	/**
	 * The pinned time for one event, or '' when it is not pinned.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)).
	 * @return string "HH:MM" in the site timezone, or '' when this event is not pinned. Served
	 *                from the static map, so a screen listing every event still costs one query.
	 */
	public function pinned_time($sHook, $sArgsHash)
	{
		if(null === self::$aPinned)
		{
			self::$aPinned = $this->oStore->get_pinned_hooks();
		}

		// Keyed by the stored hook, which is cut at 191 bytes; look up by the same form.
		$sKey = CRONMON_Store::stored_hook($sHook).'|'.$sArgsHash;

		return isset(self::$aPinned[$sKey]) ? (string) self::$aPinned[$sKey] : '';
	}

	/**
	 * Locates the selected recurring event in the cron option.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)).
	 * @param int    $iTimestamp Timestamp of the selected occurrence.
	 * @return array|null timestamp, schedule, args, interval - or null when absent, a one-time
	 *                    event (schedule false), or a schedule that is not a name.
	 */
	protected function find_event($sHook, $sArgsHash, $iTimestamp)
	{
		$aCron = _get_cron_array();
		$aLeaf = $aCron[$iTimestamp][$sHook][$sArgsHash] ?? null;

		// Untrusted: the cron option is written by any plugin, so the schedule can be an array or
		// object. N-23: is_schedule_name() runs before the cast, so such a leaf is refused here
		// instead of reaching (string) as a notice ("Array") or an Error (object).
		if(!is_array($aLeaf) || !self::is_schedule_name($aLeaf['schedule'] ?? false))
		{
			return null;
		}

		return array(
			'timestamp' => (int) $iTimestamp,
			'schedule'  => (string) $aLeaf['schedule'],
			'args'      => is_array($aLeaf['args'] ?? null) ? $aLeaf['args'] : array(),
			'interval'  => (int) ($aLeaf['interval'] ?? 0),
		);
	}

	/**
	 * A DateTimeZone for an identifier, falling back to UTC rather than throwing.
	 *
	 * A site whose timezone option is corrupt should get its job at the wrong hour, not a fatal
	 * in the middle of a cron request.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sTimezone A PHP timezone identifier.
	 * @return DateTimeZone The requested zone, or UTC when the identifier is not one PHP knows.
	 */
	protected static function timezone($sTimezone)
	{
		try
		{
			return new DateTimeZone((string) $sTimezone);
		}
		catch(Exception $oError)
		{
			return new DateTimeZone('UTC');
		}
	}
}
