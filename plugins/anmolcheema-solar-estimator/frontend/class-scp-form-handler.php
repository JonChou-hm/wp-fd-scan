<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Form_Handler {
    public function __construct() {
        add_action( 'wp_ajax_acse_submit_lead', array( $this, 'handle_submission' ) );
        add_action( 'wp_ajax_nopriv_acse_submit_lead', array( $this, 'handle_submission' ) );
    }

    public function handle_submission() {
        check_ajax_referer( 'acse_submit_lead', 'nonce' );

        $name             = isset( $_POST['customer_name'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_name'] ) ) : '';
        $email            = isset( $_POST['customer_email'] ) ? sanitize_email( wp_unslash( $_POST['customer_email'] ) ) : '';
        $consumption      = isset( $_POST['monthly_consumption'] ) ? floatval( wp_unslash( $_POST['monthly_consumption'] ) ) : 0;
        $electricity_rate = isset( $_POST['electricity_rate'] ) ? floatval( wp_unslash( $_POST['electricity_rate'] ) ) : 0.15;
        $phone            = isset( $_POST['customer_phone'] ) ? sanitize_text_field( wp_unslash( $_POST['customer_phone'] ) ) : '';
        $location         = isset( $_POST['project_location'] ) ? sanitize_text_field( wp_unslash( $_POST['project_location'] ) ) : '';

        if ( empty( $name ) || ! is_email( $email ) || $consumption <= 0 ) {
            wp_send_json_error( array( 'message' => __( 'Invalid data provided.', 'anmolcheema-solar-estimator' ) ) );
        }

        // Add-ons Processing
        $addon_ev_checked      = isset( $_POST['addon_ev'] ) ? 1 : 0;
        $addon_battery_checked = isset( $_POST['addon_battery'] ) ? 1 : 0;
        $addon_cost            = 0;
        $addons_selected       = array();

        if ( $addon_ev_checked ) {
            $addon_cost       += floatval( get_option( 'acse_addon_ev', 0 ) );
            $addons_selected[] = 'EV Charger';
        }
        if ( $addon_battery_checked ) {
            $addon_cost       += floatval( get_option( 'acse_battery_price', 0 ) );
            $addons_selected[] = 'Battery Storage';
        }

        $panel_price    = floatval( get_option( 'acse_panel_price', 250 ) );
        $inverter_price = floatval( get_option( 'acse_inverter_price', 1500 ) );
        $labour_cost    = floatval( get_option( 'acse_labour_cost', 1000 ) );
        $tax_pct        = floatval( get_option( 'acse_tax_pct', 0 ) );
        $margin_pct     = floatval( get_option( 'acse_margin_pct', 20 ) );

        $capacity   = ACSE_Calculation_Engine::calculate_system_size( $consumption, 100, 4.5, 0.8 );
        $panels     = ACSE_Calculation_Engine::calculate_panels( $capacity, 400 );
        $gross_cost = ACSE_Calculation_Engine::calculate_cost( $panels, $panel_price, $inverter_price, $labour_cost, $addon_cost, $tax_pct, $margin_pct );

        // Financials (ITC & Loan)
        $itc_pct           = floatval( get_option( 'acse_tax_credit_pct', 0 ) );
        $tax_credit_amount = $gross_cost * ( $itc_pct / 100 );
        $net_cost          = $gross_cost - $tax_credit_amount;

        $loan_apr  = floatval( get_option( 'acse_loan_apr', 6.99 ) );
        $loan_term = intval( get_option( 'acse_loan_term', 25 ) );
        $loan_pmt  = ACSE_Calculation_Engine::calculate_loan_payment( $net_cost, $loan_apr, $loan_term );

        $savings = ACSE_Calculation_Engine::calculate_savings( $consumption, $capacity, $electricity_rate, 4.5 );
        $roi     = ACSE_Calculation_Engine::calculate_roi( $net_cost, $savings['annual'] );

        $data = array(
            'customer_name'            => $name,
            'customer_email'           => $email,
            'customer_phone'           => $phone,
            'project_location'         => $location,
            'monthly_consumption'      => number_format( (float) $consumption, 2, '.', '' ),
            'system_capacity'          => number_format( (float) $capacity, 2, '.', '' ),
            'panel_quantity'           => (int) $panels,
            'estimated_cost'           => number_format( (float) $gross_cost, 2, '.', '' ),
            'tax_credit_amount'        => number_format( (float) $tax_credit_amount, 2, '.', '' ),
            'net_cost'                 => number_format( (float) $net_cost, 2, '.', '' ),
            'loan_monthly_payment'     => number_format( (float) $loan_pmt, 2, '.', '' ),
            'add_ons'                  => implode( ', ', $addons_selected ),
            'estimated_monthly_savings' => number_format( (float) $savings['monthly'], 2, '.', '' ),
            'estimated_annual_savings' => number_format( (float) $savings['annual'], 2, '.', '' ),
            'estimated_payback_years'  => number_format( (float) $roi['payback_years'], 1, '.', '' ),
        );

        ACSE_Database::insert_lead( $data );
        ACSE_Email::send_admin_notification( $data );
        ACSE_Email::send_customer_confirmation( $data );

        // Webhook Integration (Zapier/Make)
        $webhook = get_option( 'acse_webhook_url' );
        if ( ! empty( $webhook ) ) {
            wp_remote_post( $webhook, array(
                'headers' => array( 'Content-Type' => 'application/json' ),
                'body'    => wp_json_encode( $data ),
            ) );
        }

        wp_send_json_success( array(
            'message'        => __( 'Quote generated!', 'anmolcheema-solar-estimator' ),
            'capacity'       => $data['system_capacity'],
            'gross_cost'     => number_format( $gross_cost, 2 ),
            'itc_amount'     => number_format( $tax_credit_amount, 2 ),
            'net_cost'       => number_format( $net_cost, 2 ),
            'loan_pmt'       => number_format( $loan_pmt, 2 ),
            'savings_annual' => number_format( $savings['annual'], 2 ),
            'payback_years'  => $roi['payback_years'],
            'track'          => (int) get_option( 'acse_track_conversions', 0 ),
        ) );
    }
}