<?php
defined('ABSPATH') or die('No script kiddies please!');

/**
 * The CREATE TABLE text for this plugin's two tables, and nothing else.
 *
 * Split out from CRONMON_Store so the schema can be asserted against without a database, a
 * WordPress bootstrap or a $wpdb: every method here takes its prefix and charset clause as
 * arguments and returns a string. CRONMON_Store is the only caller in production; tests/
 * test-store.php is the only other one.
 *
 * Three shapes in here are load-bearing and will look like typos if changed:
 *
 * - "PRIMARY KEY  (id)" has TWO spaces. dbDelta() parses the primary key with a regex that
 *   expects them and silently drops the key otherwise.
 * - There is no datetime column anywhere. A "NOT NULL datetime" default breaks on servers
 *   running sql_mode=NO_ZERO_DATE, so every timestamp here is a numeric UTC unix time or
 *   microtime, formatted with wp_date() at render instead.
 *
 * @package Cron_Monitor
 * @since   1.0.0
 */
class CRONMON_Store_Schema
{
	/**
	 * The per-run history table: one row per cron event firing.
	 *
	 * Written twice per event - INSERT at open with status RUNNING, UPDATE by primary key at
	 * close - so that a fatal, an OOM or a max_execution_time kill still leaves evidence
	 * behind. A row left at RUNNING after the request ended is itself the signal.
	 *
	 * request_id is varchar(40), not char(32): it holds WordPress's own cron lock key, which
	 * is sprintf('%.22F', microtime(true)) - 33 characters. char(32) would truncate it, and
	 * the lock key is what makes the lock-handover delay a subtraction rather than a guess.
	 *
	 * memory_peak holds the bytes the callback ADDED above the usage at open, not the absolute
	 * peak. memory_reset_peak_usage() resets the peak to current usage, and current usage on a
	 * loaded WordPress is tens of megabytes before the callback runs a line - the absolute
	 * figure read "80 MB" for every event and told the reader nothing. The column keeps its
	 * name because a rename is a migration for no gain; the Runs screen labels it "Memory added".
	 *
	 * The duration, memory_peak, queries and hook keys let Run History sort by those columns
	 * without a filesort at the row cap; duration_started also answers duration_p95() from the
	 * index alone. Added in 2.0.0 without a DB_VERSION bump, so only new installs (or a
	 * reactivation, which runs dbDelta) get them; nothing may name them in an index hint.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sPrefix         The site's table prefix, ie $wpdb->prefix.
	 * @param string $sCharsetCollate The charset/collate clause, ie $wpdb->get_charset_collate().
	 * @return string One terminated CREATE TABLE statement.
	 */
	public static function runs_sql($sPrefix, $sCharsetCollate)
	{
		return "CREATE TABLE {$sPrefix}cronmon_runs (
	id bigint(20) unsigned NOT NULL auto_increment,
	request_id varchar(40) NOT NULL,
	hook varchar(191) NOT NULL,
	args_hash char(32) NOT NULL,
	scheduled_at bigint(20) NOT NULL,
	started_at double NOT NULL,
	duration float NULL,
	memory_peak bigint(20) unsigned NULL,
	queries int(10) unsigned NULL,
	callback_count smallint(5) unsigned NULL,
	status tinyint(3) unsigned NOT NULL,
	error_type smallint(5) unsigned NULL,
	error_count smallint(5) unsigned NULL,
	error_message text NULL,
	context text NULL,
	PRIMARY KEY  (id),
	KEY hook_started (hook(100), started_at),
	KEY started_at (started_at),
	KEY status_started (status, started_at),
	KEY request_id (request_id),
	KEY duration_started (duration, started_at),
	KEY memory_peak (memory_peak),
	KEY queries (queries),
	KEY hook (hook)
) {$sCharsetCollate};";
	}

	/**
	 * The per-(hook, args) state table: one row per distinct scheduled event, not per run.
	 *
	 * The counters live here rather than being derived from cronmon_runs because run rows are
	 * pruned - successes after days, and the hard row cap eats oldest-first. A daily event
	 * would lose its "observed 14 times, 0 callbacks" evidence before it ever accumulated,
	 * which is the exact evidence the orphan verdict rests on. runs_total and runs_with_cb are
	 * incremented at close and survive pruning. They are not lifetime counters, though: they
	 * restart from this run whenever callbacks_changed_at is stamped, so they count the runs
	 * observed under the current set of callbacks, and a plugin deactivated after years of
	 * running can still become an orphan. runs_failed is the one that keeps accumulating.
	 *
	 * last_started and interval_secs are here for the same reason: drift is detected by one
	 * comparison at the moment a late run opens, so it needs no retained history either.
	 * interval_secs is the fallback source for that comparison - the recorder prefers the
	 * interval it read out of the cron array, and falls back to this column on the WP-CLI path,
	 * where "wp cron event run" fires the hook without the registration map being rebuilt.
	 *
	 * A full-hook MD5 digest makes the unique key fit the old 767-byte InnoDB index limit
	 * without conflating hooks that share a long prefix.
	 *
	 * @since 1.0.0
	 *
	 * @param string $sPrefix         The site's table prefix, ie $wpdb->prefix.
	 * @param string $sCharsetCollate The charset/collate clause, ie $wpdb->get_charset_collate().
	 * @return string One terminated CREATE TABLE statement.
	 */
	public static function hooks_sql($sPrefix, $sCharsetCollate)
	{
		// The two 32-character digests use at most 256 bytes under utf8mb4. The full hook
		// stays readable, while its digest supplies exact identity in the unique key.
		return "CREATE TABLE {$sPrefix}cronmon_hooks (
	id bigint(20) unsigned NOT NULL auto_increment,
	hook varchar(191) NOT NULL,
	hook_digest char(32) NOT NULL,
	args_hash char(32) NOT NULL,
	callbacks text NULL,
	components text NULL,
	observed_at double NULL,
	interval_secs int(10) unsigned NULL,
	last_started double NULL,
	callbacks_changed_at double NULL,
	runs_total bigint(20) unsigned NOT NULL default 0,
	runs_with_cb bigint(20) unsigned NOT NULL default 0,
	runs_failed bigint(20) unsigned NOT NULL default 0,
	dedupe_guard tinyint(3) unsigned NOT NULL default 0,
	pinned_time varchar(5) NULL,
	PRIMARY KEY  (id),
	UNIQUE KEY hook_args_digest (hook_digest, args_hash),
	KEY pinned_time (pinned_time)
) {$sCharsetCollate};";
	}
}
