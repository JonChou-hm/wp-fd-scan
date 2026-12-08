<?php
defined('ABSPATH') or die('No script kiddies please!');
/**
 * Every hook this plugin attaches on a request that is not wp-admin, and nothing else.
 *
 * This file and mcron-monitor.php are the only two the plugin parses on an ordinary front-end page
 * view. Everything else arrives through the autoloader, on first mention, in the request that
 * actually needs it.
 *
 * The rule that keeps that true: this class registers callbacks and forwards them. It requires
 * nothing, constructs nothing, and never names another CRONMON class - the trampolines below
 * reach for the cronmon_*() accessors in mcron-monitor.php instead, so the class on the other side
 * is loaded at the moment the callback fires and its guard has passed, not before.
 * tests/test-loadmap.php asserts all three of those.
 *
 * Every guard in this file already existed at the top of the method it guards. None of them is
 * new logic; each is an early return that moved one file earlier, to where it can prevent a
 * require rather than merely end a method.
 *
 * @package Cron_Monitor
 * @since   1.4.0
 * @author  Magnus V. <magvej@hotmail.com>
 */
class CRONMON_Boot
{
	/**
	 * Attaches every hook a non-admin request can need.
	 *
	 * Called at plugin-file-load time, not on 'init'. Three of these fire before 'init' 20 on a
	 * real site: pre_get_ready_cron_jobs is read by wp-cron.php before 'init' has run in that
	 * request at all, and pre_schedule_event and cron_schedules both fire whenever another plugin
	 * schedules something on 'plugins_loaded'. Registering here is earlier than 1.3.0 managed,
	 * never later.
	 *
	 * Consequently this method reads no option, calls no class_exists() and constructs nothing:
	 * at this point in the request none of that is reliably answerable, and every callback below
	 * decides for itself when it fires.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public static function register()
	{
		add_filter('pre_schedule_event', array(__CLASS__, 'pre_schedule_event'), 10, 3);

		add_action('shutdown', array(__CLASS__, 'check_overdue'), PHP_INT_MAX - 1);
		// Fatal alerts are raised by recorder_shutdown(). Register it before dispatch at
		// the same priority so this request can deliver them before it ends.
		add_action('shutdown', array(__CLASS__, 'recorder_shutdown'), PHP_INT_MAX);
		add_action('shutdown', array(__CLASS__, 'dispatch'), PHP_INT_MAX);
		add_filter('site_status_tests', array(__CLASS__, 'site_status_tests'));

		// The recorder raises findings by firing an action rather than by calling the alerter, so
		// it never has to know whether alerting exists or how it delivers. This is the one line
		// that joins the two, and it doubles as the documented extension point for anyone who
		// wants to route findings somewhere else.
		add_action('cronmon_alert', array(__CLASS__, 'alert'));

		add_filter('pre_reschedule_event', array(__CLASS__, 'pre_reschedule_event'), 10, 3);
		add_filter('cron_schedules', array(__CLASS__, 'cron_schedules'));
		add_action('rest_api_init', array(__CLASS__, 'rest_api_init'));

		add_filter('pre_get_ready_cron_jobs', array(__CLASS__, 'pre_get_ready_cron_jobs'));
		add_action('cronmon_log', array(__CLASS__, 'cronmon_log'));

		// The plugin's only scheduled event, and it fires inside a cron request - which is not an
		// admin request, so it cannot be registered from CRONMON_Main any more.
		add_action('cronmon_prune', 'cronmon_prune');

		// WP-CLI is a total blind spot otherwise: "wp cron event run" calls do_action_ref_array()
		// directly and never goes near wp_get_ready_cron_jobs(), so pre_get_ready_cron_jobs never
		// fires. It also defines DOING_CRON only at the moment it runs the event - after 'init' -
		// so wp_doing_cron() cannot be the trigger here either. WP_CLI is defined from the start.
		//
		// Gated on the command, because "wp cli version" would otherwise walk the whole cron
		// array, add two callbacks per distinct hook name and pay a non-autoloaded option read
		// for a recorder that will record nothing.
		if(defined('WP_CLI') && WP_CLI && self::cli_runs_cron())
		{
			add_action('init', array(__CLASS__, 'register_brackets'), PHP_INT_MAX);
		}
	}

	/**
	 * The cron anchor. Snapshots the due set before core runs any of it.
	 *
	 * Both halves of CRONMON_Recorder::snapshot_due_set()'s own first condition, hoisted one file
	 * earlier so that the 58 KB recorder is not parsed on the ordinary front-end requests where
	 * _wp_cron() calls wp_get_ready_cron_jobs() purely to decide whether to spawn. DOING_CRON is
	 * defined by wp-cron.php itself, and wp_doing_cron() is the test core uses; ALTERNATE_WP_CRON
	 * reaches here through that same call, so this is NOT the wp_doing_cron() guard the 1.3.0
	 * constructor deliberately did not have - see cronmon_recorder().
	 *
	 * The recorder's own bSnapshotted flag still makes the call idempotent, because another
	 * plugin may call wp_get_ready_cron_jobs() again in the same request.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed $mPre Filter value. Null unless another plugin is short-circuiting.
	 * @return mixed The unmodified $mPre.
	 */
	public static function pre_get_ready_cron_jobs($mPre)
	{
		if(null !== $mPre || !wp_doing_cron())
		{
			return $mPre;
		}

		// The master switch, one file earlier than maybe_register_brackets() checks it: with
		// recording off, a cron request never parses the recorder at all.
		if(!self::recording())
		{
			return $mPre;
		}

		return cronmon_recorder()->snapshot_due_set($mPre);
	}

