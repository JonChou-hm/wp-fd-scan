<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="acse-onboarding-wrap">
    <div class="acse-onboarding-header">
        <h1><?php esc_html_e( 'Welcome to AnmolCheema Solar Estimator', 'anmolcheema-solar-estimator' ); ?></h1>
        <p><?php esc_html_e( "Let's configure your solar estimator in 3 quick steps.", 'anmolcheema-solar-estimator' ); ?></p>
    </div>

    <div class="acse-onboarding-card">
        <form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" id="acse-onboarding-form">
            <input type="hidden" name="action" value="acse_save_onboarding">
            <?php wp_nonce_field( 'acse_onboarding_setup', 'acse_onboarding_nonce' ); ?>

            <!-- STEP 1: General Info -->
            <div class="acse-step active" id="acse-ob-step-1">
                <h2><?php esc_html_e( 'Step 1: Localization & Contact', 'anmolcheema-solar-estimator' ); ?></h2>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Currency Symbol', 'anmolcheema-solar-estimator' ); ?></th>
                        <td><input type="text" name="acse_currency_symbol" value="<?php echo esc_attr( get_option( 'acse_currency_symbol', '$' ) ); ?>" class="regular-text" placeholder="$, €, £, ₹" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Admin Notification Email', 'anmolcheema-solar-estimator' ); ?></th>
                        <td><input type="email" name="acse_admin_email" value="<?php echo esc_attr( get_option( 'acse_admin_email', get_option( 'admin_email' ) ) ); ?>" class="regular-text" /></td>
                    </tr>
                </table>
                <div class="acse-ob-actions">
                    <button type="button" class="button button-primary button-hero acse-next-step" data-target="acse-ob-step-2"><?php esc_html_e( 'Next: Set Pricing', 'anmolcheema-solar-estimator' ); ?></button>
                </div>
            </div>

            <!-- STEP 2: Pricing Logic -->
            <div class="acse-step" id="acse-ob-step-2" style="display: none;">
                <h2><?php esc_html_e( 'Step 2: Base Pricing Metrics', 'anmolcheema-solar-estimator' ); ?></h2>
                <p><?php esc_html_e( 'These values power the automated cost estimates. You can change them later.', 'anmolcheema-solar-estimator' ); ?></p>
                <table class="form-table">
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Price per Panel', 'anmolcheema-solar-estimator' ); ?></th>
                        <td><input type="number" step="0.01" name="acse_panel_price" value="<?php echo esc_attr( get_option( 'acse_panel_price', '250' ) ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Base Inverter Cost', 'anmolcheema-solar-estimator' ); ?></th>
                        <td><input type="number" step="0.01" name="acse_inverter_price" value="<?php echo esc_attr( get_option( 'acse_inverter_price', '1500' ) ); ?>" class="regular-text" /></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e( 'Flat Installation/Labor', 'anmolcheema-solar-estimator' ); ?></th>
                        <td><input type="number" step="0.01" name="acse_labour_cost" value="<?php echo esc_attr( get_option( 'acse_labour_cost', '1000' ) ); ?>" class="regular-text" /></td>
                    </tr>
                </table>
                <div class="acse-ob-actions">
                    <button type="button" class="button acse-prev-step" data-target="acse-ob-step-1"><?php esc_html_e( 'Back', 'anmolcheema-solar-estimator' ); ?></button>
                    <button type="button" class="button button-primary button-hero acse-next-step" data-target="acse-ob-step-3"><?php esc_html_e( 'Next: Finalize', 'anmolcheema-solar-estimator' ); ?></button>
                </div>
            </div>

            <!-- STEP 3: Completion -->
            <div class="acse-step" id="acse-ob-step-3" style="display: none;">
                <h2><?php esc_html_e( "Step 3: You're Ready!", 'anmolcheema-solar-estimator' ); ?></h2>
                <div class="acse-success-box">
                    <p><?php esc_html_e( 'Your calculator is configured. Display it anywhere on your site using:', 'anmolcheema-solar-estimator' ); ?></p>
                    <code style="font-size: 1.5em; padding: 10px; display: block; margin: 15px 0; background: #f0f0f1; border-radius: 4px;">[acse_solar_calculator]</code>
                    <p><?php esc_html_e( 'Or search for the "Solar Calculator" block in the Gutenberg editor.', 'anmolcheema-solar-estimator' ); ?></p>
                </div>
                <div class="acse-ob-actions">
                    <button type="button" class="button acse-prev-step" data-target="acse-ob-step-2"><?php esc_html_e( 'Back', 'anmolcheema-solar-estimator' ); ?></button>
                    <button type="submit" class="button button-primary button-hero"><?php esc_html_e( 'Save & Go to Dashboard', 'anmolcheema-solar-estimator' ); ?></button>
                </div>
            </div>
        </form>
    </div>
</div>