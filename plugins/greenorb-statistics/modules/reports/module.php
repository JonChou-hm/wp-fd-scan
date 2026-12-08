<?php
/**
 * GreenOrbStatistics — Reports Module
 *
 * The main statistics dashboard. Provides:
 *   - Date range picker (Today / 7 days / 30 days / 90 days / custom)
 *   - Summary stat cards (views, unique visitors, referral %, mobile %)
 *   - Interactive line chart: views + unique visitors over time
 *   - Top posts bar chart
 *   - Hourly engagement chart
 *   - New vs returning visitor split
 *   - CSV export for the selected date range
 *   - Per-post detail view (linked from top posts table)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Reports_Module implements GreenOrbStatistics_Module {

    // Render methods + helpers split into traits for maintainability (public API unchanged).
    use GreenOrbStatistics_Reports_Content;
    use GreenOrbStatistics_Reports_Visitors;
    use GreenOrbStatistics_Reports_Sessions;
    use GreenOrbStatistics_Reports_Misc;

    public static function activate(): void {}
    public static function deactivate(): void {}

    public static function init(): void {
        // Priority 10 — Reports + Visitors appear directly after Overview.
        add_action( 'admin_menu', array( __CLASS__, 'register_primary_menu' ),   10 );
        // Priority 40 — Entry & Exit + Journeys appear after Devices (content-behaviour group).
        add_action( 'admin_menu', array( __CLASS__, 'register_secondary_menu' ), 40 );
        // Priority 60 — Hidden full-list drill-down pages (not shown in nav).
        add_action( 'admin_menu', array( __CLASS__, 'register_list_pages' ),     60 );
        add_action( 'wp_ajax_greenorb_statistics_live_visitors',    array( __CLASS__, 'ajax_live_visitors' ) );
        add_action( 'wp_ajax_greenorb_statistics_annotation_save',  array( __CLASS__, 'ajax_annotation_save' ) );
        add_action( 'wp_ajax_greenorb_statistics_annotation_delete', array( __CLASS__, 'ajax_annotation_delete' ) );
        add_action( 'wp_ajax_greenorb_statistics_save_layout',       array( __CLASS__, 'ajax_save_layout' ) );
        add_action( 'wp_ajax_greenorb_statistics_reset_layout',      array( __CLASS__, 'ajax_reset_layout' ) );
        GreenOrbStatistics_CSV_Export::register();
    }

    /**
     * Primary menu items: Reports, Visitors, and all hidden detail pages.
     * Registered at priority 10 so they appear near the top of the nav.
     */
    public static function register_primary_menu(): void {
        // Main traffic report
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Reports',
            '📈 Reports',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-reports',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_dashboard' ), 'reports:dashboard' )
        );

        // Content hub — landing page grouping every content report (posts/pages,
        // taxonomies, authors, on-site search, outbound/affiliate clicks).
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Content',
            '📋 Content',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-content',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_content_hub' ), 'reports:content-hub' )
        );

        // Per-post detail page (hidden from menu, linked from the top posts table)
        add_submenu_page(
            null,
            'GreenOrb Statistics — Post Detail',
            'Post Detail',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-post-detail',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_post_detail' ), 'reports:post-detail' )
        );

        // Individual visits log (hidden from menu, linked from post detail)
        add_submenu_page(
            null,
            'GreenOrb Statistics — Visits Log',
            'Visits Log',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-visits',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_visits_log' ), 'reports:visits' )
        );

        // Visitors list — visible in the sub-nav
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Visitors',
            '👥 Visitors',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-visitors',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_visitors_list' ), 'reports:visitors' )
        );

        // Per-visitor detail page (hidden, linked from the visitors list)
        add_submenu_page(
            null,
            'GreenOrb Statistics — Visitor Detail',
            'Visitor Detail',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-visitor-detail',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_visitor_detail' ), 'reports:visitor-detail' )
        );

        // Session detail (hidden, linked from Journeys list)
        add_submenu_page(
            null,
            'GreenOrb Statistics — Session Detail',
            'Session Detail',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-session-detail',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_session_detail' ), 'reports:session-detail' )
        );

        // Journey detail (hidden, linked from the Journeys table "View →" button)
        add_submenu_page(
            null,
            'GreenOrb Statistics — Journey Detail',
            'Journey Detail',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-journey-detail',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_journey_detail' ), 'reports:journey-detail' )
        );

        // All posts by traffic (hidden, linked from render_top_table footer)
        add_submenu_page(
            null,
            'GreenOrb Statistics — All Posts by Traffic',
            'All Posts by Traffic',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-all-posts',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_all_posts' ), 'reports:all-posts' )
        );

        // UTM campaign detail page (hidden, linked from Campaign Attribution table)
        add_submenu_page(
            null,
            'GreenOrb Statistics — UTM Campaign Detail',
            'UTM Campaign Detail',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-utm-detail',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_utm_detail' ), 'reports:utm' )
        );
    }

    /**
     * Secondary menu items: Entry & Exit and Journeys.
     * Registered at priority 40 so they appear after Geography + Devices.
     */
    public static function register_secondary_menu(): void {
        // Entry & Exit Pages report
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Entry & Exit Pages',
            '🚪 Entry & Exit',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-entry-exit',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_entry_exit' ), 'reports:entry-exit' )
        );

        // User Journeys
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — User Journeys',
            '🗺 Journeys',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-journeys',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_journeys' ), 'reports:journeys' )
        );

        // Sessions list
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Sessions',
            '⏱ Sessions',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-sessions',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_sessions_list' ), 'reports:sessions' )
        );

        // Year-on-Year visitor comparison (monthly, exact, survives pruning)
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Year-on-Year',
            '📅 Year-on-Year',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-yoy',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_yoy' ), 'reports:yoy' )
        );
    }

    /**
     * Year-on-Year visitor report: monthly unique & new visitors for the last
     * 12 months, each compared to the same month a year earlier. Backed by the
     * permanent monthly rollup (greenorb_statistics_visitor_summary), so the comparison
     * stays accurate even after raw visits older than the retention window are
     * pruned. Unique visitors are counted exactly per calendar month (a visitor
     * active on many days counts once) — no additive overcounting.
     */
    public static function render_yoy(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to view this page.', 'greenorb-statistics' ) );
        }

        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        $cur_month   = gmdate( 'Y-m-01', (int) strtotime( current_time( 'Y-m-d' ) ) );
        $start_month = gmdate( 'Y-m-01', (int) strtotime( $cur_month . ' -23 months' ) );
        $series      = GreenOrbStatistics_Database::get_visitor_monthly_series( $start_month, $cur_month );

        // The 12 most-recent months, chronological.
        $recent12 = array();
        for ( $i = 11; $i >= 0; $i-- ) {
            $recent12[] = gmdate( 'Y-m-01', (int) strtotime( $cur_month . ' -' . $i . ' months' ) );
        }

        // Chart: this-period line vs the same months a year earlier.
        $labels = $ty = $py = array();
        foreach ( $recent12 as $m ) {
            $prev_m   = gmdate( 'Y-m-01', (int) strtotime( $m . ' -12 months' ) );
            $labels[] = gmdate( 'M Y', (int) strtotime( $m ) );
            $ty[]     = (int) ( $series[ $m ]['unique_visitors'] ?? 0 );
            $py[]     = (int) ( $series[ $prev_m ]['unique_visitors'] ?? 0 );
        }

        $chart_cfg = array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array(
                    array(
                        'label'           => 'This period',
                        'data'            => $ty,
                        'borderColor'     => 'rgba(37,99,235,1)',
                        'backgroundColor' => 'rgba(37,99,235,0.12)',
                        'borderWidth'     => 2,
                        'pointRadius'     => 3,
                        'fill'            => true,
                        'tension'         => 0.3,
                    ),
                    array(
                        'label'           => 'Year earlier',
                        'data'            => $py,
                        'borderColor'     => 'rgba(148,163,184,0.95)',
                        'backgroundColor' => 'rgba(148,163,184,0.05)',
                        'borderWidth'     => 2,
                        'borderDash'      => array( 5, 4 ),
                        'pointRadius'     => 0,
                        'fill'            => false,
                        'tension'         => 0.3,
                    ),
                ),
            ),
            'options' => GreenOrbStatistics_Chart_Helper::line_options(),
        );

        // Table: most-recent month first, with the YoY delta.
        $table = array();
        foreach ( array_reverse( $recent12 ) as $m ) {
            $prev_m = gmdate( 'Y-m-01', (int) strtotime( $m . ' -12 months' ) );
            $u      = (int) ( $series[ $m ]['unique_visitors'] ?? 0 );
            $n      = (int) ( $series[ $m ]['new_visitors'] ?? 0 );
            $pu     = (int) ( $series[ $prev_m ]['unique_visitors'] ?? 0 );
            $table[] = array(
                'label'       => gmdate( 'F Y', (int) strtotime( $m ) ),
                'unique'      => $u,
                'new'         => $n,
                'prev_unique' => $pu,
                'prev_label'  => gmdate( 'M Y', (int) strtotime( $prev_m ) ),
                'delta'       => $pu > 0 ? round( ( $u - $pu ) / $pu * 100, 1 ) : null,
                'is_current'  => ( $m === $cur_month ),
            );
        }

        GreenOrbStatistics_View::page( 'reports/yoy', array(
            'breadcrumbs' => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'chart_id'    => 'greenorb-yoy-chart',
            'chart_cfg'   => $chart_cfg,
            'table'       => $table,
            'has_data'    => (bool) ( array_sum( $ty ) + array_sum( $py ) ),
        ) );
    }

    /**
     * Hidden full-list pages — not in nav, linked from dashboard panel buttons.
     */
    public static function register_list_pages(): void {
        $pages = array(
            array( 'greenorb-utm-list',     'GreenOrb Statistics — All UTM Campaigns',  'render_utm_list' ),
            array( 'greenorb-search-terms', 'GreenOrb Statistics — Search Terms',       'render_search_terms_list' ),
            array( 'greenorb-outbound',     'GreenOrb Statistics — Outbound Links',     'render_outbound_list' ),
            array( 'greenorb-affiliates',   'GreenOrb Statistics — Affiliate Links',    'render_affiliates_list' ),
            array( 'greenorb-categories',        'GreenOrb Statistics — Categories',          'render_categories_analytics' ),
            array( 'greenorb-tags',              'GreenOrb Statistics — Tags',                'render_tags_analytics' ),
            array( 'greenorb-taxonomy-detail',   'GreenOrb Statistics — Category / Tag Detail', 'render_taxonomy_detail' ),
        );
        foreach ( $pages as $p ) {
            add_submenu_page( null, $p[1], $p[1], GreenOrbStatistics_Capabilities::VIEW, $p[0], GreenOrbStatistics_Safe::render_cb( array( __CLASS__, $p[2] ), 'reports:' . $p[0] ) );
        }
    }

    /** @deprecated Use register_primary_menu() + register_secondary_menu() instead. */
    public static function register_menu(): void {
        self::register_primary_menu();
        self::register_secondary_menu();
    }


}
