<?php
/**
 * OAIB_Counter — informational article counter for the Lite version.
 *
 * Tracks how many articles the user has generated in the current calendar
 * month. The counter is keyed on YYYY-MM so it auto-resets on month rollover
 * with no cron or scheduled task required.
 *
 * Note: this counter is INFORMATIONAL ONLY. It records usage for the Dashboard
 * stat ("X articles generated this month") — it does NOT cap, gate, or block
 * generation. The free version is fully functional with no monthly limit.
 *
 * @package MrNiche_Autoblogger_AI
 */

if ( ! defined( 'ABSPATH' ) ) { exit; }

class OAIB_Counter {

    const OPT_KEY = 'oaib_lite_counter';
    // Shape: [ 'period' => 'YYYY-MM', 'count' => int ]

    public static function current() {
        $row    = get_option( self::OPT_KEY, [ 'period' => '', 'count' => 0 ] );
        $period = self::current_period();
        if ( ! is_array( $row ) || ( $row['period'] ?? '' ) !== $period ) {
            return [ 'period' => $period, 'count' => 0 ];
        }
        return [ 'period' => $period, 'count' => (int) $row['count'] ];
    }

    public static function used() { return self::current()['count']; }

    public static function increment() {
        $row = self::current();
        $row['count']++;
        update_option( self::OPT_KEY, $row, false );
        return $row['count'];
    }

    public static function current_period() {
        return gmdate( 'Y-m' );
    }
}
