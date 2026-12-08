<?php
/**
 * GreenOrbStatistics — Pretty Links integration
 *
 * Detects the Pretty Links plugin and hands the events tracker the slugs of
 * its active links, so a click on one is recorded as an affiliate click with
 * no path prefix to configure.
 *
 * How Pretty Links resolves a link (checked against 4.0.16 and 3.6.9):
 *   - Every link is a row in {prefix}prli_links. The redirect engine takes the
 *     request path, strips the surrounding slashes (and a subdirectory
 *     install's home path), and looks it up in `slug`. There is no runtime
 *     prefix: a folder such as "go/" is part of the stored slug.
 *   - Active rows are `deleted_at IS NULL` in 4.x (soft delete) and
 *     `link_status = 'enabled'` in 3.x.
 *   - The lookup is `slug = %s` under MySQL's default case-insensitive
 *     collation, so "/Divi" and "/divi/" both reach the "Divi" link. Slugs are
 *     lower-cased here and the tracker lower-cases the clicked path to match.
 *
 * Only exact slugs are matched, unlike the prefix list in Settings, because a
 * Pretty Links slug usually has no shared folder (example.com/kinsta).
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Pretty_Links {

    /** On by default: owners who use Pretty Links for other redirects can untick it. */
    const OPTION_ENABLED = 'greenorb_statistics_track_pretty_links';

    const CACHE_KEY = 'greenorb_statistics_prli_slugs';

    /** 12 hours. Pretty Links' own save/delete hooks clear it sooner. */
    const CACHE_TTL = 43200;

    /**
     * The slug list is printed into every tracked page, so it is capped.
     * 500 typical slugs is roughly 8 KB. The newest links win.
     */
    const MAX_SLUGS = 500;

    /** Pretty Links actions that mean the set of links has changed (4.x, then 3.x). */
    const CHANGE_HOOKS = array(
        'prli_link_after_save',
        'prli_update_link',
        'prli_delete_link',
        'prli_restore_link',
        'prli_link_duplicated',
        'prli-create-link',
        'prli-update-link',
    );

    public static function init(): void {
        foreach ( self::CHANGE_HOOKS as $hook ) {
            add_action( $hook, array( __CLASS__, 'flush_cache' ) );
        }
    }

    /** True when the Pretty Links plugin is loaded (4.x defines PRLI_FILE, 3.x PRLI_PATH). */
    public static function is_active(): bool {
        return defined( 'PRLI_FILE' ) || defined( 'PRLI_PATH' ) || class_exists( 'PrliLink', false );
    }

    /** The owner's setting. Defaults to on. */
    public static function is_enabled(): bool {
        return (bool) get_option( self::OPTION_ENABLED, 1 );
    }

    /**
     * Slugs to treat as affiliate links: lower-case, no surrounding slashes,
     * newest first, at most MAX_SLUGS. Empty when Pretty Links is not active
     * or the owner has switched the integration off.
     *
     * @return string[]
     */
    public static function get_slugs(): array {
        if ( ! self::is_enabled() || ! self::is_active() ) {
            return array();
        }

        $cached = get_transient( self::CACHE_KEY );
        if ( is_array( $cached ) ) {
            return $cached;
        }

        $slugs = array();
        $where = self::active_where();
        if ( null !== $where ) {
            global $wpdb;
            $table = $wpdb->prefix . 'prli_links';
            // Read more rows than the cap, because some slugs are dropped by
            // normalize_slugs() and the newest valid ones should still fill it.
            $limit = self::MAX_SLUGS * 2;
            $rows  = $wpdb->get_col( "SELECT slug FROM `{$table}` WHERE {$where} ORDER BY id DESC LIMIT {$limit}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery -- table name from $wpdb->prefix, WHERE from a fixed whitelist, LIMIT an int constant; read-only, cached in a transient.
            $slugs = self::normalize_slugs( is_array( $rows ) ? $rows : array() );
        }

        set_transient( self::CACHE_KEY, $slugs, self::CACHE_TTL );
        return $slugs;
    }

    /**
     * How many active links Pretty Links has, for the Settings screen.
     * Not capped, so the screen can say when some are left out.
     */
    public static function count_links(): int {
        if ( ! self::is_active() ) {
            return 0;
        }
        $where = self::active_where();
        if ( null === $where ) {
            return 0;
        }
        global $wpdb;
        $table = $wpdb->prefix . 'prli_links';
        return (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$table}` WHERE {$where}" ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQueryNoCaching -- admin-only count; table from $wpdb->prefix, WHERE from a fixed whitelist.
    }

    public static function flush_cache(): void {
        delete_transient( self::CACHE_KEY );
    }

    /**
     * The WHERE clause that selects active links for whichever Pretty Links
     * schema is installed, or null when its table does not exist.
     */
    private static function active_where(): ?string {
        global $wpdb;
        $table = $wpdb->prefix . 'prli_links';

        $found = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQueryNoCaching -- existence check; the result is cached with the slugs.
        if ( $found !== $table ) {
            return null;
        }

        $columns = (array) $wpdb->get_col( "SHOW COLUMNS FROM `{$table}`", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.DirectDatabaseQuery, WordPress.DB.DirectDatabaseQueryNoCaching -- table name from $wpdb->prefix; schema probe.
        if ( ! in_array( 'slug', $columns, true ) ) {
            return null;
        }
        if ( in_array( 'deleted_at', $columns, true ) ) {
            return 'deleted_at IS NULL';
        }
        if ( in_array( 'link_status', $columns, true ) ) {
            return "link_status = 'enabled'";
        }
        return '1=1';
    }

    /**
     * Normalise one stored slug the way the tracker normalises a clicked path:
     * trimmed, no surrounding slashes, lower-case. Returns '' for anything that
     * can never match a path (query string, fragment, quotes, over-long).
     */
    public static function normalize_slug( string $slug ): string {
        $slug = trim( trim( $slug ), '/' );
        if ( '' === $slug || strlen( $slug ) > 255 ) {
            return '';
        }
        if ( strpbrk( $slug, "?#\"'<>\\" ) !== false ) {
            return '';
        }
        return function_exists( 'mb_strtolower' ) ? mb_strtolower( $slug, 'UTF-8' ) : strtolower( $slug );
    }

    /**
     * Normalise, de-duplicate and cap a list of stored slugs, keeping order.
     *
     * @param  array<mixed> $raw Slugs as stored by Pretty Links (strings from $wpdb), newest first.
     * @return string[]
     */
    public static function normalize_slugs( array $raw ): array {
        $out = array();
        foreach ( $raw as $slug ) {
            $slug = self::normalize_slug( (string) $slug );
            if ( '' === $slug || isset( $out[ $slug ] ) ) {
                continue;
            }
            $out[ $slug ] = true;
            if ( count( $out ) >= self::MAX_SLUGS ) {
                break;
            }
        }
        // A numeric slug ("123") became an int array key; hand back strings.
        return array_map( 'strval', array_keys( $out ) );
    }
}
