<?php
/*
 * Plugin Name: Divine SIP Calculator
 * Description: SIP & Lumpsum investment calculator with Pie charts. Use shortcode: [dpsip_calculator]
 * Version: 1.0.4
 * Author: Siga Systems
 * Author URI: http://sigasystems.com/
 * Text Domain: divine-sip-calculator
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 */

if (! defined('ABSPATH')) {
    exit; // Exit if accessed directly.
}

// Define Constants using the unique prefix
define('DPSIP_CALC_DIR', plugin_dir_path(__FILE__));
define('DPSIP_CALC_URL', plugin_dir_url(__FILE__));

function dpsip_enqueue_assets()
{
    if (! is_singular()) {
        return;
    }

    global $post;

    if (! is_object($post)) {
        return;
    }

    // Check for the new shortcode
    if (! has_shortcode($post->post_content, 'dpsip_calculator')) {
        return;
    }

    wp_enqueue_style(
        'dpsip-calc-style',
        DPSIP_CALC_URL . 'assets/css/dpsip-calculator.css',
        [],
        '1.0.1'
    );

    wp_enqueue_script(
        'dpsip-calc-chartscript',
        DPSIP_CALC_URL . 'assets/js/chart.js',
        [],
        '1.0.1',
        true
    );

    wp_enqueue_script(
        'dpsip-calc-script',
        DPSIP_CALC_URL . 'assets/js/dpsip-calculator.js',
        ['dpsip-calc-chartscript'],
        '1.0.1',
        true
    );
}
add_action('wp_enqueue_scripts', 'dpsip_enqueue_assets');

// Include the shortcode logic
require_once DPSIP_CALC_DIR . 'includes/dp-shortcode.php';
