<?php
if ( ! defined( 'ABSPATH' ) ) exit;

class ACSE_Admin_Settings {
    public function __construct() {
        add_action( 'admin_init', array( $this, 'register_settings' ) );
        add_action( 'admin_post_acse_save_onboarding', array( $this, 'save_onboarding' ) );
    }

    public function register_settings() {
        // General & Integration Settings
        register_setting( 'acse_settings', 'acse_currency_symbol', 'sanitize_text_field' );
        register_setting( 'acse_settings', 'acse_admin_email', 'sanitize_email' );
        register_setting( 'acse_settings', 'acse_enable_customer_email', 'absint' );
        register_setting( 'acse_settings', 'acse_webhook_url', 'sanitize_url' );
        register_setting( 'acse_settings', 'acse_gmaps_api', 'sanitize_text_field' );
        register_setting( 'acse_settings', 'acse_email_body', 'wp_kses_post' );

        add_settings_section( 'acse_main_section', __( 'General & Integrations', 'anmolcheema-solar-estimator' ), null, 'acse_settings' );
        add_settings_field( 'acse_currency_symbol', __( 'Currency Symbol', 'anmolcheema-solar-estimator' ), array( $this, 'render_text_field' ), 'acse_settings', 'acse_main_section', array( 'name' => 'acse_currency_symbol' ) );
        add_settings_field( 'acse_admin_email', __( 'Admin Email', 'anmolcheema-solar-estimator' ), array( $this, 'render_text_field' ), 'acse_settings', 'acse_main_section', array( 'name' => 'acse_admin_email' ) );
        add_settings_field( 'acse_webhook_url', __( 'Webhook URL (Zapier/Make)', 'anmolcheema-solar-estimator' ), array( $this, 'render_text_field' ), 'acse_settings', 'acse_main_section', array( 'name' => 'acse_webhook_url', 'desc' => 'JSON payload will be posted to this URL upon form submission.' ) );
        add_settings_field( 'acse_gmaps_api', __( 'Google Maps API Key', 'anmolcheema-solar-estimator' ), array( $this, 'render_text_field' ), 'acse_settings', 'acse_main_section', array( 'name' => 'acse_gmaps_api', 'desc' => 'Enables address autocomplete. Needs "Places API" enabled.' ) );
        add_settings_field( 'acse_email_body', __( 'Custom Customer Email', 'anmolcheema-solar-estimator' ), array( $this, 'render_textarea_field' ), 'acse_settings', 'acse_main_section', array( 'name' => 'acse_email_body', 'desc' => 'Available Shortcodes: {customer_name}, {system_size}, {estimated_cost}, {net_cost}, {loan_payment}. Leave blank for default.' ) );

        // Form Customization Fields
        register_setting( 'acse_settings', 'acse_field_phone', 'absint' );
        register_setting( 'acse_settings', 'acse_field_location', 'absint' );
        register_setting( 'acse_settings', 'acse_track_conversions', 'absint' );
        add_settings_section( 'acse_form_section', __( 'Lead Form Customization', 'anmolcheema-solar-estimator' ), null, 'acse_settings' );
        add_settings_field( 'acse_field_phone', __( 'Ask for Phone Number', 'anmolcheema-solar-estimator' ), array( $this, 'render_checkbox_field' ), 'acse_settings', 'acse_form_section', array( 'name' => 'acse_field_phone' ) );
        add_settings_field( 'acse_field_location', __( 'Ask for City / Location', 'anmolcheema-solar-estimator' ), array( $this, 'render_checkbox_field' ), 'acse_settings', 'acse_form_section', array( 'name' => 'acse_field_location' ) );
        add_settings_field( 'acse_track_conversions', __( 'Fire Conversion Events', 'anmolcheema-solar-estimator' ), array( $this, 'render_checkbox_field' ), 'acse_settings', 'acse_form_section', array( 'name' => 'acse_track_conversions', 'desc' => 'Automatically pushes "generate_lead" to dataLayer and fbq.' ) );

        // Appearance & Branding
        register_setting( 'acse_settings', 'acse_company_logo', 'esc_url_raw' );
        register_setting( 'acse_settings', 'acse_primary_color', 'sanitize_hex_color' );
        add_settings_section( 'acse_appearance_section', __( 'Appearance & Branding', 'anmolcheema-solar-estimator' ), null, 'acse_settings' );
        add_settings_field( 'acse_primary_color', __( 'Primary Brand Color', 'anmolcheema-solar-estimator' ), array( $this, 'render_color_field' ), 'acse_settings', 'acse_appearance_section', array( 'name' => 'acse_primary_color' ) );
        add_settings_field( 'acse_company_logo', __( 'Company Logo URL', 'anmolcheema-solar-estimator' ), array( $this, 'render_text_field' ), 'acse_settings', 'acse_appearance_section', array( 'name' => 'acse_company_logo' ) );

        // Calculator Toggle Settings
        register_setting( 'acse_calculator_settings', 'acse_calc_roi', 'absint' );
        register_setting( 'acse_calculator_settings', 'acse_calc_battery', 'absint' );

        // Pricing Settings
        $pricing_fields = array( 'acse_panel_price', 'acse_inverter_price', 'acse_battery_price', 'acse_labour_cost', 'acse_addon_ev', 'acse_tax_pct', 'acse_margin_pct', 'acse_tax_credit_pct', 'acse_loan_apr', 'acse_loan_term' );
        foreach ( $pricing_fields as $field ) {
            register_setting( 'acse_pricing_settings', $field, 'floatval' );
        }

        add_settings_section( 'acse_pricing_section', __( 'Equipment & Add-ons', 'anmolcheema-solar-estimator' ), null, 'acse_pricing_settings' );
        add_settings_field( 'acse_panel_price', __( 'Price per Panel', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_pricing_section', array( 'name' => 'acse_panel_price' ) );
        add_settings_field( 'acse_inverter_price', __( 'Base Inverter Cost', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_pricing_section', array( 'name' => 'acse_inverter_price' ) );
        add_settings_field( 'acse_battery_price', __( 'Battery Add-on Price', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_pricing_section', array( 'name' => 'acse_battery_price' ) );
        add_settings_field( 'acse_addon_ev', __( 'EV Charger Add-on Price', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_pricing_section', array( 'name' => 'acse_addon_ev' ) );
        add_settings_field( 'acse_labour_cost', __( 'Flat Labour/Install Cost', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_pricing_section', array( 'name' => 'acse_labour_cost' ) );
        add_settings_field( 'acse_margin_pct', __( 'Profit Margin (%)', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_pricing_section', array( 'name' => 'acse_margin_pct' ) );

        add_settings_section( 'acse_finance_section', __( 'Financials & Incentives', 'anmolcheema-solar-estimator' ), null, 'acse_pricing_settings' );
        add_settings_field( 'acse_tax_credit_pct', __( 'Tax Credit / ITC (%)', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_finance_section', array( 'name' => 'acse_tax_credit_pct', 'desc' => 'e.g., 30 for the US Federal Solar Tax Credit.' ) );
        add_settings_field( 'acse_loan_apr', __( 'Default Loan APR (%)', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_finance_section', array( 'name' => 'acse_loan_apr', 'desc' => 'e.g., 6.99' ) );
        add_settings_field( 'acse_loan_term', __( 'Loan Term (Years)', 'anmolcheema-solar-estimator' ), array( $this, 'render_number_field' ), 'acse_pricing_settings', 'acse_finance_section', array( 'name' => 'acse_loan_term', 'desc' => 'e.g., 25' ) );
    }

    public function render_text_field( $args ) {
        $val = get_option( $args['name'], '' );
        echo '<input type="text" name="' . esc_attr( $args['name'] ) . '" value="' . esc_attr( $val ) . '" class="regular-text" />';
        if ( ! empty( $args['desc'] ) ) echo '<p class="description">' . esc_html( $args['desc'] ) . '</p>';
    }

    public function render_color_field( $args ) {
        $val = get_option( $args['name'], '#28a745' );
        echo '<input type="color" name="' . esc_attr( $args['name'] ) . '" value="' . esc_attr( $val ) . '" />';
    }

    public function render_number_field( $args ) {
        $val = get_option( $args['name'], '0' );
        echo '<input type="number" step="0.01" name="' . esc_attr( $args['name'] ) . '" value="' . esc_attr( $val ) . '" class="regular-text" />';
        if ( ! empty( $args['desc'] ) ) echo '<p class="description">' . esc_html( $args['desc'] ) . '</p>';
    }

    public function render_checkbox_field( $args ) {
        $val = get_option( $args['name'], 0 );
        echo '<input type="checkbox" name="' . esc_attr( $args['name'] ) . '" value="1" ' . checked( 1, $val, false ) . ' />';
        if ( ! empty( $args['desc'] ) ) echo '<p class="description">' . esc_html( $args['desc'] ) . '</p>';
    }

    public function render_textarea_field( $args ) {
        $val = get_option( $args['name'], '' );
        echo '<textarea name="' . esc_attr( $args['name'] ) . '" rows="5" class="large-text">' . esc_textarea( $val ) . '</textarea>';
        if ( ! empty( $args['desc'] ) ) echo '<p class="description">' . esc_html( $args['desc'] ) . '</p>';
    }

    public function save_onboarding() {
        if ( ! current_user_can( 'manage_options' ) || ! isset( $_POST['acse_onboarding_nonce'] ) || ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_POST['acse_onboarding_nonce'] ) ), 'acse_onboarding_setup' ) ) wp_die();
        if ( isset( $_POST['acse_currency_symbol'] ) ) update_option( 'acse_currency_symbol', sanitize_text_field( wp_unslash( $_POST['acse_currency_symbol'] ) ) );
        if ( isset( $_POST['acse_admin_email'] ) ) update_option( 'acse_admin_email', sanitize_email( wp_unslash( $_POST['acse_admin_email'] ) ) );
        if ( isset( $_POST['acse_panel_price'] ) ) update_option( 'acse_panel_price', floatval( wp_unslash( $_POST['acse_panel_price'] ) ) );
        if ( isset( $_POST['acse_inverter_price'] ) ) update_option( 'acse_inverter_price', floatval( wp_unslash( $_POST['acse_inverter_price'] ) ) );
        if ( isset( $_POST['acse_labour_cost'] ) ) update_option( 'acse_labour_cost', floatval( wp_unslash( $_POST['acse_labour_cost'] ) ) );
        wp_safe_redirect( admin_url( 'admin.php?page=acse-dashboard' ) );
        exit;
    }
}