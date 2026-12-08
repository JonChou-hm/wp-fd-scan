<?php
/**
 * GreenOrbStatistics_Bot_List_Updater
 *
 * Keeps the Matomo bot-signature list current by fetching the latest bots.yml
 * on a weekly WP-Cron schedule.
 *
 * THREE SCALE PROTECTIONS for multi-site commercial distribution:
 *
 * 1. CDN source — serves from jsDelivr (no rate limits, global CDN, mirrors
 *    matomo-org/device-detector on GitHub). Raw github.com/githubusercontent.com
 *    limits anonymous IPs to 60 req/hour — fatal at thousands of sites.
 *
 * 2. Random jitter — first cron run is scheduled at a random offset within the
 *    first 7 days. Prevents a launch-day thundering herd where every new install
 *    fires simultaneously.
 *
 * 3. ETag conditional requests — every request sends If-None-Match. When the
 *    file hasn't changed the server returns 304 Not Modified (no body), so most
 *    weekly runs transfer ~200 bytes instead of ~145 KB.
 *
 * Patterns are stored in wp_options (never written to a PHP file), so no
 * filesystem write permission is needed on customer servers.
 *
 * GreenOrbStatistics_Bot_Detector::build_pattern() checks here first, and falls back
 * to the bundled includes/lib/MatomoBots/bots.php for brand-new installs
 * where the cron hasn't fired yet.
 *
 * The source URL can be overridden with the filter 'greenorb_statistics_bot_list_url'
 * — use this to point at your own endpoint as your user base grows.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_Bot_List_Updater {

    const OPTION_PATTERNS = 'greenorb_statistics_bot_patterns';
    const OPTION_DATE     = 'greenorb_statistics_bot_patterns_date';
    const OPTION_COUNT    = 'greenorb_statistics_bot_patterns_count';
    const OPTION_ETAG     = 'greenorb_statistics_bot_patterns_etag';
    const CRON_HOOK       = 'greenorb_statistics_refresh_bot_list';

    /**
     * Opt-in switch for the weekly fetch. OFF by default.
     *
     * WordPress.org guideline 7/9: a plugin may not contact a third party on a
     * schedule the site owner never asked for. Activation therefore schedules
     * nothing; the bundled includes/lib/MatomoBots/bots.php keeps detection
     * working, and the owner can either turn this on or click "Refresh now"
     * whenever they want a newer list.
     */
    const OPTION_AUTO     = 'greenorb_statistics_bot_list_auto_update';

    /**
     * jsDelivr CDN mirror of matomo-org/device-detector.
     * jsDelivr is purpose-built for serving open-source GitHub files at scale:
     * no rate limits, global PoPs, and a free tier that handles millions of
     * requests/day — unlike raw.githubusercontent.com (60 req/hour per IP).
     */
    // Fetched only when the owner ticks "Keep the bot signature list up to
    // date automatically" (off by default) or presses Refresh now. Detection
    // works without it from the bundled copy. Disclosed in readme.txt under
    // "External services", with jsDelivr's terms and privacy policy.
    const SOURCE_URL = 'https://cdn.jsdelivr.net/gh/matomo-org/device-detector@master/regexes/bots.yml'; // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent

    /**
     * Register hooks. Called from greenorb_statistics_boot() on every request.
     */
    public static function init(): void {
        add_action( self::CRON_HOOK, array( __CLASS__, 'refresh' ) );
        add_action( 'wp_ajax_greenorb_statistics_refresh_bots', array( __CLASS__, 'ajax_refresh' ) );
    }

    /**
     * Has the owner opted in to the weekly third-party fetch?
     */
    public static function is_auto_update_enabled(): bool {
        return (bool) get_option( self::OPTION_AUTO, false );
    }

    /**
     * Schedule the weekly cron — only when the owner has opted in.
     *
     * Safe to call on activation and from the settings save handler: it is a
     * no-op (and clears any stale event) while the opt-in is off, which is the
     * default.
     *
     * When enabled, the first run is placed at a random offset within the first
     * 7 days so that a large release wave doesn't produce a thundering herd of
     * requests. Subsequent runs are exactly 7 days after the previous one.
     */
    public static function schedule_cron(): void {
        if ( ! self::is_auto_update_enabled() ) {
            self::clear_cron();
            return;
        }
        if ( ! wp_next_scheduled( self::CRON_HOOK ) ) {
            // Spread first run randomly across the week (min 5 min from now).
            $jitter = wp_rand( 5 * MINUTE_IN_SECONDS, WEEK_IN_SECONDS );
            wp_schedule_event( time() + $jitter, 'weekly', self::CRON_HOOK );
        }
    }

    /**
     * Remove the cron. Call on plugin deactivation.
     */
    public static function clear_cron(): void {
        $ts = wp_next_scheduled( self::CRON_HOOK );
        if ( $ts ) {
            wp_unschedule_event( $ts, self::CRON_HOOK );
        }
    }

    /**
     * Fetch the latest bots.yml, parse it, and persist to wp_options.
     *
     * Sends If-None-Match with the stored ETag on every request. A 304 response
     * means the file hasn't changed — we skip parsing and return early, saving
     * ~145 KB of bandwidth on the typical unchanged weekly run.
     *
     * @return true|WP_Error
     */
    public static function refresh() {
        $url  = (string) apply_filters( 'greenorb_statistics_bot_list_url', self::SOURCE_URL );
        $etag = (string) get_option( self::OPTION_ETAG, '' );

        $headers = array(
            'User-Agent' => greenorb_statistics_http_user_agent(),
        );
        if ( $etag !== '' ) {
            $headers['If-None-Match'] = $etag;
        }

        $response = wp_remote_get( $url, array(
            'timeout' => 20,
            'headers' => $headers,
        ) );

        if ( is_wp_error( $response ) ) {
            GreenOrbStatistics_Error_Store::log( 'bot_list_update', $response->get_error_message() );
            return $response;
        }

        $code = wp_remote_retrieve_response_code( $response );

        // 304 Not Modified — file unchanged, nothing to do.
        if ( $code === 304 ) {
            return true;
        }

        if ( $code !== 200 ) {
            $err = new WP_Error( 'http_error', "Bot list fetch returned HTTP {$code}" );
            GreenOrbStatistics_Error_Store::log( 'bot_list_update', $err->get_error_message() );
            return $err;
        }

        $yaml     = wp_remote_retrieve_body( $response );
        $patterns = self::parse_yaml( $yaml );

        if ( empty( $patterns ) ) {
            $err = new WP_Error( 'parse_error', 'Bot list response contained no valid patterns — not updating.' );
            GreenOrbStatistics_Error_Store::log( 'bot_list_update', $err->get_error_message() );
            return $err;
        }

        // Persist new patterns and metadata.
        update_option( self::OPTION_PATTERNS, $patterns,          false );
        update_option( self::OPTION_DATE,     gmdate( 'Y-m-d' ),  false );
        update_option( self::OPTION_COUNT,    count( $patterns ),  false );

        // Store ETag for the next conditional request.
        $new_etag = wp_remote_retrieve_header( $response, 'etag' );
        if ( $new_etag !== '' ) {
            update_option( self::OPTION_ETAG, $new_etag, false );
        }

        // Flush stale bot-detection transients so the new list takes effect immediately.
        self::flush_transients();

        return true;
    }

    /**
     * AJAX handler: admin-only "Refresh now" button on the settings page.
     * Clears the stored ETag first so the request always fetches fresh content.
     */
    public static function ajax_refresh(): void {
        check_ajax_referer( 'greenorb_statistics_refresh_bots', 'nonce' );

        if ( ! current_user_can( 'manage_options' ) ) {
            wp_send_json_error( array( 'message' => 'Insufficient permissions.' ), 403 );
        }

        // Force a full re-download regardless of ETag.
        delete_option( self::OPTION_ETAG );

        $result = self::refresh();

        if ( is_wp_error( $result ) ) {
            wp_send_json_error( array( 'message' => $result->get_error_message() ) );
        }

        wp_send_json_success( array(
            'date'    => get_option( self::OPTION_DATE, '' ),
            'count'   => (int) get_option( self::OPTION_COUNT, 0 ),
            'message' => 'Bot list updated.',
        ) );
    }

    /**
     * Returns the stored pattern array, or an empty array if not yet fetched.
     * Used by GreenOrbStatistics_Bot_Detector::build_pattern() as the primary source.
     *
     * @return string[]
     */
    public static function get_patterns(): array {
        $patterns = get_option( self::OPTION_PATTERNS, array() );
        return is_array( $patterns ) ? $patterns : array();
    }

    /**
     * Returns status info for the settings page.
     *
     * @return array{date: string, count: int, next_run: string|null}
     */
    public static function get_status(): array {
        $ts       = wp_next_scheduled( self::CRON_HOOK );
        $next_run = $ts
            ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $ts ), 'Y-m-d' )
            : null;

        return array(
            'date'     => (string) get_option( self::OPTION_DATE, '' ),
            'count'    => (int) get_option( self::OPTION_COUNT, 0 ),
            'next_run' => $next_run,
        );
    }

    /**
     * Extracts `regex:` values from a Matomo bots.yml string.
     * Handles both single-quoted and double-quoted YAML string values.
     *
     * @param  string $yaml Raw YAML text.
     * @return string[]
     */
    private static function parse_yaml( string $yaml ): array {
        $patterns = array();

        // Single-quoted: - regex: 'pattern'
        preg_match_all( "/^- regex: '((?:[^'\\\\]|\\\\.)*)'/m", $yaml, $single );
        // Double-quoted: - regex: "pattern"  (used when pattern contains a single quote)
        preg_match_all( '/^- regex: "((?:[^"\\\\]|\\\\.)*)"/m', $yaml, $double );

        // Unescaping differs by quote style, and getting it wrong quietly damages
        // the patterns. In single-quoted YAML a backslash is a LITERAL character
        // and the only escape is '' for a quote — so running stripslashes() over
        // these turns Matomo's '\.' into '.', '\d' into a literal "d", and '\('
        // into a capture group. None of that fails to compile, which is why it
        // went unnoticed: the patterns simply stop matching what they were
        // written to match. In double-quoted YAML backslash escapes are real, so
        // there stripslashes() is approximately right.
        foreach ( array( $single[1], $double[1] ) as $i => $set ) {
            $is_single = ( $i === 0 );
            foreach ( $set as $p ) {
                $p = $is_single ? str_replace( "''", "'", $p ) : stripslashes( $p );
                // Drop anything that will not compile. These patterns come from a
                // file fetched over the network and are concatenated into one
                // alternation, so a single malformed entry breaks the whole regex
                // and takes user-agent bot detection down with it. Rejecting the
                // one bad line keeps the other few thousand working.
                if ( ! self::pattern_compiles( $p ) ) {
                    continue;
                }
                $patterns[] = $p;
            }
        }

        return array_values( array_unique( $patterns ) );
    }

    /**
     * True when a single Matomo pattern compiles in the same shape the detector
     * will use it (see GreenOrbStatistics_Bot_Detector::compile()).
     *
     * preg_match() does not throw on a malformed pattern — it emits a warning and
     * returns false — so the return value is the only reliable signal, and the '@'
     * stops a bad upstream line from writing to the site's error log.
     */
    private static function pattern_compiles( string $pattern ): bool {
        if ( $pattern === '' ) {
            return false;
        }
        return @preg_match( '#(?:' . $pattern . ')#i', '' ) !== false; // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- deliberate: this is the compile probe for third-party input.
    }

    /**
     * Deletes cached is_bot() transients so the fresh list takes effect
     * without waiting for the 24-hour TTL to expire.
     */
    private static function flush_transients(): void {
        global $wpdb;
        $wpdb->query(
            "DELETE FROM {$wpdb->options}
             WHERE option_name LIKE '_transient_greenorb_statistics_bd2_%'
                OR option_name LIKE '_transient_timeout_greenorb_statistics_bd2_%'"
        );
    }
}
