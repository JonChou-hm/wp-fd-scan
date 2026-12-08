<?php
/**
 * Plugin code, loaded by the main file once its guards have passed.
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}


// "Mobile carousel" section in the Elementor panel of containers and sections.
require_once OPENVAULT_MOBILE_CAROUSEL_PLUGIN_DIR . 'includes/elementor-controls.php';

/* ─── Elementor global color variables ─────────────────── */


/**
 * Fetch actual hex colors from Elementor's active kit.
 * Returns [ '--e-global-color-primary' => '#6EC1E4', ... ]
 */
function openvault_mobile_carousel_get_elementor_colors() {
    static $cache = null;
    if ( $cache !== null ) {
        return $cache;
    }

    $colors = array();

    if ( ! class_exists( '\Elementor\Plugin' ) ) {
        $cache = $colors;
        return $cache;
    }

    $kit_id = get_option( 'elementor_active_kit' );
    if ( ! $kit_id ) {
        $cache = $colors;
        return $cache;
    }

    $kit_settings = get_post_meta( (int) $kit_id, '_elementor_page_settings', true );
    if ( ! is_array( $kit_settings ) ) {
        $cache = $colors;
        return $cache;
    }

    foreach ( array( 'system_colors', 'custom_colors' ) as $group ) {
        if ( empty( $kit_settings[ $group ] ) || ! is_array( $kit_settings[ $group ] ) ) {
            continue;
        }
        foreach ( $kit_settings[ $group ] as $entry ) {
            if ( empty( $entry['_id'] ) || empty( $entry['color'] ) ) {
                continue;
            }
            $hex = sanitize_hex_color( $entry['color'] );
            if ( ! $hex ) {
                continue;
            }
            $colors[ '--e-global-color-' . preg_replace( '/[^a-zA-Z0-9_-]/', '', $entry['_id'] ) ] = $hex;
        }
    }

    $cache = $colors;
    return $cache;
}

/* ─── Default settings ─────────────────────────────────── */


/**
 * Format a float with a fixed C-locale decimal separator.
 * Avoids "0,8" being emitted in locales where comma is the decimal sep.
 */
function openvault_mobile_carousel_fmt_float( $value, $decimals = 2 ) {
    return number_format( (float) $value, $decimals, '.', '' );
}

/**
 * Resolve a color setting.
 * - If _var is set: returns var(--e-global-color-X, #HEX) so that if the
 *   Elementor variable doesn't resolve at the arrow/dot context, we still
 *   get the correct color from the hex stored in the kit.
 * - Otherwise returns the custom hex.
 */
function openvault_mobile_carousel_resolve_color( $settings, $hex_key, $var_key ) {
    $var = isset( $settings[ $var_key ] ) ? $settings[ $var_key ] : '';
    if ( $var !== '' ) {
        $kit_colors = openvault_mobile_carousel_get_elementor_colors();
        $fallback   = isset( $kit_colors[ $var ] ) ? sanitize_hex_color( $kit_colors[ $var ] ) : '';
        if ( $fallback ) {
            return 'var(' . $var . ', ' . $fallback . ')';
        }
        // Kit without that colour: an unresolved var() would leave the arrows transparent.
        $hex = isset( $settings[ $hex_key ] ) ? openvault_mobile_carousel_sanitize_color( $settings[ $hex_key ] ) : '';
        return 'var(' . $var . ', ' . ( $hex !== '' ? $hex : '#333333' ) . ')';
    }
    $color = isset( $settings[ $hex_key ] ) ? openvault_mobile_carousel_sanitize_color( $settings[ $hex_key ] ) : '';
    return $color !== '' ? $color : '#333333';
}


/* ─── Sanitization ─────────────────────────────────────── */

/**
 * Sanitize a CSS color value. Accepts hex (#rgb, #rgba, #rrggbb, #rrggbbaa),
 * rgb/rgba and hsl/hsla. Returns a normalized string or '' if invalid.
 * Used for arrow/dot color settings now that the color picker exposes
 * an alpha channel; sanitize_hex_color() alone would reject rgba.
 */
