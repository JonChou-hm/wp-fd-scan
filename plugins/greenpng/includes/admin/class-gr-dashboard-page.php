<?php
/**
 * Dashboard page (docs/13 U3, docs/06 §1/§2.3): KPI strip, trend
 * chart, and country distribution — every KPI and trend number read
 * from greenpng_daily_stats, never from a raw table. The live panels are
 * the deliberate exception (docs/12 G5, docs/05 §3.2): online-now
 * and today's device split are live metrics that cannot come from a
 * daily rollup, so they read greenpng_sessions per render over their
 * bounded indexes and cache nothing. The firewall panel likewise
 * reads the last 24 hours of the security log over its last_seen
 * index. The panels render complete server-side; the script only
 * refreshes them.
 *
 * @package GreenPNG
 */

declare( strict_types = 1 );

namespace GreenPNG\Admin;

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

use GreenPNG\Rest\Gr_Panels_Controller;
use GreenPNG\Storage\Gr_Daily_Aggregator;
use GreenPNG\Storage\Gr_Daily_Stats_Repository;
use GreenPNG\Storage\Gr_Security_Log_Repository;
use GreenPNG\Storage\Gr_Session_Repository;

/**
 * Renders the dashboard; no capability logic here — the menu slug's
 * capability gate already did that on every entry path.
 */
final class Gr_Dashboard_Page {

    /** Trend window in days. */
    public const TREND_DAYS = 14;

    /** Country-distribution window in days. */
    public const DIMENSION_DAYS = 30;

    /** Chart mount id; the dashboard script binds to it. */
    public const TREND_MOUNT = 'greenpng-dashboard-trend';

    /** Firewall outcomes the dashboard counts, in panel order. */
    public const FIREWALL_OUTCOMES = array( 'blocked', 'challenged', 'temp_banned', 'monitored' );

    /** Live panel value mounts; the script refreshes their text. */
    public const ONLINE_MOUNT   = 'greenpng-panel-online';
    public const SESSIONS_MOUNT = 'greenpng-panel-sessions-today';
    public const BOTS_MOUNT     = 'greenpng-panel-bots-today';
    public const DEVICES_MOUNT  = 'greenpng-panel-devices';

