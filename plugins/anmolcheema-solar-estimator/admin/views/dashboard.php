<?php
if ( ! defined( 'ABSPATH' ) ) exit;
global $wpdb;

$acse_table = esc_sql( $wpdb->prefix . 'acse_leads' );

// phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery
// phpcs:disable WordPress.DB.DirectDatabaseQuery.NoCaching
$acse_total_leads  = $wpdb->get_var( "SELECT COUNT(*) FROM {$acse_table}" );
$acse_total_kw     = $wpdb->get_var( "SELECT SUM(system_capacity) FROM {$acse_table}" );
$acse_recent_leads = $wpdb->get_results( "SELECT * FROM {$acse_table} ORDER BY created_at DESC LIMIT 5" );
// phpcs:enable

$acse_currency = get_option( 'acse_currency_symbol', '$' );
?>
<div class="wrap">
    <h1><?php esc_html_e( 'Solar Estimator Dashboard', 'anmolcheema-solar-estimator' ); ?></h1>

    <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(250px, 1fr)); gap: 20px; margin: 20px 0;">
        <div class="acse-dashboard-widget">
            <h3><?php esc_html_e( 'Total Leads Captured', 'anmolcheema-solar-estimator' ); ?></h3>
            <p style="font-size: 2em; margin: 0; font-weight: bold; color: #2271b1;"><?php echo intval( $acse_total_leads ); ?></p>
        </div>
        <div class="acse-dashboard-widget">
            <h3><?php esc_html_e( 'Total Pipeline (kW)', 'anmolcheema-solar-estimator' ); ?></h3>
            <p style="font-size: 2em; margin: 0; font-weight: bold; color: #28a745;"><?php echo esc_html( number_format( (float) $acse_total_kw, 1 ) ); ?> kW</p>
        </div>
        <div class="acse-dashboard-widget">
            <h3><?php esc_html_e( 'Quick Actions', 'anmolcheema-solar-estimator' ); ?></h3>
            <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=acse-leads&acse_export=1' ), 'acse_export_leads' ) ); ?>" class="button button-primary" style="margin-bottom: 5px;"><?php esc_html_e( 'Export CSV', 'anmolcheema-solar-estimator' ); ?></a><br>
            <a href="<?php echo esc_url( admin_url( 'admin.php?page=acse-settings' ) ); ?>" class="button"><?php esc_html_e( 'Settings', 'anmolcheema-solar-estimator' ); ?></a>
        </div>
    </div>

    <h2><?php esc_html_e( 'Recent Enquiries', 'anmolcheema-solar-estimator' ); ?></h2>
    <table class="wp-list-table widefat fixed striped">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Name', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Email', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'System Size', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Date', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Action', 'anmolcheema-solar-estimator' ); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if ( $acse_recent_leads ) : foreach ( $acse_recent_leads as $acse_lead ) : ?>
            <tr>
                <td><?php echo esc_html( $acse_lead->customer_name ); ?></td>
                <td><a href="mailto:<?php echo esc_attr( $acse_lead->customer_email ); ?>"><?php echo esc_html( $acse_lead->customer_email ); ?></a></td>
                <td><?php echo esc_html( $acse_lead->system_capacity ); ?> kW</td>
                <td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $acse_lead->created_at ) ) ); ?></td>
                <td><a href="<?php echo esc_url( admin_url( 'admin.php?page=acse-leads&action=view&id=' . absint( $acse_lead->id ) ) ); ?>" class="button button-small"><?php esc_html_e( 'View', 'anmolcheema-solar-estimator' ); ?></a></td>
            </tr>
            <?php endforeach; else : ?>
            <tr><td colspan="5"><?php esc_html_e( 'No leads found yet.', 'anmolcheema-solar-estimator' ); ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>