<?php
/**
 * GreenOrbStatistics — Admin Bar Live Stats Module
 *
 * Adds a real-time analytics node to the WordPress admin bar, visible on
 * both the front-end and wp-admin when the user has VIEW capability.
 *
 * Sections displayed:
 *   LIVE        — Visitors online now (active within last 5 minutes)
 *   TODAY       — Views, unique visitors, avg time on page, downloads,
 *                 goal conversions (all vs yesterday)
 *   THIS PAGE   — Per-post/page totals when viewing or editing a post
 *   7-DAY       — Top post and top traffic source of the week
 *   QUICK LINKS — Direct links to every major report page
 *
 * The online count comes from GreenOrbStatistics_Database::count_live_visitors()
 * — the same 5-minute source the dashboard widget and the Overview Live
 * panel use, so every "online now" figure in the plugin agrees. (Earlier
 * versions maintained a separate 15-minute transient map updated on every
 * visit and heartbeat; that per-hit write load and its second source of
 * truth were removed in 2.28.3.)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_AdminBar_Module implements GreenOrbStatistics_Module {

    // Legacy transient from the pre-2.28.3 per-visitor online map; kept only so
    // deactivation cleans it off upgraded installs.
    const ONLINE_TRANSIENT      = 'greenorb_statistics_online_visitors';
    const ONLINE_WINDOW_MINUTES = 5;

    // ── Lifecycle ────────────────────────────────────────────────────────

    public static function activate(): void {}

    public static function deactivate(): void {
        delete_transient( self::ONLINE_TRANSIENT );
    }

    public static function init(): void {
        // Register admin bar nodes — fires on both front-end and wp-admin
        add_action( 'admin_bar_menu', array( __CLASS__, 'register_nodes' ), 200 );

        // Enqueue styles — admin and front-end have separate hooks
        add_action( 'admin_enqueue_scripts',  array( __CLASS__, 'enqueue_styles' ) );
        add_action( 'wp_enqueue_scripts',     array( __CLASS__, 'enqueue_styles' ) );

        // AJAX: refresh online count without a full page reload
        add_action( 'wp_ajax_greenorb_statistics_online_count', array( __CLASS__, 'ajax_online_count' ) );
    }


    // ── Online visitor count ─────────────────────────────────────────────

    public static function get_online_count(): int {
        return GreenOrbStatistics_Database::count_live_visitors( self::ONLINE_WINDOW_MINUTES );
    }


    // ── AJAX: live online count refresh ─────────────────────────────────

    public static function ajax_online_count(): void {
        check_ajax_referer( 'greenorb_statistics_adminbar' );
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_send_json_error( 'Unauthorized', 403 );
        }
        wp_send_json_success( array( 'count' => self::get_online_count() ) );
    }


    // ── Admin bar node registration ──────────────────────────────────────

    public static function register_nodes( WP_Admin_Bar $bar ): void {
        if ( ! is_admin_bar_showing() )                              return;
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) )  return;
        if ( ! get_option( 'greenorb_statistics_adminbar_enabled', true ) )  return;

        $today      = current_time( 'Y-m-d' );
        $yesterday  = gmdate( 'Y-m-d', strtotime( $today . ' -1 day' ) );
        $week_from  = gmdate( 'Y-m-d', strtotime( $today . ' -6 days' ) );

        // ── Fetch all data upfront ───────────────────────────────────────
        $today_data     = GreenOrbStatistics_Database::get_site_totals( $today, $today );
        $yest_data      = GreenOrbStatistics_Database::get_site_totals( $yesterday, $yesterday );
        $online         = self::get_online_count();
        $today_views    = (int) $today_data->total_views;
        $today_visitors = (int) $today_data->unique_visitors;
        $yest_views     = (int) $yest_data->total_views;
        $yest_visitors  = (int) $yest_data->unique_visitors;
        $avg_duration   = self::get_avg_duration_today( $today );
        $downloads      = self::get_event_count_today( 'download', $today );
        $conversions    = self::get_conversions_today( $today );

        // ── ROOT NODE ────────────────────────────────────────────────────
        $online_indicator = $online > 0
            ? '<span class="greenorb-ab-dot greenorb-ab-dot--live"></span>'
            : '<span class="greenorb-ab-dot greenorb-ab-dot--idle"></span>';

        $bar->add_node( array(
            'id'    => 'greenorb-statistics',
            'title' => '<span class="greenorb-ab-root">'
                       . '<span class="greenorb-ab-logo">&#9641;</span>'
                       . ' <span class="greenorb-ab-root-views">' . number_format( $today_views ) . '</span>'
                       . ' <span class="greenorb-ab-root-label">views</span>'
                       . ' <span class="greenorb-ab-root-sep">·</span>'
                       . $online_indicator
                       . ' <span id="greenorb-ab-online-count" class="greenorb-ab-root-online">' . $online . '</span>'
                       . ' <span class="greenorb-ab-root-label">online</span>'
                       . '</span>',
            'href'  => admin_url( 'admin.php?page=greenorb-reports' ),
            'meta'  => array(
                'class' => 'greenorb-adminbar-root',
                'title' => greenorb_statistics_brand_name() . ' — Analytics Dashboard',
            ),
        ) );


        // ══════════════════════════════════════════════════════════════════
        // SECTION: LIVE
        // ══════════════════════════════════════════════════════════════════

        // Live visitors banner (no separate "LIVE" header — the banner carries its own tag).
        $online_dot   = '<span class="greenorb-ab-dot ' . ( $online > 0 ? 'greenorb-ab-dot--live' : 'greenorb-ab-dot--idle' ) . '"></span>';
        $online_label = $online === 1 ? '1 visitor online now' : number_format( $online ) . ' visitors online now';
        $bar->add_node( array(
            'id'     => 'greenorb-online',
            'parent' => 'greenorb-statistics',
            'title'  => $online_dot . ' <strong id="greenorb-ab-online-label">' . $online_label . '</strong>'
                        . ' <span class="greenorb-ab-live-tag">Live</span>',
            'href'   => admin_url( 'admin.php?page=greenorb-statistics' ) . '#greenorb-live-panel',
            'meta'   => array(
                'class' => 'greenorb-ab-stat greenorb-ab-live',
                'title' => 'Visitors active in the last 5 minutes',
            ),
        ) );


        // ══════════════════════════════════════════════════════════════════
        // SECTION: TODAY
        // ══════════════════════════════════════════════════════════════════

        $bar->add_node( array(
            'id'     => 'greenorb-sec-today',
            'parent' => 'greenorb-statistics',
            'title'  => '<span class="greenorb-ab-section-head">Today</span>',
            'href'   => '',
            'meta'   => array( 'class' => 'greenorb-ab-section-label' ),
        ) );

        // Views
        $bar->add_node( array(
            'id'     => 'greenorb-today-views',
            'parent' => 'greenorb-statistics',
            'title'  => '<span class="greenorb-ab-tile-label">&#128065; Views today</span>'
                        . '<span class="greenorb-ab-tile-num">' . number_format( $today_views ) . '</span>'
                        . '<span class="greenorb-ab-tile-trend">' . self::trend_badge( $today_views, $yest_views ) . '</span>',
            'href'   => admin_url( 'admin.php?page=greenorb-reports&range=today' ),
            'meta'   => array(
                'class' => 'greenorb-ab-stat greenorb-ab-tile',
                'title' => 'Page views today vs yesterday (' . number_format( $yest_views ) . ')',
            ),
        ) );

        // Unique visitors
        $bar->add_node( array(
            'id'     => 'greenorb-today-visitors',
            'parent' => 'greenorb-statistics',
            'title'  => '<span class="greenorb-ab-tile-label">&#128100; Visitors today</span>'
                        . '<span class="greenorb-ab-tile-num">' . number_format( $today_visitors ) . '</span>'
                        . '<span class="greenorb-ab-tile-trend">' . self::trend_badge( $today_visitors, $yest_visitors ) . '</span>',
            'href'   => admin_url( 'admin.php?page=greenorb-visitors&range=today' ),
            'meta'   => array(
                'class' => 'greenorb-ab-stat greenorb-ab-tile',
                'title' => 'Unique visitors today vs yesterday (' . number_format( $yest_visitors ) . ')',
            ),
        ) );

        // Avg time on page (only if data exists)
        if ( $avg_duration > 0 ) {
            $bar->add_node( array(
                'id'     => 'greenorb-today-duration',
                'parent' => 'greenorb-statistics',
                'title'  => '&#9203; <strong>' . self::format_duration( $avg_duration ) . '</strong> avg time on page',
                'href'   => admin_url( 'admin.php?page=greenorb-reports&range=today' ),
                'meta'   => array(
                    'class' => 'greenorb-ab-stat',
                    'title' => 'Average visible time on page for today\'s visits',
                ),
            ) );
        }

        // Downloads (only if events module recorded any)
        if ( $downloads > 0 ) {
            $bar->add_node( array(
                'id'     => 'greenorb-today-downloads',
                'parent' => 'greenorb-statistics',
                'title'  => '&#128229; <strong>' . number_format( $downloads ) . '</strong> '
                            . ( $downloads === 1 ? 'download' : 'downloads' ),
                'href'   => admin_url( 'admin.php?page=greenorb-reports&range=today' ),
                'meta'   => array(
                    'class' => 'greenorb-ab-stat',
                    'title' => 'File downloads tracked today',
                ),
            ) );
        }

        // Goal conversions (only if goals module active and conversions exist)
        if ( $conversions > 0 && class_exists( 'GreenOrbStatistics_Goals_Module' ) ) {
            $bar->add_node( array(
                'id'     => 'greenorb-today-goals',
                'parent' => 'greenorb-statistics',
                'title'  => '&#127919; <strong>' . number_format( $conversions ) . '</strong> '
                            . ( $conversions === 1 ? 'goal conversion' : 'goal conversions' ),
                'href'   => admin_url( 'admin.php?page=greenorb-goals' ),
                'meta'   => array(
                    'class' => 'greenorb-ab-stat',
                    'title' => 'Goals completed today',
                ),
            ) );
        }


        // ══════════════════════════════════════════════════════════════════
        // SECTION: THIS PAGE
        // Shown when viewing a singular post on the front-end, or editing
        // a post in wp-admin.
        // ══════════════════════════════════════════════════════════════════

        $post_id = self::detect_current_post_id();
        if ( $post_id ) {
            $post = get_post( $post_id );
            if ( $post && in_array( $post->post_status, array( 'publish', 'private' ), true ) ) {
                $post_total_views = GreenOrbStatistics_Database::get_total_views( $post_id );
                $post_today_views = GreenOrbStatistics_Database::get_views_for_range( $post_id, $today, $today );
                $post_avg_dur     = self::get_avg_duration_for_post( $post_id, $today );

                $bar->add_node( array(
                    'id'     => 'greenorb-sec-page',
                    'parent' => 'greenorb-statistics',
                    'title'  => '<span class="greenorb-ab-section-head">This page</span>',
                    'href'   => '',
                    'meta'   => array( 'class' => 'greenorb-ab-section-label' ),
                ) );

                // Post title (truncated)
                $page_title = wp_trim_words( $post->post_title, 7, '&hellip;' );
                $bar->add_node( array(
                    'id'     => 'greenorb-page-title',
                    'parent' => 'greenorb-statistics',
                    'title'  => '<span class="greenorb-ab-page-title">' . esc_html( $page_title ) . '</span>',
                    'href'   => (string) get_permalink( $post_id ),
                    'meta'   => array( 'class' => 'greenorb-ab-stat greenorb-ab-page-title-node' ),
                ) );

                // All-time + today
                $bar->add_node( array(
                    'id'     => 'greenorb-page-views',
                    'parent' => 'greenorb-statistics',
                    'title'  => '&#128065; <strong>' . number_format( $post_total_views ) . '</strong> total'
                                . ' &nbsp;·&nbsp; <strong>' . number_format( $post_today_views ) . '</strong> today',
                    'href'   => admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id ),
                    'meta'   => array(
                        'class' => 'greenorb-ab-stat',
                        'title' => 'All-time views and views today for this post',
                    ),
                ) );

                // Avg time on this post today
                if ( $post_avg_dur > 0 ) {
                    $bar->add_node( array(
                        'id'     => 'greenorb-page-duration',
                        'parent' => 'greenorb-statistics',
                        'title'  => '&#9203; <strong>' . self::format_duration( $post_avg_dur ) . '</strong> avg time on this page today',
                        'href'   => admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id ),
                        'meta'   => array( 'class' => 'greenorb-ab-stat' ),
                    ) );
                }

                // Link to full post report
                $bar->add_node( array(
                    'id'     => 'greenorb-page-report',
                    'parent' => 'greenorb-statistics',
                    'title'  => '&#9989; View full post report &rarr;',
                    'href'   => admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . $post_id ),
                    'meta'   => array( 'class' => 'greenorb-ab-stat greenorb-ab-report-link' ),
                ) );
            }
        }


        // ══════════════════════════════════════════════════════════════════
        // SECTION: 7-DAY SNAPSHOT
        // ══════════════════════════════════════════════════════════════════

        $top_posts     = GreenOrbStatistics_Database::get_top_posts( 1, $week_from, $today, false );
        $top_referrers = GreenOrbStatistics_Database::get_referrer_breakdown( $week_from, $today, 1 );

        if ( ! empty( $top_posts ) || ! empty( $top_referrers ) ) {
            $bar->add_node( array(
                'id'     => 'greenorb-sec-week',
                'parent' => 'greenorb-statistics',
                'title'  => '<span class="greenorb-ab-section-head">Last 7 days</span>',
                'href'   => '',
                'meta'   => array( 'class' => 'greenorb-ab-section-label' ),
            ) );

            if ( ! empty( $top_posts ) ) {
                $top      = $top_posts[0];
                $top_post = get_post( (int) $top->post_id );
                if ( $top_post ) {
                    $top_title = wp_trim_words( $top_post->post_title, 6, '&hellip;' );
                    $bar->add_node( array(
                        'id'     => 'greenorb-week-top-post',
                        'parent' => 'greenorb-statistics',
                        'title'  => '&#128293; <strong>' . esc_html( $top_title ) . '</strong>'
                                    . ' <span class="greenorb-ab-muted">(' . number_format( (int) $top->total_views ) . ' views)</span>',
                        'href'   => admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . (int) $top->post_id ),
                        'meta'   => array(
                            'class' => 'greenorb-ab-stat',
                            'title' => 'Top post by views in the last 7 days',
                        ),
                    ) );
                }
            }

            if ( ! empty( $top_referrers ) ) {
                $ref = $top_referrers[0];
                $bar->add_node( array(
                    'id'     => 'greenorb-week-top-source',
                    'parent' => 'greenorb-statistics',
                    'title'  => '&#128279; Top source: <strong>' . esc_html( $ref->referrer_host ) . '</strong>'
                                . ' <span class="greenorb-ab-muted">(' . number_format( (int) $ref->view_count ) . ' visits)</span>',
                    'href'   => admin_url( 'admin.php?page=greenorb-referrers' ),
                    'meta'   => array(
                        'class' => 'greenorb-ab-stat',
                        'title' => 'Top traffic source in the last 7 days',
                    ),
                ) );
            }
        }


        // ══════════════════════════════════════════════════════════════════
        // SECTION: QUICK LINKS
        // ══════════════════════════════════════════════════════════════════

        $bar->add_node( array(
            'id'     => 'greenorb-sec-links',
            'parent' => 'greenorb-statistics',
            'title'  => '<span class="greenorb-ab-section-head">Quick links</span>',
            'href'   => '',
            'meta'   => array( 'class' => 'greenorb-ab-section-label' ),
        ) );

        $quick_links = array(
            array( 'greenorb-link-reports',   '&#128200; Reports',           'admin.php?page=greenorb-reports' ),
            array( 'greenorb-link-visitors',  '&#128101; Visitors',          'admin.php?page=greenorb-visitors' ),
            array( 'greenorb-link-referrers', '&#128279; Referrers',         'admin.php?page=greenorb-referrers' ),
            array( 'greenorb-link-geo',       '&#127757; Geography',         'admin.php?page=greenorb-geography' ),
            array( 'greenorb-link-devices',   '&#128241; Devices',           'admin.php?page=greenorb-devices' ),
            array( 'greenorb-link-entry',     '&#128682; Entry &amp; Exit',  'admin.php?page=greenorb-entry-exit' ),
            array( 'greenorb-link-journeys',  '&#128506; Journeys',          'admin.php?page=greenorb-journeys' ),
            array( 'greenorb-link-broken',    '&#128683; Broken Pages',      'admin.php?page=greenorb-broken-pages' ),
        );

        // Only link a report whose module is installed in this build. Listed
        // unconditionally, these sent every free install to a page that isn't
        // registered there — WordPress's bare "not allowed to access" screen.
        if ( class_exists( 'GreenOrbStatistics_WebVitals_Module' ) ) {
            $quick_links[] = array( 'greenorb-link-vitals', '&#9889; Web Vitals', 'admin.php?page=greenorb-web-vitals' );
        }
        if ( class_exists( 'GreenOrbStatistics_Goals_Module' ) ) {
            $quick_links[] = array( 'greenorb-link-goals', '&#127919; Goals', 'admin.php?page=greenorb-goals' );
        }

        // Grey out links whose optional module is switched off. They stay clickable —
        // opening one lands on the friendly "turned off — re-enable" screen.
        $features = GreenOrbStatistics_Module_Loader::feature_pages();
        foreach ( $quick_links as [ $id, $label, $page ] ) {
            $slug   = substr( $page, strpos( $page, '=' ) + 1 );
            $feat   = $features[ $slug ] ?? null;
            $is_off = ( $feat !== null && ! GreenOrbStatistics_Module_Loader::is_enabled( $feat['module'] ) );
            $bar->add_node( array(
                'id'     => $id,
                'parent' => 'greenorb-statistics',
                'title'  => $label,
                'href'   => admin_url( $page ),
                'meta'   => array(
                    'class' => 'greenorb-ab-link' . ( $is_off ? ' greenorb-ab-link-off' : '' ),
                    'title' => $is_off ? 'This feature is turned off — open to re-enable it' : '',
                ),
            ) );
        }

        // WooCommerce Overview — active store AND this build ships the module.
        if ( GreenOrbStatistics_Module_Loader::woo_analytics_available() ) {
            $bar->add_node( array(
                'id'     => 'greenorb-link-woo',
                'parent' => 'greenorb-statistics',
                'title'  => '&#128722; WooCommerce Overview',
                'href'   => admin_url( 'admin.php?page=greenorb-woo-overview' ),
                'meta'   => array(
                    'class' => 'greenorb-ab-link greenorb-ab-link-full',
                    'title' => 'WooCommerce sales analytics',
                ),
            ) );
        }
    }


    // ── Data helpers ─────────────────────────────────────────────────────

    private static function get_avg_duration_today( string $today ): int {
        global $wpdb;
        $table = GreenOrbStatistics_Database::visits_table();
        $avg   = $wpdb->get_var( $wpdb->prepare(
            "SELECT AVG(duration_seconds)
             FROM {$table}
             WHERE DATE(visited_at) = %s
               AND duration_seconds > 0
               AND visitor_hash != 'migrated'",
            $today
        ) );
        return $avg ? (int) round( (float) $avg ) : 0;
    }

    private static function get_avg_duration_for_post( int $post_id, string $today ): int {
        global $wpdb;
        $table = GreenOrbStatistics_Database::visits_table();
        $avg   = $wpdb->get_var( $wpdb->prepare(
            "SELECT AVG(duration_seconds)
             FROM {$table}
             WHERE post_id = %d
               AND DATE(visited_at) = %s
               AND duration_seconds > 0
               AND visitor_hash != 'migrated'",
            $post_id, $today
        ) );
        return $avg ? (int) round( (float) $avg ) : 0;
    }

    private static function get_event_count_today( string $event_type, string $today ): int {
        global $wpdb;
        $table = GreenOrbStatistics_Database::events_table();
        // Return 0 gracefully if the events table doesn't exist yet
        if ( ! $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) ) return 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id) FROM {$table}
             WHERE event_type = %s
               AND DATE(occurred_at) = %s",
            $event_type, $today
        ) );
    }

    private static function get_conversions_today( string $today ): int {
        global $wpdb;
        $table = GreenOrbStatistics_Database::goal_convs_table();
        if ( ! $wpdb->get_var( "SHOW TABLES LIKE '{$table}'" ) ) return 0; // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        return (int) $wpdb->get_var( $wpdb->prepare(
            "SELECT COUNT(id) FROM {$table}
             WHERE DATE(occurred_at) = %s",
            $today
        ) );
    }

    /**
     * Detect the post ID relevant to the current screen.
     *
     * Front-end: singular post/page being viewed.
     * Admin:     post/page currently being edited.
     * Returns 0 if not on a relevant screen.
     */
    private static function detect_current_post_id(): int {
        // Front-end singular view
        if ( ! is_admin() && is_singular() ) {
            $obj = get_queried_object();
            return ( $obj instanceof WP_Post ) ? (int) $obj->ID : 0;
        }

        // Admin post edit screen
        if ( is_admin() ) {
            global $pagenow;
            if ( in_array( $pagenow, array( 'post.php', 'post-new.php' ), true ) ) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- read-only: identifying the edited post for its stats widget; no state change.
                $pid = isset( $_GET['post'] ) ? absint( $_GET['post'] ) : 0;
                if ( ! $pid ) {
                    // phpcs:ignore WordPress.Security.NonceVerification.Missing -- read-only post-id detection on the edit screen; absint() sanitises; no state change.
                    $pid = isset( $_POST['post_ID'] ) ? absint( $_POST['post_ID'] ) : 0;
                }
                return $pid;
            }
        }

        return 0;
    }


    // ── Formatting helpers ───────────────────────────────────────────────

    /**
     * Format seconds as "Xm Ys" or "Xs".
     */
    private static function format_duration( int $seconds ): string {
        if ( $seconds <= 0 ) return '0s';
        if ( $seconds < 60 ) return $seconds . 's';
        $m = (int) floor( $seconds / 60 );
        $s = $seconds % 60;
        return $s > 0 ? "{$m}m {$s}s" : "{$m}m";
    }

    /**
     * Percentage trend badge comparing current vs previous.
     * Returns safe HTML for direct embedding in admin bar title strings.
     */
    private static function trend_badge( int $current, int $previous ): string {
        if ( $previous === 0 ) {
            return $current > 0
                ? '<span class="greenorb-ab-trend greenorb-ab-trend--up">new</span>'
                : '';
        }
        $pct = round( ( $current - $previous ) / $previous * 100 );
        if ( $pct > 0 ) {
            return '<span class="greenorb-ab-trend greenorb-ab-trend--up">&#9650; ' . $pct . '%</span>';
        }
        if ( $pct < 0 ) {
            return '<span class="greenorb-ab-trend greenorb-ab-trend--down">&#9660; ' . abs( $pct ) . '%</span>';
        }
        return '<span class="greenorb-ab-trend greenorb-ab-trend--flat">&#9644;</span>';
    }


    // ── CSS ─────────────────────────────────────────────────────────────

    public static function enqueue_styles(): void {
        if ( ! is_admin_bar_showing() ) return;
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) return;

        wp_register_style( 'greenorb-adminbar', false, array(), GREENORB_STATISTICS_VERSION );
        wp_enqueue_style( 'greenorb-adminbar' );
        wp_add_inline_style( 'greenorb-adminbar', self::inline_css() );

        // Auto-refresh the online count every 60 seconds via AJAX
        wp_register_script( 'greenorb-adminbar-refresh', false, array( 'jquery' ), GREENORB_STATISTICS_VERSION, true );
        wp_enqueue_script( 'greenorb-adminbar-refresh' );
        wp_add_inline_script( 'greenorb-adminbar-refresh', self::inline_js() );
        wp_localize_script( 'greenorb-adminbar-refresh', 'greenorbAdminBar', array(
            'ajaxUrl' => admin_url( 'admin-ajax.php' ),
            'nonce'   => wp_create_nonce( 'greenorb_statistics_adminbar' ),
        ) );
    }

    private static function inline_css(): string {
        return '
        /* ── Root node ─────────────────────────────────────────────────── */
        #wpadminbar #wp-admin-bar-greenorb-statistics > .ab-item {
            padding: 0 10px;
        }
        .greenorb-ab-root {
            display: inline-flex;
            align-items: center;
            gap: 5px;
            font-size: 13px;
            line-height: 32px;
        }
        .greenorb-ab-logo {
            color: #00b9eb;
            font-size: 15px;
            line-height: 1;
        }
        .greenorb-ab-root-views {
            font-weight: 700;
            color: #fff;
        }
        .greenorb-ab-root-label {
            color: #aaa;
            font-size: 11px;
        }
        .greenorb-ab-root-sep {
            color: #555;
        }
        .greenorb-ab-root-online {
            font-weight: 700;
            color: #fff;
        }

        /* Online dot indicators */
        .greenorb-ab-dot {
            display: inline-block;
            width: 7px;
            height: 7px;
            border-radius: 50%;
            vertical-align: middle;
            margin-bottom: 1px;
        }
        .greenorb-ab-dot--live {
            background: #46b450;
            box-shadow: 0 0 0 2px rgba(70,180,80,0.35);
            animation: greenorb-pulse 2s infinite;
        }
        .greenorb-ab-dot--idle {
            background: #555;
        }
        @keyframes greenorb-pulse {
            0%   { box-shadow: 0 0 0 0 rgba(70,180,80,0.6); }
            70%  { box-shadow: 0 0 0 5px rgba(70,180,80,0); }
            100% { box-shadow: 0 0 0 0 rgba(70,180,80,0); }
        }

        /* ── Dark dropdown panel ────────────────────────────────────────── */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-sub-wrapper {
            min-width: 360px;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-sub-wrapper > .ab-submenu {
            background: #2b3035 !important;
            border: 1px solid #3a4147;
            border-top: none;
            border-radius: 0 0 8px 8px;
            padding: 12px;
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
            box-shadow: 0 8px 24px rgba(0,0,0,0.35);
        }
        /* Each row spans the panel; the today tiles override to half-width. */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li { flex: 1 1 100%; }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li > .ab-item {
            color: #c9ced3 !important;
            background: transparent !important;
            height: auto !important;
            min-height: 0 !important;
            line-height: 1.5 !important;
            padding: 6px 10px !important;
            border-radius: 6px !important;
            box-sizing: border-box !important;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li > .ab-item:hover {
            background: rgba(255,255,255,0.07) !important;
            color: #fff !important;
        }

        /* Section headers (small uppercase labels) */
        .greenorb-ab-section-label > .ab-item,
        #wpadminbar .greenorb-ab-section-label > .ab-item {
            font-size: 10px !important;
            font-weight: 700 !important;
            letter-spacing: 0.1em !important;
            color: #8c8f94 !important;
            text-transform: uppercase !important;
            padding: 6px 4px 2px !important;
            cursor: default !important;
            pointer-events: none !important;
            background: transparent !important;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-section-label:not(:first-child) {
            border-top: 1px solid rgba(255,255,255,0.08);
            margin-top: 4px;
            padding-top: 4px;
        }
        .greenorb-ab-section-head {
            font-size: 10px;
            font-weight: 700;
            letter-spacing: 0.1em;
            color: #8c8f94;
            text-transform: uppercase;
        }

        /* Stat rows */
        .greenorb-ab-stat > .ab-item,
        #wpadminbar .greenorb-ab-stat > .ab-item {
            font-size: 12.5px !important;
            white-space: nowrap !important;
        }
        #wpadminbar .greenorb-ab-stat > .ab-item strong { color: #fff; font-weight: 600; }

        /* Live banner */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-live > .ab-item {
            display: flex !important;
            align-items: center !important;
            gap: 8px !important;
            background: rgba(255,255,255,0.04) !important;
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 8px !important;
            padding: 10px 12px !important;
            font-size: 13px !important;
            color: #fff !important;
            white-space: normal !important;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-live > .ab-item:hover { background: rgba(255,255,255,0.08) !important; }
        .greenorb-ab-live strong { font-weight: 500 !important; }
        .greenorb-ab-live-tag {
            margin-left: auto;
            font-size: 10px;
            letter-spacing: 0.1em;
            text-transform: uppercase;
            color: #6b7378;
        }

        /* Today tiles (views + visitors, side by side) */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-tile {
            flex: 1 1 calc(50% - 4px) !important;
            max-width: calc(50% - 4px);
            min-width: 0;
            box-sizing: border-box;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-tile > .ab-item {
            display: flex !important;
            flex-direction: column !important;
            background: rgba(255,255,255,0.04) !important;
            border: 1px solid rgba(255,255,255,0.08);
            border-radius: 8px !important;
            padding: 12px !important;
            white-space: normal !important;
            box-sizing: border-box !important;
            width: 100% !important;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-tile > .ab-item:hover { background: rgba(255,255,255,0.08) !important; border-color: #00b9eb; }
        .greenorb-ab-tile-label { display: flex; align-items: center; gap: 5px; color: #9aa3ab; font-size: 12px; }
        .greenorb-ab-tile-num   { font-size: 24px; font-weight: 600; color: #fff; line-height: 1.1; margin-top: 4px; }
        .greenorb-ab-tile-trend { margin-top: 6px; }

        /* Muted text (view counts in snapshot) */
        .greenorb-ab-muted {
            color: #8c8f94;
            font-size: 11px;
        }

        /* Trend badges */
        .greenorb-ab-trend {
            display: inline-block;
            font-size: 11px;
            padding: 0;
            font-weight: 700;
            vertical-align: middle;
            margin-left: 0;
        }
        .greenorb-ab-trend--up   { background: transparent; color: #46d160; }
        .greenorb-ab-trend--down { background: transparent; color: #f08a8a; }
        .greenorb-ab-trend--flat { background: transparent; color: #9aa3ab; }

        /* This-page title */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-page-title-node > .ab-item {
            font-style: italic !important;
            color: #9aa3ab !important;
            font-size: 11.5px !important;
            padding: 3px 10px !important;
        }
        .greenorb-ab-page-title {
            font-style: italic;
        }

        /* Full post report link */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-report-link > .ab-item {
            color: #00b9eb !important;
            font-size: 12px !important;
            font-weight: 500 !important;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-report-link > .ab-item:hover {
            color: #30ccff !important;
            background: rgba(255,255,255,0.07) !important;
        }

        /* Quick links — two columns */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-link {
            flex: 1 1 calc(50% - 4px) !important;
            max-width: calc(50% - 4px);
            min-width: 0;
            box-sizing: border-box;
        }
        /* WooCommerce link spans the full width below the two-column quick links. */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-link-full {
            flex: 1 1 100% !important;
            max-width: none !important;
            border-top: 1px solid rgba(255,255,255,0.08);
            margin-top: 4px;
            padding-top: 6px;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-link > .ab-item {
            font-size: 12px !important;
            color: #c9ced3 !important;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-link > .ab-item:hover {
            background: rgba(255,255,255,0.07) !important;
            color: #fff !important;
        }
        /* Switched-off feature — greyed but still openable (lands on the re-enable screen). */
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-link-off > .ab-item {
            color: #6b7378 !important;
            opacity: 0.7;
        }
        #wpadminbar #wp-admin-bar-greenorb-statistics .ab-submenu > li.greenorb-ab-link-off > .ab-item:hover {
            color: #9aa3ab !important;
            opacity: 1;
        }
        ';
    }

    private static function inline_js(): string {
        return <<<'JS'
(function($) {
    var refreshInterval = 60000; // 60 seconds
    var nonce = (typeof greenorbAdminBar !== 'undefined') ? greenorbAdminBar.nonce : '';
    var ajaxUrl = (typeof greenorbAdminBar !== 'undefined') ? greenorbAdminBar.ajaxUrl : '';

    if (!ajaxUrl) return;

    function refreshOnlineCount() {
        $.post(ajaxUrl, {
            action: 'greenorb_statistics_online_count',
            _ajax_nonce: nonce
        }, function(response) {
            if (response && response.success && typeof response.data.count !== 'undefined') {
                var count = parseInt(response.data.count, 10);
                var label = count === 1 ? '1 visitor online now' : count + ' visitors online now';

                // Update root bar count
                var $rootCount = $('#greenorb-ab-online-count');
                if ($rootCount.length) $rootCount.text(count);

                // Update dropdown label
                var $dropLabel = $('#greenorb-ab-online-label');
                if ($dropLabel.length) $dropLabel.text(label);

                // Toggle the dot colour
                var $dot = $('.greenorb-ab-dot');
                if (count > 0) {
                    $dot.removeClass('greenorb-ab-dot--idle').addClass('greenorb-ab-dot--live');
                } else {
                    $dot.removeClass('greenorb-ab-dot--live').addClass('greenorb-ab-dot--idle');
                }
            }
        });
    }

    // Start polling after page load
    $(document).ready(function() {
        setInterval(refreshOnlineCount, refreshInterval);
    });
})(jQuery);
JS;
    }
}
