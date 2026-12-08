<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * The write path: validating and executing changes to the cron option.
 *
 * Everything above execute_*() is a pure static returning a sentinel, so the whole validation
 * surface is testable without WordPress. The callers - CRONMON_Admin's POST handlers - turn a
 * sentinel into a message for the user. That split is what keeps the riskiest code in this
 * plugin under test.
 *
 * @package Cron_Monitor
 * @since   1.1.0
 */
class CRONMON_Control
{
	/** Longest hook name the cronmon_hooks.hook column holds. */
	const HOOK_MAX = 191;

	/** What the recurrence select sends for a one-off event. */
	const ONCE = '_once';

	/**
	 * Store instance backing the write path's post-schedule bookkeeping.
	 *
	 * @since 1.1.0
	 *
	 * @var CRONMON_Store
	 */
	protected $oStore;

	/**
	 * Stores the shared Store instance for the write path's post-schedule bookkeeping.
	 *
	 * @since 1.1.0
	 *
	 * @param CRONMON_Store $oStore Store instance.
	 * @return void
	 */
	public function __construct(CRONMON_Store $oStore)
	{
		$this->oStore = $oStore;
	}

	/**
	 * Validates a hook name.
	 *
	 * Deliberately permissive: WordPress hook names are not a constrained vocabulary and
	 * sanitize_key() would quietly mangle a legitimate name containing a slash or a capital.
	 * The only things refused are the ones that are always a mistake - empty, internal
	 * whitespace, longer than the column that has to store it, or anything sanitize_text_field()
	 * would rewrite (tags, %xx octets, invalid UTF-8). That last one is refused rather than
	 * corrected: the form reads the field through sanitize_text_field(), so a hook it would rewrite
	 * cannot round-trip, and an edit would silently schedule a different hook.
	 *
	 * Untrusted: $mHook (form input, or a third-party hook name from the cron option when the edit
	 * form asks whether an event can be edited). Stopped by: type check, length cap, whitespace
	 * refusal, and the sanitize_text_field() identity check.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mHook Input from the form.
	 * @return string The hook name, or '' when it cannot be used.
	 */
	public static function parse_hook($mHook)
	{
		if(!is_string($mHook))
		{
			return '';
		}

		$sHook = trim($mHook);

		if('' === $sHook || strlen($sHook) > self::HOOK_MAX)
		{
			return '';
		}

		if(preg_match('/\s/', $sHook))
		{
			return '';
		}

		if(sanitize_text_field($sHook) !== $sHook)
		{
			return '';
		}

		return $sHook;
	}

	/**
	 * Decodes the arguments field.
	 *
	 * The outer value must be a JSON array because that is what WordPress passes to a cron
	 * callback - call_user_func_array() over a list. An object would arrive as a single
	 * associative argument, which is almost never what someone typing {"id":5} intends.
	 *
	 * Every decoded string - each value and each nested object key, at any depth - must already
	 * equal its sanitize_text_field() output, or the whole input is refused: a JSON escape such as
	 * \u003c decodes to '<' after any sanitiser run on the text, and quietly correcting it would
	 * schedule different arguments from the ones typed. Numbers, booleans, null and the nesting
	 * pass through as decoded. Top-level keys cannot exist: the text must start with '['.
	 *
	 * Untrusted: $mJson (form input). Stopped by: type check, '[' shape check, json_decode(), and
	 * clean_args() refusing any key or value sanitize_text_field() would change.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mJson Input from the form.
	 * @return array|null The decoded arguments, every string already sanitised, or null when the
	 *                    input cannot be used.
	 */
	public static function parse_args_json($mJson)
	{
		if(!is_string($mJson))
		{
			return null;
		}

		$sJson = trim($mJson);

		if('' === $sJson)
		{
			return array();
		}

		// Only a JSON array is the list WordPress hands a callback. Checked on the text, not the
		// decoded value: associative decoding turns {} into the same [] as an empty array.
		if('[' !== $sJson[0])
		{
			return null;
		}

		$mDecoded = json_decode($sJson, true);

		if(!is_array($mDecoded))
		{
			return null;
		}

		return self::clean_args($mDecoded);
	}