    /**
     * Page output.
     *
     * @return void
     */
    public static function render(): void {
        Gr_Daily_Aggregator::refresh_recent();

        $repo      = new Gr_Daily_Stats_Repository();
        $series    = $repo->series( self::TREND_DAYS );
        $countries = self::merge_unknown_countries( $repo->dimension( 'sessions_by_country', self::DIMENSION_DAYS, 11 ), 10 );
        $today     = array();
        if ( array() !== $series ) {
            $today = (array) end( $series );
        }
        $kpis = array(
            array( __( 'Visitors today', 'greenpng' ), self::num( $today['visitors'] ?? 0 ) ),
            array( __( 'Page views today', 'greenpng' ), self::num( $today['pageviews'] ?? 0 ) ),
            array( __( 'Conversions today', 'greenpng' ), self::num( $today['conversions'] ?? 0 ) ),
            array( __( 'Revenue today', 'greenpng' ), self::num( $today['revenue'] ?? 0, 2 ) ),
        );

        $sessions_repo = new Gr_Session_Repository();
        $online        = $sessions_repo->count_online( Gr_Panels_Controller::ONLINE_WINDOW );
        $split         = $sessions_repo->today_device_split();
        $device_labels = Gr_Panels_Controller::device_labels();

        $firewall = Gr_Firewall_Page::totals( ( new Gr_Security_Log_Repository() )->hits_by_rule( 24 ) );
        $outcomes = Gr_Firewall_Page::outcome_labels();
        $overview = admin_url( 'admin.php?page=' . Gr_Firewall_Page::SLUG );
        $log      = admin_url( 'admin.php?page=' . Gr_Firewall_Page::SLUG . '&tab=log' );
        ?>
        <div class="wrap">
            <h1><?php echo esc_html__( 'Dashboard', 'greenpng' ); ?></h1>
            <hr class="wp-header-end" />

            <p class="description" id="greenpng-kpi-freshness">
                <?php
                echo esc_html(
                    sprintf(
                        /* translators: %d: minutes between refreshes. */
                        __( 'Today\'s visitors, page views, conversions and revenue refresh every %d minutes; the session panels below are live.', 'greenpng' ),
                        (int) ( Gr_Daily_Aggregator::REFRESH_TTL / MINUTE_IN_SECONDS )
                    )
                );
                ?>
            </p>
            <div class="greenpng-kpi-grid">
                <?php foreach ( $kpis as $kpi ) : ?>
                    <div class="postbox">
                        <h2 class="hndle"><?php echo esc_html( $kpi[0] ); ?></h2>
                        <div class="inside"><span class="greenpng-kpi-value"><?php echo esc_html( $kpi[1] ); ?></span></div>
                    </div>
                    <?php endforeach; ?>
            </div>

            <div class="greenpng-kpi-grid">
                <div class="postbox">
                    <h2 class="hndle"><?php echo esc_html__( 'Online now', 'greenpng' ); ?></h2>
                    <div class="inside"><span class="greenpng-kpi-value" id="<?php echo esc_attr( self::ONLINE_MOUNT ); ?>"><?php echo esc_html( self::num( $online ) ); ?></span></div>
                </div>
                <div class="postbox">
                    <h2 class="hndle"><?php echo esc_html__( 'Sessions today', 'greenpng' ); ?></h2>
                    <div class="inside"><span class="greenpng-kpi-value" id="<?php echo esc_attr( self::SESSIONS_MOUNT ); ?>"><?php echo esc_html( self::num( $split['sessions'] ) ); ?></span></div>
                </div>
                <div class="postbox">
                    <h2 class="hndle"><?php echo esc_html__( 'Suspected bots today', 'greenpng' ); ?></h2>
                    <div class="inside"><span class="greenpng-kpi-value" id="<?php echo esc_attr( self::BOTS_MOUNT ); ?>"><?php echo esc_html( self::num( $split['bots'] ) ); ?></span></div>
                </div>
                <div class="postbox">
                    <h2 class="hndle"><?php echo esc_html__( 'Devices today', 'greenpng' ); ?></h2>
                    <div class="inside">
                        <table class="widefat striped">
                            <thead>
                                <tr>
                                    <th scope="col"><?php echo esc_html__( 'Device', 'greenpng' ); ?></th>
                                    <th scope="col"><?php echo esc_html__( 'Sessions', 'greenpng' ); ?></th>
                                </tr>
                            </thead>
                            <tbody id="<?php echo esc_attr( self::DEVICES_MOUNT ); ?>">
                                <?php if ( array() === $split['devices'] ) : ?>
                                    <tr><td colspan="2"><?php echo esc_html__( 'No sessions recorded yet today.', 'greenpng' ); ?></td></tr>
                                <?php else : ?>
                                    <?php foreach ( $split['devices'] as $device ) : ?>
                                        <tr>
                                            <td><?php echo esc_html( self::device_label( (string) $device['key'], $device_labels ) ); ?></td>
                                            <td><?php echo esc_html( self::num( $device['value'] ) ); ?></td>
                                        </tr>
                                        <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <h2><?php echo esc_html__( 'Firewall, last 24 hours', 'greenpng' ); ?> <a class="page-title-action" href="<?php echo esc_url( $overview ); ?>"><?php echo esc_html__( 'Firewall overview', 'greenpng' ); ?></a></h2>
            <div class="greenpng-kpi-grid">
                <?php foreach ( self::FIREWALL_OUTCOMES as $word ) : ?>
                    <div class="postbox">
                        <h2 class="hndle"><?php echo esc_html( $outcomes[ $word ] ?? $word ); ?></h2>
                        <div class="inside"><a class="greenpng-kpi-value" href="<?php echo esc_url( add_query_arg( 'outcome', $word, $log ) ); ?>"><?php echo esc_html( self::num( $firewall[ $word ] ?? 0 ) ); ?></a></div>
                    </div>
                    <?php endforeach; ?>
            </div>

            <h2><?php echo esc_html__( 'Sessions and page views, last 14 days', 'greenpng' ); ?></h2>
            <div id="<?php echo esc_attr( self::TREND_MOUNT ); ?>" class="greenpng-chart"></div>

            <table class="screen-reader-text">
                <caption><?php echo esc_html__( 'Daily figures, last 14 days', 'greenpng' ); ?></caption>
                <thead>
                    <tr>
                        <th scope="col"><?php echo esc_html__( 'Date', 'greenpng' ); ?></th>
                        <th scope="col"><?php echo esc_html__( 'Sessions', 'greenpng' ); ?></th>
                        <th scope="col"><?php echo esc_html__( 'Visitors', 'greenpng' ); ?></th>
                        <th scope="col"><?php echo esc_html__( 'Page views', 'greenpng' ); ?></th>
                        <th scope="col"><?php echo esc_html__( 'Conversions', 'greenpng' ); ?></th>
                        <th scope="col"><?php echo esc_html__( 'Revenue', 'greenpng' ); ?></th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ( $series as $day => $row ) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html( (string) $day ); ?></th>
                            <td><?php echo esc_html( self::num( $row['sessions'] ) ); ?></td>
                            <td><?php echo esc_html( self::num( $row['visitors'] ) ); ?></td>
                            <td><?php echo esc_html( self::num( $row['pageviews'] ) ); ?></td>
                            <td><?php echo esc_html( self::num( $row['conversions'] ) ); ?></td>
                            <td><?php echo esc_html( self::num( $row['revenue'], 2 ) ); ?></td>
                        </tr>
                        <?php endforeach; ?>
                </tbody>
            </table>

            <h2><?php echo esc_html__( 'Visitors by country, last 30 days', 'greenpng' ); ?></h2>
            <?php if ( array() === $countries ) : ?>
                <p><?php echo esc_html__( 'No country data yet.', 'greenpng' ); ?></p>
            <?php else : ?>
                <table class="widefat striped">
                    <thead>
                        <tr>
                            <th scope="col"><?php echo esc_html__( 'Country', 'greenpng' ); ?></th>
                            <th scope="col"><?php echo esc_html__( 'Sessions', 'greenpng' ); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ( $countries as $row ) : ?>
                            <tr>
                                <td><?php echo esc_html( Gr_Firewall_Page::country_text( (string) $row['key'] ) ); ?></td>
                                <td><?php echo esc_html( self::num( $row['value'] ) ); ?></td>
                            </tr>
                            <?php endforeach; ?>
                    </tbody>
                </table>
            <?php endif; ?>
        </div>
        <?php
    }

