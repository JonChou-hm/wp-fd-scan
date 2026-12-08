<?php
if ( ! defined( 'ABSPATH' ) ) exit;

// phpcs:ignore WordPress.Security.NonceVerification.Recommended
if ( isset( $_GET['action'] ) && $_GET['action'] === 'view' && isset( $_GET['id'] ) ) {
    include ACSE_PLUGIN_DIR . 'admin/views/lead-details.php';
    return;
}

$acse_leads    = ACSE_Database::get_leads( 100, 0 );
$acse_currency = get_option( 'acse_currency_symbol', '$' );
?>
<div class="wrap">
    <h1>
        <?php esc_html_e( 'Solar Leads', 'anmolcheema-solar-estimator' ); ?>
        <a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin.php?page=acse-leads&acse_export=1' ), 'acse_export_leads' ) ); ?>" class="page-title-action"><?php esc_html_e( 'Export to CSV', 'anmolcheema-solar-estimator' ); ?></a>
    </h1>

    <table class="wp-list-table widefat fixed striped" style="margin-top: 20px;">
        <thead>
            <tr>
                <th><?php esc_html_e( 'Name', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Email', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'System Size', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Estimated Cost', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Status', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Date', 'anmolcheema-solar-estimator' ); ?></th>
                <th><?php esc_html_e( 'Actions', 'anmolcheema-solar-estimator' ); ?></th>
            </tr>
        </thead>
        <tbody>
            <?php if ( $acse_leads ) : foreach ( $acse_leads as $acse_lead ) : ?>
            <tr>
                <td><strong><?php echo esc_html( $acse_lead->customer_name ); ?></strong></td>
                <td><a href="mailto:<?php echo esc_attr( $acse_lead->customer_email ); ?>"><?php echo esc_html( $acse_lead->customer_email ); ?></a></td>
                <td><?php echo esc_html( $acse_lead->system_capacity ); ?> kW</td>
                <td><?php echo esc_html( $acse_currency . number_format( (float) $acse_lead->estimated_cost, 2 ) ); ?></td>
                <td><span style="background:#e5f5fa; padding:3px 6px; border-radius:3px; font-size:11px; font-weight:600; text-transform:uppercase;"><?php echo esc_html( $acse_lead->lead_status ); ?></span></td>
                <td><?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $acse_lead->created_at ) ) ); ?></td>
                <td>
                    <a href="<?php echo esc_url( admin_url( 'admin.php?page=acse-leads&action=view&id=' . absint( $acse_lead->id ) ) ); ?>" class="button button-small"><?php esc_html_e( 'View', 'anmolcheema-solar-estimator' ); ?></a>
                </td>
            </tr>
            <?php endforeach; else : ?>
            <tr><td colspan="7"><?php esc_html_e( 'No leads found.', 'anmolcheema-solar-estimator' ); ?></td></tr>
            <?php endif; ?>
        </tbody>
    </table>
</div>