	/**
	 * Closes any run still open when the request ends.
	 *
	 * Forwards only when the recorder was actually built this request. If it was not, no error
	 * handler was installed and no run is open, which is exactly the state
	 * CRONMON_Recorder::on_shutdown() returns from after restore_error_handler() and its
	 * bRegistered check - so there is nothing to do and no reason to load 58 KB to do it.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public static function recorder_shutdown()
	{
		if(!cronmon_recorder_exists())
		{
			return;
		}

		cronmon_recorder()->on_shutdown();
	}

	/**
	 * The public logging API: do_action('cronmon_log', 'reindexed 412 products').
	 *
	 * A note attached outside a recorded run has always been a no-op, and a request with no
	 * recorder is by definition outside one. An action rather than a function so callers need no
	 * function_exists() guard and no dependency: with this plugin inactive the call is a no-op.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed $mMessage The note. Scalars are stored as given; anything else is encoded.
	 * @return void
	 */
	public static function cronmon_log($mMessage)
	{
		if(!cronmon_recorder_exists())
		{
			return;
		}

		cronmon_recorder()->log_context($mMessage);
	}

	/**
	 * The WP-CLI bracket registration, on 'init'.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public static function register_brackets()
	{
		if(!self::recording())
		{
			return;
		}

		cronmon_recorder()->maybe_register_brackets();
	}

	/**
	 * Whether the WP-CLI command being run is a cron command.
	 *
	 * WP_CLI::get_runner() is a third-party API on a class this plugin neither ships nor
	 * requires, so it is reached defensively: an unexpected shape or a throw means "assume not",
	 * which costs a WP-CLI cron run its recording rather than costing every WP-CLI command a
	 * fatal. Moved here verbatim from CRONMON_Recorder in 1.4.0, because the decision it makes is
	 * whether to load that class.
	 *
	 * @since 1.4.0
	 *
	 * @return bool True only when WP-CLI is loaded and its first argument is 'cron'. False for
	 *              every other command, and for any non-WP-CLI request.
	 */
	public static function cli_runs_cron()
	{
		if(!class_exists('WP_CLI') || !method_exists('WP_CLI', 'get_runner'))
		{
			return false;
		}

		try
		{
			$oRunner = WP_CLI::get_runner();

			return is_object($oRunner) && 'cron' === (string) ($oRunner->arguments[0] ?? '');
		}
		catch(Throwable $oError)
		{
			// Deliberately swallowed: see the docblock.
			return false;
		}
	}

