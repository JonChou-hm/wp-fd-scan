<?php
/*
Plugin Name: SportyTilt Betting Odds Calculator
Plugin URI: https://www.sportytilt.com/odds-calculator/
Description: An odds converter and payout calculator.
Version: 1.0
Author: SportyTilt
Author URI: https://www.sportytilt.com/
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
Text Domain: sportytilt-betting-odds-calculator
*/

if ( ! defined( 'ABSPATH' ) ) exit;

// Enqueue JS & CSS

function odds_calculator_enqueue_assets() {
    $css_url  = plugin_dir_url(__FILE__) . 'assets/odds-calculator.css';
    $js_url   = plugin_dir_url(__FILE__) . 'assets/odds-calculator.js';
    $css_path = plugin_dir_path(__FILE__) . 'assets/odds-calculator.css';
    $js_path  = plugin_dir_path(__FILE__) . 'assets/odds-calculator.js';

    $css_ver = file_exists($css_path) ? filemtime($css_path) : '1.0.0';
    $js_ver  = file_exists($js_path) ? filemtime($js_path) : '1.0.0';

    wp_enqueue_style('odds-calculator-css', $css_url, [], $css_ver);
    wp_enqueue_script('odds-calculator-js', $js_url, [], $js_ver, true);
}

// Shortcode
function odds_calculator_shortcode() {
    // Enqueue assets only when shortcode renders
    odds_calculator_enqueue_assets();
    ob_start();
    ?>
    <!-- Sports Betting Odds Calculator by SportyTilt HTML -->
    <div id="odds-converter">
        <div class="converter-layout">
            <div class="input-section">
                <label for="odds-format">Convert From:</label>
                <select id="odds-format">
                    <option value="decimal" selected>Decimal</option>
                    <option value="american">American (Moneyline)</option>
                    <option value="fractional">Fractional</option>
                    <option value="implied">Implied Probability (%)</option>
                </select>
                <label for="input-odds">Enter Odds:</label>
                <input type="text" id="input-odds" placeholder="e.g., 1.50">
                <label for="wager">Enter Bet Amount (optional):</label>
                <input type="number" id="wager" placeholder="e.g., 10" step="0.01" min="0">
                <div class="button-container">
                    <button id="calculate">Calculate</button>
                    <button id="reset-converter">Reset</button>
                </div>
            </div>
            <div class="results-section">
                <div class="results-grid">
                    <div class="result-box">
                        <p>Decimal Odds</p>
                        <div class="number-box" id="decimal-odds-result">0.00</div>
                    </div>
                    <div class="result-box">
                        <p>American Odds</p>
                        <div class="number-box" id="american-odds-result">0.00</div>
                    </div>
                    <div class="result-box">
                        <p>Fractional Odds</p>
                        <div class="number-box" id="fractional-odds-result">0/1</div>
                    </div>
                    <div class="result-box">
                        <p>Implied Probability</p>
                        <div class="number-box" id="implied-odds-result">0.00%</div>
                    </div>
                    <div class="result-box">
                        <p>Total Payout</p>
                        <div class="number-box" id="payout">0.00</div>
                    </div>
                    <div class="result-box">
                        <p>Profit</p>
                        <div class="number-box" id="profit">0.00</div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php
    return ob_get_clean();
}
add_shortcode( 'odds_calculator', 'odds_calculator_shortcode' );
