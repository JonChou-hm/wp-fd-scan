<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap">
    <h1><?php esc_html_e( 'Calculator Settings', 'anmolcheema-solar-estimator' ); ?></h1>
    <p><?php esc_html_e( 'Toggle which features are visible to visitors using the [acse_solar_calculator] shortcode.', 'anmolcheema-solar-estimator' ); ?></p>

    <div class="acse-dashboard-widget" style="max-width: 800px; margin-top: 20px;">
        <form method="post" action="options.php">
            <?php settings_fields( 'acse_calculator_settings' ); ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Enable System Sizing', 'anmolcheema-solar-estimator' ); ?></th>
                    <td><input type="checkbox" checked disabled /> <em><?php esc_html_e( '(Core Feature - Always On)', 'anmolcheema-solar-estimator' ); ?></em></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Enable Cost Estimator', 'anmolcheema-solar-estimator' ); ?></th>
                    <td><input type="checkbox" checked disabled /> <em><?php esc_html_e( '(Core Feature - Always On)', 'anmolcheema-solar-estimator' ); ?></em></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Enable ROI & Savings', 'anmolcheema-solar-estimator' ); ?></th>
                    <td><input type="checkbox" name="acse_calc_roi" value="1" <?php checked( 1, get_option( 'acse_calc_roi', 1 ) ); ?> /></td>
                </tr>
                <tr>
                    <th scope="row"><?php esc_html_e( 'Enable Battery Calculator', 'anmolcheema-solar-estimator' ); ?></th>
                    <td><input type="checkbox" name="acse_calc_battery" value="1" <?php checked( 1, get_option( 'acse_calc_battery', 0 ) ); ?> /></td>
                </tr>
            </table>
            <?php submit_button( __( 'Save Calculator Setup', 'anmolcheema-solar-estimator' ) ); ?>
        </form>
    </div>
</div>