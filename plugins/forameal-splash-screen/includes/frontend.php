<?php
/**
 * Frontend functionality for Smart Splash Screen
 * 
 * @package SmartSplashScreen
 */

if ( ! defined( 'ABSPATH' ) ) exit;

// Initialize frontend
add_action( 'wp', 'sss_initialize_frontend' );
function sss_initialize_frontend() {
    if ( sss_should_show() ) {
        add_action( 'wp_enqueue_scripts', 'sss_enqueue_assets' );
    }
}

// Check if splash should show
function sss_should_show() {
    $opts = get_option( 'sss_settings', array() );
    
    if ( empty( $opts['enabled'] ) || $opts['enabled'] !== '1' ) {
        return false;
    }
    
    if ( is_admin() ) {
        return false;
    }
    
    if ( isset( $_COOKIE['sss_dismissed'] ) && $_COOKIE['sss_dismissed'] === '1' ) {
        return false;
    }
    
    $show_on = $opts['show_on'] ?? 'all';
    
    if ( $show_on === 'front' && ! is_front_page() ) {
        return false;
    }
    
    if ( $show_on === 'custom' ) {
        $ids = array_map( 'absint', explode( ',', $opts['custom_pages'] ?? '' ) );
        $ids = array_filter( $ids );
        if ( empty( $ids ) || ! in_array( get_the_ID(), $ids, true ) ) {
            return false;
        }
    }
    
    return true;
}

// Enqueue assets
function sss_enqueue_assets() {
    $opts = get_option( 'sss_settings', array() );
    
    // Enqueue SweetAlert2
    wp_enqueue_script(
        'sweetalert2',
        'https://cdn.jsdelivr.net/npm/sweetalert2@11',
        array(),
        '11.10.0',
        true
    );
    
    // Enqueue custom CSS
    wp_enqueue_style(
        'sss-style',
        SSS_PLUGIN_URL . 'assets/css/splash.css',
        array(),
        SSS_VERSION
    );
    
    // Enqueue custom JS
    wp_enqueue_script(
        'sss-script',
        SSS_PLUGIN_URL . 'assets/js/splash.js',
        array( 'sweetalert2' ),
        SSS_VERSION,
        true
    );
    
    // Pass settings to JS
    wp_localize_script( 'sss-script', 'sssConfig', array(
        'ajaxUrl' => admin_url( 'admin-ajax.php' ),
        'nonce' => wp_create_nonce( 'sss_dismiss' ),
        'cookieDays' => absint( $opts['cookie_days'] ?? 7 ),
        'delayMs' => absint( $opts['delay_ms'] ?? 500 ),
        'title' => wp_kses_post( $opts['title'] ?? 'Welcome!' ),
        'message' => wp_kses_post( $opts['message'] ?? '' ),
        'shortcode' => sanitize_text_field( $opts['shortcode'] ?? '' ),
        'buttonText' => esc_html( $opts['button_text'] ?? 'Continue' ),
        'accentColor' => sanitize_hex_color( $opts['accent_color'] ?? '#6ee7b7' ),
        'bgColor' => sanitize_hex_color( $opts['bg_color'] ?? '#0f0f0f' ),
        'overlayOpacity' => absint( $opts['overlay_opacity'] ?? 85 ),
        'animation' => sanitize_key( $opts['animation'] ?? 'fade' ),
        'iconType' => sanitize_text_field( $opts['icon_type'] ?? 'info' ),
        'customIcon' => esc_url_raw( $opts['custom_icon'] ?? '' ),
        'titleColor' => sanitize_hex_color( $opts['title_color'] ?? '#1e293b' ),
        'messageColor' => sanitize_hex_color( $opts['message_color'] ?? '#475569' ),
        'buttonTextColor' => sanitize_hex_color( $opts['button_text_color'] ?? '#064e3b' ),
        'buttonHoverColor' => sanitize_hex_color( $opts['button_hover_color'] ?? '#059669' ),
        'borderRadius' => absint( $opts['border_radius'] ?? 20 ),
        'popupWidth' => absint( $opts['popup_width'] ?? 600 ),
        'showCloseButton' => $opts['show_close_button'] === '1',
        'allowOutsideClick' => $opts['allow_outside_click'] === '1',
        'showTimer' => $opts['show_timer'] === '1',
        'timerSeconds' => absint( $opts['timer_seconds'] ?? 5 ),
        'buttonShape' => sanitize_key( $opts['confirm_button_shape'] ?? 'round' ),
        'popupShadow' => $opts['popup_shadow'] === '1',
        'confettiEffect' => $opts['confetti_effect'] === '1',
        'soundEffect' => $opts['sound_effect'] === '1',
    ) );
}