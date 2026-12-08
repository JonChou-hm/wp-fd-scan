<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Per-hook pausing.
 *
 * This class only owns the list. The suppression itself happens in CRONMON_Recorder, because the
 * recorder is the only thing on the site that knows which callbacks on a hook are its own - and
 * suppressing without that knowledge is what makes WP Crontrol's pauser unable to coexist with
 * run recording. See the spec, section 5.3.
 *
 * @package Cron_Monitor
 * @since   1.1.0
 */
class CRONMON_Pauser
{
	/**
	 * Autoloaded, for the same reason WP Crontrol autoloads its equivalent: it is read on every
	 * request that fires cron, and it holds a handful of hook names.
	 */
	const OPTION = 'cronmon_paused';

	/**
	 * Every hook paused here.
	 *
	 * @since 1.1.0
	 *
	 * @return array<string,true> Hook name => true. Always an array, even for a corrupt option.
	 */
	public static function paused_hooks()
	{
		$mStored = get_option(self::OPTION, array());

		return is_array($mStored) ? $mStored : array();
	}

	/**
	 * Whether a hook is on the paused list.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sHook Hook to test.
	 * @return bool True when this plugin is suppressing that hook's callbacks.
	 */
	public static function is_paused($sHook)
	{
		$aPaused = self::paused_hooks();

		return isset($aPaused[(string) $sHook]);
	}

	/**
	 * Adds a hook to the paused list.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sHook Hook to pause.
	 * @return void
	 */
	public function pause($sHook)
	{
		$aPaused                  = self::paused_hooks();
		$aPaused[(string) $sHook] = true;

		update_option(self::OPTION, $aPaused, true);
	}

	/**
	 * Removes a hook from the paused list.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sHook Hook to resume.
	 * @return void
	 */
	public function resume($sHook)
	{
		$aPaused = self::paused_hooks();

		unset($aPaused[(string) $sHook]);

		update_option(self::OPTION, $aPaused, true);
	}
}