	/**
	 * Rebuilds decoded arguments with every string key and value sanitised, or refuses them.
	 *
	 * Untrusted: every key and value of $aArgs (decoded form JSON). Stopped by: sanitize_text_field()
	 * on each string key and string value at every depth; any change means null, never a quietly
	 * different argument list.
	 *
	 * @since 2.0.0
	 *
	 * @param array $aArgs Decoded arguments, or a nested array inside them.
	 * @return array|null The same array, or null when any key or value would be changed.
	 */
	protected static function clean_args($aArgs)
	{
		$aClean = array();

		foreach($aArgs as $mKey => $mValue)
		{
			if(is_string($mKey) && sanitize_text_field($mKey) !== $mKey)
			{
				return null;
			}

			if(is_array($mValue))
			{
				$mValue = self::clean_args($mValue);

				if(null === $mValue)
				{
					return null;
				}
			}
			elseif(is_string($mValue) && sanitize_text_field($mValue) !== $mValue)
			{
				return null;
			}

			$aClean[$mKey] = $mValue;
		}

		return $aClean;
	}

	/**
	 * Reads a datetime-local value in the site timezone and returns a UTC timestamp.
	 *
	 * The whole point of this method is that the browser sends wall-clock time with no zone,
	 * and interpreting it as UTC would silently shift every scheduled event by the site's
	 * offset - the same class of bug the time-of-day pinning feature exists to fix.
	 *
	 * A time in the past is allowed. "Run at the next opportunity" is legitimate and is exactly
	 * what Run now already does.
	 *
	 * It takes no "now": the conversion never compares against the current time, because a past
	 * time is legal.
	 *
	 * An hour the clocks repeat in autumn reads as two instants and PHP picks one (8.4 picks the
	 * later), so $iKeep, the edited event's own timestamp, is returned when it shows as exactly
	 * this wall-clock time: an unchanged edit keeps its instant. A time the clocks skip in spring
	 * returns null rather than 0, so the caller can say why. ($iKeep and the null return were
	 * added in 2.0.0.)
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mValue    Raw input, expected as 'Y-m-d\TH:i'.
	 * @param string $sTimezone Site timezone string.
	 * @param int    $iKeep     Timestamp of the event being edited, or 0.
	 * @return int|null UTC timestamp, 0 when the input cannot be used, null when the site's clocks skip that time.
	 */
	public static function parse_local_datetime($mValue, $sTimezone, $iKeep = 0)
	{
		if(!is_string($mValue) || '' === trim($mValue))
		{
			return 0;
		}

		$sValue = trim($mValue);

		if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $sValue))
		{
			return 0;
		}

		try
		{
			$oZone = new DateTimeZone($sTimezone);
			$oDate = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $sValue, $oZone);
		}
		catch(Exception $oError)
		{
			return 0;
		}

		if(false === $oDate)
		{
			return 0;
		}

		// createFromFormat() rolls impossible values over rather than failing: 2026-13-45 becomes
		// 2027-02-14. Comparing the round trip catches that.
		if($oDate->format('Y-m-d\TH:i') !== $sValue)
		{
			// Read as UTC, which never changes its clocks, a real date round-trips: then the site's
			// own clocks skip this time (the spring DST gap) rather than the date being impossible.
			$oUtc = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $sValue, new DateTimeZone('UTC'));

			return false !== $oUtc && $oUtc->format('Y-m-d\TH:i') === $sValue ? null : 0;
		}

		if(is_int($iKeep) && 0 < $iKeep && $oDate->setTimestamp($iKeep)->format('Y-m-d\TH:i') === $sValue)
		{
			return $iKeep;
		}

		return $oDate->getTimestamp();
	}

	/**
	 * Validates the recurrence against the schedules actually registered on this site.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mKey       Raw input from the select.
	 * @param array $aSchedules Output of wp_get_schedules().
	 * @return string|false|null The schedule key, false for a single event, or null when refused.
	 */
	public static function parse_recurrence($mKey, $aSchedules)
	{
		if(!is_string($mKey))
		{
			return null;
		}

		$sKey = trim($mKey);

		if('' === $sKey || self::ONCE === $sKey)
		{
			return false;
		}

		if(!is_array($aSchedules) || !isset($aSchedules[$sKey]))
		{
			return null;
		}

		return $sKey;
	}

	/**
	 * Schedules a new event.
	 *
	 * Passes $wp_error = true into core so core's own refusal reasons - including the one our
	 * duplicate guard raises - reach the user unaltered rather than being flattened into a
	 * generic failure.
	 *
	 * @since 1.1.0
	 *
	 * @param string       $sHook       Validated hook name.
	 * @param array        $aArgs       Validated arguments list.
	 * @param int          $iTimestamp  UTC timestamp of the first run.
	 * @param string|false $mRecurrence Schedule key, or false for a single event.
	 * @return true|WP_Error True on success; core's WP_Error otherwise.
	 */
	public function add_event($sHook, $aArgs, $iTimestamp, $mRecurrence)
	{
		$mResult = empty($mRecurrence)
			? wp_schedule_single_event($iTimestamp, $sHook, $aArgs, true)
			: wp_schedule_event($iTimestamp, (string) $mRecurrence, $sHook, $aArgs, true);

		if(is_wp_error($mResult))
		{
			return $mResult;
		}

		if(false === $mResult)
		{
			return new WP_Error('cronmon_add_failed', __('WordPress refused to schedule the event and gave no reason.', 'mcron-monitor'));
		}

		return true;
	}

	/**
	 * Replaces one scheduled event with an edited version of itself.
	 *
	 * Unschedule first, then schedule - the same order run_one_event() uses, and for the same
	 * reason: the opt-in duplicate guard would otherwise see the event it is about to replace
	 * and refuse the replacement.
	 *
	 * If the new schedule is refused, the old event is put back. An edit that fails must not
	 * leave the site with no event at all.
	 *
	 * @since 1.1.0
	 *
	 * @param array        $aOld        The event being replaced: hook, args, args_hash, timestamp, schedule.
	 * @param string       $sHook       Validated new hook name.
	 * @param array        $aArgs       Validated new arguments.
	 * @param int          $iTimestamp  New UTC timestamp.
	 * @param string|false $mRecurrence New schedule key, or false for a single event.
	 * @return true|WP_Error True on success; a WP_Error when core refuses the unschedule or the
	 *                       new schedule outright, or - the worst case - when the new schedule is
	 *                       refused and putting the original event back also fails, in which case
	 *                       the site is left with neither and the message says so by name. Code
	 *                       cronmon_edit_meta_failed means the edit stands but its pin and guard
	 *                       did not follow it.
	 */
	public function edit_event($aOld, $sHook, $aArgs, $iTimestamp, $mRecurrence)
	{
		$mRemoved = wp_unschedule_event((int) $aOld['timestamp'], (string) $aOld['hook'], (array) $aOld['args'], true);

		if(is_wp_error($mRemoved))
		{
			return $mRemoved;
		}

		// With $wp_error = true, core turns a pre_unschedule_event filter's plain false into a
		// WP_Error before it gets here, same as pre_schedule_event does for add_event()'s
		// false === $mResult branch, so this is a defensive fallback for older or forked core
		// rather than a path current core takes. Without this check the old event would still
		// be in the cron option when the new one is added on top of it.
		if(false === $mRemoved)
		{
			return new WP_Error('cronmon_edit_unschedule_failed', __('WordPress refused to remove the existing event and gave no reason.', 'mcron-monitor'));
		}

		$mResult = $this->add_event($sHook, $aArgs, $iTimestamp, $mRecurrence);

		if(is_wp_error($mResult))
		{
			// Put it back exactly as it was. Without this the user loses the event entirely on
			// any failure, which is a far worse outcome than a rejected edit. N-32: a schedule that
			// is not a name (array or object, from a corrupt cron option) cannot be passed back to
			// core, so the event comes back as a single run at its own time.
			$mSchedule = CRONMON_Schedule::is_schedule_name($aOld['schedule'] ?? false) ? (string) $aOld['schedule'] : false;

			$mRestored = empty($mSchedule)
				? wp_schedule_single_event((int) $aOld['timestamp'], (string) $aOld['hook'], (array) $aOld['args'], true)
				: wp_schedule_event((int) $aOld['timestamp'], $mSchedule, (string) $aOld['hook'], (array) $aOld['args'], true);

			if(is_wp_error($mRestored) || false === $mRestored)
			{
				// The worst outcome this method exists to prevent: say plainly that both the edit
				// and the restore failed, and name the hook, because the user now has to reschedule
				// it by hand. The original failure's message is kept so the cause is not lost.
				return new WP_Error(
					'cronmon_edit_restore_failed',
					sprintf(
						/* translators: 1: reason the edit itself was refused, 2: hook name that could not be restored. */
						__('The edit failed (%1$s) and the original event for "%2$s" could not be restored either. Reschedule it manually.', 'mcron-monitor'),
						$mResult->get_error_message(),
						(string) $aOld['hook']
					)
				);
			}

			return $mResult;
		}

		// Read after the unschedule and the reschedule above, so the event being edited is already
		// out of the cron option and anything still carrying the old (hook, args_hash) pair is a
		// genuine sibling occurrence at another timestamp - one that still reads the old
		// cronmon_hooks row and would lose its pin, its guard and its counters if this moved the
		// row instead of copying it.
		$bOldStillUsed = self::hash_in_use((string) $aOld['hook'], (string) $aOld['args_hash'], (array) _get_cron_array());

		$bMoved = $this->oStore->move_hook_meta(
			(string) $aOld['hook'],
			(string) $aOld['args_hash'],
			$sHook,
			md5(serialize($aArgs)),
			$bOldStillUsed
		);

		// The event itself is already rescheduled; only its pin and guard failed to follow it, and
		// that is said rather than reported as a clean update.
		if(false === $bMoved)
		{
			return new WP_Error('cronmon_edit_meta_failed', __('The event was updated, but its pinned time and duplicate guard setting could not be moved to it. Set them again on the Events screen.', 'mcron-monitor'));
		}

		return true;
	}

	/**
	 * Whether any scheduled event still carries this exact (hook, args_hash) pair.
	 *
	 * Walks the cron array directly rather than going through CRONMON_Inspector, for the same
	 * reason CRONMON_Schedules::in_use() does: this is a pure static the tests run with no
	 * WordPress loaded at all. Core already keys each timestamp's event list by
	 * md5(serialize($args)), so the pair is an isset() and never a rehash. The cron option carries
	 * a non-numeric 'version' key alongside its timestamp keys, which is skipped rather than
	 * walked into.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sHook      Hook name to look for.
	 * @param string $sArgsHash  md5(serialize($args)) to look for.
	 * @param array  $aCronArray Output of _get_cron_array().
	 * @return bool True when at least one scheduled event still holds that pair.
	 */
	public static function hash_in_use($sHook, $sArgsHash, array $aCronArray)
	{
		foreach($aCronArray as $mTimestamp => $aTimestampHooks)
		{
			if(!is_numeric($mTimestamp) || !is_array($aTimestampHooks))
			{
				continue;
			}

			if(isset($aTimestampHooks[$sHook]) && is_array($aTimestampHooks[$sHook]) && isset($aTimestampHooks[$sHook][$sArgsHash]))
			{
				return true;
			}
		}

		return false;
	}
}
