<?php
defined('ABSPATH') or die('No script kiddies please!');

if(!class_exists('WP_List_Table'))
{
	require_once ABSPATH.'wp-admin/includes/class-wp-list-table.php';
}

/**
 * The Run History table: one row per recorded cron event firing.
 *
 * This is the only place outside CRONMON_Store that queries the plugin's tables, and only
 * because paging, sorting and filtering a list table is the list table's job - pushing that into
 * the store would mean inventing a query language for it instead.
 *
 * Two rules here are security, not house style:
 *
 *  - ORDER BY is chosen from a hardcoded allowlist with in_array(..., true) and the direction is
 *    resolved from a comparison. Neither is ever interpolated from the query string.
 *  - Every value is a prepare() placeholder, including the LIKE pattern, which goes through
 *    $wpdb->esc_like() first.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Runs_Table extends WP_List_Table
{
	/** Runs shown per page. */
	const PER_PAGE = 50;

	/**
	 * A RUNNING row older than this was not left open by a slow callback; the process is gone.
	 *
	 * An hour is far past any sane max_execution_time, so nothing legitimate is still running.
	 */
	const KILLED_AFTER = HOUR_IN_SECONDS;

	/** @var CRONMON_Store Supplies the table name and the status constants. */
	protected $oStore;

	/** @var string Nonced CSV export URL for the filtered view, set by
	 *              CRONMON_Admin::render_runs_page(). The nonce is minted there, next to the
	 *              handler that checks it. */
	public $sExportUrl = '';

	/** @var array WP Crontrol's paused-hook map, read once per request. */
	protected $aPaused = array();

	/** @var bool Whether the current page holds at least one fatal, so the view can explain it once. */
	protected $bHasFatal = false;

	/** Runs behind each sparkline. Ten is two rows of a five-minute event and a fortnight of a daily one. */
	const SPARK_RUNS = 10;

	/** @var array<string,array> Hook name => its last few runs, for the sparklines. Filled once per page. */
	protected $aSparklines = array();

	/**
	 * @var array<string,array> "hook|args_hash" => that event's current arguments, read from the
	 *                          live cron option. Filled once per page.
	 */
	protected $aArgsByKey = array();

	/**
	 * @var array<string,array<string,int>> Hook => args_hash => earliest live timestamp, read from
	 *                                      the cron option once per page for the Retry link.
	 */
	protected $aLiveEvents = array();

	/** @var float A RUNNING row started before this is a killed one. Fixed once per page. */
	protected $fKilled = 0.0;

	/** @var array Hook => mixed, every hook paused here or in WP Crontrol. Read once per page, for Retry. */
	protected $aPausedAny = array();

	/** @var bool Whether run recording is on. Read once per page, for Retry. */
	protected $bRecording = false;

	/** @var array Hook names the recorder skips (cronmon_excluded_hooks). Read once per page, for Retry. */
	protected $aExcluded = array();

	/** @var CRONMON_Attribution|null Built on first use; reflection is the expensive part. */
	protected $oAttribution = null;

	/**
	 * @var array<string,array> Hook name => that hook's live CRONMON_Attribution::resolve() result.
	 *                          Filled once per page, one reflection pass per distinct hook rather
	 *                          than one per row.
	 */
	protected $aLocationsByHook = array();

	/** @var array|null The validated $_GET filters, read once per request. Null until filters() first runs. */
	protected $aFilters = null;

	/** @var array|null Stored status => row count from status_rows(). Null until it first runs. */
	protected $aStatusRows = null;

	/**
	 * Stores the Store this table reads its rows from.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Store $oStore The one instance that answers for both tables.
	 * @return void
	 */
	public function __construct($oStore)
	{
		parent::__construct(array(
			'singular' => 'cronmon-run',
			'plural'   => 'cronmon-runs',
			'ajax'     => false,
		));

		$this->oStore = $oStore;
	}

	/**
	 * The label for each status constant.
	 *
	 * @since 1.0.0
	 *
	 * @param int $iStatus One of the CRONMON_Store::STATUS_* constants.
	 * @return string Unescaped; the caller escapes at output.
	 */
	public static function status_label($iStatus)
	{
		$aLabels = self::status_labels();

		return isset($aLabels[(int) $iStatus]) ? $aLabels[(int) $iStatus] : __('Unknown', 'mcron-monitor');
	}

	/**
	 * Every status, in constant order, for the filter dropdown and the badges.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int,string> STATUS_* constant => translated label. Keyed by the constant, not
	 *                           by a slug, so the dropdown's values are already the SQL values.
	 */
	public static function status_labels()
	{
		return array(
			CRONMON_Store::STATUS_RUNNING     => __('Running', 'mcron-monitor'),
			CRONMON_Store::STATUS_OK          => __('OK', 'mcron-monitor'),
			CRONMON_Store::STATUS_WARNING     => __('Warning', 'mcron-monitor'),
			CRONMON_Store::STATUS_FATAL       => __('Fatal', 'mcron-monitor'),
			CRONMON_Store::STATUS_NO_CALLBACK => __('No callback', 'mcron-monitor'),
			CRONMON_Store::STATUS_INTERRUPTED => __('Interrupted', 'mcron-monitor'),
			CRONMON_Store::STATUS_STARVED     => __('Starved', 'mcron-monitor'),
			CRONMON_Store::STATUS_PAUSED      => __('Paused', 'mcron-monitor'),
		);
	}

	/**
	 * Declares this table's columns and their headings, in display order.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string> Column id => heading.
	 */
	public function get_columns()
	{
		return array(
			'status'    => __('Status', 'mcron-monitor'),
			'hook'      => __('Hook', 'mcron-monitor'),
			'started'   => __('Started', 'mcron-monitor'),
			'duration'  => __('Duration', 'mcron-monitor'),
			'memory'    => __('Memory added', 'mcron-monitor'),
			'queries'   => __('Queries', 'mcron-monitor'),
			'callbacks' => __('Callbacks', 'mcron-monitor'),
			'error'     => __('Error', 'mcron-monitor'),
		);
	}

	/**
	 * Declares which columns core's list table sorting UI may sort by.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,array> Sortable column id => array(database column, is default).
	 */
	public function get_sortable_columns()
	{
		return array(
			'status'   => array('status', false),
			'hook'     => array('hook', false),
			'started'  => array('started_at', true),
			'duration' => array('duration', false),
			'memory'   => array('memory_peak', false),
			'queries'  => array('queries', false),
		);
	}

	/**
	 * Reads one page of rows and the total behind it.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function prepare_items()
	{
		$iTotal = $this->count_rows();
		$iPage  = CRONMON_Functions::clamp_page($this->get_pagenum(), $iTotal, self::PER_PAGE);

		$this->items   = $this->fetch_rows(self::PER_PAGE, ($iPage - 1) * self::PER_PAGE);
		$this->aPaused = $this->paused_hooks();
		$aHooks        = array();

		foreach($this->items as $aRow)
		{
			$aHooks[] = (string) $aRow['hook'];

			if(CRONMON_Store::STATUS_FATAL === (int) $aRow['status'])
			{
				$this->bHasFatal = true;
			}
		}

		// One query for the whole page, not one per row: see CRONMON_Store::recent_runs_by_hook().
		$this->aSparklines = $this->oStore->recent_runs_by_hook($aHooks, self::SPARK_RUNS);

		// One resolve() per distinct hook, not one per row - reflection is the expensive part of
		// attribution, and a page of 50 runs is usually a handful of hooks firing repeatedly.
		$this->aLocationsByHook = array();

		foreach(array_unique($aHooks) as $sHook)
		{
			$this->aLocationsByHook[$sHook] = $this->attribution()->resolve($sHook);
		}

		// Best effort only: cronmon_runs stores the md5 and nothing else, by design - the readme
		// promises argument values are never stored. Resolving against the events currently in
		// the cron option is the only source of real values this screen is allowed to touch, and
		// it will miss a run whose event has since fired once, changed args or been deleted.
		$this->aArgsByKey  = array();
		$this->aLiveEvents = array();
		$this->fKilled     = (float) (time() - self::KILLED_AFTER);
		$this->aPausedAny  = CRONMON_Pauser::paused_hooks() + $this->aPaused;
		$this->bRecording  = CRONMON_Boot::recording();
		$this->aExcluded   = CRONMON_Boot::excluded_hooks();

		foreach(CRONMON_Inspector::group_events(_get_cron_array()) as $aEvent)
		{
			$this->aArgsByKey[$aEvent['hook'].'|'.$aEvent['args_hash']] = $aEvent['args'];

			// The same pass feeds Retry. group_events() is timestamp-ascending, so the first
			// occurrence kept is the next one due - the one Run now on the Events screen would move.
			if(!isset($this->aLiveEvents[$aEvent['hook']][$aEvent['args_hash']]))
			{
				$this->aLiveEvents[$aEvent['hook']][$aEvent['args_hash']] = $aEvent['timestamp'];
			}
		}

		$this->set_pagination_args(array(
			'total_items' => $iTotal,
			'per_page'    => self::PER_PAGE,
			'total_pages' => (int) ceil($iTotal / self::PER_PAGE),
		));

		$this->_column_headers = array($this->get_columns(), array(), $this->get_sortable_columns(), 'hook');
	}

	/**
	 * Whether the current page of rows includes at least one fatal.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether this page holds a fatal, so the view can print the Recovery Mode note once.
	 */
	public function has_fatal()
	{
		return $this->bHasFatal;
	}

	/**
	 * One page of run rows, filtered, sorted and prepared.
	 *
	 * Public because the CSV export is defined as "the current filtered view", and that means
	 * exactly this query with a larger limit rather than a second query that might drift from it.
	 *
	 * @since 1.0.0
	 *
	 * @param int $iLimit  Rows to read.
	 * @param int $iOffset Rows to skip.
	 * @return array[] Associative rows.
	 */
	public function fetch_rows($iLimit, $iOffset)
	{
		global $wpdb;

		$aParams = array($this->oStore->runs_table());
		$sWhere  = $this->where_clause($aParams);
		$aOrder  = $this->order_clause();

		// The placeholder count is dynamic because the WHERE clause is, but where_clause() pushes
		// exactly one value onto $aParams for each placeholder it adds, in the same order, after
		// the table name for the leading %i; the three appended here fill ORDER BY %i and the
		// trailing LIMIT %d OFFSET %d. The direction is one of two literals, never the request's.
		array_push($aParams, $aOrder['column'], (int) $iLimit, (int) $iOffset);
		$sDirection = $aOrder['asc'] ? 'ASC' : 'DESC';

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; $sWhere is literal placeholder fragments from where_clause() and $sDirection is ASC or DESC, every identifier and value is a prepare() argument, and a list table shows current rows, so caching it would only make it wrong.
		$aRows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE {$sWhere} ORDER BY %i {$sDirection} LIMIT %d OFFSET %d", $aParams), ARRAY_A);

		return is_array($aRows) ? $aRows : array();
	}

	/**
	 * How many rows the current filters match.
	 *
	 * @since 1.0.0
	 *
	 * @return int Row count, used only to size the pager.
	 */
	public function count_rows()
	{
		global $wpdb;

		// Failed spans several statuses plus an age test on running rows, which the per-status
		// counts below cannot answer, so that one view pays for a COUNT(*) of its own. Untrusted:
		// the filters; what stops them is where_clause() - literal fragments, values as arguments.
		if($this->filters()['failed'])
		{
			$aParams = array($this->oStore->runs_table());
			$sWhere  = $this->where_clause($aParams);

			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; $sWhere is literal placeholder fragments from where_clause(), the table and every value are prepare() arguments, and the pager has to match the rows the same request shows.
			return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM %i WHERE {$sWhere}", $aParams));
		}

		// Derived from the per-status counts the pills need anyway rather than a COUNT(*) of its
		// own: at the row cap each is a scan of its own, and the pills cannot do without theirs.
		// The status filter only ever names a known status, so this is the same number.
		$aRows   = $this->status_rows();
		$mStatus = $this->filters()['status'];

		return null === $mStatus ? (int) array_sum($aRows) : (int) ($aRows[$mStatus] ?? 0);
	}

	/** Hours behind the "Last 24 hours" range preset. The other preset, "All retained", is 0 - no filter. */
	const RANGE_24H = 24;

	/** The longest hours-ago window ?cronmon_since may ask for: 366 days. Longer is ignored. */
	const RANGE_MAX_HOURS = 8784;

	/** Longest hook search term kept: the longest hook name the plugin accepts. */
	const SEARCH_MAX = 191;

	/**
	 * The filters this request asked for, each one validated.
	 *
	 * Read from $_GET once and kept on the instance: a list table render calls this many times
	 * over (counts, nav links, the query itself), and $_GET does not change mid-request.
	 *
	 * Untrusted: every $_GET value. What stops it: each key is read alone, unslashed and sanitized
	 * in the same statement, then validated - status against the label list, since as digits in
	 * range, failed as the exact value '1', the dates by CRONMON_Store::date_range_utc(), and the
	 * search cut to SEARCH_MAX. Nothing here is trusted by where_clause() beyond being a value.
	 *
	 * @since 1.5.1
	 *
	 * @return array status int|null, failed bool, search string, from string (Y-m-d), to string
	 *               (Y-m-d), from_utc float|null, to_utc float|null (exclusive), range_refused
	 *               bool, since int hours-ago (0 means no range preset is active).
	 */
	protected function filters()
	{
		if(null !== $this->aFilters)
		{
			return $this->aFilters;
		}

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- read-only filtering of a list table; every value is validated here and reaches SQL only as a placeholder.
		$sStatus = isset($_GET['cronmon_status']) ? sanitize_text_field(wp_unslash($_GET['cronmon_status'])) : '';
		$sFailed = isset($_GET['cronmon_failed']) ? sanitize_key(wp_unslash($_GET['cronmon_failed'])) : '';
		$sSearch = isset($_GET['s']) ? sanitize_text_field(wp_unslash($_GET['s'])) : '';
		$sFrom   = isset($_GET['cronmon_from']) ? sanitize_text_field(wp_unslash($_GET['cronmon_from'])) : '';
		$sTo     = isset($_GET['cronmon_to']) ? sanitize_text_field(wp_unslash($_GET['cronmon_to'])) : '';
		$sSince  = isset($_GET['cronmon_since']) ? sanitize_text_field(wp_unslash($_GET['cronmon_since'])) : '';
		// phpcs:enable WordPress.Security.NonceVerification.Recommended

		// A hook name is at most 191 characters, so a longer term can never match; cut rather than
		// sent whole into a LIKE scan.
		$sSearch = mb_substr($sSearch, 0, self::SEARCH_MAX);

		// Refused as a pair, never repaired: one bad date or From after To ignores the whole range.
		$aRange = CRONMON_Store::date_range_utc($sFrom, $sTo, wp_timezone_string());

		// I-05: absint() took "-24" as 24 and any huge number as an hours-ago window whose arithmetic
		// overflows. Digits alone, 1 to RANGE_MAX_HOURS; anything else is ignored, as no preset.
		$iSince = ('' !== $sSince && ctype_digit($sSince)) ? (int) $sSince : 0;
		$iSince = ($iSince >= 1 && $iSince <= self::RANGE_MAX_HOURS) ? $iSince : 0;

		// ctype_digit() before the cast: STATUS_RUNNING is 0, and (int) of any non-numeric string
		// is also 0, so "?cronmon_status=garbage" would otherwise be silently accepted as the
		// Running filter instead of falling back to no filter at all.
		$bStatus = '' !== $sStatus && ctype_digit($sStatus) && in_array((int) $sStatus, array_keys(self::status_labels()), true);

		$this->aFilters = array(
			'status'        => $bStatus ? (int) $sStatus : null,
			// A status names one exact view; failed is the alternative to it, never stacked on it.
			'failed'        => !$bStatus && '1' === $sFailed,
			'search'        => $sSearch,
			'from'          => null === $aRange ? '' : $sFrom,
			'to'            => null === $aRange ? '' : $sTo,
			'from_utc'      => null === $aRange ? null : $aRange['from'],
			'to_utc'        => null === $aRange ? null : $aRange['to'],
			'range_refused' => null === $aRange,
			'since'         => $iSince,
		);

		return $this->aFilters;
	}

	/**
	 * The notice for a date range that was asked for and refused, or '' when there is none.
	 *
	 * Untrusted: nothing - the text is fixed and never repeats the request's dates. The view
	 * escapes it.
	 *
	 * @since 2.0.0
	 *
	 * @return string Translated, unescaped.
	 */
	public function filter_notice()
	{
		if(!$this->filters()['range_refused'])
		{
			return '';
		}

		return __('The date range was not applied. Each date must be a real calendar date, and the From date cannot be after the To date.', 'mcron-monitor');
	}

	/**
	 * How many rows each status matches under everything EXCEPT the status filter.
	 *
	 * The counts are what make the filter pills worth having: "Fatal 21" is a reason to click and
	 * "Fatal 0" is a reason not to, and neither is knowable from a dropdown. Deliberately blind to
	 * the status filter itself - a pill row that recounted itself after every click would show
	 * every status at zero except the one already selected.
	 *
	 * @since 1.0.0
	 *
	 * @return array<int,int> STATUS_* constant => row count. Every status is present, including
	 *                        the ones at zero, because an absent pill reads as an absent feature.
	 */
	public function status_counts()
	{
		$aRows = $this->status_rows();
		$aOut  = array_fill_keys(array_keys(self::status_labels()), 0);

		foreach($aOut as $iStatus => $iZero)
		{
			$aOut[$iStatus] = $aRows[$iStatus] ?? $iZero;
		}

		return $aOut;
	}

	/**
	 * Row count per stored status under every filter except the status one, read once per request.
	 *
	 * The one aggregate scan behind both count_rows() and status_counts(). Keeps any status value
	 * the labels do not know, so count_rows() still counts every row the unfiltered view shows.
	 *
	 * @since 2.0.0
	 *
	 * @return array<int,int> Stored status => row count, only the statuses that have rows.
	 */
	protected function status_rows()
	{
		global $wpdb;

		if(null !== $this->aStatusRows)
		{
			return $this->aStatusRows;
		}

		$aParams = array($this->oStore->runs_table());
		$sWhere  = $this->where_clause($aParams, false);

		// Measured on MySQL 5.7 at 5,000,000 rows: with a search term, the optimizer picks
		// status_started for the `hook LIKE '%term%'` clause and does a PK lookup per row - 508s.
		// Ignoring that index (a table scan instead) took 1.8s. Only the search path hits this;
		// unfiltered and non-search counts already run fine on the index they pick themselves.
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; $sWhere is literal placeholder fragments from where_clause(), the table and every value are prepare() arguments, and a count printed on a pill has to match the rows the same click will show.
		if('' !== $this->filters()['search'])
		{
			$aRows = $wpdb->get_results($wpdb->prepare("SELECT status, COUNT(*) AS rows_found FROM %i IGNORE INDEX (status_started) WHERE {$sWhere} GROUP BY status", $aParams), ARRAY_A);
		}
		else
		{
			$aRows = $wpdb->get_results($wpdb->prepare("SELECT status, COUNT(*) AS rows_found FROM %i WHERE {$sWhere} GROUP BY status", $aParams), ARRAY_A);
		}
		// phpcs:enable

		$this->aStatusRows = array();

		foreach((array) $aRows as $aRow)
		{
			$this->aStatusRows[(int) ($aRow['status'] ?? -1)] = (int) ($aRow['rows_found'] ?? 0);
		}

		return $this->aStatusRows;
	}

	/**
	 * The URL of this same view with the current filters, plus whichever overrides the caller wants.
	 *
	 * Built from a fixed list of parameters rather than from the current query string: that string
	 * can carry a nonce and a cronmon_action from whichever redirect landed here, and re-emitting
	 * those into every pill and range link would offer the same one-click action many more times.
	 * The one shared builder is what makes clicking a status pill keep the active range, and
	 * clicking a range link keep the active status, without either link needing to know about the
	 * other's parameter.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aOverrides Zero or more keys from filters() to replace before building the URL.
	 * @return string Unescaped URL; the caller escapes it.
	 */
	protected function nav_url($aOverrides = array())
	{
		$aFilters = array_merge($this->filters(), $aOverrides);
		$aArgs    = array('page' => 'cronmon_runs');

		if(null !== $aFilters['status'])
		{
			$aArgs['cronmon_status'] = (int) $aFilters['status'];
		}

		if(!empty($aFilters['failed']))
		{
			$aArgs['cronmon_failed'] = 1;
		}

		if('' !== $aFilters['search'])
		{
			$aArgs['s'] = rawurlencode($aFilters['search']);
		}

		foreach(array('from', 'to') as $sKey)
		{
			if('' !== $aFilters[$sKey])
			{
				$aArgs['cronmon_'.$sKey] = $aFilters[$sKey];
			}
		}

		if(0 !== (int) $aFilters['since'])
		{
			$aArgs['cronmon_since'] = (int) $aFilters['since'];
		}

		// Paging is deliberately dropped: page 4 of the fatals is not where anybody wants to
		// land after asking to see the fatals.
		return add_query_arg($aArgs, admin_url('tools.php'));
	}

	/**
	 * The URL of this same view with one status filter applied, or with none.
	 *
	 * @since 1.0.0
	 *
	 * @param int|null $mStatus A STATUS_* constant, or null for "all statuses".
	 * @return string Unescaped URL; the caller escapes it.
	 */
	protected function filter_url($mStatus)
	{
		return $this->nav_url(array('status' => $mStatus, 'failed' => false));
	}

	/**
	 * The URL of this same view showing failed runs only, keeping range and search.
	 *
	 * Untrusted: the active filters it carries over, already validated by filters(); the caller
	 * escapes the URL.
	 *
	 * @since 2.0.0
	 *
	 * @return string Unescaped URL; the caller escapes it.
	 */
	protected function failed_url()
	{
		return $this->nav_url(array('status' => null, 'failed' => true));
	}

	/**
	 * The URL of this same view with one range preset applied, or with none.
	 *
	 * @since 1.1.0
	 *
	 * @param int $iSince Hours-ago for the preset, or 0 for "All retained" (no range filter).
	 * @return string Unescaped URL; the caller escapes it.
	 */
	protected function range_url($iSince)
	{
		return $this->nav_url(array('since' => $iSince));
	}

	/**
	 * The WHERE body for the current filters.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aParams     Appended to with one value per placeholder, in order.
	 * @param bool  $bWithStatus Whether the status filter is part of the clause. False for
	 *                           status_counts(), which counts each status under the other filters.
	 * @return string SQL made of literal fragments and placeholders only. Never empty: '1 = 1'
	 *                keeps the caller's statement one shape rather than two.
	 */
	protected function where_clause(&$aParams, $bWithStatus = true)
	{
		global $wpdb;

		// Untrusted: the request's filters, validated by filters(). What stops them: the search
		// term's % and _ are escaped by $wpdb->esc_like() before it becomes a LIKE argument, and
		// CRONMON_Store::runs_where() returns literal fragments with every value as an argument.
		// Status and failed are left out of the pill counts together ($bWithStatus false), since
		// failed is the alternative to a status pill; range, preset and search always apply.
		$aFilters = $this->filters();
		$aWhere   = CRONMON_Store::runs_where(array(
			'status' => $bWithStatus ? $aFilters['status'] : null,
			'failed' => $bWithStatus && $aFilters['failed'],
			'like'   => '' === $aFilters['search'] ? '' : '%'.$wpdb->esc_like($aFilters['search']).'%',
			'from'   => $aFilters['from_utc'],
			'to'     => $aFilters['to_utc'],
			'since'  => 0 === $aFilters['since'] ? null : (float) (time() - ($aFilters['since'] * HOUR_IN_SECONDS)),
			'killed' => (float) (time() - self::KILLED_AFTER),
		));

		$aParams = array_merge($aParams, $aWhere['args']);

		return $aWhere['sql'];
	}

	/**
	 * The ORDER BY, validated against an allowlist.
	 *
	 * Default started_at DESC, which is the started_at index. Not id: id order and time order
	 * diverge the moment two cron processes write rows concurrently.
	 *
	 * @since 1.5.1
	 *
	 * @return array column string (one of the allowlist, bound to %i by the caller), asc bool.
	 */
	protected function order_clause()
	{
		$aAllowed = array('started_at', 'hook', 'duration', 'memory_peak', 'queries', 'status');

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sorting; the value is only ever compared against the allowlist above.
		$sColumn = isset($_GET['orderby']) ? sanitize_key(wp_unslash($_GET['orderby'])) : 'started_at';

		if(!in_array($sColumn, $aAllowed, true))
		{
			$sColumn = 'started_at';
		}

		// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only sorting; only the exact value 'asc' changes anything.
		$sOrder = isset($_GET['order']) ? sanitize_key(wp_unslash($_GET['order'])) : '';

		return array(
			'column' => $sColumn,
			'asc'    => 'asc' === $sOrder,
		);
	}

	/**
	 * The callback ownership resolver, built on first use.
	 *
	 * Built here rather than injected because this screen is the only caller. Until 1.4.0 this
	 * method required the class file itself when CRONMON_Main had not; the autoloader now does
	 * that on the `new` below, which is the same defensiveness with none of the code.
	 *
	 * @since 1.1.0
	 *
	 * @return CRONMON_Attribution
	 */
	protected function attribution()
	{
		if(null === $this->oAttribution)
		{
			$this->oAttribution = new CRONMON_Attribution();
		}

		return $this->oAttribution;
	}

	/**
	 * WP Crontrol's paused hooks, when that plugin is installed and has paused anything.
	 *
	 * The Inspector owns the read - it is the class that decides what a paused hook means for a
	 * verdict, and the option name should be written down once.
	 *
	 * @since 1.5.1
	 *
	 * @return array<string,mixed> Hook name => true.
	 */
	protected function paused_hooks()
	{
		return CRONMON_Inspector::paused_hooks();
	}

	/**
	 * Prints the message core's list table shows in place of rows when there are none.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function no_items()
	{
		// Genuinely empty and filtered-empty read as two different situations. "No runs match
		// these filters" on a site with plenty of history just means try a wider filter; "nothing
		// has ever run" is either a brand new install or cron has stopped, and the Health screen is
		// where that gets diagnosed - so only the unfiltered case points there.
		if(!$this->is_filtered())
		{
			echo wp_kses(
				sprintf(
					/* translators: %s: a button linking to the Scheduled Events screen. */
					__('No runs recorded yet. WP-Cron fires on the next page view. %s', 'mcron-monitor'),
					'<a class="button" href="'.esc_url(admin_url('tools.php?page=cronmon_events')).'">'.esc_html__('Go to Scheduled Events', 'mcron-monitor').'</a>'
				),
				array('a' => array('href' => array(), 'class' => array()))
			);

			return;
		}

		esc_html_e('No runs recorded for these filters yet.', 'mcron-monitor');
	}

	/**
	 * Whether the current request applies any filter at all.
	 *
	 * The only thing that turns "the table is empty" into "the table is empty FOR THESE FILTERS":
	 * no_items() reads it to choose which of the two empty states to show, since a genuinely empty
	 * run history is indistinguishable from a filtered-to-nothing one by row count alone.
	 *
	 * @since 1.1.0
	 *
	 * @return bool
	 */
	protected function is_filtered()
	{
		$aFilters = $this->filters();

		return null !== $aFilters['status'] || $aFilters['failed'] || '' !== $aFilters['search'] || '' !== $aFilters['from'] || '' !== $aFilters['to'] || 0 !== $aFilters['since'];
	}

	/**
	 * The status badge, and the several cases where the bare label would be misleading.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: one escaped badge span, or a link for STARVED, which points at the
	 *                Health screen because the explanation does not fit in a badge.
	 */
	public function column_status($aItem)
	{
		$iStatus = (int) $aItem['status'];
		$sHook   = (string) $aItem['hook'];

		if(CRONMON_Store::STATUS_RUNNING === $iStatus && (float) $aItem['started_at'] < (time() - self::KILLED_AFTER))
		{
			return '<span class="cronmon-badge cronmon-status-killed" title="'.esc_attr__('This row was written when the event started and was never closed. The process died without warning - an out-of-memory kill or a max_execution_time timeout - so nothing ever ran the code that would have finished the row.', 'mcron-monitor').'">'
				.esc_html__('Presumed killed', 'mcron-monitor').'</span>';
		}

		if(CRONMON_Store::STATUS_INTERRUPTED === $iStatus && isset($this->aPaused[$sHook]))
		{
			// A paused hook is interrupted for a known reason, and saying "interrupted" instead
			// would send the reader looking for a bug that is actually a setting in another plugin.
			return '<span class="cronmon-badge cronmon-status-interrupted">'.esc_html__('Paused in WP Crontrol', 'mcron-monitor').'</span>';
		}

		if(CRONMON_Store::STATUS_PAUSED === $iStatus)
		{
			// Paused by this plugin, not by WP Crontrol - CRONMON_Recorder writes this status only
			// when its own CRONMON_Pauser::is_paused() is true for the hook.
			return '<span class="cronmon-badge cronmon-status-'.esc_attr($iStatus).'" title="'.esc_attr__('Paused here. Cron Monitor suppressed this hook\'s callbacks when it fired; the event still ran on schedule.', 'mcron-monitor').'">'.esc_html(self::status_label($iStatus)).'</span>';
		}

		if(CRONMON_Store::STATUS_STARVED === $iStatus)
		{
			return '<a class="cronmon-badge cronmon-status-starved" href="'.esc_url(admin_url('tools.php?page=cronmon_health#cronmon-starvation')).'">'
				.esc_html__('Starved', 'mcron-monitor').'</a>';
		}

		return '<span class="cronmon-badge cronmon-status-'.esc_attr($iStatus).'">'.esc_html(self::status_label($iStatus)).'</span>';
	}

	/**
	 * The hook this run fired.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: the hook name, escaped, plus the sparkline and the best-effort
	 *                argument preview. The hook name is written by whichever plugin scheduled the
	 *                event, so it is never trusted.
	 */
	public function column_hook($aItem)
	{
		return '<span class="cronmon-hook">'.esc_html((string) $aItem['hook']).'</span>'.$this->sparkline_html((string) $aItem['hook']).$this->args_line($aItem).$this->retry_action($aItem);
	}

	/**
	 * The live event a failed run can be retried through, or null when Retry is not offered.
	 *
	 * Offered only for a failed run (CRONMON_Store::is_failed_run(), the Failed only filter's own
	 * rule) whose hook AND args_hash still name a scheduled event: the run row never holds argument
	 * values, so the live event is the only source of them, and without one there is nothing to run.
	 * Not offered while run recording is off or for a hook the cronmon_excluded_hooks filter now
	 * excludes (either way no new row would appear), or for a hook paused here or in WP Crontrol
	 * (its callbacks would not run), so the 'retried' notice stays true.
	 *
	 * Untrusted: the row (database), the live map (the cron option any plugin writes) and the paused
	 * map (options any plugin can write). Stopped by: the status and start time are type-checked by
	 * is_failed_run(), the hook must be valid UTF-8 without control characters and the hash core's
	 * 32-hex md5, the match is an exact array key lookup on both hook and hash - no concatenated
	 * key that a '|' in a hook could forge - and the paused test is an exact key lookup too. Only a
	 * strict true for $bRecording offers anything. The excluded list (a filter any plugin can hook)
	 * is matched strictly, and a non-array one offers nothing rather than reading as none excluded.
	 *
	 * @since 2.0.0
	 *
	 * @param array $aRow       One run row: status, started_at, hook, args_hash.
	 * @param array $aLive      Hook => args_hash => timestamp of the live event.
	 * @param float $fKilled    A RUNNING row started before this is a killed one.
	 * @param array $aPaused    Hook => anything, for every hook paused here or in WP Crontrol.
	 * @param bool  $bRecording Whether run recording is on (CRONMON_Boot::recording()).
	 * @param array $aExcluded  Hook names the recorder skips (CRONMON_Boot::excluded_hooks()).
	 * @return array|null timestamp int, hook string, args_hash string - an event_key() input.
	 */
	public static function retry_event($aRow, $aLive, $fKilled, $aPaused, $bRecording, $aExcluded)
	{
		if(true !== $bRecording)
		{
			return null;
		}

		$sHook = is_string($aRow['hook'] ?? null) ? $aRow['hook'] : '';
		$sHash = is_string($aRow['args_hash'] ?? null) ? $aRow['args_hash'] : '';

		// The hook and hash shapes are the ones sanitize_event_key() accepts back, so no link is
		// offered that the click handler would refuse as malformed. /D, as there: without it $
		// accepts a final newline, which the handler's QUERY_KEY_FILTER refuses.
		if(1 !== preg_match('/^[^\x00-\x1F\x7F]+$/Du', $sHook) || 1 !== preg_match('/^[a-f0-9]{32}$/D', $sHash) || !CRONMON_Store::is_failed_run($aRow['status'] ?? null, $aRow['started_at'] ?? null, $fKilled))
		{
			return null;
		}

		if(!is_array($aPaused) || isset($aPaused[$sHook]) || !is_array($aExcluded) || in_array($sHook, $aExcluded, true) || !isset($aLive[$sHook]) || !is_array($aLive[$sHook]) || !isset($aLive[$sHook][$sHash]) || !is_int($aLive[$sHook][$sHash]))
		{
			return null;
		}

		return array('timestamp' => $aLive[$sHook][$sHash], 'hook' => $sHook, 'args_hash' => $sHash);
	}

	/**
	 * The Retry row action: Run now's own nonced link, returning to this screen.
	 *
	 * Untrusted: the hook name (third-party) in the label and the URL. Stopped by: event_action_url()
	 * rawurlencode()s the key and mints the cronmon_run_{key} nonce, esc_url() and esc_attr() at
	 * output, and the click is handled by the unchanged run-now path, which re-checks the nonce,
	 * manage_options and the event's presence in the cron option.
	 *
	 * @since 2.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Escaped HTML, or '' when Retry is not offered.
	 */
	protected function retry_action($aItem)
	{
		$aEvent = self::retry_event($aItem, $this->aLiveEvents, $this->fKilled, $this->aPausedAny, $this->bRecording, $this->aExcluded);

		if(null === $aEvent)
		{
			return '';
		}

		/* translators: %s: cron hook name. */
		$sLabel = sprintf(__('Retry %s now', 'mcron-monitor'), $aEvent['hook']);

		// Always visible, like the Events screen's action links, and not core's row_actions(): that
		// adds a second toggle-row button beside the one the primary column already prints.
		return '<br /><a class="cronmon-retry" href="'.esc_url(CRONMON_Admin::event_action_url('run', $aEvent, 'cronmon_runs')).'" aria-label="'.esc_attr($sLabel).'" title="'.esc_attr__('Its event is still scheduled with the same arguments. Retry moves that event to the front of the queue, exactly as Run now on the Scheduled Events screen does. For a recurring event this re-anchors the cadence to now: the next run is computed from this moment, not from the original schedule.', 'mcron-monitor').'">'.esc_html__('Retry', 'mcron-monitor').'</a>';
	}

	/**
	 * The run's argument hash, resolved to a preview when a currently scheduled event still
	 * carries it, or shown as the bare hash when none does.
	 *
	 * Best effort only, and deliberately so: cronmon_runs stores md5(serialize($args)) and nothing
	 * else, so a run whose event has since fired-and-rescheduled with different args, or been
	 * deleted, or simply is not recurring, cannot be resolved here - the values were never kept,
	 * and adding a column or a side table to complete this view would break the promise the readme
	 * makes in print. The hash alone is still evidence: two rows sharing it are the same call.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML fragment, escaped, or '' when the run carries no args hash at all.
	 */
	protected function args_line($aItem)
	{
		$sHash = (string) ($aItem['args_hash'] ?? '');

		// A no-args hash is the same constant on every WordPress site and tells nobody anything
		// they cannot already see, so it is suppressed whether or not a scheduled event still
		// matches it - every fired one-off event was otherwise printing it as noise under its own
		// hook name. md5(serialize(array())) rather than the literal, as CRONMON_Alerts writes it.
		if('' === $sHash || md5(serialize(array())) === $sHash)
		{
			return '';
		}

		$sKey = ((string) $aItem['hook']).'|'.$sHash;

		if(isset($this->aArgsByKey[$sKey]))
		{
			$sPreview = CRONMON_Functions::args_preview($this->aArgsByKey[$sKey]);

			if('' === $sPreview)
			{
				// Matched a currently scheduled event with no arguments at all - nothing to preview
				// and no hash worth showing either, since a no-args event's hash tells nobody
				// anything they cannot already see.
				return '';
			}

			return '<br /><span class="cronmon-args-preview" title="'.esc_attr($sHash).'">'.esc_html($sPreview).'</span>';
		}

		return '<br /><span class="cronmon-args-hash">'.esc_html($sHash).'</span>';
	}

	/**
	 * The hook's last few runs as bars: height for how long, colour for how it ended.
	 *
	 * One row of the Run History is a single reading, and a single reading cannot answer the only
	 * question worth asking about a failure - whether it is the first one or the fortieth. The bar
	 * heights are relative to this hook's own slowest run in the sample, not to an absolute scale:
	 * a hook that normally takes 40ms and once took 400 has a shape worth seeing, and against a
	 * scale that could also hold a 60-second run it would be ten identical specks.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sHook Hook name.
	 * @return string Escaped HTML, or '' when the hook has no recorded runs.
	 */
	protected function sparkline_html($sHook)
	{
		$aRuns = $this->aSparklines[$sHook] ?? array();

		if(count($aRuns) < 2)
		{
			// One bar is not a trend, and drawing it invites the reader to see one.
			return '';
		}

		$fMax  = 0.0;
		$sBars = '';

		foreach($aRuns as $aRun)
		{
			$fMax = max($fMax, (float) ($aRun['duration'] ?? 0));
		}

		foreach($aRuns as $aRun)
		{
			// A run with no duration never closed, so there is nothing to scale - full height,
			// and the status colour says what happened to it.
			$iHeight = (null === $aRun['duration'] || $fMax <= 0)
				? 16
				: max(3, (int) round(((float) $aRun['duration'] / $fMax) * 16));

			$sBars .= '<i class="cronmon-spark-'.esc_attr((string) $aRun['status']).'" style="height:'.esc_attr((string) $iHeight).'px"></i>';
		}

		return '<span class="cronmon-spark" aria-hidden="true" title="'.esc_attr(sprintf(
			/* translators: %d: number of runs behind the sparkline. */
			_n('The last %d recorded run of this hook. Bar height is how long it took relative to the slowest of them; colour is how it ended.', 'The last %d recorded runs of this hook. Bar height is how long each took relative to the slowest of them; colour is how it ended.', count($aRuns), 'mcron-monitor'),
			count($aRuns)
		)).'">'.$sBars.'</span>';
	}

	/**
	 * When the run started, in site time.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: the absolute site-local time to the second, then how long ago it
	 *                was, both escaped.
	 */
	public function column_started($aItem)
	{
		$iStarted = (int) $aItem['started_at'];

		// Not time_format.':s': appended to "g:i a" that renders "10:53 am:20".
		/* translators: time of day with seconds, see https://www.php.net/manual/datetime.format.php */
		return '<span class="cronmon-when">'.esc_html(wp_date(get_option('date_format').' '.__('g:i:s a', 'mcron-monitor'), $iStarted)).'</span>'
			/* translators: %s: human readable time difference, ie "18 mins". */
			.'<br /><span class="cronmon-relative">'.esc_html(sprintf(__('%s ago', 'mcron-monitor'), human_time_diff($iStarted, time()))).'</span>';
	}

	/**
	 * How long the run took, in seconds.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: the localised duration, or an em dash when the run never closed and
	 *                so has no end to measure to.
	 */
	public function column_duration($aItem)
	{
		if(null === $aItem['duration'])
		{
			return '<span class="cronmon-empty">&mdash;</span>';
		}

		/* translators: %s: duration in seconds, to three decimal places. */
		return esc_html(sprintf(__('%ss', 'mcron-monitor'), number_format_i18n((float) $aItem['duration'], 3)));
	}

	/**
	 * Peak memory the run reached.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: a size_format()'d figure, or an em dash when the run never closed.
	 */
	public function column_memory($aItem)
	{
		if(null === $aItem['memory_peak'])
		{
			return '<span class="cronmon-empty">&mdash;</span>';
		}

		return esc_html(size_format((int) $aItem['memory_peak']));
	}

	/**
	 * Database queries the run issued.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: the localised count, or an em dash when the run never closed and so
	 *                the closing delta was never taken.
	 */
	public function column_queries($aItem)
	{
		if(null === $aItem['queries'])
		{
			return '<span class="cronmon-empty">&mdash;</span>';
		}

		return esc_html(number_format_i18n((int) $aItem['queries']));
	}

	/**
	 * How many callbacks answered the hook. Zero is the orphan evidence, so it is shown, not hidden.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: the localised count - including a literal 0 - or an em dash when
	 *                the run never closed, which is not the same claim as "nothing answered".
	 */
	public function column_callbacks($aItem)
	{
		if(null === $aItem['callback_count'])
		{
			return '<span class="cronmon-empty">&mdash;</span>';
		}

		return esc_html(number_format_i18n((int) $aItem['callback_count'])).$this->callback_locations_html($aItem);
	}

	/**
	 * Where the hook's currently registered callbacks live, expanded on click.
	 *
	 * Best effort only, and for the same reason as args_line(): this is who answers the hook NOW,
	 * read live off $wp_filter, not who answered it at the moment this particular run fired. A
	 * callback since removed, or a plugin since deactivated, resolves to nothing here - and a
	 * plugin since REACTIVATED is exactly why this list can be non-empty on a row whose recorded
	 * callback_count is 0. That is not a contradiction of the orphan evidence column_callbacks()
	 * shows ("the orphan evidence, so it is shown, not hidden") - it is the reactivated-plugin diagnosis
	 * this plugin can make and WP Crontrol structurally cannot, which is why the block stays and
	 * states the contrast instead of being suppressed.
	 *
	 * The summary and its title say plainly that this is today's registration, not the run's, and
	 * that the line is where each callback is DECLARED, not the line that was executing when it ran
	 * - cronmon_runs keeps no stack trace, so the declaration line is all this plugin can honestly
	 * attach after the fact.
	 *
	 * Every path printed is relative to a known content directory - CRONMON_Attribution never hands
	 * back the absolute half of the path - and this method adds no link of its own: DISALLOW_FILE_EDIT
	 * is set on every production site worth the name, and a monitoring tool has no business pointing
	 * at the file editor regardless.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aItem One run row.
	 * @return string Escaped HTML, or '' when the hook resolves to nothing.
	 */
	protected function callback_locations_html($aItem)
	{
		$aResolved  = $this->aLocationsByHook[(string) $aItem['hook']] ?? array();
		$aCallbacks = is_array($aResolved['callbacks'] ?? null) ? $aResolved['callbacks'] : array();

		if(!$aCallbacks)
		{
			return '';
		}

		$aLocations = is_array($aResolved['locations'] ?? null) ? $aResolved['locations'] : array();
		$sItems     = '';

		foreach($aCallbacks as $i => $sName)
		{
			$sLocation = (string) ($aLocations[$i] ?? '');
			$sItems .= '<li>'.esc_html($sName).('' !== $sLocation ? ' &mdash; '.esc_html($sLocation) : '').'</li>';
		}

		$sContrast = '';

		if(0 === (int) $aItem['callback_count'])
		{
			// The orphan evidence above (a literal 0) is protected by explaining it here, not by
			// hiding this block: "nothing answered when this ran, but N are registered now" is the
			// reactivated-plugin diagnosis a user needs in exactly this state.
			$sContrast = '<p class="cronmon-callback-contrast">'.esc_html__('Nothing answered when this run happened, but the callback(s) below are registered on this hook now.', 'mcron-monitor').'</p>';
		}

		$sTitle = esc_attr__('This is what is registered on this hook right now, not what answered when this run happened. The line shown is where each callback is declared, not the line that was executing.', 'mcron-monitor');

		return '<details class="cronmon-callback-locations"><summary title="'.$sTitle.'">'.esc_html__('Where these callbacks are defined now', 'mcron-monitor').'</summary>'.$sContrast.'<ul>'.$sItems.'</ul></details>';
	}

	/**
	 * The error the run raised, followed by any notes the callback logged itself.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aItem One run row.
	 * @return string Cell HTML: the escaped message and the context notes. An em dash only when
	 *                there is neither, so a run with notes but no error still shows them.
	 */
	public function column_error($aItem)
	{
		$sMessage = (string) ($aItem['error_message'] ?? '');
		$sContext = $this->context_html($aItem);

		if('' === $sMessage)
		{
			return '' === $sContext ? '<span class="cronmon-empty">&mdash;</span>' : $sContext;
		}

		return '<span class="cronmon-error">'.esc_html($sMessage).'</span>'.$sContext;
	}

	/**
	 * Notes a callback attached to its own run with do_action('cronmon_log', ...), collapsed.
	 *
	 * The column holds JSON this plugin wrote, but it is treated as untrusted anyway: every
	 * note is text a third-party callback chose, so each one is escaped at output.
	 *
	 * @since 1.5.1
	 *
	 * @param array $aItem One run row.
	 * @return string Escaped HTML, or '' when the run carries no notes.
	 */
	protected function context_html($aItem)
	{
		$sRaw = (string) ($aItem['context'] ?? '');

		if('' === $sRaw)
		{
			return '';
		}

		$aNotes = json_decode($sRaw, true);

		if(!is_array($aNotes) || !$aNotes)
		{
			return '';
		}

		$sItems = '';

		foreach($aNotes as $aNote)
		{
			if(!is_array($aNote))
			{
				continue;
			}

			$sItems .= '<li><span class="cronmon-context-t">'.esc_html('+'.number_format_i18n((float) ($aNote['t'] ?? 0), 3).'s').'</span>'.esc_html((string) ($aNote['m'] ?? '')).'</li>';
		}

		if('' === $sItems)
		{
			return '';
		}

		return '<details class="cronmon-context"><summary>'.esc_html(sprintf(
			/* translators: %d: number of notes the callback logged during this run. */
			_n('%d note', '%d notes', count($aNotes), 'mcron-monitor'),
			count($aNotes)
		)).'</summary><ul>'.$sItems.'</ul></details>';
	}

	/**
	 * Renders any column without its own column_{id}() method.
	 *
	 * @since 1.0.0
	 *
	 * @param array  $aItem   One run row.
	 * @param string $sColumn Column id.
	 * @return string Escaped.
	 */
	public function column_default($aItem, $sColumn)
	{
		return esc_html((string) ($aItem[$sColumn] ?? ''));
	}

	/**
	 * The date-range filters and the CSV export, inside the table's own navigation row.
	 *
	 * The chosen status rides along in a hidden field: the pills above the table are links, so
	 * pressing Filter afterwards would otherwise silently widen the view back to everything.
	 *
	 * Top only: the filters are what the rows below are read through, and repeating a date range
	 * under the table invites filtering from a control the reader has already scrolled past.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sWhich 'top' or 'bottom'.
	 * @return void
	 */
	public function extra_tablenav($sWhich)
	{
		if('top' !== $sWhich)
		{
			return;
		}

		$aFilters = $this->filters();
		?>
		<div class="alignleft actions cronmon-filters">
			<input type="hidden" name="cronmon_status" value="<?php echo esc_attr(null === $aFilters['status'] ? '' : (string) $aFilters['status']); ?>" />
			<input type="hidden" name="cronmon_since" value="<?php echo esc_attr(0 === $aFilters['since'] ? '' : (string) $aFilters['since']); ?>" />
			<input type="hidden" name="cronmon_failed" value="<?php echo esc_attr($aFilters['failed'] ? '1' : ''); ?>" />

			<label class="screen-reader-text" for="cronmon-from"><?php esc_html_e('From date', 'mcron-monitor'); ?></label>
			<input type="date" name="cronmon_from" id="cronmon-from" value="<?php echo esc_attr($aFilters['from']); ?>" />

			<label class="screen-reader-text" for="cronmon-to"><?php esc_html_e('To date', 'mcron-monitor'); ?></label>
			<input type="date" name="cronmon_to" id="cronmon-to" value="<?php echo esc_attr($aFilters['to']); ?>" />

			<?php submit_button(__('Filter', 'mcron-monitor'), '', 'cronmon_filter', false); ?>
		</div>

		<?php if('' !== $this->sExportUrl): ?>
			<div class="alignleft actions cronmon-tablenav-actions">
				<a class="button" href="<?php echo esc_url($this->sExportUrl); ?>"><?php esc_html_e('Export this view as CSV', 'mcron-monitor'); ?></a>
			</div>
		<?php endif; ?>
		<?php
	}

	/**
	 * One pill per status, each carrying how many rows it would show.
	 *
	 * Printed by the view above the whole form rather than from extra_tablenav(): the tablenav row
	 * is a float context shared with the pager, and a full-width row of pills dropped into it ends
	 * up beside the paging links instead of above them.
	 *
	 * Links rather than a dropdown so that each status can carry its own count - "Fatal 21" is a
	 * reason to click and "Fatal 0" is a reason not to, and neither is knowable from a select.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function print_status_pills()
	{
		$aFilters = $this->filters();
		$mActive  = $aFilters['status'];
		$bFailed  = $aFilters['failed'];
		$bAll     = null === $mActive && !$bFailed;
		$aCounts  = $this->status_counts();
		$iAll     = array_sum($aCounts);
		?>
		<nav class="cronmon-pills" aria-label="<?php esc_attr_e('Filter by status', 'mcron-monitor'); ?>">
			<a class="cronmon-pill<?php echo $bAll ? ' cronmon-pill-on' : ''; ?>" href="<?php echo esc_url($this->filter_url(null)); ?>"<?php echo $bAll ? ' aria-current="true"' : ''; ?>>
				<?php esc_html_e('All', 'mcron-monitor'); ?> <b><?php echo esc_html(number_format_i18n($iAll)); ?></b>
			</a>
			<a class="cronmon-pill<?php echo $bFailed ? ' cronmon-pill-on' : ''; ?>" href="<?php echo esc_url($this->failed_url()); ?>"<?php echo $bFailed ? ' aria-current="true"' : ''; ?> title="<?php esc_attr_e('Fatal, interrupted, starved and killed runs.', 'mcron-monitor'); ?>">
				<?php esc_html_e('Failed only', 'mcron-monitor'); ?>
			</a>
			<?php foreach(self::status_labels() as $iStatus => $sLabel): ?>
				<a class="cronmon-pill<?php echo $mActive === $iStatus ? ' cronmon-pill-on' : ''; ?>" href="<?php echo esc_url($this->filter_url($iStatus)); ?>"<?php echo $mActive === $iStatus ? ' aria-current="true"' : ''; ?>>
					<?php echo esc_html($sLabel); ?> <b><?php echo esc_html(number_format_i18n($aCounts[$iStatus])); ?></b>
				</a>
			<?php endforeach; ?>
		</nav>
		<?php
	}

	/**
	 * Two links beside the status pills: "Last 24 hours" and "All retained".
	 *
	 * A link rather than a third pill dropdown, matching print_status_pills() - each is a plain GET
	 * link built through nav_url(), so it carries whatever status and search are already active
	 * instead of resetting them.
	 *
	 * @since 1.1.0
	 *
	 * @return void
	 */
	public function print_range_links()
	{
		$iActive = $this->filters()['since'];
		?>
		<nav class="cronmon-ranges" aria-label="<?php esc_attr_e('Filter by range', 'mcron-monitor'); ?>">
			<a class="cronmon-pill<?php echo self::RANGE_24H === $iActive ? ' cronmon-pill-on' : ''; ?>" href="<?php echo esc_url($this->range_url(self::RANGE_24H)); ?>"<?php echo self::RANGE_24H === $iActive ? ' aria-current="true"' : ''; ?>>
				<?php esc_html_e('Last 24 hours', 'mcron-monitor'); ?>
			</a>
			<a class="cronmon-pill<?php echo 0 === $iActive ? ' cronmon-pill-on' : ''; ?>" href="<?php echo esc_url($this->range_url(0)); ?>"<?php echo 0 === $iActive ? ' aria-current="true"' : ''; ?>>
				<?php esc_html_e('All retained', 'mcron-monitor'); ?>
			</a>
		</nav>
		<?php
	}
}
