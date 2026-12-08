<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Activator {
    public static function activate() {
        global $wpdb;
        $table_name      = $wpdb->prefix . 'acse_leads';
        $charset_collate = $wpdb->get_charset_collate();

        $sql = "CREATE TABLE $table_name (
            id bigint(20) NOT NULL AUTO_INCREMENT,
            customer_name varchar(100) NOT NULL,
            customer_email varchar(100) NOT NULL,
            customer_phone varchar(50),
            country varchar(50),
            project_location varchar(255),
            property_type varchar(50),
            monthly_bill decimal(10,2),
            monthly_consumption decimal(10,2),
            system_capacity decimal(10,2),
            panel_quantity int(11),
            estimated_cost decimal(12,2),
            tax_credit_amount decimal(12,2),
            net_cost decimal(12,2),
            loan_monthly_payment decimal(10,2),
            add_ons varchar(255),
            estimated_monthly_savings decimal(10,2),
            estimated_annual_savings decimal(12,2),
            estimated_payback_years decimal(5,1),
            customer_message text,
            lead_status varchar(20) DEFAULT 'new',
            consent tinyint(1) DEFAULT 0,
            calculator_type varchar(50),
            created_at datetime DEFAULT CURRENT_TIMESTAMP,
            PRIMARY KEY  (id)
        ) $charset_collate;";

        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        dbDelta( $sql );

        add_option( 'acse_version', ACSE_VERSION );
        add_option( 'acse_activation_redirect', true );
    }
}