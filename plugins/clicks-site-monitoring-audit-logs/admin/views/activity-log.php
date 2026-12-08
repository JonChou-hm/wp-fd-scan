<?php
/**
 * Activity Log UI view.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Admin\Views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

require_once CLSM_PLUGIN_DIR . 'includes/modules/activity-audit/class-clsm-activity-list-table.php';
$clsm_activity_table = new CLSM_Activity_List_Table();
$clsm_activity_table->prepare_items();
?>

<div class="clsm-wrap">
	<div class="clsm-header">
		<div>
			<h1><?php esc_html_e( 'Security & Audit Activity Log', 'clicks-site-monitoring-audit-logs' ); ?></h1>
			<p><?php esc_html_e( 'Audit logins, account creations, privilege increases, and plugin/theme lifecycles.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
		<div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=clsm_export_csv&type=activity' ) ); ?>">
				<?php wp_nonce_field( 'clsm_export_csv_nonce' ); ?>
				<?php submit_button( esc_html__( 'Export Logs (CSV)', 'clicks-site-monitoring-audit-logs' ), 'primary', 'export_activity_csv', false ); ?>
			</form>
		</div>
	</div>

	<div class="clsm-panel">
		<form id="clsm-activity-filter-form" method="get">
			<input type="hidden" name="page" value="clsm-activity-log" />
			<?php $clsm_activity_table->search_box( esc_html__( 'Search Activities', 'clicks-site-monitoring-audit-logs' ), 'activity_search' ); ?>
			<?php $clsm_activity_table->display(); ?>
		</form>
	</div>
</div>




