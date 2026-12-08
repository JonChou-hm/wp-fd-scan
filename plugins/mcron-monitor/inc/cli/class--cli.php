<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * `wp cronmon` - a thin WP-CLI adapter over CRONMON_Store and CRONMON_Inspector.
 *
 * Every command here is a read against work Phases 0-3 already did: no new SQL lives in this
 * class (queries missing from CRONMON_Store belong there, next to the rest of the
 * $wpdb->prepare() discipline), and no verdict, threshold or label is re-derived - `orphans`
 * calls CRONMON_Inspector::get_events() and prints its verdicts verbatim, and `health` calls
 * CRONMON_Inspector::health_findings() the same way the Health screen does. A CLI that disagreed
 * with the screens about what is safe to delete, or what is broken, would be worse than no CLI.
 *
 * @package Cron_Monitor
 * @since   1.1.0
 */
class CRONMON_CLI
{
	/**
	 * Lists recorded cron runs.
	 *
	 * ## OPTIONS
	 *
	 * [--hook=<hook>]
	 * : Only runs of this exact hook name.
	 *
	 * [--status=<status>]
	 * : Only runs with this status: running, ok, warning, fatal, no-callback, interrupted,
	 * starved or paused.
	 *
	 * [--since=<since>]
	 * : Only runs at or after this time, in any format strtotime() accepts, e.g. "-1 day" or
	 * "2026-01-01".
	 *
	 * [--limit=<limit>]
	 * : Max rows to return, 1 to 1000.
	 * ---
	 * default: 20
	 * ---
	 *
	 * [--format=<format>]
	 * : Render format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp cronmon runs --status=fatal --limit=10
	 *     wp cronmon runs --hook=cronmon_prune --since="-7 days" --format=json
	 *
	 * @since 1.1.0
	 *
	 * @param array $aArgs      Positional arguments. Unused.
	 * @param array $aAssocArgs Named arguments, see OPTIONS above.
	 * @return void
	 */
	public function runs($aArgs, $aAssocArgs)
	{
		$sHook   = isset($aAssocArgs['hook']) ? (string) $aAssocArgs['hook'] : '';
		$iStatus = -1;

		if(isset($aAssocArgs['status']))
		{
			$aSlugs  = CRONMON_Store::status_slugs();
			$sStatus = strtolower((string) $aAssocArgs['status']);

			if(!isset($aSlugs[$sStatus]))
			{
				WP_CLI::error(sprintf('Unknown status "%s". Use one of: %s.', $sStatus, implode(', ', array_keys($aSlugs))));
			}

			$iStatus = $aSlugs[$sStatus];
		}

		$fSince = 0.0;

		if(isset($aAssocArgs['since']) && '' !== $aAssocArgs['since'])
		{
			$iSince = strtotime((string) $aAssocArgs['since']);

			if(false === $iSince)
			{
				WP_CLI::error(sprintf('Could not parse --since value "%s".', (string) $aAssocArgs['since']));
			}

			$fSince = (float) $iSince;
		}

		// Validated by the same core schema check, against the same schema, as the REST route's
		// `limit`: "abc", 0 and 5000 are errors here as they are a 400 there, never clamped.
		$iLimit = 20;

		if(isset($aAssocArgs['limit']))
		{
			$mValid = rest_validate_value_from_schema($aAssocArgs['limit'], CRONMON_REST::LIMIT_SCHEMA, 'limit');

			if(is_wp_error($mValid))
			{
				WP_CLI::error($mValid->get_error_message());
			}

			$iLimit = (int) $aAssocArgs['limit'];
		}

		$oStore = cronmon_store();

		if(!$oStore->tables_exist())
		{
			WP_CLI::error('Cron Monitor tables do not exist yet.');
		}

		require_once dirname(__FILE__, 2).'/admin/class--runs-table.php';

		$aRows  = $oStore->find_runs($sHook, $iStatus, $fSince, $iLimit);
		$aItems = array();

		foreach($aRows as $aRow)
		{
			$aItems[] = array(
				'id'            => (int) $aRow['id'],
				'hook'          => (string) $aRow['hook'],
				'status'        => CRONMON_Runs_Table::status_label((int) $aRow['status']),
				// Site-local, matching CRONMON_Runs_Table::column_started() - a UTC gmdate() here
				// would read a different hour than the Runs screen for the same row.
				'started_at'    => wp_date('Y-m-d H:i:s', (int) $aRow['started_at']),
				'duration'      => isset($aRow['duration']) ? (string) $aRow['duration'] : '',
				'memory_peak'   => isset($aRow['memory_peak']) ? (string) $aRow['memory_peak'] : '',
				'queries'       => isset($aRow['queries']) ? (string) $aRow['queries'] : '',
				'error_message' => (string) ($aRow['error_message'] ?? ''),
			);
		}

		WP_CLI\Utils\format_items(
			isset($aAssocArgs['format']) ? (string) $aAssocArgs['format'] : 'table',
			$aItems,
			array('id', 'hook', 'status', 'started_at', 'duration', 'memory_peak', 'queries', 'error_message')
		);
	}

