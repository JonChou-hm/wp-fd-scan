<?php
if ( ! defined( 'ABSPATH' ) ) exit;

/**
 * Sistema de progreso en tiempo real.
 * Igual que AIO: escribe en wp_options, el frontend hace polling AJAX.
 */
class Norvis_Status {

    public static function set( $percent, $message, $type = 'info' ) {
        update_option( NORVIS_STATUS_KEY, [
            'type'    => $type,
            'percent' => (int) $percent,
            'message' => $message,
            'ts'      => time(),
        ], false );
    }

    public static function done( $message, $file = '' ) {
        update_option( NORVIS_STATUS_KEY, [
            'type'    => 'done',
            'percent' => 100,
            'message' => $message,
            'file'    => $file,
            'ts'      => time(),
        ], false );
    }

    public static function error( $message ) {
        update_option( NORVIS_STATUS_KEY, [
            'type'    => 'error',
            'percent' => 0,
            'message' => $message,
            'ts'      => time(),
        ], false );
    }

    public static function get() {
        return get_option( NORVIS_STATUS_KEY, [
            'type'    => 'idle',
            'percent' => 0,
            'message' => '',
        ] );
    }

    public static function reset() {
        delete_option( NORVIS_STATUS_KEY );
    }
}
