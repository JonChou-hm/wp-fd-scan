<?php
/**
 * Takes over the data left behind by the SEO Forge name.
 *
 * The plugin was renamed to Rank Forge in 1.1.0. Every persistence key carried
 * the old name — three tables, the options, and the per-post meta — so without
 * this the renamed plugin would find no `rankforge_db_version`, conclude it was
 * a fresh install, create empty tables beside the full ones, and silently
 * abandon every redirect, every stored analysis and the SEO meta on every post.
 * That is the whole reason this class exists, and why it has to run before
 * RANKFORGE_Schema_Manager::maybe_upgrade rather than alongside it.
 *
 * Everything here is idempotent and each step re-checks its own precondition,
 * so an interrupted run (a fatal, a timeout on a large postmeta table) resumes
 * correctly on the next request instead of half-applying.
 */

if (!defined('ABSPATH')) {
    exit;
}

class RANKFORGE_Rename_Migration {

    /** Set only once every step has completed. */
    const DONE_OPTION = 'rankforge_rename_migrated';

    /**
 * Set once the post meta an earlier rename doubled is repaired (BUG-RANK-RENAME-01). Its own flag: sites renamed by
 * a version before the fix already carry DONE_OPTION, and the repair has to reach them once.
 */
    const REPAIR_OPTION = 'rankforge_rename_meta_repaired';

    /**
 * Held while one request runs the repair, so two requests do not both walk the post meta. A row of the options
 * table, created with INSERT IGNORE as core's WP_Upgrader::create_lock does: add_option reads first and then
 * writes with ON DUPLICATE KEY UPDATE, so two requests can both get `true` from it. The value is the time it was
 * taken; a lock older than LOCK_TTL is a request that died and is taken over.
 */
    const LOCK_OPTION = 'rankforge_rename_meta_repair_lock';
    const LOCK_TTL    = 300;

    /** Post ids the repair covers in one step, and the most duplicate rows it reads in one query. */
    const REPAIR_WINDOW = 1000;
    const REPAIR_BATCH  = 1000;

    const LEGACY  = 'seoforge';
    const CURRENT = 'rankforge';

    /** Suffixes of the tables the plugin owns, without the wpdb prefix. */
    const TABLES = ['analysis', 'redirects', 'breadcrumbs'];

    public static function maybe_run() {
        if (!get_option(self::DONE_OPTION)) {
            // A fresh install has nothing to take over; marking it done keeps
            // the detection queries off every subsequent request.
            if (self::has_legacy_data()) {
                self::rename_tables();
                self::rename_options();
                self::rename_post_meta();
                self::drop_legacy_transients();
                self::clear_legacy_cron();
            }

            update_option(self::DONE_OPTION, '1', true);
        }

        // Once per site, after the rename. The repair works in steps of post ids with a time budget per request; what a
        // request leaves undone the next one continues, and the flag is set only when the whole table was walked.
        if ((string) get_option(self::REPAIR_OPTION) !== '1') {
            self::repair_duplicate_post_meta();
        }
    }

    /**
 * A site is "legacy" if either an old table or an old option survives.
 * Both are checked because a site may have had its tables dropped by a
 * partial uninstall while its options remain, and vice versa.
 */
    private static function has_legacy_data() {
        global $wpdb;

        foreach (self::TABLES as $suffix) {
            $table = $wpdb->prefix . self::LEGACY . '_' . $suffix;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table) {
                return true;
            }
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $option = $wpdb->get_var($wpdb->prepare(
            "SELECT option_name FROM {$wpdb->options} WHERE option_name LIKE %s LIMIT 1",
            $wpdb->esc_like(self::LEGACY . '_') . '%'
        ));

        return (bool) $option;
    }

