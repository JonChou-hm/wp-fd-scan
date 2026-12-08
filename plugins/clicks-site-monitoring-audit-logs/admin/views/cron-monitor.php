<?php
/**
 * Cron monitor UI view.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Admin\Views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

// Instantiate the log table
require_once CLSM_PLUGIN_DIR . 'includes/modules/cron-monitor/class-clsm-cron-list-table.php';
$clsm_cron_table = new CLSM_Cron_List_Table();
$clsm_cron_table->prepare_items();

// Retrieve current cron schedule list
$clsm_cron_array = _get_cron_array();
$clsm_registered_crons = array();
$clsm_now = time();

if ( is_array( $clsm_cron_array ) ) {
	foreach ( $clsm_cron_array as $clsm_timestamp => $clsm_hooks ) {
		foreach ( $clsm_hooks as $clsm_hook => $clsm_data ) {
			foreach ( $clsm_data as $clsm_key => $clsm_details ) {
				$clsm_registered_crons[] = array(
					'hook'      => $clsm_hook,
					'timestamp' => $clsm_timestamp,
					'schedule'  => isset( $clsm_details['schedule'] ) ? $clsm_details['schedule'] : 'non-repeating',
					'args'      => isset( $clsm_details['args'] ) ? $clsm_details['args'] : array(),
				);
			}
		}
	}
}

// Sort crons by schedule time
usort( $clsm_registered_crons, function( $a, $b ) {
	return $a['timestamp'] - $b['timestamp'];
} );
?>

<div class="clsm-wrap">
	<div class="clsm-header">
		<div>
			<h1><?php esc_html_e( 'Cron Monitor', 'clicks-site-monitoring-audit-logs' ); ?></h1>
			<p><?php esc_html_e( 'Inspect scheduled events, trigger them manually, and view historical durations.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
		<div>
			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php?action=clsm_export_csv&type=cron' ) ); ?>">
				<?php wp_nonce_field( 'clsm_export_csv_nonce' ); ?>
				<?php submit_button( esc_html__( 'Export Logs (CSV)', 'clicks-site-monitoring-audit-logs' ), 'primary', 'export_cron_csv', false ); ?>
			</form>
		</div>
	</div>

	<!-- Cron settings status warnings -->
	<?php if ( defined( 'DISABLE_WP_CRON' ) && DISABLE_WP_CRON ) : ?>
		<div class="notice notice-warning is-dismissible" style="margin-left: 0; margin-right: 0;">
			<p>
				<strong><?php esc_html_e( 'Notice:', 'clicks-site-monitoring-audit-logs' ); ?></strong>
				<?php esc_html_e( 'DISABLE_WP_CRON is set to true in wp-config.php. WordPress will not spawn crons on page requests. Ensure a server-side cron runner (e.g. systemd timer or crontab) is calling wp-cron.php.', 'clicks-site-monitoring-audit-logs' ); ?>
			</p>
		</div>
	<?php endif; ?>

	<!-- Tabs Navigation -->
	<div class="clsm-tabs">
		<a href="#cron-schedules-tab" class="clsm-tab-link active"><?php esc_html_e( 'Active Schedules', 'clicks-site-monitoring-audit-logs' ); ?></a>
		<a href="#cron-logs-tab" class="clsm-tab-link"><?php esc_html_e( 'Execution Logs', 'clicks-site-monitoring-audit-logs' ); ?></a>
	</div>

	<!-- Tab 1: Schedules -->
	<div id="cron-schedules-tab" class="clsm-tab-content active">
		<div class="clsm-panel">
			<div class="clsm-panel-title"><?php esc_html_e( 'Registered Cron Jobs', 'clicks-site-monitoring-audit-logs' ); ?></div>

			<table class="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<th><?php esc_html_e( 'Hook Name', 'clicks-site-monitoring-audit-logs' ); ?></th>
						<th><?php esc_html_e( 'Next Run (UTC)', 'clicks-site-monitoring-audit-logs' ); ?></th>
						<th><?php esc_html_e( 'Schedule', 'clicks-site-monitoring-audit-logs' ); ?></th>
						<th><?php esc_html_e( 'Arguments', 'clicks-site-monitoring-audit-logs' ); ?></th>
						<th style="width: 140px;"><?php esc_html_e( 'Actions', 'clicks-site-monitoring-audit-logs' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php if ( empty( $clsm_registered_crons ) ) : ?>
						<tr>
							<td colspan="5" style="text-align: center; color: var(--clsm-text-light);"><?php esc_html_e( 'No cron jobs registered.', 'clicks-site-monitoring-audit-logs' ); ?></td>
						</tr>
					<?php else : ?>
						<?php foreach ( $clsm_registered_crons as $clsm_cron ) : ?>
							<?php
							$clsm_hook_name = $clsm_cron['hook'];
							$clsm_next_run_ts = $clsm_cron['timestamp'];
							$clsm_schedule_lbl = $clsm_cron['schedule'];
							$clsm_args = $clsm_cron['args'];

							// Flag if late
							$clsm_is_late = ( $clsm_now - $clsm_next_run_ts ) > ( 15 * MINUTE_IN_SECONDS );
							$clsm_status_class = $clsm_is_late ? 'clsm-status-late' : 'clsm-status-pending';
							$clsm_status_label = $clsm_is_late ? __( 'Late', 'clicks-site-monitoring-audit-logs' ) : __( 'Scheduled', 'clicks-site-monitoring-audit-logs' );
							?>
							<tr>
								<td>
									<code><?php echo esc_html( $clsm_hook_name ); ?></code>
									<?php if ( strpos( $clsm_hook_name, 'clsm_' ) === 0 ) : ?>
										<span style="font-size: 10px; color: #94a3b8; font-weight: bold; margin-left: 5px;">(Internal)</span>
									<?php endif; ?>
								</td>
								<td>
									<?php echo esc_html( gmdate( 'Y-m-d H:i:s', $clsm_next_run_ts ) ); ?><br/>
									<span class="clsm-status-pill <?php echo esc_attr( $clsm_status_class ); ?>" style="font-size: 9px; padding: 2px 6px;">
										<?php echo esc_html( $clsm_status_label ); ?>
									</span>
								</td>
								<td>
									<span class="clsm-sub-meta"><?php echo esc_html( ucfirst( str_replace( '_', ' ', $clsm_schedule_lbl ) ) ); ?></span>
								</td>
								<td>
									<span class="clsm-sub-meta">
										<?php echo ! empty( $clsm_args ) ? esc_html( wp_json_encode( $clsm_args ) ) : '—'; ?>
									</span>
								</td>
								<td>
									<?php
									$clsm_allowed_manual_hooks = array( 'clsm_daily_cleanup', 'clsm_cron_watch', 'clsm_digest_dispatch' );
									if ( in_array( $clsm_hook_name, $clsm_allowed_manual_hooks, true ) ) :
										$clsm_trigger_url = wp_nonce_url(
											admin_url( 'admin-post.php?action=clsm_trigger_cron&cron_hook=' . $clsm_hook_name ),
											'clsm_trigger_cron_nonce'
										);
										?>
										<a class="button button-small" href="<?php echo esc_url( $clsm_trigger_url ); ?>" onclick="return confirm('<?php esc_attr_e( 'Are you sure you want to execute this cron event immediately?', 'clicks-site-monitoring-audit-logs' ); ?>');">
											<?php esc_html_e( 'Run Now', 'clicks-site-monitoring-audit-logs' ); ?>
										</a>
									<?php else : ?>
										<span class="clsm-sub-meta">—</span>
									<?php endif; ?>
								</td>
							</tr>
						<?php endforeach; ?>
					<?php endif; ?>
				</tbody>
			</table>
		</div>
	</div>

	<!-- Tab 2: Historical Logs -->
	<div id="cron-logs-tab" class="clsm-tab-content">
		<form id="cron-logs-filter-form" method="get">
			<input type="hidden" name="page" value="clsm-cron-monitor" />
			<!-- Include existing search terms -->
			<?php $clsm_cron_table->search_box( esc_html__( 'Search Hooks', 'clicks-site-monitoring-audit-logs' ), 'cron_search' ); ?>
			<?php $clsm_cron_table->display(); ?>
		</form>
	</div>
</div>




