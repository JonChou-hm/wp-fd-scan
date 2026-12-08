<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Remembers which recurring events exist, so the plugin can say what changed.
 *
 * Install a plugin and it silently adds six cron events; deactivate one and its events either
 * vanish or, worse, stay behind. Nothing in WordPress tells anyone. This class keeps one small
 * option with the set of recurring events last seen and the moment each first appeared, and
 * diffs the live cron option against it on every cron request and every Events screen view.
 *
 * Recurring events only. Single events are the ordinary churn of a working site - Action
 * Scheduler, WooCommerce and core all schedule and consume them by the hundred - and a diff
 * that listed them would bury the one signal this exists to surface: a plugin that just added
 * a recurring job, or a recurring job whose owner just left.
 *
 * Scope: this class owns the cronmon_changelog option and the diff. It does not read the cron
 * option itself (callers hand it in), does not render, and does not decide what "recent" means
 * for a screen beyond offering the RECENT_DAYS default.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Changelog
{
	/** The one option this class owns. Never autoloaded: it is read on cron requests and one admin screen. */
	const OPTION = 'cronmon_changelog';

	/** Removed events kept, newest first. Evidence of what left, not an audit trail. */
	const REMOVED_MAX = 100;

	/** Days after first sighting during which an event still counts as new. */
	const RECENT_DAYS = 7;

	/**
	 * Reduces a _get_cron_array()-shaped array to its recurring events, keyed "hook|args_hash".
	 *
	 * Pure. The key format is the same one the rest of the plugin uses, so a changelog entry can
	 * be matched to a hooks-table row or an Events screen row without translation.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aCron The cron option, as _get_cron_array() returns it.
	 * @return array<string,array> key => array('hook', 'args_hash', 'schedule').
	 */
	public static function recurring_keys($aCron)
	{
		if(!is_array($aCron))
		{
			return array();
		}

		$aOut = array();

		foreach($aCron as $aHooks)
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
					// N-32: a schedule that is not a name (array or object, from a corrupt cron
					// option) is skipped like a one-time event rather than cast.
					if(!is_array($aLeaf) || !CRONMON_Schedule::is_schedule_name($aLeaf['schedule'] ?? false))
					{
						continue;
					}

					$sKey = $sHook.'|'.$sArgsHash;

					// The same recurring event can appear under several timestamps when it has
					// been duplicated; that is the Inspector's finding, not this class's, so the
					// first occurrence wins and the rest are the same event.
					if(!isset($aOut[$sKey]))
					{
						$aOut[$sKey] = array(
							'hook'      => (string) $sHook,
							'args_hash' => (string) $sArgsHash,
							'schedule'  => (string) $aLeaf['schedule'],
						);
					}
				}
			}
		}

		return $aOut;
	}

	/**
	 * What appeared and what disappeared between two key sets.
	 *
	 * Pure. Takes the outputs of recurring_keys() (or the stored 'seen' map, which has the same
	 * keys) and returns the two differences.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aBefore Keyed map from the last recording.
	 * @param mixed $aAfter  Keyed map from the live option.
	 * @return array array('added' => string[], 'removed' => string[]) of "hook|args_hash" keys.
	 */
	public static function diff($aBefore, $aAfter)
	{
		$aBefore = is_array($aBefore) ? $aBefore : array();
		$aAfter  = is_array($aAfter) ? $aAfter : array();

		return array(
			'added'   => array_values(array_diff(array_keys($aAfter), array_keys($aBefore))),
			'removed' => array_values(array_diff(array_keys($aBefore), array_keys($aAfter))),
		);
	}

	/**
	 * A cheap identity for a key set, so an unchanged option costs no write.
	 *
	 * Pure. Sorted before hashing: the cron option's own order is by timestamp, which changes
	 * every time anything runs, and that must not read as a change in what is scheduled.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aKeyed Any map keyed "hook|args_hash". Non-arrays hash as the empty set.
	 * @return string An md5 over the sorted keys. Compared, never stored for its own sake.
	 */
	public static function signature($aKeyed)
	{
		$aKeys = is_array($aKeyed) ? array_keys($aKeyed) : array();

		sort($aKeys, SORT_STRING);

		return md5(implode("\n", $aKeys));
	}

	/**
	 * Compares the live cron option against the last recording and stores the difference.
	 *
	 * Called from the recorder on every real cron request and from the Events screen on every
	 * view. On a site where nothing changed it costs one non-autoloaded option read and one md5;
	 * it writes only when the set of recurring events actually differs.
	 *
	 * The very first recording is a baseline, not a change: every event already present gets a
	 * null first_seen so that installing this plugin does not mark the whole schedule as "new".
	 *
	 * @since 1.0.0
	 *
	 * @param mixed      $aCron The cron option, as _get_cron_array() returns it.
	 * @param float|null $fNow  Override for the clock; tests use it.
	 * @return array array('added' => string[], 'removed' => string[]) - what changed this call.
	 */
	public function record($aCron, $fNow = null)
	{
		global $wpdb;

		// The common case - nothing changed - is settled without a lock.
		$aState = $this->state();
		if((!empty($aState['seen']) || !empty($aState['signature'])) && self::signature(self::recurring_keys($aCron)) === $aState['signature'])
		{
			return array('added' => array(), 'removed' => array());
		}

		// The option is one read-modify-write of the whole map, so two requests writing at once
		// would each erase the other's first_seen or removal. Serialised per site with a MySQL
		// advisory lock. A request that cannot get it within 5s skips this recording; the next
		// cron request or Events view makes the same comparison again. MySQL named locks are
		// server-wide, so the database name is in the digest too (I-06): two installs sharing a
		// server and a table prefix would otherwise wait on each other.
		$sLock = 'cronmon_changelog_'.md5(($wpdb->dbname ?? '').'.'.$wpdb->options);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a MySQL named lock; there is no table and nothing to cache.
		if(1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $sLock, 5)))
		{
			return array('added' => array(), 'removed' => array());
		}

		try
		{
			return $this->record_locked($aCron, $fNow);
		}
		finally
		{
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a MySQL named lock; there is no table and nothing to cache.
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $sLock));
		}
	}

	/**
	 * Does record()'s comparison and write, called only while this site's changelog lock is held.
	 *
	 * @since 1.5.2
	 *
	 * @param mixed     $aCron The cron option, as _get_cron_array() returns it.
	 * @param float|null $fNow  Override for the clock; tests use it.
	 * @return array The diff written while this site's changelog lock is held.
	 */
	protected function record_locked($aCron, $fNow)
	{
		// record() already read the option before taking the lock, and get_option() would hand back
		// that cached copy - the very state another request may have replaced while this one waited.
		wp_cache_delete(self::OPTION, 'options');
		// On the very first recording that read found the option missing, and get_option() checks
		// 'notoptions' before anything else: without this it would keep answering "missing" and this
		// request would write a fresh baseline over the one the lock holder just stored.
		$aNotOptions = wp_cache_get('notoptions', 'options');
		if(is_array($aNotOptions) && isset($aNotOptions[self::OPTION]))
		{
			unset($aNotOptions[self::OPTION]);
			wp_cache_set('notoptions', $aNotOptions, 'options');
		}

		$fNow     = null === $fNow ? microtime(true) : (float) $fNow;
		$aCurrent = self::recurring_keys($aCron);
		$aState   = $this->state();
		$bFirst   = empty($aState['seen']) && empty($aState['signature']);

		$sSignature = self::signature($aCurrent);

		if(!$bFirst && $sSignature === $aState['signature'])
		{
			return array('added' => array(), 'removed' => array());
		}

		$aDiff = self::diff($aState['seen'], $aCurrent);

		foreach($aDiff['added'] as $sKey)
		{
			$aState['seen'][$sKey] = $aCurrent[$sKey] + array('first_seen' => $bFirst ? null : $fNow);
		}

		foreach($aDiff['removed'] as $sKey)
		{
			// state() normalises the top level of the option but not the members of 'seen', and a
			// corrupt member would make the "$aGone + array(...)" below a TypeError - a fatal
			// inside a cron request, in the code that runs before the events do.
			$aGone = is_array($aState['seen'][$sKey] ?? null)
				? $aState['seen'][$sKey]
				: array('hook' => '', 'args_hash' => '', 'schedule' => '');

			unset($aState['seen'][$sKey]);

			array_unshift($aState['removed'], $aGone + array('removed_at' => $fNow));
		}

		$aState['removed']   = array_slice($aState['removed'], 0, self::REMOVED_MAX);
		$aState['signature'] = $sSignature;

		// Not autoloaded: this is read on cron requests and one admin screen, and it would
		// otherwise ride along on every page view of the site in the alloptions cache.
		update_option(self::OPTION, $aState, false);

		return $bFirst ? array('added' => array(), 'removed' => array()) : $aDiff;
	}

	/**
	 * The stored map of recurring events currently present, keyed "hook|args_hash".
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,array> Each with hook, args_hash, schedule, first_seen (float|null).
	 */
	public function seen()
	{
		return $this->state()['seen'];
	}

	/**
	 * Recurring events that have disappeared, newest first.
	 *
	 * @since 1.0.0
	 *
	 * @return array[] Each with hook, args_hash, schedule, first_seen, removed_at.
	 */
	public function removed()
	{
		return $this->state()['removed'];
	}

	/**
	 * Whether an event first appeared recently enough to flag on the Events screen.
	 *
	 * Pure given its inputs. An event with a null first_seen was already there when tracking
	 * began, and is never "new".
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mFirstSeen The first_seen value from seen().
	 * @param float $fNow       The clock.
	 * @param int   $iDays      The window; defaults to RECENT_DAYS.
	 * @return bool True only for an event first seen within the window. False for a null or
	 *              non-numeric first_seen, so "we do not know" never renders as "new".
	 */
	public static function is_recent($mFirstSeen, $fNow, $iDays = self::RECENT_DAYS)
	{
		if(null === $mFirstSeen || !is_numeric($mFirstSeen))
		{
			return false;
		}

		return ((float) $fNow - (float) $mFirstSeen) <= ((int) $iDays * DAY_IN_SECONDS);
	}

	/**
	 * Reads the option into a shape every method can rely on, whatever is actually stored.
	 *
	 * @since 1.5.1
	 *
	 * @return array array('seen' => array, 'removed' => array, 'signature' => string).
	 */
	protected function state()
	{
		$mStored = get_option(self::OPTION, array());
		$aStored = is_array($mStored) ? $mStored : array();

		return array(
			'seen'      => isset($aStored['seen']) && is_array($aStored['seen']) ? $aStored['seen'] : array(),
			'removed'   => isset($aStored['removed']) && is_array($aStored['removed']) ? $aStored['removed'] : array(),
			'signature' => isset($aStored['signature']) ? (string) $aStored['signature'] : '',
		);
	}
}