function openvault_mobile_carousel_sanitize_color( $value ) {
    if ( ! is_string( $value ) || $value === '' ) {
        return '';
    }
    $v = trim( $value );

    if ( preg_match( '/^#([a-fA-F0-9]{3}|[a-fA-F0-9]{4}|[a-fA-F0-9]{6}|[a-fA-F0-9]{8})$/', $v ) ) {
        return strtolower( $v );
    }

    if ( preg_match( '/^rgba?\(\s*(\d{1,3})\s*,\s*(\d{1,3})\s*,\s*(\d{1,3})\s*(?:,\s*([0-9]*\.?[0-9]+)\s*)?\)$/i', $v, $m ) ) {
        $r = min( 255, absint( $m[1] ) );
        $g = min( 255, absint( $m[2] ) );
        $b = min( 255, absint( $m[3] ) );
        if ( isset( $m[4] ) && $m[4] !== '' ) {
            $a = max( 0.0, min( 1.0, floatval( $m[4] ) ) );
            return 'rgba(' . $r . ',' . $g . ',' . $b . ',' . openvault_mobile_carousel_fmt_float( $a, 3 ) . ')';
        }
        return 'rgb(' . $r . ',' . $g . ',' . $b . ')';
    }

    if ( preg_match( '/^hsla?\(\s*(\d{1,3})\s*,\s*(\d{1,3})%\s*,\s*(\d{1,3})%\s*(?:,\s*([0-9]*\.?[0-9]+)\s*)?\)$/i', $v, $m ) ) {
        $h = min( 360, absint( $m[1] ) );
        $s = min( 100, absint( $m[2] ) );
        $l = min( 100, absint( $m[3] ) );
        if ( isset( $m[4] ) && $m[4] !== '' ) {
            $a = max( 0.0, min( 1.0, floatval( $m[4] ) ) );
            return 'hsla(' . $h . ',' . $s . '%,' . $l . '%,' . openvault_mobile_carousel_fmt_float( $a, 3 ) . ')';
        }
        return 'hsl(' . $h . ',' . $s . '%,' . $l . '%)';
    }

    return '';
}


/* ─── Frontend assets ──────────────────────────────────── */

add_action( 'wp_enqueue_scripts', 'openvault_mobile_carousel_enqueue_assets' );
function openvault_mobile_carousel_enqueue_assets() {
    if ( ! did_action( 'elementor/loaded' ) && ! class_exists( '\Elementor\Plugin' ) ) {
        return;
    }

    wp_enqueue_style(
        'openvault-mobile-carousel',
        OPENVAULT_MOBILE_CAROUSEL_PLUGIN_URL . 'assets/css/carousel.css',
        array(),
        OPENVAULT_MOBILE_CAROUSEL_VERSION
    );

    wp_enqueue_script(
        'openvault-mobile-carousel',
        OPENVAULT_MOBILE_CAROUSEL_PLUGIN_URL . 'assets/js/carousel.js',
        array(),
        OPENVAULT_MOBILE_CAROUSEL_VERSION,
        true
    );

    // One fixed design: one card per view below 768 px, arrows and dots in the
    // colours of the Elementor kit.
    wp_add_inline_script(
        'openvault-mobile-carousel',
        'window.openvaultMobileCarousel = ' . wp_json_encode(
            array(
                'breakpoint' => OPENVAULT_MOBILE_CAROUSEL_MOBILE_BP,
                'i18n'       => array(
                    'prev' => __( 'Previous', 'openvault-mobile-carousel-for-elementor' ),
                    'next' => __( 'Next', 'openvault-mobile-carousel-for-elementor' ),
                    /* translators: %d: slide group number. */
                    'goTo' => __( 'Go to group %d', 'openvault-mobile-carousel-for-elementor' ),
                ),
            )
        ) . ';',
        'before'
    );
    $kit = array(
        'bg'     => '--e-global-color-secondary',
        'active' => '--e-global-color-primary',
    );
    wp_add_inline_style(
        'openvault-mobile-carousel',
        ':root{--emc-arrow-bg:' . openvault_mobile_carousel_resolve_color( $kit, '', 'bg' )
        . ';--emc-dot-active:' . openvault_mobile_carousel_resolve_color( $kit, '', 'active' )
        . ';--emc-arrow-offset:-10px}'
    );
}

