<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Export {
    public function __construct() {
        add_action( 'admin_init', array( $this, 'handle_export' ) );
    }

    public function handle_export() {
        if ( isset( $_GET['acse_export'] ) && current_user_can( 'manage_options' ) && isset( $_GET['_wpnonce'] ) && wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'acse_export_leads' ) ) {
            global $wpdb;
            $acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );

            // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
            // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
            $leads = $wpdb->get_results( "SELECT id, customer_name, customer_email, monthly_consumption, system_capacity, panel_quantity, estimated_cost, estimated_monthly_savings, estimated_annual_savings, estimated_payback_years, lead_status, created_at FROM {$acse_table} ORDER BY created_at DESC", ARRAY_A );
            // phpcs:enable

            header( 'Content-Type: text/csv' );
            header( 'Content-Disposition: attachment; filename="solar-leads-' . gmdate( 'Y-m-d' ) . '.csv"' );

            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
            $output = fopen( 'php://output', 'w' );
            if ( ! empty( $leads ) ) {
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
                fputcsv( $output, array( 'ID', 'Name', 'Email', 'Monthly Consumption (kWh)', 'System Capacity (kW)', 'Panel Qty', 'Estimated Cost', 'Monthly Savings', 'Annual Savings', 'Payback (Years)', 'Status', 'Date Submitted' ) );

                foreach ( $leads as $lead ) {
                    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fputcsv
                    fputcsv( $output, $lead );
                }
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
            fclose( $output );
            exit;
        }
    }
}