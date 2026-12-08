<?php
/**
 * GreenOrbStatistics_Bot_Scanner — behavioural bot flagging (flag-only).
 *
 * UA-list and headless checks only catch bots that admit to being bots. This
 * scanner catches the polite impostors: automated browsers running a real
 * Chrome that execute JS, accept cookies, rotate clean IPs and fake a
 * plausible referrer — but never behave like a reader. The tell is
 * behavioural: always the same single page, not one interaction event (no
 * scroll milestone, click, download or play), and never a real input-device
 * signal (visits.human_input — mouse move, key, wheel, pointer or touch).
 * Real readers can't help but interact, and a genuine person spares
 * themselves the moment they move the mouse or tap the screen.
 *
 * Three shapes of the same profile, recorded in visitors.bot_reason:
 *   repeat_sessions — the drip: several sessions in the window, one page.
 *   single_burst    — the burst: one session, the same page loaded many times
 *                     over. Invisible to the drip rule, which needs several
 *                     sessions before a visitor is even a candidate.
 *   wave            — the crowd: many brand-new one-hit visitors that look
 *                     alike (same country, device, browser and OS — or the
 *                     same landing page, device, browser and OS from any
 *                     mix of countries), arrive within minutes of each
 *                     other, and do nothing. Each one
 *                     alone is just a bounce; it's the group that gives them
 *                     away. A group with real readers in it is left alone, so
 *                     a post going viral is never flagged.
 *
 * Runs daily via the self-healing job runner. FLAG-ONLY by design: matching
 * visitors get visitors.suspected_bot = 1 and a badge in the reports —
 * nothing is excluded from statistics and nothing is deleted, so a false
 * positive is visible and harmless. The flag clears automatically when a
 * still-active visitor stops matching (they scrolled, clicked, or visited a
 * second page); visitors who have gone quiet keep their flag as a historical
 * label.
 *
 * The OWNER holds the verdict on a flagged visitor (visitor profile page):
 *   ✅ Not a bot — suspected_bot = 2 (human-confirmed); the badge disappears
 *      and the daily scan never re-flags this visitor.
 *   🗑 Delete    — erases everything the visitor did (visits, sessions,
 *      events, goal conversions, web vitals), rebuilds the daily/monthly
 *      rollups for the affected dates so past totals recalculate, and can
 *      optionally block the identity from future tracking.
 *
 * Blocking honesty note: blocking works for the identities the scanner can
 * flag — cookie UUIDs (until the bot clears cookies) and monthly hashes
 * (until the month rolls). A shed identity re-accumulates the same pattern
 * and gets re-flagged: the scan is the safety net, not the block.
 *
 * Thresholds (filterable):
 *   greenorb_statistics_bot_scan_window_days     — look-back window (default 30, 7–90)
 *   greenorb_statistics_bot_scan_min_sessions    — sessions needed before a visitor
 *                                            is even considered (default 5, min 2)
 *   greenorb_statistics_bot_scan_burst_min_views — views of a single page within one
 *                                            session before the burst rule
 *                                            fires (default 10, min 3)
 *   greenorb_statistics_bot_wave_min_size    — look-alike one-hit visitors needed
 *                                            to make a wave (default 5, min 3)
 *   greenorb_statistics_bot_wave_gap_minutes — most minutes between one arrival
 *                                            and the next (default 60, 5–240)
 *   greenorb_statistics_bot_wave_page_gap_minutes — the same for same-page
 *                                            waves from mixed countries
 *                                            (default 15, 5–60)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare(); IN () lists are built from count-matched %s placeholder strings.

class GreenOrbStatistics_Bot_Scanner {

    /** Upper bound on candidates examined per run — keeps the job O(small). */
    const MAX_CANDIDATES = 500;

    /** visitors.suspected_bot states. */
    const STATE_CLEAN   = 0;
    const STATE_FLAGGED = 1;
    const STATE_HUMAN   = 2; // owner clicked "Not a bot" — never re-flagged

    /**
     * visitors.bot_reason — which rule fired. Stored so the reports can show
     * the owner the actual receipt ("26 views of one page in one sitting")
     * instead of a bare badge.
     */
    const REASON_SESSIONS = 'repeat_sessions'; // many sessions, one page
    const REASON_BURST    = 'single_burst';    // one session, many views of one page
    // Set at hit time by the data-centre check (flag mode), not by scan():
    // the visit came from a cloud or hosting company's network.
    const REASON_DATA_CENTRE = 'data_centre';
    const REASON_WAVE        = 'wave';         // one of a group of look-alike one-hit visitors

    /** Most sessions the wave pass reads per run (newest first). */
    const WAVE_MAX_SESSIONS = 20000;

    /** Look-back for the wave pass. The scan runs daily, so 3 days overlaps runs safely. */
    const WAVE_LOOKBACK_DAYS = 3;

    /** Option holding identities blocked from future tracking (bot cleanup). */
    const BLOCKED_OPTION = 'greenorb_statistics_blocked_visitors';

    /** Cap on the blocklist so the option can't grow unbounded. */
    const BLOCKED_MAX = 500;

    /** Hook the owner-verdict admin-post actions and their result notices. */
    public static function register(): void {
        add_action( 'admin_post_greenorb_statistics_bot_human',  array( __CLASS__, 'handle_mark_human' ) );
        add_action( 'admin_post_greenorb_statistics_bot_delete', array( __CLASS__, 'handle_delete_visitor' ) );
        add_action( 'admin_post_greenorb_statistics_dc_delete',  array( __CLASS__, 'handle_delete_data_centre' ) );
        add_action( 'admin_post_greenorb_statistics_wave_delete', array( __CLASS__, 'handle_delete_wave' ) );
        add_action( 'admin_notices',                       array( __CLASS__, 'maybe_render_notice' ) );
    }

    /**
     * Daily scan: flag matching visitors, clear the flag on active visitors
     * that no longer match.
     *
     * Two passes, same three behavioural tells (one page, no engagement event,
     * no input signal), different shapes:
     *   1. REASON_SESSIONS — spread thin: >= $min_sessions sessions in the window.
     *   2. REASON_BURST    — concentrated: >= $min_burst views of one page inside
     *                        a SINGLE session. The drip bot returns daily; the
     *                        burst bot hits once and leaves, and pass 1 can
     *                        never see it because it needs several sessions.
     */
    public static function scan(): void {
        global $wpdb;

        $days = (int) apply_filters( 'greenorb_statistics_bot_scan_window_days', 30 );
        $days = max( 7, min( 90, $days ) );

        $min_sessions = (int) apply_filters( 'greenorb_statistics_bot_scan_min_sessions', 5 );
        $min_sessions = max( 2, $min_sessions );

        $min_burst = (int) apply_filters( 'greenorb_statistics_bot_scan_burst_min_views', 10 );
        $min_burst = max( 3, $min_burst );

        // Stored datetimes are site-local (current_time), so the cutoff is too.
        $since = gmdate( 'Y-m-d H:i:s', current_time( 'timestamp' ) - $days * DAY_IN_SECONDS );

        $sessions = GreenOrbStatistics_Database::sessions_table();
        $visits   = GreenOrbStatistics_Database::visits_table();
        $events   = GreenOrbStatistics_Database::events_table();

        // ── Candidates: visitors with enough sessions in the window ──────
        $candidates = $wpdb->get_col( $wpdb->prepare(
            "SELECT visitor_hash
             FROM {$sessions}
             WHERE started_at >= %s
               AND visitor_hash != 'migrated'
             GROUP BY visitor_hash
             HAVING COUNT(*) >= %d
             LIMIT %d",
            $since, $min_sessions, self::MAX_CANDIDATES
        ) );
        if ( ! is_array( $candidates ) ) {
            $candidates = array();
        }

        $flag  = array(); // visitor_hash => reason (matches the automation profile)
        $clear = array(); // visitor_hash => true (examined and NOT matching)

        // human_input (DB v28) may be absent on installs mid-upgrade; select it
        // defensively so the scan still runs (treating it as 0 = no signal).
        $has_human_col = in_array( 'human_input', (array) $wpdb->get_col( "SHOW COLUMNS FROM {$visits}", 0 ), true );
        $human_expr    = $has_human_col ? 'MAX(human_input)' : '0';

        // ── Pass 1: the drip — many sessions, always one page ────────────
        foreach ( $candidates as $hash ) {
            $row = $wpdb->get_row( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "SELECT COUNT(DISTINCT CONCAT(post_id, '#', page_type)) AS unique_pages,
                        {$human_expr}                                   AS human_input
                 FROM {$visits}
                 WHERE visitor_hash = %s AND visited_at >= %s",
                $hash, $since
            ) );
            $unique_pages = (int) ( $row->unique_pages ?? 0 );
            $human_input  = (int) ( $row->human_input ?? 0 );

            $event_count = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(*)
                 FROM {$events}
                 WHERE visitor_hash = %s AND occurred_at >= %s",
                $hash, $since
            ) );

            // Flag only automation-shaped visitors: one page, no engagement
            // events, AND no real input-device signal ever seen. A visitor who
            // moved the mouse, typed, or tapped is a person — spared regardless.
            if ( $unique_pages === 1 && $event_count === 0 && $human_input === 0 ) {
                $flag[ $hash ] = self::REASON_SESSIONS;
            } else {
                $clear[ $hash ] = true;
            }
        }

        // ── Pass 2: the burst — one session, the same page over and over ──
        // Skipped entirely unless the input signal demonstrably works on this
        // site: human_input defaults to 0, so on an install where the tracker
        // JS never lands (aggressive optimiser, strict consent mode) or whose
        // rows predate v2.28, every visitor would look like automation. A
        // 10-view threshold is far easier to trip than five separate sessions,
        // so this pass needs the proof that pass 1 gets from its session count.
        $budget = max( 0, self::MAX_CANDIDATES - count( $candidates ) );

        if ( $budget > 0 && $has_human_col && self::input_signal_alive( $since ) ) {
            $bursts = $wpdb->get_results( $wpdb->prepare(
                "SELECT session_token, visitor_hash
                 FROM {$sessions}
                 WHERE started_at >= %s
                   AND visitor_hash != 'migrated'
                   AND session_token != ''
                   AND page_count >= %d
                 ORDER BY started_at DESC
                 LIMIT %d",
                $since, $min_burst, $budget
            ) );

            foreach ( (array) $bursts as $burst ) {
                $hash  = (string) $burst->visitor_hash;
                $token = (string) $burst->session_token;

                // Already flagged, or pass 1 examined this visitor and found a
                // person (they interacted somewhere in the window) — either way
                // there is nothing for this pass to add. Don't second-guess it:
                // a real input signal anywhere means the burst is a human's
                // reload loop, not a scraper.
                if ( isset( $flag[ $hash ] ) || isset( $clear[ $hash ] ) ) {
                    continue;
                }

                $row = $wpdb->get_row( $wpdb->prepare(
                    "SELECT COUNT(*)                                        AS views,
                            COUNT(DISTINCT CONCAT(post_id, '#', page_type)) AS unique_pages,
                            MAX(human_input)                                AS human_input
                     FROM {$visits}
                     WHERE session_id = %s",
                    $token
                ) );
                // Count the visits themselves rather than trusting sessions.page_count,
                // which is maintained incrementally and can drift.
                $views        = (int) ( $row->views ?? 0 );
                $unique_pages = (int) ( $row->unique_pages ?? 0 );
                $human_input  = (int) ( $row->human_input ?? 0 );

                // Positive evidence of a person — several pages in the sitting,
                // or a real input device — clears an existing flag rather than
                // merely failing to add one, so a burst-flagged identity that
                // comes back and behaves like a reader is let go.
                if ( $unique_pages > 1 || $human_input !== 0 ) {
                    $clear[ $hash ] = true;
                    continue;
                }

                // Too few views to judge (sessions.page_count can drift ahead of
                // the visit rows): inconclusive, so neither flag nor clear.
                if ( $views < $min_burst ) {
                    continue;
                }

                // Engagement events are counted per visitor over the window, not
                // per session: anyone who scrolled, clicked, downloaded or played
                // anything at all is a reader, and one such event anywhere is
                // enough to spare them.
                $event_count = (int) $wpdb->get_var( $wpdb->prepare(
                    "SELECT COUNT(*)
                     FROM {$events}
                     WHERE visitor_hash = %s AND occurred_at >= %s",
                    $hash, $since
                ) );
                if ( $event_count > 0 ) {
                    $clear[ $hash ] = true;
                    continue;
                }

                $flag[ $hash ] = self::REASON_BURST;
            }
        }

        // ── Pass 3: the wave — a crowd of look-alike one-hit visitors ─────
        // Same safety gate as the burst pass: without proof that the input
        // signal lands on this site, every visitor would look like it did nothing.
        $wave_clear = array();
        if ( $has_human_col && self::input_signal_alive( $since ) ) {
            list( $wave_flag, $wave_clear ) = self::find_waves();
            foreach ( $wave_flag as $hash => $unused ) {
                // An earlier pass's verdict stands: a drip/burst flag keeps its
                // reason, and a visitor pass 1 or 2 found to be a person is spared.
                if ( ! isset( $flag[ $hash ] ) && ! isset( $clear[ $hash ] ) ) {
                    $flag[ $hash ] = self::REASON_WAVE;
                }
            }
        }

        // A visitor flagged by any pass must never be cleared by another:
        // without this, whoever writes last wins and the flag flickers.
        $clear      = array_diff_key( $clear, $flag );
        $wave_clear = array_diff_key( $wave_clear, $flag );

        // ── Apply. Only candidates are ever cleared: a flagged visitor that
        //    has gone quiet keeps the flag as a historical label. ──────────
        foreach ( array( self::REASON_SESSIONS, self::REASON_BURST, self::REASON_WAVE ) as $reason ) {
            self::set_flag( array_keys( $flag, $reason, true ), self::STATE_FLAGGED, $reason );
        }
        self::set_flag( array_keys( $clear ), self::STATE_CLEAN, null );
        self::clear_reason( array_keys( $wave_clear ), self::REASON_WAVE );
    }

    /**
     * The wave pass. Reads the last WAVE_LOOKBACK_DAYS of sessions and groups
     * the "dead" ones — a brand-new visitor's only session, one page, no
     * referrer or campaign, no time on page, no input, no interaction event —
     * by country, device, browser and OS. Inside a group, arrivals no more than
     * the gap apart chain into a wave. A wave of at least the minimum size is
     * flagged, unless real readers with the same profile arrived during it:
     * if more than 1 in 5 of the sessions in that span did something, the
     * crowd is people (a post going viral) and nobody in it is flagged.
     *
     * Visitors with no country are never grouped by country: without it the
     * profile is too broad to call a crowd.
     *
     * A second grouping catches crowds spread across many countries (a
     * multi-location tester, or a bot farm rotating proxies abroad): same
     * landing page, device, browser and OS, any country, with a tighter gap
     * (default 15 minutes). The same 1-in-5 rule protects it, and here the
     * live sessions counted are real readers of that very page — so a link
     * shared in a chat or newsletter, where some readers always scroll or
     * tap, is never flagged.
     *
     * @return array{0: array<string, true>, 1: array<string, true>}
     *         [ hashes to flag, wave-flagged hashes that have since done something ]
     */
    private static function find_waves(): array {
        global $wpdb;

        $min_size = max( 3, (int) apply_filters( 'greenorb_statistics_bot_wave_min_size', 5 ) );
        $gap      = (int) apply_filters( 'greenorb_statistics_bot_wave_gap_minutes', 60 );
        $gap      = max( 5, min( 240, $gap ) ) * MINUTE_IN_SECONDS;
        $page_gap = (int) apply_filters( 'greenorb_statistics_bot_wave_page_gap_minutes', 15 );
        $page_gap = max( 5, min( 60, $page_gap ) ) * MINUTE_IN_SECONDS;

        $now      = current_time( 'timestamp' );
        $since    = gmdate( 'Y-m-d H:i:s', $now - self::WAVE_LOOKBACK_DAYS * DAY_IN_SECONDS );
        $sessions = GreenOrbStatistics_Database::sessions_table();
        $visits   = GreenOrbStatistics_Database::visits_table();
        $events   = GreenOrbStatistics_Database::events_table();
        $visitors = GreenOrbStatistics_Database::visitors_table();

        // One row per session with its own activity rolled up. Events link by
        // sessions.id or by visit; both are bounded by the session's start so
        // a reused id can't pick up an older session's events. Sessions still
        // open could yet show activity, so only those quiet for 30+ minutes
        // count as dead; open ones still count as live in the 1-in-5 check.
        $rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT s.visitor_hash,
                    UNIX_TIMESTAMP(s.started_at)                          AS t,
                    CONCAT_WS('|', s.country_code, s.device_type, s.browser, s.os_name) AS k,
                    s.country_code,
                    CONCAT_WS('|', s.device_type, s.browser, s.os_name) AS dk,
                    COALESCE(s.entry_url, '')                             AS entry_url,
                    vis.first_seen,
                    vis.suspected_bot,
                    vis.bot_reason,
                    COALESCE(s.referrer_id, 0)                            AS referrer_id,
                    COALESCE(s.utm_source, '')                            AS utm_source,
                    s.last_seen_at,
                    ( SELECT COUNT(*) FROM {$visits} v WHERE v.session_id = s.session_token ) AS views,
                    ( SELECT COUNT(*) FROM {$visits} v WHERE v.session_id = s.session_token
                         AND ( v.human_input = 1 OR v.duration_seconds > 0 ) )           AS active_views,
                    ( SELECT COUNT(*) FROM {$events} e WHERE e.session_id = s.id
                         AND e.occurred_at >= s.started_at )
                  + ( SELECT COUNT(*) FROM {$events} e JOIN {$visits} v ON v.id = e.visit_id
                         WHERE v.session_id = s.session_token
                           AND e.occurred_at >= s.started_at )                      AS event_count
             FROM {$sessions} s
             LEFT JOIN {$visitors} vis ON vis.visitor_hash = s.visitor_hash
             WHERE s.started_at >= %s
               AND s.visitor_hash != 'migrated'
               AND s.session_token != ''
             ORDER BY s.started_at DESC
             LIMIT %d",
            $since, self::WAVE_MAX_SESSIONS
        ) );
        $rows = is_array( $rows ) ? $rows : array();

        // A visitor with more than one session in the look-back isn't a one-hit visitor.
        $per_visitor = array_count_values( array_map( function ( $r ) { return (string) $r->visitor_hash; }, $rows ) );
        $quiet_since = gmdate( 'Y-m-d H:i:s', $now - 30 * MINUTE_IN_SECONDS );

        $groups      = array(); // key => list of [ t, hash|null ] (hash null = live session)
        $page_groups = array(); // landing page + device key => same shape, any country
        $wave_clear = array();
        $flagged    = array(); // already flagged: counts towards a wave, keeps its own reason
        foreach ( $rows as $r ) {
            $hash = (string) $r->visitor_hash;
            $live = (int) $r->views > 1 || (int) $r->active_views > 0 || (int) $r->event_count > 0;

            // A wave-flagged visitor who has since done something is let go.
            if ( $live && (int) $r->suspected_bot === self::STATE_FLAGGED && $r->bot_reason === self::REASON_WAVE ) {
                $wave_clear[ $hash ] = true;
            }
            $dead = ! $live
                && (int) $r->views === 1
                && (int) $r->referrer_id === 0
                && (string) $r->utm_source === ''
                && $per_visitor[ $hash ] === 1
                && (string) $r->first_seen >= $since          // brand new, not a returning reader
                && (string) $r->last_seen_at <= $quiet_since
                && (int) $r->suspected_bot !== self::STATE_HUMAN;

            if ( $dead && (int) $r->suspected_bot === self::STATE_FLAGGED ) {
                $flagged[ $hash ] = true;
            }
            $member = array( (int) $r->t, $dead ? $hash : null );
            if ( (string) $r->country_code !== '' ) {
                $groups[ (string) $r->k ][] = $member;
            }
            $page = self::wave_page_key( (string) $r->entry_url );
            if ( $page !== '' ) {
                $page_groups[ $page . '|' . (string) $r->dk ][] = $member;
            }
        }

        $flag = self::chain_waves( $groups, $gap, $min_size )
              + self::chain_waves( $page_groups, $page_gap, $min_size );

        return array( array_diff_key( $flag, $flagged ), $wave_clear );
    }

    /**
     * Landing-page part of the same-page wave key: path only, no query or
     * fragment, lower case, no trailing slash. '' when there is no usable page.
     */
    private static function wave_page_key( string $url ): string {
        if ( $url === '' ) {
            return '';
        }
        $path = wp_parse_url( $url, PHP_URL_PATH );
        if ( ! is_string( $path ) ) {
            $path = '';
        }
        $path = rtrim( strtolower( $path ), '/' );
        return $path === '' ? '/' : $path;
    }

    /**
     * Chain each group's dead arrivals into waves and return who to flag.
     *
     * @param  array<string, array<int, array{0: int, 1: string|null}>> $groups
     * @param  int $gap      Most seconds between one arrival and the next.
     * @param  int $min_size Smallest wave.
     * @return array<string, true>
     */
    private static function chain_waves( array $groups, int $gap, int $min_size ): array {
        $flag = array();
        foreach ( $groups as $members ) {
            usort( $members, function ( $a, $b ) { return $a[0] <=> $b[0]; } );

            // Chain the dead arrivals; live ones in between don't break a chain
            // but count against it.
            $chain = array();
            $live  = 0;
            $last  = null;
            foreach ( $members as $m ) {
                list( $t, $hash ) = $m;
                if ( $last !== null && $t - $last > $gap ) {
                    $flag  = $flag + self::wave_verdict( $chain, $live, $min_size );
                    $chain = array();
                    $live  = 0;
                    $last  = null;
                }
                if ( $hash === null ) {
                    if ( ! empty( $chain ) ) {
                        $live++;
                    }
                    continue;
                }
                $chain[] = $hash;
                $last    = $t;
            }
            $flag = $flag + self::wave_verdict( $chain, $live, $min_size );
        }
        return $flag;
    }

    /**
     * Is a finished chain a wave? Big enough, and no more than 1 in 5 of the
     * sessions in its span did anything.
     *
     * @param  string[] $chain    Hashes of the dead arrivals in the chain.
     * @param  int      $live     Live sessions with the same profile in its span.
     * @param  int      $min_size Smallest wave.
     * @return array<string, true> Hashes to flag (empty when it isn't a wave).
     */
    private static function wave_verdict( array $chain, int $live, int $min_size ): array {
        if ( count( $chain ) < $min_size || $live * 5 > count( $chain ) + $live ) {
            return array();
        }
        return array_fill_keys( $chain, true );
    }

    /**
     * Clear the flag on visitors still flagged for one particular reason.
     *
     * @param string[] $hashes Visitor hashes.
     * @param string   $reason REASON_* constant the flag must still carry.
     */
    private static function clear_reason( array $hashes, string $reason ): void {
        if ( empty( $hashes ) || ! self::has_reason_col() ) {
            return;
        }
        global $wpdb;
        $visitors = GreenOrbStatistics_Database::visitors_table();
        foreach ( array_chunk( $hashes, 100 ) as $chunk ) {
            $placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );
            $wpdb->query( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "UPDATE {$visitors} SET suspected_bot = %d, bot_reason = NULL
                 WHERE visitor_hash IN ({$placeholders}) AND suspected_bot = %d AND bot_reason = %s",
                ...array_merge( array( self::STATE_CLEAN ), $chunk, array( self::STATE_FLAGGED, $reason ) )
            ) );
        }
    }

    /**
     * Does the input signal actually work on this site? One indexed probe for
     * any visit in the window that recorded a real input device. Fails safe:
     * no proof the signal lands → the burst pass doesn't run, so a site whose
     * tracker JS is blocked can't be mass-flagged.
     */
    private static function input_signal_alive( string $since ): bool {
        global $wpdb;
        $visits = GreenOrbStatistics_Database::visits_table();

        return (bool) $wpdb->get_var( $wpdb->prepare(
            "SELECT 1 FROM {$visits}
             WHERE human_input = 1 AND visited_at >= %s
             LIMIT 1",
            $since
        ) );
    }

    /**
     * Human-readable labels for visitors.bot_reason — 'short' for badges and
     * table cells, 'long' for tooltips and the owner-verdict panel.
     *
     * @return array<string, array{short: string, long: string}>
     */
    public static function reason_labels(): array {
        return array(
            self::REASON_SESSIONS => array(
                'short' => 'Repeat single-page sessions',
                'long'  => 'Came back across several sessions, always to the same single page, and never produced an interaction event (scroll, click, download or play) or a real input signal.',
            ),
            self::REASON_BURST => array(
                'short' => 'Single-sitting burst',
                'long'  => 'Loaded the same single page many times in one sitting, with no interaction event (scroll, click, download or play) and no real input signal.',
            ),
            self::REASON_WAVE => array(
                'short' => 'Bot wave',
                'long'  => 'One of a group of brand-new visitors on the same device and browser, arriving minutes apart, either from the same country or all landing on the same page from different countries. Each viewed one page with no referrer, no time on page, no input and no interaction, and nobody in the group did anything.',
            ),
            self::REASON_DATA_CENTRE => array(
                'short' => 'Data-centre network',
                'long'  => 'Visited from a cloud or hosting company\'s network, where automated traffic usually runs. A real person using a VPN can look the same, so check before deleting.',
            ),
        );
    }

    /**
     * One label for a stored reason. Falls back to a generic phrase for rows
     * flagged before the reason was recorded (DB v30) or by a filtered rule.
     *
     * @param  string|null $reason Stored visitors.bot_reason.
     * @param  string      $part   'short' or 'long'.
     */
    public static function reason_label( ?string $reason, string $part = 'short' ): string {
        $labels = self::reason_labels();
        if ( $reason !== null && isset( $labels[ $reason ][ $part ] ) ) {
            return $labels[ $reason ][ $part ];
        }
        return $part === 'long'
            ? 'Matched the daily behaviour scan: a single page, no interaction events and no real input signal.'
            : 'Behaviour scan';
    }

    /**
     * How many visitors are currently flagged as suspected bots/automation
     * (STATE_FLAGGED). Human-confirmed and clean visitors are excluded.
     *
     * @return int
     */
    public static function flagged_count(): int {
        global $wpdb;
        $visitors = GreenOrbStatistics_Database::visitors_table();
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$visitors} WHERE suspected_bot = %d",
            self::STATE_FLAGGED
        ) );
    }

    /**
     * Batch-update visitors.suspected_bot (and bot_reason) for a list of hashes.
     * Human-confirmed visitors (STATE_HUMAN, the owner's "Not a bot" verdict)
     * are never touched.
     *
     * Unlike the pre-v30 version this does NOT skip rows already holding the
     * target state: a visitor can stay flagged while the rule that caught them
     * changes, and that reason still has to be written. At <= MAX_CANDIDATES
     * rows a day the redundant writes are free.
     *
     * @param string[]    $hashes Visitor hashes to update.
     * @param int         $value  STATE_CLEAN or STATE_FLAGGED.
     * @param string|null $reason REASON_* constant, or null to clear it.
     */
    private static function set_flag( array $hashes, int $value, ?string $reason = null ): void {
        if ( empty( $hashes ) ) {
            return;
        }
        global $wpdb;
        $visitors = GreenOrbStatistics_Database::visitors_table();

        // bot_reason (DB v30) may be absent on installs mid-upgrade. Drop it
        // from the SET clause rather than letting the whole UPDATE fail, which
        // would silently stop the flag itself from being written.
        $has_reason = self::has_reason_col();

        foreach ( array_chunk( $hashes, 100 ) as $chunk ) {
            $placeholders = implode( ',', array_fill( 0, count( $chunk ), '%s' ) );

            if ( ! $has_reason ) {
                $set  = 'suspected_bot = %d';
                $args = array_merge( array( $value ), $chunk, array( self::STATE_HUMAN ) );
            } elseif ( $reason === null ) {
                $set  = 'suspected_bot = %d, bot_reason = NULL';
                $args = array_merge( array( $value ), $chunk, array( self::STATE_HUMAN ) );
                // Clearing: only flags this scan owns. A data-centre flag is a fact
                // about the visitor's network, not a behaviour verdict, so a visitor
                // who merely fails the behaviour rules (several pages, say) must not
                // lose it. The owner's "Not a bot" still clears everything.
                $own   = array( self::REASON_SESSIONS, self::REASON_BURST );
                $args  = array_merge( $args, $own );
            } else {
                $set  = 'suspected_bot = %d, bot_reason = %s';
                $args = array_merge( array( $value, $reason ), $chunk, array( self::STATE_HUMAN ) );
            }

            $own_only = ( $has_reason && $reason === null ) ? 'AND ( bot_reason IS NULL OR bot_reason IN (%s, %s) )' : '';

            $wpdb->query( $wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
                "UPDATE {$visitors}
                 SET {$set}
                 WHERE visitor_hash IN ({$placeholders})
                   AND suspected_bot != %d
                   {$own_only}",
                ...$args
            ) );
        }
    }

    /**
     * Flag one visitor at hit time with a reason that isn't a behaviour verdict
     * (REASON_DATA_CENTRE). Only a CLEAN visitor is changed: one already flagged
     * keeps its existing reason, and one the owner marked "Not a bot" is never
     * touched.
     *
     * @param string $hash   Visitor hash.
     * @param string $reason REASON_* constant.
     */
    public static function flag_visitor( string $hash, string $reason ): void {
        global $wpdb;
        $visitors = GreenOrbStatistics_Database::visitors_table();
        $set      = self::has_reason_col() ? 'suspected_bot = %d, bot_reason = %s' : 'suspected_bot = %d';
        $args     = self::has_reason_col() ? array( self::STATE_FLAGGED, $reason ) : array( self::STATE_FLAGGED );
        $wpdb->query( $wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            "UPDATE {$visitors} SET {$set} WHERE visitor_hash = %s AND suspected_bot = %d",
            ...array_merge( $args, array( $hash, self::STATE_CLEAN ) )
        ) );
    }

    /**
     * Whether visitors.bot_reason exists, resolved once per request.
     */
    private static function has_reason_col(): bool {
        static $has = null;
        if ( $has === null ) {
            global $wpdb;
            $visitors = GreenOrbStatistics_Database::visitors_table();
            $has = in_array( 'bot_reason', (array) $wpdb->get_col( "SHOW COLUMNS FROM {$visitors}", 0 ), true );
        }
        return $has;
    }

    // ── Owner verdicts ─────────────────────────────────────────────────────

    /**
     * "✅ Not a bot" — clear the badge and exempt this visitor from every
     * future scan (STATE_HUMAN is never overwritten by set_flag()).
     */
    public static function handle_mark_human(): void {
        $hash = self::verify_action();

        global $wpdb;
        $data    = array( 'suspected_bot' => self::STATE_HUMAN );
        $formats = array( '%d' );
        if ( self::has_reason_col() ) {
            $data['bot_reason'] = null; // the verdict is in; the receipt is moot
            $formats[]          = '%s';
        }
        $wpdb->update(
            GreenOrbStatistics_Database::visitors_table(),
            $data,
            array( 'visitor_hash' => $hash ),
            $formats,
            array( '%s' )
        );

        $back = wp_get_referer();
        if ( ! $back ) {
            $back = add_query_arg( array( 'page' => 'greenorb-visitors' ), admin_url( 'admin.php' ) );
        }
        wp_safe_redirect( add_query_arg( 'greenorb_bot_msg', 'human', $back ) );
        exit;
    }

    /**
     * "🗑 Delete this visitor's data" — erase everything they did, rebuild the
     * rollups for the affected dates, and optionally block the identity.
     */
    public static function handle_delete_visitor(): void {
        $hash  = self::verify_action();
        $block = ! empty( $_POST['block_future'] ); // phpcs:ignore WordPress.Security.NonceVerification.Missing -- verified in verify_action()

        $result = self::delete_visitor_data( $hash, $block );

        wp_safe_redirect( add_query_arg(
            array(
                'page'        => 'greenorb-visitors',
                'greenorb_bot_msg' => 'deleted',
                'greenorb_erased'  => (int) $result['visits'],
                'greenorb_blocked' => $block ? 1 : 0,
            ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    /**
     * Shared guard for both admin-post actions: capability, nonce, and a
     * plausible visitor hash (64-char hex or UUID). Returns the hash.
     */
    private static function verify_action(): string {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'greenorb_statistics_bot_action' );

        $hash = isset( $_POST['visitor'] ) ? sanitize_text_field( wp_unslash( $_POST['visitor'] ) ) : '';
        if ( ! preg_match( '/^[0-9a-f-]{8,64}$/i', $hash ) ) {
            wp_die( 'Invalid visitor identifier.' );
        }
        return $hash;
    }

    /**
     * Erase a visitor's raw data and make the past totals honest again:
     *
     *   1. Note which dates and months their visits touched.
     *   2. Erase visits, sessions, events, goal conversions, web vitals and
     *      WooCommerce funnel events for the hash (GreenOrbStatistics_GDPR).
     *   3. Rebuild the daily summary rows for each affected date — raw data
     *      for those dates still exists (this visitor's rows just proved it),
     *      so the rebuild is exact.
     *   4. Rebuild the monthly unique-visitor rollup for affected months that
     *      lie fully inside the raw-retention window. A month already partly
     *      pruned is left untouched: rebuilding it from partial raw data
     *      would undercount real visitors, which is worse than remembering
     *      one bot.
     *   5. Optionally block the identity from all future tracking.
     *
     * @param  string $hash  Visitor hash (UUID or privacy hash).
     * @param  bool   $block Also block the identity from future tracking.
     * @return array{visits:int, dates:int}
     */
    public static function delete_visitor_data( string $hash, bool $block ): array {
        return self::delete_visitors_data( array( $hash ), $block );
    }

    /**
     * delete_visitor_data() for many visitors at once. The rollups are
     * rebuilt once for the union of affected dates, not once per visitor.
     *
     * @param  string[] $hashes Visitor hashes (UUID or privacy hash).
     * @param  bool     $block  Also block the identities from future tracking.
     * @return array{visits:int, dates:int}
     */
    public static function delete_visitors_data( array $hashes, bool $block ): array {
        global $wpdb;
        $visits = GreenOrbStatistics_Database::visits_table();
        $hashes = array_values( array_unique( array_filter( array_map( 'strval', $hashes ) ) ) );
        if ( empty( $hashes ) ) {
            return array( 'visits' => 0, 'dates' => 0 );
        }

        // 1. Affected dates (before anything is deleted).
        $dates = array();
        foreach ( array_chunk( $hashes, 100 ) as $batch ) {
            $placeholders = implode( ',', array_fill( 0, count( $batch ), '%s' ) );
            // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
            $col = $wpdb->get_col( $wpdb->prepare( "SELECT DISTINCT DATE(visited_at) FROM {$visits} WHERE visitor_hash IN ({$placeholders})", $batch ) );
            $dates = array_merge( $dates, is_array( $col ) ? $col : array() );
        }
        $dates = array_values( array_unique( $dates ) );

        // 2. Erase across every visitor-linked table.
        $erased = 0;
        foreach ( $hashes as $hash ) {
            $erased += GreenOrbStatistics_GDPR::erase_visitor_hash( $hash );
        }

        // 3. Daily rollups: exact rebuild for each touched date. The rebuild
        //    is upsert-only, so each date's rows are cleared first — a post
        //    whose only views that day were the bot's would otherwise keep
        //    its stale totals. Raw data for these dates still exists (this
        //    visitor's rows just proved it), so the re-insert is complete.
        $summary = GreenOrbStatistics_Database::summary_table();
        foreach ( $dates as $date ) {
            $wpdb->query( $wpdb->prepare( "DELETE FROM {$summary} WHERE summary_date = %s", $date ) );
            GreenOrbStatistics_Database::rebuild_summary_for_date( $date );
        }

        // 4. Monthly uniques: rebuild only months fully covered by raw data
        //    (same delete-first reasoning — the rebuild upserts).
        if ( ! empty( $dates ) ) {
            sort( $dates );
            $retention  = (int) get_option( 'greenorb_statistics_retention_days', 365 );
            $cutoff     = gmdate( 'Y-m-d', current_time( 'timestamp' ) - $retention * DAY_IN_SECONDS );
            $safe_month = substr( $cutoff, 8, 2 ) === '01'
                ? substr( $cutoff, 0, 7 )                                              // cutoff on the 1st: its month is complete
                : gmdate( 'Y-m', (int) strtotime( substr( $cutoff, 0, 7 ) . '-01 +1 month' ) ); // else: first complete month is the next one
            $from_month = max( substr( $dates[0], 0, 7 ), $safe_month );
            $to_month   = substr( end( $dates ), 0, 7 );
            if ( $from_month <= $to_month ) {
                $vsum = GreenOrbStatistics_Database::visitor_summary_table();
                $wpdb->query( $wpdb->prepare(
                    "DELETE FROM {$vsum} WHERE summary_month BETWEEN %s AND %s",
                    $from_month . '-01', $to_month . '-01'
                ) );
                GreenOrbStatistics_Database::rebuild_visitor_summary_for_range( $from_month . '-01', $to_month . '-01' );
            }
        }

        // 5. Optional block.
        if ( $block ) {
            foreach ( $hashes as $hash ) {
                self::block_visitor( $hash );
            }
        }

        return array( 'visits' => $erased, 'dates' => count( $dates ) );
    }

    // ── Bulk clean-up: data-centre and bot-wave visitors ───────────────────

    /** Visitors deleted per click; the notice offers another click for the rest. */
    const DC_DELETE_BATCH = 500;

    /**
     * How many visitors are flagged for coming from a data-centre network.
     * "Not a bot" visitors (STATE_HUMAN) are never counted.
     */
    public static function data_centre_count(): int {
        return self::reason_count( self::REASON_DATA_CENTRE );
    }

    /**
     * How many visitors are flagged as part of a bot wave.
     * "Not a bot" visitors (STATE_HUMAN) are never counted.
     */
    public static function wave_count(): int {
        return self::reason_count( self::REASON_WAVE );
    }

    /** Visitors currently flagged for one REASON_* (never STATE_HUMAN ones). */
    private static function reason_count( string $reason ): int {
        global $wpdb;
        if ( ! self::has_reason_col() ) {
            return 0;
        }
        $visitors = GreenOrbStatistics_Database::visitors_table();
        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(*) FROM {$visitors} WHERE suspected_bot = %d AND bot_reason = %s",
            self::STATE_FLAGGED, $reason
        ) );
    }

    /**
     * Erase up to DC_DELETE_BATCH visitors still flagged for one reason,
     * through delete_visitors_data() so the daily totals are rebuilt too.
     * No identity block: these bots arrive with a fresh identity every time.
     *
     * @return array{0: int, 1: int} [ visitors deleted, visit records erased ]
     */
    private static function delete_flagged_by_reason( string $reason ): array {
        if ( ! self::has_reason_col() ) {
            return array( 0, 0 );
        }
        global $wpdb;
        $visitors = GreenOrbStatistics_Database::visitors_table();
        $hashes   = $wpdb->get_col( $wpdb->prepare(
            "SELECT visitor_hash FROM {$visitors} WHERE suspected_bot = %d AND bot_reason = %s LIMIT %d",
            self::STATE_FLAGGED, $reason, self::DC_DELETE_BATCH
        ) );
        $hashes = is_array( $hashes ) ? $hashes : array();
        if ( empty( $hashes ) ) {
            return array( 0, 0 );
        }
        $result = self::delete_visitors_data( $hashes, false );
        return array( count( $hashes ), (int) $result['visits'] );
    }

    /**
     * "🗑 Delete all data-centre visitors" on the Bot Filtering page. Erases
     * every visitor still flagged REASON_DATA_CENTRE (up to DC_DELETE_BATCH)
     * through delete_visitors_data(), so the daily totals are rebuilt too.
     * No identity block: these bots arrive with a fresh identity every time.
     */
    public static function handle_delete_data_centre(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'greenorb_statistics_dc_delete' );

        list( $deleted, $visits ) = self::delete_flagged_by_reason( self::REASON_DATA_CENTRE );

        wp_safe_redirect( add_query_arg(
            array(
                'page'              => 'greenorb-bot-filtering',
                'greenorb_bot_msg'  => 'dc_deleted',
                'greenorb_deleted'  => $deleted,
                'greenorb_erased'   => $visits,
                'greenorb_left'     => self::data_centre_count(),
            ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    /**
     * "🗑 Delete all bot-wave visitors" on the Bot Filtering page — the same
     * clean-up for visitors flagged REASON_WAVE.
     */
    public static function handle_delete_wave(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( 'Insufficient permissions.' );
        }
        check_admin_referer( 'greenorb_statistics_wave_delete' );

        list( $deleted, $visits ) = self::delete_flagged_by_reason( self::REASON_WAVE );

        wp_safe_redirect( add_query_arg(
            array(
                'page'              => 'greenorb-bot-filtering',
                'greenorb_bot_msg'  => 'wave_deleted',
                'greenorb_deleted'  => $deleted,
                'greenorb_erased'   => $visits,
                'greenorb_left'     => self::wave_count(),
            ),
            admin_url( 'admin.php' )
        ) );
        exit;
    }

    // ── Blocklist ──────────────────────────────────────────────────────────

    /**
     * Add an identity to the future-tracking blocklist (FIFO-capped).
     */
    public static function block_visitor( string $hash ): void {
        $list = get_option( self::BLOCKED_OPTION, array() );
        $list = is_array( $list ) ? $list : array();
        if ( in_array( $hash, $list, true ) ) {
            return;
        }
        $list[] = $hash;
        if ( count( $list ) > self::BLOCKED_MAX ) {
            $list = array_slice( $list, -self::BLOCKED_MAX );
        }
        // Autoloaded on purpose: is_blocked() runs on every tracked page view,
        // so the (small, capped) list should ride along with alloptions.
        update_option( self::BLOCKED_OPTION, $list );
    }

    /**
     * True when this identity was blocked via "delete + stop tracking".
     * Called on the tracking hot path — one autoloaded option read (no query).
     */
    public static function is_blocked( string $hash ): bool {
        $list = get_option( self::BLOCKED_OPTION, array() );
        return is_array( $list ) && in_array( $hash, $list, true );
    }

    // ── Result notices ─────────────────────────────────────────────────────

    /** Success notice after an owner verdict (reads the redirect params). */
    public static function maybe_render_notice(): void {
        if ( ! isset( $_GET['greenorb_bot_msg'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- display-only notice on our own admin pages
            return;
        }
        $page = isset( $_GET['page'] ) ? sanitize_key( wp_unslash( $_GET['page'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if ( strpos( $page, 'greenorb-' ) !== 0 || ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            return;
        }
        $msg = sanitize_key( wp_unslash( $_GET['greenorb_bot_msg'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended

        if ( $msg === 'human' ) {
            echo '<div class="notice notice-success is-dismissible"><p>'
                . esc_html__( '✅ Marked as human — the badge is removed and the daily scan will never re-flag this visitor.', 'greenorb-statistics' )
                . '</p></div>';
        } elseif ( $msg === 'deleted' ) {
            $visits  = isset( $_GET['greenorb_erased'] ) ? (int) $_GET['greenorb_erased'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $blocked = ! empty( $_GET['greenorb_blocked'] ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            echo '<div class="notice notice-success is-dismissible"><p>'
                . sprintf(
                    /* translators: %d: number of erased visit records. */
                    esc_html__( '🗑 Visitor deleted — %d visit records erased and the affected daily totals recalculated.', 'greenorb-statistics' ),
                    (int) $visits
                )
                . ( $blocked ? ' ' . esc_html__( 'Future visits from this identity will not be tracked.', 'greenorb-statistics' ) : '' )
                . '</p></div>';
        } elseif ( $msg === 'dc_deleted' || $msg === 'wave_deleted' ) {
            $is_wave = $msg === 'wave_deleted';
            $deleted = isset( $_GET['greenorb_deleted'] ) ? (int) $_GET['greenorb_deleted'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $visits  = isset( $_GET['greenorb_erased'] ) ? (int) $_GET['greenorb_erased'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            $left    = isset( $_GET['greenorb_left'] ) ? (int) $_GET['greenorb_left'] : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            echo '<div class="notice notice-success is-dismissible"><p>'
                . ( $is_wave
                    ? sprintf(
                        /* translators: 1: number of visitors deleted, 2: number of visit records erased. */
                        esc_html__( '🗑 %1$d bot-wave visitors deleted (%2$d visits) and the affected daily totals recalculated.', 'greenorb-statistics' ),
                        (int) $deleted,
                        (int) $visits
                    )
                    : sprintf(
                        /* translators: 1: number of visitors deleted, 2: number of visit records erased. */
                        esc_html__( '🗑 %1$d data-centre visitors deleted (%2$d visits) and the affected daily totals recalculated.', 'greenorb-statistics' ),
                        (int) $deleted,
                        (int) $visits
                    ) )
                . ( $left > 0
                    ? ' ' . sprintf(
                        /* translators: %d: number of visitors still flagged for the same reason. */
                        esc_html__( '%d more are still flagged — press the button again to delete them.', 'greenorb-statistics' ),
                        (int) $left
                    )
                    : '' )
                . '</p></div>';
        }
    }
}