    private static function rename_tables() {
        global $wpdb;

        foreach (self::TABLES as $suffix) {
            $from = $wpdb->prefix . self::LEGACY . '_' . $suffix;
            $to   = $wpdb->prefix . self::CURRENT . '_' . $suffix;

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $has_from = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $from)) === $from;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $has_to   = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $to)) === $to;

            // Only rename into an empty slot. If both exist the new table was
            // created by a run that got as far as Schema_Manager, and moving
            // the old one over it would destroy whichever holds the real rows.
            if ($has_from && !$has_to) {
                // Identifiers cannot be parameterised; both names are built
                // from the wpdb prefix and a constant, never from input.
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                $wpdb->query("RENAME TABLE `{$from}` TO `{$to}`");
            }
        }
    }

    /**
 * Options are moved with a single UPDATE rather than a read-modify-write
 * loop: there are over a hundred of them, and autoloaded values would
 * otherwise be pulled into memory for no reason.
 *
 * IGNORE skips a row whose target name already exists, which happens when
 * the renamed plugin ran once and wrote a default before this migration
 * got its turn. The freshly written default loses to nothing — the legacy
 * row simply stays behind and is dropped below.
 */
    private static function rename_options() {
        global $wpdb;

        $like = $wpdb->esc_like(self::LEGACY . '_') . '%';
        $cut  = strlen(self::LEGACY);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            "UPDATE IGNORE {$wpdb->options}
                SET option_name = CONCAT(%s, SUBSTRING(option_name, %d))
              WHERE option_name LIKE %s",
            self::CURRENT,
            $cut + 1,
            $like
        ));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $like
        ));

        wp_cache_flush();
    }

    /**
 * Post meta keys are prefixed with an underscore to keep them hidden.
 *
 * postmeta has no unique key on (post_id, meta_key), so a rename alone
 * would put a leftover `_seoforge_x` beside a post's live `_rankforge_x`
 * as a second row, and a single-value read takes the row with the lower
 * meta_id, which may be the stale one (BUG-RANK-RENAME-01). Where the post
 * already holds the field under the new name, that row was written by Rank
 * Forge and is the live one; the leftover is dropped, as rename_options
 * drops an option whose new name exists.
 */
    private static function rename_post_meta() {
        global $wpdb;

        $like = $wpdb->esc_like('_' . self::LEGACY . '_') . '%';
        $cut  = strlen('_' . self::LEGACY);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $stale = $wpdb->get_col($wpdb->prepare(
            "SELECT legacy.meta_id
               FROM {$wpdb->postmeta} legacy
               JOIN {$wpdb->postmeta} live
                 ON live.post_id = legacy.post_id
                AND live.meta_key = CONCAT(%s, SUBSTRING(legacy.meta_key, %d))
              WHERE legacy.meta_key LIKE %s",
            '_' . self::CURRENT,
            $cut + 1,
            $like
        ));
        self::delete_post_meta_rows($stale);

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta}
                SET meta_key = CONCAT(%s, SUBSTRING(meta_key, %d))
              WHERE meta_key LIKE %s",
            '_' . self::CURRENT,
            $cut + 1,
            $like
        ));

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
            $like
        ));

        wp_cache_flush();
    }

    /**
 * Repairs a site the rename before the fix left with two rows of one field
 * of ours on a post (BUG-RANK-RENAME-01). Every `_rankforge_*` key is
 * single-valued (the plugin writes them with update_post_meta only), so a
 * second row is never data. The row kept is the one with the lowest
 * meta_id: the one get_post_meta($id, $key, true) has been returning since
 * (update_meta_cache loads the rows by meta_id), so what the page prints
 * and the editor shows does not change; a post saved since then holds the
 * same value in every row anyway (update_post_meta writes them all).
 *
 * The table is walked in windows of REPAIR_WINDOW post ids, never joined to itself whole: each query reads the
 * duplicates of one window (at most REPAIR_BATCH rows, again until none is left). A request works until its time
 * budget (filter `rankforge_rename_repair_seconds`, 2 s) is spent and stores the post id it reached in the flag
 * option (`p<id>`); the next request continues from there. The flag becomes '1' only when the last window was done
 * and no query reported an error.
 */
    private static function repair_duplicate_post_meta() {
        global $wpdb;

        $state  = (string) get_option(self::REPAIR_OPTION);
        $cursor = (strpos($state, 'p') === 0) ? (int) substr($state, 1) : 0;

        if (!self::take_lock()) {
            return;
        }

        try {
            $budget   = (float) apply_filters('rankforge_rename_repair_seconds', 2.0);
            $deadline = microtime(true) + max(0.0, $budget);

            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            $last = (int) $wpdb->get_var("SELECT MAX(post_id) FROM {$wpdb->postmeta}");
            if ($wpdb->last_error !== '') {
                return;
            }

            $like = $wpdb->esc_like('_' . self::CURRENT . '_') . '%';

            while ($cursor < $last) {
                $to = min($cursor + self::REPAIR_WINDOW, $last);

                do {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                    $twins = $wpdb->get_col($wpdb->prepare(
                        "SELECT DISTINCT twin.meta_id
                           FROM {$wpdb->postmeta} twin
                           JOIN {$wpdb->postmeta} kept
                             ON kept.post_id = twin.post_id
                            AND kept.meta_key = twin.meta_key
                            AND kept.meta_id < twin.meta_id
                          WHERE twin.post_id > %d AND twin.post_id <= %d
                            AND twin.meta_key LIKE %s
                          ORDER BY twin.meta_id
                          LIMIT %d",
                        $cursor,
                        $to,
                        $like,
                        self::REPAIR_BATCH
                    ));
                    if ($wpdb->last_error !== '') {
                        return;
                    }
                    if (!$twins) {
                        break;
                    }
                    if (!self::delete_post_meta_rows($twins)) {
                        return;
                    }
                } while (true);

                $cursor = $to;
                update_option(self::REPAIR_OPTION, 'p' . $cursor, true);

                if ($cursor < $last && microtime(true) >= $deadline) {
                    return;
                }
            }

            update_option(self::REPAIR_OPTION, '1', true);
        } finally {
            self::release_lock();
        }
    }

    /** @return bool Whether this request holds the lock now. */
    private static function take_lock() {
        global $wpdb;

        $now = (string) time();
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $taken = $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::LOCK_OPTION,
            $now
        ));
        if ($taken) {
            return true;
        }

        // Held by someone. A lock whose request died never reaches release_lock: once it is older than LOCK_TTL it is
        // taken over, by an UPDATE that only one of two requests wins (it matches the old time).
        $held = $wpdb->get_var($wpdb->prepare(
            "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s",
            self::LOCK_OPTION
        ));
        if ($held === null || ((int) $now - (int) $held) <= self::LOCK_TTL) {
            return false;
        }
        return (bool) $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->options} SET option_value = %s WHERE option_name = %s AND option_value = %s",
            $now,
            self::LOCK_OPTION,
            $held
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
    }

    private static function release_lock() {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->options} WHERE option_name = %s", self::LOCK_OPTION));
    }

    /**
 * @param array<int,int|string> $meta_ids
 * @return bool False when a query failed or removed nothing it was asked to remove.
 */
    private static function delete_post_meta_rows(array $meta_ids) {
        global $wpdb;

        $meta_ids = array_filter(array_map('intval', $meta_ids));
        if (!$meta_ids) {
            return true;
        }

        $ok = true;
        foreach (array_chunk($meta_ids, 500) as $chunk) {
            // Integers only (intval above), so the list needs no placeholders.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- the list is integers cast above
            $removed = $wpdb->query("DELETE FROM {$wpdb->postmeta} WHERE meta_id IN (" . implode(',', $chunk) . ')');
            if (!$removed || $wpdb->last_error !== '') {
                $ok = false;
                break;
            }
        }

        wp_cache_flush();
        return $ok;
    }

    /**
 * Transients are caches, so they are dropped rather than carried over —
 * they regenerate on demand, and their names are not worth migrating.
 */
    private static function drop_legacy_transients() {
        global $wpdb;

        foreach (['_transient_', '_transient_timeout_', '_site_transient_', '_site_transient_timeout_'] as $prefix) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
            $wpdb->query($wpdb->prepare(
                "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
                $wpdb->esc_like($prefix . self::LEGACY) . '%'
            ));
        }
    }

    /**
 * Events scheduled under the old hook names would sit in cron forever with
 * nothing listening, so they are unscheduled. The renamed plugin registers
 * its own schedules on the next load.
 */
    private static function clear_legacy_cron() {
        $crons = _get_cron_array();
        if (!is_array($crons)) {
            return;
        }

        foreach ($crons as $timestamp => $hooks) {
            foreach ($hooks as $hook => $events) {
                if (strpos($hook, self::LEGACY . '_') !== 0) {
                    continue;
                }
                foreach ($events as $event) {
                    wp_unschedule_event($timestamp, $hook, $event['args']);
                }
            }
        }
    }
}
