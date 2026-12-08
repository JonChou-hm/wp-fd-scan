<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FPFHACD_Cron {

    const HOOK = 'fpfhacd_scheduled_scan';

    public static function init() {
        add_action( self::HOOK, array( __CLASS__, 'run_full_scan' ) );
        add_filter( 'cron_schedules', array( __CLASS__, 'add_schedules' ) );
        add_action( 'update_option_fpfhacd_schedule',      array( __CLASS__, 'reschedule' ), 10, 2 );
        add_action( 'update_option_fpfhacd_schedule_time', array( __CLASS__, 'reschedule_time' ), 10, 2 );
    }

    public static function add_schedules( $schedules ) {
        $schedules['fpfhacd_weekly'] = array(
            'interval' => WEEK_IN_SECONDS,
            'display'  => 'Once Weekly (Fast Phrase Finder)',
        );
        return $schedules;
    }

    public static function reschedule( $old, $new ) {
        self::clear_schedules();
        if ( $new === 'disabled' ) return;
        self::setup_schedule( $new );
    }

    public static function reschedule_time() {
        $schedule = get_option( 'fpfhacd_schedule' );
        if ( $schedule === 'daily_custom' ) {
            self::clear_schedules();
            self::setup_schedule( 'daily_custom' );
        }
    }

    public static function setup_schedule( $type ) {
        if ( $type === 'daily_midnight' ) {
            $timestamp = strtotime( 'tomorrow midnight' );
            wp_schedule_event( $timestamp, 'daily', self::HOOK );

        } elseif ( $type === 'daily_custom' ) {
            $time      = get_option( 'fpfhacd_schedule_time', '00:00' );
            list( $h, $m ) = explode( ':', $time );
            $timestamp = mktime( (int) $h, (int) $m, 0, gmdate( 'n' ), gmdate( 'j' ) + 1 );
            wp_schedule_event( $timestamp, 'daily', self::HOOK );

        } elseif ( $type === 'weekly' ) {
            $timestamp = strtotime( 'next sunday midnight' );
            wp_schedule_event( $timestamp, 'fpfhacd_weekly', self::HOOK );
        }
    }

    public static function clear_schedules() {
        $timestamp = wp_next_scheduled( self::HOOK );
        if ( $timestamp ) wp_unschedule_event( $timestamp, self::HOOK );
        wp_clear_scheduled_hook( self::HOOK );
    }

    public static function run_full_scan() {
        FPFHACD_Scanner::init_options();
        FPFHACD_DB::clear_results();

        $batch_size = (int) get_option( 'fpfhacd_batch_size', 50 );
        $total      = FPFHACD_Scanner::get_total_posts();
        $offset     = 0;

        while ( $offset < $total ) {
            $processed = FPFHACD_Scanner::scan_batch( $offset, $batch_size );
            if ( $processed === 0 ) break;
            $offset += $processed;
        }

        update_option( 'fpfhacd_last_cron_scan', current_time( 'mysql' ) );
    }
}