<?php
/**
 * Error Log UI view.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Admin\Views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

require_once CLSM_PLUGIN_DIR . 'includes/modules/error-logger/class-clsm-error-list-table.php';
$clsm_error_table = new CLSM_Error_List_Table();
$clsm_error_table->prepare_items();
?>

<div class="clsm-wrap">
	<div class="clsm-header">
		<div>
			<h1><?php esc_html_e( 'PHP Error Logger', 'clicks-site-monitoring-audit-logs' ); ?></h1>
			<p><?php esc_html_e( 'Inspect warnings, deprecated features, exceptions, and fatal errors.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
		<div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=clsm_export_csv&type=error' ) ); ?>">
				<?php wp_nonce_field( 'clsm_export_csv_nonce' ); ?>
				<?php submit_button( esc_html__( 'Export Logs (CSV)', 'clicks-site-monitoring-audit-logs' ), 'primary', 'export_error_csv', false ); ?>
			</form>
		</div>
	</div>

	<div class="clsm-panel">
		<form id="clsm-errors-filter-form" method="get">
			<input type="hidden" name="page" value="clsm-error-log" />
			<?php $clsm_error_table->search_box( esc_html__( 'Search Errors', 'clicks-site-monitoring-audit-logs' ), 'error_search' ); ?>
			<?php $clsm_error_table->display(); ?>
		</form>
	</div>
</div>




