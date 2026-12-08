<?php

if (! defined('ABSPATH')) {
  exit; // Exit if accessed directly.
}

/**
 * Shortcode to display the Divine SIP Calculator.
 * 
 * @return string HTML content of the calculator.
 */
function dpsip_calculator_shortcode()
{
  // Ensure scripts/styles are loaded only when shortcode is used (Optimization)
  // Note: You should ensure your wp_enqueue_script calls utilize this or load globally if preferred.

  ob_start();
?>
  <main class="dp-sip-container">
    <div class="dp-sip-main-card">
      <div class="dp-sip-left-section">
        <!-- SIP/Lumpsum Toggle -->
        <div class="dp-sip-toggle-row">
          <button id="dpSipBtnSip" class="dp-sip-toggle-btn dp-sip-active">
            <?php esc_html_e('SIP', 'divine-sip-calculator'); ?>
          </button>
          <button id="dpSipBtnLump" class="dp-sip-toggle-btn">
            <?php esc_html_e('Lumpsum', 'divine-sip-calculator'); ?>
          </button>
        </div>

        <!-- Payment Frequency (Hidden on Lumpsum) -->
        <div class="dp-sip-form-row" id="dpSipPaymentFrequencyRow">
          <div class="dp-sip-label-row">
            <label><?php esc_html_e('Payment Frequency', 'divine-sip-calculator'); ?></label>
            <div class="dp-sip-dropdown-wrapper">
              <button class="dp-sip-dropdown-btn" id="dpSipFrequencyBtn">
                <span class="dp-sip-dropdown-text"><?php esc_html_e('Monthly', 'divine-sip-calculator'); ?></span>
                <svg width="12" height="8" viewBox="0 0 12 8" fill="none">
                  <path d="M1 1.5L6 6.5L11 1.5" stroke="#000" stroke-width="1.5" stroke-linecap="round" />
                </svg>
              </button>
              <div class="dp-sip-dropdown-content" id="dpSipFrequencyDropdown">
                <div class="dp-sip-dropdown-option" data-value="monthly"><?php esc_html_e('Monthly', 'divine-sip-calculator'); ?></div>
                <div class="dp-sip-dropdown-option" data-value="quarterly"><?php esc_html_e('Quarterly', 'divine-sip-calculator'); ?></div>
                <div class="dp-sip-dropdown-option" data-value="yearly"><?php esc_html_e('Yearly', 'divine-sip-calculator'); ?></div>
              </div>
            </div>
          </div>
        </div>

        <!-- Investment -->
        <div class="dp-sip-form-row">
          <div class="dp-sip-label-row">
            <label><?php esc_html_e('Investment', 'divine-sip-calculator'); ?></label>
            <div class="dp-sip-dropdown-wrapper">
              <div class="dp-sip-investment-input-wrapper" id="dpSipInvestmentInputWrapper">
                <span class="dp-sip-rupee-symbol">₹</span>
                <input type="text" id="dpSipInvestmentInput" class="dp-sip-investment-input" value="10,00,000" aria-label="<?php esc_attr_e('Investment Amount', 'divine-sip-calculator'); ?>" />
                <svg width="12" height="8" viewBox="0 0 12 8" fill="none">
                  <path d="M1 1.5L6 6.5L11 1.5" stroke="#000" stroke-width="1.5" stroke-linecap="round" />
                </svg>
              </div>
              <div class="dp-sip-dropdown-content dp-sip-investment-dropdown" id="dpSipInvestmentDropdown">
                <div class="dp-sip-dropdown-option" data-value="500000">₹5,00,000</div>
                <div class="dp-sip-dropdown-option" data-value="1000000">₹10,00,000</div>
                <div class="dp-sip-dropdown-option" data-value="1500000">₹15,00,000</div>
                <div class="dp-sip-dropdown-option" data-value="2500000">₹25,00,000</div>
                <div class="dp-sip-dropdown-option" data-value="3500000">₹35,00,000</div>
                <div class="dp-sip-dropdown-option" data-value="5000000">₹50,00,000</div>
              </div>
            </div>
          </div>
          <div class="dp-sip-slider-row" id="dpSipInvestmentSlider">
            <div class="dp-sip-slider-container">
              <div class="dp-sip-slider-track"></div>
              <div class="dp-sip-slider-fill" id="dpSipAmountFill"></div>
            </div>
            <input type="range" id="dpSipAmountSlider" min="500" max="5000000" step="500" value="1000000" aria-label="<?php esc_attr_e('Investment Slider', 'divine-sip-calculator'); ?>" />
          </div>
        </div>

        <!-- Annual Step Up -->
        <div class="dp-sip-form-row" id="dpSipStepUpRow">
          <div class="dp-sip-label-row">
            <div class="dp-sip-toggle-switch-wrapper">
              <label><?php esc_html_e('Annual Step Up', 'divine-sip-calculator'); ?></label>
              <label class="dp-sip-toggle-switch">
                <input type="checkbox" id="dpSipStepUpToggle" aria-label="<?php esc_attr_e('Toggle Step Up', 'divine-sip-calculator'); ?>" />
                <span class="dp-sip-toggle-slider"></span>
              </label>
            </div>
            <div>
              <div class="dp-sip-step-value dp-sip-disabled" id="dpSipStepValueWrapper">
                <input type="text" id="dpSipStepValueInput" value="0%" disabled aria-label="<?php esc_attr_e('Step Up Percentage', 'divine-sip-calculator'); ?>" />
              </div>
            </div>
          </div>
          <div class="dp-sip-slider-row">
            <div class="dp-sip-slider-container">
              <div class="dp-sip-slider-track"></div>
              <div class="dp-sip-slider-fill" id="dpSipStepFill"></div>
            </div>
            <input type="range" id="dpSipStepSlider" min="0" max="50" step="0.5" value="0" disabled aria-label="<?php esc_attr_e('Step Up Slider', 'divine-sip-calculator'); ?>" />
          </div>
        </div>

        <!-- Expected Return Rate -->
        <div class="dp-sip-form-row">
          <div class="dp-sip-label-row">
            <label><?php esc_html_e('Expected return rate (p.a)', 'divine-sip-calculator'); ?></label>
            <div class="dp-sip-rate-badge">
              <input type="text" id="dpSipRateValueInput" value="12%" aria-label="<?php esc_attr_e('Return Rate', 'divine-sip-calculator'); ?>" />
            </div>
          </div>
          <div class="dp-sip-slider-row">
            <div class="dp-sip-slider-container">
              <div class="dp-sip-slider-track"></div>
              <div class="dp-sip-slider-fill" id="dpSipRateFill"></div>
            </div>
            <input type="range" id="dpSipRateSlider" min="1" max="40" step="0.5" value="12" aria-label="<?php esc_attr_e('Return Rate Slider', 'divine-sip-calculator'); ?>" />
          </div>
        </div>

        <!-- Time Period -->
        <div class="dp-sip-form-row">
          <div class="dp-sip-label-row">
            <label><?php esc_html_e('Time Period', 'divine-sip-calculator'); ?></label>
            <div class="dp-sip-rate-badge">
              <input type="text" id="dpSipTimeValueInput" value="10Yr" aria-label="<?php esc_attr_e('Time Period Input', 'divine-sip-calculator'); ?>" />
            </div>
          </div>
          <div class="dp-sip-slider-row">
            <div class="dp-sip-slider-container">
              <div class="dp-sip-slider-track"></div>
              <div class="dp-sip-slider-fill" id="dpSipTimeFill"></div>
            </div>
            <input type="range" id="dpSipTimeSlider" min="1" max="50" step="1" value="10" aria-label="<?php esc_attr_e('Time Period Slider', 'divine-sip-calculator'); ?>" />
          </div>
        </div>
      </div>

      <!-- RIGHT SECTION: CHART -->
      <div class="dp-sip-right-section">
        <div class="dp-sip-chart-wrapper">
          <div class="dp-sip-pie-chart-container">
            <canvas id="dpSipPieChart"></canvas>
          </div>

          <div class="dp-sip-custom-legend" id="dpSipChartLegend"></div>
        </div>

        <!-- Tooltip -->
        <div id="dpSipTooltip"></div>

        <div class="dp-sip-summary-stats">
          <div class="dp-sip-stat-row">
            <span class="dp-sip-stat-label"><?php esc_html_e('Invested Amount', 'divine-sip-calculator'); ?></span>
            <span class="dp-sip-stat-value" id="dpSipInvestedAmount">₹12,00,000 <span class="dp-sip-stat-lacs">(₹12.00 lacs)</span></span>
          </div>
          <div class="dp-sip-stat-row">
            <span class="dp-sip-stat-label"><?php esc_html_e('Est. returns', 'divine-sip-calculator'); ?></span>
            <span class="dp-sip-stat-value" id="dpSipEstReturns">₹11,19,695 <span class="dp-sip-stat-lacs">(₹11.20 lacs)</span></span>
          </div>
          <div class="dp-sip-stat-row">
            <span class="dp-sip-stat-label"><?php esc_html_e('Total value', 'divine-sip-calculator'); ?></span>
            <span class="dp-sip-stat-value" id="dpSipTotalValue">₹23,19,695 <span class="dp-sip-stat-lacs">(₹23.20 lacs)</span></span>
          </div>
        </div>
      </div>
    </div>

    <!-- Table Section -->
    <div class="dp-sip-table-section">
      <h5 class="dp-sip-table-title">
        <?php
        /* translators: %s: Percentage rate */
        printf(esc_html__('Projected Returns for various time duration (@%s%%)', 'divine-sip-calculator'), '<span id="dpSipTableRate">12</span>');
        ?>
      </h5>
      <div class="dp-sip-table-wrapper">
        <table>
          <thead>
            <tr>
              <th class="dp-sip-duration"><?php esc_html_e('Duration', 'divine-sip-calculator'); ?></th>
              <th><?php esc_html_e('Amount', 'divine-sip-calculator'); ?></th>
              <th><?php esc_html_e('Est. Returns', 'divine-sip-calculator'); ?></th>
              <th><?php esc_html_e('Future Value', 'divine-sip-calculator'); ?></th>
            </tr>
          </thead>
          <tbody id="dpSipTableBody"></tbody>
        </table>
      </div>
    </div>
  </main>
<?php
  return ob_get_clean();
}

// Updated shortcode name to use unique prefix
add_shortcode('dpsip_calculator', 'dpsip_calculator_shortcode');
