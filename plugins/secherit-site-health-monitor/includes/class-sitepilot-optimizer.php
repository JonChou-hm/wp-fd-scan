<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
/**
 * Read-only website optimization audit.
 *
 * Finds things that make a WordPress site slower or less safe and explains
 * them in plain language. This class never changes anything; Premium adds the
 * one-click actions.
 */
final class Secherit_SitePilot_Optimizer {
    const STATE = 'sitepilot_optimize';

    /** Settings that Premium turned on. Shared option so Free can show the state. */
    public static function state() {
        return (array) get_option( self::STATE, array() );
    }

    /** True when a known page cache is active. */
    public static function has_page_cache() {
        if ( defined( 'WP_CACHE' ) && WP_CACHE ) { return true; }
        $known = array( 'w3-total-cache/', 'wp-super-cache/', 'litespeed-cache/', 'wp-rocket/', 'wp-fastest-cache/', 'cache-enabler/', 'breeze/', 'sg-cachepress/', 'hummingbird-performance/', 'wp-optimize/', 'swift-performance', 'comet-cache/' );
        foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
            foreach ( $known as $needle ) {
                if ( 0 === strpos( $plugin, $needle ) ) { return true; }
            }
        }
        return false;
    }

    private static function jetpack_active() {
        foreach ( (array) get_option( 'active_plugins', array() ) as $plugin ) {
            if ( 0 === strpos( $plugin, 'jetpack/' ) ) { return true; }
        }
        return false;
    }

    /** Database figures. Cached for 10 minutes so the dashboard stays fast. */
    public static function database_stats( $fresh = false ) {
        $cached = $fresh ? false : get_transient( 'sitepilot_optimize_stats' );
        if ( is_array( $cached ) ) { return $cached; }
        global $wpdb;
        // phpcs:disable WordPress.DB.DirectDatabaseQuery -- Read-only counts for the optimization audit.
        $keep = 10;
        $revisions = (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COALESCE(SUM(c - %d),0) FROM (SELECT post_parent, COUNT(*) c FROM {$wpdb->posts} WHERE post_type = 'revision' GROUP BY post_parent HAVING c > %d) t",
            $keep, $keep
        ) );
        $auto_drafts = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_status = 'auto-draft' AND post_date_gmt < %s", gmdate( 'Y-m-d H:i:s', time() - 7 * DAY_IN_SECONDS ) ) );
        $trash = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->posts} p JOIN {$wpdb->postmeta} m ON m.post_id = p.ID AND m.meta_key = '_wp_trash_meta_time' WHERE p.post_status = 'trash' AND m.meta_value < %d", time() - 30 * DAY_IN_SECONDS ) );
        $comments = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$wpdb->comments} WHERE comment_approved IN ('spam','trash')" );
        $transients = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$wpdb->options} WHERE option_name LIKE %s AND option_value < %d", $wpdb->esc_like( '_transient_timeout_' ) . '%', time() ) );
        $autoload = (int) $wpdb->get_var( "SELECT COALESCE(SUM(LENGTH(option_value)),0) FROM {$wpdb->options} WHERE autoload IN ('yes','on','auto-on','auto')" );
        $overhead = 0;
        $tables = $wpdb->get_results( $wpdb->prepare( 'SHOW TABLE STATUS LIKE %s', $wpdb->esc_like( $wpdb->prefix ) . '%' ) );
        $seen_free = array();
        foreach ( (array) $tables as $t ) {
            // phpcs:disable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
            $size = (int) $t->Data_length + (int) $t->Index_length;
            $free = (int) $t->Data_free;
            // InnoDB reports free space in whole extents (often 4-7 MB per table) and,
            // with a shared tablespace, the same number on every table. Only count
            // real, reclaimable space: over 1 MB and at least 20% of the table.
            if ( $size >= 200 * MB_IN_BYTES || $free < MB_IN_BYTES || $free < 0.2 * max( 1, $size ) ) { continue; }
            if ( 'InnoDB' === $t->Engine ) {
                if ( isset( $seen_free[ $free ] ) ) { continue; }
                $seen_free[ $free ] = true;
            }
            $overhead += $free;
            // phpcs:enable WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery
        $stats = compact( 'revisions', 'auto_drafts', 'trash', 'comments', 'transients', 'autoload', 'overhead' );
        set_transient( 'sitepilot_optimize_stats', $stats, 10 * MINUTE_IN_SECONDS );
        return $stats;
    }

    /**
     * Every optimization with its current state.
     *
     * type: toggle (reversible setting), cleanup (one-time, permanent) or advice (manual).
     * status: todo, done or ok (nothing to do).
     */
    public static function items( $latency = null ) {
        $state = self::state();
        $db = self::database_stats();
        $items = array();
        $add = static function ( $id, $group, $impact, $type, $title, $found, $does, $status, $extra = array() ) use ( &$items ) {
            $items[ $id ] = array_merge( compact( 'id', 'group', 'impact', 'type', 'title', 'found', 'does', 'status' ), $extra );
        };

        // Speed.
        $cache = self::has_page_cache();
        $add( 'page_cache', 'speed', 'high', 'advice', __( 'Page caching', 'secherit-site-health-monitor' ),
            $cache ? __( 'A page cache is active. Pages are served ready-made instead of being built on every visit.', 'secherit-site-health-monitor' )
                : ( $latency ? sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ __( 'No page cache found. Your server needs about %d ms to build each page from scratch.', 'secherit-site-health-monitor' ), (int) $latency ) : __( 'No page cache found. Every visit makes the server build the page from scratch.', 'secherit-site-health-monitor' ) ),
            __( 'A cache plugin saves finished pages and serves them instantly. This is usually the single biggest speed improvement. Install one free cache plugin, such as WP Super Cache or the one your host recommends.', 'secherit-site-health-monitor' ),
            $cache ? 'ok' : 'todo', array( 'url' => admin_url( 'plugin-install.php?s=cache&tab=search&type=term' ), 'label' => __( 'Find a cache plugin', 'secherit-site-health-monitor' ) ) );
        $add( 'emoji', 'speed', 'low', 'toggle', __( 'Remove the emoji script', 'secherit-site-health-monitor' ),
            __( 'WordPress loads an extra script and styles on every page to support emojis in very old browsers.', 'secherit-site-health-monitor' ),
            __( 'Stops loading the emoji script. Emojis still show in all modern browsers. One less file for every visitor.', 'secherit-site-health-monitor' ),
            empty( $state['emoji'] ) ? 'todo' : 'done' );
        $add( 'embeds', 'speed', 'low', 'toggle', __( 'Remove the embed script', 'secherit-site-health-monitor' ),
            __( 'WordPress loads a script on every page so other websites can embed your posts.', 'secherit-site-health-monitor' ),
            __( 'Stops loading that script. YouTube and other embeds on your own pages keep working.', 'secherit-site-health-monitor' ),
            empty( $state['embeds'] ) ? 'todo' : 'done' );
        $add( 'heartbeat', 'speed', 'medium', 'toggle', __( 'Calm the WordPress heartbeat', 'secherit-site-health-monitor' ),
            __( 'While someone is logged in, WordPress contacts the server every 15 to 60 seconds. On cheap hosting this uses CPU that visitors need.', 'secherit-site-health-monitor' ),
            __( 'Turns the heartbeat off on the public website and slows it to once a minute in the dashboard. Autosave and post locking keep working.', 'secherit-site-health-monitor' ),
            empty( $state['heartbeat'] ) ? 'todo' : 'done' );

        // Database.
        $add( 'revisions', 'database', $db['revisions'] > 500 ? 'medium' : 'low', 'cleanup', __( 'Old post revisions', 'secherit-site-health-monitor' ),
            sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ _n( '%s old revision beyond the newest 10 per page.', '%s old revisions beyond the newest 10 per page.', $db['revisions'], 'secherit-site-health-monitor' ), number_format_i18n( $db['revisions'] ) ),
            __( 'Deletes old saved versions of pages and posts, keeping the newest 10 of each, and limits future revisions to 10. Your published content does not change.', 'secherit-site-health-monitor' ),
            $db['revisions'] ? 'todo' : ( empty( $state['revisions'] ) ? 'ok' : 'done' ), array( 'count' => $db['revisions'] ) );
        $add( 'drafts', 'database', 'low', 'cleanup', __( 'Auto-drafts and old trash', 'secherit-site-health-monitor' ),
            sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ __( '%1$s unused auto-drafts and %2$s items in the trash for more than 30 days.', 'secherit-site-health-monitor' ), number_format_i18n( $db['auto_drafts'] ), number_format_i18n( $db['trash'] ) ),
            __( 'Permanently deletes empty drafts WordPress created automatically and items that have been in the trash for over 30 days.', 'secherit-site-health-monitor' ),
            $db['auto_drafts'] + $db['trash'] ? 'todo' : 'ok', array( 'count' => $db['auto_drafts'] + $db['trash'] ) );
        $add( 'comments', 'database', 'low', 'cleanup', __( 'Spam and deleted comments', 'secherit-site-health-monitor' ),
            sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ _n( '%s spam or trashed comment.', '%s spam or trashed comments.', $db['comments'], 'secherit-site-health-monitor' ), number_format_i18n( $db['comments'] ) ),
            __( 'Permanently deletes comments marked as spam or moved to the trash. Approved and pending comments are not touched.', 'secherit-site-health-monitor' ),
            $db['comments'] ? 'todo' : 'ok', array( 'count' => $db['comments'] ) );
        $add( 'transients', 'database', 'low', 'cleanup', __( 'Expired temporary data', 'secherit-site-health-monitor' ),
            sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ _n( '%s expired cache entry left in the database.', '%s expired cache entries left in the database.', $db['transients'], 'secherit-site-health-monitor' ), number_format_i18n( $db['transients'] ) ),
            __( 'Deletes temporary data that has already expired. Plugins recreate what they need automatically.', 'secherit-site-health-monitor' ),
            $db['transients'] ? 'todo' : 'ok', array( 'count' => $db['transients'] ) );
        $add( 'tables', 'database', $db['overhead'] > 50 * MB_IN_BYTES ? 'medium' : 'low', 'cleanup', __( 'Database tables', 'secherit-site-health-monitor' ),
            sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ __( '%s of unused space in your database tables.', 'secherit-site-health-monitor' ), size_format( $db['overhead'], 1 ) ),
            __( 'Reorganizes the tables so the database reads faster and uses less disk space. Nothing is deleted.', 'secherit-site-health-monitor' ),
            ( ! empty( $state['tables'] ) && time() - (int) $state['tables'] < 30 * DAY_IN_SECONDS ) ? 'done' : ( $db['overhead'] > 5 * MB_IN_BYTES ? 'todo' : 'ok' ) );
        if ( $db['autoload'] > 800 * KB_IN_BYTES ) {
            $add( 'autoload', 'database', $db['autoload'] > 2 * MB_IN_BYTES ? 'high' : 'medium', 'advice', __( 'Settings loaded on every page', 'secherit-site-health-monitor' ),
                sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ __( 'WordPress loads %s of settings on every single page view. Under 800 KB is healthy.', 'secherit-site-health-monitor' ), size_format( $db['autoload'], 1 ) ),
                __( 'This is usually left behind by plugins you removed. Ask your developer to review the largest autoloaded options; deleting the wrong one can break a plugin, so we do not do it automatically.', 'secherit-site-health-monitor' ),
                'todo' );
        }

        // Security.
        $editor_off = defined( 'DISALLOW_FILE_EDIT' ) && DISALLOW_FILE_EDIT;
        $add( 'file_editor', 'security', 'high', 'toggle', __( 'Turn off the code editor', 'secherit-site-health-monitor' ),
            $editor_off ? __( 'The theme and plugin code editor is turned off.', 'secherit-site-health-monitor' ) : __( 'Anyone logged in as an administrator can edit your site code from the dashboard.', 'secherit-site-health-monitor' ),
            __( 'Hides the Theme File Editor and Plugin File Editor so a stolen password cannot be used to plant malicious code. You can still update themes and plugins as usual.', 'secherit-site-health-monitor' ),
            ! empty( $state['file_editor'] ) ? 'done' : ( $editor_off ? 'ok' : 'todo' ) );
        if ( ! self::jetpack_active() ) {
            $add( 'xmlrpc', 'security', 'medium', 'toggle', __( 'Close the XML-RPC door', 'secherit-site-health-monitor' ),
                __( 'XML-RPC is an old remote login method that bots use to guess passwords thousands of times per minute.', 'secherit-site-health-monitor' ),
                __( 'Turns off XML-RPC. Most sites never use it; only very old apps and some remote publishing tools need it.', 'secherit-site-health-monitor' ),
                empty( $state['xmlrpc'] ) ? 'todo' : 'done' );
        }
        return $items;
    }

    /** Items that still have something to do, most important first. */
    public static function open_items( $latency = null ) {
        $rank = array( 'high' => 0, 'medium' => 1, 'low' => 2 );
        $open = array_filter( self::items( $latency ), static function ( $i ) { return 'todo' === $i['status'] && ( ! isset( $i['count'] ) || $i['count'] > 0 ); } );
        uasort( $open, static function ( $a, $b ) use ( $rank ) { return $rank[ $a['impact'] ] <=> $rank[ $b['impact'] ]; } );
        return $open;
    }
}
