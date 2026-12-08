<?php

namespace SoftminalCache\App;

use SoftminalCache\App\Admin\ReviewAsk;
use SoftminalCache\App\Ai\Access as AiAccess;
use SoftminalCache\App\Ai\ActivityLog as AiLog;
use SoftminalCache\App\Ai\ApprovalDbStore as AiApprovals;
use SoftminalCache\App\Ai\OAuth\DbStore as OAuthStore;
use SoftminalCache\App\Audit\History;
use SoftminalCache\App\Cache\Config;
use SoftminalCache\App\Cache\PageCache;
use SoftminalCache\App\Cache\StaticCopies;
use SoftminalCache\App\Cache\PostOptOut;
use SoftminalCache\App\Cache\Snapshots;
use SoftminalCache\App\Cache\UserCopies;
use SoftminalCache\App\CriticalCss\CriticalCss;
use SoftminalCache\App\Database\Schedule;
use SoftminalCache\App\Database\Settings as DatabaseSettings;
use SoftminalCache\App\Debug\Log;
use SoftminalCache\App\Edge\Edge;
use SoftminalCache\App\Fonts\GoogleFonts;
use SoftminalCache\App\Fragments\FragmentCache;
use SoftminalCache\App\Images\Audit;
use SoftminalCache\App\Images\Bulk;
use SoftminalCache\App\Images\Compress;
use SoftminalCache\App\Images\CompressBulk;
use SoftminalCache\App\Images\Formats;
use SoftminalCache\App\Images\Gravatar;
use SoftminalCache\App\Images\Stats;
use SoftminalCache\App\ObjectCache\ObjectCache;
use SoftminalCache\App\PageSpeed\PageSpeed;
use SoftminalCache\App\Preload\Preloader;
use SoftminalCache\App\ScriptManager\Seen;

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Activation, deactivation, uninstall and versioned migrations. Settings live
 * in OPTIONS; the settings history lives in TABLES. Bump DB_VERSION and extend
 * createTables() / migrateData() when stored data changes shape;
 * maybeUpgrade() runs on every load and applies pending steps once.
 */
class Install
{
    /** Every scheduled job the plugin adds. */
    const CRON_HOOKS = [
        PageCache::CRON_HOOK, StaticCopies::SWEEP_HOOK, Schedule::HOOK, Preloader::TICK_HOOK, Preloader::START_HOOK, Bulk::TICK_HOOK, GoogleFonts::FETCH_HOOK, CompressBulk::TICK_HOOK, Gravatar::FETCH_HOOK,
    ];

    const DB_VERSION        = '1.7.0';
    const DB_VERSION_OPTION = 'softminal_cache_db_version';

    /**
     * Option names this plugin stores besides DB_VERSION_OPTION; uninstall deletes them.
     *
     * @var list<string>
     */
    const OPTIONS = [Config::OPTION, Config::STATE_OPTION, Preloader::STATE_OPTION, Bulk::OPTION, Stats::OPTION, Audit::OPTION, Seen::OPTION, DatabaseSettings::OPTION, Log::OPTION, History::OPTION, Edge::OPTION, CriticalCss::OPTION, CompressBulk::OPTION, Compress::STATS_OPTION, PageSpeed::OPTION, AiAccess::OPTION, AiAccess::USED_OPTION];

    /**
     * Table names without the prefix; uninstall drops them.
     *
     * @var list<string>
     */
    const TABLES = [Snapshots::TABLE, AiLog::TABLE, OAuthStore::CLIENTS, OAuthStore::GRANTS, AiApprovals::TABLE];

    /** Page cache is on after activation (the Safe profile). */
    public static function activate(): void
    {
        self::createTables();
        PageCache::setup();
        Schedule::sync(); // Deactivating cleared the automatic clean-up; put it back if it is on.
        Compress::pruneOrphanBackups(); // Images deleted while the plugin was off leave no original behind.
        update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
    }

    /** Remove the drop-in, our WP_CACHE line and stored pages; settings are kept. */
    /**
     * @param bool $networkWide True when a network admin deactivates the plugin for the whole network.
     */
    public static function deactivate($networkWide = false): void
    {
        FragmentCache::purgeAll(); // Before the object cache goes: fragments kept there must not come back later.
        PageCache::teardown();
        ObjectCache::deactivate((bool) $networkWide);
    }

