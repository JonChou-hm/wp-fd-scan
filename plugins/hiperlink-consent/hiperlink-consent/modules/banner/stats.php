<?php
/**
 * Banner module: consent statistics, off until the owner turns them on. Each choice adds one to a daily count of
 * Accept all, Reject all and Save choices (custom). Nothing about the visitor is sent or kept: no IP address, no ID,
 * no page. The counts live in one option that is not autoloaded and keeps the last 120 days. Loaded by module.php
 * only for REST requests while statistics are on, and by admin.php for the table.
 */

namespace Hiperlink\Consent\Banner;

defined( 'ABSPATH' ) || exit;

const STATS_OPTION     = 'hiperlink_consent_stats';
const STATS_DAYS       = 120;
const STATS_PER_MINUTE = 120;

function stats_types() {
    return array( 'accept', 'reject', 'custom' );
}

/** Whether a key of the statistics option is a day (Y-m-d); the option also keeps the counter of the current minute. */
function is_stats_day( $key ) {
    return is_string( $key ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2}$/', $key );
}

/**
 * Adds one choice to today's count (in the site's time zone) and drops days older than STATS_DAYS. Anyone can send a
 * count, so at most STATS_PER_MINUTE are taken per minute for the whole site (filter hiperlink_consent_stats_per_minute):
 * a flood cannot turn into a database write per request. Returns false for an unknown type or over the limit.
 */
function count_choice( $type, $now = null ) {
    $i = array_search( $type, stats_types(), true );
    if ( false === $i ) {
        return false;
    }
    $now    = null === $now ? time() : (int) $now;
    $stats  = get_option( STATS_OPTION, array() );
    $stats  = is_array( $stats ) ? $stats : array();
    $minute = intdiv( $now, MINUTE_IN_SECONDS );
    $rate   = isset( $stats['rate'] ) && is_array( $stats['rate'] ) ? array_map( 'intval', array_pad( array_values( $stats['rate'] ), 2, 0 ) ) : array( 0, 0 );
    $rate   = $minute === $rate[0] ? array( $minute, $rate[1] + 1 ) : array( $minute, 1 );
    if ( $rate[1] > max( 1, (int) apply_filters( 'hiperlink_consent_stats_per_minute', STATS_PER_MINUTE ) ) ) {
        return false;
    }
    $day = wp_date( 'Y-m-d', $now );
    $row = isset( $stats[ $day ] ) && is_array( $stats[ $day ] ) ? array_map( 'intval', array_pad( $stats[ $day ], 3, 0 ) ) : array( 0, 0, 0 );
    $row[ $i ]++;
    $stats[ $day ] = $row;
    $oldest        = wp_date( 'Y-m-d', $now - STATS_DAYS * DAY_IN_SECONDS );
    foreach ( array_keys( $stats ) as $key ) {
        if ( ! is_stats_day( $key ) || $key <= $oldest ) {
            unset( $stats[ $key ] );
        }
    }
    krsort( $stats );
    $stats['rate'] = $rate;
    update_option( STATS_OPTION, $stats, false );
    return true;
}

/** The counted days of the statistics option, newest first: day => array( accept, reject, custom ). */
function stats_days() {
    $stats = get_option( STATS_OPTION, array() );
    $days  = array();
    foreach ( is_array( $stats ) ? $stats : array() as $key => $row ) {
        if ( is_stats_day( $key ) ) {
            $days[ $key ] = array_map( 'intval', array_pad( array_values( (array) $row ), 3, 0 ) );
        }
    }
    krsort( $days );
    return $days;
}

/** POST /wp-json/hiperlink-consent/v1/choice with type=accept|reject|custom, sent by consent.js after a choice. */
function rest_choice( $request ) {
    return new \WP_REST_Response( null, count_choice( (string) $request->get_param( 'type' ) ) ? 204 : 429 );
}

function register_route() {
    if ( empty( \Hiperlink\Consent\banner_settings()['stats'] ) ) {
        return;
    }
    list( $namespace, $route ) = stats_route();
    register_rest_route(
        $namespace,
        '/' . $route,
        array(
            // In quiet mode the route is not listed in /wp-json/ (a route option, next to the endpoint).
            'show_in_index' => ! \Hiperlink\Consent\quiet(),
            array(
                'methods'             => 'POST',
                'callback'            => __NAMESPACE__ . '\rest_choice',
                // Anonymous visitors count their banner choice, so no login or capability can apply. It is write-only
                // (an empty 204), takes only type from a fixed list, stores no personal data and at most
                // STATS_PER_MINUTE counts per minute for the whole site (count_choice()).
                // wporg-ok: rest-public visitor-facing, write-only, enum-validated and rate-limited; a nonce would expire in cached pages.
                'permission_callback' => '__return_true',
                'args'                => array(
                    'type' => array(
                        'type'     => 'string',
                        'enum'     => stats_types(),
                        'required' => true,
                    ),
                ),
            ),
        )
    );
}
