<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * `/wp-json/cronmon/v1` - a thin REST adapter over CRONMON_Store and CRONMON_Inspector.
 *
 * The CLI with a different transport, and held to the same rule: no new SQL, no re-derived
 * verdict, no threshold of its own. `health` calls CRONMON_Inspector::health_report() exactly as
 * the Health screen and `wp cronmon health` do; `runs` calls CRONMON_Store::find_runs() exactly
 * as `wp cronmon runs` does. An endpoint that disagreed with the screen about whether cron is
 * healthy would be worse than no endpoint.
 *
 * Who this is for: an agency with fifty sites and an Uptime Kuma, Zabbix or Better Stack that
 * polls URLs. `wp cronmon health` needs a shell on every host; this needs an Application
 * Password. It is also the one monitor that works on a site with no visitors, which is exactly
 * the site whose cron has quietly stopped.
 *
 * Two things a reader should know:
 *
 *   - Both routes require manage_options. Authentication is whatever the site's REST API
 *     accepts - Application Passwords over HTTPS is the intended path.
 *   - `health` may probe. CRONMON_Inspector::spawn_status() refuses to make its loopback
 *     request to this site's own wp-cron.php under cron and WP-CLI; an authenticated REST
 *     request is neither, so the first call in an hour may trigger that probe, cached for the
 *     hour that follows. That is the same behaviour as the Health screen, and it is what a poller
 *     asking "is cron healthy" wants answered. The readme lists it beside the other outbound
 *     request.
 *
 * @package Cron_Monitor
 * @since   1.2.0
 */
class CRONMON_REST
{
	/** Route namespace, versioned so a breaking change can ship beside the old shape. */
	const REST_NAMESPACE = 'cronmon/v1';

	/**
	 * Schema of the runs route's `limit` argument. `wp cronmon runs --limit` validates against this
	 * same array, so the CLI and the route accept and reject the same values. The ceiling is the
	 * one the Store's own callers use, so one request cannot pull an unbounded result set into memory.
	 */
	const LIMIT_SCHEMA = array(
		'type'    => 'integer',
		'default' => 20,
		'minimum' => 1,
		'maximum' => 1000,
	);

	/** @var CRONMON_Store */
	protected $oStore;

	/** @var CRONMON_Inspector */
	protected $oInspector;

	/**
	 * Hooks route registration. Registers nothing until rest_api_init, so a request that never
	 * touches the REST API pays one add_action().
	 *
	 * @since 1.2.0
	 *
	 * @param CRONMON_Store     $oStore     Shared store instance.
	 * @param CRONMON_Inspector $oInspector Shared inspector instance.
	 * @return void
	 */
	public function __construct($oStore, $oInspector)
	{
		$this->oStore     = $oStore;
		$this->oInspector = $oInspector;
	}

	/**
	 * Registers the two routes. Argument validation is left to the REST server's own schema
	 * handling: an unknown status or a limit of 5000 is rejected with a 400 before the callback
	 * runs, with core's error shape, and nothing here has to re-check it.
	 *
	 * @since 1.2.0
	 *
	 * @return void
	 */
	public function register_routes()
	{
		register_rest_route(self::REST_NAMESPACE, '/health', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array($this, 'health'),
			'permission_callback' => array($this, 'permission'),
		));

