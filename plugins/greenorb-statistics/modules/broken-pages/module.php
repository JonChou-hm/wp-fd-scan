<?php
/**
 * GreenOrbStatistics — Broken Pages Module
 *
 * Surfaces a dedicated "Broken Pages" admin report showing which URLs on the
 * site are returning 404 errors and how much traffic they are losing.
 *
 * The module works by tracking 404 page type visits alongside normal page
 * views. When a WordPress 404 template fires, the JS tracker records the hit
 * with page_type = '404' and the requested URL path stored in requested_url.
 * This report aggregates those hits so broken links can be found and fixed.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_BrokenPages_Module implements GreenOrbStatistics_Module {

    public static function activate(): void {}
    public static function deactivate(): void {}

    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 50 );
    }

    public static function register_menu(): void {
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Broken Pages',
            '🔴 Broken Pages',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-broken-pages',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render' ), 'broken-pages:report' )
        );
    }


    // ── Report render ────────────────────────────────────────────────────────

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

        $totals      = GreenOrbStatistics_Database::get_404_totals( $from, $to );
        $top_urls    = GreenOrbStatistics_Database::get_top_404_urls( $from, $to, 100 );
        $referrers   = GreenOrbStatistics_Database::get_404_referrer_breakdown( $from, $to, 15 );
        // Hourly for a single-day range (a daily chart would be one point),
        // day-by-day otherwise — same switch as every other trend chart.
        if ( $from === $to ) {
            $bp_prev_day   = gmdate( 'Y-m-d', (int) strtotime( $from . ' -1 day' ) );
            $bp_prev_label = ( $from === current_time( 'Y-m-d' ) )
                ? 'Yesterday'
                : gmdate( 'M j', (int) strtotime( $bp_prev_day ) );
            $daily_rows  = GreenOrbStatistics_Database::get_404_hourly_chart( $from );
            $chart_cfg   = GreenOrbStatistics_Chart_Helper::line_chart_hourly(
                $daily_rows,
                GreenOrbStatistics_Database::get_404_hourly_chart( $bp_prev_day ),
                $bp_prev_label
            );
            $bp_comp_suffix = ' (' . $bp_prev_label . ')';
        } else {
            $daily_rows = GreenOrbStatistics_Database::get_404_daily_chart( $from, $to );

            $comp_daily_rows = array();
            if ( $comp_from !== '' ) {
                $comp_daily_rows = GreenOrbStatistics_Database::get_404_daily_chart( $comp_from, $comp_to );
            }

            $chart_cfg      = GreenOrbStatistics_Chart_Helper::line_chart_dual( $from, $to, $daily_rows, $comp_daily_rows, $comp_from, $comp_label );
            $bp_comp_suffix = ' (Prev. period)';
        }
        // Relabel datasets to reflect 404 context
        if ( ! empty( $chart_cfg['data']['datasets'] ) ) {
            $chart_cfg['data']['datasets'][0]['label'] = '404 Hits';
            if ( isset( $chart_cfg['data']['datasets'][2] ) ) $chart_cfg['data']['datasets'][2]['label'] = '404 Hits' . $bp_comp_suffix;
            if ( isset( $chart_cfg['data']['datasets'][3] ) ) $chart_cfg['data']['datasets'][3]['label'] = 'Unique Visitors' . $bp_comp_suffix;
        }

        $current_url = admin_url( 'admin.php?page=greenorb-broken-pages' );

        $registry    = self::get_panel_registry();
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'broken_pages', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'broken_pages' );

        GreenOrbStatistics_View::page( 'broken-pages/report', array(
            'breadcrumbs'      => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title' => 'Broken Pages',
            'range'       => $range,
            'from'        => $from,
            'to'          => $to,
            'range_label' => $range_label,
            'comp_label'  => $comp_label,
            'totals'      => $totals,
            'top_urls'    => $top_urls,
            'referrers'   => $referrers,
            'chart_id'    => 'greenorb-404-chart',
            'chart_cfg'   => $chart_cfg,
            'current_url' => $current_url,
            'layout_order'        => $user_layout['order'],
            'layout_hidden'       => $user_layout['hidden'],
            'layout_registry'     => $registry,
            'layout_widths'       => $user_layout['widths'],
            'layout_visible_rows' => $user_layout['visible_rows'],
        ) );
    }

    private static function get_panel_registry(): array {
        return array(
            'stat_cards'  => array( 'label' => 'Summary Cards',      'can_hide' => false, 'default_order' => 1 ),
            'error_chart' => array( 'label' => '404 Errors Chart',   'can_hide' => true,  'default_order' => 2 ),
            'top_urls'    => array( 'label' => 'Broken URLs',        'can_hide' => true,  'default_order' => 3 ),
            'referrers'   => array( 'label' => 'Referrers to 404s',  'can_hide' => true,  'default_order' => 4 ),
            'fix_guide'   => array( 'label' => 'How to Fix',         'can_hide' => true,  'default_order' => 5 ),
        );
    }


}
