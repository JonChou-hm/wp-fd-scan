<?php
namespace OwnerTrail\Storage;
defined('OWNERTRAIL_TESTING') || defined('ABSPATH') || exit;

final class Schema
{
    const DB_VERSION = '1.3.1';
    const VERSION_OPTION = 'ownertrail_db_version';
    const TABLES_OK = 'ownertrail_tables_ok';

    public static function stateTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'ownertrail_plugin_state';
    }

    public static function eventsTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'ownertrail_events';
    }

    public static function filesTable(): string
    {
        global $wpdb;

        return $wpdb->prefix . 'ownertrail_files';
    }

    public static function install(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        $charset = $wpdb->get_charset_collate();
        $state = self::stateTable();
        $events = self::eventsTable();
        $files = self::filesTable();

        // Code integrity: each file's last known state (1.2.0). path_hash
        // keys the row, because a 500-character path is too long to index.
        // 1.3.0 adds ctime (PHP cannot set it, so a back-dated mtime still
        // shows), first_seen, and flags: what the content check found.
        dbDelta("CREATE TABLE {$files} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            component varchar(191) NOT NULL,
            path varchar(500) NOT NULL,
            path_hash char(32) NOT NULL,
            hash varchar(64) NOT NULL DEFAULT '',
            source varchar(10) NOT NULL DEFAULT 'baseline',
            state varchar(10) NOT NULL DEFAULT 'ok',
            version varchar(32) NOT NULL DEFAULT '',
            checked int(10) unsigned NOT NULL DEFAULT 0,
            size bigint(20) unsigned NOT NULL DEFAULT 0,
            mtime int(10) unsigned NOT NULL DEFAULT 0,
            ctime int(10) unsigned NOT NULL DEFAULT 0,
            first_seen int(10) unsigned NOT NULL DEFAULT 0,
            flags varchar(191) NOT NULL DEFAULT '',
            PRIMARY KEY  (id),
            UNIQUE KEY component_path (component, path_hash)
        ) {$charset};");

        dbDelta("CREATE TABLE {$state} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(120) NOT NULL,
            plugin_file varchar(255) DEFAULT NULL,
            name varchar(255) DEFAULT NULL,
            origin varchar(20) NOT NULL DEFAULT 'directory',
            installed_version varchar(32) DEFAULT NULL,
            directory_version varchar(32) DEFAULT NULL,
            author varchar(255) DEFAULT NULL,
            contributors longtext DEFAULT NULL,
            committers longtext DEFAULT NULL,
            last_commit_rev bigint(20) unsigned DEFAULT NULL,
            last_commit_date datetime DEFAULT NULL,
            last_updated datetime DEFAULT NULL,
            added date DEFAULT NULL,
            active_installs bigint(20) DEFAULT NULL,
            tested_up_to varchar(16) DEFAULT NULL,
            support_threads int(11) DEFAULT NULL,
            support_threads_resolved int(11) DEFAULT NULL,
            found_in_directory tinyint(1) NOT NULL DEFAULT 1,
            svn_available tinyint(1) NOT NULL DEFAULT 1,
            trust_score tinyint(3) unsigned DEFAULT NULL,
            muted tinyint(1) NOT NULL DEFAULT 0,
            last_scanned datetime DEFAULT NULL,
            scan_error varchar(255) DEFAULT NULL,
            created_at datetime NOT NULL,
            updated_at datetime NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY slug (slug),
            KEY trust_score (trust_score),
            KEY last_scanned (last_scanned)
        ) {$charset};");

        dbDelta("CREATE TABLE {$events} (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            slug varchar(120) NOT NULL,
            rule_id varchar(8) NOT NULL,
            severity varchar(10) NOT NULL,
            summary varchar(255) NOT NULL,
            detail longtext DEFAULT NULL,
            detected_at datetime NOT NULL,
            acknowledged_at datetime DEFAULT NULL,
            acknowledged_by bigint(20) unsigned DEFAULT NULL,
            last_seen datetime DEFAULT NULL,
            seen_count int(10) unsigned NOT NULL DEFAULT 1,
            ack_note varchar(255) DEFAULT NULL,
            PRIMARY KEY  (id),
            KEY slug_detected (slug, detected_at),
            KEY detected_at (detected_at),
            KEY acknowledged_at (acknowledged_at)
        ) {$charset};");

        // Autoloaded deliberately: maybeUpgrade() below checks this option
        // on every request (front end included) to answer a question that
        // changes once per release. Autoloading puts it in the single
        // alloptions blob WordPress already primes per request, instead of
        // costing a dedicated SELECT forever for a six-byte string.
        update_option(self::VERSION_OPTION, self::DB_VERSION, true);
    }

    /**
     * Whether OwnerTrail's tables exist in the database this request uses.
     * The version option is written by install() and autoloaded, so this
     * costs no query. False where WordPress runs against a database the
     * plugin was never installed in, such as the throwaway site Plugin Check
     * builds under its own table prefix.
     */
    public static function isInstalled(): bool
    {
        return get_option(self::VERSION_OPTION) !== false;
    }

    public static function maybeUpgrade(): void
    {
        if (get_option(self::VERSION_OPTION) !== self::DB_VERSION || !self::tablesPresent()) {
            self::install();
        }
    }

    /**
     * A migration that copies only core tables, a partial restore or a new
     * table prefix leaves the version option behind without the tables:
     * every write would fail quietly and every screen would look clean.
     * Checked at most once an hour.
     */
    private static function tablesPresent(): bool
    {
        global $wpdb;
        if (!isset($wpdb) || !is_object($wpdb) || !method_exists($wpdb, 'get_var') || get_transient(self::TABLES_OK)) {
            return true;
        }
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- whether our own tables exist has no WordPress API; the answer is cached in a transient for an hour.
        $present = (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', self::eventsTable())) === self::eventsTable()
            && (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', self::filesTable())) === self::filesTable();
        // phpcs:enable
        if ($present) {
            set_transient(self::TABLES_OK, 1, HOUR_IN_SECONDS);
        }

        return $present;
    }

    public static function drop(): void
    {
        global $wpdb;

        // Removes the plugin's own three tables, on uninstall and on the
        // owner's typed-confirmation reset; nothing else ever drops them.
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- dropping our own tables has no WordPress API.
        foreach (array(self::filesTable(), self::eventsTable(), self::stateTable()) as $table) {
            $wpdb->query($wpdb->prepare('DROP TABLE IF EXISTS %i', $table));
        }
        // phpcs:enable

        delete_option(self::VERSION_OPTION);
    }
}
