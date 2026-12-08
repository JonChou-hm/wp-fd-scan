<?php
/**
* Plugin Name: SIP Calculator
* Description: This plugin allows you to Create SIP Calculator in wordpress.
* Version: 1.2
* Copyright: 2023
* License: GPLv3 or later
* Text Domain: sip-calculator
*/



include_once('default.php');
include_once('backend/backend.php');
include_once('frontend/frontend.php');

add_action( 'wp_enqueue_scripts', 'SIP_calculator_loadScriptStyle' );

function SIP_calculator_loadScriptStyle() {
    // Get file modification times for versioning (cache busting)
    $sip_calc_js_version = filemtime( plugin_dir_path( __FILE__ ) . 'frontend/assets/js/sip_calc.js' );
    $sip_calc_front_js_version = filemtime( plugin_dir_path( __FILE__ ) . 'frontend/assets/js/sip_calc_front.js' );
    $chart_js_version = filemtime( plugin_dir_path( __FILE__ ) . 'frontend/assets/js/chart.js' );
    $popper_js_version = filemtime( plugin_dir_path( __FILE__ ) . 'frontend/assets/js/popper.min.js' );
    $rangeslider_js_version = filemtime( plugin_dir_path( __FILE__ ) . 'frontend/assets/js/rangeSlider.min.js' );
    $style_css_version = filemtime( plugin_dir_path( __FILE__ ) . 'frontend/assets/css/style.css' );
    $rangeslider_css_version = filemtime( plugin_dir_path( __FILE__ ) . 'frontend/assets/css/rangeslider.min.css' );

    // Enqueue scripts and styles with versioning (cache busting)
    wp_enqueue_style( 'style-css', plugins_url( 'frontend/assets/css/style.css', __FILE__ ), false, $style_css_version );
    wp_enqueue_style( 'rangeslider-css', plugins_url( 'frontend/assets/css/rangeslider.min.css', __FILE__ ), false, $rangeslider_css_version );
    
    wp_enqueue_script( 'sip_calc_js', plugins_url( 'frontend/assets/js/sip_calc.js', __FILE__ ), array('jquery'), $sip_calc_js_version, true );
    wp_enqueue_script( 'sip_calc_front_js', plugins_url( 'frontend/assets/js/sip_calc_front.js', __FILE__ ), array('jquery'), $sip_calc_front_js_version, true );
    wp_enqueue_script( 'chart-js', plugins_url( 'frontend/assets/js/chart.js', __FILE__ ), array('jquery'), $chart_js_version, true );
    wp_enqueue_script( 'popper-min-js', plugins_url( 'frontend/assets/js/popper.min.js', __FILE__ ), false, $popper_js_version, true );
    wp_enqueue_script( 'rangeslider-min-js', plugins_url( 'frontend/assets/js/rangeSlider.min.js', __FILE__ ), array('jquery'), $rangeslider_js_version, true );

    // Localized variables to be used in the JavaScript
       $sip_color_var = array( 
        'sip_investamount_color' => sip_get_setting('sip_investamount_color'),
        'sip_profitamount_color' => sip_get_setting('sip_profitamount_color'),
        'sip_enable_chart' => sip_get_setting('sip_enable_chart'),
        'sip_enable_table' => sip_get_setting('sip_enable_table'),
        'sip_chart_type' => sip_get_setting('sip_chart_type'),
        'sip_currency_symbol' => sip_get_setting('sip_currency_symbol'),
        'amount_invested_text' => sip_get_setting('amount_invested_text'),
        'profit_earned_text' => sip_get_setting('profit_earned_text'),
        'min_invested_amount' => sip_get_setting('min_invested_amount'),
        'max_invested_amount' => sip_get_setting('max_invested_amount'),
        'min_investment_period' => sip_get_setting('min_investment_period'),
        'max_investment_period' => sip_get_setting('max_investment_period'),
        'min_expected_annual' => sip_get_setting('min_expected_annual'),
        'max_expected_annual' => sip_get_setting('max_expected_annual'),
        'sip_amount_label' => sip_get_setting('sip_amount_label'),
        'future_value_label' => sip_get_setting('future_value_label'),
        'caption' => sip_get_setting('caption'),
        'duration_label' => sip_get_setting('duration_label'),
       
    );
    wp_localize_script( 'sip_calc_front_js', 'sip_calc_style', $sip_color_var );
}

