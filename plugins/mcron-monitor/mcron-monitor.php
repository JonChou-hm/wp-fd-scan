<?php
/**
 * Plugin Name: Cron Monitor
 * Description: See what your WP-Cron jobs actually did: run history, error logs, timing, duplicates and which plugin owns each event.
 * Version: 2.0.0
 * Requires at least: 6.5
 * Requires PHP: 7.4
 * Author: Magnus V.
 * Text Domain: mcron-monitor
 * Domain Path: /languages
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 *
 * @package Cron_Monitor
 */

defined('ABSPATH') or die('No script kiddies please!');

// Derived from __FILE__, never from a hardcoded folder name: a site owner (or wordpress.org) can
// install this under any directory. DIR and URL carry a trailing slash.
define('CRONMON_PLUGIN_FILE', __FILE__);
define('CRONMON_PLUGIN_DIR', plugin_dir_path(__FILE__));
define('CRONMON_PLUGIN_URL', plugin_dir_url(__FILE__));

// Keep in step with the Version: header above - asset cache-busting keys off it.
define('CRONMON_VERSION', '2.0.0');

// The schema version, and the only copy of it: CRONMON_Store::DB_VERSION is defined from this.
// It lives out here so cronmon_maybe_upgrade() below can compare it against the stored option
// without loading 55 KB of CRONMON_Store to read one integer off the class. Bump it whenever
// CRONMON_Store_Schema changes, and read the history of what each number added in the docblock
// on CRONMON_Store::DB_VERSION.
define('CRONMON_DB_VERSION', 6);

// Register bundled translations on 'init' below. WordPress.org language packs still take
// precedence over the fallback catalogs in this plugin's languages directory.

/**
 * Maps this plugin's class names onto their files.
 *
 * An explicit table rather than a name transform. Two of the twenty entries do not follow the
 * pattern a transform would have to assume - CRONMON_Main sits at the root and CRONMON_Recorder_AS
 * is in class--recorder-as.php - and a mis-resolved autoload is a fatal on somebody else's site.
 * So the table is written out, and the file that is missing is the file that was never added to it.
 *
 * Class-constant access autoloads too, which is what keeps the twenty-odd CRONMON_Store::STATUS_*
 * references in the recorder and the REST adapter working with no change.
 *
 * @since 1.4.0
 *
 * @param string $sClass Class being autoloaded, from spl_autoload_register.
 * @return void
 */
function cronmon_autoload($sClass)
{
	static $aMap = array(
		'CRONMON_Main'         => 'class--main.php',
		'CRONMON_Store_Schema' => 'inc/store/class--store-schema.php',
		'CRONMON_Store'        => 'inc/store/class--store.php',
		'CRONMON_Changelog'    => 'inc/changelog/class--changelog.php',
		'CRONMON_Recorder'     => 'inc/recorder/class--recorder.php',
		'CRONMON_Recorder_AS'  => 'inc/recorder/class--recorder-as.php',
		'CRONMON_Functions'    => 'inc/functions/class--functions.php',
		'CRONMON_Settings'     => 'inc/settings/class--settings.php',
		'CRONMON_Inspector'    => 'inc/inspector/class--inspector.php',
		'CRONMON_Alerts'       => 'inc/alerts/class--alerts.php',
		'CRONMON_Schedule'     => 'inc/schedule/class--schedule.php',
		'CRONMON_Pauser'       => 'inc/control/class--pauser.php',
		'CRONMON_Schedules'    => 'inc/control/class--schedules.php',
		'CRONMON_Control'      => 'inc/control/class--control.php',
		'CRONMON_REST'         => 'inc/rest/class--rest.php',
		'CRONMON_CLI'          => 'inc/cli/class--cli.php',
		'CRONMON_Attribution'  => 'inc/attribution/class--attribution.php',
		'CRONMON_Admin'        => 'inc/admin/class--admin.php',
		'CRONMON_Events_Table' => 'inc/admin/class--events-table.php',
		'CRONMON_Runs_Table'   => 'inc/admin/class--runs-table.php',
	);

	if(isset($aMap[$sClass]))
	{
		require_once CRONMON_PLUGIN_DIR.$aMap[$sClass];
	}
}

spl_autoload_register('cronmon_autoload');

// The only file this plugin reads unconditionally besides this one. It holds every hook a
// non-admin request attaches, and forwards each to the class that owns it only once the callback
// has fired and its own guard has passed. tests/test-loadmap.php fails if a second require
// appears here.
require_once dirname(__FILE__).'/inc/boot/class--boot.php';

// At file-load time, deliberately. Three of the hooks registered in there fire before 'init' 20
// on a real site: wp-cron.php reads pre_get_ready_cron_jobs before 'init' has run in that request
// at all, and pre_schedule_event and cron_schedules both fire whenever another plugin schedules
// something on 'plugins_loaded'. See the comment block on cronmon_recorder() for the full
// reasoning, which predates this file layout and is unchanged by it.
CRONMON_Boot::register();

