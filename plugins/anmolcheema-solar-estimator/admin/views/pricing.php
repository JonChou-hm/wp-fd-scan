<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="wrap">
    <h1><?php esc_html_e( 'Pricing Variables', 'anmolcheema-solar-estimator' ); ?></h1>
    <p><?php esc_html_e( 'Update your base equipment costs, margins, and labor variables for accurate estimates.', 'anmolcheema-solar-estimator' ); ?></p>

    <div class="acse-dashboard-widget" style="max-width: 800px; margin-top: 20px;">
        <form method="post" action="options.php">
            <?php
                settings_fields( 'acse_pricing_settings' );
                do_settings_sections( 'acse_pricing_settings' );
                submit_button( __( 'Save Pricing Variables', 'anmolcheema-solar-estimator' ) );
            ?>
        </form>
    </div>
</div>