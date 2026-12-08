<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Admin_Menu {
    public function __construct() {
        add_action( 'admin_menu', array( $this, 'add_menus' ) );
        add_action( 'admin_init', array( $this, 'onboarding_redirect' ) );
    }

    public function onboarding_redirect() {
        if ( get_option( 'acse_activation_redirect', false ) ) {
            delete_option( 'acse_activation_redirect' );

            // phpcs:ignore WordPress.Security.NonceVerification.Recommended
            if ( ! isset( $_GET['activate-multi'] ) ) {
                wp_safe_redirect( admin_url( 'admin.php?page=acse-onboarding' ) );
                exit;
            }
        }
    }

    public function add_menus() {
        add_menu_page(
            __( 'Solar Estimator', 'anmolcheema-solar-estimator' ),
            __( 'Solar Estimator', 'anmolcheema-solar-estimator' ),
            'manage_options',
            'acse-dashboard',
            array( $this, 'render_dashboard' ),
            'dashicons-lightbulb',
            81
        );
        add_submenu_page( 'acse-dashboard', __( 'Leads', 'anmolcheema-solar-estimator' ), __( 'Leads', 'anmolcheema-solar-estimator' ), 'manage_options', 'acse-leads', array( $this, 'render_leads' ) );
        add_submenu_page( 'acse-dashboard', __( 'Calculators', 'anmolcheema-solar-estimator' ), __( 'Calculators', 'anmolcheema-solar-estimator' ), 'manage_options', 'acse-calculators', array( $this, 'render_calculators' ) );
        add_submenu_page( 'acse-dashboard', __( 'Pricing', 'anmolcheema-solar-estimator' ), __( 'Pricing', 'anmolcheema-solar-estimator' ), 'manage_options', 'acse-pricing', array( $this, 'render_pricing' ) );
        add_submenu_page( 'acse-dashboard', __( 'Settings', 'anmolcheema-solar-estimator' ), __( 'Settings', 'anmolcheema-solar-estimator' ), 'manage_options', 'acse-settings', array( $this, 'render_settings' ) );

        add_submenu_page( null, __( 'Onboarding', 'anmolcheema-solar-estimator' ), __( 'Onboarding', 'anmolcheema-solar-estimator' ), 'manage_options', 'acse-onboarding', array( $this, 'render_onboarding' ) );
    }

    public function render_dashboard() { include ACSE_PLUGIN_DIR . 'admin/views/dashboard.php'; }
    public function render_leads() { include ACSE_PLUGIN_DIR . 'admin/views/leads.php'; }
    public function render_settings() { include ACSE_PLUGIN_DIR . 'admin/views/settings.php'; }
    public function render_calculators() { include ACSE_PLUGIN_DIR . 'admin/views/calculators.php'; }
    public function render_pricing() { include ACSE_PLUGIN_DIR . 'admin/views/pricing.php'; }
    public function render_onboarding() { include ACSE_PLUGIN_DIR . 'admin/views/onboarding.php'; }
}