<?php
if ( ! defined( 'ABSPATH' ) ) exit;
global $wpdb;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
$acse_lead_id = isset( $_GET['id'] ) ? absint( $_GET['id'] ) : 0;
$acse_table   = esc_sql( $wpdb->prefix . 'acse_leads' );

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
$acse_lead = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$acse_table} WHERE id = %d", $acse_lead_id ) );
// phpcs:enable

if ( ! $acse_lead ) {
    echo '<div class="wrap"><h2>' . esc_html__( 'Lead not found', 'anmolcheema-solar-estimator' ) . '</h2></div>';
    return;
}
$acse_currency = get_option( 'acse_currency_symbol', '$' );
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Lead Details', 'anmolcheema-solar-estimator' ); ?>
        <a href="<?php echo esc_url( admin_url( 'admin.php?page=acse-leads' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Back to Leads', 'anmolcheema-solar-estimator' ); ?></a>
    </h1>

    <div class="acse-dashboard-widget" style="max-width: 800px; margin-top: 20px;">
        <table class="form-table">
            <tr>
                <th><strong><?php esc_html_e( 'Status / Date', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td>
                    <span class="acse-badge" style="background:#e5f5fa; padding:4px 8px; border-radius:4px; margin-right:10px;"><?php echo esc_html( strtoupper( $acse_lead->lead_status ) ); ?></span>
                    <?php echo esc_html( $acse_lead->created_at ); ?>
                </td>
            </tr>
            <tr>
                <th><strong><?php esc_html_e( 'Customer Name', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><?php echo esc_html( $acse_lead->customer_name ); ?></td>
            </tr>
            <tr>
                <th><strong><?php esc_html_e( 'Email', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><a href="mailto:<?php echo esc_attr( $acse_lead->customer_email ); ?>"><?php echo esc_html( $acse_lead->customer_email ); ?></a></td>
            </tr>
            <?php if ( ! empty( $acse_lead->customer_phone ) ) : ?>
            <tr>
                <th><strong><?php esc_html_e( 'Phone Number', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><a href="tel:<?php echo esc_attr( $acse_lead->customer_phone ); ?>"><?php echo esc_html( $acse_lead->customer_phone ); ?></a></td>
            </tr>
            <?php endif; ?>
            <?php if ( ! empty( $acse_lead->project_location ) ) : ?>
            <tr>
                <th><strong><?php esc_html_e( 'Location / City', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><?php echo esc_html( $acse_lead->project_location ); ?></td>
            </tr>
            <?php endif; ?>
            <tr>
                <th><strong><?php esc_html_e( 'Monthly Consumption', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><?php echo esc_html( $acse_lead->monthly_consumption ); ?> kWh</td>
            </tr>
            <tr>
                <th><strong><?php esc_html_e( 'Recommended System', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><?php echo esc_html( $acse_lead->system_capacity ); ?> kW (<?php echo esc_html( $acse_lead->panel_quantity ); ?> Panels)</td>
            </tr>
            <tr>
                <th><strong><?php esc_html_e( 'Estimated Cost', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><?php echo esc_html( $acse_currency . number_format( (float) $acse_lead->estimated_cost, 2 ) ); ?></td>
            </tr>
            <tr>
                <th><strong><?php esc_html_e( 'Annual Savings', 'anmolcheema-solar-estimator' ); ?></strong></th>
                <td><?php echo esc_html( $acse_currency . number_format( (float) $acse_lead->estimated_annual_savings, 2 ) ); ?> (Payback in <?php echo esc_html( $acse_lead->estimated_payback_years ); ?> Yrs)</td>
            </tr>
        </table>
    </div>
</div>