	/**
	 * The pinned-time scheduler's cheap half.
	 *
	 * CRONMON_Schedule::pin_reschedule()'s own first early return, hoisted. Deliberately not
	 * gated on wp_doing_cron() as well: pre_reschedule_event fires from wp_reschedule_event(),
	 * which is public API, and a guard that assumed only cron calls it would silently ignore
	 * pinned times on any other path. The 13 KB it would have saved is only ever paid on a
	 * request that is rescheduling a recurring event, which in practice is a cron request that
	 * has loaded the recorder anyway.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed  $mPre     Short-circuit value; null means core proceeds.
	 * @param object $oEvent   hook, timestamp, schedule, args, interval.
	 * @param mixed  $bWpError Whether the caller wants a WP_Error on failure.
	 * @return mixed $mPre untouched, or the result of scheduling the event ourselves.
	 */
	public static function pre_reschedule_event($mPre, $oEvent, $bWpError)
	{
		if(null !== $mPre || !is_object($oEvent) || empty($oEvent->schedule))
		{
			return $mPre;
		}

		return cronmon_schedule()->pin_reschedule($mPre, $oEvent, $bWpError);
	}

	/**
	 * Merges this site's custom schedules into cron_schedules.
	 *
	 * The cron_schedules filter fires on any request that calls wp_get_schedules(), which is most of them.
	 * The option is autoloaded, so a site with no custom schedules - which is most sites - answers
	 * this with one array lookup instead of a 7 KB parse. A site that has some pays exactly what
	 * it paid before.
	 *
	 * @since 1.4.0
	 *
	 * @param array $aSchedules The schedules registered so far.
	 * @return array The same list, with this plugin's own merged in.
	 */
	public static function cron_schedules($aSchedules)
	{
		$aStored = get_option('cronmon_schedules', array());

		if(!is_array($aStored) || !$aStored)
		{
			return $aSchedules;
		}

		return cronmon_schedules()->filter_schedules($aSchedules);
	}

	/**
	 * Registers the two read-only REST routes.
	 *
	 * A page view is not a REST request, so on everything except a REST request the adapter is
	 * never parsed at all.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public static function rest_api_init()
	{
		cronmon_rest()->register_routes();
	}

	/**
	 * The duplicate-scheduling guard's cheap half.
	 *
	 * The pre_schedule_event filter fires on any request that schedules a recurring event, front end
	 * included, and before 1.4.0 reaching it meant parsing 90 KB of Inspector. Every line below
	 * is that method's own first three early returns, hoisted one file earlier so they can
	 * prevent the parse rather than merely end the method. The copies stay where they are: the
	 * method is still called directly by the tests, and a guard that exists only in the
	 * trampoline is a guard that is gone the day somebody calls the method from somewhere else.
	 *
	 * The cron and WP-CLI exclusion is not an optimisation. wp-cron.php schedules the next
	 * occurrence of a recurring event before it unschedules the one it is about to run, so at
	 * that moment an identical event genuinely does exist - see the comment on guard_schedule().
	 *
	 * @since 1.4.0
	 *
	 * @param null|bool|WP_Error $mPre     Short-circuit value from an earlier filter.
	 * @param object             $oEvent   The event about to be scheduled.
	 * @param bool               $bWpError Whether the caller wants a WP_Error back.
	 * @return null|bool|WP_Error Untouched, unless the Inspector says otherwise.
	 */
	public static function pre_schedule_event($mPre, $oEvent, $bWpError)
	{
		if(null !== $mPre || !is_object($oEvent) || empty($oEvent->schedule))
		{
			return $mPre;
		}

		if(wp_doing_cron() || (defined('WP_CLI') && WP_CLI))
		{
			return $mPre;
		}

		return cronmon_inspector()->guard_schedule($mPre, $oEvent, $bWpError);
	}

