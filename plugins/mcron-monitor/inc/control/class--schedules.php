<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Custom cron schedules: registration, deletion and the guard that keeps deletion from silently
 * breaking whatever is still using one.
 *
 * Loaded OUTSIDE is_admin() - cron_schedules is filtered on every request that schedules
 * anything, not only admin ones. The schedules screen is the only thing that ever calls add() or
 * remove(); everything else on the site sees this class purely through filter_schedules().
 *
 * @package Cron_Monitor
 * @since   1.1.0
 */
class CRONMON_Schedules
{
	/** Option holding every schedule this plugin created: key => interval, display. */
	const OPTION = 'cronmon_schedules';

	/**
	 * The interval floor, in seconds. A schedule shorter than the real cron cadence cannot fire
	 * at its stated interval, so it is a setting that lies - see decision D1 in the spec.
	 */
	const MIN_INTERVAL = 60;

	/**
	 * The interval ceiling, in seconds: 366 days. Anything longer is a typo rather than a cadence,
	 * and a near-PHP_INT_MAX interval overflows the next-run arithmetic in wp_reschedule_event().
	 */
	const MAX_INTERVAL = 31622400;

	/** The longest display name accepted, in characters. It is a label in a dropdown. */
	const MAX_DISPLAY_LENGTH = 100;

	/**
	 * Does nothing: this class has no per-instance state to set up.
	 *
	 * The filter_schedules() method is registered on the cron_schedules filter by CRONMON_Boot::register(),
	 * since 1.4.0, not here. An instance is still needed because add(), remove() and
	 * filter_schedules() are instance methods, not static ones.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function __construct()
	{
	}

	/**
	 * Every schedule this plugin has created.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string,array{interval:int,display:string}> Always an array, even for a corrupt option.
	 */
	public static function stored()
	{
		$mStored = get_option(self::OPTION, array());

		return is_array($mStored) ? $mStored : array();
	}

	/**
	 * Validates a new schedule's name.
	 *
	 * The sanitize_key() call normalises rather than rejects - "Every Five" becomes "every_five" the same
	 * way a hook slug would, so the common case of typing a label into the name field works.
	 * Internal spaces are turned into underscores before sanitize_key() runs, because
	 * sanitize_key() alone would strip them and silently glue the words together; whitespace-only
	 * input is caught by trimming first, before that substitution could turn it into something
	 * that looks like a real key. What is refused is an empty result, a result made of digits alone
	 * (PHP would turn it into an integer array key, which core renumbers), and a collision with any
	 * schedule already registered on the site, ours or not: overwriting core's "daily" out from
	 * under every plugin that assumes its interval is 86400 is not a mistake this class will make
	 * on someone's behalf.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mName     Raw input from the form.
	 * @param array $aExisting Output of wp_get_schedules() (or an equivalent map in tests).
	 * @return string The sanitised key, or '' when it cannot be used.
	 */
	public static function parse_name($mName, array $aExisting)
	{
		if(!is_string($mName))
		{
			return '';
		}

		$sTrimmed = trim($mName);

		if('' === $sTrimmed)
		{
			return '';
		}

		$sKey = sanitize_key(str_replace(' ', '_', $sTrimmed));

		// Untrusted: the form field. A digits-only key ("300", "0", "007", or "-5", since sanitize_key()
		// keeps the hyphen) cannot be a schedule name: PHP stores "300" as the integer array key 300,
		// core's array_merge() in wp_get_schedules() renumbers it to 0, and from there the collision
		// check, in_use() and every recurrence lookup see a different key from the one stored.
		// Refused here, before anything is stored.
		if('' === $sKey || ctype_digit(ltrim($sKey, '-')) || isset($aExisting[$sKey]))
		{
			return '';
		}

		return $sKey;
	}

	/**
	 * Validates an interval in seconds against the floor and the ceiling.
	 *
	 * @since 1.1.0
	 *
	 * @param mixed $mInterval Raw input from the form.
	 * @return int The interval, or 0 when it cannot be used.
	 */
	public static function parse_interval($mInterval)
	{
		// Untrusted: the form field. is_numeric() let "60.9" (stored as 60) and "1e3" through,
		// although the form promises whole seconds. Only a PHP int or a string of digits alone is
		// accepted - no sign, no decimal point, no exponent, no surrounding whitespace. The range
		// check refuses an overlong digit string too, which (int) would have clamped to PHP_INT_MAX.
		if(is_int($mInterval))
		{
			$mInterval = (string) $mInterval;
		}

		if(!is_string($mInterval) || !ctype_digit($mInterval))
		{
			return 0;
		}

		$iInterval = (int) $mInterval;

		return ($iInterval >= self::MIN_INTERVAL && $iInterval <= self::MAX_INTERVAL) ? $iInterval : 0;
	}

	/**
	 * Validates a display name's length.
	 *
	 * Untrusted: the form field, already through sanitize_text_field(). Only a string of at most
	 * MAX_DISPLAY_LENGTH characters passes; empty passes too, and the caller uses the key for it.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mDisplay Sanitised input from the form.
	 * @return string|null The display name, or null when it cannot be used.
	 */
	public static function parse_display($mDisplay)
	{
		if(!is_string($mDisplay))
		{
			return null;
		}

		// mbstring is not guaranteed; strlen() counts bytes, so the fallback is only stricter.
		$iLength = function_exists('mb_strlen') ? mb_strlen($mDisplay) : strlen($mDisplay);

		return $iLength <= self::MAX_DISPLAY_LENGTH ? $mDisplay : null;
	}

