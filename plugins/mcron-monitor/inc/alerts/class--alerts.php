<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Notices that something went wrong, and tells someone.
 *
 * Two halves, deliberately kept apart:
 *
 *   detection  detect_drift(), summarise() - pure, unit tested
 *   delivery   enqueue_alert() -> independent option rows -> dispatch() on 'shutdown'
 *
 * The queue between them is the whole point. A cron callback's measured execution time must not
 * include an HTTP request to somebody else's server: a five second Slack timeout inside a
 * callback is five seconds closer to the cron lock expiring, and the plugin would then be
 * causing the starvation it exists to report. Enqueue is one database insert; delivery happens at
 * shutdown, after every cron callback of the request has returned. Nothing here flushes the
 * response first (no fastcgi_finish_request()), so the request is held open for the delivery;
 * that is why HTTP_TIMEOUT is short and why a failed webhook then rests for WEBHOOK_RETRY_AFTER.
 *
 * The webhook is the only request this plugin ever makes to anywhere but this site itself. It goes
 * to a URL the site owner typed into the settings screen, it is empty by default, and nothing is
 * sent while it is empty. There is no telemetry, no update check and no bundled library anywhere
 * in this class. (Since 1.1.0 there is one other outbound request, and it is a loopback:
 * CRONMON_Inspector::spawn_status() asks this site's own wp-cron.php whether it answers. It leaves
 * for no third party, and it only happens on a screen a user opened.) Since 1.2.0 an alert can also
 * go to an email address through wp_mail(); that is the site's own mail path, and no request leaves
 * this plugin for it.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Alerts
{
	/**
	 * Hard cap on queued alerts. A site fataling on every run must not grow unbounded
	 * option rows; past this point the oldest entries are dropped rather than kept.
	 */
	const QUEUE_MAX = 200;

	/** Option-name prefix of the queue rows, one row per alert. uninstall.php deletes by it. */
	const ITEM_PREFIX = 'cronmon_alert_item_';

	/** A claim older than this belongs to a request that died; delivery itself times out in 5s. */
	const CLAIM_TTL = 15 * MINUTE_IN_SECONDS;

	/** Rows one shutdown looks at, matching the retained queue bound. */
	const DISPATCH_MAX = 200;

	/** Seconds an undelivered entry may sit in the queue before it is dropped as stale. */
	const QUEUE_TTL = 86400;

	/** Seconds to wait on the webhook endpoint. Matches wp_safe_remote_post()'s own default order of magnitude. */
	const HTTP_TIMEOUT = 5;

	/**
	 * Seconds the webhook rests after a failed attempt, an egress refusal or a saved URL that will
	 * not validate. Without it a dead endpoint costs every non-cron shutdown up to HTTP_TIMEOUT,
	 * and an invalid URL a host lookup, for as long as QUEUE_TTL keeps an entry alive. Email and
	 * the stale-entry drop do not wait for it.
	 */
	const WEBHOOK_RETRY_AFTER = 5 * MINUTE_IN_SECONDS;

	/**
	 * Unix time the webhook may next be tried; see WEBHOOK_RETRY_AFTER. Autoloaded for the same
	 * reason as OVERDUE_THROTTLE_OPTION: it is read on every shutdown that finds a queued alert, and
	 * written once per rest at most.
	 */
	const WEBHOOK_RETRY_OPTION = 'cronmon_webhook_next_attempt';

	/**
	 * Seconds between overdue checks. Fifteen minutes is coarse enough that a quiet site pays one
	 * alloptions read per request and nothing more, and fine enough that the two sightings the
	 * check needs (see check_overdue()) are half an hour apart at worst.
	 */
	const OVERDUE_CHECK_INTERVAL = 15 * MINUTE_IN_SECONDS;

	/**
	 * The per-request overdue-check throttle. An autoloaded option holding the unix timestamp
	 * the next check is allowed, not a transient: a transient is a query on every request unless
	 * an object cache is in front of it, and this one is read on every front-end request there is.
	 * Written only when the window rolls over (see check_overdue()), so it costs one option write
	 * per OVERDUE_CHECK_INTERVAL plus the alloptions cache refresh that write triggers. With a
	 * persistent object cache in front, the old transient's write never reached the database at
	 * all, so this write is new load there; the read itself still comes from alloptions and costs
	 * nothing. Negligible either way, but not "the same" as the transient it replaces.
	 */
	const OVERDUE_THROTTLE_OPTION = 'cronmon_overdue_next_check';

	/** @var CRONMON_Store The one object that answers for the two custom tables. */
	protected $oStore;

	/**
	 * Keeps the store. Attaches and schedules nothing: CRONMON_Boot registers the shutdown hooks and
	 * the Site Health tests.
	 *
	 * The cronmon_prune hook is this plugin's only scheduled one and it stays that way: the alert rows
	 * are persistent, so a failed delivery is simply retried at a later request's
	 * shutdown and needs no event of its own.
	 *
	 * @since 1.0.0
	 *
	 * @param CRONMON_Store $oStore Shared store instance.
	 * @return void
	 */
	public function __construct($oStore)
	{
		$this->oStore = $oStore;

		// Attaches nothing since 1.4.0. All four of this class's hooks are registered by
		// CRONMON_Boot, which is loaded on every request where this class is not, and which
		// makes the same decisions one file earlier:
		//
		// - The destination test that used to stand here still gates the two shutdown hooks. It
		//   avoids querying the alert rows on every request where alerts are not configured.
		//   Reading cronmon_settings to decide is free: it is autoloaded from DB_VERSION 3.
		// - check_overdue() still runs one priority ahead of dispatch(), so an alert it raises is
		//   delivered in the same request rather than at the next one's shutdown. PHP_INT_MAX for
		//   dispatch: as late as a request can go, so nothing else is still waiting on us.
		//
		// What changed is only that a site with alerting off no longer parses 51 KB to find out
		// it has nothing to do.
	}

	/**
	 * Whether the gap between two runs of a recurring event is wide enough to be drift.
	 *
	 * This is drift, not "next_run is in the past". The past-due check is what every other cron
	 * plugin does and it misses the starvation case entirely: a starved event gets rescheduled on
	 * time and simply runs late, so the schedule looks perfect while the work is not happening.
	 * Drift is visible at the one moment that fact is observable - when the late run finally
	 * opens - which is why the recorder calls this with $fGap = started_at minus
	 * cronmon_hooks.last_started, rather than analysing a series of rows. A series would need
	 * retained rows, and retention deletes them.
	 *
	 * $iInterval is the event's interval as the recorder read it out of the cron array, falling
	 * back to cronmon_hooks.interval_secs when the registration map has none - which is the WP-CLI
	 * path, where "wp cron event run" fires a hook that wp-cron.php never rescheduled.
	 *
	 * The boundary is inclusive: a gap of exactly interval x (1 + tolerance) is not drift. An
	 * event that lands precisely on its own tolerance is not evidence of anything, and reporting
	 * it would fire on every event whose schedule happens to be a clean multiple.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $fGap       Observed seconds since the previous run. Non-positive means there was
	 *                          no previous run, which is not drift.
	 * @param mixed $iInterval  The event's own interval in seconds. Non-positive means a single
	 *                          event, which has no interval to drift from.
	 * @param mixed $fTolerance Fraction of the interval allowed on top before it counts as drift.
	 * @return array|null array('gap' => float, 'expected' => int, 'late_by' => float), or null when
	 *                   the gap is within tolerance or the inputs describe nothing measurable.
	 */
	public static function detect_drift($fGap, $iInterval, $fTolerance = 0.5)
	{
		$fGap       = (float) $fGap;
		$iInterval  = (int) $iInterval;
		$fTolerance = (float) $fTolerance;

		if($iInterval < 1 || $fGap <= 0)
		{
			return null;
		}

		// A negative tolerance would make every run drift. Treat it as zero rather than as an
		// instruction to alert on everything.
		if($fTolerance < 0)
		{
			$fTolerance = 0.0;
		}

		if($fGap <= $iInterval * (1 + $fTolerance))
		{
			return null;
		}

		return array(
			'gap'      => $fGap,
			'expected' => $iInterval,
			'late_by'  => $fGap - $iInterval,
		);
	}

	/**
	 * Which scheduled events are past core's missed threshold, and by how much.
	 *
	 * This is the check the recorder cannot make. Drift, fatal, killed and starvation are all
	 * raised from inside a cron bracket, so they all need the event to run; an event that has
	 * stopped running never enters a bracket and never raises anything. The only thing that can
	 * see it is a request that reads the schedule and notices a timestamp that keeps not moving.
	 *
	 * Reads only the top-level timestamps and the hook names under them, the same as
	 * test_overdue_events(). The threshold is passed in, not computed, so this is a pure function
	 * of its arguments and the Site Health test and the alert cannot disagree about *when* an event
	 * is overdue - both take that number from missed_threshold(). What they do count differs, on
	 * purpose: Site Health counts the stale timestamps, and this counts the hooks sitting on them,
	 * so two hooks stuck on one timestamp are one past-due event on Site Health and two overdue
	 * events in the alert. Each number is the right one for its own sentence.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $aCron   The cron array as _get_cron_array() returns it. Non-arrays are
	 *                       treated as an empty schedule.
	 * @param int   $iNow    Unix timestamp of now.
	 * @param int   $iMissed A negative number of seconds: an event is overdue when
	 *                       (timestamp - now) is below it. Same sign convention as
	 *                       missed_threshold(), and the boundary is exclusive like the Site
	 *                       Health test's.
	 * @return array|null array('count' => int hooks overdue, 'hook' => string the first hook at
	 *                    the oldest overdue timestamp, 'oldest' => int that timestamp,
	 *                    'late_by' => int seconds since it), or null when nothing is overdue. A
	 *                    timestamp of 1 (WP Crontrol's Run now) is counted but never the oldest,
	 *                    unless nothing else is overdue: then it is, and late_by is null.
	 */
	public static function find_overdue($aCron, $iNow, $iMissed)
	{
		if(!is_array($aCron))
		{
			return null;
		}

		$iNow    = (int) $iNow;
		$iMissed = (int) $iMissed;
		$iCount  = 0;
		$iOldest = 0;
		$sHook   = '';

		$iMarker     = 0;
		$sMarkerHook = '';

		foreach($aCron as $mTimestamp => $mEvents)
		{
			// 'version' is the one non-numeric top-level key core writes.
			if(!is_numeric($mTimestamp) || !is_array($mEvents))
			{
				continue;
			}

			$iTimestamp = (int) $mTimestamp;

			if(($iTimestamp - $iNow) >= $iMissed)
			{
				continue;
			}

			$iCount += count($mEvents);

			// WP Crontrol's Run now schedules at 1, which core would refuse as a due time, so 1 is a
			// marker: the event is overdue all the same, but says nothing about how late anything is.
			if($iTimestamp <= 1)
			{
				if('' === $sMarkerHook)
				{
					$iMarker     = $iTimestamp;
					$sMarkerHook = (string) array_key_first($mEvents);
				}

				continue;
			}

			if(0 === $iOldest || $iTimestamp < $iOldest)
			{
				$iOldest = $iTimestamp;
				$sHook   = (string) array_key_first($mEvents);
			}
		}

		if(0 === $iCount)
		{
			return null;
		}

		// Only forced runs are overdue: name one and leave the lateness unknown rather than invent
		// it. The null late_by tells check_overdue() this is no sighting: every Run now click lands
		// on the same timestamp 1, so two of them would look like one event that never ran.
		if(0 === $iOldest)
		{
			return array(
				'count'   => $iCount,
				'hook'    => $sMarkerHook,
				'oldest'  => $iMarker,
				'late_by' => null,
			);
		}

		return array(
			'count'   => $iCount,
			'hook'    => $sHook,
			'oldest'  => $iOldest,
			'late_by' => $iNow - $iOldest,
		);
	}

	/**
	 * Whether alerts are on and have at least one place to go.
	 *
	 * The one gate for three decisions: whether CRONMON_Boot hooks shutdown at all (the constructor
	 * did, before 1.4.0), whether enqueue_alert() accepts a payload, and whether dispatch() has
	 * anything to do. Before 1.2 each of those compared webhook_url to '' by hand; a second
	 * channel would have meant three edits and, sooner or later, two of them.
	 *
	 * The decision itself moved to CRONMON_Boot in 1.4.0, because the boot file has to make it on
	 * every request to know whether to attach the two shutdown hooks, and asking a 51 KB class
	 * whether it is needed is a load either way. This forwarder stays so the call sites on the
	 * Settings screen and inside this class read as they always have.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $aSettings alerts_enabled bool, webhook_url string, alert_email string.
	 *                         Missing keys read as off and empty.
	 * @return bool True when enabled and at least one of the two addresses is non-blank.
	 */
	public static function has_destination($aSettings)
	{
		return CRONMON_Boot::has_destination($aSettings);
	}

	/**
	 * Builds the one line summary that fills the payload's message, text and content keys.
	 *
	 * Not translated, on purpose. The string is written by whichever request happened to be
	 * running cron, so its locale is the locale of a background request rather than of the person
	 * reading Slack, and half of a webhook body's readers are machines. The admin screens, which
	 * do know who is looking, translate their own copy.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aPayload The payload array minus message, text and content.
	 * @return string One line, safe to send even when every key is missing.
	 */
	public static function summarise($aPayload)
	{
		if(!is_array($aPayload))
		{
			$aPayload = array();
		}

		$aPhrases = array(
			'fatal'      => 'failed with a fatal error',
			'killed'     => 'was killed mid-run and never completed',
			'drift'      => 'is running late against its own interval',
			'starvation' => 'was starved of its slot by a longer running event',
			'overdue'    => 'is overdue and has not run',
		);

		$sEvent    = isset($aPayload['event']) ? (string) $aPayload['event'] : '';
		$sHook     = isset($aPayload['hook']) ? (string) $aPayload['hook'] : 'unknown';
		$sSite     = isset($aPayload['site']) ? (string) $aPayload['site'] : '';
		$fDuration = isset($aPayload['duration']) ? (float) $aPayload['duration'] : 0.0;

		$sOut = 'Cron event "'.$sHook.'" '.(isset($aPhrases[$sEvent]) ? $aPhrases[$sEvent] : 'reported a problem');

		if('' !== $sSite)
		{
			$sOut .= ' on '.$sSite;
		}

		// Omitted rather than printed as 0.0s: a drift alert fires at open, when there is no
		// duration yet, and "(ran 0.0s)" reads as a fact rather than as an absence.
		if($fDuration > 0)
		{
			$sOut .= ' (ran '.sprintf('%.1f', $fDuration).'s)';
		}

		// Only past one: a single overdue event is already named in the sentence, and "(1 events
		// overdue)" would be both redundant and ungrammatical.
		$iCount = isset($aPayload['count']) ? (int) $aPayload['count'] : 0;

		if($iCount > 1)
		{
			$sOut .= ' ('.$iCount.' events overdue)';
		}

		return $sOut;
	}

	/**
	 * The plain-text body of an alert email.
	 *
	 * Plain text and not translated, for the reasons summarise() gives: the request writing this
	 * is a background request whose locale is nobody's, and a mail that is also forwarded into a
	 * ticket system is read by a parser as often as by a person. One fact per line, the summary
	 * first so a preview pane shows the story, the link last so it is under the reader's thumb -
	 * every line printed only when the payload actually carries that fact, and Started: only when
	 * the event is not an overdue one. For every other event started_at is when the run began; for
	 * an overdue event it is only when the check noticed, and "Started: <now>" directly under a
	 * summary reading "is overdue and has not run" contradicts the sentence above it.
	 *
	 * @since 1.2.0
	 *
	 * @param mixed $aPayload A queued alert payload; every key optional.
	 * @return string The body. Never empty.
	 */
	public static function email_body($aPayload)
	{
		if(!is_array($aPayload))
		{
			$aPayload = array();
		}

		$aLines = array(
			isset($aPayload['message']) ? (string) $aPayload['message'] : self::summarise($aPayload),
			'',
			'Hook: '.(isset($aPayload['hook']) ? (string) $aPayload['hook'] : 'unknown'),
		);

		if(!empty($aPayload['started_at']) && 'overdue' !== ($aPayload['event'] ?? ''))
		{
			$aLines[] = 'Started: '.gmdate('Y-m-d H:i:s', (int) $aPayload['started_at']).' UTC';
		}

		if(isset($aPayload['duration']) && (float) $aPayload['duration'] > 0)
		{
			$aLines[] = 'Duration: '.sprintf('%.1f', (float) $aPayload['duration']).'s';
		}

		if(isset($aPayload['late_by']) && (int) $aPayload['late_by'] > 0)
		{
			$iLate    = (int) $aPayload['late_by'];
			$aLines[] = 'Late by: '.intdiv($iLate, HOUR_IN_SECONDS).'h '.intdiv($iLate % HOUR_IN_SECONDS, MINUTE_IN_SECONDS).'m';
		}

		if(isset($aPayload['count']) && (int) $aPayload['count'] > 1)
		{
			$aLines[] = 'Events overdue: '.(int) $aPayload['count'];
		}

		if(!empty($aPayload['error']))
		{
			$aLines[] = 'Error: '.(string) $aPayload['error'];
		}

		if(!empty($aPayload['url']))
		{
			$aLines[] = '';
			$aLines[] = 'Run history: '.(string) $aPayload['url'];
		}

		return implode("\n", $aLines);
	}

	/**
	 * The four alert relevant settings, with a switched-off channel projected as empty.
	 *
	 * A projection of CRONMON_Settings::all(), not a second reader of the option. This class used
	 * to re-read cronmon_settings and carry its own copy of the defaults, which meant a change to
	 * CRONMON_Settings::defaults() silently did not reach alerting - "alerts behave differently
	 * from what the Settings screen says" with nothing to point at.
	 *
	 * Read only. inc/settings/ owns registering, sanitising and rendering these; this class never
	 * writes the option.
	 *
	 * @since 1.0.0
	 *
	 * @return array array('webhook_url' => string, 'alert_email' => string, 'alerts_enabled' => bool, 'throttle_hours' => int)
	 */
	public function settings()
	{
		$aAll = CRONMON_Settings::all();

		// A channel switched off is projected as an empty address rather than as a flag every
		// caller would have to remember to check. dispatch() already treats '' as "no email to
		// send" and "no webhook to POST", and send_test() as "nothing to test", so switching a
		// channel off here is the whole change - there is no second place that decides.
		return array(
			'webhook_url'    => CRONMON_Boot::channel_on($aAll, 'webhook_enabled') ? trim((string) $aAll['webhook_url']) : '',
			'alert_email'    => CRONMON_Boot::channel_on($aAll, 'email_enabled') ? trim((string) ($aAll['alert_email'] ?? '')) : '',
			'alerts_enabled' => !empty($aAll['alerts_enabled']),
			// Zero would mean no throttle at all, which is how an incident becomes a thousand
			// identical messages. One hour is the floor, whatever was saved.
			'throttle_hours' => max(1, (int) $aAll['throttle_hours']),
		);
	}

	/**
	 * Queues one alert for delivery at shutdown.
	 *
	 * Never sends anything itself: see the class docblock for why an HTTP request must not happen
	 * inside a cron callback's critical path. The throttle is checked here rather than in
	 * dispatch(), so a throttled alert never reaches the queue at all and cannot age into a
	 * delivery an hour later.
	 *
	 * Fills in the keys that need WordPress - site, url and the three summary keys - so every
	 * caller only has to supply event, hook, args_hash, started_at and duration.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aPayload At least 'event' and 'hook'.
	 * @return bool Whether it was queued. False means disabled, no destination, or throttled.
	 */
	public function enqueue_alert($aPayload)
	{
		if(!is_array($aPayload) || empty($aPayload['hook']))
		{
			return false;
		}

		$aSettings = $this->settings();

		if(!self::has_destination($aSettings))
		{
			return false;
		}

		$sHook = (string) $aPayload['hook'];

		// Keyed on the hook only, not on hook plus args: an event scheduled with a hundred
		// different argument sets that starts fataling is one incident, not a hundred.
		// uninstall.php deletes _transient_cronmon_alerted_* - keep the prefix in step with it.
		$sKey = 'cronmon_alerted_'.md5($sHook);

		if(get_transient($sKey))
		{
			return false;
		}

		$sSummary = self::summarise($aPayload);

		// The recorder puts the fatal's error text under 'message', which the summary is about to
		// take over. Keep it under its own name so the email can print it.
		if(isset($aPayload['message']) && !isset($aPayload['error']))
		{
			$aPayload['error'] = (string) $aPayload['message'];
		}

		$aPayload['site']      = isset($aPayload['site']) ? $aPayload['site'] : home_url();
		// "s", not "hook": the Run History screen filters on its search box parameter, and a link
		// that lands on the unfiltered list is a link that makes the reader scroll for the row.
		$aPayload['url']       = isset($aPayload['url']) ? $aPayload['url'] : admin_url('tools.php?page=cronmon_runs&s='.rawurlencode($sHook));
		$aPayload['message']   = $sSummary;
		// Slack incoming webhooks reject a body with no "text"; Discord renders "content".
		// Including both means the two most common targets work with no intermediary.
		$aPayload['text']      = $sSummary;
		$aPayload['content']   = $sSummary;
		$aPayload['queued_at'] = time();

		if(!$this->insert_queue_item($aPayload))
		{
			return false;
		}

		// Set only after a durable insert, so a database failure does not suppress the retry.
		set_transient($sKey, time(), $aSettings['throttle_hours'] * HOUR_IN_SECONDS);

		return true;
	}

	/**
	 * Inserts one alert as its own non-autoloaded options row, then trims the queue to QUEUE_MAX.
	 *
	 * A row per alert rather than one shared array, so two requests enqueueing or dispatching at
	 * once can never overwrite each other's entries. A raw INSERT rather than add_option(): the
	 * name is random, so there is nothing to upsert, and the rows are never read through the
	 * options API or its cache.
	 *
	 * @since 1.5.2
	 *
	 * @param array $aPayload The alert.
	 * @return bool Whether the row was written.
	 */
	protected function insert_queue_item($aPayload)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- one row per alert; see the docblock.
		$mInserted = $wpdb->insert(
			$wpdb->options,
			array('option_name' => self::ITEM_PREFIX.bin2hex(random_bytes(16)), 'option_value' => maybe_serialize($aPayload), 'autoload' => 'off'),
			array('%s', '%s', '%s')
		);

		if(1 !== $mInserted)
		{
			return false;
		}

		// Past the bound, the oldest rows go rather than the newest.
		$sLike = $wpdb->esc_like(self::ITEM_PREFIX).'%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- there is no core API for listing options by prefix.
		$aOldIds = $wpdb->get_col($wpdb->prepare('SELECT option_id FROM %i WHERE option_name LIKE %s ORDER BY option_id DESC LIMIT %d, 1000', $wpdb->options, $sLike, self::QUEUE_MAX));

		if($aOldIds)
		{
			$sInList = implode(', ', array_fill(0, count($aOldIds), '%d'));
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- $sInList is %d placeholders only; the table and every ID are prepare() arguments.
			$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE option_id IN ({$sInList})", array_merge(array($wpdb->options), array_map('intval', $aOldIds))));
		}

		return true;
	}

	/**
	 * Delivers whatever is queued, by email and then by webhook. Hooked to 'shutdown' at PHP_INT_MAX.
	 *
	 * Anything that fails stays in the queue and is retried at a later request's shutdown, once
	 * WEBHOOK_RETRY_AFTER has passed, which is why no scheduled event is needed for retries.
	 * Entries older than a day are dropped whatever happens, so a permanently dead endpoint cannot
	 * keep a stale queue forever.
	 *
	 * New entries live in individual option rows and are claimed with a conditional SQL update.
	 * The old shared option is drained only for upgrades from versions that used it.
	 *
	 * @since 1.0.0
	 *
	 * @return void
	 */
	public function dispatch()
	{
		$this->dispatch_legacy();
		$this->dispatch_items();
	}

	/**
	 * Drains the pre-migration shared option under a lock; no new code writes to it.
	 *
	 * @since 1.5.2
	 *
	 * @return void
	 */
	protected function dispatch_legacy()
	{
		global $wpdb;

		if(!get_option('cronmon_alert_queue', array()))
		{
			return;
		}

		$sLock = 'cronmon_legacy_alerts_'.md5($wpdb->options);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a MySQL named lock; there is no table and nothing to cache.
		if(1 !== (int) $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, %d)', $sLock, 1)))
		{
			return;
		}

		try
		{
			$this->dispatch_legacy_locked();
		}
		finally
		{
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a MySQL named lock; there is no table and nothing to cache.
			$wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $sLock));
		}
	}

	/**
	 * Emails then webhooks the legacy queue under dispatch_legacy()'s lock, and clears or rewrites it.
	 *
	 * @since 1.5.2
	 *
	 * @return void
	 */
	protected function dispatch_legacy_locked()
	{
		$aQueue = get_option('cronmon_alert_queue', array());

		if(!is_array($aQueue) || !$aQueue)
		{
			return;
		}

		$aSettings = $this->settings();

		if(!self::has_destination($aSettings))
		{
			return;
		}

		$iNow   = time();
		$sEmail = $aSettings['alert_email'];

		// Drop stale entries first so neither channel sends yesterday's news.
		$aQueue = array_values(array_filter($aQueue, function($aPayload) use ($iNow)
		{
			return is_array($aPayload) && ($iNow - (int) ($aPayload['queued_at'] ?? 0)) <= self::QUEUE_TTL;
		}));

		// Everything queued was stale. Nothing below has anything to work on, and writing an empty
		// array back would leave an option where there was none.
		if(!$aQueue)
		{
			delete_option('cronmon_alert_queue');

			return;
		}

		// Email before the webhook, once per entry. An entry that stays queued because the webhook
		// is down carries the emailed flag with it, so a retry does not mail the same alert twice.
		if('' !== $sEmail)
		{
			foreach($aQueue as $iIndex => $aPayload)
			{
				if(empty($aPayload['emailed']))
				{
					$this->mail($sEmail, $aPayload);
					$aQueue[$iIndex]['emailed'] = true;
				}
			}
		}

		$sUrl = $aSettings['webhook_url'];
		$mUrl = $this->webhook_url($sUrl);

		if(false === $mUrl)
		{
			// A saved URL that will not validate right now - a DNS blip, a host-filter plugin - or a
			// webhook still resting is a webhook to retry later, not a job that is finished. Only an
			// empty one means email was the whole job. QUEUE_TTL still bounds how long a retry can go on.
			if('' !== $sUrl)
			{
				update_option('cronmon_alert_queue', $aQueue, false);

				return;
			}

			delete_option('cronmon_alert_queue');

			return;
		}

		if($this->is_egress_blocked($mUrl))
		{
			// Honour the site's own egress policy rather than routing around it. wp_safe_remote_post()
			// enforces this too, but failing early keeps a pointless request out of shutdown. The
			// emailed flags still need saving, and the rest keeps the next shutdowns from asking again.
			$this->rest_webhook();
			update_option('cronmon_alert_queue', $aQueue, false);

			return;
		}

		$aRemaining = array();
		$bStop      = false;

		foreach($aQueue as $aPayload)
		{
			if($bStop || !$this->deliver($mUrl, $aPayload))
			{
				$aRemaining[] = $aPayload;

				// One failure means the endpoint is down for this request. Trying the rest would
				// pay the timeout once per queued entry - two hundred entries at five seconds is a
				// sixteen minute shutdown, on a site that is already having a bad day.
				$bStop = true;
			}
		}

		if(!$aRemaining)
		{
			delete_option('cronmon_alert_queue');

			return;
		}

		$this->rest_webhook();
		update_option('cronmon_alert_queue', $aRemaining, false);
	}

	/**
	 * Claims independent alert rows before delivery, so concurrent shutdowns cannot send twice.
	 *
	 * @since 1.5.2
	 *
	 * @return void
	 */
	protected function dispatch_items()
	{
		global $wpdb;

		$sLike = $wpdb->esc_like(self::ITEM_PREFIX).'%';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the queue rows are claimed below, so a cached read would hand out stale claims.
		$aRows = $wpdb->get_results($wpdb->prepare('SELECT option_id, option_value FROM %i WHERE option_name LIKE %s ORDER BY option_id ASC LIMIT %d', $wpdb->options, $sLike, self::DISPATCH_MAX), ARRAY_A);
		if(!$aRows)
		{
			return;
		}

		$aSettings = $this->settings();
		if(!self::has_destination($aSettings))
		{
			return;
		}

		$sEmail = $aSettings['alert_email'];
		$sUrl = $aSettings['webhook_url'];
		$mUrl = $this->webhook_url($sUrl);

		foreach($aRows as $aRow)
		{
			$iId = (int) $aRow['option_id'];
			$sOld = (string) $aRow['option_value'];
			$aPayload = maybe_unserialize($sOld);
			if(!is_array($aPayload))
			{
				$this->delete_queue_item($iId, $sOld);
				continue;
			}
			if(!empty($aPayload['cronmon_claimed_at']) && time() - (int) $aPayload['cronmon_claimed_at'] < self::CLAIM_TTL)
			{
				continue;
			}
			// While the webhook cannot be tried, an entry with no email left to send has nothing to do
			// on this request: leave it unclaimed rather than pay a claim and a release for it on every
			// shutdown. A stale one still goes through below, so it is dropped on time.
			if(false === $mUrl && '' !== $sUrl && ('' === $sEmail || !empty($aPayload['emailed'])) && time() - (int) ($aPayload['queued_at'] ?? 0) <= self::QUEUE_TTL)
			{
				continue;
			}

			$aPayload['cronmon_claim'] = bin2hex(random_bytes(16));
			$aPayload['cronmon_claimed_at'] = time();
			$sClaimed = maybe_serialize($aPayload);
			if(!$this->replace_queue_item($iId, $sOld, $sClaimed))
			{
				continue;
			}

			if(time() - (int) ($aPayload['queued_at'] ?? 0) > self::QUEUE_TTL)
			{
				$this->delete_queue_item($iId, $sClaimed);
				continue;
			}

			if('' !== $sEmail && empty($aPayload['emailed']))
			{
				$this->mail($sEmail, $aPayload);
				$aPayload['emailed'] = true;
				$sAfterMail = maybe_serialize($aPayload);
				if(!$this->replace_queue_item($iId, $sClaimed, $sAfterMail))
				{
					continue;
				}
				$sClaimed = $sAfterMail;
			}

			if(false === $mUrl)
			{
				if('' === $sUrl)
				{
					$this->delete_queue_item($iId, $sClaimed);
				}
				else
				{
					$this->release_queue_item($iId, $sClaimed, $aPayload);
				}
				continue;
			}

			if($this->is_egress_blocked($mUrl) || !$this->deliver($mUrl, $aPayload))
			{
				$this->release_queue_item($iId, $sClaimed, $aPayload);
				$this->rest_webhook();
				break;
			}

			$this->delete_queue_item($iId, $sClaimed);
		}
	}

	/**
	 * Conditional update is the atomic claim and release primitive.
	 *
	 * @since 1.5.2
	 *
	 * @param int    $iId          The option row's option_id.
	 * @param string $sExpected    The serialized value the row must still hold.
	 * @param string $sReplacement The serialized value to write in its place.
	 * @return bool Whether the row still held $sExpected and was updated.
	 */
	protected function replace_queue_item($iId, $sExpected, $sReplacement)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a compare-and-swap; update_option() cannot condition on the current value.
		return 1 === $wpdb->query($wpdb->prepare('UPDATE %i SET option_value = %s WHERE option_id = %d AND option_value = %s', $wpdb->options, $sReplacement, $iId, $sExpected));
	}

	/**
	 * Removes an entry only while the caller still owns its exact serialized state.
	 *
	 * @since 1.5.2
	 *
	 * @param int    $iId       The option row's option_id.
	 * @param string $sExpected The serialized value the row must still hold.
	 * @return bool Whether the row still held $sExpected and was deleted.
	 */
	protected function delete_queue_item($iId, $sExpected)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- a conditional delete; delete_option() cannot condition on the current value.
		return 1 === $wpdb->query($wpdb->prepare('DELETE FROM %i WHERE option_id = %d AND option_value = %s', $wpdb->options, $iId, $sExpected));
	}

	/**
	 * Makes a failed delivery available for another request without disturbing newer rows.
	 *
	 * @since 1.5.2
	 *
	 * @param int    $iId      The option row's option_id.
	 * @param string $sClaimed The serialized, claimed value the row must still hold.
	 * @param array  $aPayload The alert, with the claim markers stripped before it is written back.
	 * @return bool Whether the row still held $sClaimed and was released.
	 */
	protected function release_queue_item($iId, $sClaimed, $aPayload)
	{
		unset($aPayload['cronmon_claim'], $aPayload['cronmon_claimed_at']);
		return $this->replace_queue_item($iId, $sClaimed, maybe_serialize($aPayload));
	}

	/**
	 * Raises an 'overdue' alert when scheduled events have sat past the missed threshold across
	 * two consecutive checks. Hooked to 'shutdown' one priority ahead of dispatch().
	 *
	 * Runs on an ordinary request, on purpose. This is the one alert that cannot come from inside
	 * cron: if cron has stopped, no cron request runs, and neither does any code hooked to a
	 * scheduled event. A page view is the request that still happens - so this is deliberately
	 * not a scheduled event, and cronmon_prune stays the plugin's only one. The limit that
	 * follows is stated on the Settings screen: a site nobody requests cannot notice anything.
	 *
	 * Two sightings, not one. A low-traffic site's first visitor in an hour spawns cron on that
	 * very request; at its shutdown the cron array still shows the backlog as overdue, but it is
	 * about to run. Alerting there would fire on every quiet site with a working cron. So the
	 * first sighting only remembers the oldest overdue timestamp, and the alert fires when a
	 * later check - at least OVERDUE_CHECK_INTERVAL on - finds that same timestamp still in the
	 * array. A live cron would have run it in between. (The doing_cron lock was considered as the
	 * discriminator and rejected: spawn_cron() sets it before the loopback request, so a blocked
	 * loopback sets it on every page view and would suppress this forever.)
	 *
	 * Skips cron and WP-CLI requests: a cron request is the one place the due set is legitimately
	 * in flux, and WP-CLI is where `wp cron event run --due-now` lives. Same two-clause idiom as
	 * CRONMON_Inspector::spawn_status().
	 *
	 * Cost when alerts are on: one alloptions read per request (see OVERDUE_THROTTLE_OPTION),
	 * beside the queue read dispatch() already makes - zero extra queries. Nothing when they are
	 * off - CRONMON_Boot never hooks this.
	 *
	 * Untrusted: the stored next-check time, which a clock that jumped back since it was written
	 * can put far ahead. Nothing writes one more than OVERDUE_CHECK_INTERVAL ahead, so anything
	 * beyond that is treated as expired instead of silencing the check until real time catches up.
	 *
	 * @since 1.2.0
	 * @since 2.0.0 A next-check time beyond time() + OVERDUE_CHECK_INTERVAL counts as expired.
	 * @since 2.0.0 Forced runs alone (late_by null) clear the sighting and never alert.
	 *
	 * @return void
	 */
	public function check_overdue()
	{
		if(wp_doing_cron() || (defined('WP_CLI') && WP_CLI))
		{
			return;
		}

		$iNow  = time();
		$iNext = (int) get_option(self::OVERDUE_THROTTLE_OPTION, 0);

		if($iNow < $iNext && $iNext <= $iNow + self::OVERDUE_CHECK_INTERVAL)
		{
			return;
		}

		// Autoload true: this is read on every front-end request, so it belongs in alloptions
		// rather than costing a query. A site upgrading from before this change may still have a
		// stale cronmon_overdue_checked transient sitting in the options table; it is harmless
		// and expires on its own inside OVERDUE_CHECK_INTERVAL, so there is nothing to migrate.
		update_option(self::OVERDUE_THROTTLE_OPTION, $iNow + self::OVERDUE_CHECK_INTERVAL, true);

		$aOverdue = self::find_overdue(_get_cron_array(), time(), self::missed_threshold());

		// Nothing overdue, or only WP Crontrol's forced runs (late_by null). A forced run's
		// timestamp 1 is the same on every click, so it cannot be told apart between sightings:
		// clear the sighting rather than let a second click match the first.
		if(null === $aOverdue || null === $aOverdue['late_by'])
		{
			delete_transient('cronmon_overdue_seen');

			return;
		}

		// First sighting of this timestamp: remember it, say nothing. A day's TTL is a ceiling,
		// not a schedule - a recovered cron makes the timestamp move and the next check resets.
		if((int) get_transient('cronmon_overdue_seen') !== $aOverdue['oldest'])
		{
			set_transient('cronmon_overdue_seen', $aOverdue['oldest'], DAY_IN_SECONDS);

			return;
		}

		/** This action is documented in inc/recorder/class--recorder.php */
		do_action('cronmon_alert', array(
			'event'      => 'overdue',
			'hook'       => $aOverdue['hook'],
			'args_hash'  => '',
			'started_at' => microtime(true),
			'duration'   => null,
			'count'      => $aOverdue['count'],
			'late_by'    => $aOverdue['late_by'],
		));
	}

	/**
	 * The webhook URL to try on this request, or false when there is none: empty, still resting
	 * (see WEBHOOK_RETRY_AFTER), or refused by wp_http_validate_url(). A refusal starts a rest of
	 * its own, since validating can mean a host lookup on every shutdown.
	 *
	 * Untrusted: the stored rest end, which a clock that jumped back since it was written can put
	 * far ahead. Nothing writes one more than WEBHOOK_RETRY_AFTER ahead, so anything beyond that is
	 * treated as expired instead of silencing the webhook until real time catches up.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sUrl The saved webhook URL.
	 * @return string|false The validated URL, or false.
	 */
	protected function webhook_url($sUrl)
	{
		$iNow  = time();
		$iNext = (int) get_option(self::WEBHOOK_RETRY_OPTION, 0);

		if('' === $sUrl || ($iNow < $iNext && $iNext <= $iNow + self::WEBHOOK_RETRY_AFTER))
		{
			return false;
		}

		$mUrl = wp_http_validate_url($sUrl);

		if(false === $mUrl)
		{
			$this->rest_webhook();
		}

		return $mUrl;
	}

	/**
	 * Holds the webhook back for WEBHOOK_RETRY_AFTER, so the next shutdowns do not pay for an
	 * endpoint that has just failed. Queued entries keep their QUEUE_TTL meanwhile.
	 *
	 * @since 2.0.0
	 *
	 * @return void
	 */
	protected function rest_webhook()
	{
		update_option(self::WEBHOOK_RETRY_OPTION, time() + self::WEBHOOK_RETRY_AFTER, true);
	}

	/**
	 * Posts one payload and says whether the endpoint accepted it.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sUrl     A URL that has already been through wp_http_validate_url().
	 * @param array  $aPayload The payload to send. Internal bookkeeping keys are stripped.
	 * @return bool True on a 2xx.
	 */
	protected function deliver($sUrl, $aPayload)
	{
		$oResponse = $this->post($sUrl, $aPayload);

		if(is_wp_error($oResponse))
		{
			return false;
		}

		$iCode = (int) wp_remote_retrieve_response_code($oResponse);

		return $iCode >= 200 && $iCode < 300;
	}

	/**
	 * Whether the site's own egress policy would refuse this URL before it left the server.
	 *
	 * WP_HTTP_BLOCK_EXTERNAL alone is not the answer. A site that blocks external requests but
	 * lists its webhook host in WP_ACCESSIBLE_HOSTS has deliberately allowed exactly this call,
	 * and refusing it here would break the feature for the most carefully-configured sites -
	 * the ones most likely to want it. Core's own matching (WP_Http::block_request) supports a
	 * leading "*." wildcard on each entry, so this does too.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sUrl The destination.
	 * @return bool True when the request would be blocked.
	 */
	protected function is_egress_blocked($sUrl)
	{
		if(!defined('WP_HTTP_BLOCK_EXTERNAL') || !WP_HTTP_BLOCK_EXTERNAL)
		{
			return false;
		}

		if(!defined('WP_ACCESSIBLE_HOSTS'))
		{
			return true;
		}

		$sHost = wp_parse_url($sUrl, PHP_URL_HOST);

		if(!$sHost)
		{
			return true;
		}

		$sHost   = strtolower($sHost);
		$aAllowed = preg_split('|,\s*|', strtolower(WP_ACCESSIBLE_HOSTS));

		foreach((array) $aAllowed as $sAllowed)
		{
			if($sHost === $sAllowed)
			{
				return false;
			}

			if(str_starts_with($sAllowed, '*.') && str_ends_with($sHost, substr($sAllowed, 1)))
			{
				return false;
			}
		}

		return true;
	}

	/**
	 * The one place this plugin makes a request to a third party. The other outbound request in the
	 * plugin, CRONMON_Inspector::spawn_status(), is a loopback to this site's own wp-cron.php.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sUrl     Validated destination.
	 * @param array  $aPayload Body, JSON encoded.
	 * @return array|WP_Error Whatever wp_safe_remote_post() returned.
	 */
	protected function post($sUrl, $aPayload)
	{
		// queued_at and emailed are ours, not the endpoint's business.
		unset($aPayload['queued_at'], $aPayload['emailed'], $aPayload['cronmon_claim'], $aPayload['cronmon_claimed_at']);

		// Untrusted: where the endpoint redirects to. The saved URL passed wp_http_validate_url(),
		// but a public endpoint could still 3xx the POST to a loopback or private address. The safe
		// variant sets reject_unsafe_urls, so core re-validates every redirect hop the same way.
		return wp_safe_remote_post($sUrl, array(
			'timeout'  => self::HTTP_TIMEOUT,
			'blocking' => true,
			'headers'  => array('Content-Type' => 'application/json'),
			'body'     => wp_json_encode($aPayload),
		));
	}

	/**
	 * Hands one alert to wp_mail(). The site's own mail path, not an outbound request from here.
	 *
	 * Fire and forget by design. wp_mail() returning true means the site's mailer accepted it,
	 * and what happens after that - SMTP plugin, host relay, spam filter - is the mailer's
	 * business, not something a retry from here can change. So unlike the webhook, email is never
	 * retried: dispatch() marks the entry emailed and moves on. A false return is not treated any
	 * differently: it means the mailer refused the message outright (a bad From address, a
	 * PHPMailer exception, another plugin short-circuiting wp_mail()), and dispatch() still marks
	 * the entry emailed and still lets the queue clear on the no-webhook path. That alert is then
	 * gone - not retried, not recorded anywhere - which is the decided cost of a fire-and-forget
	 * channel, not an oversight. A broken mailer is what the Send test alert button is for.
	 *
	 * @since 1.2.0
	 *
	 * @param string $sTo      A saved, is_email()-valid address.
	 * @param array  $aPayload The payload. message and url are already filled in by enqueue_alert().
	 * @return bool Whatever wp_mail() returned. dispatch() does not act on this value.
	 */
	protected function mail($sTo, $aPayload)
	{
		$sSummary = isset($aPayload['message']) ? (string) $aPayload['message'] : self::summarise($aPayload);

		add_filter('wp_mail_content_type', array(__CLASS__, 'plain_text'));

		$bSent = wp_mail($sTo, '[Cron Monitor] '.$sSummary, self::email_body($aPayload));

		remove_filter('wp_mail_content_type', array(__CLASS__, 'plain_text'));

		return $bSent;
	}

	/**
	 * Pins alert mail to plain text. Filter callback for 'wp_mail_content_type'.
	 *
	 * The email_body() method is deliberately one fact per line, and on any site where an SMTP plugin or a
	 * theme filters wp_mail_content_type to text/html for everything - which the popular ones do -
	 * PHPMailer runs isHTML(true) and those lines arrive as one run-on paragraph. An explicit
	 * Content-Type: header does not fix it: core applies this filter after it has parsed the
	 * headers, so the filter wins either way.
	 *
	 * Added around the one wp_mail() call and taken off again straight after, rather than added
	 * once at construction: this plugin has no business deciding the content type of the site's
	 * other mail. That is also why mail() holds the result in a variable instead of returning the
	 * call directly - returning the call would skip remove_filter() on every single send. An
	 * exception thrown out of wp_mail() by somebody else's hook would still skip it, and that is
	 * accepted rather than wrapped in try/finally: a filter cannot outlive the request it was added
	 * in, and the request this runs in is a shutdown with nothing else left to mail.
	 *
	 * @since 1.2.0
	 *
	 * @return string Always 'text/plain'.
	 */
	public static function plain_text()
	{
		return 'text/plain';
	}

	/**
	 * Sends one sample alert to every saved destination, immediately, and reports each result.
	 *
	 * Bypasses both the throttle and the queue: the point of a test button is to find out now,
	 * with the real endpoints, before anybody relies on the channel. A webhook nobody has ever
	 * successfully fired is not a safety net, and an email address with a typo in it is worse.
	 *
	 * @since 1.0.0
	 *
	 * @return array array('ok' => bool, 'message' => string) - ok only when every configured
	 *               channel succeeded; the message is already translated and is safe to show as
	 *               is, after escaping.
	 */
	public function send_test()
	{
		$aSettings = $this->settings();
		$aMessages = array();
		$bOk       = true;

		if('' !== $aSettings['webhook_url'])
		{
			$aResult     = $this->test_webhook($aSettings['webhook_url']);
			$bOk         = $bOk && $aResult['ok'];
			$aMessages[] = $aResult['message'];
		}

		if('' !== $aSettings['alert_email'])
		{
			$bSent = $this->mail($aSettings['alert_email'], self::test_payload());
			$bOk   = $bOk && $bSent;

			$aMessages[] = $bSent
				/* translators: %s: the email address the test was sent to. */
				? sprintf(__('Email handed to wp_mail() for %s. If it does not arrive, the site\'s mail setup is where to look.', 'mcron-monitor'), $aSettings['alert_email'])
				/* translators: %s: the email address the test was sent to. */
				: sprintf(__('wp_mail() refused to send to %s. Check the site\'s mail configuration.', 'mcron-monitor'), $aSettings['alert_email']);
		}

		if(!$aMessages)
		{
			return array(
				'ok'      => false,
				'message' => __('No webhook URL or email address is saved. Enter at least one and save first.', 'mcron-monitor'),
			);
		}

		return array(
			'ok'      => $bOk,
			'message' => implode(' ', $aMessages),
		);
	}

	/**
	 * The sample payload the test button sends, shaped like a real fatal.
	 *
	 * @since 1.2.0
	 *
	 * @return array A complete payload including the three summary keys and url.
	 */
	protected static function test_payload()
	{
		$aPayload = array(
			'event'      => 'fatal',
			'site'       => home_url(),
			'hook'       => 'cronmon_test_event',
			'args_hash'  => md5('a:0:{}'),
			'started_at' => (float) time(),
			'duration'   => 0.0,
			'url'        => admin_url('tools.php?page=cronmon_runs'),
		);

		$sSummary = 'Cron Monitor test alert from '.home_url().'. If you can read this, the alert channel works.';

		$aPayload['message'] = $sSummary;
		$aPayload['text']    = $sSummary;
		$aPayload['content'] = $sSummary;

		return $aPayload;
	}

	/**
	 * Fires the sample payload at the webhook and says exactly what came back. A 2xx ends any
	 * rest (see WEBHOOK_RETRY_AFTER), so queued alerts go out on the next shutdown.
	 *
	 * Untrusted: the saved URL (re-validated by wp_http_validate_url() and sent with
	 * wp_safe_remote_post()) and the response (only its status code decides anything).
	 *
	 * @since 1.2.0
	 * @since 2.0.0 A 2xx clears WEBHOOK_RETRY_OPTION.
	 *
	 * @param string $sUrl The saved webhook URL, not yet validated.
	 * @return array array('ok' => bool, 'message' => string), message translated.
	 */
	protected function test_webhook($sUrl)
	{
		$mUrl = wp_http_validate_url($sUrl);

		if(false === $mUrl)
		{
			return array(
				'ok'      => false,
				'message' => __('The saved webhook URL is not usable. Enter an http or https URL and save first.', 'mcron-monitor'),
			);
		}

		if($this->is_egress_blocked($mUrl))
		{
			return array(
				'ok'      => false,
				'message' => __('WP_HTTP_BLOCK_EXTERNAL is enabled on this site and this host is not in WP_ACCESSIBLE_HOSTS, so the request would be blocked before it left. Add the webhook host to WP_ACCESSIBLE_HOSTS in wp-config.php, or disable WP_HTTP_BLOCK_EXTERNAL.', 'mcron-monitor'),
			);
		}

		$oResponse = $this->post($mUrl, self::test_payload());

		if(is_wp_error($oResponse))
		{
			return array(
				'ok'      => false,
				/* translators: %s: the HTTP error returned by the webhook endpoint. */
				'message' => sprintf(__('Webhook request failed: %s', 'mcron-monitor'), $oResponse->get_error_message()),
			);
		}

		$iCode = (int) wp_remote_retrieve_response_code($oResponse);

		if($iCode >= 200 && $iCode < 300)
		{
			// The endpoint works now, so the queue need not wait out a rest an earlier failure set.
			delete_option(self::WEBHOOK_RETRY_OPTION);

			return array(
				'ok'      => true,
				/* translators: %d: the HTTP status code the endpoint returned. */
				'message' => sprintf(__('Webhook delivered. The endpoint answered %d.', 'mcron-monitor'), $iCode),
			);
		}

		return array(
			'ok'      => false,
			/* translators: 1: HTTP status code, 2: HTTP status message. */
			'message' => sprintf(__('The webhook endpoint answered %1$d %2$s. Nothing was delivered.', 'mcron-monitor'), $iCode, wp_remote_retrieve_response_message($oResponse)),
		);
	}

	/**
	 * Adds this plugin's checks to Site Health. Filter callback for 'site_status_tests'.
	 *
	 * The overdue check lives here rather than in the recorder because a dead cron runs no cron
	 * request, so nothing hooked to an event can report it. Since 1.2.0 check_overdue() raises the
	 * same finding as an alert, from the shutdown of an ordinary request - the request that still
	 * happens when cron does not. Both share missed_threshold(), so they cannot disagree. What
	 * neither can do is notice anything on a site that receives no requests at all; that takes
	 * external uptime monitoring, or something polling the REST health route.
	 *
	 * All four tests are registered unconditionally: CRONMON_Inspector ships in the same file set
	 * as this class and a plugin updates atomically, so there is no half-updated install to guard
	 * against.
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $aTests The tests array Site Health is assembling.
	 * @return mixed The same array, with this plugin's direct tests added.
	 */
	public function register_site_status_tests($aTests)
	{
		if(!is_array($aTests))
		{
			return $aTests;
		}

		$aTests['direct']['cronmon_overdue_events'] = array(
			'label' => __('Scheduled events are running on time', 'mcron-monitor'),
			'test'  => array($this, 'test_overdue_events'),
		);

		$aTests['direct']['cronmon_cron_option'] = array(
			'label' => __('The cron option is a healthy size', 'mcron-monitor'),
			'test'  => array($this, 'test_cron_option'),
		);

		$aTests['direct']['cronmon_duplicates'] = array(
			'label' => __('No duplicate scheduled events', 'mcron-monitor'),
			'test'  => array($this, 'test_duplicates'),
		);

		$aTests['direct']['cronmon_orphans'] = array(
			'label' => __('No orphaned scheduled events', 'mcron-monitor'),
			'test'  => array($this, 'test_orphans'),
		);

		return $aTests;
	}

	/**
	 * Reports events that are overdue by more than core's own missed threshold.
	 *
	 * The thresholds are core's, taken from WP_Site_Health's constructor
	 * (wp-admin/includes/class-wp-site-health.php lines 43-49) rather than invented: late 0 and
	 * missed -5 minutes normally, relaxing to -15 minutes and -1 hour under DISABLE_WP_CRON. A
	 * site running a real system cron every fifteen minutes is correctly configured and must not
	 * be told it is broken, which is exactly what a stricter number would do.
	 *
	 * @since 1.0.0
	 *
	 * @return array A Site Health result array.
	 */
	public function test_overdue_events()
	{
		$aResult = self::result(
			'cronmon_overdue_events',
			__('Scheduled events are running on time', 'mcron-monitor'),
			'good',
			__('No scheduled event is overdue. WP-Cron is being triggered and is keeping up with the schedule.', 'mcron-monitor')
		);

		$aCron = _get_cron_array();

		if(!is_array($aCron) || !$aCron)
		{
			return $aResult;
		}

		$iNow     = time();
		$iMissed  = self::missed_threshold();
		$iLate    = self::late_threshold();
		$iOverdue = 0;
		$iBehind  = 0;

		// Only the top level timestamps are read here. Anything that needs to understand the
		// events themselves is the Inspector's job, not this class's.
		foreach($aCron as $mTimestamp => $mEvents)
		{
			if(!is_numeric($mTimestamp))
			{
				continue;
			}

			$iOffset = (int) $mTimestamp - $iNow;

			if($iOffset < $iMissed)
			{
				$iOverdue++;
			}
			elseif($iOffset < $iLate)
			{
				$iBehind++;
			}
		}

		if($iOverdue > 0)
		{
			$aResult['status'] = 'critical';
			$aResult['label']  = __('Scheduled events are overdue', 'mcron-monitor');
			/* translators: %d: number of overdue event timestamps. */
			$aResult['description'] = '<p>'.esc_html(sprintf(_n('%d scheduled event is past due by more than WordPress considers acceptable. WP-Cron is either not being triggered at all, or one long running event is holding the lock.', '%d scheduled events are past due by more than WordPress considers acceptable. WP-Cron is either not being triggered at all, or one long running event is holding the lock.', $iOverdue, 'mcron-monitor'), $iOverdue)).'</p>';

			$sSpawn = $this->spawn_reason();

			if('' !== $sSpawn)
			{
				// "Your events are overdue" is where the reader is standing when they need the
				// cause, so it goes here rather than into a test of its own. Only on the overdue
				// branch: on a healthy site the probe would be an outbound request bought with
				// nothing.
				$aResult['description'] .= '<p>'.esc_html($sSpawn).'</p>';
			}

			return $aResult;
		}

		if($iBehind > 0)
		{
			$aResult['status'] = 'recommended';
			$aResult['label']  = __('Scheduled events are slightly late', 'mcron-monitor');
			/* translators: %d: number of late event timestamps. */
			$aResult['description'] = '<p>'.esc_html(sprintf(_n('%d scheduled event is running late, but not far enough behind to be a failure. This is normal on a site with little traffic.', '%d scheduled events are running late, but not far enough behind to be a failure. This is normal on a site with little traffic.', $iBehind, 'mcron-monitor'), $iBehind)).'</p>';
		}

		return $aResult;
	}

	/**
	 * Why the wp-cron.php spawn probe failed, for a test that has already found a real problem.
	 *
	 * Site Health direct tests are not only run when somebody opens the Site Health screen: core's
	 * wp_cron_scheduled_check() (wp-admin/includes/class-wp-site-health.php) runs every direct test
	 * that has not set skip_cron, on the wp_site_health_scheduled_check cron event. So this method
	 * really can be reached from a request no user initiated - and spawn_status() is what refuses to
	 * probe there. The guard is deliberately not repeated here: it is one method's promise, and a
	 * copy in one of three callers is how the two drift apart. What comes back on that path is the
	 * cached answer or nothing, never a fresh request.
	 *
	 * @since 1.1.0
	 *
	 * @return string The plain-English cause, or '' when the probe passed, did not apply to this
	 *                site, or was refused because no user initiated this request.
	 */
	protected function spawn_reason()
	{
		$oInspector = $this->inspector();

		if(null === $oInspector || !method_exists($oInspector, 'spawn_status'))
		{
			return '';
		}

		$aSpawn = $oInspector->spawn_status();

		return is_array($aSpawn) ? (string) ($aSpawn['reason'] ?? '') : '';
	}

	/**
	 * Reports the size of the cron option.
	 *
	 * @since 1.0.0
	 *
	 * @return array A Site Health result array.
	 */
	public function test_cron_option()
	{
		$oInspector = $this->inspector();

		if(null === $oInspector || !method_exists($oInspector, 'get_option_health'))
		{
			return self::result('cronmon_cron_option', __('The cron option is a healthy size', 'mcron-monitor'), 'good', __('This check could not run in this request.', 'mcron-monitor'));
		}

		$aHealth   = $oInspector->get_option_health();
		$iBytes    = isset($aHealth['bytes']) ? (int) $aHealth['bytes'] : 0;
		$iEvents   = isset($aHealth['events']) ? (int) $aHealth['events'] : 0;
		$sSeverity = isset($aHealth['severity']) ? (string) $aHealth['severity'] : 'ok';

		$aStatuses = array('ok' => 'good', 'warning' => 'recommended', 'critical' => 'critical');

		/* translators: 1: size in kilobytes, 2: number of scheduled events. */
		$sDescription = sprintf(_n('The cron option holds %1$s KB across %2$s scheduled event.', 'The cron option holds %1$s KB across %2$s scheduled events.', $iEvents, 'mcron-monitor'), number_format_i18n($iBytes / 1024, 1), number_format_i18n($iEvents));

		if('ok' !== $sSeverity)
		{
			// 150 KB is not an arbitrary number: it is core's own wp_max_autoloaded_option_size
			// default, the limit WordPress applies to every other option and cannot apply to this
			// one. Saying so turns a figure into an argument.
			$sDescription .= ' '.__('WordPress warns about any other autoloaded option above 150 KB. The cron option is exempt from that check, not immune to the cost of it.', 'mcron-monitor');
		}

		return self::result(
			'cronmon_cron_option',
			'ok' === $sSeverity ? __('The cron option is a healthy size', 'mcron-monitor') : __('The cron option has grown large', 'mcron-monitor'),
			isset($aStatuses[$sSeverity]) ? $aStatuses[$sSeverity] : 'good',
			$sDescription
		);
	}

	/**
	 * Reports genuine duplicate scheduled events.
	 *
	 * @since 1.0.0
	 *
	 * @return array A Site Health result array.
	 */
	public function test_duplicates()
	{
		$aCron = _get_cron_array();

		$aGroups = CRONMON_Inspector::find_duplicates(CRONMON_Inspector::group_events(is_array($aCron) ? $aCron : array()));
		$iGroups = count($aGroups);

		if(!$iGroups)
		{
			return self::result('cronmon_duplicates', __('No duplicate scheduled events', 'mcron-monitor'), 'good', __('Every scheduled event is registered once. Nothing is queued to run twice.', 'mcron-monitor'));
		}

		return self::result(
			'cronmon_duplicates',
			__('Duplicate scheduled events found', 'mcron-monitor'),
			'recommended',
			/* translators: %d: number of duplicate groups. */
			sprintf(_n('%d event is scheduled more than once with the same hook, arguments and schedule, so its callback runs more times than intended. Cron Monitor can remove the extras.', '%d events are scheduled more than once with the same hook, arguments and schedule, so their callbacks run more times than intended. Cron Monitor can remove the extras.', $iGroups, 'mcron-monitor'), $iGroups)
		);
	}

	/**
	 * Reports events that have been observed running with no callback listening.
	 *
	 * The evidence is the observed run counters in cronmon_hooks, not a scan of the cron option:
	 * an event with no callback registered in this admin request may simply belong to a plugin
	 * that registers it elsewhere. Only "we watched it fire, repeatedly, and nothing listened"
	 * is a verdict rather than a guess.
	 *
	 * @since 1.0.0
	 *
	 * @return array A Site Health result array.
	 */
	public function test_orphans()
	{
		$aResult = self::result('cronmon_orphans', __('No orphaned scheduled events', 'mcron-monitor'), 'good', __('Every observed event had something listening for it.', 'mcron-monitor'));

		if(!is_object($this->oStore) || !$this->oStore->tables_exist())
		{
			return $aResult;
		}

		$iOrphans = 0;

		// A hook paused in WP Crontrol, or paused by this plugin's own CRONMON_Pauser, has its
		// callbacks removed before our close bracket runs, so it accumulates "observed, no
		// callbacks" runs and would be reported here as left over from code that is no longer
		// installed. The Events screen already refuses to judge these for either pauser; this
		// test has to refuse too, or the plugin contradicts itself on the one recommendation that
		// must never be wrong.
		$aPaused = CRONMON_Inspector::paused_hooks();

		foreach($this->oStore->get_all_hook_states() as $aState)
		{
			$sHook = isset($aState['hook']) ? (string) $aState['hook'] : '';

			if(isset($aPaused[$sHook]) || CRONMON_Pauser::is_paused($sHook))
			{
				continue;
			}

			// array_key_exists, not isset(): a stored NULL (never changed since tracking began) is
			// a real answer and must reach orphan_verdict() as null, matching the Events screen -
			// the two surfaces must never disagree about whether an event is safe to delete.
			$mChangedAt = array_key_exists('callbacks_changed_at', $aState) ? $aState['callbacks_changed_at'] : false;

			// has_action() rather than $wp_filter directly: same answer, and it is the documented
			// API. An empty array means nothing is registered right now, in this request.
			$aVerdict = CRONMON_Inspector::orphan_verdict(
				(int) (isset($aState['runs_total']) ? $aState['runs_total'] : 0),
				(int) (isset($aState['runs_with_cb']) ? $aState['runs_with_cb'] : 0),
				('' !== $sHook && has_action($sHook)) ? array($sHook) : array(),
				$mChangedAt
			);

			if(isset($aVerdict['verdict']) && 'orphaned' === $aVerdict['verdict'])
			{
				$iOrphans++;
			}
		}

		if(!$iOrphans)
		{
			return $aResult;
		}

		$aResult['status'] = 'recommended';
		$aResult['label']  = __('Orphaned scheduled events found', 'mcron-monitor');
		/* translators: %d: number of orphaned events. */
		$aResult['description'] = '<p>'.esc_html(sprintf(_n('%d scheduled event has been observed running repeatedly with nothing listening for it. It is left over from code that is no longer installed, and every cron request pays for it.', '%d scheduled events have been observed running repeatedly with nothing listening for them. They are left over from code that is no longer installed, and every cron request pays for them.', $iOrphans, 'mcron-monitor'), $iOrphans)).'</p>';

		return $aResult;
	}

	/**
	 * Seconds of lateness past which core calls an event missed rather than late.
	 *
	 * Copied from WP_Site_Health's constructor, class-wp-site-health.php lines 43-49. Negative,
	 * because it is compared against (timestamp - now).
	 *
	 * @since 1.5.1
	 *
	 * @return int A negative number of seconds: -1 hour when DISABLE_WP_CRON is on, since an
	 *             external crontab is expected to be coarser, otherwise -5 minutes.
	 */
	protected static function missed_threshold()
	{
		if(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON)
		{
			return -1 * HOUR_IN_SECONDS;
		}

		return -5 * MINUTE_IN_SECONDS;
	}

	/**
	 * Seconds of lateness past which core calls an event late. Same source as missed_threshold().
	 *
	 * @since 1.5.1
	 *
	 * @return int -15 minutes when DISABLE_WP_CRON is on, otherwise 0 - meaning any event past
	 *             its timestamp is already late.
	 */
	protected static function late_threshold()
	{
		if(defined('DISABLE_WP_CRON') && DISABLE_WP_CRON)
		{
			return -15 * MINUTE_IN_SECONDS;
		}

		return 0;
	}

	/**
	 * The shared Inspector instance.
	 *
	 * Taken from the plugin's own accessor rather than constructed here: a second instance would
	 * be a second answer to "which object reads the cron option".
	 *
	 * Reached through $GLOBALS['oCRONMONMain'] until 1.4.0, where it could legitimately be null
	 * because Main was not always up - so every caller carried a null guard. cronmon_inspector()
	 * builds on demand and cannot return null, and the guards went with the global.
	 *
	 * @since 1.0.0
	 *
	 * @return CRONMON_Inspector The shared instance.
	 */
	protected function inspector()
	{
		return cronmon_inspector();
	}

	/**
	 * Assembles a Site Health result array in the shape core expects.
	 *
	 * @since 1.5.1
	 *
	 * @param string $sId          Test id, echoed back in the 'test' key.
	 * @param string $sLabel       Headline shown in the results list.
	 * @param string $sStatus      'good', 'recommended' or 'critical'.
	 * @param string $sDescription Plain text; wrapped and escaped here.
	 * @return array A Site Health result: label, status, badge, description, actions, test. The
	 *               badge is fixed to Performance so every test of this plugin groups together.
	 */
	protected static function result($sId, $sLabel, $sStatus, $sDescription)
	{
		return array(
			'label'       => $sLabel,
			'status'      => $sStatus,
			'badge'       => array(
				'label' => __('Performance', 'mcron-monitor'),
				'color' => 'blue',
			),
			'description' => '<p>'.esc_html($sDescription).'</p>',
			'actions'     => '',
			'test'        => $sId,
		);
	}
}
