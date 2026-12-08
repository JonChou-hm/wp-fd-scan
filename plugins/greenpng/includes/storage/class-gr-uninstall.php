<?php
/**
 * Uninstall data policy: every table and option is kept by default because
 * the data belongs to the site owner; full deletion runs only when the
 * owner set greenpng_delete_data_on_uninstall=1 (docs/05 §5).
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Storage;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

/**
 * Executes only from plugin/uninstall.php, where no autoloader exists and
 * the plugin is inactive.
 */
final class Gr_Uninstall {

    /** Owner opt-in flag for deleting all plugin data on uninstall. */
    public const DELETE_FLAG_OPTION = 'greenpng_delete_data_on_uninstall';

    /**
     * Whether the owner explicitly opted into full data deletion.
     *
     * @return bool
     */
    public static function should_delete_data(): bool {
        return '1' === (string) get_option( self::DELETE_FLAG_OPTION, '0' );
    }

    /**
     * Deletes nothing unless the owner opted in.
     *
     * @return void
     */
    public static function run(): void {
        if ( ! self::should_delete_data() ) {
            return;
        }

        self::drop_all_tables();
        self::purge_options();
        self::purge_order_meta();
        self::remove_upload_data();

        // A delete-mode uninstall promises a clean slate for a later
        // re-install, which includes pending wp-cron work: the queue's
        // sweep covers every greenpng_-namespaced hook (docs/04).
        \GreenPNG\Core\Gr_Queue::clear_plugin_cron();
    }

    /**
     * Drops every plugin object; names are derived from the schema's own
     * DDL so this list can never drift from the created tables.
     *
     * @return void
     */
    private static function drop_all_tables(): void {
        global $wpdb;

        foreach ( Gr_Schema::table_names( (string) $wpdb->prefix ) as $table ) {
            $table = esc_sql( $table );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL -- uninstall-time DDL; identifiers cannot be placeholders and the names come from the schema's own DDL, not user input.
            $wpdb->query( "DROP TABLE IF EXISTS {$table}" );
        }
    }

    /**
     * Removes the plugin's WooCommerce order meta (visitor id, GA client
     * id, consent snapshot, send markers, the block checkout opt-in
     * field) from both order stores: post
     * meta for legacy orders and wc_orders_meta under HPOS, which only
     * exists on sites that ran WooCommerce with it.
     *
     * @return void
     */
    private static function purge_order_meta(): void {
        global $wpdb;

        $like = '\\_greenpng\\_%';
        // The block checkout opt-in field, stored by WooCommerce itself.
        $field = '\\_wc\\_other/greenpng/%';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- uninstall-time purge; the table is core's own.
        $wpdb->query( $wpdb->prepare( "DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s OR meta_key LIKE %s", $like, $field ) );

        $hpos = $wpdb->prefix . 'wc_orders_meta';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall-time existence check.
        if ( $hpos === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $hpos ) ) ) ) {
            $hpos = esc_sql( $hpos );
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- uninstall-time purge; the table name is WooCommerce's own, escaped above.
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$hpos} WHERE meta_key LIKE %s OR meta_key LIKE %s", $like, $field ) );
        }
    }

    /**
     * Removes uploads/greenpng/, the refreshed datasets' only home.
     *
     * @return void
     */
    private static function remove_upload_data(): void {
        $dir = \GreenPNG\Core\Gr_Upload_Dir::path();
        if ( ! is_dir( $dir ) ) {
            return;
        }

        global $wp_filesystem;
        require_once ABSPATH . 'wp-admin/includes/file.php';
        if ( WP_Filesystem() && $wp_filesystem ) {
            $wp_filesystem->delete( $dir, true );
        }
    }

    /**
     * Removes every plugin option and transient row, including the flag
     * itself, so a later re-install starts from a clean slate.
     *
     * @return void
     */
    private static function purge_options(): void {
        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery -- uninstall-time purge of static name patterns, no user input.
        $wpdb->query(
            "DELETE FROM {$wpdb->options}"
            . " WHERE option_name LIKE 'greenpng\\_%'"
            . " OR option_name LIKE '\\_transient\\_greenpng\\_%'"
            . " OR option_name LIKE '\\_transient\\_timeout\\_greenpng\\_%'"
        );
    }
}