    /**
     * Folds the GeoIP "no country" answers ('' and the ZZ placeholder)
     * into one Unknown row, re-sorted and capped.
     *
     * @param array<int, array{key: string, value: float}> $rows  Dimension rows.
     * @param int                                          $limit Row ceiling after the fold.
     * @return array<int, array{key: string, value: float}>
     */
    public static function merge_unknown_countries( array $rows, int $limit ): array {
        $out = array();
        foreach ( $rows as $row ) {
            $key = strtoupper( (string) $row['key'] );
            $key = ( 'ZZ' === $key ) ? '' : $key;

            $out[ $key ] = array(
                'key'   => $key,
                'value' => ( $out[ $key ]['value'] ?? 0.0 ) + (float) $row['value'],
            );
        }

        usort(
            $out,
            static function ( array $a, array $b ): int {
                return $b['value'] <=> $a['value'];
            }
        );

        return array_slice( $out, 0, max( 1, $limit ) );
    }

    /**
     * Number formatting; decimals only where cents matter.
     *
     * @param int|float $value   Value.
     * @param int       $decimals Decimal places.
     * @return string
     */
    private static function num( $value, int $decimals = 0 ): string {
        return number_format( (float) $value, $decimals );
    }

    /**
     * Device code display through the panels controller's shared
     * vocabulary; unknown codes render as themselves, never as a
     * wrong label.
     *
     * @param string                $code   Device code.
     * @param array<string, string> $labels Shared vocabulary.
     * @return string
     */
    private static function device_label( string $code, array $labels ): string {
        return $labels[ $code ] ?? $code;
    }
}
