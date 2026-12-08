<?php
/**
 * GreenOrb Statistics — Uninstall Cleanup
 *
 * This lives here rather than in an `uninstall.php`. WordPress supports only ONE
 * uninstall handler per plugin, and `uninstall_plugin()` checks for an
 * `uninstall.php` file FIRST — returning before it ever reaches a callback
 * registered with register_uninstall_hook(). Keeping that file would therefore
 * have silently suppressed anything else a build needs to run on delete, so the
 * logic moved here and is invoked through greenorb_statistics_run_uninstall()
 * in the main plugin file instead.
 *
 * This file is loaded ONLY while the plugin is being deleted — it is required
 * lazily from that wrapper, never on a normal page load.
 *
 * WHAT THIS REMOVES:
 *   - All custom database tables (visits, visitors, referrers, summary,
 *     sessions, events, goals, goal_conversions, web_vitals, annotations,
 *     woo_events, woo_orders, woo_order_items)
 *   - All plugin options stored in wp_options (and sitemeta on multisite)
 *   - The greenorb_statistics_view_count post meta on all posts
 *   - Any scheduled cron events registered by the plugin
 *   - The GeoIP database files in /uploads/greenorb-statistics/
 *
 * SAFETY CHECKS:
 *   - Exits immediately if loaded outside WordPress.
 *   - Does NOTHING AT ALL if the other build of this plugin is still installed,
 *     because the two share one set of tables and options — see
 *     greenorb_statistics_uninstall_twin_installed(). This check comes first and
 *     overrides the opt-in below: the setting says "remove my data when I remove
 *     the plugin", and the plugin has not been removed while its twin is there.
 *   - On single-site: checks greenorb_statistics_uninstall_remove_data option (opt-in).
 *   - On multisite: checks greenorb_statistics_uninstall_remove_data network option
 *     (set via Network Admin → Settings). Individual sites are also checked.
 *
 * NOTE: WP_UNINSTALL_PLUGIN is deliberately NOT checked here. WordPress defines
 * that constant only when it includes an uninstall.php; it is absent on every
 * path that reaches this code, so testing for it would skip all cleanup.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Uninstall routine drops/cleans the plugin's own custom tables. Table names come from $wpdb->prefix (never user input); values are bound via $wpdb->prepare(). Direct, uncached schema/cleanup queries are required here.

// ── Always reset first-run wizard state ───────────────────────────────────────
// The onboarding "complete" flag is UI state, not analytics data, so clear it on
// delete regardless of the data-retention opt-in below. Without this, deleting the
// plugin (default: keep data) leaves the flag behind and a later reinstall would
// never re-offer the setup wizard.
function greenorb_statistics_uninstall_clear_wizard_state(): void {
    delete_option( 'greenorb_statistics_onboarding_complete' );
    delete_transient( 'greenorb_statistics_onboarding_redirect' );
    delete_transient( 'greenorb_statistics_onboarding_geo_error' );
}

// ── Per-site cleanup helper ──────────────────────────────────────────────────

/**
 * Drops all GreenOrb Statistics tables, options, post meta, cron hooks, and geo files
 * for the current blog context ($wpdb->prefix).
 */
function greenorb_statistics_uninstall_site(): void {
    global $wpdb;

    // 1. Drop every custom table, discovered by name pattern rather than a
    //    hard-coded list. A hand-maintained list silently leaks any table that
    //    wasn't kept in sync with the schema (e.g. tables added in a later
    //    version); matching {prefix}greenorb_statistics_* guarantees none is missed.
    //    esc_like() escapes the literal underscores so LIKE treats them as text.
    $like   = $wpdb->esc_like( $wpdb->prefix . 'greenorb_statistics_' ) . '%';
    $tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $like ) );
    foreach ( (array) $tables as $table ) {
        $wpdb->query( "DROP TABLE IF EXISTS `{$table}`" ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    // 2. Remove all plugin options. Every option this plugin writes is named
    //    greenorb_statistics_* (underscores) — matching on the hyphenated slug
    //    instead would leave every one of them behind.
    $wpdb->query(
        $wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like( 'greenorb_statistics_' ) . '%'
        )
    );

    // 3. Remove post meta view counts
    $wpdb->delete(
        $wpdb->postmeta,
        array( 'meta_key' => 'greenorb_statistics_view_count' ),
        array( '%s' )
    );

    // 4. Clear all scheduled cron events
    $cron_hooks = array(
        'greenorb_statistics_sync_popular_category',
        'greenorb_statistics_daily_summary',
        'greenorb_statistics_prune_visits',
        'greenorb_statistics_geo_update',
        'greenorb_statistics_email_report_check',
        'greenorb_statistics_spike_check',
        'greenorb_statistics_close_sessions',
        'greenorb_statistics_bot_list_update',
        'greenorb_statistics_dc_db_update',
    );
    foreach ( $cron_hooks as $hook ) {
        wp_clear_scheduled_hook( $hook );
    }

    // 5. Remove GeoIP database files
    $upload_dir = wp_upload_dir();
    $geo_dir    = trailingslashit( $upload_dir['basedir'] ) . 'greenorb-statistics';

    if ( is_dir( $geo_dir ) ) {
        foreach ( glob( $geo_dir . '/*' ) ?: array() as $file ) {
            if ( is_file( $file ) ) {
                wp_delete_file( $file );
            }
        }
        @rmdir( $geo_dir ); // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged, WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- removing the plugin's now-empty uploads subdirectory on uninstall; WP has no API wrapper for rmdir().
    }
}

