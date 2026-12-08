<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * Every read and write this plugin makes against its own two tables.
 *
 * Only two other places touch these tables with $wpdb: CRONMON_Runs_Table, whose paged,
 * sorted and filtered SELECT (and its status counts) over cronmon_runs is the list table's job,
 * and uninstall.php, which drops them. Everything else goes through here: the recorder hands
 * this class field arrays, the other admin screens ask it for rows, and the schema text comes
 * from CRONMON_Store_Schema. That boundary is what lets the recorder be reasoned about as a
 * bracket around a callback rather than as database code running inside one.
 *
 * The run lifecycle is deliberately two writes rather than one:
 *
 *   open_run()  INSERT with status RUNNING, before the callback executes
 *   close_run() UPDATE by primary key, after it returns
 *
 * A single INSERT at close would be cheaper and would lose exactly the events this plugin
 * exists to show - a fatal, an out-of-memory kill or a max_execution_time timeout never
 * reaches the close, so the row would never be written at all. Two writes, the second one by
 * primary key, buys durability for the failure case.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Store
{
	/**
	 * Bumped whenever CRONMON_Store_Schema changes. maybe_upgrade() compares this against the
	 * cronmon_db_version option on every load, not only on activation - activation does not
	 * fire when a plugin is updated in place.
	 *
	 * 3 adds KEY pinned_time to cronmon_hooks - get_pinned_hooks() runs on the first recurring
	 * reschedule of every cron request and was a full table scan without it - and flips
	 * cronmon_settings to autoloaded, which maybe_upgrade() does for installs already on 2.
	 *
	 * 4 adds callbacks_changed_at to cronmon_hooks - the last time this event's registered
	 * callback set was observed to differ from what was stored before.
	 *
	 * 5: no schema change; forces the one-time per-site self-heal that schedules cronmon_prune
	 * on multisite subsites (1.5.2).
	 * 6: full-hook digest unique key replaces the 150-character hook prefix key.
	 *
	 * The number itself lives in mcron-monitor.php as CRONMON_DB_VERSION since 1.4.0, so that
	 * cronmon_maybe_upgrade() can compare against it without loading this class. Still one number:
	 * this constant is that constant. Bump it there.
	 */
	const DB_VERSION = CRONMON_DB_VERSION;

	/** Inserted at open. Still 0 after the request ended means a hard kill: OOM or timeout. */
	const STATUS_RUNNING = 0;

	/** Closed cleanly, no errors recorded. */
	const STATUS_OK = 1;

	/** Closed, but the callback raised notices, warnings or deprecations. */
	const STATUS_WARNING = 2;

	/** A fatal was found by error_get_last() at shutdown while this run was still open. */
	const STATUS_FATAL = 3;

	/** Closed with callback_count = 0: the hook fired and nothing was listening. */
	const STATUS_NO_CALLBACK = 4;

	/** Opened, never closed, no fatal: a hook pauser removed the close bracket, or a callback called exit. */
	const STATUS_INTERRUPTED = 5;

	/** Was due in this request and never opened here: the lock was handed to a later process. */
	const STATUS_STARVED = 6;

	/** The hook was paused here, so its callbacks were suppressed and none of them ran. */
	const STATUS_PAUSED = 7;

	/**
	 * The stored statuses that count as failed, in the order runs_where() binds them. A RUNNING row
	 * older than the killed cutoff is failed too; is_failed_run() and runs_where() add that test.
	 */
	const FAILED_STATUSES = array(self::STATUS_FATAL, self::STATUS_INTERRUPTED, self::STATUS_STARVED);

	/** Hook of the one synthetic STARVED row past the recorder's cap; its args_hash is the count of events not listed. */
	const STARVED_OVERFLOW_HOOK = 'cronmon_starved_overflow';

	/** Longest error message stored. Messages can carry absolute paths and order data, so they are capped rather than kept whole. */
	const ERROR_MESSAGE_MAX = 2000;

	/** Longest encoded context log stored per run. Bounds what a chatty do_action('cronmon_log') caller can write. */
	const CONTEXT_MAX = 8000;

	/**
	 * Table name for the per-run history, on the current site.
	 *
	 * $wpdb->prefix and not $wpdb->base_prefix: on multisite each site keeps its own cron
	 * option and therefore its own runs, and a shared table would mix them.
	 *
	 * @since 1.0.0
	 *
	 * @return string Fully prefixed table name. An SQL identifier: callers bind it to prepare()'s
	 *                %i placeholder rather than interpolating it into the statement.
	 */
	public function runs_table()
	{
		global $wpdb;

		return $wpdb->prefix.'cronmon_runs';
	}

	/**
	 * Table name for the per-(hook, args) state, on the current site.
	 *
	 * @since 1.0.0
	 *
	 * @return string Fully prefixed table name, bound to %i by callers like runs_table()'s.
	 */
	public function hooks_table()
	{
		global $wpdb;

		return $wpdb->prefix.'cronmon_hooks';
	}

	/**
	 * Creates or updates both tables and records the schema version.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether both tables exist after dbDelta completed.
	 */
	public function install()
	{
		global $wpdb;

		require_once ABSPATH.'wp-admin/includes/upgrade.php';

		$sCharsetCollate = $wpdb->get_charset_collate();

		if(!$this->migrate_hook_digest())
		{
			return false;
		}

		dbDelta(CRONMON_Store_Schema::runs_sql($wpdb->prefix, $sCharsetCollate));
		dbDelta(CRONMON_Store_Schema::hooks_sql($wpdb->prefix, $sCharsetCollate));

		if(!$this->tables_exist() || !$this->hook_index_exists('hook_args_digest') || $this->hook_index_exists('hook_args'))
		{
			// Leave the old version in place so the next request can retry a partial install.
			return false;
		}

		// Autoloaded on purpose: maybe_upgrade() reads this on every request, and one small
		// integer already in the alloptions cache costs nothing, where a non-autoloaded read
		// would be a query per request. Individual alert rows stay non-autoloaded.
		update_option('cronmon_db_version', self::DB_VERSION, true);

		return true;
	}

	/**
	 * Replaces the old 150-character prefix key without leaving existing rows unprotected.
	 * Each step is idempotent so a failed ALTER can be retried on the next request.
	 *
	 * @since 1.5.2
	 *
	 * @return bool Whether an existing hooks table was migrated, or no table exists yet.
	 */
	protected function migrate_hook_digest()
	{
		global $wpdb;

		$sTable = $this->hooks_table();
		// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- a one-time schema migration of this plugin's own table; dbDelta() cannot swap a unique key.
		if($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($sTable))) !== $sTable)
		{
			return true;
		}

		if(!$wpdb->get_var($wpdb->prepare('SHOW COLUMNS FROM %i LIKE %s', $sTable, 'hook_digest')))
		{
			if(false === $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD COLUMN hook_digest char(32) NULL AFTER hook', $sTable)))
			{
				return false;
			}
		}

		if(false === $wpdb->query($wpdb->prepare("UPDATE %i SET hook_digest = MD5(hook) WHERE hook_digest IS NULL OR hook_digest = ''", $sTable)))
		{
			return false;
		}

		if(!$this->hook_index_exists('hook_args_digest') && false === $wpdb->query($wpdb->prepare('ALTER TABLE %i ADD UNIQUE KEY hook_args_digest (hook_digest, args_hash)', $sTable)))
		{
			return false;
		}

		if($this->hook_index_exists('hook_args') && false === $wpdb->query($wpdb->prepare('ALTER TABLE %i DROP INDEX hook_args', $sTable)))
		{
			return false;
		}

		return false !== $wpdb->query($wpdb->prepare('ALTER TABLE %i MODIFY hook_digest char(32) NOT NULL', $sTable));
		// phpcs:enable
	}

	/**
	 * Checks a migration precondition: whether a named index already exists on the hooks table.
	 *
	 * @since 1.5.2
	 *
	 * @param string $sName Index name.
	 * @return bool Whether the named hooks-table index exists.
	 */
	protected function hook_index_exists($sName)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- schema introspection during a migration; a cached answer would be stale by the next ALTER.
		return (bool) $wpdb->get_var($wpdb->prepare('SHOW INDEX FROM %i WHERE Key_name = %s', $this->hooks_table(), $sName));
	}

	/**
	 * Installs the schema when the stored version is behind the code's.
	 *
	 * Called on every load rather than only from the activation hook, because activation does
	 * not fire when a plugin is updated - a site that upgrades from 0.1.0 to 0.2.0 would
	 * otherwise run new code against an old schema until it was manually reactivated.
	 *
	 * @since 1.0.0
	 *
	 * @return bool Whether the schema is ready.
	 */
	public function maybe_upgrade()
	{
		if((int) get_option('cronmon_db_version', 0) === self::DB_VERSION)
		{
			return true;
		}

		// Version 3 moves cronmon_settings into alloptions. It is a seven-key array read by the
		// alert dispatcher on every shutdown and by the Action Scheduler recorder on every queue
		// run, and a non-autoloaded read of an absent option costs a query per request without a
		// persistent object cache. New installs get it from ajax_save(); this is the line that
		// flips the ones that already exist.
		wp_set_option_autoload('cronmon_settings', true);

		return $this->install();
	}

	/**
	 * Opens a run row before the cron callback executes.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aFields Keys: request_id, hook, args_hash, scheduled_at, started_at,
	 *                       callback_count, status.
	 * @return int The new row's id, or 0 when the insert failed. close_run() treats 0 as a no-op,
	 *             so a failed insert degrades to "this run was not recorded" rather than to an error.
	 */
	public function open_run($aFields)
	{
		global $wpdb;

		$aRow = array(
			'request_id'     => substr((string) ($aFields['request_id'] ?? ''), 0, 40),
			'hook'           => self::stored_hook($aFields['hook'] ?? ''),
			'args_hash'      => substr((string) ($aFields['args_hash'] ?? ''), 0, 32),
			'scheduled_at'   => (int) ($aFields['scheduled_at'] ?? 0),
			'started_at'     => (float) ($aFields['started_at'] ?? microtime(true)),
			'callback_count' => isset($aFields['callback_count']) ? (int) $aFields['callback_count'] : null,
			'status'         => (int) ($aFields['status'] ?? self::STATUS_RUNNING),
		);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, and $wpdb->insert() prepares every value; caching a write makes no sense.
		$bOk = $wpdb->insert($this->runs_table(), $aRow, array('%s', '%s', '%s', '%d', '%f', '%d', '%d'));

		return $bOk ? (int) $wpdb->insert_id : 0;
	}

	/**
	 * Closes a run row after the cron callback returns, or classifies it at shutdown.
	 *
	 * @since 1.0.0
	 *
	 * @param int   $iId     The id open_run() returned. 0 is a no-op.
	 * @param array $aFields Any of: duration, memory_peak, queries, status, error_type,
	 *                       error_count, error_message. Keys that are absent are left alone.
	 * @return void
	 */
	public function close_run($iId, $aFields)
	{
		global $wpdb;

		$iId = (int) $iId;

		if($iId < 1)
		{
			return;
		}

		$aRow     = array();
		$aFormats = array();

		// Built key by key rather than from a fixed list: the shutdown path knows the status
		// and nothing else, and must not overwrite a duration another path already stored.
		$aTypes = array(
			'duration'    => '%f',
			'memory_peak' => '%d',
			'queries'     => '%d',
			'status'      => '%d',
			'error_type'  => '%d',
			'error_count' => '%d',
		);

		foreach($aTypes as $sKey => $sFormat)
		{
			if(!array_key_exists($sKey, $aFields))
			{
				continue;
			}

			$aRow[$sKey]  = ('%f' === $sFormat) ? (float) $aFields[$sKey] : (int) $aFields[$sKey];
			$aFormats[]   = $sFormat;
		}

		if(array_key_exists('error_message', $aFields))
		{
			$aRow['error_message'] = self::truncate_message($aFields['error_message']);
			$aFormats[]            = '%s';
		}

		if(array_key_exists('context', $aFields))
		{
			// Capped as a note list before encoding, never as a string after: a cut through the
			// middle of the JSON leaves a column json_decode() cannot read, which loses every note
			// instead of the oldest few. A JSON string is still accepted and re-capped the same way.
			$mContext        = is_string($aFields['context']) ? json_decode($aFields['context'], true) : $aFields['context'];
			$aRow['context'] = is_array($mContext) ? self::encode_context($mContext) : '';
			$aFormats[]      = '%s';
		}

		if(!$aRow)
		{
			return;
		}

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, $wpdb->update() prepares every value, and the WHERE is the primary key.
		$wpdb->update($this->runs_table(), $aRow, array('id' => $iId), $aFormats, array('%d'));
	}

	/**
	 * Inserts one already-final run row.
	 *
	 * Used where there is no open/close pair to bracket: Action Scheduler failures, which arrive
	 * as finished events. STARVED reconciliation at shutdown writes through insert_starved_batch()
	 * instead, one statement for the whole set.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aFields Same keys as open_run(), plus any close_run() key.
	 * @return int The new row's id, or 0 on failure.
	 */
	public function insert_run($aFields)
	{
		$iId = $this->open_run($aFields);

		if($iId < 1)
		{
			return 0;
		}

		$aClose = array_intersect_key(
			$aFields,
			array_flip(array('duration', 'memory_peak', 'queries', 'status', 'error_type', 'error_count', 'error_message', 'context'))
		);

		if($aClose)
		{
			$this->close_run($iId, $aClose);
		}

		return $iId;
	}

	/**
	 * Creates or updates the per-(hook, args) state row.
	 *
	 * Counter fields are passed as increments, not as absolute values: two cron processes can
	 * close a run for the same hook at the same moment, and "runs_total = runs_total + 1" is
	 * correct under that race where a read-then-write would lose one of them. Everything else
	 * is a plain assignment, and only the keys actually supplied are written.
	 *
	 * restart_counters makes runs_total and runs_with_cb start again from the supplied values. The
	 * recorder sets it when the callback set changes: those two are the orphan verdict's evidence,
	 * and runs observed under a callback set that no longer exists say nothing about the current
	 * one. Without it, one run with callbacks before the owning plugin was deactivated kept the
	 * event "cron-only, do not delete" forever.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHook      Hook name.
	 * @param string $sArgsHash  md5(serialize($args)) - core's own key for the event.
	 * @param array  $aFields    Increments: runs_total, runs_with_cb, runs_failed.
	 *                           Assignments: callbacks, components, pinned_time, observed_at,
	 *                           interval_secs, last_started, callbacks_changed_at, dedupe_guard.
	 *                           Flag: restart_counters.
	 * @return bool False when the statement failed and nothing was written.
	 */
	public function upsert_hook($sHook, $sArgsHash, $aFields)
	{
		global $wpdb;

		$sHook     = self::stored_hook($sHook);
		$sArgsHash = substr((string) $sArgsHash, 0, 32);

		$aIncrements = array('runs_total', 'runs_with_cb', 'runs_failed');
		$aRestart    = empty($aFields['restart_counters']) ? array() : array('runs_total', 'runs_with_cb');
		$aStrings    = array('callbacks', 'components', 'pinned_time');
		$aFloats     = array('observed_at', 'last_started', 'callbacks_changed_at');
		$aInts       = array('interval_secs', 'dedupe_guard');

		// Column names are bound to %i and values to their own placeholders; the only text that
		// varies is how many of each there are. $aUpdates holds placeholder fragments only, and
		// $aUpdateArgs the column names that fill them, in the same order.
		$aColumns    = array('hook', 'hook_digest', 'args_hash');
		$aValues     = array($sHook, self::hook_digest($sHook), $sArgsHash);
		$aFormats    = array('%s', '%s', '%s');
		$aUpdates    = array();
		$aUpdateArgs = array();

		foreach($aIncrements as $sKey)
		{
			if(!array_key_exists($sKey, $aFields))
			{
				continue;
			}

			$aColumns[]  = $sKey;
			$aValues[]   = (int) $aFields[$sKey];
			$aFormats[]  = '%d';

			if(in_array($sKey, $aRestart, true))
			{
				$aUpdates[] = '%i = VALUES(%i)';
				array_push($aUpdateArgs, $sKey, $sKey);
				continue;
			}

			$aUpdates[]  = '%i = %i + VALUES(%i)';
			array_push($aUpdateArgs, $sKey, $sKey, $sKey);
		}

		foreach($aStrings as $sKey)
		{
			if(!array_key_exists($sKey, $aFields))
			{
				continue;
			}

			$aColumns[]  = $sKey;
			$aValues[]   = (string) $aFields[$sKey];
			$aFormats[]  = '%s';
			$aUpdates[]  = '%i = VALUES(%i)';
			array_push($aUpdateArgs, $sKey, $sKey);
		}

		foreach($aFloats as $sKey)
		{
			if(!array_key_exists($sKey, $aFields))
			{
				continue;
			}

			$aColumns[]  = $sKey;
			$aValues[]   = (float) $aFields[$sKey];
			$aFormats[]  = '%f';
			$aUpdates[]  = '%i = VALUES(%i)';
			array_push($aUpdateArgs, $sKey, $sKey);
		}

		foreach($aInts as $sKey)
		{
			// A null is dropped from the statement entirely rather than bound to %d. prepare()
			// runs every value through wpdb::_real_escape(), which returns '' for a non-scalar,
			// and vsprintf('%d', '') is 0 - so a null interval_secs would be stored as the
			// number zero and a single event would look like it recurred instantly. Leaving the
			// column out keeps it at its schema NULL.
			if(!array_key_exists($sKey, $aFields) || null === $aFields[$sKey])
			{
				continue;
			}

			$aColumns[]  = $sKey;
			$aValues[]   = (int) $aFields[$sKey];
			$aFormats[]  = '%d';
			$aUpdates[]  = '%i = VALUES(%i)';
			array_push($aUpdateArgs, $sKey, $sKey);
		}

		if(!$aUpdates)
		{
			// Nothing to change, but the row must exist. Touching hook with its own value is
			// the cheapest no-op that still makes the statement valid.
			$aUpdates[]  = '%i = VALUES(%i)';
			$aUpdateArgs = array('hook', 'hook');
		}

		$sColumns = implode(', ', array_fill(0, count($aColumns), '%i'));
		$sValues  = implode(', ', $aFormats);
		$sUpdates = implode(', ', $aUpdates);

		// ponytail: VALUES() inside ON DUPLICATE KEY UPDATE is deprecated as of MySQL 8.0.20 and
		// logs one server-side warning per execution. The replacement row alias ("... AS new ...
		// SET col = new.col") is MySQL 8.0.19+ only and MariaDB does not implement it at all, so
		// VALUES() is the one form that works on every server this plugin supports. Switch when
		// the MariaDB floor allows the alias, not before.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; the interpolated strings hold placeholders only, and every identifier and value is a prepare() argument.
		return false !== $wpdb->query($wpdb->prepare("INSERT INTO %i ({$sColumns}) VALUES ({$sValues}) ON DUPLICATE KEY UPDATE {$sUpdates}", array_merge(array($this->hooks_table()), $aColumns, $aValues, $aUpdateArgs)));
	}

	/**
	 * Reads the state row for one scheduled event.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)).
	 * @return array|null Associative row, or null when the event has never been observed.
	 */
	public function get_hook_state($sHook, $sArgsHash)
	{
		global $wpdb;

		// The SQL is hoisted and the call kept on one line here and everywhere below, because a
		// phpcs ignore annotation covers only the line directly after it: split a $wpdb call
		// across lines and the annotation lands on the opening line while the violation is
		// reported further down, still uncovered. Do not reformat these into multi-line calls.
		//
		// By the digest, not the hook: (hook_digest, args_hash) is the unique key, and hook itself
		// has no index since DB_VERSION 6.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table, and this runs inside cron requests where a cache layer would only add staleness.
		$aRow = $wpdb->get_row($wpdb->prepare('SELECT * FROM %i WHERE hook_digest = %s AND args_hash = %s LIMIT 1', $this->hooks_table(), self::hook_digest($sHook), $sArgsHash), ARRAY_A);

		return is_array($aRow) ? $aRow : null;
	}

	/**
	 * Deletes the state row for one scheduled event.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sHook     Hook name.
	 * @param string $sArgsHash md5(serialize($args)).
	 * @return void
	 */
	public function delete_hook_state($sHook, $sArgsHash)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; a delete is not cacheable.
		$wpdb->query($wpdb->prepare('DELETE FROM %i WHERE hook_digest = %s AND args_hash = %s', $this->hooks_table(), self::hook_digest($sHook), $sArgsHash));
	}

	/**
	 * The subset of a cronmon_hooks row that belongs to the event rather than to its history.
	 *
	 * Pure so the rule is testable. Getting this wrong in either direction is a real bug: drop
	 * pinned_time and an edit silently unpins the event, carry runs_with_cb and a brand new
	 * event inherits an orphan verdict's evidence it never earned.
	 *
	 * @since 1.1.0
	 *
	 * @param array $aRow A cronmon_hooks row, or an empty array when there is none.
	 * @return array Only the fields worth carrying, and only when they differ from the defaults.
	 */
	public static function migrated_fields($aRow)
	{
		$aOut = array();

		if(!is_array($aRow))
		{
			return $aOut;
		}

		if(!empty($aRow['dedupe_guard']))
		{
			$aOut['dedupe_guard'] = (int) $aRow['dedupe_guard'];
		}

		if(!empty($aRow['pinned_time']))
		{
			$aOut['pinned_time'] = (string) $aRow['pinned_time'];
		}

		return $aOut;
	}

	/**
	 * Moves an event's settings to its new key after an edit changed its hook or arguments.
	 *
	 * The old row is copied, never moved, unless the caller proves nothing else still reads it.
	 * cronmon_hooks is keyed (hook, args_hash), but the cron option can hold that same pair at
	 * several timestamps - which is exactly the duplicate situation the per-event dedupe guard
	 * exists to manage. Deleting the old row while a sibling occurrence still carries that pair
	 * would take its pinned_time, dedupe_guard and run counters with it, silently: losing a
	 * user-set pin without saying so is the failure the pinning feature was written to prevent,
	 * displaced one row sideways.
	 *
	 * Whether a sibling remains is the caller's to answer, not this class's. Everything else here
	 * is $wpdb against this plugin's own two tables; reading _get_cron_array() to decide would put
	 * WordPress's cron option inside the one class that deliberately knows nothing about it, and
	 * would make this method untestable without a WordPress. CRONMON_Control::hash_in_use() does
	 * the scan, as a pure static, the same shape CRONMON_Schedules::in_use() already uses.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sOldHook      Hook the event had before the edit.
	 * @param string $sOldHash      Args hash the event had before the edit.
	 * @param string $sNewHook      Hook the event has now.
	 * @param string $sNewHash      Args hash the event has now.
	 * @param bool   $bOldStillUsed True when another scheduled event still carries the old
	 *                              (hook, args_hash) pair, in which case its row is left alone.
	 * @return bool False when the copy failed; the old row is then kept, not deleted.
	 */
	public function move_hook_meta($sOldHook, $sOldHash, $sNewHook, $sNewHash, $bOldStillUsed)
	{
		if($sOldHook === $sNewHook && $sOldHash === $sNewHash)
		{
			return true;
		}

		$aFields = self::migrated_fields($this->get_hook_state($sOldHook, $sOldHash));

		// A failed copy must not be followed by the delete: that is the pin and the guard gone.
		if(!empty($aFields) && !$this->upsert_hook($sNewHook, $sNewHash, $aFields))
		{
			return false;
		}

		if($bOldStillUsed)
		{
			return true;
		}

		$this->delete_hook_state($sOldHook, $sOldHash);

		return true;
	}

	/**
	 * Reads every state row, keyed "hook|args_hash", for the admin screens.
	 *
	 * Only the columns its callers read: the table has a row per distinct (hook, args) pair, and
	 * at 100,000 rows SELECT * cost 200 MB, most of it the callbacks JSON nobody here reads.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,array> hook, args_hash, components, callbacks_changed_at, runs_total,
	 *                             runs_with_cb, dedupe_guard and pinned_time, keyed by "hook|args_hash".
	 */
	public function get_all_hook_states()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Events screen needs current values, not cached ones.
		$aRows = $wpdb->get_results($wpdb->prepare('SELECT hook, args_hash, components, callbacks_changed_at, runs_total, runs_with_cb, dedupe_guard, pinned_time FROM %i', $this->hooks_table()), ARRAY_A);

		$aOut = array();

		foreach((array) $aRows as $aRow)
		{
			$aOut[$aRow['hook'].'|'.$aRow['args_hash']] = $aRow;
		}

		return $aOut;
	}

	/**
	 * Sets the opt-in duplicate guard flag for one scheduled event.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sHook      Hook name.
	 * @param string $sArgsHash  md5(serialize($args)).
	 * @param bool   $bEnabled   Whether the guard is on.
	 * @return bool False when the write failed.
	 */
	public function set_dedupe_guard($sHook, $sArgsHash, $bEnabled)
	{
		return $this->upsert_hook($sHook, $sArgsHash, array('dedupe_guard' => $bEnabled ? 1 : 0));
	}

	/**
	 * Pins one scheduled event to a wall-clock time, or clears the pin.
	 *
	 * Stored as the empty string rather than NULL when clearing: upsert_hook() binds strings
	 * with %s, and "not pinned" is a value this plugin wrote, not an absence of data.
	 *
	 * @since 1.0.0
	 *
	 * @param string      $sHook     Hook name.
	 * @param string      $sArgsHash md5(serialize($args)).
	 * @param string|null $sTime     "HH:MM", or null/'' to unpin.
	 * @return bool False when the write failed.
	 */
	public function set_pinned_time($sHook, $sArgsHash, $sTime)
	{
		return $this->upsert_hook($sHook, $sArgsHash, array('pinned_time' => null === $sTime ? '' : (string) $sTime));
	}

	/**
	 * Every pinned event, keyed "hook|args_hash" => "HH:MM".
	 *
	 * One indexed read per request for the scheduler, instead of a lookup per rescheduled event.
	 *
	 * @since 1.0.0
	 *
	 * @return array<string,string> "hook|args_hash" => "HH:MM" in the site timezone. Empty when
	 *                              nothing is pinned, which is the normal case.
	 */
	public function get_pinned_hooks()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; read once per cron request by the scheduler.
		$aRows = $wpdb->get_results($wpdb->prepare("SELECT hook, args_hash, pinned_time FROM %i WHERE pinned_time IS NOT NULL AND pinned_time != ''", $this->hooks_table()), ARRAY_A);

		$aOut = array();

		foreach((array) $aRows as $aRow)
		{
			$aOut[$aRow['hook'].'|'.$aRow['args_hash']] = (string) $aRow['pinned_time'];
		}

		return $aOut;
	}

	/**
	 * Cuts an error message down to what is safe and useful to keep.
	 *
	 * Messages routinely contain absolute filesystem paths, and can contain email addresses or
	 * order data when a callback interpolates them. The cap is a privacy measure as much as a
	 * storage one, and readme.txt states it under "What this plugin stores".
	 *
	 * @since 1.0.0
	 *
	 * @param mixed $mMessage Whatever the error carried. Non-scalars become '' rather than being
	 *                        cast, because print_r() of an object is exactly the leak this caps.
	 * @param int   $iMax     Byte ceiling; floored at 10 so the '...' suffix always fits. Defaults
	 *                        to ERROR_MESSAGE_MAX and is a parameter only so tests can shrink it.
	 * @return string The message, or its first $iMax bytes with the last three replaced by '...'.
	 */
	public static function truncate_message($mMessage, $iMax = self::ERROR_MESSAGE_MAX)
	{
		if(!is_scalar($mMessage))
		{
			return '';
		}

		$sMessage = self::utf8_clean((string) $mMessage);
		$iMax     = max(10, (int) $iMax);

		if(strlen($sMessage) <= $iMax)
		{
			return $sMessage;
		}

		return self::utf8_cut($sMessage, $iMax - 3).'...';
	}

	/**
	 * Drops every byte that is not part of a well-formed UTF-8 sequence.
	 *
	 * wpdb refuses a whole INSERT or UPDATE whose text holds invalid UTF-8, so one bad byte in an
	 * error message would otherwise cost the entire row. Pure PHP on purpose: mbstring is not
	 * guaranteed, and this has to stay callable without WordPress.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sValue Any bytes.
	 * @return string Valid UTF-8; unchanged when it already was.
	 */
	public static function utf8_clean($sValue)
	{
		$sValue = (string) $sValue;

		if(preg_match('//u', $sValue))
		{
			return $sValue;
		}

		// Byte mode, no /u: group 1 is one well-formed sequence, the bare dot one stray byte. One
		// sequence per match, not a repeated group: a repeat over a long run exhausts the PCRE
		// stack and returns null.
		$sClean = preg_replace('/([\x00-\x7F]|[\xC2-\xDF][\x80-\xBF]|\xE0[\xA0-\xBF][\x80-\xBF]|[\xE1-\xEC\xEE\xEF][\x80-\xBF]{2}|\xED[\x80-\x9F][\x80-\xBF]|\xF0[\x90-\xBF][\x80-\xBF]{2}|[\xF1-\xF3][\x80-\xBF]{3}|\xF4[\x80-\x8F][\x80-\xBF]{2})|./s', '$1', $sValue);

		// A PCRE failure returns null; ASCII-only is a lossy answer, but a valid one.
		return null === $sClean ? (string) preg_replace('/[\x80-\xFF]/', '', $sValue) : $sClean;
	}

	/**
	 * Cuts a string to at most $iBytes bytes without splitting a UTF-8 character.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sValue Any bytes; invalid sequences are dropped first.
	 * @param int    $iBytes Byte ceiling.
	 * @return string Valid UTF-8 of at most $iBytes bytes.
	 */
	public static function utf8_cut($sValue, $iBytes)
	{
		$sValue = self::utf8_clean($sValue);
		$iBytes = max(0, (int) $iBytes);

		if(strlen($sValue) <= $iBytes)
		{
			return $sValue;
		}

		// Back off while the first excluded byte is a continuation byte (10xxxxxx).
		while($iBytes > 0 && 0x80 === (ord($sValue[$iBytes]) & 0xC0))
		{
			$iBytes--;
		}

		return substr($sValue, 0, $iBytes);
	}

	/**
	 * The hook name as the hook column stores it: valid UTF-8, at most 191 bytes.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sHook Hook name.
	 * @return string The stored form. A valid hook of 191 bytes or fewer comes back unchanged.
	 */
	public static function stored_hook($sHook)
	{
		return self::utf8_cut((string) $sHook, 191);
	}

	/**
	 * The hook_digest of a hook name. Every read, write and delete derives it here, so a hook too
	 * long for the column is looked up by the same digest it was stored under.
	 *
	 * @since 2.0.0
	 *
	 * @param string $sHook Hook name, full or already stored.
	 * @return string md5 of stored_hook($sHook).
	 */
	public static function hook_digest($sHook)
	{
		return md5(self::stored_hook($sHook));
	}

	/**
	 * Encodes a run's cronmon_log notes as JSON that always fits the context column.
	 *
	 * Drops the oldest notes until the encoding fits and puts one note in their place saying how
	 * many went, so the stored value is always valid JSON in the shape the Runs screen reads.
	 *
	 * @since 2.0.0
	 *
	 * @param array $aNotes Notes, oldest first, each array('t' => float, 'm' => string).
	 * @param int   $iMax   Byte ceiling; defaults to CONTEXT_MAX and is a parameter for tests.
	 * @return string JSON, or '' when not even the dropped-notes marker fits.
	 */
	public static function encode_context($aNotes, $iMax = self::CONTEXT_MAX)
	{
		$aNotes = array_values((array) $aNotes);
		$iTotal = count($aNotes);

		for($iDrop = 0; $iDrop <= $iTotal; $iDrop++)
		{
			$aKeep = array_slice($aNotes, $iDrop);

			if($iDrop > 0)
			{
				array_unshift($aKeep, array(
					't' => is_array($aNotes[0]) ? (float) ($aNotes[0]['t'] ?? 0) : 0.0,
					'm' => sprintf('%d earlier notes dropped to fit the size cap.', $iDrop),
				));
			}

			$sJson = json_encode($aKeep, JSON_INVALID_UTF8_SUBSTITUTE);

			if(false !== $sJson && strlen($sJson) <= $iMax)
			{
				return $sJson;
			}
		}

		return '';
	}

	/**
	 * The statuses that count as a success for retention purposes.
	 *
	 * NO_CALLBACK is in here, which looks wrong until you remember where the orphan evidence
	 * actually lives: in the cronmon_hooks counters, not in these rows. A no-callback run is a
	 * successful, uneventful run of a hook nobody is listening to, and keeping thousands of
	 * them for a fortnight buys nothing.
	 *
	 * @since 1.0.0
	 *
	 * @return int[] The STATUS_* constants that the retention window treats as a success and so
	 *               prunes on the shorter schedule.
	 */
	public static function success_statuses()
	{
		return array(self::STATUS_OK, self::STATUS_WARNING, self::STATUS_NO_CALLBACK);
	}

	/**
	 * A Run History from/to date pair, typed in site time, as UTC started_at bounds.
	 *
	 * Untrusted: both dates are request text. What stops them: each must be exactly Y-m-d and a
	 * real calendar day (checkdate(), because createFromFormat() rolls 2026-02-31 into March
	 * rather than refusing it), and a pair whose From day is after its To day is refused. A
	 * refused pair is never repaired - swapping or clamping would filter by a range nobody asked
	 * for - so the caller ignores the whole range and says why.
	 *
	 * The upper bound is the start of the day AFTER "to", compared with <, so the whole "to" day
	 * is inside the range including its last fraction of a second, and a day the clocks change on
	 * is as long as it really was.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed  $mFrom     From date, 'Y-m-d' or '' for no lower bound.
	 * @param mixed  $mTo       To date, 'Y-m-d' or '' for no upper bound.
	 * @param string $sTimezone Site timezone string, as wp_timezone_string() returns it.
	 * @return array|null from float|null (inclusive), to float|null (exclusive); null when refused.
	 */
	public static function date_range_utc($mFrom, $mTo, $sTimezone)
	{
		$aOut = array('from' => null, 'to' => null);

		// No range asked for is not a refused one, whatever the timezone setting holds.
		if('' === $mFrom && '' === $mTo)
		{
			return $aOut;
		}

		try
		{
			$oZone = new DateTimeZone((string) $sTimezone);
		}
		catch(Exception $oError)
		{
			return null;
		}

		foreach(array('from' => $mFrom, 'to' => $mTo) as $sKey => $mDate)
		{
			if('' === $mDate)
			{
				continue;
			}

			if(!is_string($mDate) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $mDate, $aParts) || !checkdate((int) $aParts[2], (int) $aParts[3], (int) $aParts[1]))
			{
				return null;
			}

			// '!' zeroes the time, so this is the first instant of that day in the site's zone.
			$oDay = DateTimeImmutable::createFromFormat('!Y-m-d', $mDate, $oZone);

			if(false === $oDay)
			{
				return null;
			}

			$aOut[$sKey] = (float) ('to' === $sKey ? $oDay->modify('+1 day') : $oDay)->getTimestamp();
		}

		if(null !== $aOut['from'] && null !== $aOut['to'] && $aOut['from'] >= $aOut['to'])
		{
			return null;
		}

		return $aOut;
	}

	/**
	 * The WHERE body and its prepare() arguments for one Run History view.
	 *
	 * Untrusted: none of it directly - every criterion was validated by the caller - but the
	 * search pattern and the bounds still originate in the request. What stops them reaching SQL:
	 * the returned SQL is made of literal fragments and placeholders only, and every value goes
	 * into the argument list, one per placeholder, in order. The LIKE pattern arrives already
	 * passed through $wpdb->esc_like() and wrapped in %, since this method must not call WordPress.
	 *
	 * "Failed" is a fatal, an interrupted or a starved run, or a run still marked running after
	 * $aCriteria['killed'] - the row the table badges as killed. A status, when given, wins over
	 * failed: the two are alternative views, never stacked.
	 *
	 * @since 2.0.0
	 *
	 * @param array $aCriteria status int|null, failed bool, like string ('' for none), from
	 *                         float|null (inclusive), to float|null (exclusive), since float|null,
	 *                         killed float (a running row started before this is a killed one).
	 * @return array sql string (never empty: '1 = 1' keeps the statement one shape), args array.
	 */
	public static function runs_where($aCriteria)
	{
		$aWhere = array('1 = 1');
		$aArgs  = array();

		if(null !== ($aCriteria['status'] ?? null))
		{
			$aWhere[] = 'status = %d';
			$aArgs[]  = (int) $aCriteria['status'];
		}
		elseif(!empty($aCriteria['failed']))
		{
			// One %d per FAILED_STATUSES entry; the test suite holds the count to the placeholders.
			$aWhere[] = '(status IN (%d, %d, %d) OR (status = %d AND started_at < %f))';
			$aArgs    = array_merge($aArgs, self::FAILED_STATUSES, array(self::STATUS_RUNNING, (float) ($aCriteria['killed'] ?? 0)));
		}

		if('' !== (string) ($aCriteria['like'] ?? ''))
		{
			$aWhere[] = 'hook LIKE %s';
			$aArgs[]  = (string) $aCriteria['like'];
		}

		if(null !== ($aCriteria['from'] ?? null))
		{
			$aWhere[] = 'started_at >= %f';
			$aArgs[]  = (float) $aCriteria['from'];
		}

		if(null !== ($aCriteria['to'] ?? null))
		{
			$aWhere[] = 'started_at < %f';
			$aArgs[]  = (float) $aCriteria['to'];
		}

		if(null !== ($aCriteria['since'] ?? null))
		{
			$aWhere[] = 'started_at >= %f';
			$aArgs[]  = (float) $aCriteria['since'];
		}

		return array(
			'sql'  => implode(' AND ', $aWhere),
			'args' => $aArgs,
		);
	}

	/**
	 * Whether one stored run row is failed, by the same rule runs_where() applies in SQL.
	 *
	 * Untrusted: both values come from a database row, so either may be a string, null or garbage.
	 * Stopped by: the status must be an int or an all-digit string, and the start time numeric,
	 * before either is cast - (int) null is STATUS_RUNNING and (float) null is "long ago", which
	 * together would call a broken row killed.
	 *
	 * @since 2.0.0
	 *
	 * @param mixed $mStatus    The row's status column.
	 * @param mixed $mStartedAt The row's started_at column.
	 * @param float $fKilled    A RUNNING row started before this is a killed one.
	 * @return bool
	 */
	public static function is_failed_run($mStatus, $mStartedAt, $fKilled)
	{
		if(!is_int($mStatus) && !(is_string($mStatus) && ctype_digit($mStatus)))
		{
			return false;
		}

		if(in_array((int) $mStatus, self::FAILED_STATUSES, true))
		{
			return true;
		}

		return self::STATUS_RUNNING === (int) $mStatus && is_numeric($mStartedAt) && (float) $mStartedAt < (float) $fKilled;
	}

	/**
	 * Status slug, as printed by `wp cronmon runs --status=` and the REST `status` argument, to
	 * STATUS_* constant.
	 *
	 * Lives here, beside the constants it names, rather than in the CLI where it started: two
	 * adapters read it now, and a slug table that lived in one of them would be the one the other
	 * forgot to update. Lowercase and hyphenated because that is what a shell and a query string
	 * both take without quoting.
	 *
	 * @since 1.2.0
	 *
	 * @return array<string,int> Slug => STATUS_* constant, in constant order.
	 */
	public static function status_slugs()
	{
		return array(
			'running'     => self::STATUS_RUNNING,
			'ok'          => self::STATUS_OK,
			'warning'     => self::STATUS_WARNING,
			'fatal'       => self::STATUS_FATAL,
			'no-callback' => self::STATUS_NO_CALLBACK,
			'interrupted' => self::STATUS_INTERRUPTED,
			'starved'     => self::STATUS_STARVED,
			'paused'      => self::STATUS_PAUSED,
		);
	}

	/**
	 * Deletes expired run rows, enforces the hard row cap, then prunes stale hook state.
	 *
	 * Bounded on both axes. Each DELETE carries a LIMIT so it never locks the table for an
	 * unbounded time, and the whole method gives up after a wall-clock budget - a site that has
	 * accumulated a million rows prunes a slice per hour rather than timing out forever and
	 * never pruning anything at all.
	 *
	 * @since 1.0.0
	 *
	 * @param int $iSuccessHours Hours to keep successes.
	 * @param int $iFailureDays  Days to keep failures.
	 * @param int $iMaxRows      Hard cap on total rows; oldest go first.
	 * @param int $iBudget       Wall-clock seconds to spend at most.
	 * @return int Rows deleted.
	 */
	public function prune($iSuccessHours, $iFailureDays, $iMaxRows, $iBudget = 5)
	{
		global $wpdb;

		$sTable   = $this->runs_table();
		$iNow     = time();
		$fDeadline = microtime(true) + max(1, (int) $iBudget);
		$iDeleted = 0;

		$aSuccess = self::success_statuses();
		$sInList  = implode(', ', array_fill(0, count($aSuccess), '%d'));

		// Success rows on the short window, everything else on the long one.
		$aPasses = array(
			'success' => (float) ($iNow - (((int) $iSuccessHours) * HOUR_IN_SECONDS)),
			'failure' => (float) ($iNow - (((int) $iFailureDays) * DAY_IN_SECONDS)),
		);

		foreach($aPasses as $sPass => $fCutoff)
		{
			// Re-checked between passes, not only inside them. The second DELETE on a
			// multi-million-row table is itself seconds of work, and entering it with the budget
			// already spent is how the documented five seconds became thirty.
			if(microtime(true) >= $fDeadline)
			{
				break;
			}

			$aArgs = array_merge(array($sTable), $aSuccess, array($fCutoff));

			do
			{
				if('success' === $sPass)
				{
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table; $sInList holds %d placeholders only, filled from $aArgs.
					$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE status IN ({$sInList}) AND started_at < %f LIMIT 1000", $aArgs));
				}
				else
				{
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table; $sInList holds %d placeholders only, filled from $aArgs.
					$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE status NOT IN ({$sInList}) AND started_at < %f LIMIT 1000", $aArgs));
				}

				$iBatch    = (int) $wpdb->rows_affected;
				$iDeleted += $iBatch;
			}
			while(1000 === $iBatch && microtime(true) < $fDeadline);
		}

		$iDeleted += $this->enforce_row_cap($iMaxRows, $fDeadline);
		$iDeleted += $this->prune_hooks($iFailureDays, $fDeadline);

		return $iDeleted;
	}

	/**
	 * Deletes state rows for events that have not been seen in a long time.
	 *
	 * The cronmon_hooks table had no retention at all, and one row is created per distinct
	 * (hook, args_hash). Action Scheduler keys its rows by action id and WooCommerce-style single
	 * events carry per-entity arguments, so a busy store added a permanent row per action - and
	 * three hot readers scan this table.
	 *
	 * The floor of 30 days is deliberately far above the runs-table retention: the counters here
	 * are what the orphan verdict rests on, and a daily event needs weeks to accumulate the three
	 * observations that verdict requires. A row with a duplicate guard or a pinned time is user
	 * configuration rather than observation, and is never pruned however old it is.
	 *
	 * I-06: a row with last_started NULL was written by guard off, unpin or an edit's migration on
	 * an event that never ran: every recorder write sets last_started. With the guard off and no
	 * pin it holds nothing (no counters, no callbacks, no timestamp to age it by), so it goes at
	 * any age; reading it and finding no row are the same answer.
	 *
	 * Untrusted: nothing - the cutoff is cast arithmetic and the table name goes through %i.
	 *
	 * @since 1.5.1
	 *
	 * @param int   $iFailureDays Days to keep failures, from the settings.
	 * @param float $fDeadline    microtime(true) to stop at.
	 * @return int Rows deleted.
	 */
	protected function prune_hooks($iFailureDays, $fDeadline)
	{
		global $wpdb;

		if(microtime(true) >= $fDeadline)
		{
			return 0;
		}

		$fCutoff  = (float) (time() - (max(30, (int) $iFailureDays) * DAY_IN_SECONDS));
		$iDeleted = 0;

		$sTable   = $this->hooks_table();

		do
		{
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; a delete is not cacheable.
			$wpdb->query($wpdb->prepare("DELETE FROM %i WHERE (last_started IS NULL OR last_started < %f) AND dedupe_guard = 0 AND (pinned_time IS NULL OR pinned_time = '') LIMIT 1000", $sTable, $fCutoff));

			$iBatch    = (int) $wpdb->rows_affected;
			$iDeleted += $iBatch;
		}
		while(1000 === $iBatch && microtime(true) < $fDeadline);

		return $iDeleted;
	}

	/**
	 * Trims the oldest rows until the table is inside the cap.
	 *
	 * @since 1.5.1
	 *
	 * @param int   $iMaxRows  Hard cap on total rows.
	 * @param float $fDeadline microtime(true) to stop at.
	 * @return int Rows deleted.
	 */
	protected function enforce_row_cap($iMaxRows, $fDeadline)
	{
		global $wpdb;

		// Before the COUNT(*), not after: on a multi-million-row InnoDB table that count is
		// itself seconds of work, so running it with the budget already spent overshoots the
		// deadline by more than the deletes it was going to guard.
		if(microtime(true) >= $fDeadline)
		{
			return 0;
		}

		$iMaxRows = max(1000, (int) $iMaxRows);
		$sTable   = $this->runs_table();
		$iDeleted = 0;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the cap is enforced against the current count.
		$iTotal = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $sTable));

		while($iTotal > $iMaxRows && microtime(true) < $fDeadline)
		{
			$iBatch = min(1000, $iTotal - $iMaxRows);

			// Oldest first, on the started_at index rather than on id: id order and time order
			// diverge once rows are written by two concurrent cron processes.
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; a delete is not cacheable.
			$wpdb->query($wpdb->prepare('DELETE FROM %i ORDER BY started_at ASC LIMIT %d', $sTable, $iBatch));

			$iAffected = (int) $wpdb->rows_affected;

			if($iAffected < 1)
			{
				break;
			}

			$iDeleted += $iAffected;
			$iTotal   -= $iAffected;
		}

		return $iDeleted;
	}

	/**
	 * Total rows in the runs table, for the Health screen's storage figure.
	 *
	 * @since 1.0.0
	 *
	 * @return int Row count across every status and every age.
	 */
	public function count_runs()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
		return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i', $this->runs_table()));
	}

	/**
	 * The newest recorded run, for the Health screen's "has cron stopped?" check.
	 *
	 * @since 1.1.0
	 *
	 * @return int Unix timestamp of the newest started_at, or 0 when nothing has ever run.
	 */
	public function last_run_at()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
		return (int) $wpdb->get_var($wpdb->prepare('SELECT MAX(started_at) FROM %i', $this->runs_table()));
	}

	/**
	 * Rows newer than a cutoff, whatever their status. The Settings screen's rate estimate.
	 *
	 * @since 1.0.0
	 *
	 * @param float $fSince Unix microtime lower bound.
	 * @return int Matching row count, 0 when the table is empty or missing.
	 */
	public function count_since($fSince)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; an estimate of the current write rate cannot be served from a cache.
		return (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE started_at >= %f', $this->runs_table(), (float) $fSince));
	}

	/**
	 * A filtered, capped page of run rows, newest first - `wp cronmon runs`' one query.
	 *
	 * Deliberately narrower than CRONMON_Runs_Table::fetch_rows(): no date range, no free-text
	 * search, no sort column - a CLI flag set the brief asks for is --hook, --status, --since and
	 * --limit, and the admin screen's own richer filtering is one file away should a later task
	 * need to share it. Every value reaches SQL only as a bound placeholder.
	 *
	 * @since 1.1.0
	 *
	 * @param string $sHook   Exact hook name, '' for no filter.
	 * @param int    $iStatus One of the STATUS_* constants, -1 for no filter.
	 * @param float  $fSince  Unix microtime lower bound on started_at, 0.0 for no filter.
	 * @param int    $iLimit  Max rows to return.
	 * @return array[] Associative rows, newest started_at first.
	 */
	public function find_runs($sHook, $iStatus, $fSince, $iLimit)
	{
		global $wpdb;

		$aWhere  = array('1=1');
		$aParams = array($this->runs_table());

		if('' !== $sHook)
		{
			$aWhere[]  = 'hook = %s';
			$aParams[] = (string) $sHook;
		}

		if(-1 !== $iStatus)
		{
			$aWhere[]  = 'status = %d';
			$aParams[] = (int) $iStatus;
		}

		if(0.0 !== $fSince)
		{
			$aWhere[]  = 'started_at >= %f';
			$aParams[] = (float) $fSince;
		}

		$aParams[] = (int) $iLimit;

		// $aWhere holds only the literal fragments above, each paired with its value in $aParams.
		$sWhere = implode(' AND ', $aWhere);

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- custom table; $sWhere is placeholder fragments only, and the table and every value are prepare() arguments.
		$aRows = $wpdb->get_results($wpdb->prepare("SELECT * FROM %i WHERE {$sWhere} ORDER BY started_at DESC LIMIT %d", $aParams), ARRAY_A);

		return is_array($aRows) ? $aRows : array();
	}

	/**
	 * The 95th percentile run duration since a cutoff, for the Health screen's lock-timeout
	 * recommendation.
	 *
	 * Two queries rather than pulling every duration into PHP and sorting it: this plugin's own
	 * retention settings permit a row cap in the hundreds of thousands, and a diagnostics screen
	 * that exhausts memory on the busiest sites is the exact inversion of what it is for. Only
	 * closed runs count - a run that opened and never closed has no duration to rank.
	 *
	 * @since 1.1.0
	 *
	 * @param float $fSince Unix microtime lower bound.
	 * @return float The p95 duration in seconds, or 0.0 when there are no closed runs since $fSince.
	 */
	public function duration_p95($fSince)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
		$iCount = (int) $wpdb->get_var($wpdb->prepare('SELECT COUNT(*) FROM %i WHERE started_at >= %f AND duration IS NOT NULL', $this->runs_table(), (float) $fSince));

		if($iCount < 1)
		{
			return 0.0;
		}

		// Nearest-rank: the p95 is the ceil(0.95 * n)th smallest value, so the zero-based offset is
		// one less. floor(0.95 * n) was one past that whenever n is a multiple of 20 and returned
		// the maximum at n = 20. The max() keeps the offset at 0 or above; $iCount >= 1 here.
		$iOffset = max(0, (int) ceil(0.95 * $iCount) - 1);

		// The same row counted from the top: the duration_started index then walks the top 5%
		// rather than the bottom 95%. At 5,000,000 rows that took this read from 1.9s to 25ms.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
		$fValue = $wpdb->get_var($wpdb->prepare('SELECT duration FROM %i WHERE started_at >= %f AND duration IS NOT NULL ORDER BY duration DESC LIMIT 1 OFFSET %d', $this->runs_table(), (float) $fSince, $iCount - 1 - $iOffset));

		return null === $fValue ? 0.0 : (float) $fValue;
	}

	/**
	 * The hook and start time of every alertable failure since a cutoff, oldest first.
	 *
	 * Only the two columns the throttle simulation on the Settings screen needs, and only the
	 * statuses CRONMON_Alerts would actually have sent: showing somebody what their throttle
	 * setting would have done has to be answered with the rows that would have triggered it.
	 *
	 * @since 1.0.0
	 *
	 * @param float $fSince Unix microtime lower bound.
	 * @param int   $iLimit Hard cap on rows read. A site fataling every minute would otherwise
	 *                      hand a settings screen ten thousand rows to simulate over.
	 * @return array[] hook string, started_at float.
	 */
	public function get_failures_since($fSince, $iLimit = 500)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the simulation runs over current rows.
		$aRows = $wpdb->get_results($wpdb->prepare('SELECT hook, started_at FROM %i WHERE started_at >= %f AND status IN (%d, %d) ORDER BY started_at ASC LIMIT %d', $this->runs_table(), (float) $fSince, self::STATUS_FATAL, self::STATUS_RUNNING, (int) $iLimit), ARRAY_A);

		return is_array($aRows) ? $aRows : array();
	}

	/**
	 * The OK and WARNING runs of the recent and the older trend window, each newest first, for the
	 * Health screen's trend findings.
	 *
	 * One query per window, each capped at $iLimit: a single newest-first read over both windows let
	 * a busy site's last day fill the cap, so the older window came back empty and the duration
	 * regression could never fire. Only the runs whose callbacks ran are read - the only ones
	 * CRONMON_Inspector::duration_regressions() counts - so paused, starved and orphaned rows never
	 * spend the cap. CRONMON_Inspector::schedule_drift() reads the recent window too, so it counts
	 * OK and WARNING runs only (from trend_runs()): a hook whose every run fails is never late there.
	 *
	 * @since 2.0.0
	 *
	 * @param float $fNow           Unix time the recent window ends at (exclusive).
	 * @param int   $iRecentSeconds Length of the recent window.
	 * @param int   $iOlderSeconds  Length of the older window, which ends where the recent one starts.
	 * @param int   $iLimit         Hard cap on rows read per window.
	 * @return array recent, older: rows of hook string, status, started_at, duration (null for a run
	 *               that never closed), scheduled_at (0 when unknown).
	 */
	public function trend_runs($fNow, $iRecentSeconds, $iOlderSeconds, $iLimit)
	{
		global $wpdb;

		$fRecentFrom = (float) $fNow - (int) $iRecentSeconds;
		$aWindows    = array(
			'recent' => array($fRecentFrom, (float) $fNow),
			'older'  => array($fRecentFrom - (int) $iOlderSeconds, $fRecentFrom),
		);

		foreach($aWindows as $sWindow => $aBounds)
		{
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
			$aRows = $wpdb->get_results($wpdb->prepare('SELECT hook, status, started_at, duration, scheduled_at FROM %i WHERE started_at >= %f AND started_at < %f AND status IN (%d, %d) ORDER BY started_at DESC LIMIT %d', $this->runs_table(), $aBounds[0], $aBounds[1], self::STATUS_OK, self::STATUS_WARNING, (int) $iLimit), ARRAY_A);

			$aWindows[$sWindow] = is_array($aRows) ? $aRows : array();
		}

		return $aWindows;
	}

	/**
	 * Per-hook totals since a cutoff, for the Health screen's "who is using the cron budget" card.
	 *
	 * One row per hook+args_hash rather than per hook name alone, matching every other identity in
	 * this table: two schedules on the same hook with different arguments are two different jobs.
	 *
	 * "fatals" counts STATUS_FATAL only, not STATUS_INTERRUPTED.
	 *
	 * @since 1.1.0
	 *
	 * @param int $iSince Unix timestamp lower bound.
	 * @return array[] hook, args_hash, runs (int), duration (float, sum of non-null durations),
	 *                 fatals (int).
	 */
	public function hook_totals($iSince)
	{
		global $wpdb;

		// %f, matching count_since() on the same double column.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
		$aRows = $wpdb->get_results($wpdb->prepare('SELECT hook, args_hash, COUNT(*) AS runs, SUM(COALESCE(duration, 0)) AS duration, SUM(CASE WHEN status = %d THEN 1 ELSE 0 END) AS fatals FROM %i WHERE started_at >= %f GROUP BY hook, args_hash', self::STATUS_FATAL, $this->runs_table(), (float) $iSince), ARRAY_A);

		$aOut = array();

		foreach((array) $aRows as $aRow)
		{
			$aOut[] = array(
				'hook'      => (string) $aRow['hook'],
				'args_hash' => (string) $aRow['args_hash'],
				'runs'      => (int) $aRow['runs'],
				'duration'  => (float) $aRow['duration'],
				'fatals'    => (int) $aRow['fatals'],
			);
		}

		return $aOut;
	}

	/**
	 * The last few runs of each named hook, oldest first, for the Run History sparklines.
	 *
	 * One statement rather than one per hook: a page of fifty rows can name fifty distinct hooks,
	 * and fifty round trips to draw fifty sparklines is not a trade a diagnostic screen should
	 * make. Each branch is an index range scan of $iPerHook rows on the hook_started key.
	 *
	 * A UNION ALL of one subquery per hook, capped at 50 branches because a page of the Run
	 * History holds 50 rows and so can name at most 50 distinct hooks. A window function would
	 * express this in one branch, but it would raise the plugin's MySQL floor to 8.0.
	 *
	 * @since 1.0.0
	 *
	 * @param string[] $aHooks    Hook names. Duplicates and empties are dropped.
	 * @param int      $iPerHook  Runs to read per hook.
	 * @return array<string,array> Hook name => list of array(status int, duration float|null),
	 *                             oldest first. Hooks with no rows are absent, not empty.
	 */
	public function recent_runs_by_hook($aHooks, $iPerHook = 10)
	{
		global $wpdb;

		$aHooks = array_slice(array_values(array_unique(array_filter((array) $aHooks, 'strlen'))), 0, 50);

		if(!$aHooks)
		{
			return array();
		}

		$sTable   = $this->runs_table();
		$iPerHook = max(1, min(50, (int) $iPerHook));
		$aParams  = array();

		foreach($aHooks as $sHook)
		{
			array_push($aParams, $sTable, (string) $sHook, $iPerHook);
		}

		// One branch is written out below; every further hook repeats it with placeholders only.
		$sMore = implode('', array_fill(0, count($aHooks) - 1, ' UNION ALL (SELECT hook, status, duration, started_at FROM %i WHERE hook = %s ORDER BY started_at DESC LIMIT %d)'));

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- custom table; $sMore is placeholder-only branches, and the table, hooks and limits are prepare() arguments, three per branch; a list screen shows current rows.
		$aRows = $wpdb->get_results($wpdb->prepare("(SELECT hook, status, duration, started_at FROM %i WHERE hook = %s ORDER BY started_at DESC LIMIT %d){$sMore}", $aParams), ARRAY_A);

		if(!is_array($aRows))
		{
			return array();
		}

		$aOut = array();

		foreach($aRows as $aRow)
		{
			$sHook = (string) ($aRow['hook'] ?? '');

			if(!isset($aOut[$sHook]))
			{
				$aOut[$sHook] = array();
			}

			// Read newest first so the LIMIT takes the newest rows; reversed below so the
			// sparkline reads left to right the way time does.
			$aOut[$sHook][] = array(
				'status'   => (int) ($aRow['status'] ?? 0),
				'duration' => null === ($aRow['duration'] ?? null) ? null : (float) $aRow['duration'],
			);
		}

		foreach($aOut as $sHook => $aRuns)
		{
			$aOut[$sHook] = array_reverse($aRuns);
		}

		return $aOut;
	}

	/**
	 * Reads every run row written under one request id, oldest first.
	 *
	 * This is the input to the starvation report: one request's worth of runs is what shows
	 * which event overran the lock and which events behind it never got their turn.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sRequestId The cron lock key the runs were recorded under.
	 * @return array[] Associative rows.
	 */
	public function get_runs_by_request($sRequestId)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the starvation report reads current rows.
		$aRows = $wpdb->get_results($wpdb->prepare('SELECT * FROM %i WHERE request_id = %s ORDER BY started_at ASC, id ASC', $this->runs_table(), $sRequestId), ARRAY_A);

		return is_array($aRows) ? $aRows : array();
	}

	/**
	 * Just the event keys written under one request id.
	 *
	 * The reconciliation at shutdown only needs to know which events already have a row, and
	 * SELECT * pulled every text column of every run of a storm request into PHP memory to
	 * answer that.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sRequestId The cron lock key the runs were recorded under.
	 * @return array<string,bool> "hook|args_hash" => true.
	 */
	public function get_run_keys_by_request($sRequestId)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; reconciliation reads the rows this request just wrote.
		$aRows = $wpdb->get_results($wpdb->prepare('SELECT hook, args_hash FROM %i WHERE request_id = %s', $this->runs_table(), $sRequestId), ARRAY_A);

		$aOut = array();

		foreach((array) $aRows as $aRow)
		{
			$aOut[$aRow['hook'].'|'.$aRow['args_hash']] = true;
		}

		return $aOut;
	}

	/**
	 * Writes many already-final STARVED rows in one statement.
	 *
	 * The insert_run() call is an INSERT plus an UPDATE per row, and the request doing the reconciling has
	 * usually just lost the cron lock. Tens of thousands of statement pairs there is the monitor
	 * causing the outage it exists to report, so the starvation path batches instead.
	 *
	 * @since 1.0.0
	 *
	 * @param array $aRows Each: request_id, hook, args_hash, scheduled_at, started_at. The status
	 *                     is not taken from the caller - every row this writes is STARVED.
	 * @return int Rows written.
	 */
	public function insert_starved_batch($aRows)
	{
		global $wpdb;

		$iRows   = 0;
		$aValues = array($this->runs_table());

		foreach((array) $aRows as $aRow)
		{
			if(!is_array($aRow))
			{
				continue;
			}

			$iRows++;

			$aValues[] = substr((string) ($aRow['request_id'] ?? ''), 0, 40);
			$aValues[] = self::stored_hook($aRow['hook'] ?? '');
			$aValues[] = substr((string) ($aRow['args_hash'] ?? ''), 0, 32);
			$aValues[] = (int) ($aRow['scheduled_at'] ?? 0);
			$aValues[] = (float) ($aRow['started_at'] ?? microtime(true));
			$aValues[] = self::STATUS_STARVED;
		}

		if(!$iRows)
		{
			return 0;
		}

		// One literal row of placeholders per row above; every value is a prepare() argument.
		$sRows = implode(', ', array_fill(0, $iRows, '(%s, %s, %s, %d, %f, %d)'));

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- custom table; $sRows is placeholders only, and the table and every value are prepare() arguments.
		$wpdb->query($wpdb->prepare("INSERT INTO %i (request_id, hook, args_hash, scheduled_at, started_at, status) VALUES {$sRows}", $aValues));

		return (int) $wpdb->rows_affected;
	}

	/**
	 * The most recent request id that produced at least one run row.
	 *
	 * @since 1.0.0
	 *
	 * @return string Empty string when nothing has been recorded yet.
	 */
	public function get_latest_request_id()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
		return (string) $wpdb->get_var($wpdb->prepare('SELECT request_id FROM %i ORDER BY started_at DESC LIMIT 1', $this->runs_table()));
	}

	/**
	 * The most recent request id that left at least one event starved.
	 *
	 * The Health screen asks for this rather than for the latest request, and the difference is
	 * the difference between a useful screen and a decorative one: cron requests are healthy the
	 * overwhelming majority of the time, so a report pinned to "the latest request" would show
	 * an empty starvation section on a site that starves events every hour.
	 *
	 * @since 1.0.0
	 *
	 * @return string Empty string when nothing has ever been starved.
	 */
	public function get_latest_starved_request_id()
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state. Uses the status_started index.
		return (string) $wpdb->get_var($wpdb->prepare('SELECT request_id FROM %i WHERE status = %d ORDER BY started_at DESC LIMIT 1', $this->runs_table(), self::STATUS_STARVED));
	}

	/**
	 * When every event next ran after a point in time, under some other request.
	 *
	 * Answers "was this starved event picked up by the process that took over the lock, or has it
	 * not run since?" - the difference between a deferred event and a stuck one - for every
	 * starved event of a request in ONE statement. Asking it per starved row made the Cron Health
	 * screen fire one query per starved event, which is thousands on exactly the site that needs
	 * the screen.
	 *
	 * request_id is the one on the row that holds MIN(started_at) - the process that took this
	 * event on first - found by joining back to the grouped minimum, because MySQL does not promise
	 * which row a bare column comes from in a grouped query and ONLY_FULL_GROUP_BY refuses it.
	 * MIN(request_id) on its own picked a different row whenever an id does not sort by time, as a
	 * WP-CLI id beside lock keys does. MIN() survives only as the tie-break for two rows with the
	 * very same started_at.
	 *
	 * @since 1.0.0
	 *
	 * @param float  $fAfter         Unix microtime to look after.
	 * @param string $sExceptRequest Request id to exclude - the starving request itself.
	 * @return array<string,array> "hook|args_hash" => array('started_at' => float, 'request_id' => string).
	 */
	public function get_next_runs_after($fAfter, $sExceptRequest)
	{
		global $wpdb;

		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; the Health screen reports current state.
		$aRows = $wpdb->get_results($wpdb->prepare('SELECT r.hook, r.args_hash, r.started_at, MIN(r.request_id) AS request_id FROM %i r INNER JOIN (SELECT hook, args_hash, MIN(started_at) AS first_at FROM %i WHERE started_at > %f AND request_id != %s AND status != %d GROUP BY hook, args_hash) m ON r.hook = m.hook AND r.args_hash = m.args_hash AND r.started_at = m.first_at WHERE r.request_id != %s AND r.status != %d GROUP BY r.hook, r.args_hash, r.started_at', $this->runs_table(), $this->runs_table(), (float) $fAfter, $sExceptRequest, self::STATUS_STARVED, $sExceptRequest, self::STATUS_STARVED), ARRAY_A);

		$aOut = array();

		foreach((array) $aRows as $aRow)
		{
			$aOut[$aRow['hook'].'|'.$aRow['args_hash']] = array(
				'started_at' => (float) $aRow['started_at'],
				'request_id' => (string) $aRow['request_id'],
			);
		}

		return $aOut;
	}

	/**
	 * Whether both tables exist.
	 *
	 * Used by the admin screens so a failed dbDelta shows an explanation instead of a wall of
	 * "table does not exist" database errors.
	 *
	 * @since 1.0.0
	 *
	 * @return bool True only when both are present. Both, not either: every screen reads from the
	 *              two together, so a half-installed schema is as unusable as none.
	 */
	public function tables_exist()
	{
		global $wpdb;

		foreach(array($this->runs_table(), $this->hooks_table()) as $sTable)
		{
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- custom table; esc_like() plus prepare() on the only value.
			$mFound = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($sTable)));

			if($mFound !== $sTable)
			{
				return false;
			}
		}

		return true;
	}
}
