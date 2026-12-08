<?php
/**
 * GreenOrbStatistics — Bot Filtering report page.
 *
 * A dedicated, VIEW-gated report that turns the "filtered traffic" receipt into
 * a full page: the bot-vs-privacy split for the period, a filtered-traffic trend
 * chart, the complete per-reason breakdown, and the behavioural scan's flagged
 * visitors. Configuration still lives under Settings → Bot Filtering (MANAGE);
 * this page is the read-only evidence view.
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class GreenOrbStatistics_BotFiltering_Module implements GreenOrbStatistics_Module {

    public static function activate(): void {}
    public static function deactivate(): void {}

    public static function init(): void {
        add_action( 'admin_menu', array( __CLASS__, 'register_menu' ), 20 );
    }

    public static function register_menu(): void {
        add_submenu_page(
            'greenorb-statistics',
            'GreenOrb Statistics — Bot Filtering',
            '🛡 Bot Filtering',
            GreenOrbStatistics_Capabilities::VIEW,
            'greenorb-bot-filtering',
            GreenOrbStatistics_Safe::render_cb( array( __CLASS__, 'render' ), 'bot-filtering:report' )
        );
    }

    public static function render(): void {
        GreenOrbStatistics_Chart_Helper::enqueue_chartjs();

        $rp          = GreenOrbStatistics_View::get_range_from_request();
        list( $from, $to, $range_label ) = GreenOrbStatistics_Reports_Module::resolve_range( $rp['range'], $rp['from'], $rp['to'] );

        $breakdown = GreenOrbStatistics_Database::get_exclusion_breakdown( $from, $to );
        $daily     = GreenOrbStatistics_Database::get_daily_bot_filtered( $from, $to );
        $flagged   = GreenOrbStatistics_Database::get_flagged_visitors( 100 );

        $trend_chart = self::build_trend_chart( $from, $to, $daily );

        $last_scan   = class_exists( 'GreenOrbStatistics_Job_Runner' ) ? GreenOrbStatistics_Job_Runner::last_run( 'bot_scan' ) : 0;
        $sensitivity = get_option( 'greenorb_statistics_bot_sensitivity', 'standard' );
        $sens_labels = array(
            'off'      => 'Off',
            'lenient'  => 'Lenient',
            'standard' => 'Standard',
            'strict'   => 'Strict',
        );
        $bot_list    = class_exists( 'GreenOrbStatistics_Bot_List_Updater' ) ? GreenOrbStatistics_Bot_List_Updater::get_status() : array();

        $can_manage   = current_user_can( GreenOrbStatistics_Capabilities::MANAGE );
        $bf_trail     = GreenOrbStatistics_Breadcrumbs::append( array(), 'greenorb-statistics', 'Overview', admin_url( 'admin.php?page=greenorb-statistics' ) );

        // Enrich flagged visitors with chip + detail link.
        $flagged_rows = array();
        foreach ( $flagged as $f ) {
            $hash = (string) $f->visitor_hash;
            $flagged_rows[] = array(
                'chip'        => substr( $hash, 0, 8 ),
                'is_uuid'     => (int) ( $f->is_uuid ?? 0 ) === 1,
                'reason'      => class_exists( 'GreenOrbStatistics_Bot_Scanner' )
                                    ? GreenOrbStatistics_Bot_Scanner::reason_label( $f->bot_reason ?? null )
                                    : '—',
                'reason_long' => class_exists( 'GreenOrbStatistics_Bot_Scanner' )
                                    ? GreenOrbStatistics_Bot_Scanner::reason_label( $f->bot_reason ?? null, 'long' )
                                    : '',
                'views'       => (int) $f->view_count,
                'sessions'    => (int) $f->session_count,
                'country'     => (string) ( $f->country_code ?? '' ),
                'first_seen'  => $f->first_seen ? greenorb_statistics_local_time( 'M j, Y', strtotime( $f->first_seen ) ) : '—',
                'last_seen'   => $f->last_seen ? greenorb_statistics_local_time( 'M j, Y', strtotime( $f->last_seen ) ) : '—',
                'detail_url'  => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitor-detail&hash=' . rawurlencode( $hash ) ), $bf_trail ),
            );
        }

        GreenOrbStatistics_View::page( 'bot-filtering/report', array(
            'breadcrumbs'      => GreenOrbStatistics_Breadcrumbs::get_incoming(),
            'breadcrumb_title' => 'Bot Filtering',
            'range'            => $rp['range'],
            'from'             => $from,
            'to'               => $to,
            'range_label'      => $range_label,
            'base_url'         => admin_url( 'admin.php?page=greenorb-bot-filtering' ),
            'breakdown'        => $breakdown,
            'trend_chart'      => $trend_chart,
            'trend_empty'      => empty( $daily ),
            'flagged_rows'     => $flagged_rows,
            'flagged_count'    => class_exists( 'GreenOrbStatistics_Bot_Scanner' ) ? GreenOrbStatistics_Bot_Scanner::flagged_count() : count( $flagged_rows ),
            'dc_count'         => $can_manage && class_exists( 'GreenOrbStatistics_Bot_Scanner' ) ? GreenOrbStatistics_Bot_Scanner::data_centre_count() : 0,
            'wave_count'       => $can_manage && class_exists( 'GreenOrbStatistics_Bot_Scanner' ) ? GreenOrbStatistics_Bot_Scanner::wave_count() : 0,
            'last_scan'        => $last_scan,
            'sensitivity'      => $sens_labels[ $sensitivity ] ?? ucfirst( $sensitivity ),
            'sensitivity_off'  => $sensitivity === 'off',
            'bot_list'         => $bot_list,
            'can_manage'       => $can_manage,
            'settings_url'     => $can_manage ? admin_url( 'admin.php?page=greenorb-settings' ) . '#greenorb-tab-bots' : '',
            'visitors_url'     => GreenOrbStatistics_Breadcrumbs::stamp( admin_url( 'admin.php?page=greenorb-visitors' ), $bf_trail ),
        ) );
    }

    /**
     * Single-series filled line chart of daily bot-filtered hits. Walks every
     * date in the range so gaps read as zero rather than compressing the axis.
     *
     * @param  string             $from  Range start (Y-m-d)
     * @param  string             $to    Range end (Y-m-d)
     * @param  array<int, object{exclusion_date: string, total: int|string}> $rows  Daily rows
     * @return array<string, mixed>
     */
    private static function build_trend_chart( string $from, string $to, array $rows ): array {
        if ( empty( $rows ) ) return array();

        $indexed = array();
        foreach ( $rows as $row ) {
            $indexed[ $row->exclusion_date ] = (int) $row->total;
        }

        $labels = array();
        $data   = array();
        $cursor = (int) strtotime( $from );
        $end    = (int) strtotime( $to );
        while ( $cursor <= $end ) {
            $date     = gmdate( 'Y-m-d', $cursor );
            $labels[] = gmdate( 'M j', $cursor );
            $data[]   = $indexed[ $date ] ?? 0;
            $cursor   = strtotime( '+1 day', $cursor );
        }
        $pt = count( $data ) > 60 ? 0 : 3;

        return array(
            'type' => 'line',
            'data' => array(
                'labels'   => $labels,
                'datasets' => array( array(
                    'label'           => 'Bot hits filtered',
                    'data'            => $data,
                    'borderColor'     => 'rgba(34,113,177,1)',
                    'backgroundColor' => 'rgba(34,113,177,0.12)',
                    'borderWidth'     => 2,
                    'pointRadius'     => $pt,
                    'fill'            => true,
                    'tension'         => 0.3,
                ) ),
            ),
            'options' => array(
                'responsive'          => true,
                'maintainAspectRatio' => false,
                'interaction'         => array( 'mode' => 'index', 'intersect' => false ),
                'plugins'             => array( 'legend' => array( 'display' => false ) ),
                'scales'              => array(
                    'x' => array( 'grid' => array( 'display' => false ), 'ticks' => array( 'maxTicksLimit' => 10 ) ),
                    'y' => array( 'beginAtZero' => true, 'ticks' => array( 'precision' => 0 ) ),
                ),
            ),
        );
    }
}
