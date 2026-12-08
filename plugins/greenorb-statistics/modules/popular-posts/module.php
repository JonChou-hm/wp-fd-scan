<?php
/**
 * GreenOrbStatistics — Core Module
 *
 * Responsibilities:
 *   - Register the main "GreenOrb Statistics" WordPress admin menu and Overview landing page
 *   - Provide the "Settings & Privacy" admin page (all settings + GDPR erasure)
 *
 * (Class name is historical — this module no longer deals with popular posts.)
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_PopularPosts_Module implements GreenOrbStatistics_Module {

    // ── Lifecycle ───────────────────────────────────────────────────────

    public static function activate(): void {
        // No activation tasks — the admin menu, Overview, and Settings all
        // register on each load via init().
    }

    public static function deactivate(): void {
        // No scheduled events to clear.
    }

    public static function init(): void {
        // Priority 5 — registers the main menu + Overview (must fire before all other modules).
        add_action( 'admin_menu', array( __CLASS__, 'register_admin_menu' ),    5 );
        // Priority 99 — Settings & Privacy is always the last item, with the
        // Documentation link registered immediately after it.
        add_action( 'admin_menu', array( __CLASS__, 'register_settings_menu' ), 99 );
        // The Documentation item points off-site and must open in a new tab.
        add_action( 'admin_enqueue_scripts', array( __CLASS__, 'docs_menu_new_tab' ) );

        add_action( 'wp_ajax_greenorb_statistics_recent_views', array( __CLASS__, 'ajax_recent_views' ) );
    }


    // ── Admin menus ─────────────────────────────────────────────────────

    /**
     * Register the top-level "GreenOrb Statistics" menu and the "📊 Overview" first submenu.
     * Called at admin_menu priority 5 so it always fires before any other module.
     */
    public static function register_admin_menu(): void {
        // Through the helper, not the option: the option alone would still be
        // honoured on a single-site licence, which is not entitled to it.
        $menu_label = greenorb_statistics_brand_name();
        if ( $menu_label === '' ) {
            $menu_label = 'GreenOrb Statistics';
        }
        add_menu_page(
            $menu_label,
            $menu_label,
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-statistics',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_overview' ), 'overview' ),
            'dashicons-chart-bar',
            30
        );
        // Explicit first-child submenu overrides the auto-generated "GreenOrb Statistics"
        // label. It deliberately passes NO render callback: the slug matches the
        // parent, so WordPress hooks this page onto the same
        // 'toplevel_page_greenorb-statistics' action as add_menu_page() above. Passing a
        // second GreenOrbStatistics_Safe::render_cb() here registers a *distinct* closure
        // on that hook (closures aren't de-duplicated the way a named callable is),
        // which made the Overview render twice. The add_menu_page() callback alone
        // renders this page.
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Overview',
            '📊 Overview',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-statistics'
        );
    }

    /**
     * Register the "⚙️ Settings & Privacy" submenu (all settings + GDPR erasure).
     * Called at admin_menu priority 99 — always the last item.
     */
    public static function register_settings_menu(): void {
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Settings & Privacy',
            '⚙️ Settings & Privacy',
            GreenOrbStatistics_Capabilities::MANAGE,
            'greenorb-settings',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render_settings' ), 'settings' )
        );

        self::register_docs_menu();
    }

    /**
     * Register the "📖 Documentation" submenu — the last item, after Settings.
     *
     * Passing an absolute URL as the menu slug is WordPress's supported way to
     * put an external link in a menu: with no callback, core renders the slug
     * straight into the anchor's href instead of routing to admin.php.
     *
     * VIEW rather than MANAGE: the guide covers reading reports, so anyone who
     * can see a report should be able to reach it.
     *
     * The ↗ is deliberate. Core gives no way to set target="_blank" on a menu
     * item, and add_docs_menu_target() below supplies it — but the marker still
     * earns its place, because the label is the only warning the user gets that
     * this one link leaves the dashboard.
     */
    private static function register_docs_menu(): void {
        $docs = greenorb_statistics_docs_url();
        if ( $docs === '' ) {
            return; // Filtered off — render nothing rather than a dead link.
        }

        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Documentation',
            '📖 Documentation ↗',
            GreenOrbStatistics_Capabilities::VIEW,
            $docs
        );
    }

    /**
     * Make the Documentation item open in a new tab.
     *
     * WordPress renders the admin menu in wp-admin/menu-header.php and offers no
     * filter over that markup, and add_submenu_page() has no way to set a link
     * target — so the anchor is adjusted client-side. Checked against core: the
     * only menu filters are parent_file, submenu_file, add_menu_classes,
     * custom_menu_order and menu_order, none of which can do this.
     *
     * Matched on the href rather than the label, so a translated or filtered
     * label cannot silently stop it matching.
     *
     * The match is a PREFIX against the slash-less URL, and that detail is
     * load-bearing: add_submenu_page() passes the slug through
     * plugin_basename(), which strips the trailing slash, so the rendered href
     * is ".../docs" while greenorb_statistics_docs_url() returns ".../docs/". An
     * exact-match selector finds nothing and the link opens in the same tab,
     * failing silently — there is no error, just lost work for the user.
     *
     * rel="noopener" is not optional alongside target="_blank": without it the
     * opened page receives a window.opener handle back into the admin session.
     *
     * @return void
     */
    public static function docs_menu_new_tab(): void {
        $docs = greenorb_statistics_docs_url();
        if ( $docs === '' ) {
            return;
        }
        GreenOrbStatistics_Inline_Script::data( 'docsUrl', untrailingslashit( $docs ) );
        GreenOrbStatistics_Inline_Script::add( <<<'JS'
var docs = ( window.greenorbStatisticsInline || {} ).docsUrl || '';
if ( ! docs ) return;
// The quotes around the attribute value are required: a URL contains ':' and
// '/', which are not valid in an unquoted CSS attribute selector, and
// querySelector would throw a SyntaxError that kills this whole script.
var a = document.querySelector( '#adminmenu a[href^="' + docs + '"]' );
if ( a ) {
    a.target = '_blank';
    a.rel    = 'noopener noreferrer';
}
JS
        , 'docs-menu-new-tab' );
    }

    // ── Overview page (landing page) ─────────────────────────────────────

    /**
     * Render the Overview landing page: 30-day stat cards, top posts, referrers,
     * devices, and a quick-access nav to every other section.
     */
    public static function render_overview(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'greenorb-statistics' ) );
        }

        $to_now = current_time( 'Y-m-d' );

        // ── Fixed date windows — Overview has no date picker ─────────────────
        // Each window is compared to its own previous equivalent period.
        $yesterday        = gmdate( 'Y-m-d', strtotime( $to_now . ' -1 day' ) );
        $week_start       = gmdate( 'Y-m-d', strtotime( $to_now . ' -6 days' ) );
        $prev_week_end    = gmdate( 'Y-m-d', strtotime( $to_now . ' -7 days' ) );
        $prev_week_start  = gmdate( 'Y-m-d', strtotime( $to_now . ' -13 days' ) );
        $month_start      = gmdate( 'Y-m-d', strtotime( $to_now . ' -29 days' ) );
        $prev_month_end   = gmdate( 'Y-m-d', strtotime( $to_now . ' -30 days' ) );
        $prev_month_start = gmdate( 'Y-m-d', strtotime( $to_now . ' -59 days' ) );

        // Multi-period totals for the stat card grid
        $today_totals      = GreenOrbStatistics_Database::get_site_totals( $to_now,           $to_now );
        $yest_totals       = GreenOrbStatistics_Database::get_site_totals( $yesterday,         $yesterday );
        $week_totals       = GreenOrbStatistics_Database::get_site_totals( $week_start,        $to_now );
        $prev_week_totals  = GreenOrbStatistics_Database::get_site_totals( $prev_week_start,   $prev_week_end );
        $month_totals      = GreenOrbStatistics_Database::get_site_totals( $month_start,       $to_now );
        $prev_month_totals = GreenOrbStatistics_Database::get_site_totals( $prev_month_start,  $prev_month_end );
        $alltime_totals    = GreenOrbStatistics_Database::get_site_totals( '', '' );

        // Session metrics for period cards — bounce rate and avg pages/session
        $today_sessions      = GreenOrbStatistics_Database::get_session_metrics( $to_now,          $to_now );
        $yest_sessions       = GreenOrbStatistics_Database::get_session_metrics( $yesterday,        $yesterday );
        $week_sessions       = GreenOrbStatistics_Database::get_session_metrics( $week_start,       $to_now );
        $prev_week_sessions  = GreenOrbStatistics_Database::get_session_metrics( $prev_week_start,  $prev_week_end );
        $month_sessions      = GreenOrbStatistics_Database::get_session_metrics( $month_start,      $to_now );
        $prev_month_sessions = GreenOrbStatistics_Database::get_session_metrics( $prev_month_start, $prev_month_end );

        // All panels below the stat cards use the last 30 days as a fixed window
        $from     = $month_start;
        $to       = $to_now;
        $ov_range = '30days'; // used in drill-down link query strings

        // Engagement Snapshot panel — 30-day conversion and loyalty data
        $ov_conversion = GreenOrbStatistics_Database::get_session_conversion_stats( $from, $to );
        $ov_loyalty    = GreenOrbStatistics_Database::get_visitor_loyalty_segments( $from, $to );

        // ── Data queries (all anchored to last 30 days) ───────────────────────
        // Top 5 — overview is a hub, not an analyst page
        $top_content     = GreenOrbStatistics_Database::get_top_posts( 5, $from, $to, true );
        $referrers       = GreenOrbStatistics_Database::get_referrer_breakdown( $from, $to, 5 );
        $countries       = GreenOrbStatistics_Database::get_country_breakdown( $from, $to, 5 );
        $nvr             = GreenOrbStatistics_Database::get_new_vs_returning( $from, $to );
        $avg_duration_map = GreenOrbStatistics_Database::get_avg_duration_by_post_keys( $from, $to );
        $ov_recent_rows   = GreenOrbStatistics_Database::get_recent_page_views( 20 );

        // ── Media events (downloads + plays) ─────────────────────────────────
        $has_events   = class_exists( 'GreenOrbStatistics_Events' );
        $ov_downloads = $has_events ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_DOWNLOAD, $from, $to, 15 ) : array();
        $ov_plays     = $has_events ? GreenOrbStatistics_Events::get_top_targets( GreenOrbStatistics_Events::TYPE_PLAY,     $from, $to, 15 ) : array();

        // Merge downloads + plays, tag each with its source type, sort by count desc, take top 10
        $ov_media = array();
        foreach ( $ov_downloads as $r ) {
            $obj             = clone $r;
            $obj->media_type = 'download';
            $ov_media[]      = $obj;
        }
        foreach ( $ov_plays as $r ) {
            $obj             = clone $r;
            $obj->media_type = 'play';
            $ov_media[]      = $obj;
        }
        usort( $ov_media, function( $a, $b ) { return (int) $b->count - (int) $a->count; } );
        $ov_media = array_slice( $ov_media, 0, 5 );

        // ── Chart data (sparkline — last 30 days fixed) ───────────────────────
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();
        $ov_daily_rows = GreenOrbStatistics_Database::get_daily_chart_data( $from, $to );

        // Mobile % and top source — used by the compact audience panel
        $ov_devices     = GreenOrbStatistics_Database::get_device_breakdown( $from, $to );
        $ov_mobile_pct = $ov_tablet_pct = $ov_desktop_pct = 0;
        if ( ! empty( $ov_devices ) ) {
            $ov_total_dev   = array_sum( array_column( (array) $ov_devices, 'view_count' ) );
            $ov_mobile_raw  = $ov_tablet_raw = 0;
            foreach ( $ov_devices as $d ) {
                $dtype = strtolower( $d->device_type );
                if ( $dtype === 'mobile' )  $ov_mobile_raw  = (int) $d->view_count;
                if ( $dtype === 'tablet' )  $ov_tablet_raw  = (int) $d->view_count;
            }
            if ( $ov_total_dev > 0 ) {
                $ov_mobile_pct  = (int) round( $ov_mobile_raw / $ov_total_dev * 100 );
                $ov_tablet_pct  = (int) round( $ov_tablet_raw / $ov_total_dev * 100 );
                $ov_desktop_pct = max( 0, 100 - $ov_mobile_pct - $ov_tablet_pct );
            }
        }
        // ── Trend helper: % change vs previous period ─────────────────────────
        $ov_trend = function( int $current, int $previous ): array {
            if ( $previous <= 0 ) return array( '', '#646970' );
            $pct = round( ( $current - $previous ) / $previous * 100 );
            return array(
                ( $pct >= 0 ? '↑' : '↓' ) . abs( $pct ) . '% vs prev period',
                $pct >= 0 ? '#1d7917' : '#d63638',
            );
        };

        // ── Multi-period stat card data ───────────────────────────────────────
        $ov_trend_pct = function( int $cur, int $prev ): ?int {
            return $prev > 0 ? (int) round( ( $cur - $prev ) / $prev * 100 ) : null;
        };

        $ov_periods = array(
            array(
                'label'            => 'Today',
                'range_key'        => 'today',
                'comp_label'       => 'vs yesterday',
                'views'            => (int) $today_totals->total_views,
                'visitors'         => (int) $today_totals->unique_visitors,
                'sessions'         => (int) $today_sessions->total_sessions,
                'engaged'          => max( 0, (int) $today_sessions->total_sessions - (int) ( $today_sessions->bounce_sessions ?? 0 ) ),
                'views_pct'        => $ov_trend_pct( (int) $today_totals->total_views,     (int) $yest_totals->total_views ),
                'visitors_pct'     => $ov_trend_pct( (int) $today_totals->unique_visitors, (int) $yest_totals->unique_visitors ),
                'bounce_rate'      => (int) $today_sessions->bounce_rate,
                'avg_pages'        => (float) $today_sessions->avg_views_per_session,
                'avg_duration'     => (int) $today_sessions->avg_duration_seconds,
                'comp_bounce'      => (int) $yest_sessions->bounce_rate,
                'comp_avg_pages'   => (float) $yest_sessions->avg_views_per_session,
                'comp_avg_duration'=> (int) $yest_sessions->avg_duration_seconds,
                'has_sessions'     => $today_sessions->total_sessions > 0,
            ),
            array(
                'label'            => 'This Week',
                'range_key'        => '7days',
                'comp_label'       => 'vs prev week',
                'views'            => (int) $week_totals->total_views,
                'visitors'         => (int) $week_totals->unique_visitors,
                'sessions'         => (int) $week_sessions->total_sessions,
                'engaged'          => max( 0, (int) $week_sessions->total_sessions - (int) ( $week_sessions->bounce_sessions ?? 0 ) ),
                'views_pct'        => $ov_trend_pct( (int) $week_totals->total_views,     (int) $prev_week_totals->total_views ),
                'visitors_pct'     => $ov_trend_pct( (int) $week_totals->unique_visitors, (int) $prev_week_totals->unique_visitors ),
                'bounce_rate'      => (int) $week_sessions->bounce_rate,
                'avg_pages'        => (float) $week_sessions->avg_views_per_session,
                'avg_duration'     => (int) $week_sessions->avg_duration_seconds,
                'comp_bounce'      => (int) $prev_week_sessions->bounce_rate,
                'comp_avg_pages'   => (float) $prev_week_sessions->avg_views_per_session,
                'comp_avg_duration'=> (int) $prev_week_sessions->avg_duration_seconds,
                'has_sessions'     => $week_sessions->total_sessions > 0,
            ),
            array(
                'label'            => 'Last 30 Days',
                'range_key'        => '30days',
                'comp_label'       => 'vs prev 30 days',
                'views'            => (int) $month_totals->total_views,
                'visitors'         => (int) $month_totals->unique_visitors,
                'sessions'         => (int) $month_sessions->total_sessions,
                'engaged'          => max( 0, (int) $month_sessions->total_sessions - (int) ( $month_sessions->bounce_sessions ?? 0 ) ),
                'views_pct'        => $ov_trend_pct( (int) $month_totals->total_views,     (int) $prev_month_totals->total_views ),
                'visitors_pct'     => $ov_trend_pct( (int) $month_totals->unique_visitors, (int) $prev_month_totals->unique_visitors ),
                'bounce_rate'      => (int) $month_sessions->bounce_rate,
                'avg_pages'        => (float) $month_sessions->avg_views_per_session,
                'avg_duration'     => (int) $month_sessions->avg_duration_seconds,
                'comp_bounce'      => (int) $prev_month_sessions->bounce_rate,
                'comp_avg_pages'   => (float) $prev_month_sessions->avg_views_per_session,
                'comp_avg_duration'=> (int) $prev_month_sessions->avg_duration_seconds,
                'has_sessions'     => $month_sessions->total_sessions > 0,
            ),
            array(
                'label'            => 'All Time',
                'range_key'        => '90days',
                'comp_label'       => '',
                'views'            => (int) $alltime_totals->total_views,
                'visitors'         => (int) $alltime_totals->unique_visitors,
                'sessions'         => null,
                'engaged'          => null,
                'views_pct'        => null,
                'visitors_pct'     => null,
                'bounce_rate'      => null,
                'avg_pages'        => null,
                'avg_duration'     => null,
                'comp_bounce'      => null,
                'comp_avg_pages'   => null,
                'comp_avg_duration'=> null,
                'has_sessions'     => false,
            ),
        );

        // Inline flag-emoji builder — converts ISO 3166-1 alpha-2 to regional indicator pair
        $ov_flag = function( $cc ) {
            if ( ! $cc || strlen( $cc ) < 2 ) return '';
            $cc = strtoupper( substr( $cc, 0, 2 ) );
            $out = '';
            foreach ( str_split( $cc ) as $ch ) {
                $p    = 0x1F1E6 + ord( $ch ) - 65;
                $out .= chr( 0xF0 | ( $p >> 18 ) )
                      . chr( 0x80 | ( ( $p >> 12 ) & 0x3F ) )
                      . chr( 0x80 | ( ( $p >> 6  ) & 0x3F ) )
                      . chr( 0x80 | (   $p         & 0x3F ) );
            }
            return $out;
        };

        $ov_trail = GreenOrbStatistics_Breadcrumbs::append( [], 'greenorb-statistics', 'Overview', admin_url( 'admin.php?page=greenorb-statistics' ) );

        $nav_sections = array(
            array( 'label' => '📈 Reports',         'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-reports' ),       $ov_trail ), 'desc' => 'Traffic over time, charts & export' ),
            array( 'label' => '👥 Visitors',         'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitors' ),      $ov_trail ), 'desc' => 'Individual visitor profiles' ),
            array( 'label' => '🔗 Referrers',  'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-referrers' ),     $ov_trail ), 'desc' => 'Where your visitors come from' ),
            array( 'label' => '🌍 Geography',        'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-geography' ),     $ov_trail ), 'desc' => 'Countries & regions' ),
            array( 'label' => '📱 Devices',          'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-devices' ),       $ov_trail ), 'desc' => 'Browsers, OS & screen sizes' ),
            array( 'label' => '🚪 Entry & Exit',     'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-entry-exit' ),    $ov_trail ), 'desc' => 'First and last pages per session' ),
            array( 'label' => '🗺 Journeys',         'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-journeys' ),      $ov_trail ), 'desc' => 'Multi-page navigation paths' ),
            array( 'label' => '⏱ Sessions',          'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-sessions' ),      $ov_trail ), 'desc' => 'Paginated session list with filters' ),
            array( 'label' => '🔴 Broken Pages',     'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-broken-pages' ),  $ov_trail ), 'desc' => '404 errors & referrers' ),
            array( 'label' => '📧 Email Reports',    'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-email-reports' ), $ov_trail ), 'desc' => 'Scheduled summary emails' ),
        );
        // Only advertise a section whose module is actually installed. Listing one
        // unconditionally sends every visitor to a page this build doesn't register,
        // which lands on WordPress's bare "not allowed to access" screen.
        if ( class_exists( 'GreenOrbStatistics_Goals_Module' ) ) {
            $nav_sections[] = array( 'label' => '🎯 Goals', 'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-goals' ), $ov_trail ), 'desc' => 'Conversions & goal funnels' );
        }
        if ( class_exists( 'GreenOrbStatistics_WebVitals_Module' ) ) {
            $nav_sections[] = array( 'label' => '⚡ Web Vitals', 'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-web-vitals' ), $ov_trail ), 'desc' => 'LCP, CLS, INP & TTFB scores' );
        }
        // WooCommerce analytics — active store AND this build ships the module.
        if ( GreenOrbStatistics_Module_Loader::woo_analytics_available() ) {
            $nav_sections[] = array( 'label' => '🛒 WooCommerce', 'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-woo-overview' ), $ov_trail ), 'desc' => 'Revenue, orders & product performance' );
        }
        if ( current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            $nav_sections[] = array( 'label' => '⚙️ Settings & Privacy', 'url' => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-settings' ), $ov_trail ), 'desc' => 'Configuration, GDPR erasure' );
        }

        $ref_type_labels = array( 'search' => 'Search', 'social' => 'Social', 'ai' => 'AI', 'other' => 'Other' );


        // ── Pre-process top content rows ─────────────────────────────────────────
        $processed_content = array();
        foreach ( $top_content as $row ) {
            $adm_pt = isset( $row->page_type ) ? $row->page_type : 'single';
            if ( $adm_pt === 'single' && (int) $row->post_id > 0 ) {
                $adm_post = get_post( (int) $row->post_id );
                if ( ! $adm_post || ! in_array( $adm_post->post_status, array( 'publish', 'private' ), true ) ) continue;
                $adm_title      = $adm_post->post_title ?: '(Untitled)';
                $adm_link       = get_permalink( $adm_post->ID );
                $adm_pt_obj     = get_post_type_object( $adm_post->post_type );
                $adm_type       = $adm_pt_obj ? $adm_pt_obj->labels->singular_name
                                               : ucfirst( str_replace( '_', ' ', $adm_post->post_type ) );
                $adm_slug       = $adm_post->post_type;
                $adm_recent     = GreenOrbStatistics_Database::get_unique_visitors_for_range( (int) $row->post_id, $from, $to );
                $adm_detail_url = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-post-detail&post_id=' . (int) $row->post_id . '&range=' . $ov_range . '&from=' . $from . '&to=' . $to ), $ov_trail );
            } else {
                $adm_title      = GreenOrbStatistics_PageType::get_label( $adm_pt );
                $adm_link       = GreenOrbStatistics_PageType::get_archive_url( $adm_pt );
                $adm_type       = 'Archive';
                $adm_slug       = 'archive';
                $adm_recent     = GreenOrbStatistics_Database::get_unique_visitors_for_range_archive( $adm_pt, $from, $to );
                $adm_detail_url = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-post-detail&page_type=' . urlencode( $adm_pt ) . '&range=' . $ov_range . '&from=' . $from . '&to=' . $to ), $ov_trail );
            }
            if ( $adm_slug === 'post' )         { $adm_type_class = 'greenorb-badge--post'; }
            elseif ( $adm_slug === 'page' )      { $adm_type_class = 'greenorb-badge--page'; }
            elseif ( $adm_slug === 'product' )   { $adm_type_class = 'greenorb-badge--product'; }
            elseif ( $adm_slug === 'archive' )   { $adm_type_class = 'greenorb-badge--archive'; }
            else                                 { $adm_type_class = 'greenorb-badge--cpt'; }
            $adm_post_key = ( $adm_pt === 'single' && (int) $row->post_id > 0 )
                ? $row->post_id . '|single'
                : $row->post_id . '|' . $adm_pt;
            $processed_content[] = array(
                'title'        => $adm_title,
                'link'         => $adm_link,
                'type'         => $adm_type,
                'type_slug'    => $adm_slug,
                'type_class'   => $adm_type_class,
                'visits'       => (int) $row->total_views,
                'recent'       => $adm_recent,
                'avg_duration' => $avg_duration_map[ $adm_post_key ] ?? null,
                'detail_url'   => $adm_detail_url,
            );
        }

        // ── Pre-process referrers — build a clean array (do not mutate the raw objects) ──
        $processed_referrers = array();
        foreach ( $referrers as $raw_ref ) {
            $processed_referrers[] = array(
                'referrer_host'   => (string) $raw_ref->referrer_host,
                'referrer_type'   => (string) $raw_ref->referrer_type,
                'view_count'      => (int) $raw_ref->view_count,
                'unique_visitors' => (int) $raw_ref->unique_visitors,
                'ref_detail_url'  => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page'          => 'greenorb-visits',
                    'referrer_host' => $raw_ref->referrer_host,
                    'range'         => $ov_range,
                    'from'          => $from,
                    'to'            => $to,
                ), admin_url( 'admin.php' ) ), $ov_trail ),
            );
        }

        // ── Pre-process countries ─────────────────────────────────────────────────
        foreach ( $countries as $ctry ) {
            $ctry->flag           = GreenOrbStatistics_Geography_Module::flag( $ctry->country_code );
            $ctry->geo_detail_url = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                'page'    => 'greenorb-visits',
                'country' => $ctry->country_code,
                'range'   => $ov_range,
                'from'    => $from,
                'to'      => $to,
            ), admin_url( 'admin.php' ) ), $ov_trail );
        }

        // ── Pre-process media rows ────────────────────────────────────────────────
        // Resolve each track/file to the page it is played/downloaded from most,
        // so the Track/File cell links to where the media lives, not the raw URL.
        $ov_media_pages = $has_events
            ? GreenOrbStatistics_Events::get_source_pages( array_column( $ov_media, 'event_target' ), $from, $to )
            : array();
        $processed_media = array();
        foreach ( $ov_media as $row ) {
            $target = $row->event_target;
            if ( $row->media_type === 'play' && class_exists( 'GreenOrbStatistics_Reports_Module' ) ) {
                $filename = GreenOrbStatistics_Reports_Module::play_label( $target );
            } else {
                $filename = basename( (string) @wp_parse_url( $target, PHP_URL_PATH ) );
                if ( ! $filename ) $filename = $target;
            }
            $ext = strtolower( pathinfo( $filename, PATHINFO_EXTENSION ) );
            if ( $row->media_type === 'play' ) {
                if ( in_array( $ext, array( 'mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a' ), true ) )         { $ml = '🎵 Music Play'; $mclass = 'greenorb-badge--play-music'; }
                elseif ( in_array( $ext, array( 'mp4', 'webm', 'ogv', 'avi', 'mov', 'm4v' ), true ) )     { $ml = '🎬 Video Play'; $mclass = 'greenorb-badge--play-video'; }
                else                                                                                        { $ml = '▶️ Play';        $mclass = 'greenorb-badge--play-other'; }
            } else {
                if ( $ext === 'pdf' )                                                                       { $ml = '📄 PDF';         $mclass = 'greenorb-badge--dl-pdf'; }
                elseif ( in_array( $ext, array( 'mp3', 'wav', 'ogg', 'flac', 'aac', 'm4a' ), true ) )     { $ml = '🎵 Audio';       $mclass = 'greenorb-badge--dl-audio'; }
                elseif ( in_array( $ext, array( 'mp4', 'webm', 'ogv', 'avi', 'mov', 'm4v' ), true ) )     { $ml = '🎬 Video';       $mclass = 'greenorb-badge--dl-video'; }
                elseif ( in_array( $ext, array( 'zip', 'tar', 'gz', 'rar', '7z' ), true ) )               { $ml = '📦 Archive';     $mclass = 'greenorb-badge--dl-archive'; }
                else                                                                                        { $ml = '📥 Download';    $mclass = 'greenorb-badge--dl-other'; }
            }
            $processed_media[] = array(
                'target'          => $target,
                'page_url'        => $ov_media_pages[ $target ] ?? '',
                'filename'        => $filename,
                'label'           => $ml,
                'type_class'      => $mclass,
                'media_type'      => $row->media_type,
                'visits'          => (int) $row->count,
                'unique_visitors' => (int) $row->unique_visitors,
                'detail_url'      => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array(
                    'page'         => 'greenorb-visits',
                    'event_type'   => $row->media_type,
                    'event_target' => $target,
                    'range'        => $ov_range,
                    'from'         => $from,
                    'to'           => $to,
                ), admin_url( 'admin.php' ) ), $ov_trail ),
            );
        }

        // ── Process recent page views (activity feed) ─────────────────────────────
        $ov_browser_map  = array( 'chrome' => 'Chrome', 'firefox' => 'Firefox', 'safari' => 'Safari', 'edge' => 'Edge', 'opera' => 'Opera', 'other' => 'Other' );
        $ov_device_map   = array( 'mobile' => 'Mobile', 'tablet' => 'Tablet', 'desktop' => 'Desktop', 'unknown' => '—' );
        $ov_now_ts       = current_time( 'timestamp' );
        $processed_recent = array();
        foreach ( $ov_recent_rows as $rv_row ) {
            $rv_pt = $rv_row->page_type ?? 'single';
            if ( $rv_pt === 'single' && (int) $rv_row->post_id > 0 ) {
                $rv_post  = get_post( (int) $rv_row->post_id );
                $rv_title = $rv_post ? $rv_post->post_title : '(Unknown)';
                $rv_url   = $rv_post ? (string) get_permalink( $rv_post->ID ) : '';
            } elseif ( $rv_pt === 'search' && ! empty( $rv_row->search_query ) ) {
                $rv_title = 'Search: "' . $rv_row->search_query . '"';
                $rv_url   = (string) GreenOrbStatistics_PageType::get_archive_url( $rv_pt );
            } else {
                $rv_title = GreenOrbStatistics_PageType::get_label( $rv_pt );
                $rv_url   = (string) GreenOrbStatistics_PageType::get_archive_url( $rv_pt );
            }
            $rv_diff = max( 0, $ov_now_ts - (int) strtotime( $rv_row->visited_at ) );
            if ( $rv_diff < 60 )        { $rv_time = 'just now'; }
            elseif ( $rv_diff < 3600 )  { $rv_time = (int) round( $rv_diff / 60 ) . 'm ago'; }
            elseif ( $rv_diff < 86400 ) { $rv_time = (int) round( $rv_diff / 3600 ) . 'h ago'; }
            else                         { $rv_time = (int) round( $rv_diff / 86400 ) . 'd ago'; }
            $rv_browser_key     = strtolower( (string) ( $rv_row->browser ?? 'other' ) );
            $rv_device_key      = strtolower( (string) ( $rv_row->device_type ?? 'unknown' ) );
            $rv_hash            = (string) ( $rv_row->visitor_hash ?? '' );
            $processed_recent[] = array(
                'time'         => $rv_time,
                'visitor_chip' => class_exists( 'GreenOrbStatistics_Reports_Module' )
                    ? GreenOrbStatistics_Reports_Module::visitor_chip_html(
                        $rv_hash,
                        0,
                        // Stamp the Overview trail so the visitor page can link back.
                        GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $rv_hash ) ), $ov_trail )
                    )
                    : esc_html( substr( $rv_hash, 0, 8 ) ),
                'flag'         => $ov_flag( $rv_row->country_code ?? '' ),
                'country'      => GreenOrbStatistics_Geo_Detector::get_country_name( $rv_row->country_code ?? '' ),
                'referrer'     => self::recent_referrer_html( $rv_row ),
                'device'       => $ov_device_map[ $rv_device_key ] ?? ucfirst( $rv_row->device_type ?? '—' ),
                'browser'      => $ov_browser_map[ $rv_browser_key ] ?? ucfirst( $rv_row->browser ?? 'Other' ),
                'title'        => $rv_title,
                'url'          => $rv_url,
            );
        }

        // ── Build sparkline (last 30 days, compact trend) ─────────────────────
        $ov_line_cfg = GreenOrbStatistics_Chart_Helper::sparkline_chart( $from, $to, $ov_daily_rows );

        // ── Report URLs (pre-select last 30 days when clicking through) ──────────
        $report_args     = array( 'range' => '30days' );
        $full_report_url  = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-all-posts' )    + $report_args, admin_url( 'admin.php' ) ), $ov_trail );
        // The "All … by Traffic" report is scoped to one post type at a time, so the
        // merged Top-5 table needs a button per type — mirroring the Reports dashboard,
        // where each per-type table has its own "View all <type> →" link.
        $posts_report_url = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-all-posts', 'post_type' => 'post' ) + $report_args, admin_url( 'admin.php' ) ), $ov_trail );
        $pages_report_url = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-all-posts', 'post_type' => 'page' ) + $report_args, admin_url( 'admin.php' ) ), $ov_trail );
        $ref_report_url   = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-referrers' )    + $report_args, admin_url( 'admin.php' ) ), $ov_trail );
        $geo_report_url   = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-geography' )    + $report_args, admin_url( 'admin.php' ) ), $ov_trail );
        $media_report_url = GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-media-plays' )  + $report_args, admin_url( 'admin.php' ) ), $ov_trail );

        // ── Per-card report URLs — each period card opens Reports pre-filtered to its range
        foreach ( $ov_periods as &$ov_p ) {
            $ov_p['report_url'] = GreenOrbStatistics_Breadcrumbs::stamp(
                add_query_arg( array( 'page' => 'greenorb-reports', 'range' => $ov_p['range_key'] ), admin_url( 'admin.php' ) ),
                $ov_trail
            );
        }
        unset( $ov_p );

        $ov_registry    = self::get_overview_panel_registry();
        $ov_user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'overview_hub', $ov_registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'overview_hub' );

        $ov_ajax_url_json   = wp_json_encode( admin_url( 'admin-ajax.php' ) );
        $ov_live_nonce_json = wp_json_encode( wp_create_nonce( 'greenorb_statistics_live_visitors' ) );
        $ov_rv_nonce_json   = wp_json_encode( wp_create_nonce( 'greenorb_statistics_recent_views' ) );

        // Filtered-traffic receipt under the period cards. Honest counts look
        // LOWER than bot-inflated competitors' side by side, and users read
        // the difference as missed visits — so the headline numbers carry the
        // receipt: how many hits were rejected as automated traffic. Only
        // bot-type rejection reasons count (see bot_exclusion_reasons());
        // privacy/housekeeping exclusions are the owner's own choices, not
        // defended traffic. Window matches get_exclusion_summary(): last 7
        // days, today inclusive.
        $ov_filtered_today = current_time( 'Y-m-d' );
        $ov_filtered_week  = GreenOrbStatistics_Database::get_bot_filtered_count(
            gmdate( 'Y-m-d', (int) strtotime( $ov_filtered_today . ' -6 days' ) ),
            $ov_filtered_today
        );
        $ov_filtered_url = current_user_can( GreenOrbStatistics_Capabilities::MANAGE )
            ? GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-settings' ), $ov_trail ) . '#greenorb-tab-bots'
            : '';

        // Bot Activity panel — top bot-rejection reasons this week, plus the
        // behavioural-scan verdicts (flagged visitors + when it last ran).
        $ov_bot_reasons   = GreenOrbStatistics_Database::bot_exclusion_reasons();
        $ov_bot_labels    = GreenOrbStatistics_Database::exclusion_reason_labels();
        $ov_bot_breakdown = array();
        foreach ( GreenOrbStatistics_Database::get_exclusion_summary( 7 ) as $ov_excl_reason => $ov_excl_counts ) {
            if ( in_array( $ov_excl_reason, $ov_bot_reasons, true ) && $ov_excl_counts['window'] > 0 ) {
                $ov_bot_breakdown[] = array(
                    'label' => $ov_bot_labels[ $ov_excl_reason ] ?? $ov_excl_reason,
                    'count' => (int) $ov_excl_counts['window'],
                );
            }
        }
        // get_exclusion_summary is already ordered by window desc; keep top 4.
        $ov_bot_breakdown = array_slice( $ov_bot_breakdown, 0, 4 );
        $ov_bot_flagged   = class_exists( 'GreenOrbStatistics_Bot_Scanner' ) ? GreenOrbStatistics_Bot_Scanner::flagged_count() : 0;
        $ov_bot_last_scan = class_exists( 'GreenOrbStatistics_Job_Runner' ) ? GreenOrbStatistics_Job_Runner::last_run( 'bot_scan' ) : 0;
        $ov_visitors_url  = GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitors' ), $ov_trail );

        $nvr_new   = (int) $nvr->new_visitors;
        $nvr_ret   = (int) $nvr->returning_visitors;
        $nvr_total = $nvr_new + $nvr_ret;
        $nvr_new_pct = $nvr_total > 0 ? (int) round( $nvr_new / $nvr_total * 100 ) : 0;
        $nvr_ret_pct = $nvr_total > 0 ? 100 - $nvr_new_pct : 0;

        GreenOrbStatistics_View::page( 'popular-posts/overview', array(
            'periods'           => $ov_periods,
            'nav_sections'      => $nav_sections,
            'line_chart'        => $ov_line_cfg,
            'full_report_url'   => $full_report_url,
            'posts_report_url'  => $posts_report_url,
            'pages_report_url'  => $pages_report_url,
            'ref_report_url'    => $ref_report_url,
            'geo_report_url'    => $geo_report_url,
            'media_report_url'  => $media_report_url,
            // Gates the link to the media report. The panel above shows play and
            // download events the free Events module records; the dedicated report
            // it links to only exists where the media module is installed.
            'show_media_report' => GreenOrbStatistics_Module_Loader::is_enabled( 'GreenOrbStatistics_Media_Report_Module' ),
            'visitors_url'      => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-visitors' ) + $report_args, admin_url( 'admin.php' ) ), $ov_trail ),
            'devices_url'       => GreenOrbStatistics_Breadcrumbs::stamp( add_query_arg( array( 'page' => 'greenorb-devices' )  + $report_args, admin_url( 'admin.php' ) ), $ov_trail ),
            'reports_url'       => $full_report_url,
            'top_content'       => $processed_content,
            'referrers'         => $processed_referrers,
            'countries'         => $countries,
            'ov_media'          => $processed_media,
            'ref_type_labels'   => $ref_type_labels,
            'ov_mobile_pct'     => $ov_mobile_pct,
            'ov_tablet_pct'     => $ov_tablet_pct,
            'ov_desktop_pct'    => $ov_desktop_pct,
            'nvr_new'           => $nvr_new,
            'nvr_ret'           => $nvr_ret,
            'nvr_total'         => $nvr_total,
            'nvr_new_pct'       => $nvr_new_pct,
            'nvr_ret_pct'       => $nvr_ret_pct,
            'ajax_url_json'     => $ov_ajax_url_json,
            'live_nonce_json'   => $ov_live_nonce_json,
            'rv_nonce_json'     => $ov_rv_nonce_json,
            'recent_views'      => $processed_recent,
            'ov_filtered_week'  => $ov_filtered_week,
            'ov_filtered_url'   => $ov_filtered_url,
            'ov_bot_breakdown'  => $ov_bot_breakdown,
            'ov_bot_flagged'    => $ov_bot_flagged,
            'ov_bot_last_scan'  => $ov_bot_last_scan,
            'ov_visitors_url'   => $ov_visitors_url,
            'ov_conversion'     => $ov_conversion,
            'ov_loyalty'        => $ov_loyalty,
            'layout_order'      => $ov_user_layout['order'],
            'layout_hidden'     => $ov_user_layout['hidden'],
            'layout_registry'   => $ov_registry,
            'layout_widths'     => $ov_user_layout['widths'],
            'layout_visible_rows' => $ov_user_layout['visible_rows'],
        ) );
    }

    /**
     * Panel registry for the Overview page.
     */
    private static function get_overview_panel_registry(): array {
        return array(
            'nav_hub'         => array( 'label' => '🧭 Navigation Hub',          'can_hide' => true,  'default_order' => 1 ),
            // Always visible — the core daily-check panels
            'stat_cards'      => array( 'label' => '📊 Period Summary',          'can_hide' => false, 'default_order' => 2 ),
            'traffic_chart'   => array( 'label' => '📈 Traffic Chart',           'can_hide' => false, 'default_order' => 3 ),
            'live_count'      => array( 'label' => '🟢 Live Visitors',           'can_hide' => true,  'default_order' => 4 ),
            'recent_views'    => array( 'label' => '🕐 Recent Page Views',       'can_hide' => true,  'default_order' => 5 ),
            'top_content'     => array( 'label' => '🏆 Top Content',             'can_hide' => true,  'default_order' => 6 ),
            'traffic_sources' => array( 'label' => '🔗 Referrers',         'can_hide' => true,  'default_order' => 7 ),
            'countries'       => array( 'label' => '🌍 Top Countries',           'can_hide' => true,  'default_order' => 8 ),
            // Supplementary panels — shown by default; users can hide via Customize Layout.
            'nvr'                 => array( 'label' => '🔄 New vs Returning',    'can_hide' => true,  'default_order' => 9 ),
            'mobile_share'        => array( 'label' => '📱 Device Breakdown',    'can_hide' => true,  'default_order' => 10 ),
            'media'               => array( 'label' => '🎵 Media & Downloads',   'can_hide' => true,  'default_order' => 11 ),
            'engagement_snapshot' => array( 'label' => '💡 Engagement Snapshot', 'can_hide' => true,  'default_order' => 12 ),
            'bot_activity'        => array( 'label' => '🛡 Bot Activity',        'can_hide' => true,  'default_order' => 13 ),
        );
    }


    // ── Recent Views AJAX ────────────────────────────────────────────────

    /**
     * Format the "Referrer" cell for a Recent Page Views row: an icon by
     * referrer type plus the host, or "Direct" when there is no referrer.
     * Returns pre-escaped HTML (matches the Sessions/Visitors source styling).
     */
    private static function recent_referrer_html( object $row ): string {
        $host = (string) ( $row->referrer_host ?? '' );
        if ( $host === '' ) {
            return '<span class="greenorb-muted-em">Direct</span>';
        }
        $icons = array( 'search' => '🔍', 'social' => '📣', 'ai' => '🤖', 'other' => '🔗' );
        $type  = strtolower( (string) ( $row->referrer_type ?? '' ) );
        $label = ( $icons[ $type ] ?? '🔗' ) . ' ' . esc_html( $host );
        if ( ! class_exists( 'GreenOrbStatistics_Reports_Module' ) ) {
            return $label;
        }
        return GreenOrbStatistics_Reports_Module::referrer_link( $host, $label );
    }

    public static function ajax_recent_views(): void {
        if ( ! check_ajax_referer( 'greenorb_statistics_recent_views', '_wpnonce', false ) ) {
            wp_send_json_error( 'Invalid nonce', 403 );
        }
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::VIEW ) ) {
            wp_send_json_error( 'Unauthorised', 403 );
        }
        $rows    = GreenOrbStatistics_Database::get_recent_page_views( 20 );
        $now_ts  = current_time( 'timestamp' );
        $bmap    = array( 'chrome' => 'Chrome', 'firefox' => 'Firefox', 'safari' => 'Safari', 'edge' => 'Edge', 'opera' => 'Opera', 'other' => 'Other' );
        $dmap    = array( 'mobile' => 'Mobile', 'tablet' => 'Tablet', 'desktop' => 'Desktop', 'unknown' => '—' );
        $flag_fn = function( $cc ) {
            if ( ! $cc || strlen( $cc ) < 2 ) return '';
            $cc  = strtoupper( substr( $cc, 0, 2 ) );
            $out = '';
            foreach ( str_split( $cc ) as $ch ) {
                $p    = 0x1F1E6 + ord( $ch ) - 65;
                $out .= chr( 0xF0 | ( $p >> 18 ) )
                      . chr( 0x80 | ( ( $p >> 12 ) & 0x3F ) )
                      . chr( 0x80 | ( ( $p >> 6  ) & 0x3F ) )
                      . chr( 0x80 | (   $p         & 0x3F ) );
            }
            return $out;
        };
        $out = array();
        foreach ( $rows as $rv ) {
            $pt = $rv->page_type ?? 'single';
            if ( $pt === 'single' && (int) $rv->post_id > 0 ) {
                $post  = get_post( (int) $rv->post_id );
                $title = $post ? (string) $post->post_title : '(Unknown)';
                $url   = $post ? (string) get_permalink( $post->ID ) : '';
            } elseif ( $pt === 'search' && ! empty( $rv->search_query ) ) {
                $title = 'Search: "' . $rv->search_query . '"';
                $url   = (string) GreenOrbStatistics_PageType::get_archive_url( $pt );
            } else {
                $title = GreenOrbStatistics_PageType::get_label( $pt );
                $url   = (string) GreenOrbStatistics_PageType::get_archive_url( $pt );
            }
            $diff = max( 0, $now_ts - (int) strtotime( $rv->visited_at ) );
            if ( $diff < 60 )        { $t = 'just now'; }
            elseif ( $diff < 3600 )  { $t = (int) round( $diff / 60 ) . 'm ago'; }
            elseif ( $diff < 86400 ) { $t = (int) round( $diff / 3600 ) . 'h ago'; }
            else                      { $t = (int) round( $diff / 86400 ) . 'd ago'; }
            $bkey  = strtolower( (string) ( $rv->browser      ?? 'other' ) );
            $dkey  = strtolower( (string) ( $rv->device_type  ?? 'unknown' ) );
            $hash  = (string) ( $rv->visitor_hash ?? '' );
            $out[] = array(
                'time'         => $t,
                'visitor_chip' => class_exists( 'GreenOrbStatistics_Reports_Module' )
                    ? GreenOrbStatistics_Reports_Module::visitor_chip_html(
                        $hash,
                        0,
                        // AJAX-refreshed rows: rebuild the Overview trail (no $ov_trail here).
                        GreenOrbStatistics_Breadcrumbs::stamp(
                            admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $hash ) ),
                            GreenOrbStatistics_Breadcrumbs::append( [], 'greenorb-statistics', 'Overview', admin_url( 'admin.php?page=greenorb-statistics' ) )
                        )
                    )
                    : esc_html( substr( $hash, 0, 8 ) ),
                'flag'         => $flag_fn( $rv->country_code ?? '' ),
                'country'      => GreenOrbStatistics_Geo_Detector::get_country_name( $rv->country_code ?? '' ),
                'referrer'     => self::recent_referrer_html( $rv ),
                'device'       => $dmap[ $dkey ]  ?? ucfirst( $rv->device_type  ?? '—' ),
                'browser'      => $bmap[ $bkey ]  ?? ucfirst( $rv->browser      ?? 'Other' ),
                'title'        => $title,
                'url'          => $url,
            );
        }
        wp_send_json_success( $out );
    }


    // ── Settings & Privacy admin page ────────────────────────────────────

    /**
     * Render the Settings & Privacy page: all plugin settings, access control,
     * GDPR data-erasure tools, and the compatibility report.
     */
    public static function render_settings(): void {
        if ( ! current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
            wp_die( esc_html__( 'You do not have permission to access this page.', 'greenorb-statistics' ) );
        }

        // Geo action flash messages (redirected here from geography form handlers)
        if ( isset( $_GET['geo_saved'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>✅ Geolocation settings saved.</p></div>';
        }
        if ( isset( $_GET['geo_dbip_downloaded'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>✅ DB-IP Lite database downloaded successfully. Geography tracking is now active — no account required! A backfill has been scheduled to fill in geo data for returning visitors.</p></div>';
        }
        if ( isset( $_GET['geo_downloaded'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>✅ GeoLite2 database downloaded successfully. Geography tracking is now active. A backfill has been scheduled to fill in geo data for returning visitors.</p></div>';
        }
        if ( isset( $_GET['geo_uploaded'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>✅ Geo database uploaded and installed. Geography tracking is now active. A backfill has been scheduled to fill in geo data for returning visitors.</p></div>';
        }
        if ( isset( $_GET['geo_backfill_scheduled'] ) ) {
            echo '<div class="notice notice-success is-dismissible"><p>✅ Geo backfill scheduled. It will run in the background via WP-Cron and fill in location data for visits made by returning visitors. Check back shortly.</p></div>';
        }
        if ( isset( $_GET['geo_city_cleared'] ) ) {
            $city_cleared = (int) $_GET['geo_city_cleared'];
            $city_left    = isset( $_GET['geo_city_left'] ) ? (int) $_GET['geo_city_left'] : 0;
            echo '<div class="notice notice-success is-dismissible"><p>✅ Town-level detail removed from '
                . esc_html( number_format_i18n( $city_cleared ) ) . ' visit record(s). Their countries are kept.'
                . ( $city_left > 0 ? ' ' . esc_html( number_format_i18n( $city_left ) ) . ' still to go — press the button again to finish.' : '' )
                . '</p></div>';
        }
        if ( isset( $_GET['geo_error'] ) ) {
            $geo_error = sanitize_text_field( wp_unslash( $_GET['geo_error'] ) );
            echo '<div class="notice notice-error is-dismissible"><p>❌ ' . esc_html( $geo_error ) . '</p></div>';
        }

        // Re-run session backfill
        if ( isset( $_POST['greenorb_statistics_rerun_session_backfill'] ) && check_admin_referer( 'greenorb_statistics_rerun_session_backfill' ) ) {
            delete_option( 'greenorb_statistics_sessions_backfilled' );
            GreenOrbStatistics_Database::backfill_sessions();
            $sess_tbl_tmp  = GreenOrbStatistics_Database::sessions_table();
            global $wpdb;
            $sess_new_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sess_tbl_tmp}" );
            echo '<div class="notice notice-success is-dismissible"><p>✅ Session backfill complete — '
                . number_format( $sess_new_count )
                . ' sessions now in the table. Historical sessions have been reconstructed from your visit data. Reload the Overview to see updated period counts.</p></div>';
        }

        // Clear error log — separate nonce-protected form
        if ( isset( $_POST['greenorb_statistics_clear_errors'] ) && check_admin_referer( 'greenorb_statistics_clear_errors' ) ) {
            if ( current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) && class_exists( 'GreenOrbStatistics_Error_Store' ) ) {
                GreenOrbStatistics_Error_Store::clear();
            }
        }

        // Manual prune trigger — separate form, same nonce
        $prune_notice = '';
        if ( isset( $_POST['greenorb_statistics_run_prune_now'] ) && check_admin_referer( 'greenorb_statistics_settings' ) ) {
            if ( current_user_can( GreenOrbStatistics_Capabilities::MANAGE ) ) {
                GreenOrbStatistics_PageViews_Module::run_prune();
                $days_kept    = (int) get_option( 'greenorb_statistics_retention_days', 365 );
                $prune_notice = '<div class="notice notice-success is-dismissible"><p><strong>GreenOrb Statistics:</strong> '
                    . 'Data retention prune completed — records older than ' . $days_kept . ' days have been removed.</p></div>';
            }
        }

        // Form submissions
        if ( isset( $_POST['greenorb_statistics_save_settings'] ) && check_admin_referer( 'greenorb_statistics_settings' ) ) {
            $retention = isset( $_POST['greenorb_statistics_retention_days'] ) ? (int) $_POST['greenorb_statistics_retention_days'] : 365;
            update_option( 'greenorb_statistics_retention_days', max( 7, min( 1095, $retention ) ) );

            // View counting — seconds before a repeat view of the same page counts
            // again (2 = every load, 1800 = once per visit). Session logic is
            // governed separately by GREENORB_STATISTICS_COOLDOWN and is not affected.
            $view_cooldown = isset( $_POST['greenorb_statistics_view_cooldown'] ) ? (int) $_POST['greenorb_statistics_view_cooldown'] : 2;
            update_option( 'greenorb_statistics_view_cooldown', max( 0, min( 86400, $view_cooldown ) ) );

            $dnt = isset( $_POST['greenorb_statistics_respect_dnt'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_respect_dnt', $dnt );

            // Opt-in: record the path of external referring pages (query string is
            // always stripped at capture). Off by default.
            $track_referrer_url = isset( $_POST['greenorb_statistics_track_referrer_url'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_track_referrer_url', $track_referrer_url );

            $anonymous_mode = isset( $_POST['greenorb_statistics_anonymous_mode'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_anonymous_mode', $anonymous_mode );

            $enable_cookies = isset( $_POST['greenorb_statistics_enable_cookies'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_enable_cookies', $enable_cookies );

            $enable_local_storage = isset( $_POST['greenorb_statistics_enable_local_storage'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_enable_local_storage', $enable_local_storage );

            // How to behave before 'statistics' consent: 'anonymous' (count
            // cookielessly, default) or 'strict' (track nothing without consent).
            $consent_mode = isset( $_POST['greenorb_statistics_consent_mode'] ) ? sanitize_key( wp_unslash( $_POST['greenorb_statistics_consent_mode'] ) ) : 'anonymous';
            update_option( 'greenorb_statistics_consent_mode', $consent_mode === 'strict' ? 'strict' : 'anonymous' );

            $enable_spa = isset( $_POST['greenorb_statistics_enable_spa'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_enable_spa', $enable_spa );

            $remove_on_uninstall = isset( $_POST['greenorb_statistics_uninstall_remove_data'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_uninstall_remove_data', $remove_on_uninstall );

            $allowed_sensitivities = array( 'off', 'lenient', 'standard', 'strict' );
            $sensitivity = isset( $_POST['greenorb_statistics_bot_sensitivity'] )
                ? sanitize_key( wp_unslash( $_POST['greenorb_statistics_bot_sensitivity'] ) )
                : 'standard';
            if ( ! in_array( $sensitivity, $allowed_sensitivities, true ) ) {
                $sensitivity = 'standard';
            }
            update_option( 'greenorb_statistics_bot_sensitivity', $sensitivity );

            // Daily hit cap per visitor IP (0 = off). Catches slow crawlers the
            // per-minute rate limit can't see.
            $daily_cap = isset( $_POST['greenorb_statistics_daily_hits_threshold'] ) ? (int) $_POST['greenorb_statistics_daily_hits_threshold'] : 0;
            update_option( 'greenorb_statistics_daily_hits_threshold', max( 0, min( 100000, $daily_cap ) ) );

            // Referrer-spam filter (on by default) and the owner's own bot keywords.
            update_option( GreenOrbStatistics_Bot_Detector::OPT_REFERRER_SPAM, empty( $_POST['greenorb_statistics_block_referrer_spam'] ) ? 0 : 1 );
            $keywords = isset( $_POST['greenorb_statistics_bot_keywords'] ) ? sanitize_textarea_field( wp_unslash( $_POST['greenorb_statistics_bot_keywords'] ) ) : '';
            update_option( GreenOrbStatistics_Bot_Detector::OPT_KEYWORDS, implode( "\n", GreenOrbStatistics_Bot_Detector::parse_keywords( $keywords ) ) );

            // Opt-in for the weekly bot-list fetch. Unticked = no scheduled
            // request ever leaves the site.
            update_option(
                GreenOrbStatistics_Bot_List_Updater::OPTION_AUTO,
                ! empty( $_POST['greenorb_statistics_bot_list_auto_update'] ) ? 1 : 0
            );
            GreenOrbStatistics_Bot_List_Updater::schedule_cron();

            if ( class_exists( 'GreenOrbStatistics_Events_Module' ) ) {
                $raw_paths   = isset( $_POST['greenorb_statistics_affiliate_paths'] )
                    ? sanitize_textarea_field( wp_unslash( $_POST['greenorb_statistics_affiliate_paths'] ) )
                    : '';
                $clean_paths = array();
                foreach ( ( preg_split( '/[\r\n,]+/', $raw_paths, -1, PREG_SPLIT_NO_EMPTY ) ?: array() ) as $p ) {
                    $p = trim( $p );
                    if ( $p === '' ) continue;
                    if ( preg_match( '#^https?://#i', $p ) ) {
                        $p = (string) wp_parse_url( $p, PHP_URL_PATH );
                    }
                    $p = strtolower( $p );
                    if ( $p === '' || $p[0] !== '/' ) $p = '/' . $p;
                    if ( substr( $p, -1 ) !== '/' ) $p .= '/';
                    if ( preg_match( '#^(/[a-z0-9._/-]+)+/$#', $p ) ) {
                        $clean_paths[] = $p;
                    }
                }
                update_option( 'greenorb_statistics_affiliate_paths', implode( "\n", array_unique( $clean_paths ) ) );
            }

            // The Pretty Links row is only printed while Pretty Links is active.
            // Without its marker field an unticked box would be indistinguishable
            // from an absent row, and saving would switch the setting off.
            if ( class_exists( 'GreenOrbStatistics_Pretty_Links' ) && ! empty( $_POST['greenorb_statistics_track_pretty_links_shown'] ) ) {
                update_option(
                    GreenOrbStatistics_Pretty_Links::OPTION_ENABLED,
                    ! empty( $_POST[ GreenOrbStatistics_Pretty_Links::OPTION_ENABLED ] ) ? 1 : 0
                );
                GreenOrbStatistics_Pretty_Links::flush_cache();
            }

            $raw_ips = isset( $_POST['greenorb_statistics_excluded_ips'] )
                ? sanitize_textarea_field( wp_unslash( $_POST['greenorb_statistics_excluded_ips'] ) )
                : '';
            $clean_ips = array();
            foreach ( explode( "\n", $raw_ips ) as $line ) {
                $line = trim( $line );
                if ( $line === '' ) continue;
                if ( preg_match( '/^[\d.:a-fA-F]+(\/\d{1,3})?$/', $line ) ) {
                    $ip_part = explode( '/', $line )[0];
                    if ( filter_var( $ip_part, FILTER_VALIDATE_IP ) ) {
                        $clean_ips[] = $line;
                    }
                }
            }
            update_option( 'greenorb_statistics_excluded_ips', implode( "\n", $clean_ips ) );

            // Roles whose logged-in users are excluded from tracking.
            $all_role_slugs = array_keys( wp_roles()->get_names() );
            $excluded_roles = ( isset( $_POST['greenorb_statistics_excluded_roles'] ) && is_array( $_POST['greenorb_statistics_excluded_roles'] ) )
                ? array_values( array_intersect( array_map( 'sanitize_key', wp_unslash( $_POST['greenorb_statistics_excluded_roles'] ) ), $all_role_slugs ) )
                : array();
            update_option( 'greenorb_statistics_excluded_roles', $excluded_roles );

            // Exclude-me cookie: mark excluded-role browsers so logged-out
            // visits from them are skipped too.
            $exclude_cookie = isset( $_POST['greenorb_statistics_exclude_cookie'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_exclude_cookie', $exclude_cookie );

            // Enabled/disabled optional feature modules.
            $optional_modules = array_keys( GreenOrbStatistics_Module_Loader::optional_modules() );
            $enabled_modules  = ( isset( $_POST['greenorb_statistics_enabled_modules'] ) && is_array( $_POST['greenorb_statistics_enabled_modules'] ) )
                ? array_intersect( array_map( 'sanitize_text_field', wp_unslash( $_POST['greenorb_statistics_enabled_modules'] ) ), $optional_modules )
                : array();
            GreenOrbStatistics_Module_Loader::set_disabled_modules( array_values( array_diff( $optional_modules, $enabled_modules ) ) );

            if ( class_exists( 'GreenOrbStatistics_Events_Module' ) ) {
                $raw_exts  = isset( $_POST['greenorb_statistics_download_extensions'] )
                    ? sanitize_text_field( wp_unslash( $_POST['greenorb_statistics_download_extensions'] ) )
                    : '';
                $ext_parts = preg_split( '/[\s,]+/', strtolower( $raw_exts ), -1, PREG_SPLIT_NO_EMPTY );
                $ext_parts = array_map( fn( $p ) => ltrim( $p, '.' ), $ext_parts );
                $ext_parts = array_filter( $ext_parts, fn( $p ) => (bool) preg_match( '/^[a-z0-9]{1,10}$/', $p ) );
                $ext_clean = implode( ',', array_values( array_unique( $ext_parts ) ) );
                update_option(
                    'greenorb_statistics_download_extensions',
                    $ext_clean !== '' ? $ext_clean : GreenOrbStatistics_Events_Module::DEFAULT_DOWNLOAD_EXTENSIONS
                );

                // Generic click tracking — CSS selectors (one per line). Stored
                // verbatim (sanitised); get_click_selectors() caps per-line length
                // and count at read time.
                $raw_click_selectors = isset( $_POST['greenorb_statistics_click_selectors'] )
                    ? sanitize_textarea_field( wp_unslash( $_POST['greenorb_statistics_click_selectors'] ) )
                    : '';
                update_option( 'greenorb_statistics_click_selectors', $raw_click_selectors );

                // Media title lookup — the one outbound request media tracking can
                // make. Opt-in, so an unchecked box means "off", not "unchanged".
                update_option(
                    'greenorb_statistics_media_title_lookup',
                    isset( $_POST['greenorb_statistics_media_title_lookup'] ) ? 1 : 0
                );
            }

            $raw_hosts  = isset( $_POST['greenorb_statistics_internal_hosts'] )
                ? sanitize_textarea_field( wp_unslash( $_POST['greenorb_statistics_internal_hosts'] ) )
                : '';
            $host_parts = preg_split( '/[\s,]+/', strtolower( $raw_hosts ), -1, PREG_SPLIT_NO_EMPTY );
            $host_parts = array_map( function( $p ) {
                if ( preg_match( '#^https?://#i', $p ) ) {
                    $p = (string) wp_parse_url( $p, PHP_URL_HOST );
                }
                return trim( $p, '/' );
            }, $host_parts );
            $host_parts = array_filter( $host_parts, fn( $p ) => $p !== '' && (bool) preg_match( '/^[a-z0-9.\-]+$/', $p ) );
            update_option( 'greenorb_statistics_internal_hosts', implode( "\n", array_values( array_unique( $host_parts ) ) ) );

            // Branding (plugin name + logo): Pro, and not on the single-site tier.
            //
            // Checked HERE and not only in the template. The fields are absent
            // from the page for anyone not entitled, but "absent from the form"
            // is not a control — a POST can be assembled by hand, and on a
            // downgrade the browser may still be showing a cached page carrying
            // the old fields. The entitlement decides, not the request.
            //
            // Still guarded on isset() as well, which is load-bearing for a
            // different reason: these two fields are absent from the form on
            // every other tab, and an unconditional write blanked a stored
            // value on every unrelated save. Do not simplify either condition
            // away.
            if ( class_exists( 'GreenOrbStatistics_Branding' ) && GreenOrbStatistics_Branding::is_available() ) {
                if ( isset( $_POST['greenorb_statistics_brand_name'] ) ) {
                    update_option( 'greenorb_statistics_brand_name', sanitize_text_field( wp_unslash( $_POST['greenorb_statistics_brand_name'] ) ) );
                }
                if ( isset( $_POST['greenorb_statistics_logo_url'] ) ) {
                    update_option( 'greenorb_statistics_logo_url', esc_url_raw( wp_unslash( $_POST['greenorb_statistics_logo_url'] ) ) );
                }
            }

            $adminbar_enabled = isset( $_POST['greenorb_statistics_adminbar_enabled'] ) ? 1 : 0;
            update_option( 'greenorb_statistics_adminbar_enabled', $adminbar_enabled );

            /**
             * The main settings form was saved. Fires after the nonce and the
             * manage capability have been checked, for fields added through
             * greenorb_statistics_settings_privacy_rows. A listener must still
             * check its own field is present before writing: other tabs post
             * this form without it.
             */
            do_action( 'greenorb_statistics_settings_saved' );

            echo '<div class="notice notice-success"><p>✅ Settings saved.</p></div>';
        }

        if ( isset( $_POST['greenorb_statistics_save_access'] ) && check_admin_referer( 'greenorb_statistics_access_control' ) ) {
            $all_slugs    = array_keys( wp_roles()->get_names() );
            $view_roles   = isset( $_POST['greenorb_statistics_view_roles'] )
                ? array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['greenorb_statistics_view_roles'] ) ), $all_slugs ) )
                : array();
            $manage_roles = isset( $_POST['greenorb_statistics_manage_roles'] )
                ? array_values( array_intersect( array_map( 'sanitize_key', (array) wp_unslash( $_POST['greenorb_statistics_manage_roles'] ) ), $all_slugs ) )
                : array();
            GreenOrbStatistics_Capabilities::apply_to_all_roles( $view_roles, $manage_roles );
            echo '<div class="notice notice-success"><p>✅ Access control updated.</p></div>';
        }

        if ( isset( $_POST['greenorb_statistics_erase_ip'] ) && check_admin_referer( 'greenorb_statistics_erase_ip' ) ) {
            $erase_ip = isset( $_POST['greenorb_statistics_ip_address'] ) ? sanitize_text_field( wp_unslash( $_POST['greenorb_statistics_ip_address'] ) ) : '';
            $erase_ua = isset( $_POST['greenorb_statistics_user_agent'] ) ? sanitize_text_field( wp_unslash( $_POST['greenorb_statistics_user_agent'] ) ) : '';
            if ( ! $erase_ip || ! filter_var( $erase_ip, FILTER_VALIDATE_IP ) ) {
                echo '<div class="notice notice-error"><p>❌ Please enter a valid IP address.</p></div>';
            } else {
                $days   = (int) get_option( 'greenorb_statistics_retention_days', 365 );
                $erased = GreenOrbStatistics_GDPR::erase_visitor( $erase_ip, $erase_ua, $days );
                if ( $erased > 0 ) {
                    echo '<div class="notice notice-success"><p>✅ Erased ' . (int) $erased . ' visit record(s) associated with that IP address. Totals from more than a week ago may still include these visits.</p></div>';
                } else {
                    echo '<div class="notice notice-warning"><p>⚠️ No records found for that IP address within the retention window (' . (int) $days . ' days). If this is a recent visitor, their records may have been created before the ip_hash upgrade — try again with their User Agent string included. Alternatively, they may have been tracked via the UUID cookie — use the <strong>Erase by UUID Cookie</strong> tool instead.</p></div>';
                }
            }
        }

        if ( isset( $_POST['greenorb_statistics_erase_uuid'] ) && check_admin_referer( 'greenorb_statistics_erase_uuid' ) ) {
            $erase_uuid = isset( $_POST['greenorb_statistics_visitor_uuid'] ) ? sanitize_text_field( wp_unslash( $_POST['greenorb_statistics_visitor_uuid'] ) ) : '';
            if ( GreenOrbStatistics_GDPR::is_valid_uuid( $erase_uuid ) ) {
                $erased = GreenOrbStatistics_GDPR::erase_by_uuid( $erase_uuid );
                echo '<div class="notice notice-success"><p>✅ Erased ' . (int) $erased . ' visit record(s) associated with that visitor UUID.'
                    . ( $erased > 0 ? ' Totals from more than a week ago may still include these visits.' : '' ) . '</p></div>';
            } else {
                echo '<div class="notice notice-error"><p>❌ Please enter a valid visitor UUID (format: xxxxxxxx-xxxx-xxxx-xxxx-xxxxxxxxxxxx).</p></div>';
            }
        }

        if ( defined( 'WP_DEBUG' ) && WP_DEBUG
             && isset( $_POST['greenorb_statistics_reset_all_data'] )
             && check_admin_referer( 'greenorb_statistics_reset_all_data' ) ) {
            global $wpdb;
            $wpdb->query( "TRUNCATE TABLE " . GreenOrbStatistics_Database::visits_table() );
            $wpdb->query( "TRUNCATE TABLE " . GreenOrbStatistics_Database::visitors_table() );
            $wpdb->query( "TRUNCATE TABLE " . GreenOrbStatistics_Database::referrers_table() );
            $wpdb->query( "TRUNCATE TABLE " . GreenOrbStatistics_Database::summary_table() );
            $wpdb->query( $wpdb->prepare(
                "DELETE FROM {$wpdb->postmeta} WHERE meta_key = %s",
                'greenorb_statistics_view_count'
            ) );
            echo '<div class="notice notice-warning"><p>⚠️ All GreenOrb Statistics data has been reset.</p></div>';
        }


        $retention               = (int) get_option( 'greenorb_statistics_retention_days', 365 );
        $view_cooldown           = (int) get_option( 'greenorb_statistics_view_cooldown', 2 );
        $exclude_cookie          = (bool) get_option( 'greenorb_statistics_exclude_cookie', 0 );
        $respect_dnt             = (bool) get_option( 'greenorb_statistics_respect_dnt', true );
        $track_referrer_url      = (bool) get_option( 'greenorb_statistics_track_referrer_url', false );
        $anonymous_mode          = (bool) get_option( 'greenorb_statistics_anonymous_mode', false );
        $enable_cookies          = (bool) get_option( 'greenorb_statistics_enable_cookies', true );
        $enable_local_storage    = (bool) get_option( 'greenorb_statistics_enable_local_storage', true );
        $enable_spa              = (bool) get_option( 'greenorb_statistics_enable_spa', false );
        $remove_on_uninstall     = (bool) get_option( 'greenorb_statistics_uninstall_remove_data', false );
        $excluded_ips            = get_option( 'greenorb_statistics_excluded_ips', '' );
        $bot_sensitivity         = get_option( 'greenorb_statistics_bot_sensitivity', 'standard' );
        $affiliate_paths         = get_option( 'greenorb_statistics_affiliate_paths', '' );
        $download_exts           = class_exists( 'GreenOrbStatistics_Events_Module' )
            ? implode( ', ', GreenOrbStatistics_Events_Module::get_download_extensions() )
            : get_option( 'greenorb_statistics_download_extensions', '' );
        $internal_hosts          = get_option( 'greenorb_statistics_internal_hosts', '' );
        $click_selectors         = get_option( 'greenorb_statistics_click_selectors', '' );

        $auto_host        = strtolower( (string) wp_parse_url( home_url(), PHP_URL_HOST ) );
        $auto_root        = preg_replace( '/^www\./', '', $auto_host );
        $current_ip       = GreenOrbStatistics_Bot_Detector::get_ip();
        $already_excluded = GreenOrbStatistics_Bot_Detector::is_ip_excluded( $current_ip, $excluded_ips );
        $bot_list_status  = class_exists( 'GreenOrbStatistics_Bot_List_Updater' )
            ? GreenOrbStatistics_Bot_List_Updater::get_status()
            : array( 'date' => '', 'count' => 0, 'next_run' => null );

        // Session table stats for the maintenance panel
        global $wpdb;
        $sess_tbl        = GreenOrbStatistics_Database::sessions_table();
        $sess_tbl_exists = (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $sess_tbl ) );
        $sess_count      = 0;
        $sess_date_min   = null;
        $sess_date_max   = null;
        if ( $sess_tbl_exists ) {
            $sess_count = (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$sess_tbl}" );
            $sess_span  = $wpdb->get_row( "SELECT MIN(DATE(started_at)) AS dmin, MAX(DATE(started_at)) AS dmax FROM {$sess_tbl}" );
            if ( $sess_span ) {
                $sess_date_min = $sess_span->dmin;
                $sess_date_max = $sess_span->dmax;
            }
        }
        $sess_backfilled = get_option( 'greenorb_statistics_sessions_backfilled', '' );

        // Geo data for the Geography Settings section
        $geo_licence_key       = get_option( 'greenorb_statistics_maxmind_key', '' );
        $geo_source            = get_option( 'greenorb_statistics_geo_source', 'auto' );
        $geo_available         = GreenOrbStatistics_Geo_Detector::is_available();
        $geo_has_city_db       = GreenOrbStatistics_Geo_Detector::has_city_db();
        $geo_db_updated        = GreenOrbStatistics_Geo_Detector::db_last_updated();
        $geo_db_age            = GreenOrbStatistics_Geo_Detector::db_age_days();
        $geo_next_update_ts    = wp_next_scheduled( 'greenorb_statistics_geo_update' );
        $geo_next_update_str   = $geo_next_update_ts
            ? get_date_from_gmt( gmdate( 'Y-m-d H:i:s', $geo_next_update_ts ), 'Y-m-d H:i' )
            : null;
        $geo_dbip_updated      = GreenOrbStatistics_Geo_Detector::dbip_db_last_updated();
        $geo_dbip_age          = GreenOrbStatistics_Geo_Detector::dbip_db_age_days();
        $geo_dbip_available    = ( $geo_dbip_updated !== null );
        $geo_cf_available      = GreenOrbStatistics_Geo_Detector::is_cloudflare_available();
        $geo_backfill_status   = get_option( 'greenorb_statistics_geo_backfill_status', '' );
        $geo_backfill_last_run = get_option( 'greenorb_statistics_geo_backfill_last_run', '' );
        $geo_backfill_total    = (int) get_option( 'greenorb_statistics_geo_backfill_total', 0 );
        $geo_backfill_next_ts  = wp_next_scheduled( 'greenorb_statistics_geo_backfill_run' );
        $geo_visits_no_geo     = GreenOrbStatistics_Database::count_visits_without_geo();
        $geo_visits_backfillable = GreenOrbStatistics_Database::count_backfillable_visits();
        $geo_country_only        = GreenOrbStatistics_Geo_Detector::country_only();
        $geo_city_detail_count   = GreenOrbStatistics_Database::count_city_detail();
        $geo_backfill_next_mins  = $geo_backfill_next_ts
            ? max( 0, (int) round( ( $geo_backfill_next_ts - time() ) / 60 ) )
            : null;

        GreenOrbStatistics_View::page( 'popular-posts/settings', array(
            'breadcrumbs'             => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title'        => 'Settings & Privacy',
            'retention'               => $retention,
            'view_cooldown'           => $view_cooldown,
            'exclude_cookie'          => $exclude_cookie,
            'exclusion_summary'       => GreenOrbStatistics_Database::get_exclusion_summary( 7 ),
            'daily_hits_threshold'    => (int) get_option( 'greenorb_statistics_daily_hits_threshold', 0 ),
            'block_referrer_spam'     => (bool) get_option( GreenOrbStatistics_Bot_Detector::OPT_REFERRER_SPAM, 1 ),
            'referrer_spam_count'     => count( GreenOrbStatistics_Bot_Detector::referrer_spam_domains() ),
            'bot_keywords'            => (string) get_option( GreenOrbStatistics_Bot_Detector::OPT_KEYWORDS, '' ),
            'last_prune'              => get_option( 'greenorb_statistics_last_prune', '' ),
            'run_prune_nonce'         => wp_create_nonce( 'greenorb_statistics_settings' ),
            'prune_notice'            => $prune_notice,
            'respect_dnt'             => $respect_dnt,
            'track_referrer_url'      => $track_referrer_url,
            'anonymous_mode'          => $anonymous_mode,
            'enable_cookies'          => $enable_cookies,
            'enable_local_storage'    => $enable_local_storage,
            'consent_mode'            => class_exists( 'GreenOrbStatistics_Privacy' ) ? GreenOrbStatistics_Privacy::consent_mode() : 'anonymous',
            'enable_spa'              => $enable_spa,
            'remove_on_uninstall'     => $remove_on_uninstall,
            'excluded_ips'            => $excluded_ips,
            'bot_sensitivity'         => $bot_sensitivity,
            'bot_list_status'         => $bot_list_status,
            'bot_list_auto_update'    => GreenOrbStatistics_Bot_List_Updater::is_auto_update_enabled(),
            'bot_list_nonce'          => wp_create_nonce( 'greenorb_statistics_refresh_bots' ),
            'affiliate_paths'         => $affiliate_paths,
            'prli_active'             => class_exists( 'GreenOrbStatistics_Pretty_Links' ) && GreenOrbStatistics_Pretty_Links::is_active(),
            'prli_enabled'            => class_exists( 'GreenOrbStatistics_Pretty_Links' ) && GreenOrbStatistics_Pretty_Links::is_enabled(),
            'prli_count'              => class_exists( 'GreenOrbStatistics_Pretty_Links' ) ? GreenOrbStatistics_Pretty_Links::count_links() : 0,
            'prli_max'                => class_exists( 'GreenOrbStatistics_Pretty_Links' ) ? GreenOrbStatistics_Pretty_Links::MAX_SLUGS : 0,
            'download_exts'           => $download_exts,
            'download_exts_default'   => class_exists( 'GreenOrbStatistics_Events_Module' ) ? GreenOrbStatistics_Events_Module::DEFAULT_DOWNLOAD_EXTENSIONS : '',
            'internal_hosts'          => $internal_hosts,
            'click_selectors'         => $click_selectors,
            'media_title_lookup'      => (bool) get_option( 'greenorb_statistics_media_title_lookup', false ),
            'auto_host'               => $auto_host,
            'auto_root'               => $auto_root,
            'current_ip'              => $current_ip,
            'already_excluded'        => $already_excluded,
            'all_roles'               => wp_roles()->get_names(),
            'view_roles'              => GreenOrbStatistics_Capabilities::get_view_roles(),
            'manage_roles'            => GreenOrbStatistics_Capabilities::get_manage_roles(),
            'excluded_roles'          => GreenOrbStatistics_Privacy::get_excluded_roles(),
            'optional_modules'        => GreenOrbStatistics_Module_Loader::optional_modules(),
            'disabled_modules'        => GreenOrbStatistics_Module_Loader::disabled_modules(),
            'sensitivity_options'     => array(
                'off'      => 'Off — no bot filtering (all traffic is counted)',
                'lenient'  => 'Lenient — only extreme rate abuse is filtered',
                'standard' => 'Standard — balanced filtering (recommended)',
                'strict'   => 'Strict — aggressively filters suspected bots',
            ),
            'show_debug_reset'        => defined( 'WP_DEBUG' ) && WP_DEBUG,
            'home_url_recommends'     => home_url( '/recommends/' ),
            // Geography settings
            'licence_key'             => $geo_licence_key,
            'geo_source'              => $geo_source,
            'geo_auto_update'         => class_exists( 'GreenOrbStatistics_Geography_Module' )
                                            ? GreenOrbStatistics_Geography_Module::is_auto_update_enabled()
                                            : false,
            'geo_available'           => $geo_available,
            'has_city_db'             => $geo_has_city_db,
            'db_updated'              => $geo_db_updated,
            'db_age'                  => $geo_db_age,
            'next_update_str'         => $geo_next_update_str,
            'dbip_available'          => $geo_dbip_available,
            'dbip_updated'            => $geo_dbip_updated,
            'dbip_age'                => $geo_dbip_age,
            'cf_available'            => $geo_cf_available,
            'test_geo_nonce'          => wp_create_nonce( 'greenorb_statistics_test_geo' ),
            'backfill_status'         => $geo_backfill_status,
            'backfill_last_run'       => $geo_backfill_last_run,
            'backfill_total'          => $geo_backfill_total,
            'backfill_next_ts'        => $geo_backfill_next_ts,
            'backfill_next_mins'      => $geo_backfill_next_mins,
            'visits_no_geo'           => $geo_visits_no_geo,
            'visits_backfillable'     => $geo_visits_backfillable,
            'geo_country_only'        => $geo_country_only,
            'city_detail_count'       => $geo_city_detail_count,
            'brand_name'              => get_option( 'greenorb_statistics_brand_name', '' ),
            'logo_url'                => get_option( 'greenorb_statistics_logo_url', '' ),
            'adminbar_enabled'        => (bool) get_option( 'greenorb_statistics_adminbar_enabled', true ),
            // Session maintenance panel
            'sess_tbl_exists'         => $sess_tbl_exists,
            'sess_count'              => $sess_count,
            'sess_date_min'           => $sess_date_min,
            'sess_date_max'           => $sess_date_max,
            'sess_backfilled'         => $sess_backfilled,
            // Admin-visible error log
            'error_log_entries'       => class_exists( 'GreenOrbStatistics_Error_Store' )
                ? GreenOrbStatistics_Error_Store::get_recent()
                : array(),
        ) );
    }
}
