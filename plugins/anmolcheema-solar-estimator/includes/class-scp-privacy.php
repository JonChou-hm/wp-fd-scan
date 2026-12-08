<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Privacy {
    public function __construct() {
        add_action( 'admin_init', array( $this, 'register_privacy_policy' ) );
        add_filter( 'wp_privacy_personal_data_exporters', array( $this, 'register_exporter' ) );
        add_filter( 'wp_privacy_personal_data_erasers', array( $this, 'register_eraser' ) );
    }

    public function register_privacy_policy() {
        if ( function_exists( 'wp_add_privacy_policy_content' ) ) {
            wp_add_privacy_policy_content( 'AnmolCheema Solar Estimator', __( 'This plugin collects user names, emails, and property details to generate preliminary solar estimates and contact the user.', 'anmolcheema-solar-estimator' ) );
        }
    }

    public function register_exporter( $exporters ) {
        $exporters['anmolcheema-solar-estimator'] = array(
            'exporter_friendly_name' => __( 'AnmolCheema Solar Estimator Leads', 'anmolcheema-solar-estimator' ),
            'callback'               => array( $this, 'export_personal_data' ),
        );
        return $exporters;
    }

    public function register_eraser( $erasers ) {
        $erasers['anmolcheema-solar-estimator'] = array(
            'eraser_friendly_name' => __( 'AnmolCheema Solar Estimator Leads', 'anmolcheema-solar-estimator' ),
            'callback'             => array( $this, 'erase_personal_data' ),
        );
        return $erasers;
    }

    public function export_personal_data( $email_address, $page = 1 ) {
        global $wpdb;
        $acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );

        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
        $leads = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$acse_table} WHERE customer_email = %s", $email_address ) );
        // phpcs:enable

        $export_items = array();
        foreach ( $leads as $lead ) {
            $export_items[] = array(
                'group_id'    => 'anmolcheema-solar-estimator',
                'group_label' => __( 'Solar Estimates', 'anmolcheema-solar-estimator' ),
                'item_id'     => "acse-lead-{$lead->id}",
                'data'        => array(
                    array( 'name' => __( 'Name', 'anmolcheema-solar-estimator' ), 'value' => $lead->customer_name ),
                    array( 'name' => __( 'System Capacity', 'anmolcheema-solar-estimator' ), 'value' => $lead->system_capacity . ' kW' ),
                    array( 'name' => __( 'Date', 'anmolcheema-solar-estimator' ), 'value' => $lead->created_at ),
                ),
            );
        }
        return array( 'data' => $export_items, 'done' => true );
    }

    public function erase_personal_data( $email_address, $page = 1 ) {
        global $wpdb;
        $acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
        $rows = $wpdb->delete( $acse_table, array( 'customer_email' => $email_address ) );
        // phpcs:enable

        return array( 'items_removed' => ( $rows > 0 ), 'items_retained' => false, 'messages' => array(), 'done' => true );
    }
}