<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class FPFHACD_Ajax {

    public static function init() {
        add_action( 'wp_ajax_fpfhacd_start_scan',    array( __CLASS__, 'start_scan' ) );
        add_action( 'wp_ajax_fpfhacd_scan_batch',    array( __CLASS__, 'scan_batch' ) );
        add_action( 'wp_ajax_fpfhacd_clear_results', array( __CLASS__, 'clear_results' ) );
        add_action( 'wp_ajax_fpfhacd_rescan_post',   array( __CLASS__, 'rescan_post' ) );
    }

    public static function rescan_post() {
        check_ajax_referer( 'fpfhacd_scan', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );

        $post_id = absint( $_POST['post_id'] ?? 0 );
        if ( ! $post_id ) {
            wp_send_json_error( array( 'message' => 'No post ID provided.' ) );
        }

        FPFHACD_DB::maybe_upgrade_table();
        $flags = FPFHACD_Scanner::scan_single_post( $post_id );

        wp_send_json_success( array(
            'post_id' => $post_id,
            'flags'   => $flags,
            'clean'   => ( $flags === 0 ),
        ) );
    }

    public static function start_scan() {
        check_ajax_referer( 'fpfhacd_scan', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );

        // Make sure schema is current before scanning
        FPFHACD_DB::maybe_upgrade_table();

        // Initialise scanner options to get total count
        FPFHACD_Scanner::init_options();
        $total      = FPFHACD_Scanner::get_total_posts();
        $batch_size = (int) get_option( 'fpfhacd_batch_size', 50 );
        $phrases    = FPFHACD_Settings::get_active_phrases();

        wp_send_json_success( array(
            'total'        => $total,
            'batch_size'   => $batch_size,
            'batches'      => (int) ceil( $total / max( 1, $batch_size ) ),
            'phrase_count' => count( $phrases ),
        ) );
    }

    public static function scan_batch() {
        check_ajax_referer( 'fpfhacd_scan', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );

        $offset     = absint( $_POST['offset'] ?? 0 );
        $batch_size = (int) get_option( 'fpfhacd_batch_size', 50 );

        $processed = FPFHACD_Scanner::scan_batch( $offset, $batch_size );
        $flags     = FPFHACD_DB::get_summary();

        // Store scan time as a Unix timestamp on every batch (final batch wins).
        update_option( 'fpfhacd_last_scan_ts', time() );

        wp_send_json_success( array(
            'processed'   => $processed,
            'offset'      => $offset + $processed,
            'total_flags' => $flags['total_flags'],
        ) );
    }

    public static function clear_results() {
        check_ajax_referer( 'fpfhacd_scan', 'nonce' );
        if ( ! current_user_can( 'manage_options' ) ) wp_die( -1 );

        FPFHACD_DB::clear_results();
        wp_send_json_success( array( 'message' => 'Results cleared.' ) );
    }
}