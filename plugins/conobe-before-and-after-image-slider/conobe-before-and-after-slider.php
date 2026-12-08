<?php

/**
 * Plugin Name: Conobe Before & After Image Slider
 * Plugin URI: https://conobe.co.uk/plugins/conobe-before-and-after-slider-pro/
 * Description: Create interactive before/after comparison sliders (horizontal or vertical) with a visual Generator. Fully customisable divider colour, icon, sizes and labels — output as a simple shortcode.
 * Version: 1.0.2
 * Requires at least: 5.3
 * Requires PHP: 7.2
 * Author: Benjamin Hall
 * Author URI: https://conobe.co.uk/
 * License: GPLv3
 * Text Domain: conobe-before-and-after-image-slider
 *
 */
if ( !defined( 'ABSPATH' ) ) {
    exit;
}
if ( !function_exists( 'cbasp_fs' ) ) {
    function cbasp_fs() {
        global $cbasp_fs;
        if ( !isset( $cbasp_fs ) ) {
            require_once dirname( __FILE__ ) . '/vendor/autoload.php';
            $is_premium_code = file_exists( dirname( __FILE__ ) . '/pro-features.php' );
            $menu_slug = 'cbasp-generator';
            $cbasp_fs = fs_dynamic_init( array(
                'id'               => '38914',
                'slug'             => 'conobe-before-and-after-slider',
                'premium_slug'     => 'conobe-before-and-after-slider-pro',
                'type'             => 'plugin',
                'public_key'       => 'pk_91ee3a72cd4da459dab419d3ea71e',
                'is_premium'       => false,
                'premium_suffix'   => 'Pro',
                'has_addons'       => false,
                'has_paid_plans'   => true,
                'is_org_compliant' => true,
                'menu'             => array(
                    'slug'    => $menu_slug,
                    'pricing' => true,
                    'contact' => false,
                    'support' => false,
                ),
                'is_live'          => true,
            ) );
        }
        return $cbasp_fs;
    }

    cbasp_fs();
    do_action( 'cbasp_fs_loaded' );
}
define( 'CBASP_VERSION', '1.3.0' );
define( 'CBASP_PATH', plugin_dir_path( __FILE__ ) );
define( 'CBASP_URL', plugin_dir_url( __FILE__ ) );
define( 'CBASP_PRO_URL', 'https://conobe.co.uk/plugins/conobe-before-and-after-slider-pro' );
require_once CBASP_PATH . 'includes/class-cbasp-defaults.php';
require_once CBASP_PATH . 'includes/class-cbasp-shortcode.php';
require_once CBASP_PATH . 'includes/class-cbasp-admin.php';
require_once CBASP_PATH . 'includes/class-cbasp-editor-button.php';
function cbasp_register_shared_assets() {
    wp_register_style(
        'cbasp-frontend',
        CBASP_URL . 'assets/css/frontend.css',
        array(),
        CBASP_VERSION
    );
    wp_register_script(
        'cbasp-frontend',
        CBASP_URL . 'assets/js/frontend.js',
        array(),
        CBASP_VERSION,
        true
    );
    wp_register_script(
        'cbasp-common',
        CBASP_URL . 'assets/js/cbasp-common.js',
        array('jquery', 'cbasp-frontend'),
        CBASP_VERSION,
        true
    );
    wp_localize_script( 'cbasp-common', 'CBASP_DATA', array(
        'icons'                => CBASP_Defaults::icons(),
        'defaults'             => CBASP_Defaults::defaults(),
        'fallbacks'            => array(
            'before' => CBASP_URL . 'assets/svg/before.svg',
            'after'  => CBASP_URL . 'assets/svg/after.svg',
        ),
        'i18n'                 => array(
            'before'          => __( 'Select Before Media', 'conobe-before-and-after-image-slider' ),
            'after'           => __( 'Select After Media', 'conobe-before-and-after-image-slider' ),
            'copied'          => __( 'Copied!', 'conobe-before-and-after-image-slider' ),
            'copied_fallback' => __( 'Shortcode copied to clipboard — paste it into your content.', 'conobe-before-and-after-image-slider' ),
        ),
        'i18n_before'          => __( 'Select Before Media', 'conobe-before-and-after-image-slider' ),
        'i18n_after'           => __( 'Select After Media', 'conobe-before-and-after-image-slider' ),
        'i18n_before_image'    => __( 'Select Before Image', 'conobe-before-and-after-image-slider' ),
        'i18n_after_image'     => __( 'Select After Image', 'conobe-before-and-after-image-slider' ),
        'i18n_copied'          => __( 'Copied!', 'conobe-before-and-after-image-slider' ),
        'i18n_copied_fallback' => __( 'Shortcode copied to clipboard — paste it into your content.', 'conobe-before-and-after-image-slider' ),
        'i18n_parse_error'     => __( 'Could not find a [before_after] shortcode in that text.', 'conobe-before-and-after-image-slider' ),
        'i18n_parse_success'   => __( 'Fields updated from the pasted shortcode.', 'conobe-before-and-after-image-slider' ),
    ) );
    wp_register_style(
        'cbasp-admin',
        CBASP_URL . 'assets/css/admin.css',
        array(),
        CBASP_VERSION
    );
    wp_register_style(
        'cbasp-upsell',
        CBASP_URL . 'assets/css/upsell.css',
        array(),
        CBASP_VERSION
    );
}

add_action( 'init', 'cbasp_register_shared_assets', 5 );
function cbasp_init_plugin() {
    CBASP_Shortcode::instance();
    CBASP_Admin::instance();
    CBASP_Editor_Button::instance();
}

add_action( 'plugins_loaded', 'cbasp_init_plugin' );