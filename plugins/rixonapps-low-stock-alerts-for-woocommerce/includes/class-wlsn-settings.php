<?php
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'WLSN_Settings' ) ) {
    class WLSN_Settings {

        public static function init() {
            // Reschedule digest if time setting changes
            add_action( 'update_option_wlsn_settings', [ __CLASS__, 'reschedule_digest' ], 10, 2 );
        }

        public static function get( $key = null, $default = null ) {
            $settings = get_option( 'wlsn_settings', [] );
            $settings = is_array( $settings ) ? $settings : [];

            if ( $key === null ) {
                return $settings;
            }

            if ( ! isset( $settings[ $key ] ) || ! is_scalar( $settings[ $key ] ) ) {
                return $default;
            }

            return $settings[ $key ];
        }

        public static function get_recipients() {
            $raw = self::get( 'recipients', get_option( 'admin_email' ) );
            $raw = is_scalar( $raw ) ? (string) $raw : '';
            $emails = array_map( 'trim', explode( ',', $raw ) );
            return array_filter( $emails, 'is_email' );
        }

        public static function reschedule_digest( $old, $new ) {
            $old = is_array( $old ) ? $old : [];
            $new = is_array( $new ) ? $new : [];

            if ( isset( $old['digest_time'], $new['digest_time'] ) && is_scalar( $old['digest_time'] ) && is_scalar( $new['digest_time'] ) && $old['digest_time'] !== $new['digest_time'] ) {
                wp_clear_scheduled_hook( 'wlsn_daily_digest' );
                $time_parts = explode( ':', (string) $new['digest_time'] );
                $hour   = intval( $time_parts[0] );
                $minute = isset( $time_parts[1] ) ? intval( $time_parts[1] ) : 0;
                $next   = strtotime( "today {$hour}:{$minute}:00" );
                if ( $next < time() ) {
                    $next = strtotime( "tomorrow {$hour}:{$minute}:00" );
                }
                wp_schedule_event( $next, 'daily', 'wlsn_daily_digest' );
            }
        }
    }
}
