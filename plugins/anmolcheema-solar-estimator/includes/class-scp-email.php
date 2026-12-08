<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Email {
    public static function send_admin_notification( $lead_data ) {
        $to = get_option( 'acse_admin_email', get_option( 'admin_email' ) );

        /* translators: 1: Site name, 2: Customer name */
        $subject = sprintf( __( '[%1$s] New Solar Lead: %2$s', 'anmolcheema-solar-estimator' ), get_bloginfo( 'name' ), $lead_data['customer_name'] );

        $message  = "New solar quote request:\n\n";
        /* translators: %s: Customer name */
        $message .= sprintf( __( 'Name: %s', 'anmolcheema-solar-estimator' ), $lead_data['customer_name'] ) . "\n";
        /* translators: %s: Customer email */
        $message .= sprintf( __( 'Email: %s', 'anmolcheema-solar-estimator' ), $lead_data['customer_email'] ) . "\n";
        if ( ! empty( $lead_data['customer_phone'] ) ) {
            /* translators: %s: Customer phone number */
            $message .= sprintf( __( 'Phone: %s', 'anmolcheema-solar-estimator' ), $lead_data['customer_phone'] ) . "\n";
        }
        if ( ! empty( $lead_data['project_location'] ) ) {
            /* translators: %s: Project location */
            $message .= sprintf( __( 'Location: %s', 'anmolcheema-solar-estimator' ), $lead_data['project_location'] ) . "\n";
        }

        $message .= "\n" . __( '--- System Details ---', 'anmolcheema-solar-estimator' ) . "\n";
        /* translators: %s: Monthly energy consumption */
        $message .= sprintf( __( 'Consumption: %s kWh', 'anmolcheema-solar-estimator' ), $lead_data['monthly_consumption'] ) . "\n";
        /* translators: %s: System capacity */
        $message .= sprintf( __( 'Capacity: %s kW', 'anmolcheema-solar-estimator' ), $lead_data['system_capacity'] ) . "\n";
        if ( ! empty( $lead_data['add_ons'] ) ) {
            /* translators: %s: Selected add-ons */
            $message .= sprintf( __( 'Add-ons: %s', 'anmolcheema-solar-estimator' ), $lead_data['add_ons'] ) . "\n";
        }

        $currency = get_option( 'acse_currency_symbol', '$' );
        /* translators: 1: Currency symbol, 2: Gross cost amount */
        $message .= sprintf( __( 'Gross Cost: %1$s%2$s', 'anmolcheema-solar-estimator' ), $currency, number_format( (float) $lead_data['estimated_cost'], 2 ) ) . "\n";
        /* translators: 1: Currency symbol, 2: Net cost amount */
        $message .= sprintf( __( 'Net Cost (Post-ITC): %1$s%2$s', 'anmolcheema-solar-estimator' ), $currency, number_format( (float) $lead_data['net_cost'], 2 ) ) . "\n";
        /* translators: 1: Currency symbol, 2: Monthly loan payment */
        $message .= sprintf( __( 'Loan Payment: %1$s%2$s/mo', 'anmolcheema-solar-estimator' ), $currency, number_format( (float) $lead_data['loan_monthly_payment'], 2 ) ) . "\n";

        wp_mail( $to, $subject, $message );
    }

    public static function send_customer_confirmation( $lead_data ) {
        if ( ! get_option( 'acse_enable_customer_email', 1 ) ) return;

        $to = $lead_data['customer_email'];
        /* translators: %s: Site name */
        $subject     = sprintf( __( 'Your Solar Estimate from %s', 'anmolcheema-solar-estimator' ), get_bloginfo( 'name' ) );
        $custom_body = get_option( 'acse_email_body', '' );
        $currency    = get_option( 'acse_currency_symbol', '$' );

        if ( ! empty( $custom_body ) ) {
            $message = str_replace(
                array( '{customer_name}', '{system_size}', '{estimated_cost}', '{net_cost}', '{loan_payment}' ),
                array(
                    $lead_data['customer_name'],
                    $lead_data['system_capacity'],
                    $currency . number_format( (float) $lead_data['estimated_cost'], 2 ),
                    $currency . number_format( (float) $lead_data['net_cost'], 2 ),
                    $currency . number_format( (float) $lead_data['loan_monthly_payment'], 2 ),
                ),
                $custom_body
            );
        } else {
            /* translators: %s: Customer name */
            $message  = sprintf( __( 'Hello %s,', 'anmolcheema-solar-estimator' ), $lead_data['customer_name'] ) . "\n\n";
            $message .= __( 'Here is a summary of your preliminary solar estimate:', 'anmolcheema-solar-estimator' ) . "\n\n";
            /* translators: %s: System capacity */
            $message .= sprintf( __( 'System Size: %s kW', 'anmolcheema-solar-estimator' ), $lead_data['system_capacity'] ) . "\n";
            /* translators: 1: Currency symbol, 2: Net cost amount */
            $message .= sprintf( __( 'Net Cash Price: %1$s%2$s', 'anmolcheema-solar-estimator' ), $currency, number_format( (float) $lead_data['net_cost'], 2 ) ) . "\n";
            /* translators: 1: Currency symbol, 2: Monthly loan payment */
            $message .= sprintf( __( 'Estimated Loan: %1$s%2$s/mo', 'anmolcheema-solar-estimator' ), $currency, number_format( (float) $lead_data['loan_monthly_payment'], 2 ) ) . "\n\n";
            $message .= __( 'Our team will contact you shortly.', 'anmolcheema-solar-estimator' ) . "\n\n" . get_bloginfo( 'name' );
        }

        wp_mail( $to, $subject, $message );
    }
}