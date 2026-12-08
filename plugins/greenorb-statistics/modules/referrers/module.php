<?php
/**
 * GreenOrbStatistics — Referrers Module (Phase 2)
 *
 * Provides a dedicated referrers sub-page showing:
 *   - Referrer type breakdown (search / social / other) — doughnut chart
 *   - Referral views trend over time — line chart
 *   - Top referrer domains table
 *   - CSV export
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_Referrers_Module implements GreenOrbStatistics_Module {

    public static function activate(): void {}

    public static function deactivate(): void {}

    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 20 );
    }

    public static function register_menu(): void {
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Referrers',
            '🔗 Referrers',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-referrers',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render' ), 'referrers:report' )
        );
    }

    public static function render(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        // ── Date range ───────────────────────────────────────────────────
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
        $by_type      = GreenOrbStatistics_Database::get_referrer_by_type( $from, $to );
        $top_refs     = GreenOrbStatistics_Database::get_referrer_breakdown( $from, $to, 25 );
        $trend_rows   = GreenOrbStatistics_Database::get_referrer_trend( $from, $to );
        $totals       = GreenOrbStatistics_Database::get_site_totals( $from, $to );
        $engines      = GreenOrbStatistics_Database::get_search_engine_breakdown( $from, $to );
        $ai_tools     = GreenOrbStatistics_Database::get_ai_tool_breakdown( $from, $to );
        $social_plats = GreenOrbStatistics_Database::get_social_platform_breakdown( $from, $to );

        $comp_trend_rows = array();
        if ( $comp_from !== '' ) {
            $comp_trend_rows = GreenOrbStatistics_Database::get_referrer_trend( $comp_from, $comp_to );
        }

        // ── Build charts ─────────────────────────────────────────────────
        $type_chart   = GreenOrbStatistics_Chart_Helper::doughnut_chart( $by_type, 'referrer_type', 'view_count', 'Referrers' );
        $engine_chart = self::build_engine_chart( $engines );
        $trend_chart  = self::build_trend_chart( $from, $to, $trend_rows, $comp_trend_rows, $comp_from, $comp_label );

        $referrer_url_enabled = (bool) get_option( 'greenorb_statistics_track_referrer_url', false );
        $top_pages            = $referrer_url_enabled
            ? GreenOrbStatistics_Database::get_top_referring_pages( $from, $to, 25 )
            : array();

        $base_url    = admin_url( 'admin.php?page=greenorb-referrers' );
        $total_ref   = (int) $totals->referrer_views;
        $ref_pct     = $totals->total_views > 0 ? round( $total_ref / $totals->total_views * 100 ) : 0;
        $max_views   = empty( $top_refs ) ? 0 : max( array_map( function( $r ) { return (int) $r->view_count; }, $top_refs ) );

        // ── Daily traffic by channel type (Search / AI / Social / Other) ────────
        // A single day is charted by the hour, as on the Geography report.
        $is_single_day   = ( $from === $to );
        $daily_type_rows = $is_single_day
            ? GreenOrbStatistics_Database::get_hourly_referrer_type_data( $from )
            : GreenOrbStatistics_Database::get_daily_referrer_type_data( $from, $to );
        $daily_chart     = self::build_daily_type_chart( $from, $to, $daily_type_rows, $is_single_day );
        $daily_empty     = empty( $daily_type_rows );

        // ── Build AI + Social charts ─────────────────────────────────────────
        $ai_chart     = self::build_named_doughnut( $ai_tools,     'ai_tool_name',         'GreenOrbStatistics_AI_Tools' );
        $social_chart = self::build_named_doughnut( $social_plats, 'social_platform_name', 'GreenOrbStatistics_Social_Platforms' );

        $registry    = self::get_panel_registry();
        $user_layout = GreenOrbStatistics_Layout_Helper::get_user_layout( 'referrers', $registry );
        GreenOrbStatistics_Layout_Helper::enqueue( 'referrers' );

        GreenOrbStatistics_View::page( 'referrers/report', array(
            'breadcrumbs'      => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title' => 'Referrers',
            'range'           => $range,
            'from'            => $from,
            'to'              => $to,
            'range_label'     => $range_label,
            'comp_label'      => $comp_label,
            'by_type'         => $by_type,
            'top_refs'        => $top_refs,
            'trend_rows'      => $trend_rows,
            'trend_chart'     => $trend_chart,
            'type_chart'      => $type_chart,
            'base_url'        => $base_url,
            'total_ref'       => $total_ref,
            'ref_pct'         => $ref_pct,
            'search_total'    => self::type_total( $by_type, 'search' ),
            'social_total'    => self::type_total( $by_type, 'social' ),
            'ai_total'        => self::type_total( $by_type, 'ai' ),
            'other_total'     => self::type_total( $by_type, 'other' ),
            'max_views'       => $max_views,
            'engines'           => $engines,
            'engine_chart'      => $engine_chart,
            'ai_tools'          => $ai_tools,
            'ai_chart'          => $ai_chart,
            'social_plats'      => $social_plats,
            'social_chart'      => $social_chart,
            'daily_chart'      => $daily_chart,
            'daily_empty'      => $daily_empty,
            'is_single_day'    => $is_single_day,
            'top_pages'           => $top_pages,
            'referrer_url_enabled'=> $referrer_url_enabled,
            'layout_order'        => $user_layout['order'],
            'layout_hidden'       => $user_layout['hidden'],
            'layout_registry'     => $registry,
            'layout_widths'       => $user_layout['widths'],
            'layout_visible_rows' => $user_layout['visible_rows'],
        ) );
    }

    private static function get_panel_registry(): array {
        return array(
            'stat_cards'       => array( 'label' => 'Summary Cards',             'can_hide' => false, 'default_order' => 1 ),
            'channel_split'    => array( 'label' => 'Channel Split Bar',         'can_hide' => true,  'default_order' => 2 ),
            'search_engines'   => array( 'label' => 'Search Engine Breakdown',   'can_hide' => true,  'default_order' => 3 ),
            'ai_breakdown'     => array( 'label' => 'AI Traffic Breakdown',      'can_hide' => true,  'default_order' => 4 ),
            'social_breakdown' => array( 'label' => 'Social Platform Breakdown', 'can_hide' => true,  'default_order' => 5 ),
            'traffic_chart'    => array( 'label' => 'Daily Traffic by Channel',   'can_hide' => true,  'default_order' => 6 ),
            'top_domains'      => array( 'label' => 'Top Referring Domains',     'can_hide' => true,  'default_order' => 7 ),
            'top_pages'        => array( 'label' => 'Top Referring Pages',       'can_hide' => true,  'default_order' => 8 ),
        );
    }


    // ── Helpers ──────────────────────────────────────────────────────────────

    private static function build_trend_chart(
        string $from, string $to, array $rows,
        array  $comp_rows  = [],
        string $comp_from  = '',
        string $comp_label = ''
    ): array {
        $indexed = array();
        foreach ( $rows as $row ) {
            $indexed[ $row->summary_date ] = (int) $row->referrer_views;
        }
        $labels = array();
        $data   = array();
        $cursor = strtotime( $from );
        $end    = strtotime( $to );
        while ( $cursor <= $end ) {
            $date     = gmdate( 'Y-m-d', $cursor );
            $labels[] = gmdate( 'M j', $cursor );
            $data[]   = $indexed[ $date ] ?? 0;
            $cursor   = strtotime( '+1 day', $cursor );
        }
        $pt       = count( $data ) > 60 ? 0 : 3;
        $datasets = array( array(
            'label'           => 'Referral Views',
            'data'            => $data,
            'borderColor'     => 'rgba(198,77,47,1)',
            'backgroundColor' => 'rgba(198,77,47,0.1)',
            'borderWidth'     => 2,
            'pointRadius'     => $pt,
            'fill'            => true,
            'tension'         => 0.3,
        ) );

        // Overlay comparison period
        if ( ! empty( $comp_rows ) && $comp_from !== '' ) {
            $comp_indexed = array();
            foreach ( $comp_rows as $row ) {
                $comp_indexed[ $row->summary_date ] = (int) $row->referrer_views;
            }
            $comp_data = array();
            $cc        = strtotime( $comp_from );
            $len       = count( $labels );
            for ( $i = 0; $i < $len; $i++ ) {
                $d           = gmdate( 'Y-m-d', $cc );
                $comp_data[] = $comp_indexed[ $d ] ?? 0;
                $cc          = strtotime( '+1 day', $cc );
            }
            $suffix     = $comp_label ? " ({$comp_label})" : ' (prev)';
            $datasets[] = array(
                'label'           => 'Referral Views' . $suffix,
                'data'            => $comp_data,
                'borderColor'     => 'rgba(198,77,47,0.45)',
                'backgroundColor' => 'rgba(0,0,0,0)',
                'borderWidth'     => 2,
                'borderDash'      => array( 5, 5 ),
                'pointRadius'     => $pt > 0 ? 2 : 0,
                'fill'            => false,
                'tension'         => 0.3,
            );
        }

        $legend_display = count( $datasets ) > 1;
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
                'plugins' => array( 'legend' => array( 'display' => $legend_display, 'position' => 'top' ) ),
                'scales'  => array(
                    'x' => array( 'grid' => array( 'display' => false ), 'ticks' => array( 'maxTicksLimit' => 10 ) ),
                    'y' => array( 'beginAtZero' => true, 'ticks' => array( 'precision' => 0 ) ),
                ),
            ),
        );
    }

    /**
     * Build a doughnut chart config for the search engine breakdown.
     * Uses brand colours from GreenOrbStatistics_Search_Engines when available.
     */
    private static function build_engine_chart( array $engines ): array {
        if ( empty( $engines ) ) return array();

        $labels = array();
        $data   = array();
        $colors = array();

        foreach ( $engines as $row ) {
            $name     = (string) $row->search_engine_name;
            $labels[] = $name;
            $data[]   = (int) $row->view_count;
            $colors[] = class_exists( 'GreenOrbStatistics_Search_Engines' )
                ? GreenOrbStatistics_Search_Engines::get_color( $name )
                : '#888888';
        }

        return array(
            'type' => 'doughnut',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'data'            => $data,
                    'backgroundColor' => $colors,
                    'borderWidth'     => 2,
                    'borderColor'     => '#fff',
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'cutout'              => '60%',
                'plugins' => array(
                    'legend' => array(
                        'display'  => true,
                        'position' => 'right',
                    ),
                    'tooltip' => array(
                        'callbacks' => array(),
                    ),
                ),
            ),
        );
    }

    /**
     * Build a Chart.js doughnut config from any named-breakdown result set.
     *
     * @param array  $rows       DB result rows with view_count + a name column
     * @param string $name_col   The property name holding the label (e.g. 'ai_tool_name')
     * @param string $color_class Registry class with a static get_color(string $name) method
     */
    private static function build_named_doughnut( array $rows, string $name_col, string $color_class ): array {
        if ( empty( $rows ) ) return array();

        $labels = array();
        $data   = array();
        $colors = array();

        foreach ( $rows as $row ) {
            $name     = (string) ( $row->$name_col ?? '' );
            $labels[] = $name;
            $data[]   = (int) $row->view_count;
            $colors[] = class_exists( $color_class ) ? $color_class::get_color( $name ) : '#888888';
        }

        return array(
            'type' => 'doughnut',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'data'            => $data,
                    'backgroundColor' => $colors,
                    'borderWidth'     => 2,
                    'borderColor'     => '#fff',
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'cutout'              => '60%',
                'plugins' => array(
                    'legend'  => array( 'display' => true, 'position' => 'right' ),
                    'tooltip' => array( 'callbacks' => array() ),
                ),
            ),
        );
    }

    /**
     * Build a stacked area line chart showing daily referral views per channel type.
     * Each dataset (Search, AI, Social, Other) is stacked on the previous one so the
     * reader can see both individual channel trends and total referral volume at once.
     * Zero-traffic channels are omitted to keep the chart clean.
     */
    private static function build_daily_type_chart( string $from, string $to, array $rows, bool $hourly = false ): array {
        if ( empty( $rows ) ) return array();

        $labels   = array();
        $type_data = array(
            'search' => array(),
            'ai'     => array(),
            'social' => array(),
            'other'  => array(),
        );

        if ( $hourly ) {
            // Single day: index rows hour => type => count, one point per hour.
            $by_hour = array();
            foreach ( $rows as $row ) {
                $by_hour[ (int) $row->hour_of_day ][ $row->referrer_type ] = (int) $row->view_count;
            }
            for ( $h = 0; $h < 24; $h++ ) {
                $labels[] = $h . ':00';
                foreach ( $type_data as $type => &$arr ) {
                    $arr[] = $by_hour[ $h ][ $type ] ?? 0;
                }
                unset( $arr );
            }
        } else {
            // Index rows: date => type => count
            $by_date = array();
            foreach ( $rows as $row ) {
                $by_date[ $row->summary_date ][ $row->referrer_type ] = (int) $row->view_count;
            }

            // Walk every date in the range to build gapless label + data arrays
            $cursor = strtotime( $from );
            $end    = strtotime( $to );
            while ( $cursor <= $end ) {
                $date     = gmdate( 'Y-m-d', $cursor );
                $labels[] = gmdate( 'M j', $cursor );
                foreach ( $type_data as $type => &$arr ) {
                    $arr[] = $by_date[ $date ][ $type ] ?? 0;
                }
                unset( $arr );
                $cursor = strtotime( '+1 day', $cursor );
            }
        }

        $pt = count( $labels ) > 60 ? 0 : 3;

        // Colour palette — matches the channel split bar on the same page
        $type_config = array(
            'search' => array( 'label' => '🔍 Search', 'r' =>  34, 'g' => 113, 'b' => 177 ),
            'ai'     => array( 'label' => '🤖 AI',     'r' => 124, 'g' =>  58, 'b' => 237 ),
            'social' => array( 'label' => '📣 Social', 'r' => 198, 'g' =>  77, 'b' =>  47 ),
            'other'  => array( 'label' => '🌐 Other',  'r' => 100, 'g' => 105, 'b' => 112 ),
        );

        $datasets = array();
        foreach ( $type_config as $type => $cfg ) {
            // Skip channels with no traffic in this period
            // Guard the empty-range case: max([]) is a fatal ValueError on PHP 8.
            if ( empty( $type_data[ $type ] ) || max( $type_data[ $type ] ) === 0 ) continue;
            $rgb        = "{$cfg['r']},{$cfg['g']},{$cfg['b']}";
            $datasets[] = array(
                'label'           => $cfg['label'],
                'data'            => $type_data[ $type ],
                'borderColor'     => "rgba({$rgb},1)",
                'backgroundColor' => "rgba({$rgb},0.18)",
                'borderWidth'     => 2,
                'pointRadius'     => $pt,
                'fill'            => true,
                'tension'         => 0.3,
            );
        }

        if ( empty( $datasets ) ) return array();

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
                'plugins'             => array(
                    'legend' => array( 'display' => true, 'position' => 'top' ),
                ),
                'scales' => array(
                    'x' => array(
                        'grid'  => array( 'display' => false ),
                        'ticks' => array( 'maxTicksLimit' => 10 ),
                    ),
                    'y' => array(
                        'beginAtZero' => true,
                        'stacked'     => true,
                        'ticks'       => array( 'precision' => 0 ),
                    ),
                ),
            ),
        );
    }

    private static function type_total( array $rows, string $type ): int {
        foreach ( $rows as $row ) {
            if ( $row->referrer_type === $type ) return (int) $row->view_count;
        }
        return 0;
    }

}
