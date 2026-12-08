<?php
/**
 * Shortcodes for Smart Splash Screen
 * 
 * @package SmartSplashScreen
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Register shortcodes
add_shortcode( 'smart_splash', 'sss_shortcode_show' );
add_shortcode( 'smart_splash_reset', 'sss_shortcode_reset' );

/**
 * Force show splash screen
 * Usage: [smart_splash]
 */
function sss_shortcode_show( $atts ) {
    $atts = shortcode_atts( array(), $atts, 'smart_splash' );
    
    // Delete cookie to force show
    if ( isset( $_COOKIE['sss_dismissed'] ) ) {
        setcookie( 'sss_dismissed', '', time() - 3600, '/' );
    }
    
    return '<!-- Smart Splash Screen: Force show triggered -->';
}

/**
 * Reset cookie to show splash again
 * Usage: [smart_splash_reset text="Show popup again"]
 */
function sss_shortcode_reset( $atts ) {
    $atts = shortcode_atts(
        array( 
            'text' => __( 'Show welcome popup again', 'smart-splash' ),
            'class' => 'sss-reset-link'
        ),
        $atts,
        'smart_splash_reset'
    );
    
    $text = esc_html( $atts['text'] );
    $class = esc_attr( $atts['class'] );
    
    return '<a href="#" class="' . $class . '" onclick="document.cookie=\'sss_dismissed=; expires=Thu, 01 Jan 1970 00:00:00 UTC; path=/;\'; location.reload(); return false;">' . $text . '</a>';
}