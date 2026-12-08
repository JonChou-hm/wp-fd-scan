<?php
/**
 * Adds Site Health Monitor's latest result to Tools → Site Health.
 * Reads stored results only; it never starts a scan.
 */
if ( ! defined( 'ABSPATH' ) ) { exit; }

final class Secherit_SitePilot_Site_Health {
    public static function init() {
        add_filter( 'site_status_tests', array( __CLASS__, 'register' ) );
    }

    public static function register( $tests ) {
        $tests['direct']['secherit_site_health_monitor'] = array(
            'label' => __( 'Site Health Monitor checks', 'secherit-site-health-monitor' ),
            'test'  => array( __CLASS__, 'run' ),
        );
        return $tests;
    }

    public static function run() {
        $url = admin_url( 'admin.php?page=sitepilot' );
        $result = array(
            'label'       => __( 'Your important pages, links and forms passed their latest checks', 'secherit-site-health-monitor' ),
            'status'      => 'good',
            'badge'       => array( 'label' => __( 'Site Health Monitor', 'secherit-site-health-monitor' ), 'color' => 'blue' ),
            'description' => '<p>' . esc_html__( 'Site Health Monitor checks whether your selected pages load, internal links work and forms are present.', 'secherit-site-health-monitor' ) . '</p>',
            'actions'     => '<p><a href="' . esc_url( $url ) . '">' . esc_html__( 'Open Site Health Monitor', 'secherit-site-health-monitor' ) . '</a></p>',
            'test'        => 'secherit_site_health_monitor',
        );
        $last = (array) get_option( 'sitepilot_last_scan', array() );
        if ( empty( $last['at'] ) ) {
            $result['status'] = 'recommended';
            $result['label'] = __( 'Your important pages have not been checked yet', 'secherit-site-health-monitor' );
            return $result;
        }
        $counts = Secherit_SitePilot::observation_counts( Secherit_SitePilot::instance()->current_checks( 5000 ) );
        if ( $counts['issues'] > 0 ) {
            $result['status'] = 'recommended';
            /* translators: %d: number of open issues. */
            $result['label'] = sprintf( /* translators: %s, %d and numbered placeholders are counts, sizes or milliseconds. */ _n( 'Site Health Monitor found %d issue on your important pages', 'Site Health Monitor found %d issues on your important pages', $counts['issues'], 'secherit-site-health-monitor' ), $counts['issues'] );
        } elseif ( time() - (int) $last['at'] > 14 * DAY_IN_SECONDS ) {
            $result['status'] = 'recommended';
            $result['label'] = __( 'Your important pages have not been checked for more than 14 days', 'secherit-site-health-monitor' );
        }
        return $result;
    }
}
