<?php if ( ! defined( 'ABSPATH' ) ) exit; ?>
<div class="acse-calculator-wrapper acse-quote-form">
    <h3 style="margin-top:0; color: var(--acse-primary);"><?php esc_html_e( 'Request a Formal Solar Quote', 'anmolcheema-solar-estimator' ); ?></h3>
    <p style="color: #666; font-size: 0.9em; margin-bottom: 20px;"><?php esc_html_e( 'Fill out the form below and our solar engineering team will get back to you with a precise, customized estimate.', 'anmolcheema-solar-estimator' ); ?></p>

    <form id="acse-quote-form-inner" method="post" action="">
        <label class="acse-label"><?php esc_html_e( 'Full Name', 'anmolcheema-solar-estimator' ); ?></label>
        <input type="text" class="acse-input" name="customer_name" required />

        <label class="acse-label"><?php esc_html_e( 'Email Address', 'anmolcheema-solar-estimator' ); ?></label>
        <input type="email" class="acse-input" name="customer_email" required />

        <label class="acse-label"><?php esc_html_e( 'Phone Number', 'anmolcheema-solar-estimator' ); ?></label>
        <input type="tel" class="acse-input" name="customer_phone" />

        <label class="acse-label"><?php esc_html_e( 'Project Details (Optional)', 'anmolcheema-solar-estimator' ); ?></label>
        <textarea name="customer_message" rows="4" class="acse-input"></textarea>

        <button type="submit" class="acse-btn acse-btn-primary acse-submit-btn"><?php esc_html_e( 'Submit Request', 'anmolcheema-solar-estimator' ); ?></button>
    </form>
</div>