    public static function maybeUpgrade(): void
    {
        $installed = (string) get_option(self::DB_VERSION_OPTION, '0');
        if (version_compare($installed, self::DB_VERSION, '<')) {
            self::createTables();
            self::migrateData($installed);
            update_option(self::DB_VERSION_OPTION, self::DB_VERSION);
        }
    }

    /**
     * Called from uninstall.php when the plugin is deleted. Files outside the
     * database (drop-in, wp-config.php line, cache directory) are always
     * removed, or the site would keep loading a drop-in for a missing plugin.
     * Settings are kept when wp-config.php has:
     * define('SOFTMINAL_CACHE_KEEP_DATA_ON_UNINSTALL', true);
     */
    public static function uninstall(): void
    {
        PageCache::removeAll();
        // The drop-in and this site's Redis keys always go; the connection settings only without "keep data".
        ObjectCache::teardown();
        $keep = defined('SOFTMINAL_CACHE_KEEP_DATA_ON_UNINSTALL') && SOFTMINAL_CACHE_KEEP_DATA_ON_UNINSTALL;
        if (!$keep) {
            delete_site_option(ObjectCache::OPTION);
        }

        if (!is_multisite()) {
            if (!$keep) {
                self::removeData();
            }
            return;
        }

        // Each site in a network has its own tables, options and scheduled jobs. The jobs always go,
        // even when the data is kept: nothing would be listening to them any more.
        foreach (get_sites(['fields' => 'ids', 'number' => 0]) as $siteId) {
            switch_to_blog($siteId);
            foreach (self::CRON_HOOKS as $hook) {
                wp_clear_scheduled_hook($hook);
            }
            if (!$keep) {
                self::removeData();
            }
            restore_current_blog();
        }
    }

    private static function removeData(): void
    {
        global $wpdb;

        UserCopies::removeAll();
        PostOptOut::removeAll();
        ReviewAsk::removeAll();
        Schedule::clear();
        Formats::removeAllCopies();
        // The records go; the originals folder in uploads stays (it holds the owner's own pictures).
        Compress::removeData();
        delete_transient(CriticalCss::TOKEN);

        foreach (self::TABLES as $table) {
            $name = $wpdb->prefix . SOFTMINAL_CACHE_TABLE_PREFIX . $table;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is built from this plugin's own constants
            $wpdb->query("DROP TABLE IF EXISTS `{$name}`");
        }

        foreach (array_merge([self::DB_VERSION_OPTION], self::OPTIONS) as $option) {
            delete_option($option);
        }
    }

    /** Create or update the plugin's tables (dbDelta only adds; it never drops columns). */
    private static function createTables(): void
    {
        global $wpdb;

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';

        dbDelta(Snapshots::schema($wpdb->get_charset_collate()));
        // 1.5.0: the AI access activity log.
        dbDelta(AiLog::schema($wpdb->get_charset_collate()));
        // 1.6.0: sign-in for AI apps (registered apps and their connections).
        foreach (OAuthStore::schema($wpdb->get_charset_collate()) as $sql) {
            dbDelta($sql);
        }
        // 1.7.0: owner approval for risky AI calls (the requests; the log gets a request_id column).
        dbDelta(AiApprovals::schema($wpdb->get_charset_collate()));
    }

    /**
     * Version-specific data fixes. Keep every step idempotent.
     */
    private static function migrateData(string $from): void
    {
        // 1.3.0 / 1.4.0: the drop-in's runtime settings grew (cookies, parameters, rebuild key, logged-in
        // cache) and the cache folder gets its deny-all .htaccess; rewriting the runtime file does both.
        if (version_compare($from, '1.4.0', '<') && $from !== '0') {
            Config::writeRuntime();
        }

        // 1.1.0: the starter "items" example table is gone.
        if (version_compare($from, '1.1.0', '<')) {
            global $wpdb;
            $table = $wpdb->prefix . SOFTMINAL_CACHE_TABLE_PREFIX . 'items';
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Table name is built from this plugin's own constants
            $wpdb->query("DROP TABLE IF EXISTS `{$table}`");
        }
    }
}