		register_rest_route(self::REST_NAMESPACE, '/runs', array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => array($this, 'runs'),
			'permission_callback' => array($this, 'permission'),
			'args'                => array(
				'hook'   => array(
					'type'              => 'string',
					'default'           => '',
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'status' => array(
					'type' => 'string',
					'enum' => array_keys(CRONMON_Store::status_slugs()),
				),
				'since'  => array(
					'type'              => 'string',
					'default'           => '',
					'validate_callback' => 'rest_validate_request_arg',
					'sanitize_callback' => 'sanitize_text_field',
				),
				'limit'  => self::LIMIT_SCHEMA,
			),
		));
	}

	/**
	 * Same capability as every screen and every admin-ajax endpoint in this plugin.
	 *
	 * @since 1.2.0
	 *
	 * @return bool
	 */
	public function permission()
	{
		return current_user_can('manage_options');
	}

	/**
	 * GET /health - the ranked findings the Health screen shows, plus an ok flag to alert on.
	 *
	 * @since 1.2.0
	 *
	 * @return WP_REST_Response
	 */
	public function health()
	{
		$aBundle = $this->oInspector->health_report();

		// Same gate as the Health screen's $bShowPaths.
		return rest_ensure_response(self::format_health($aBundle['report']['findings'], $aBundle['spawn'], !is_multisite() || is_super_admin()));
	}

	/**
	 * GET /runs - recorded runs, newest first, with the same four filters as `wp cronmon runs`.
	 *
	 * @since 1.2.0
	 *
	 * @param WP_REST_Request $oRequest Validated by the args schema in register_routes().
	 * @return WP_REST_Response|WP_Error
	 */
	public function runs($oRequest)
	{
		if(!$this->oStore->tables_exist())
		{
			return new WP_Error('cronmon_no_tables', __('Cron Monitor tables do not exist yet.', 'mcron-monitor'), array('status' => 500));
		}

		$fSince = 0.0;
		$sSince = (string) $oRequest['since'];

		if('' !== $sSince)
		{
			$iSince = strtotime($sSince);

			if(false === $iSince)
			{
				/* translators: %s: the value the caller passed as "since". */
				return new WP_Error('cronmon_bad_since', sprintf(__('Could not parse since value "%s".', 'mcron-monitor'), $sSince), array('status' => 400));
			}

			$fSince = (float) $iSince;
		}

		$aSlugs  = CRONMON_Store::status_slugs();
		$sStatus = (string) ($oRequest['status'] ?? '');
		$iStatus = isset($aSlugs[$sStatus]) ? $aSlugs[$sStatus] : -1;

		$aRows = $this->oStore->find_runs((string) $oRequest['hook'], $iStatus, $fSince, (int) $oRequest['limit']);

		return rest_ensure_response(array_map(array(__CLASS__, 'format_run'), $aRows));
	}

	/**
	 * One run row for a machine: typed, slugged, UTC.
	 *
	 * Differs from `wp cronmon runs` in two deliberate ways. status is the slug rather than the
	 * translated label, because a poller compares it to a string it was configured with, and
	 * started_at is ISO 8601 UTC rather than site-local, because the reader is not standing in
	 * the site's timezone. Unmeasured columns are null, not 0 - an open run has no duration yet,
	 * and 0.0 would claim it took no time.
	 *
	 * Pure: a $wpdb row in, an array out.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $aRow A cronmon_runs row as $wpdb returns it, every column a string or null.
	 * @return array id int, hook string, status string slug, started_at string ISO 8601,
	 *               duration float|null, memory_peak int|null, queries int|null,
	 *               error_message string.
	 */
	public static function format_run($aRow)
	{
		if(!is_array($aRow))
		{
			$aRow = array();
		}

		// Strict search: STATUS_RUNNING is 0, and a loose array_search would match it to anything
		// falsy.
		$mSlug = array_search((int) ($aRow['status'] ?? -1), CRONMON_Store::status_slugs(), true);

		return array(
			'id'            => (int) ($aRow['id'] ?? 0),
			'hook'          => (string) ($aRow['hook'] ?? ''),
			'status'        => false === $mSlug ? 'unknown' : $mSlug,
			'started_at'    => gmdate('c', (int) ($aRow['started_at'] ?? 0)),
			'duration'      => isset($aRow['duration']) ? (float) $aRow['duration'] : null,
			'memory_peak'   => isset($aRow['memory_peak']) ? (int) $aRow['memory_peak'] : null,
			'queries'       => isset($aRow['queries']) ? (int) $aRow['queries'] : null,
			'error_message' => (string) ($aRow['error_message'] ?? ''),
		);
	}

	/**
	 * The health envelope: every finding, a critical count, and one boolean to alert on.
	 *
	 * The ok flag is derived from the count, never carried beside it, so the two cannot disagree. The spawn
	 * note travels too: on a Cavalcade or DISABLE_WP_CRON install no probe is made, and a poller
	 * should be able to tell "did not probe" from "probed and passed".
	 *
	 * Pure: takes what health_report() returned, shapes it.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $aFindings health_report()['report']['findings'].
	 * @param mixed $aSpawn    health_report()['spawn'].
	 * @param bool  $bCommands False empties every finding's commands: the crontab line carries
	 *                         ABSPATH, which on multisite only a network administrator is shown.
	 * @return array ok bool, critical int, note string, findings array of
	 *               status/title/why/commands.
	 */
	public static function format_health($aFindings, $aSpawn, $bCommands = true)
	{
		$aFindings = is_array($aFindings) ? $aFindings : array();
		$aOut      = array();

		foreach($aFindings as $aFinding)
		{
			if(!is_array($aFinding))
			{
				continue;
			}

			$aOut[] = array(
				'status'   => (string) ($aFinding['status'] ?? ''),
				'title'    => (string) ($aFinding['title'] ?? ''),
				'why'      => (string) ($aFinding['why'] ?? ''),
				'commands' => array_values($bCommands && is_array($aFinding['commands'] ?? null) ? $aFinding['commands'] : array()),
			);
		}

		$iCritical = CRONMON_Inspector::count_critical_findings($aFindings);

		return array(
			'ok'       => 0 === $iCritical,
			'critical' => $iCritical,
			'note'     => (string) (is_array($aSpawn) ? ($aSpawn['note'] ?? '') : ''),
			'findings' => $aOut,
		);
	}
}