/**
 * The one CRONMON_Store instance for this request.
 *
 * Built lazily and shared rather than constructed per subsystem, so that "which object owns the
 * tables" has exactly one answer. The store holds no per-request state, so this is about clarity
 * rather than cost.
 *
 * @since 1.0.0
 *
 * @return CRONMON_Store The shared instance, constructed on the first call.
 */
function cronmon_store()
{
	static $oStore = null;

	if(null === $oStore)
	{
		$oStore = new CRONMON_Store();
	}

	return $oStore;
}

/**
 * The one CRONMON_Inspector instance for this request.
 *
 * Same shape as cronmon_store(), and same reason: the pre_schedule_event trampoline in
 * CRONMON_Boot, CRONMON_REST and the admin screens all want the Inspector, and all three should
 * be looking at one object with one component cache.
 *
 * The attribution argument reproduces what CRONMON_Main did before 1.4.0, and the is_admin()
 * check is load-bearing rather than tidy. Attribution is 20 KB of reflection whose only consumer
 * is the Events screen; passing null outside wp-admin is what keeps it off every other request.
 * Passing null everywhere would be worse than a byte count - the Events screen's Source column
 * reads this object, and would silently empty out on any request where a filter reached the
 * Inspector before 'init' 20 built it.
 *
 * @since 1.4.0
 *
 * @return CRONMON_Inspector The shared instance, constructed on the first call.
 */
function cronmon_inspector()
{
	static $oInspector = null;

	if(null === $oInspector)
	{
		$oInspector = new CRONMON_Inspector(cronmon_store(), is_admin() ? new CRONMON_Attribution() : null);
	}

	return $oInspector;
}

/**
 * The one CRONMON_Alerts instance for this request.
 *
 * @since 1.4.0
 *
 * @return CRONMON_Alerts The shared instance, constructed on the first call.
 */
function cronmon_alerts()
{
	static $oAlerts = null;

	if(null === $oAlerts)
	{
		$oAlerts = new CRONMON_Alerts(cronmon_store());
	}

	return $oAlerts;
}

/**
 * Runs the retention pruner. Hooked to this plugin's own cronmon_prune event.
 *
 * The cronmon_prune hook is on the recorder's exclusion list, so this function's own run is never logged -
 * a monitoring plugin whose busiest reported hook is itself would be a joke at its own expense,
 * and an hourly self-referential row forever is a real storage cost.
 *
 * The CRONMON_Settings::all() call here does not breach the rule that the boot file may not load
 * a class to make a decision: this is inside a callback that has already fired, on an hourly
 * event, and it needs three retention numbers that exist nowhere else. It lives in this file
 * rather than in class--boot.php so that the boot file's own no-CRONMON-classes rule stays a
 * straight assertion in tests/test-loadmap.php with no exception carved into it.
 *
 * @since 1.4.0
 *
 * @return void
 */
function cronmon_prune()
{
	// A failed schema install leaves the stored version behind until cronmon_maybe_upgrade()
	// retries it, and the tables may not exist until then. The option is autoloaded, so free.
	if((int) get_option('cronmon_db_version', 0) !== CRONMON_DB_VERSION)
	{
		return;
	}

	$aSettings = CRONMON_Settings::all();

	cronmon_store()->prune(
		(int) $aSettings['success_hours'],
		(int) $aSettings['failure_days'],
		(int) $aSettings['max_rows']
	);
}

/**
 * The one CRONMON_Recorder_AS instance for this request.
 *
 * Action Scheduler is a second queue running alongside WP-Cron on any WooCommerce site, and it is
 * invisible to the WP-Cron recorder. Built from CRONMON_Boot::init() only when that queue is
 * actually present.
 *
 * @since 1.4.0
 *
 * @return CRONMON_Recorder_AS The shared instance, constructed on the first call.
 */
function cronmon_recorder_as()
{
	static $oRecorderAS = null;

	if(null === $oRecorderAS)
	{
		$oRecorderAS = new CRONMON_Recorder_AS(cronmon_store());
	}

	return $oRecorderAS;
}

/**
 * The one CRONMON_Schedule instance for this request. Pins recurring events to a wall-clock time.
 *
 * @since 1.4.0
 *
 * @return CRONMON_Schedule The shared instance, constructed on the first call.
 */
function cronmon_schedule()
{
	static $oSchedule = null;

	if(null === $oSchedule)
	{
		$oSchedule = new CRONMON_Schedule(cronmon_store());
	}

	return $oSchedule;
}