// ── Orchestrator ─────────────────────────────────────────────────────────────

/**
 * Full uninstall routine: for every site, clear wizard state (always), then
 * remove that site's data if — and only if — that site opted in.
 *
 * The opt-in is read PER SITE, with get_option() inside switch_to_blog(), not
 * once with get_site_option(). That is a deliberate correction, and it matters
 * twice over:
 *
 *  - It was simply broken. The Settings screen saves the checkbox with
 *    update_option() (per site); nothing anywhere writes a network option, and
 *    there is no network admin screen. get_site_option() therefore read a value
 *    that never existed, so on multisite the answer was always "no" and a
 *    network admin who ticked the box on every site still had every table left
 *    behind. Silent, and impossible to discover from the UI.
 *  - The per-site reading is also the correct model. Every other setting in this
 *    plugin is per site, and each site's statistics are its own. One network
 *    admin's single tick should not erase data belonging to site owners who
 *    never agreed to it — so a site that did not opt in keeps its data even when
 *    the plugin is removed network-wide.
 *
 * Single-site behaviour is unchanged: one "site", its own option.
 */
/**
 * Is another copy of this plugin still installed on this site?
 *
 * The free and Pro builds live in different folders but share ONE set of
 * tables, options and post meta — every name is greenorb_statistics_*, with no
 * build in it. So deleting one of them while the other stays would drop the
 * surviving copy's entire history: months of statistics, gone, from an action
 * the owner reasonably read as "tidy up the plugin I no longer use".
 *
 * That is not hypothetical. Activating Pro deactivates the free copy, which
 * leaves a deactivated plugin sitting in the list inviting exactly this click.
 *
 * Asked of the FILESYSTEM, not of active_plugins, because a deactivated Pro
 * install still owns that data and its owner will expect it on reactivation.
 *
 * Deleting both at once still cleans up properly: WordPress uninstalls them one
 * at a time, so the first sees its twin and defers, and the second — by then
 * the only copy left — does the work.
 */
function greenorb_statistics_uninstall_twin_installed(): bool {
    if ( ! defined( 'WP_PLUGIN_DIR' ) ) {
        return false;
    }

    // __DIR__ is <plugin>/includes, so one level up is the plugin being removed.
    $self   = realpath( dirname( __DIR__ ) );
    $others = glob( WP_PLUGIN_DIR . '/*/greenorb-statistics.php' );

    // glob() returns false on error, and an empty array would mean it could not
    // even see the copy currently being uninstalled — so in both cases we have
    // learned nothing. Answer "a twin is present", because the two mistakes are
    // not equally bad: deferring wrongly leaves some orphan tables behind, which
    // is tidy-uppable, while cleaning up wrongly destroys a paying customer's
    // entire history, which is not recoverable by anyone.
    if ( ! is_array( $others ) || array() === $others ) {
        return true;
    }

    foreach ( $others as $candidate ) {
        $dir = realpath( dirname( $candidate ) );
        if ( $dir && $dir !== $self ) {
            return true;
        }
    }

    return false;
}

function greenorb_statistics_uninstall_all(): void {
    // Another copy of the plugin still owns this data. Removing anything here
    // would gut it, so leave every table, option and scheduled event alone —
    // including the wizard state, which is shared too. The surviving copy
    // cleans up for both when it is eventually removed.
    if ( greenorb_statistics_uninstall_twin_installed() ) {
        return;
    }

    if ( is_multisite() ) {
        foreach ( get_sites( array( 'fields' => 'ids', 'number' => 0 ) ) as $greenorb_statistics_blog_id ) {
            switch_to_blog( $greenorb_statistics_blog_id );

            greenorb_statistics_uninstall_clear_wizard_state();

            if ( get_option( 'greenorb_statistics_uninstall_remove_data' ) ) {
                greenorb_statistics_uninstall_site();
            }

            restore_current_blog();
        }

        // Network-level leftovers. The remove_data key is included because older
        // installs may hold a stale network copy from when it was read that way;
        // it is no longer consulted, so clear it rather than leave a value that
        // looks meaningful.
        delete_site_option( 'greenorb_statistics_uninstall_remove_data' );
        delete_site_option( 'greenorb_statistics_network_activation_errors' );
        return;
    }

    greenorb_statistics_uninstall_clear_wizard_state();

    if ( get_option( 'greenorb_statistics_uninstall_remove_data' ) ) {
        greenorb_statistics_uninstall_site();
    }
}
