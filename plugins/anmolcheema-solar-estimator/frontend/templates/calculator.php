<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="acse-calculator-wrapper">
    <div class="acse-progress-bar"><div class="acse-progress-fill" id="acse-progress"></div></div>

    <form id="acse-calculator-form">
        <div class="acse-step" id="acse-step-1">
            <h3 class="acse-step-title"><?php esc_html_e( 'Property Information', 'anmolcheema-solar-estimator' ); ?></h3>

            <label class="acse-label"><?php esc_html_e( 'Monthly Electricity Consumption (kWh)', 'anmolcheema-solar-estimator' ); ?></label>
            <input type="number" id="acse-consumption" class="acse-input" name="monthly_consumption" required min="1" placeholder="e.g. 800" />

            <label class="acse-label"><?php esc_html_e( 'Estimated Electricity Rate', 'anmolcheema-solar-estimator' ); ?> (<?php echo esc_html( get_option( 'acse_currency_symbol', '$' ) ); ?>/kWh)</label>
            <input type="number" id="acse-rate" class="acse-input" name="electricity_rate" step="0.01" value="0.15" required />

            <?php if ( get_option( 'acse_field_location', 0 ) ) : ?>
            <label class="acse-label"><?php esc_html_e( 'City / Project Location', 'anmolcheema-solar-estimator' ); ?></label>
            <input type="text" id="acse-city" class="acse-input" name="project_location" required placeholder="Start typing address..." />
            <?php endif; ?>

            <h4 style="margin: 20px 0 10px;"><?php esc_html_e( 'Optional Add-ons', 'anmolcheema-solar-estimator' ); ?></h4>
            <div class="acse-addon-row">
                <input type="checkbox" id="acse-addon-battery" name="addon_battery" value="1">
                <label for="acse-addon-battery"><?php esc_html_e( 'Add Battery Backup System', 'anmolcheema-solar-estimator' ); ?></label>
            </div>
            <div class="acse-addon-row">
                <input type="checkbox" id="acse-addon-ev" name="addon_ev" value="1">
                <label for="acse-addon-ev"><?php esc_html_e( 'Add Level 2 EV Charger', 'anmolcheema-solar-estimator' ); ?></label>
            </div>

            <button type="button" class="acse-btn acse-btn-primary acse-next-btn" style="margin-top: 20px;"><?php esc_html_e( 'Next Step', 'anmolcheema-solar-estimator' ); ?></button>
        </div>

        <div class="acse-step" id="acse-step-2" style="display:none;">
            <h3 class="acse-step-title"><?php esc_html_e( 'Your Details', 'anmolcheema-solar-estimator' ); ?></h3>

            <label class="acse-label"><?php esc_html_e( 'Name', 'anmolcheema-solar-estimator' ); ?></label>
            <input type="text" id="acse-name" class="acse-input" name="customer_name" required />

            <label class="acse-label"><?php esc_html_e( 'Email Address', 'anmolcheema-solar-estimator' ); ?></label>
            <input type="email" id="acse-email" class="acse-input" name="customer_email" required />

            <?php if ( get_option( 'acse_field_phone', 0 ) ) : ?>
            <label class="acse-label"><?php esc_html_e( 'Phone Number', 'anmolcheema-solar-estimator' ); ?></label>
            <input type="tel" id="acse-phone" class="acse-input" name="customer_phone" required />
            <?php endif; ?>

            <div class="acse-btn-group">
                <button type="button" class="acse-btn acse-btn-secondary acse-back-btn"><?php esc_html_e( 'Back', 'anmolcheema-solar-estimator' ); ?></button>
                <button type="submit" class="acse-btn acse-btn-primary acse-submit-btn"><?php esc_html_e( 'Calculate & Get Quote', 'anmolcheema-solar-estimator' ); ?></button>
            </div>
        </div>
    </form>

    <?php include plugin_dir_path( __FILE__ ) . 'results.php'; ?>
</div>