/**
 * The one CRONMON_Schedules instance for this request. Owns the site's custom cron schedules.
 *
 * @since 1.4.0
 *
 * @return CRONMON_Schedules The shared instance, constructed on the first call.
 */
function cronmon_schedules()
{
	static $oSchedules = null;

	if(null === $oSchedules)
	{
		$oSchedules = new CRONMON_Schedules();
	}

	return $oSchedules;
}

/**
 * The one CRONMON_REST instance for this request.
 *
 * @since 1.4.0
 *
 * @return CRONMON_REST The shared instance, constructed on the first call.
 */
function cronmon_rest()
{
	static $oREST = null;

	if(null === $oREST)
	{
		$oREST = new CRONMON_REST(cronmon_store(), cronmon_inspector());
	}

	return $oREST;
}

/**
 * Compares the stored schema version against this build's, and loads the Store only when they
 * differ.
 *
 * Checked on every load rather than on activation alone, for the reason it always was: activation
 * does not fire when a plugin is updated in place, and the recorder would then write against last
 * version's schema. What is new in 1.4.0 is that the check no longer parses 55 KB of Store to
 * perform one integer comparison against an option that is already in the alloptions cache.
 *
 * CRONMON_Store::maybe_upgrade() keeps its own identical guard. The duplication is deliberate:
 * the method is still correct when called directly, which cronmon_activate_plugin() and the
 * tests both do.
 *
 * @since 1.4.0
 *
 * @return void
 */
function cronmon_maybe_upgrade()
{
	if((int) get_option('cronmon_db_version', 0) === CRONMON_DB_VERSION)
	{
		return;
	}

	// A failed install leaves the version behind, so without this every request would re-run
	// dbDelta() against a database that just refused it. Only reached while the version
	// mismatches, so the transient read costs nothing on a healthy site.
	if(get_transient('cronmon_install_retry'))
	{
		return;
	}

	if(!cronmon_store()->maybe_upgrade())
	{
		set_transient('cronmon_install_retry', 1, 5 * MINUTE_IN_SECONDS);
		return;
	}

	cronmon_schedule_pruner();
}

add_action('plugins_loaded', 'cronmon_maybe_upgrade');

/**
 * Schedules the hourly pruner if nothing has already.
 *
 * Shared by cronmon_activate_plugin(), cronmon_maybe_upgrade() and the load-{hook} action of
 * each of this plugin's screens (CRONMON_Admin::register_menu()): the second is what gives a
 * multisite subsite - which never ran activation - its own pruner, once its db_version option
 * mismatches CRONMON_DB_VERSION and self-heals, and the third is what retries a
 * wp_schedule_event() call either of the other two made that failed.
 *
 * @since 1.5.2
 *
 * @return void
 */
function cronmon_schedule_pruner()
{
	if(!wp_next_scheduled('cronmon_prune'))
	{
		wp_schedule_event(time() + HOUR_IN_SECONDS, 'hourly', 'cronmon_prune');
	}
}

/**
 * The one CRONMON_Recorder instance for this request, built on first use.
 *
 * The hooks it answers are registered by CRONMON_Boot::register(), HERE, at file-load time, and
 * unconditionally. Two reasons, and both are bugs if that registration is moved:
 *
 * 1. Not from CRONMON_Main. Main boots on 'init' priority 20 and, from 1.4.0, only in wp-admin. A
 *    cron request is not an admin request, and the pre_get_ready_cron_jobs filter must already be
 *    attached before anything calls wp_get_ready_cron_jobs() - which wp-cron.php does at its line
 *    84, before 'init' has run in that request at all.
 *
 * 2. Not behind a wp_doing_cron() check at load time. Under ALTERNATE_WP_CRON the DOING_CRON
 *    constant is defined inside wp-cron.php, which spawn_cron() require_once's inline on
 *    'wp_loaded' - long after this file has loaded. A guard there would silently disable the
 *    recorder on exactly the path the pre_get_ready_cron_jobs anchor exists to cover.
 *
 * What 1.4.0 changed is only that registering the filter no longer costs 58 KB of parsing on
 * every front-end page view. The callback checks wp_doing_cron() when it fires, which is a
 * different question asked at a different time, and by then the answer is reliable.
 *
 * @since 1.4.0
 *
 * @return CRONMON_Recorder The shared instance, constructed on the first call.
 */
function cronmon_recorder()
{
	static $oRecorder = null;

	if(null === $oRecorder)
	{
		$oRecorder = new CRONMON_Recorder(cronmon_store());
	}

	return $oRecorder;
}

/**
 * Whether a recorder has already been built this request, WITHOUT building one.
 *
 * The shutdown and cronmon_log trampolines ask this. A request that never opened a run has no
 * error handler installed and nothing to close, so constructing a recorder in order to discover
 * that would be the one load this release exists to avoid.
 *
 * @since 1.4.0
 *
 * @return bool True only when cronmon_recorder() has already run.
 */
