<?php
/**
 * Plugin Name: RWR SIP Calculator
 * Description: A simple SIP calculator with an admin settings panel.
 * Version: 1.0.1
 * Author: retirewithrohit
 * License: GPL-2.0+
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: rwr-sip-calculator
 */

if (!defined('ABSPATH')) {
    exit;
}

// Enqueue frontend styles and scripts
function rwr_sip_enqueue_assets() {
    $css_version = filemtime(plugin_dir_path(__FILE__) . 'ui/style.css');
    $js_version = filemtime(plugin_dir_path(__FILE__) . 'ui/script.js');

    wp_enqueue_style('rwr-sip-style', plugin_dir_url(__FILE__) . 'ui/style.css', array(), $css_version);
    wp_enqueue_script('rwr-sip-script', plugin_dir_url(__FILE__) . 'ui/script.js', array('jquery'), $js_version, true);

    // Get dynamic color options safely
    $range_color = esc_attr(get_option('rwr_sip_range_color', '#0073aa'));
    $button_color = esc_attr(get_option('rwr_sip_button_color', '#ff6600'));
    $background_color = esc_attr(get_option('rwr_sip_background_color', '#ffffff'));

    $custom_css = "
        .rwr-sip-calculator input[type='range'] {
            accent-color: {$range_color} !important;
        }
        .rwr-sip-calculator button {
            background-color: {$button_color} !important;
        }
        .rwr-sip-calculator {
        background-color: {$background_color} !important;
        padding: 20px;
        border-radius: 8px;
    }
    ";

    // Use wp_strip_all_tags() to ensure CSS is properly formatted
    wp_add_inline_style('rwr-sip-style', wp_strip_all_tags($custom_css));
}

add_action('wp_enqueue_scripts', 'rwr_sip_enqueue_assets');

// Load admin settings
if (is_admin()) {
    require_once plugin_dir_path(__FILE__) . 'admin/settings-page.php';
    require_once plugin_dir_path(__FILE__) . 'admin/settings-functions.php';
}

// Shortcode to display SIP Calculator
function rwr_sip_calculator_shortcode() {
    $title = get_option('rwr_sip_calculator_title', 'SIP Calculator');
    $title_color = get_option('rwr_sip_calculator_title_color', '#000');

    ob_start();
    ?>
   <div class="rwr-sip-calculator">
        <h2 style="color: <?php echo esc_attr($title_color); ?>;">
            <?php echo esc_html($title); ?>
        </h2>
        <form id="rwr-sip-form">
            <div class="input-wrapper-outer">
                <label>Monthly Investment:</label>
                <input type="number" class="sip-input" id="sip-monthly-input" placeholder="5000" value="5000">
            </div>
            <input type="range" id="sip-monthly" min="500" max="100000" step="500" value="5000">
            
            <div class="input-wrapper-outer">
                <label>Expected Return Rate (% per year):</label>
                <input type="number" class="sip-input" id="sip-return-rate-input" placeholder="12" value="12">
            </div>
            <input type="range" id="sip-return-rate" min="1" max="30" step="0.5" value="12">
            
            <div class="input-wrapper-outer">
                <label>Time Period (Years):</label>
                <input type="number" class="sip-input" id="sip-years-input" placeholder="10" value="10">
            </div>
            <input type="range" id="sip-years" min="1" max="40" step="1" value="10">
        </form>

        <div id="rwr-sip-result">
            <div class="output">
            <p id="sip-invested-amount">Invested Amount: <span id="sip-invested">0</span></p>
            <p id="sip-estimated-returns">Estimated Returns: <span id="sip-returns">0</span></p>
            <p id="sip-total-value">Total Value: <span id="sip-future-value">0</span></p>
            </div>
        </div>
        </div>
    <?php
    return ob_get_clean();
}
add_shortcode('rwr_sip_calculator', 'rwr_sip_calculator_shortcode');
