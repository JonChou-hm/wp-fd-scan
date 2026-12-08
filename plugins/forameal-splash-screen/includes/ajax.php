<?php
/**
 * AJAX handler for Smart Splash Screen
 * 
 * @package SmartSplashScreen
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Register AJAX actions
add_action( 'wp_ajax_nopriv_sss_dismiss', 'sss_ajax_dismiss' );
add_action( 'wp_ajax_sss_dismiss', 'sss_ajax_dismiss' );

function sss_ajax_dismiss() {
    // Verify nonce
    if ( ! check_ajax_referer( 'sss_dismiss', 'nonce', false ) ) {
        wp_send_json_error( array( 'message' => 'Invalid request.' ), 403 );
    }
    
    /**
     * Fires when a visitor dismisses the splash screen
     * Hook into this action for analytics, logging, etc.
     */
    do_action( 'sss_splash_dismissed' );
    
    wp_send_json_success( array( 
        'dismissed' => true,
        'message' => 'Splash screen dismissed successfully'
    ) );
}