function cronmon_recorder_exists()
{
	return class_exists('CRONMON_Recorder', false);
}

register_activation_hook(__FILE__, 'cronmon_activate_plugin');
/**
 * Activation hook: create the tables and schedule the pruner.
 *
 * The schema is also checked on every load by CRONMON_Store::maybe_upgrade(), because activation
 * does not fire when a plugin is updated in place. This hook is the first-install path and the
 * place the plugin's one scheduled event is created.
 *
 * On a network activation, every other site only gets its pruner here - not install() too, which
 * would run this request's schema install on every site in the network. Its tables self-heal
 * lazily the same way an upgrade does, the first time cronmon_maybe_upgrade() sees that site's
 * db_version option mismatch CRONMON_DB_VERSION.
 *
 * @since 1.0.0
 *
 * @param bool $bNetworkWide Whether the plugin is being activated for the entire network.
 *
 * @return void
 */
function cronmon_activate_plugin($bNetworkWide = false)
{
	$oStore = new CRONMON_Store();
	if($oStore->install())
	{
		cronmon_schedule_pruner();
	}

	if($bNetworkWide && is_multisite())
	{
		// ponytail: unbatched loop over every site in one request, same ceiling as
		// uninstall.php's - batch it if a very large network reports a timeout here.
		$aSiteIDs = get_sites(array('fields' => 'ids', 'number' => 0));

		foreach($aSiteIDs as $iSiteID)
		{
			switch_to_blog($iSiteID);
			cronmon_schedule_pruner();
			restore_current_blog();
		}
	}
}

register_deactivation_hook(__FILE__, 'cronmon_deactivate_plugin');
/**
 * Deactivation hook: remove the one event this plugin schedules.
 *
 * Not optional housekeeping. A deactivated plugin that leaves a scheduled event behind has
 * created exactly the orphan this plugin exists to find, and the Events screen would have to
 * report its own author. Nothing else is touched: deactivation is reversible and routine, and
 * the tables and options are removed by uninstall.php on deletion.
 *
 * @since 1.0.0
 *
 * @param bool $bNetworkWide Whether the plugin is being deactivated for the entire network.
 *
 * @return void
 */
function cronmon_deactivate_plugin($bNetworkWide = false)
{
	if(!$bNetworkWide || !is_multisite())
	{
		wp_clear_scheduled_hook('cronmon_prune');
	}
	else
	{
		// ponytail: unbatched loop over every site in one request, same ceiling as
		// uninstall.php's - batch it if a very large network reports a timeout here.
		$aSiteIDs = get_sites(array('fields' => 'ids', 'number' => 0));

		foreach($aSiteIDs as $iSiteID)
		{
			switch_to_blog($iSiteID);

			// Site's own active_plugins still lists us: it's running the plugin, not a
			// deactivated one, so clearing the event here would leave it active with
			// nothing pruning until the next visit to its screens reschedules it.
			if(!in_array(plugin_basename(CRONMON_PLUGIN_FILE), (array) get_option('active_plugins', array()), true))
			{
				wp_clear_scheduled_hook('cronmon_prune');
			}

			restore_current_blog();
		}
	}
}

if(defined('WP_CLI') && WP_CLI)
{
	require_once dirname(__FILE__).'/inc/cli/class--cli.php';
	WP_CLI::add_command('cronmon', 'CRONMON_CLI');
}

add_action('init', 'cronmon_init_plugin', 20);
/**
 * Boots the plugin on 'init'.
 *
 * CRONMON_Main is built only in wp-admin since 1.4.0. What it owns is the screens, the settings
 * registration and the shared Functions helper, and every hook it used to register outside
 * wp-admin now lives in CRONMON_Boot, attached at file-load time - earlier than this, not later.
 * Nothing reaches into the $oCRONMONMain global any more either: the four call sites that did
 * were replaced with the cronmon_inspector() and cronmon_alerts() accessors, which is why this
 * needs no WP_CLI clause to keep `wp cronmon health` working.
 *
 * The pruner schedule is not self-healed here: that runs only when one of this plugin's own
 * screens loads, see CRONMON_Admin::register_menu().
 *
 * @since 1.0.0
 *
 * @return void
 */
function cronmon_init_plugin()
{
	load_plugin_textdomain('mcron-monitor', false, dirname(plugin_basename(CRONMON_PLUGIN_FILE)).'/languages');

	CRONMON_Boot::init();

	if(!is_admin())
	{
		return;
	}

	global $oCRONMONMain;
	// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- it is prefixed, just not at position 0: this codebase puts the CRONMON prefix after the Hungarian type letter, so the name is $o + CRONMON + Main.
	$oCRONMONMain = new CRONMON_Main();
}