	/**
	 * The overdue check, on shutdown, one priority ahead of dispatch().
	 *
	 * Both guards below already existed: the cron and WP-CLI exclusion at the top of
	 * CRONMON_Alerts::check_overdue(), and the destination test the constructor made before it
	 * hooked shutdown at all. Together they mean a site with alerting off, and every cron request
	 * on a site with it on, never parses the 51 KB the answer lives in.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public static function check_overdue()
	{
		// A cron request is where the cron array is in flux, and WP-CLI is where
		// `wp cron event run --due-now` lives. Same two-clause idiom as spawn_status().
		if(wp_doing_cron() || (defined('WP_CLI') && WP_CLI))
		{
			return;
		}

		if(!self::has_destination(self::settings()))
		{
			return;
		}

		cronmon_alerts()->check_overdue();
	}

	/**
	 * Delivers whatever is in the alert queue, at the very end of the request.
	 *
	 * The destination test stays here so requests without an alert destination do not query
	 * the independent alert rows (or the legacy queue option) on every shutdown.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public static function dispatch()
	{
		if(!self::has_destination(self::settings()))
		{
			return;
		}

		cronmon_alerts()->dispatch();
	}

	/**
	 * Queues a finding raised through do_action('cronmon_alert', $aPayload).
	 *
	 * Unguarded, unlike the two above: this only fires when something has actually raised a
	 * finding, which on a normal request is never. CRONMON_Alerts::enqueue_alert() makes its own
	 * destination test.
	 *
	 * @since 1.4.0
	 *
	 * @param array $aPayload The finding, as assembled by the recorder.
	 * @return void
	 */
	public static function alert($aPayload)
	{
		cronmon_alerts()->enqueue_alert($aPayload);
	}

	/**
	 * Adds this plugin's four tests to Site Health.
	 *
	 * Fires wherever core assembles its Site Health tests: the Site Health screen, its async
	 * checks and the wp_site_health_scheduled_check cron event, which runs every direct test.
	 * Nowhere else, so the Alerts class loads only where its output is about to be read.
	 *
	 * @since 1.4.0
	 *
	 * @param array $aTests Core's test list.
	 * @return array The list with this plugin's tests added.
	 */
	public static function site_status_tests($aTests)
	{
		return cronmon_alerts()->register_site_status_tests($aTests);
	}

	/**
	 * The one piece of wiring that cannot happen at file-load time. Hooked to 'init' 20.
	 *
	 * @since 1.4.0
	 *
	 * @return void
	 */
	public static function init()
	{
		// Action Scheduler ships inside WooCommerce and a few other plugins, and loads on
		// plugins_loaded - which is why this runs here, on 'init' 20, and not from register() at
		// plugin-file-load time, where class_exists() would always be false and would silently
		// stop recording the queue on every WooCommerce site.
		//
		// Registering rather than constructing, for the reason every other trampoline in this
		// file exists: class_exists('ActionScheduler') is true on EVERY request of a WooCommerce
		// site, front-end page views included, so building the recorder here would have parsed
		// the recorder, the store and the settings on all of them - 87 KB, on exactly the sites
		// this feature was written for. The hooks below only fire in a request that is
		// actually executing an action.
		if(!class_exists('ActionScheduler') || !self::recording())
		{
			return;
		}

		// Read from the raw option rather than CRONMON_Settings::get(), which would load 19 KB
		// to answer it. Absent means 'failures', which is what defaults() says and what
		// sanitize() falls back to for an unrecognised value.
		$aSettings = self::settings();
		$sMode     = isset($aSettings['as_mode']) ? (string) $aSettings['as_mode'] : 'failures';

		if('off' === $sMode)
		{
			return;
		}

		add_action('action_scheduler_failed_execution', array(__CLASS__, 'as_failed_execution'), 10, 3);
		add_action('action_scheduler_unexpected_shutdown', array(__CLASS__, 'as_unexpected_shutdown'), 10, 2);

		if('all' === $sMode)
		{
			add_action('action_scheduler_before_execute', array(__CLASS__, 'as_before_execute'), PHP_INT_MIN, 2);
			add_action('action_scheduler_after_execute', array(__CLASS__, 'as_after_execute'), PHP_INT_MAX, 3);
			add_action('action_scheduler_execution_ignored', array(__CLASS__, 'as_drop_action'), PHP_INT_MAX, 1);
			add_action('action_scheduler_canceled_corrupted_action', array(__CLASS__, 'as_drop_action'), PHP_INT_MAX, 1);
			add_action('action_scheduler_failed_validation', array(__CLASS__, 'as_drop_action'), PHP_INT_MAX, 1);
		}
	}

