<?php
/**
 * GreenOrbStatistics — Devices Module (Phase 2)
 *
 * Provides a dedicated devices/browsers sub-page showing:
 *   - Device type breakdown (desktop / mobile / tablet) — doughnut chart
 *   - Browser breakdown — doughnut chart
 *   - Mobile views trend over time — line chart
 *   - Device type + browser data table
 *   - CSV export
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:disable WordPress.DB.DirectDatabaseQuery, WordPress.DB.PreparedSQL, WordPress.DB.PreparedSQLPlaceholders, WordPress.DB.SlowDBQuery, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Analytics plugin: direct, uncached queries over the plugin's custom tables are intentional. Table names come from $wpdb->prefix via *_table() helpers (never user input); every dynamic value is bound via $wpdb->prepare() with %s/%d. PreparedSQL / UnescapedDBParameter flags are false positives on that safe table interpolation; placeholder-count flags are false positives on conditionally-assembled prepare() arg lists.

class GreenOrbStatistics_Devices_Module implements GreenOrbStatistics_Module {

    public static function activate(): void {}
    public static function deactivate(): void {}

    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 30 );
    }

    public static function register_menu(): void {
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Devices & Browsers',
            '📱 Devices',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-devices',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render' ), 'devices:report' )
        );
    }

    public static function render(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

                $rp           = GreenOrbStatistics_View::get_range_from_request();
        $range        = $rp['range'];
        $custom_from  = $rp['from'];
        $custom_to    = $rp['to'];
        list( $from, $to, $range_label ) = GreenOrbStatistics_Reports_Module::resolve_range( $range, $custom_from, $custom_to );

        // ── Comparison range — honours the "Compare:" dropdown (default prev. period) ──
        $greenorb_cmp = GreenOrbStatistics_View::get_compare_from_request();
        list( $comp_from, $comp_to, $comp_label ) = GreenOrbStatistics_Chart_Helper::resolve_comparison(
            $greenorb_cmp['mode'], $from, $to, $greenorb_cmp['from'], $greenorb_cmp['to']
        );

        // ── Fetch data ───────────────────────────────────────────────────
        $devices      = GreenOrbStatistics_Database::get_device_breakdown( $from, $to );
        $browsers     = GreenOrbStatistics_Database::get_browser_breakdown( $from, $to );
        $operating_systems = GreenOrbStatistics_Database::get_os_breakdown( $from, $to );
        $totals       = GreenOrbStatistics_Database::get_site_totals( $from, $to );
        // Hourly whenever the period is a single DAY — the Today preset or any
        // one-day custom range — since a daily chart would be a single point.
        // The comparison day/label come from resolve_comparison(), which already
        // produces the previous day for a one-day range.
        $is_single_day = ( $from === $to );

        // ── Charts ───────────────────────────────────────────────────────
        // Legend hidden — the table beside each chart already shows all labels.
        $device_chart  = GreenOrbStatistics_Chart_Helper::doughnut_chart( $devices,  'device_type', 'view_count', '', false );
        $browser_chart = GreenOrbStatistics_Chart_Helper::doughnut_chart( $browsers, 'browser',     'view_count', '', false );
        $os_chart      = GreenOrbStatistics_Chart_Helper::doughnut_chart( $operating_systems, 'os_name', 'view_count', '', false );

        if ( $is_single_day ) {
            $mobile_chart = self::build_mobile_trend_hourly( $from, $comp_from, $comp_label );
        } else {
            $daily_rows   = GreenOrbStatistics_Database::get_daily_chart_data( $from, $to );
            $mobile_chart = self::build_mobile_trend( $from, $to, $daily_rows, $comp_from, $comp_to, $comp_label );
        }

        $base_url = admin_url( 'admin.php?page=greenorb-devices' );

        // Derived stats
        $total_views   = (int) $totals->total_views;
        $mobile_views  = (int) $totals->mobile_views;
        $desktop_views = $total_views - $mobile_views;
        $mobile_pct    = $total_views > 0 ? round( $mobile_views  / $total_views * 100 ) : 0;
        $desktop_pct   = $total_views > 0 ? round( $desktop_views / $total_views * 100 ) : 0;

        // Top browser / OS
        $top_browser = ! empty( $browsers ) ? ucfirst( $browsers[0]->browser ) : 'N/A';
        $top_os      = ! empty( $operating_systems ) ? self::os_label( $operating_systems[0]->os_name ) : 'N/A';

        // Pre-attach os_label to each OS row so the template needs no class reference
        foreach ( $operating_systems as $row ) {
            $row->os_label = self::os_label( $row->os_name );
        }

        $registry    = self::get_panel_registry();
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'devices', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'devices' );

        GreenOrbStatistics_View::page( 'devices/report', array(
            'breadcrumbs'       => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title'  => 'Devices',
            'range'             => $range,
            'from'              => $from,
            'to'                => $to,
            'range_label'       => $range_label,
            'comp_label'        => $comp_label,
            'devices'           => $devices,
            'browsers'          => $browsers,
            'operating_systems' => $operating_systems,
            'total_views'       => $total_views,
            'mobile_views'      => $mobile_views,
            'desktop_views'     => $desktop_views,
            'mobile_pct'        => $mobile_pct,
            'desktop_pct'       => $desktop_pct,
            'top_browser'       => $top_browser,
            'top_os'            => $top_os,
            'device_chart'      => $device_chart,
            'browser_chart'     => $browser_chart,
            'os_chart'          => $os_chart,
            'mobile_chart'      => $mobile_chart,
            'is_single_day'     => $is_single_day,
            'base_url'          => $base_url,
            'layout_order'        => $user_layout['order'],
            'layout_hidden'       => $user_layout['hidden'],
            'layout_registry'     => $registry,
            'layout_widths'       => $user_layout['widths'],
            'layout_visible_rows' => $user_layout['visible_rows'],
        ) );
    }

    private static function get_panel_registry(): array {
        return array(
            'stat_cards'        => array( 'label' => 'Summary Cards',      'can_hide' => false, 'default_order' => 1 ),
            'mobile_trend'      => array( 'label' => 'Mobile Views Trend',  'can_hide' => true,  'default_order' => 2 ),
            'device_types'      => array( 'label' => 'Device Types',        'can_hide' => true,  'default_order' => 3 ),
            'browsers'          => array( 'label' => 'Browsers',            'can_hide' => true,  'default_order' => 4 ),
            'operating_systems' => array( 'label' => 'Operating Systems',   'can_hide' => true,  'default_order' => 5 ),
        );
    }


    // ── Helpers ──────────────────────────────────────────────────────────────

    private static function build_mobile_trend(
        string $from, string $to, array $rows,
        string $comp_from  = '',
        string $comp_to    = '',
        string $comp_label = ''
    ): array {
        // We have total_views in daily rows but not a mobile split per day.
        // We use the summary table's mobile_views column for completed days,
        // and the visits table directly for today's live data.
        global $wpdb;
        $today   = current_time( 'Y-m-d' );
        $summary = GreenOrbStatistics_Database::summary_table();
        $visits  = GreenOrbStatistics_Database::visits_table();

        $mobile_rows = $wpdb->get_results( $wpdb->prepare(
            "SELECT summary_date, SUM(mobile_views) AS mobile_views, SUM(total_views) AS total_views
             FROM {$summary}
             WHERE summary_date BETWEEN %s AND %s
               AND summary_date < %s
             GROUP BY summary_date
             ORDER BY summary_date ASC",
            $from, $to, $today
        ) );

        $indexed_m = array();
        $indexed_t = array();
        foreach ( (array) $mobile_rows as $row ) {
            $indexed_m[ $row->summary_date ] = (int) $row->mobile_views;
            $indexed_t[ $row->summary_date ] = (int) $row->total_views;
        }

        // Append today's live mobile/total split if today is within range
        if ( $today >= $from && $today <= $to ) {
            $indexed_m[ $today ] = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id) FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'
                   AND device_type = 'mobile'",
                $today
            ) );
            $indexed_t[ $today ] = (int) $wpdb->get_var( $wpdb->prepare(
                "SELECT COUNT(id) FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'",
                $today
            ) );
        }

        $labels = $mobile = $desktop = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $date      = gmdate( 'Y-m-d', $cursor );
            $labels[]  = gmdate( 'M j', $cursor );
            $m         = $indexed_m[ $date ] ?? 0;
            $t         = $indexed_t[ $date ] ?? 0;
            $mobile[]  = $m;
            $desktop[] = max( 0, $t - $m );
            $cursor    = strtotime( '+1 day', $cursor );
        }

        $pt       = count( $labels ) > 60 ? 0 : 3;
        $datasets = array(
            array(
                'label'           => 'Mobile',
                'data'            => $mobile,
                'borderColor'     => 'rgba(198,77,47,1)',
                'backgroundColor' => 'rgba(198,77,47,0.1)',
                'borderWidth'     => 2,
                'pointRadius'     => $pt,
                'fill'            => true,
                'tension'         => 0.3,
            ),
            array(
                'label'           => 'Desktop + Tablet',
                'data'            => $desktop,
                'borderColor'     => 'rgba(34,113,177,1)',
                'backgroundColor' => 'rgba(34,113,177,0.08)',
                'borderWidth'     => 2,
                'pointRadius'     => $pt,
                'fill'            => true,
                'tension'         => 0.3,
            ),
        );

        // Overlay comparison period as dashed lines (no fill to avoid visual clutter)
        if ( $comp_from !== '' && $comp_to !== '' ) {
            $comp_rows_db = $wpdb->get_results( $wpdb->prepare(
                "SELECT summary_date, SUM(mobile_views) AS mobile_views, SUM(total_views) AS total_views
                 FROM {$summary}
                 WHERE summary_date BETWEEN %s AND %s
                 GROUP BY summary_date
                 ORDER BY summary_date ASC",
                $comp_from, $comp_to
            ) );
            $cm = $ct = array();
            foreach ( (array) $comp_rows_db as $row ) {
                $cm[ $row->summary_date ] = (int) $row->mobile_views;
                $ct[ $row->summary_date ] = (int) $row->total_views;
            }
            $comp_mobile = $comp_desktop = array();
            $cc          = strtotime( $comp_from );
            $len         = count( $labels );
            for ( $i = 0; $i < $len; $i++ ) {
                $d              = gmdate( 'Y-m-d', $cc );
                $cm_val         = $cm[ $d ] ?? 0;
                $ct_val         = $ct[ $d ] ?? 0;
                $comp_mobile[]  = $cm_val;
                $comp_desktop[] = max( 0, $ct_val - $cm_val );
                $cc             = strtotime( '+1 day', $cc );
            }
            $suffix     = $comp_label ? " ({$comp_label})" : ' (prev)';
            $pt_comp    = $pt > 0 ? 2 : 0;
            $datasets[] = array(
                'label'           => 'Mobile' . $suffix,
                'data'            => $comp_mobile,
                'borderColor'     => 'rgba(198,77,47,0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => $pt_comp,
                'fill'            => false,
                'tension'         => 0.3,
            );
            $datasets[] = array(
                'label'           => 'Desktop + Tablet' . $suffix,
                'data'            => $comp_desktop,
                'borderColor'     => 'rgba(34,113,177,0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => $pt_comp,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => $datasets,
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'interaction'         => array( 'mode' => 'index', 'intersect' => false ),
                'plugins' => array( 'legend' => array( 'position' => 'top' ) ),
                'scales'  => array(
                    'x' => array( 'grid' => array( 'display' => false ), 'ticks' => array( 'maxTicksLimit' => 12 ) ),
                    'y' => array( 'beginAtZero' => true, 'ticks' => array( 'precision' => 0 ), 'stacked' => false ),
                ),
            ),
        );
    }

    private static function build_mobile_trend_hourly(
        string $date,
        string $comp_date  = '',
        string $comp_label = ''
    ): array {
        global $wpdb;
        $visits = GreenOrbStatistics_Database::visits_table();

        $fetch_hourly = function( string $d ) use ( $wpdb, $visits ): array {
            $rows = $wpdb->get_results( $wpdb->prepare(
                "SELECT HOUR(visited_at) AS hour_of_day,
                        COUNT(id) AS total_views,
                        SUM(CASE WHEN device_type = 'mobile' THEN 1 ELSE 0 END) AS mobile_views
                 FROM {$visits}
                 WHERE DATE(visited_at) = %s
                   AND visitor_hash != 'migrated'
                 GROUP BY HOUR(visited_at)
                 ORDER BY hour_of_day ASC",
                $d
            ) );
            $idx_m = $idx_t = array();
            foreach ( (array) $rows as $row ) {
                $idx_m[ (int) $row->hour_of_day ] = (int) $row->mobile_views;
                $idx_t[ (int) $row->hour_of_day ] = (int) $row->total_views;
            }
            return array( $idx_m, $idx_t );
        };

        list( $indexed_m, $indexed_t ) = $fetch_hourly( $date );

        $labels = $mobile = $desktop = array();
        for ( $h = 0; $h < 24; $h++ ) {
            $labels[]  = sprintf( '%d:00', $h );
            $m         = $indexed_m[ $h ] ?? 0;
            $t         = $indexed_t[ $h ] ?? 0;
            $mobile[]  = $m;
            $desktop[] = max( 0, $t - $m );
        }

        $datasets = array(
            array(
                'label'           => 'Mobile',
                'data'            => $mobile,
                'borderColor'     => 'rgba(198,77,47,1)',
                'backgroundColor' => 'rgba(198,77,47,0.1)',
                'borderWidth'     => 2,
                'pointRadius'     => 3,
                'fill'            => true,
                'tension'         => 0.3,
            ),
            array(
                'label'           => 'Desktop + Tablet',
                'data'            => $desktop,
                'borderColor'     => 'rgba(34,113,177,1)',
                'backgroundColor' => 'rgba(34,113,177,0.08)',
                'borderWidth'     => 2,
                'pointRadius'     => 3,
                'fill'            => true,
                'tension'         => 0.3,
            ),
        );

        if ( $comp_date !== '' ) {
            list( $comp_m, $comp_t ) = $fetch_hourly( $comp_date );
            $suffix       = $comp_label ? " ({$comp_label})" : ' (prev)';
            $comp_mobile  = $comp_desktop = array();
            for ( $h = 0; $h < 24; $h++ ) {
                $cm          = $comp_m[ $h ] ?? 0;
                $ct          = $comp_t[ $h ] ?? 0;
                $comp_mobile[]  = $cm;
                $comp_desktop[] = max( 0, $ct - $cm );
            }
            $datasets[] = array(
                'label'           => 'Mobile' . $suffix,
                'data'            => $comp_mobile,
                'borderColor'     => 'rgba(198,77,47,0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => 2,
                'fill'            => false,
                'tension'         => 0.3,
            );
            $datasets[] = array(
                'label'           => 'Desktop + Tablet' . $suffix,
                'data'            => $comp_desktop,
                'borderColor'     => 'rgba(34,113,177,0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => 2,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => $datasets,
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'interaction'         => array( 'mode' => 'index', 'intersect' => false ),
                'plugins' => array( 'legend' => array( 'position' => 'top' ) ),
                'scales'  => array(
                    'x' => array( 'grid' => array( 'display' => false ), 'ticks' => array( 'maxTicksLimit' => 12 ) ),
                    'y' => array( 'beginAtZero' => true, 'ticks' => array( 'precision' => 0 ) ),
                ),
            ),
        );
    }

    private static function os_label( string $os_name ): string {
        $map = array(
            'windows'  => 'Windows',
            'macos'    => 'macOS',
            'ios'      => 'iOS',
            'android'  => 'Android',
            'linux'    => 'Linux',
            'chromeos' => 'ChromeOS',
            'other'    => 'Other',
        );
        return $map[ $os_name ] ?? ucfirst( $os_name );
    }

}
