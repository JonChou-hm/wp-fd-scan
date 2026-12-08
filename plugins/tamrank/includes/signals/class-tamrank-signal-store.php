<?php
/**
 * Tam Rank™ — the signal store.
 *
 * One table, one row per open signal, deduplicated on a fingerprint. A signal
 * is the radar half of the dashboard: something moved, and there is no
 * checkbox for it. The queue half (tasks) keeps its own storage and its own
 * ranking; the two lists are never weighed against each other.
 *
 * Why a table and not a transient: a signal has a life. It is found, shown,
 * counted, dismissed for a while, expired when the detector stops finding it.
 * That history is what makes "recent al getoond" and the recency penalty
 * possible, and none of it survives a cache flush.
 *
 * Why the payload is JSON but impact/score/state/type are real columns: you
 * cannot filter or sort on JSON in a TEXT column. The same lesson the change
 * log learned the hard way with gsc_effect.
 *
 * The table carries its own DB_VERSION option, on purpose. The section is a
 * branch that may or may not make its release train, so its migration must not
 * ride on the plugin-wide tam_rank_db_version bump.
 *
 * @package TamRank
 * @since 1.3.10
 */

if (!defined('ABSPATH')) {
    exit;
}

class TamRank_Signal_Store
{
    /**
     * Schema version of {prefix}tam_rank_signals. Bump when the CREATE TABLE
     * below changes; the stored option decides whether dbDelta runs at all.
     */
    const DB_VERSION = '1.1.0';

    /** Option holding the installed schema version. */
    const DB_VERSION_OPTION = 'tam_rank_signals_db_version';

    /** Days a dismissed fingerprint stays suppressed (spec §3.3, D7). */
    const DISMISS_DAYS = 30;

    /** Retention: expired/resolved rows older than this are pruned. */
    const RETENTION_DAYS = 90;

    /** Consecutive scans without a find before a signal expires (spec §3.3). */
    const MISSES_BEFORE_EXPIRY = 2;

    /**
     * Fully qualified table name.
     *
     * @return string
     */
    public static function table()
    {
        global $wpdb;

        return $wpdb->prefix . 'tam_rank_signals';
    }

    /**
     * Create or migrate the table, but only when the stored schema version is
     * behind. A second activation on an up-to-date install returns without
     * touching the database.
     *
     * @param bool $force Run dbDelta regardless of the stored version.
     * @return bool True when dbDelta actually ran.
     */
    public static function maybe_install($force = false)
    {
        $installed = get_option(self::DB_VERSION_OPTION, '0');

        if (!$force && version_compare($installed, self::DB_VERSION, '>=')) {
            return false;
        }

        self::install();
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SHOW COLUMNS takes no placeholders; the only interpolation is self::table(), which is $wpdb->prefix . 'tam_rank_signals', and the column name is a literal. No user value reaches this query, and a schema probe has nothing to cache.
        $column = $wpdb->get_row("SHOW COLUMNS FROM " . self::table() . " LIKE 'subject_url'");
        if (!$column || strtolower($column->Type) !== 'text') return false;
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);