	/**
	 * Prints the same findings the Cron Health screen ranks, and exits non-zero on a critical one.
	 *
	 * Reads a cached or neutral spawn status - see CRONMON_Inspector::spawn_status() - and never
	 * probes: that method already guards outbound HTTP behind wp_doing_cron() ||
	 * (defined('WP_CLI') && WP_CLI), by design, so this command can sit in somebody else's
	 * monitoring crontab without firing a loopback request on every tick. `note` on that array
	 * describes installs with no probe at all (Cavalcade, Cron Control, DISABLE_WP_CRON,
	 * ALTERNATE_WP_CRON) and is never treated as a fault.
	 *
	 * ## OPTIONS
	 *
	 * [--format=<format>]
	 * : Render format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - json
	 *   - yaml
	 *   - csv
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp cronmon health
	 *     wp cronmon health --format=json
	 *
	 * @since 1.1.0
	 *
	 * @param array $aArgs      Positional arguments. Unused.
	 * @param array $aAssocArgs Named arguments, see OPTIONS above.
	 * @return void
	 */
	public function health($aArgs, $aAssocArgs)
	{
		// The same assembly the Cron Health screen renders from, so the two cannot disagree. It
		// never probes under WP_CLI - see this method's docblock and spawn_status() itself.
		$aBundle = cronmon_inspector()->health_report();
		$aReport = $aBundle['report'];
		$aSpawn  = $aBundle['spawn'];

		$aItems = array();

		foreach($aReport['findings'] as $aFinding)
		{
			$aItems[] = array(
				'status'   => (string) $aFinding['status'],
				'title'    => (string) $aFinding['title'],
				'why'      => (string) $aFinding['why'],
				'commands' => implode(' ; ', isset($aFinding['commands']) && is_array($aFinding['commands']) ? $aFinding['commands'] : array()),
			);
		}

		// STDERR only - never STDOUT. Any consumer piping --format=json (or csv/yaml) reads STDOUT
		// as the sole output stream; a prose sentence ahead of it there is unparsable. This note
		// fires exactly on the installs (Cavalcade, Cron Control, DISABLE_WP_CRON, ALTERNATE_WP_CRON)
		// this command's stated audience - a monitoring pipeline - is most likely to run against.
		if('' !== (string) ($aSpawn['note'] ?? ''))
		{
			WP_CLI::warning((string) $aSpawn['note']);
		}

		WP_CLI\Utils\format_items(
			isset($aAssocArgs['format']) ? (string) $aAssocArgs['format'] : 'table',
			$aItems,
			array('status', 'title', 'why', 'commands')
		);

		$iCritical = CRONMON_Inspector::count_critical_findings($aReport['findings']);

		if($iCritical > 0)
		{
			WP_CLI::halt(1);
		}
	}

	/**
	 * Lists scheduled events the Inspector could not confirm are still active, verdict verbatim.
	 *
	 * Calls the exact CRONMON_Inspector::get_events() the Events screen calls and prints its
	 * verdicts back - never re-derives orphan_verdict() or its thresholds. A CLI that disagreed
	 * with the screen about whether an event is safe to delete would be worse than no CLI.
	 *
	 * Verdicts reflect the callbacks registered in *this* request. orphan_verdict() short-circuits
	 * to "active" when static_callbacks() finds a callback in $GLOBALS['wp_filter'] for this
	 * request only - so a hook whose callbacks register solely under is_admin() can read "active"
	 * on the Events screen and "orphaned" here. That is context-dependence, not a re-derived
	 * threshold.
	 *
	 * ## OPTIONS
	 *
	 * [--verdict=<verdict>]
	 * : Only events with this verdict. Any other value is an error, not an empty list.
	 * ---
	 * options:
	 *   - active
	 *   - unknown
	 *   - cron-only
	 *   - orphaned
	 *   - paused
	 *   - excluded
	 * ---
	 *
	 * [--format=<format>]
	 * : Render format.
	 * ---
	 * default: table
	 * options:
	 *   - table
	 *   - csv
	 *   - json
	 *   - yaml
	 *   - count
	 * ---
	 *
	 * ## EXAMPLES
	 *
	 *     wp cronmon orphans
	 *     wp cronmon orphans --verdict=orphaned --format=csv
	 *
	 * @since 1.1.0
	 *
	 * @param array $aArgs      Positional arguments. Unused.
	 * @param array $aAssocArgs Named arguments, see OPTIONS above.
	 * @return void
	 */
	public function orphans($aArgs, $aAssocArgs)
	{
		$sWantVerdict = isset($aAssocArgs['verdict']) ? (string) $aAssocArgs['verdict'] : '';
		$aItems       = array();

		foreach(cronmon_inspector()->get_events() as $aEvent)
		{
			$sVerdict = (string) ($aEvent['verdict']['verdict'] ?? '');

			if('' !== $sWantVerdict && $sWantVerdict !== $sVerdict)
			{
				continue;
			}

			$aItems[] = array(
				'hook'    => (string) $aEvent['hook'],
				'verdict' => $sVerdict,
				'label'   => (string) ($aEvent['verdict']['label'] ?? ''),
			);
		}

		WP_CLI\Utils\format_items(
			isset($aAssocArgs['format']) ? (string) $aAssocArgs['format'] : 'table',
			$aItems,
			array('hook', 'verdict', 'label')
		);
	}
}
