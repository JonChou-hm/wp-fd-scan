<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div id="acse-results" class="acse-results-wrapper" style="display:none;">
    <h3 class="acse-results-title"><?php esc_html_e( 'Your Solar Estimate', 'anmolcheema-solar-estimator' ); ?></h3>

    <div class="acse-results-grid">
        <div class="acse-result-box">
            <p class="acse-result-label"><?php esc_html_e( 'Recommended System', 'anmolcheema-solar-estimator' ); ?></p>
            <p class="acse-result-value"><span id="acse-res-capacity">0</span> <small>kW</small></p>
        </div>
        <div class="acse-result-box">
            <p class="acse-result-label"><?php esc_html_e( 'Estimated Gross Cost', 'anmolcheema-solar-estimator' ); ?></p>
            <p class="acse-result-value" style="font-size:1.2em; opacity:0.8;"><small><?php echo esc_html( get_option( 'acse_currency_symbol', '$' ) ); ?></small><span id="acse-res-gross">0</span></p>
        </div>
        <div class="acse-result-box">
            <p class="acse-result-label"><?php esc_html_e( 'Net Cash Price (After ITC/Rebates)', 'anmolcheema-solar-estimator' ); ?></p>
            <p class="acse-result-value" style="color: var(--acse-primary);"><small><?php echo esc_html( get_option( 'acse_currency_symbol', '$' ) ); ?></small><span id="acse-res-net">0</span></p>
        </div>
        <div class="acse-result-box">
            <p class="acse-result-label"><?php esc_html_e( 'Financing Option', 'anmolcheema-solar-estimator' ); ?></p>
            <p class="acse-result-value"><small><?php echo esc_html( get_option( 'acse_currency_symbol', '$' ) ); ?></small><span id="acse-res-loan">0</span><small>/mo</small></p>
        </div>
        <div class="acse-result-box">
            <p class="acse-result-label"><?php esc_html_e( 'Annual Savings', 'anmolcheema-solar-estimator' ); ?></p>
            <p class="acse-result-value"><small><?php echo esc_html( get_option( 'acse_currency_symbol', '$' ) ); ?></small><span id="acse-res-savings">-</span></p>
        </div>
        <div class="acse-result-box">
            <p class="acse-result-label"><?php esc_html_e( 'Estimated Payback', 'anmolcheema-solar-estimator' ); ?></p>
            <p class="acse-result-value"><span id="acse-res-payback">-</span> <small>Years</small></p>
        </div>
    </div>

    <div class="acse-action-buttons">
        <button type="button" class="acse-btn acse-btn-secondary acse-print-btn"><?php esc_html_e( 'Download PDF Report', 'anmolcheema-solar-estimator' ); ?></button>
        <button type="button" class="acse-btn acse-btn-outline acse-reset-btn" onclick="location.reload()"><?php esc_html_e( 'Start Over', 'anmolcheema-solar-estimator' ); ?></button>
    </div>
</div>