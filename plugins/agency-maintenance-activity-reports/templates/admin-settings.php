<?php
/**
 * Report settings template.
 *
 * @package Agency_Maintenance_Activity_Reports
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>
<div class="wrap amar-wrap">
	<h1><?php esc_html_e( 'Report Settings', 'agency-maintenance-activity-reports' ); ?></h1>

	<?php AMAR_Admin::render_notice(); ?>

	<p><?php esc_html_e( 'Configure the agency and client details used on maintenance reports.', 'agency-maintenance-activity-reports' ); ?></p>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="amar_save_settings">
		<?php wp_nonce_field( 'amar_save_settings', 'amar_settings_nonce' ); ?>

		<h2><?php esc_html_e( 'Agency and client', 'agency-maintenance-activity-reports' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="amar-agency-name"><?php esc_html_e( 'Agency name', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="amar-agency-name" name="agency_name" value="<?php echo esc_attr( $settings['agency_name'] ); ?>">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="amar-client-name"><?php esc_html_e( 'Client name', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="amar-client-name" name="client_name" value="<?php echo esc_attr( $settings['client_name'] ); ?>">
					<p class="description"><?php esc_html_e( 'Optional greeting name shown on the report cover section.', 'agency-maintenance-activity-reports' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="amar-client-email"><?php esc_html_e( 'Client email', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<input type="email" class="regular-text" id="amar-client-email" name="client_email" value="<?php echo esc_attr( $settings['client_email'] ); ?>">
				</td>
			</tr>
		</table>

		<h2><?php esc_html_e( 'Report branding', 'agency-maintenance-activity-reports' ); ?></h2>

		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="amar-agency-logo"><?php esc_html_e( 'Agency logo URL', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<input type="url" class="regular-text amar-logo-url" id="amar-agency-logo" name="agency_logo_url" value="<?php echo esc_url( $settings['agency_logo_url'] ); ?>">
					<button type="button" class="button amar-upload-logo"><?php esc_html_e( 'Select Logo', 'agency-maintenance-activity-reports' ); ?></button>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="amar-brand-color"><?php esc_html_e( 'Brand color', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<input type="text" class="regular-text" id="amar-brand-color" name="brand_color" value="<?php echo esc_attr( $settings['brand_color'] ); ?>" placeholder="#2271b1">
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="amar-report-subject"><?php esc_html_e( 'Email subject', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<input type="text" class="large-text" id="amar-report-subject" name="report_subject" value="<?php echo esc_attr( $settings['report_subject'] ); ?>">
					<p class="description"><?php esc_html_e( 'Available tokens: {site_name}, {site_url}, {agency_name}, {date}', 'agency-maintenance-activity-reports' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="amar-report-intro"><?php esc_html_e( 'Report introduction', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<textarea class="large-text" rows="4" id="amar-report-intro" name="report_intro"><?php echo esc_textarea( $settings['report_intro'] ); ?></textarea>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="amar-report-footer"><?php esc_html_e( 'Report footer message', 'agency-maintenance-activity-reports' ); ?></label></th>
				<td>
					<textarea class="large-text" rows="3" id="amar-report-footer" name="report_footer"><?php echo esc_textarea( $settings['report_footer'] ); ?></textarea>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Hide plugin branding', 'agency-maintenance-activity-reports' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="hide_plugin_branding" value="1" <?php checked( ! empty( $settings['hide_plugin_branding'] ) ); ?>>
						<?php esc_html_e( 'Do not show vendor branding on client reports.', 'agency-maintenance-activity-reports' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save Settings', 'agency-maintenance-activity-reports' ) ); ?>
	</form>
</div>
