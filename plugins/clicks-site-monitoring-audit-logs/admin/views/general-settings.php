<?php
/**
 * General Settings panel.
 *
 * @link       https://clicks.com.pk/clicks-site-monitoring-audit-logs
 * @since      1.0.0
 * @package    Clicks_Site_Monitoring_And_Audit_Logs\Admin\Views
 */

// If this file is called directly, abort.
if ( ! defined( 'WPINC' ) ) {
	die;
}

$clsm_settings_data = CLSM_Settings::get_all();
?>

<div class="clsm-wrap">
	<div class="clsm-header">
		<div>
			<h1><?php esc_html_e( 'General Settings', 'clicks-site-monitoring-audit-logs' ); ?></h1>
			<p><?php esc_html_e( 'Manage logs retention duration limits, admin UI role access, and uninstall settings.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
	</div>

	<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<?php if ( isset( $_GET['settings_updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible" style="margin-left: 0; margin-right: 0;">
			<p><?php esc_html_e( 'General settings saved successfully.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="clsm_save_settings" />
		<?php wp_nonce_field( 'clsm_save_settings_nonce' ); ?>

		<!-- Retention Settings -->
		<div class="clsm-panel">
			<div class="clsm-panel-title"><?php esc_html_e( 'Log Retention Durations', 'clicks-site-monitoring-audit-logs' ); ?></div>
			<p class="description" style="margin-bottom: 20px;"><?php esc_html_e( 'Decide how many days of logs to preserve in the local database. Data older than these values is cleaned daily.', 'clicks-site-monitoring-audit-logs' ); ?></p>

			<table class="form-table clsm-form-table">
				<tr>
					<th scope="row"><label for="retention_cron"><?php esc_html_e( 'Cron Logs (Days)', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="number" name="clsm_settings[retention_cron]" id="retention_cron" min="1" max="365" value="<?php echo absint( $clsm_settings_data['retention_cron'] ); ?>" style="width: 80px;" />
						<p class="description"><?php esc_html_e( 'Number of days to store cron event runs history.', 'clicks-site-monitoring-audit-logs' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="retention_error"><?php esc_html_e( 'PHP Error Logs (Days)', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="number" name="clsm_settings[retention_error]" id="retention_error" min="1" max="365" value="<?php echo absint( $clsm_settings_data['retention_error'] ); ?>" style="width: 80px;" />
						<p class="description"><?php esc_html_e( 'Number of days to retain PHP warnings, exceptions, and fatal logs.', 'clicks-site-monitoring-audit-logs' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="retention_activity"><?php esc_html_e( 'Activity Logs (Days)', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="number" name="clsm_settings[retention_activity]" id="retention_activity" min="1" max="365" value="<?php echo absint( $clsm_settings_data['retention_activity'] ); ?>" style="width: 80px;" />
						<p class="description"><?php esc_html_e( 'Number of days to store user security and lifecycle logs.', 'clicks-site-monitoring-audit-logs' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="retention_alert"><?php esc_html_e( 'Alert Delivery Logs (Days)', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="number" name="clsm_settings[retention_alert]" id="retention_alert" min="1" max="365" value="<?php echo absint( $clsm_settings_data['retention_alert'] ); ?>" style="width: 80px;" />
						<p class="description"><?php esc_html_e( 'Number of days to retain alert delivery outcomes log records.', 'clicks-site-monitoring-audit-logs' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<!-- Brute Force Security Settings -->
		<div class="clsm-panel">
			<div class="clsm-panel-title"><?php esc_html_e( 'Failed Logins Velocity Detection', 'clicks-site-monitoring-audit-logs' ); ?></div>
			<p class="description" style="margin-bottom: 20px;"><?php esc_html_e( 'Define the brute-force parameters to flag suspicious IP addresses.', 'clicks-site-monitoring-audit-logs' ); ?></p>

			<table class="form-table clsm-form-table">
				<tr>
					<th scope="row"><label for="velocity_limit"><?php esc_html_e( 'Max Failed Attempts', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="number" name="clsm_settings[velocity_limit]" id="velocity_limit" min="1" max="100" value="<?php echo absint( $clsm_settings_data['velocity_limit'] ); ?>" style="width: 80px;" />
						<p class="description"><?php esc_html_e( 'Number of failed authentication attempts that trigger a warning flag.', 'clicks-site-monitoring-audit-logs' ); ?></p>
					</td>
				</tr>
				<tr>
					<th scope="row"><label for="velocity_window"><?php esc_html_e( 'Timeframe (Minutes)', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="number" name="clsm_settings[velocity_window]" id="velocity_window" min="1" max="1440" value="<?php echo absint( $clsm_settings_data['velocity_window'] ); ?>" style="width: 80px;" />
						<p class="description"><?php esc_html_e( 'Time window (in minutes) to measure failed attempt velocity.', 'clicks-site-monitoring-audit-logs' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<!-- Security & Capabilities -->
		<div class="clsm-panel">
			<div class="clsm-panel-title"><?php esc_html_e( 'Security & Capabilities', 'clicks-site-monitoring-audit-logs' ); ?></div>

			<table class="form-table clsm-form-table">
				<tr>
					<th scope="row"><label for="min_role"><?php esc_html_e( 'Required View Capability', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<select name="clsm_settings[min_role]" id="min_role">
							<option value="manage_options" <?php selected( $clsm_settings_data['min_role'], 'manage_options' ); ?>><?php esc_html_e( 'manage_options (Administrators only)', 'clicks-site-monitoring-audit-logs' ); ?></option>
							<option value="edit_others_posts" <?php selected( $clsm_settings_data['min_role'], 'edit_others_posts' ); ?>><?php esc_html_e( 'edit_others_posts (Editors & up)', 'clicks-site-monitoring-audit-logs' ); ?></option>
							<option value="edit_posts" <?php selected( $clsm_settings_data['min_role'], 'edit_posts' ); ?>><?php esc_html_e( 'edit_posts (Authors & up)', 'clicks-site-monitoring-audit-logs' ); ?></option>
						</select>
						<p class="description"><?php esc_html_e( 'Minimum WordPress user capability level required to view and modify Clicks Site Monitoring and Audit Logs.', 'clicks-site-monitoring-audit-logs' ); ?></p>
					</td>
				</tr>
			</table>
		</div>

		<!-- Data Handling on Uninstall -->
		<div class="clsm-panel">
			<div class="clsm-panel-title"><?php esc_html_e( 'Data Purging on Uninstall', 'clicks-site-monitoring-audit-logs' ); ?></div>

			<table class="form-table clsm-form-table">
				<tr>
					<th scope="row"><label for="delete_data_on_uninstall"><?php esc_html_e( 'Purge Data on Uninstall', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<label>
							<input type="checkbox" name="clsm_settings[delete_data_on_uninstall]" id="delete_data_on_uninstall" value="1" <?php checked( $clsm_settings_data['delete_data_on_uninstall'], 1 ); ?> />
							<strong><?php esc_html_e( 'Delete all Clicks Site Monitoring and Audit Logs tables and settings when uninstalling.', 'clicks-site-monitoring-audit-logs' ); ?></strong>
						</label>
						<p class="description" style="color: var(--clsm-color-failed-text); font-weight: 500;">
							<?php esc_html_e( 'Warning: Enabling this will permanently delete all logs history when the plugin is deleted from the plugins screen.', 'clicks-site-monitoring-audit-logs' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</div>

		<?php submit_button( esc_html__( 'Save General Settings', 'clicks-site-monitoring-audit-logs' ), 'primary' ); ?>
	</form>
</div>