	/**
	 * Every hook that would stop rescheduling if this schedule were removed.
	 *
	 * Walks the cron array directly rather than through CRONMON_Inspector, because this is a pure
	 * static the tests run with no WordPress loaded at all. The cron option carries a non-numeric
	 * 'version' key alongside its timestamp keys, which is skipped rather than walked into.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sKey      Schedule key to look for.
	 * @param array  $aCronArray Output of _get_cron_array().
	 * @return string[] Distinct hook names using this schedule. Empty when none do.
	 */
	public static function in_use($sKey, array $aCronArray)
	{
		$aHooks = array();

		foreach($aCronArray as $mTimestamp => $aTimestampHooks)
		{
			if(!is_numeric($mTimestamp) || !is_array($aTimestampHooks))
			{
				continue;
			}

			foreach($aTimestampHooks as $sHook => $aEvents)
			{
				if(!is_array($aEvents))
				{
					continue;
				}

				foreach($aEvents as $aEvent)
				{
					if(is_array($aEvent) && isset($aEvent['schedule']) && $sKey === $aEvent['schedule'] && !in_array($sHook, $aHooks, true))
					{
						$aHooks[] = $sHook;
					}
				}
			}
		}

		return $aHooks;
	}

	/**
	 * The label to print for one cron_schedules entry.
	 *
	 * S-04: another plugin's entry, or a corrupt cronmon_schedules one, may not be an array or may
	 * lack a string display; the key stands in rather than a warning or a fatal.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed  $mSchedule The entry, or null when there is none.
	 * @param string $sKey      Its schedule key.
	 * @return string The display string, or the key.
	 */
	public static function label($mSchedule, $sKey)
	{
		return (is_array($mSchedule) && is_string($mSchedule['display'] ?? null)) ? $mSchedule['display'] : (string) $sKey;
	}

	/**
	 * The interval to print for a stored cronmon_schedules entry that is registered nowhere.
	 *
	 * Pure. N-15c: such an entry is listed because its interval may be out of range or corrupt, so
	 * parse_interval() would print it as "0". The stored digits are shown as they are instead.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mSchedule The stored entry.
	 * @return string The stored interval when it is a whole number, else an em dash.
	 */
	public static function stored_interval_text($mSchedule)
	{
		$mInterval = is_array($mSchedule) ? ($mSchedule['interval'] ?? null) : null;

		if(is_int($mInterval) && $mInterval >= 0)
		{
			return (string) $mInterval;
		}

		return (is_string($mInterval) && ctype_digit($mInterval)) ? $mInterval : "\u{2014}";
	}

	/**
	 * Adds a new schedule.
	 *
	 * Validation happens in the caller via parse_name()/parse_interval(); by the time this runs,
	 * $sKey and $iInterval are already trusted.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sKey      Validated, unique schedule key.
	 * @param int    $iInterval Validated interval in seconds.
	 * @param string $sDisplay  Human-readable label.
	 * @return void
	 */
	public function add($sKey, $iInterval, $sDisplay)
	{
		$aStored        = self::stored();
		$aStored[$sKey] = array(
			'interval' => (int) $iInterval,
			'display'  => (string) $sDisplay,
		);

		update_option(self::OPTION, $aStored, true);
	}

	/**
	 * Removes a schedule this plugin created.
	 *
	 * Callers must check in_use() themselves and refuse to call this while any event still
	 * depends on the schedule - this method does not re-check, because the caller needs the list
	 * of affected hooks BEFORE deciding whether to proceed, and computing it twice would be
	 * pointless.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sKey Schedule key to remove.
	 * @return void
	 */
	public function remove($sKey)
	{
		$aStored = self::stored();

		unset($aStored[$sKey]);

		update_option(self::OPTION, $aStored, true);
	}

	/**
	 * Merges the stored schedules into cron_schedules.
	 *
	 * Never overwrites a key that already exists: another plugin's schedule wins over ours,
	 * because it has code depending on its interval and we do not.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aSchedules The schedules registered so far.
	 * @return array $aSchedules with this plugin's own schedules merged in.
	 */
	public function filter_schedules($aSchedules)
	{
		if(!is_array($aSchedules))
		{
			$aSchedules = array();
		}

		foreach(self::stored() as $sKey => $aSchedule)
		{
			// The option is only ever written by add() and remove(), but it is an option: anything
			// with database access can corrupt one entry into a string, and this filter runs on
			// every request that schedules anything, admin or not. Reading ['interval'] off a
			// string there would be a PHP warning on a non-admin hot path.
			if(!is_array($aSchedule))
			{
				continue;
			}

			// S-25: a digits-only name stored before parse_name() refused them comes back as an int
			// key, and core's array_merge() would renumber it to 0. Skipped, cast first so the int
			// never reaches ctype_digit().
			if(ctype_digit(ltrim((string) $sKey, '-')))
			{
				continue;
			}

			if(isset($aSchedules[$sKey]))
			{
				continue;
			}

			// I-05: an interval of 0 or below is a modulo by zero (or a run scheduled in the past
			// forever) in wp_reschedule_event(), so a corrupt entry is skipped, not registered.
			// S-33: so is one above MAX_INTERVAL, which 1.x stored unchecked and which overflows the
			// next-run arithmetic there. Read through parse_interval(), the check add() is fed by,
			// so the read and the write accept the same range. A malformed display needs no skip:
			// label() falls back to the key.
			$iInterval = self::parse_interval($aSchedule['interval'] ?? null);

			if(0 === $iInterval)
			{
				continue;
			}

			$aSchedules[$sKey] = array(
				'interval' => $iInterval,
				'display'  => self::label($aSchedule, $sKey),
			);
		}

		return $aSchedules;
	}
}
