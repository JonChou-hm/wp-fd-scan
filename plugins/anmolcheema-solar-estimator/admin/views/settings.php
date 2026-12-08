<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap">
    <h1><?php esc_html_e( 'General Settings', 'anmolcheema-solar-estimator' ); ?></h1>
    <p><?php esc_html_e( 'Configure core plugin preferences and notification emails.', 'anmolcheema-solar-estimator' ); ?></p>

    <div class="acse-dashboard-widget" style="max-width: 800px; margin-top: 20px;">
        <form method="post" action="options.php">
            <?php
                settings_fields( 'acse_settings' );
                do_settings_sections( 'acse_settings' );
            ?>
            <table class="form-table">
                <tr>
                    <th scope="row"><?php esc_html_e( 'Send Customer Emails', 'anmolcheema-solar-estimator' ); ?></th>
                    <td>
                        <label>
                            <input type="checkbox" name="acse_enable_customer_email" value="1" <?php checked( 1, get_option( 'acse_enable_customer_email', 1 ) ); ?> />
                            <?php esc_html_e( 'Automatically send a copy of the estimate to the customer.', 'anmolcheema-solar-estimator' ); ?>
                        </label>
                    </td>
                </tr>
            </table>
            <?php submit_button(); ?>
        </form>
    </div>
</div>