        return true;
    }

    /**
     * The schema itself (spec §3.1). Column order, types and the four indexes
     * are taken over literally.
     *
     * @return array dbDelta's report.
     */
    public static function install()
    {
        global $wpdb;

        $table           = self::table();
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            type varchar(40) NOT NULL,
            fingerprint char(32) NOT NULL,
            subject_type varchar(10) NOT NULL DEFAULT 'site',
            subject_id bigint(20) unsigned NOT NULL DEFAULT 0,
            subject_url text DEFAULT NULL,
            tier varchar(10) NOT NULL DEFAULT 'free',
            state varchar(10) NOT NULL DEFAULT 'new',
            impact int(11) NOT NULL DEFAULT 0,
            confidence decimal(3,2) NOT NULL DEFAULT 1.00,
            score decimal(10,2) NOT NULL DEFAULT 0.00,
            payload longtext,
            first_seen datetime DEFAULT NULL,
            last_seen datetime DEFAULT NULL,
            shown_at datetime DEFAULT NULL,
            shown_count smallint(5) unsigned NOT NULL DEFAULT 0,
            dismissed_at datetime DEFAULT NULL,
            expires_at datetime DEFAULT NULL,
            task_id varchar(64) DEFAULT NULL,
            misses smallint(5) unsigned NOT NULL DEFAULT 0,
            created_at datetime DEFAULT NULL,
            updated_at datetime DEFAULT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY fingerprint (fingerprint),
            KEY state_score (state,score),
            KEY type (type),
            KEY subject_id (subject_id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        return dbDelta($sql); // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- table schema creation via dbDelta().
    }

    /**
     * Does the table exist? Guards every read on a half-activated install.
     *
     * @return bool
     */
    public static function table_exists()
    {
        global $wpdb;

        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.NotPrepared -- existence check on a custom plugin table; the name is bound via prepare(); caching not applicable.
        return $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }

    /**
     * The fingerprint: md5(type + subject). One open signal per fingerprint.
     *
     * @param string $type    Signal type.
     * @param string $subject Subject key ('site', a post id, a url hash).
     * @return string 32 hex chars.
     */
    public static function fingerprint($type, $subject = 'site')
    {
        return md5((string) $type . '|' . (string) $subject);
    }

    /**
     * Upsert a detector find.
     *
     * A second scan on the same state must not create a second row: it
     * refreshes payload, impact, confidence, score and last_seen on the row the
     * fingerprint already points at, and resets the miss counter.
     *
     * Two states block a refresh from resurfacing a signal:
     *   - dismissed, until the suppression window has passed;
     *   - tasked, because the user moved it to the queue (D9).
     *
     * @param array $signal Normalised signal array.
     * @return int|false Row id, or false when the row is suppressed/invalid.
     */
    public static function upsert(array $signal)
    {
        global $wpdb;

        if (empty($signal['type']) || empty($signal['fingerprint'])) {
            return false;
        }
        // Never truncate a URL into a different page identity.
        if (isset($signal['subject_url']) && (!is_string($signal['subject_url']) || strlen($signal['subject_url']) > 4096)) return false;

        if (!self::table_exists()) {
            return false;
        }

        $now      = current_time('mysql');
        $table    = self::table();
        $existing = self::get_by_fingerprint($signal['fingerprint']);

        if ($existing) {
            // A dismissed fingerprint stays quiet until its window is over. The
            // detector still found it, so the row keeps living — only the
            // evidence is refreshed, and the state stays where it is.
            if ($existing['state'] === 'dismissed' && !self::dismissal_expired($existing)) {
                self::touch($existing['id'], $signal, $now, 'dismissed');
                return (int) $existing['id'];
            }

            if ($existing['state'] === 'tasked') {
                self::touch($existing['id'], $signal, $now, 'tasked');
                return (int) $existing['id'];
            }

            // Everything else comes back into view. A dismissal whose window
            // ran out returns as new, with fresh evidence (spec §3.3).
            $state = in_array($existing['state'], array('dismissed', 'expired', 'resolved'), true)
                ? 'new'
                : $existing['state'];

            self::touch($existing['id'], $signal, $now, $state);

            return (int) $existing['id'];
        }

        // Nullable columns are left out of the insert instead of being passed as
        // null: $wpdb runs every value through strtolower() for its charset
        // check, and PHP 8.1 deprecates that on null.
        $data = array(
            'type'         => substr((string) $signal['type'], 0, 40),
            'fingerprint'  => (string) $signal['fingerprint'],
            'subject_type' => isset($signal['subject_type']) ? substr((string) $signal['subject_type'], 0, 10) : 'site',
            'subject_id'   => isset($signal['subject_id']) ? (int) $signal['subject_id'] : 0,
            'tier'         => isset($signal['tier']) ? substr((string) $signal['tier'], 0, 10) : 'free',
            'state'        => 'new',
            'impact'       => isset($signal['impact']) ? (int) $signal['impact'] : 0,
            'confidence'   => isset($signal['confidence']) ? (float) $signal['confidence'] : 1.0,
            'score'        => isset($signal['score']) ? (float) $signal['score'] : 0.0,
            'payload'      => isset($signal['payload']) ? wp_json_encode($signal['payload']) : '',
            'first_seen'   => $now,
            'last_seen'    => $now,
            'shown_count'  => 0,
            'misses'       => 0,
            'created_at'   => $now,
            'updated_at'   => $now,
        );
        $format = array('%s','%s','%s','%d','%s','%s','%d','%f','%f','%s','%s','%s','%d','%d','%s','%s');

        if (!empty($signal['subject_url'])) {
            $data['subject_url'] = $signal['subject_url'];
            $format[]            = '%s';
        }
        if (!empty($signal['expires_at'])) {
            $data['expires_at'] = (string) $signal['expires_at'];
            $format[]           = '%s';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- insert on a custom plugin table; values bound via the $wpdb->insert() format array; caching not applicable.
        $ok = $wpdb->insert($table, $data, $format);

        $id = $ok ? (int) $wpdb->insert_id : false;
        if ($id) do_action('tamrank_signal_refreshed', $id);
        return $id;
    }

    /**
     * Refresh the evidence half of an existing row.
     *
     * @param int    $id     Row id.
     * @param array  $signal Detector output.
     * @param string $now    MySQL datetime.
     * @param string $state  State to store.
     * @return void
     */
    private static function touch($id, array $signal, $now, $state)
    {
        global $wpdb;

        $data = array(
            'payload'    => isset($signal['payload']) ? wp_json_encode($signal['payload']) : '',
            'impact'     => isset($signal['impact']) ? (int) $signal['impact'] : 0,
            'confidence' => isset($signal['confidence']) ? (float) $signal['confidence'] : 1.0,
            'score'      => isset($signal['score']) ? (float) $signal['score'] : 0.0,
            'last_seen'  => $now,
            'state'      => $state,
            'misses'     => 0,
            'updated_at' => $now,
        );
        $format = array('%s','%d','%f','%f','%s','%s','%d','%s');

        // A permalink can change while the detector fingerprint stays stable.
        foreach (array('subject_url' => '%s', 'subject_id' => '%d', 'subject_type' => '%s') as $field => $placeholder) {
            if (array_key_exists($field, $signal)) { $data[$field] = $signal[$field]; $format[] = $placeholder; }
        }

        if (!empty($signal['expires_at'])) {
            $data['expires_at'] = (string) $signal['expires_at'];
            $format[]           = '%s';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- update on a custom plugin table; values bound via the $wpdb->update() format array; caching not applicable.
        $updated = $wpdb->update(self::table(), $data, array('id' => (int) $id), $format, array('%d'));
        if ($updated !== false) do_action('tamrank_signal_refreshed', (int) $id);
    }

    /**
     * Has a dismissal outlived its suppression window?
     *
     * @param array $row Signal row.
     * @return bool
     */
    public static function dismissal_expired(array $row)
    {
        if (empty($row['dismissed_at'])) {
            return true;
        }

        $until = strtotime($row['dismissed_at']) + (self::DISMISS_DAYS * DAY_IN_SECONDS);

        return current_time('timestamp') >= $until;
    }

    /**
     * One row by fingerprint.
     *
     * @param string $fingerprint 32 hex chars.
     * @return array|null
     */
    public static function get_by_fingerprint($fingerprint)
    {
        global $wpdb;

        if (!self::table_exists()) {
            return null;
        }

        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built identifier is interpolated, the value binds via prepare(); caching not applicable.
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE fingerprint = %s", $fingerprint), ARRAY_A);

        return $row ? $row : null;
    }

    /**
     * One row by id.
     *
     * @param int $id Row id.
     * @return array|null
     */
    public static function get($id)
    {
        global $wpdb;

        if (!self::table_exists()) {
            return null;
        }

        $table = self::table();

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built identifier is interpolated, the value binds via prepare(); caching not applicable.
        $row = $wpdb->get_row($wpdb->prepare("SELECT * FROM {$table} WHERE id = %d", (int) $id), ARRAY_A);

        return $row ? $row : null;
    }

    /**
     * The renderable set: everything that may appear on the dashboard, score
     * first. Dismissed and tasked never come back out of here (spec §5.3).
     *
     * @param int        $limit Hard cap on rows returned.
     * @param array|null $types Only these signal types; null (the default) means every type.
     * @return array[] Signal rows.
     */
    public static function get_open($limit = 20, $types = null)
    {
        global $wpdb;

        if (!self::table_exists()) {
            return array();
        }

        $table = self::table();
        $limit = max(1, (int) $limit);

        // The type clause sits before LIMIT on purpose: filtering afterwards
        // would let rows of other types fill the window and push a wanted one out.
        list($type_sql, $type_args) = self::type_predicate($types);
        if (null === $type_sql) {
            return array();
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- read on a custom plugin table; only the prefix-built table identifier and runtime-built placeholder lists are interpolated; every user value binds via prepare(); caching not applicable.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$table}
                 WHERE state IN ('new','shown'){$type_sql}
                 ORDER BY score DESC, last_seen DESC, id DESC
                 LIMIT %d",
                array_merge($type_args, array($limit))
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return is_array($rows) ? $rows : array();
    }

    /**
     * Count everything currently open, for the section's own chip.
     *
     * @param array|null $types Only these signal types; null (the default) means every type.
     * @return int
     */
    public static function count_open($types = null)
    {
        global $wpdb;

        if (!self::table_exists()) {
            return 0;
        }

        $table = self::table();

        if (null === $types) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- count on a custom plugin table; only the prefix-built identifier is interpolated, no user values; caching not applicable.
            return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$table} WHERE state IN ('new','shown')");
        }

        list($type_sql, $type_args) = self::type_predicate($types);
        if (null === $type_sql) {
            return 0;
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- count on a custom plugin table; only the prefix-built identifier and a runtime-built placeholder list are interpolated; every type binds via prepare(); caching not applicable.
        return (int) $wpdb->get_var($wpdb->prepare("SELECT COUNT(*) FROM {$table} WHERE state IN ('new','shown'){$type_sql}", $type_args));
    }

    /**
     * The optional "only these types" clause for get_open() and count_open().
     *
     * @param array|null $types Signal types, or null for no restriction.
     * @return array{0:string|null,1:string[]} SQL fragment with placeholders and its
     *                                         values; a null fragment matches nothing.
     */
    private static function type_predicate($types)
    {
        if (null === $types) {
            return array('', array());
        }

        $types = array_values(array_unique(array_filter(array_map('strval', (array) $types), 'strlen')));
        if (empty($types)) {
            return array(null, array());
        }

        return array(' AND type IN (' . implode(',', array_fill(0, count($types), '%s')) . ')', $types);
    }

    /**
     * Mark rows as rendered: new → shown, shown_count + 1, shown_at now.
     *
     * Called from the dashboard render and nowhere else. An MCP read or an API
     * consumer must never bump this counter — the recency penalty is about what
     * the user was shown, not about what a machine asked for.
     *
     * @param int[] $ids Row ids that were actually painted.
     * @return void
     */
    public static function mark_shown(array $ids)
    {
        global $wpdb;

        $ids = array_values(array_filter(array_map('intval', $ids)));
        if (empty($ids) || !self::table_exists()) {
            return;
        }

        $table        = self::table();
        $now          = current_time('mysql');
        $placeholders = implode(',', array_fill(0, count($ids), '%d'));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- write on a custom plugin table; only the prefix-built table identifier and runtime-built placeholder lists are interpolated; every user value binds via prepare(); caching not applicable.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table}
                 SET state = 'shown', shown_count = shown_count + 1, shown_at = %s, updated_at = %s
                 WHERE id IN ({$placeholders}) AND state IN ('new','shown')",
                array_merge(array($now, $now), $ids)
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }

    /**
     * "Niet relevant": suppress this fingerprint for DISMISS_DAYS.
     *
     * @param int $id Row id.
     * @return bool
     */
    public static function dismiss($id)
    {
        global $wpdb;

        if (!self::table_exists()) {
            return false;
        }

        $now = current_time('mysql');

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- update on a custom plugin table; values bound via the $wpdb->update() format array; caching not applicable.
        $ok = $wpdb->update(
            self::table(),
            array('state' => 'dismissed', 'dismissed_at' => $now, 'updated_at' => $now),
            array('id' => (int) $id),
            array('%s', '%s', '%s'),
            array('%d')
        );

        return (bool) $ok;
    }

    /**
     * Expire one open row by fingerprint, in the scan that decided it, instead
     * of waiting for the miss counter to run out.
     *
     * close_scan() ages a signal out over MISSES_BEFORE_EXPIRY scans, and that
     * is the right clock for "the detector stopped finding it": one quiet scan
     * is not proof, it can be a failed API call or an empty window. A handover
     * is a different fact. Where two detectors describe the same subject and one
     * is agreed to win — perf_decay_lite takes a page off perf_decline because
     * it counts the bigger gap — the loser is not missing, it is superseded, and
     * the winner knows that inside the same run. Sending that through the miss
     * counter leaves both cards on the dashboard for a day, which reads as one
     * thing reported twice.
     *
     * Only an open row moves. A dismissal and a queued signal are the user's own
     * decisions and a detector does not get to overwrite either: the suppression
     * window keeps running on the row it was set on, so a fingerprint stays as
     * quiet as it was told to be, and a tasked signal stays in the queue.
     *
     * The caller owns the precedence rule, not this method — the store has no
     * opinion on which of two types wins, and never should.
     *
     * @since 1.3.11
     * @param string $fingerprint 32 hex chars, as returned by self::fingerprint().
     * @return bool True when a row actually moved to expired.
     */
    public static function expire_by_fingerprint($fingerprint)
    {
        global $wpdb;

        $fingerprint = (string) $fingerprint;

        if ($fingerprint === '' || !self::table_exists()) {
            return false;
        }

        $table = self::table();
        $now   = current_time('mysql');

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- write on a custom plugin table; only the prefix-built table identifier is interpolated; every user value binds via prepare(); caching not applicable.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET state = 'expired', updated_at = %s
                 WHERE fingerprint = %s AND state IN ('new','shown')",
                $now,
                $fingerprint
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return (int) $wpdb->rows_affected > 0;
    }

    /**
     * Close the scan: everything the detectors did NOT find this run gets a
     * miss, and a row that missed MISSES_BEFORE_EXPIRY times expires. A row
     * whose expires_at has passed expires immediately.
     *
     * Dismissed rows are left alone — their window is their own clock.
     *
     * @param string[] $seen_fingerprints Fingerprints the scan just refreshed.
     * @param string[] $active_types      Types that actually ran this scan.
     * @return int Rows expired.
     */
    public static function close_scan(array $seen_fingerprints, array $active_types)
    {
        global $wpdb;

        if (!self::table_exists() || empty($active_types)) {
            return 0;
        }

        $table = self::table();
        $now   = current_time('mysql');

        $type_ph  = implode(',', array_fill(0, count($active_types), '%s'));
        $args     = array_merge(array($now), array_values($active_types));
        $seen_sql = '';

        if (!empty($seen_fingerprints)) {
            $seen_ph  = implode(',', array_fill(0, count($seen_fingerprints), '%s'));
            $seen_sql = " AND fingerprint NOT IN ({$seen_ph})";
            $args     = array_merge($args, array_values($seen_fingerprints));
        }

        // 1) A miss for every open row of a type that ran but was not refreshed.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- write on a custom plugin table; only the prefix-built table identifier and runtime-built placeholder lists are interpolated; every user value binds via prepare(); caching not applicable.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET misses = misses + 1, updated_at = %s
                 WHERE state IN ('new','shown') AND type IN ({$type_ph}){$seen_sql}",
                $args
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        // 2) Expire what missed often enough, plus anything past its expires_at.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- write on a custom plugin table; only the prefix-built table identifier and runtime-built placeholder lists are interpolated; every user value binds via prepare(); caching not applicable.
        $wpdb->query(
            $wpdb->prepare(
                "UPDATE {$table} SET state = 'expired', updated_at = %s
                 WHERE state IN ('new','shown') AND (misses >= %d OR (expires_at IS NOT NULL AND expires_at < %s))",
                $now,
                self::MISSES_BEFORE_EXPIRY,
                $now
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter

        return (int) $wpdb->rows_affected;
    }

    /**
     * Retention pass, hung on the existing tamrank_daily_cleanup cron.
     *
     * @return void
     */
    public static function prune()
    {
        global $wpdb;

        if (!self::table_exists()) {
            return;
        }

        $table  = self::table();
        $days   = (int) apply_filters('tamrank_signals_retention_days', self::RETENTION_DAYS);

        if ($days <= 0) {
            return;
        }

        $cutoff = gmdate('Y-m-d H:i:s', current_time('timestamp') - ($days * DAY_IN_SECONDS));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- delete on a custom plugin table; only the prefix-built table identifier and runtime-built placeholder lists are interpolated; every user value binds via prepare(); caching not applicable. Cron-context write.
        $wpdb->query(
            $wpdb->prepare(
                "DELETE FROM {$table} WHERE state IN ('expired','resolved') AND updated_at < %s",
                $cutoff
            )
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
    }
}