	/**
	 * An Action Scheduler action that threw.
	 *
	 * @since 1.4.0
	 *
	 * @param int    $iActionId The action's id.
	 * @param mixed  $mError    The exception or error Action Scheduler caught.
	 * @param string $sContext  Queue runner context.
	 * @return void
	 */
	public static function as_failed_execution($iActionId, $mError, $sContext = '')
	{
		cronmon_recorder_as()->record_failure($iActionId, $mError, $sContext);
	}

	/**
	 * An Action Scheduler action that died without returning.
	 *
	 * @since 1.4.0
	 *
	 * @param int   $iActionId The action's id.
	 * @param mixed $mError    The last error, as Action Scheduler saw it.
	 * @return void
	 */
	public static function as_unexpected_shutdown($iActionId, $mError)
	{
		cronmon_recorder_as()->record_failure($iActionId, $mError);
	}

	/**
	 * Opens a row for an Action Scheduler action. Only registered in 'all' mode.
	 *
	 * @since 1.4.0
	 *
	 * @param int    $iActionId The action's id.
	 * @param string $sContext  Queue runner context.
	 * @return void
	 */
	public static function as_before_execute($iActionId, $sContext = '')
	{
		cronmon_recorder_as()->open_action($iActionId, $sContext);
	}

	/**
	 * Closes that row. Only registered in 'all' mode.
	 *
	 * @since 1.4.0
	 *
	 * @param int    $iActionId The action's id.
	 * @param object $oAction   The action object, when Action Scheduler passes one.
	 * @param string $sContext  Queue runner context.
	 * @return void
	 */
	public static function as_after_execute($iActionId, $oAction = null, $sContext = '')
	{
		cronmon_recorder_as()->close_action($iActionId, $oAction, $sContext);
	}

	/**
	 * Forgets an opened action Action Scheduler ended without running. Only registered in 'all' mode.
	 *
	 * Hooked to action_scheduler_execution_ignored, action_scheduler_canceled_corrupted_action and
	 * action_scheduler_failed_validation; the id is the one argument all three share.
	 *
	 * @since 2.0.0
	 *
	 * @param int $iActionId The action's id.
	 * @return void
	 */
	public static function as_drop_action($iActionId)
	{
		cronmon_recorder_as()->drop_action($iActionId);
	}

	/**
	 * This plugin's settings, read straight from the option.
	 *
	 * Not CRONMON_Settings::all(). Loading a 19 KB class to read an option that is already in the
	 * alloptions cache would defeat the entire point of this file. The two answers are the same
	 * one: all() is array_merge(defaults(), the option) with no filter and no sanitisation, and
	 * every key read here is read through a helper that supplies the same default all() would.
	 *
	 * @since 1.4.0
	 *
	 * @return array The stored settings, or an empty array when the option is absent or corrupt.
	 */
	public static function settings()
	{
		$aStored = get_option('cronmon_settings', array());

		return is_array($aStored) ? $aStored : array();
	}

	/**
	 * Whether run history recording is switched on.
	 *
	 * The master switch over everything sourced from recorded runs. Read here rather than in the
	 * recorder because a site with recording off should not parse the recorder at all.
	 *
	 * The switch has its own autoloaded option, cronmon_recording_enabled, so the Run History
	 * toggle and a Settings save never rewrite each other. Named literally, since the settings
	 * class's constant would load that class. Until the toggle or the settings class's first read
	 * creates the option, the old key in cronmon_settings still answers.
	 *
	 * @since 1.4.0
	 *
	 * @return bool True unless the setting says otherwise.
	 */
	public static function recording()
	{
		$mOn = get_option('cronmon_recording_enabled', null);

		// ponytail: not migrated here - this file may not load a class to decide - so until an
		// admin screen does it, the absent option costs one query per cron request. Move the
		// migration into cronmon_maybe_upgrade() if that ever shows up.
		if(null === $mOn)
		{
			return self::recording_from(self::settings());
		}

		return '1' === (string) $mOn;
	}

