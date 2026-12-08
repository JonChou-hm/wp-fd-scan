<?php
if (!defined('ABSPATH')) {
    exit;
}

/**
 * One-off data migrations between plugin versions.
 *
 * The runner is version gated: it stores the schema/data version it has
 * migrated to in an (autoloaded) option, so {@see maybe_migrate()} is a cheap
 * no-op on every load once the install is up to date, and only performs work
 * when the stored version is behind {@see TARGET_DB_VERSION}.
 */
class Pasts_Express_Migrations
{
    /**
     * Option holding the data version this installation has been migrated to.
     */
    const DB_VERSION_OPTION = 'pasts_express_db_version';

    /**
     * Latest data version. Bump when adding a new migration step below.
     */
    const TARGET_DB_VERSION = 1;

    /**
     * Legacy "_post_*" order meta key => current "_pasts_express_*" key.
     *
     * Renamed when the "post" namespace was retired in favor of
     * "pasts_express"; existing orders still carry the legacy keys until this
     * migration rewrites them.
     *
     * @var array<string, string>
     */
    private static $meta_key_map = array(
        '_post_method'            => '_pasts_express_method',
        '_post_barcode'           => '_pasts_express_barcode',
        '_post_error'             => '_pasts_express_error',
        '_post_manifest_date'     => '_pasts_express_manifest_date',
        '_post_terminal_id'       => '_pasts_express_terminal_id',
        '_post_terminal_box_size' => '_pasts_express_terminal_box_size',
    );

    /**
     * Runs any pending migrations exactly once, then records the new version.
     *
     * Safe to call on activation and on every admin load: it returns
     * immediately when the installation is already at {@see TARGET_DB_VERSION}.
     */
    public static function maybe_migrate()
    {
        $from = (int) get_option(self::DB_VERSION_OPTION, 0);
        if ($from >= self::TARGET_DB_VERSION) {
            return;
        }

        if ($from < 1) {
            self::rename_legacy_order_meta_keys();
        }

        // Autoloaded so the guard check in maybe_migrate() is served from cache.
        update_option(self::DB_VERSION_OPTION, self::TARGET_DB_VERSION, true);
    }

    /**
     * Rewrites the legacy "_post_*" order meta keys to their "_pasts_express_*"
     * names, in both the classic postmeta table and the HPOS orders meta table
     * (whichever exist on this install).
     */
    private static function rename_legacy_order_meta_keys()
    {
        global $wpdb;

        // table => column linking a meta row to its order/post.
        $targets = array(
            $wpdb->postmeta => 'post_id',
        );

        $hpos_table = $wpdb->prefix . 'wc_orders_meta';
        if (self::table_exists($hpos_table)) {
            $targets[$hpos_table] = 'order_id';
        }

        foreach ($targets as $table => $id_column) {
            foreach (self::$meta_key_map as $old_key => $new_key) {
                // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- One-off bulk meta-key rewrite: no Core API or object cache applies to it, and $table/$id_column are trusted internal identifiers ($wpdb table names plus a hard-coded column) that can't be bound as prepared values; the %i placeholder that would avoid the interpolation needs WP 6.2 while this plugin still supports 5.3.

                // If an order somehow already has the new key, drop the stale
                // legacy row first so the rename below can't create duplicates.
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE legacy FROM {$table} AS legacy
                         INNER JOIN {$table} AS current
                            ON legacy.{$id_column} = current.{$id_column}
                           AND current.meta_key = %s
                         WHERE legacy.meta_key = %s",
                        $new_key,
                        $old_key
                    )
                );

                $wpdb->query(
                    $wpdb->prepare(
                        "UPDATE {$table} SET meta_key = %s WHERE meta_key = %s",
                        $new_key,
                        $old_key
                    )
                );
                // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
            }
        }
    }

    /**
     * @param string $table Fully-qualified table name.
     * @return bool
     */
    private static function table_exists($table)
    {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return (string) $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $table)) === $table;
    }
}
