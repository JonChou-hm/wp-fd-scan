<?php

/**
 * @version 1.0.1
 */

/*
Plugin Name: Crypto Converter
Description: Customizable crypto price converter with multiple currencies and adjustable design. 
Version: 1.0.1
Author: icogems
Author URI: https://icogems.com
License: GPLv2 or later
Text Domain: crypto-converter
*/

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}

// Include the settings page file
require_once(plugin_dir_path(__FILE__) . 'crypto-converter-admin.php');



// Enqueue styles for the table
function crypto_converter_enqueue_styles() {
    if (!is_singular()) {
        return;
    }
    wp_enqueue_style('crypto-converter-style', plugin_dir_url(__FILE__) . 'includes/css/crypto-converter.css', array(), '1.0.0');
}
add_action('wp_enqueue_scripts', 'crypto_converter_enqueue_styles');



// Shortcode function to display the crypto price table Pro
function crypto_converter_shortcode($attr) {
    wp_enqueue_script('crypto-converter-script', plugin_dir_url(__FILE__) . 'includes/js/crypto-converter.js', array('jquery'), '1.0.0', true);

    wp_localize_script('crypto-converter-script', 'CryptoConverter', array(
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('crypto-converter-nonce'),
        'coin' => $attr['coin'],
        'fiat' => $attr['fiat'],
        'base_plugin_path' => plugin_dir_url(__FILE__) ,
    ));

    $show_all = esc_attr($attr['show_all']);
    $show_footer = esc_attr($attr['show_footer']);
    $text_color = esc_attr($attr['text_color']);
    $change_color = esc_attr($attr['change_color']);
    $box_color = esc_attr($attr['box_color']);

    $output = '<div class="cpcc-crypto-card" style="background-color: ' . $box_color . '; color: ' . $text_color . ';">';
    
    if ($show_all === 'true') {
    $output .=
                    '<div class="cpcc-card-header">
                        <div class="cpcc-dropdown">
                            <select id="cpcc-crypto-select" style="color: ' . $text_color . ';"> 
                                <!-- Dynamic cryptocurrency options will be added here -->
                            </select>
                        </div>
                        <div class="cpcc-dropdown">
                            <select id="cpcc-currency-select" style="color: ' . $text_color . ';">
                                <!-- Dynamic currency options will be added here -->
                            </select>
                        </div>
                    </div>';
    }
    else {
    $output .=
                    '<div class="cpcc-card-header">
                        <span style="color: ' . $text_color . ';" id="cpcc-crypto-select"></span> 
                        <span style="color: ' . $text_color . ';" id="cpcc-currency-select"></span>
                    </div>';
    }

    $output .=
                    '<div class="cpcc-card-body">
                        <div class="cpcc-crypto-info">
                            <span class="cpcc-currency-value">
                                <input id="cpcc-crypto-input" class="cpcc-crypto-value-input" style="color: ' . $text_color . '; border-bottom: 1px dashed' . $text_color . ';" value="1" min="0">
                                <span class="cpcc-crypto-symbol" id="cpcc-crypto-symbol">BTC</span>
                            </span>

                            <span class="cpcc-equals" style="color: ' . $text_color . ';">=</span>
                            
                            <span class="cpcc-currency-value">
                                <span id="cpcc-currency-value">0</span> 
                                <span class="cpcc-crypto-symbol" id="cpcc-currency-symbol">USD</span>
                            </span>
                        </div>
                    </div>';

    if ($show_footer === 'true') {
    $output .=  '<div class="cpcc-card-footer">
                    <div class="cpcc-change">Change : <span class="cpcc-colored" id="cpcc-crypto-change" style="color: ' . $change_color . ';">-1.2%</span></div>
                    <div class="cpcc-volume1"> <a href="https://icogems.com" rel="nofollow" style="text-decoration: none; color: inherit;">🔗 More crypto prices </a> </div>
                </div>';
    }
    else {
    $output .= '<div class="cpcc-volume"> <a href="https://icogems.com" rel="nofollow" style="text-decoration: none; color: inherit;">🔗 More crypto prices </a> </div>';
    }
    $output .= '</div>';

    return $output;
}
add_shortcode('crypto_converter', 'crypto_converter_shortcode');



// Function to register admin menu
function crypto_converter_admin_menu() {
    add_menu_page(
        'Crypto Converter Settings',
        'Crypto Converter',
        'manage_options',
        'crypto-converter',
        'crypto_converter_settings_page',
        'dashicons-chart-line',
        100
    );
}
add_action('admin_menu', 'crypto_converter_admin_menu');