	/**
	 * The master switch's decision, given the settings.
	 *
	 * Pure, so the default can be asserted in tests/run.php, which has no WordPress. It matters
	 * that it is asserted: absent means ON, and getting that backwards would silently stop
	 * recording on every site that has never opened the settings screen. Fails open for the same
	 * reason CRONMON_Boot::recording() does - this is reached from inside the cron
	 * path, where guessing wrong in the other direction is a site that quietly records nothing.
	 *
	 * @since 1.4.0
	 *
	 * @param mixed $aSettings The settings array. Anything else is treated as absent.
	 * @return bool True unless recording_enabled is present and empty.
	 */
	public static function recording_from($aSettings)
	{
		if(!is_array($aSettings))
		{
			return true;
		}

		return !isset($aSettings['recording_enabled']) || !empty($aSettings['recording_enabled']);
	}

	/**
	 * The hook names no run row is written for.
	 *
	 * The cronmon_prune hook is this plugin's own scheduled event and would otherwise log itself,
	 * hourly, forever - a monitoring plugin whose busiest reported hook is the monitoring plugin.
	 * The list is filterable, so a site can add its own. Here rather than on CRONMON_Recorder so
	 * the Inspector reads the same list without parsing the recorder; callers walking the whole
	 * cron array read it once rather than once per timestamp and hook.
	 *
	 * @since 2.0.0
	 *
	 * @return array The filtered list of hook names not to record.
	 */
	public static function excluded_hooks()
	{
		/**
		 * Filters the cron hooks Cron Monitor does not record.
		 *
		 * @since 1.0.0
		 *
		 * @param string[] $aHooks Hook names to skip.
		 */
		return (array) apply_filters('cronmon_excluded_hooks', array('cronmon_prune'));
	}

	/**
	 * Whether alerts are on and have at least one place to go.
	 *
	 * Lived on CRONMON_Alerts until 1.4.0, where it had become the question that loaded 51 KB to
	 * answer "no". CRONMON_Alerts::has_destination() forwards here and its call sites are
	 * unchanged.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $aSettings alerts_enabled bool, webhook_url string, alert_email string.
	 *                         Missing keys read as off and empty.
	 * @return bool True when enabled and at least one of the two addresses is non-blank.
	 */
	public static function has_destination($aSettings)
	{
		if(!is_array($aSettings) || empty($aSettings['alerts_enabled']))
		{
			return false;
		}

		// A channel switched off has no address, however much is typed in its box. Absent reads as
		// on, not off: this method is handed the raw stored option, which on a site that saved its
		// settings before 1.5.0 carries neither key, and reading that as off would silence a
		// webhook that has been delivering for months. Same rule as recording_from() above.
		$sUrl   = self::channel_on($aSettings, 'webhook_enabled') ? trim((string) ($aSettings['webhook_url'] ?? '')) : '';
		$sEmail = self::channel_on($aSettings, 'email_enabled') ? trim((string) ($aSettings['alert_email'] ?? '')) : '';

		return '' !== $sUrl || '' !== $sEmail;
	}

	/**
	 * Whether one alert channel is switched on, given a settings array.
	 *
	 * Pure, and the only place the "absent means on" rule for the two per-channel switches is
	 * written down. Shared with CRONMON_Alerts::settings(), which asks the same question of the
	 * defaults-merged array, so the two cannot drift into disagreeing about an upgraded site.
	 *
	 * @since 1.5.0
	 *
	 * @param mixed  $aSettings The settings array, stored or merged.
	 * @param string $sKey      'webhook_enabled' or 'email_enabled'.
	 * @return bool True unless the key is present and empty.
	 */
	public static function channel_on($aSettings, $sKey)
	{
		return !is_array($aSettings) || !isset($aSettings[$sKey]) || !empty($aSettings[$sKey]);
	}
}
