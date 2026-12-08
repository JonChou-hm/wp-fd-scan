<?php
/**
 * Yedekalma — Debug logger.
 * WP_DEBUG açıksa PHP error_log()'a yazar (WP'nin yapılandırdığı hedef). Dosya YOLU
 * sabit kodlanmaz; opsiyonel kısa geçmiş DB option'da tutulur.
 *
 * @package Yedekalma
 */

if ( ! defined( 'ABSPATH' ) ) exit;

class Yedekalma_Logger {

    public static function log( $message ) {
        if ( defined( 'WP_DEBUG' ) && WP_DEBUG ) {
            error_log( '[Yedekalma] ' . $message );
        }
        // Plugin opsiyon — son 50 log
        if ( defined( 'YEDEKALMA_KEEP_LOG' ) && YEDEKALMA_KEEP_LOG ) {
            $logs = get_option( 'yedekalma_log', [] );
            if ( ! is_array( $logs ) ) $logs = [];
            $logs[] = '[' . current_time( 'mysql' ) . '] ' . $message;
            $logs = array_slice( $logs, -50 );
            update_option( 'yedekalma_log', $logs, false );
        }
    }
}
