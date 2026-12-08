<?php
/**
 * Generate report template.
 *
 * @package Agency_Maintenance_Activity_Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap amar-wrap">
	<h1><?php esc_html_e( 'Generate Client Report', 'agency-maintenance-activity-reports' ); ?></h1>

	<?php AMAR_Admin::render_notice(); ?>

	<p><?php esc_html_e( 'Choose a reporting period, preview the branded report, then email it to your client.', 'agency-maintenance-activity-reports' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="amar-form" target="_blank" id="amar-preview-form">
		<input type="hidden" name="action" value="amar_preview_report">
		<?php wp_nonce_field( 'amar_preview_report', 'amar_preview_nonce' ); ?>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="amar-date-preset"><?php esc_html_e( 'Report period', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<select name="date_preset" id="amar-date-preset">
						<option value="last_7_days"><?php esc_html_e( 'Last 7 days', 'agency-maintenance-activity-reports' ); ?></option>
						<option value="last_30_days" selected><?php esc_html_e( 'Last 30 days', 'agency-maintenance-activity-reports' ); ?></option>
						<option value="last_month"><?php esc_html_e( 'Last calendar month', 'agency-maintenance-activity-reports' ); ?></option>
						<option value="custom"><?php esc_html_e( 'Custom range', 'agency-maintenance-activity-reports' ); ?></option>
					</select>
				</td>
			</tr>
			<tr class="amar-custom-range" hidden>
				<th scope="row"><?php esc_html_e( 'Custom dates', 'agency-maintenance-activity-reports' ); ?></th>
				<td>
					<input type="date" name="start_date" id="amar-start-date">
					<span><?php esc_html_e( 'to', 'agency-maintenance-activity-reports' ); ?></span>
					<input type="date" name="end_date" id="amar-end-date">
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Recipient', 'agency-maintenance-activity-reports' ); ?></th>
				<td>
					<code><?php echo esc_html( $settings['client_email'] ); ?></code>
					<p class="description">
						<?php
						printf(
							wp_kses_post(
								/* translators: %s: settings page link */
								__( 'Change the default client email in <a href="%s">Settings</a>.', 'agency-maintenance-activity-reports' )
							),
							esc_url( admin_url( 'admin.php?page=' . AMAR_PLUGIN_SLUG . '-settings' ) )
						);
						?>
					</p>
				</td>
			</tr>
		</table>

		<p class="submit">
			<button type="submit" class="button button-secondary"><?php esc_html_e( 'Preview Report', 'agency-maintenance-activity-reports' ); ?></button>
		</p>
	</form>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="amar-form" id="amar-send-form">
		<input type="hidden" name="action" value="amar_send_report">
		<?php wp_nonce_field( 'amar_send_report', 'amar_send_nonce' ); ?>
		<input type="hidden" name="date_preset" id="amar-send-preset" value="last_30_days">
		<input type="hidden" name="start_date" id="amar-send-start" value="">
		<input type="hidden" name="end_date" id="amar-send-end" value="">

		<p class="submit">
			<button type="submit" class="button button-primary"><?php esc_html_e( 'Email Report to Client', 'agency-maintenance-activity-reports' ); ?></button>
		</p>
	</form>
</div>
