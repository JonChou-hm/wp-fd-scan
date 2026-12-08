<?php
/**
 * Scheduled cleanup page template.
 *
 * @package Elevoire_Database_Optimizer
 * @var EDBO_Cleanup_Module[] $modules
 * @var bool  $enabled
 * @var string $frequency
 * @var array $active
 * @var array|null $last_run
 * @var array $frequencies
 */

defined( 'ABSPATH' ) || exit;

settings_errors( 'edbo_scheduler' );
?>
<div class="wrap edbo-wrap">
	<header class="edbo-header">
		<div class="edbo-title-group">
			<h1>
				<span class="dashicons dashicons-calendar-alt"></span>
				<?php esc_html_e( 'Automated Maintenance Scheduler', 'elevoire-database-optimizer' ); ?>
			</h1>
			<p class="edbo-subtitle"><?php esc_html_e( 'Optionally run background maintenance on a schedule via WP-Cron, using safe, bounded batch iterations.', 'elevoire-database-optimizer' ); ?></p>
		</div>
	</header>

	<?php require EDBO_PLUGIN_DIR . 'admin/views/partials/nav-tabs.php'; ?>

	<div style="display:grid;grid-template-columns:repeat(auto-fit, minmax(420px, 1fr));gap:24px;">
		<!-- Configuration Card -->
		<div class="edbo-panel">
			<div class="edbo-panel-header">
				<h2 class="edbo-panel-title">
					<span class="dashicons dashicons-admin-settings"></span>
					<?php esc_html_e( 'Schedule Configuration', 'elevoire-database-optimizer' ); ?>
				</h2>
				<?php if ( $enabled ) : ?>
					<span class="edbo-badge edbo-badge-safe">
						<span class="dashicons dashicons-yes" style="font-size:12px;width:12px;height:12px;"></span>
						<?php esc_html_e( 'Active', 'elevoire-database-optimizer' ); ?>
					</span>
				<?php else : ?>
					<span class="edbo-badge edbo-badge-core">
						<?php esc_html_e( 'Disabled', 'elevoire-database-optimizer' ); ?>
					</span>
				<?php endif; ?>
			</div>

			<form method="post" action="">
				<?php wp_nonce_field( 'edbo_save_scheduler', 'edbo_scheduler_nonce' ); ?>

				<div class="edbo-form-row">
					<div class="edbo-form-info">
						<h4><?php esc_html_e( 'Enable Automated Cleanup', 'elevoire-database-optimizer' ); ?></h4>
						<p><?php esc_html_e( 'Turn on recurring WP-Cron maintenance for selected modules.', 'elevoire-database-optimizer' ); ?></p>
					</div>
					<div>
						<label style="font-weight:600;display:inline-flex;align-items:center;gap:6px;">
							<input type="checkbox" name="edbo_schedule_enabled" value="1" <?php checked( $enabled ); ?> />
							<?php esc_html_e( 'Enabled', 'elevoire-database-optimizer' ); ?>
						</label>
					</div>
				</div>

				<div class="edbo-form-row">
					<div class="edbo-form-info">
						<h4><?php esc_html_e( 'Execution Frequency', 'elevoire-database-optimizer' ); ?></h4>
						<p><?php esc_html_e( 'How frequently WP-Cron should trigger maintenance.', 'elevoire-database-optimizer' ); ?></p>
					</div>
					<div>
						<select name="edbo_schedule_frequency" id="edbo-schedule-frequency" class="regular-text" style="max-width:160px;">
							<?php foreach ( $frequencies as $edbo_slug => $edbo_label ) : ?>
								<option value="<?php echo esc_attr( $edbo_slug ); ?>" <?php selected( $frequency, $edbo_slug ); ?>><?php echo esc_html( $edbo_label ); ?></option>
							<?php endforeach; ?>
						</select>
					</div>
				</div>

				<div class="edbo-form-row" style="flex-direction:column;align-items:stretch;">
					<div class="edbo-form-info" style="margin-bottom:12px;">
						<h4><?php esc_html_e( 'Select Modules to Include in Scheduled Runs', 'elevoire-database-optimizer' ); ?></h4>
						<p><?php esc_html_e( 'Only checked modules will execute when the cron schedule fires.', 'elevoire-database-optimizer' ); ?></p>
					</div>
					<fieldset style="display:flex;flex-direction:column;gap:10px;">
						<?php foreach ( $modules as $edbo_slug => $edbo_module ) : ?>
							<label style="display:flex;align-items:center;justify-content:space-between;background:#f8fafc;border:1px solid var(--edbo-border);padding:10px 14px;border-radius:6px;">
								<span style="display:inline-flex;align-items:center;gap:8px;font-weight:500;">
									<input type="checkbox" name="edbo_schedule_modules[]" value="<?php echo esc_attr( $edbo_slug ); ?>" <?php checked( in_array( $edbo_slug, $active, true ) ); ?> />
									<?php echo esc_html( $edbo_module->get_label() ); ?>
								</span>
								<?php if ( $edbo_module->is_destructive() ) : ?>
									<span class="edbo-badge edbo-badge-destructive"><?php esc_html_e( 'Permanent', 'elevoire-database-optimizer' ); ?></span>
								<?php else : ?>
									<span class="edbo-badge edbo-badge-safe"><?php esc_html_e( 'Low risk', 'elevoire-database-optimizer' ); ?></span>
								<?php endif; ?>
							</label>
						<?php endforeach; ?>
					</fieldset>
				</div>

				<div style="margin-top:20px;">
					<button type="submit" class="button button-primary button-large">
						<?php esc_html_e( 'Save Scheduler Settings', 'elevoire-database-optimizer' ); ?>
					</button>
				</div>
			</form>
		</div>

		<!-- Last Run Status Card -->
		<div class="edbo-panel">
			<div class="edbo-panel-header">
				<h2 class="edbo-panel-title">
					<span class="dashicons dashicons-backup"></span>
					<?php esc_html_e( 'Last Scheduled Run Report', 'elevoire-database-optimizer' ); ?>
				</h2>
			</div>

			<?php if ( ! $last_run ) : ?>
				<div style="text-align:center;padding:40px 20px;color:var(--edbo-text-muted);">
					<span class="dashicons dashicons-clock" style="font-size:40px;width:40px;height:40px;margin-bottom:12px;opacity:0.4;"></span>
					<p style="font-size:14px;margin:0;"><?php esc_html_e( 'No scheduled maintenance run has occurred yet.', 'elevoire-database-optimizer' ); ?></p>
					<p style="font-size:12px;margin-top:4px;"><?php esc_html_e( 'Once enabled, your site WP-Cron will trigger tasks and logs will appear here.', 'elevoire-database-optimizer' ); ?></p>
				</div>
			<?php else : ?>
				<table class="edbo-table" style="margin-bottom:16px;">
					<tbody>
						<tr>
							<th style="width:140px;text-align:left;"><?php esc_html_e( 'Executed', 'elevoire-database-optimizer' ); ?></th>
							<td>
								<strong><?php echo esc_html( human_time_diff( (int) $last_run['time'] ) . ' ' . __( 'ago', 'elevoire-database-optimizer' ) ); ?></strong>
								<span style="color:var(--edbo-text-muted);font-size:12px;margin-left:8px;">(<?php echo esc_html( wp_date( 'Y-m-d H:i:s', (int) $last_run['time'] ) ); ?>)</span>
							</td>
						</tr>
						<tr>
							<th style="text-align:left;"><?php esc_html_e( 'Run Outcome', 'elevoire-database-optimizer' ); ?></th>
							<td>
								<?php if ( ! empty( $last_run['success'] ) ) : ?>
									<span class="edbo-badge edbo-badge-safe">
										<span class="dashicons dashicons-yes" style="font-size:12px;width:12px;height:12px;"></span>
										<?php esc_html_e( 'Completed Successfully', 'elevoire-database-optimizer' ); ?>
									</span>
								<?php else : ?>
									<span class="edbo-badge edbo-badge-destructive">
										<span class="dashicons dashicons-no" style="font-size:12px;width:12px;height:12px;"></span>
										<?php esc_html_e( 'Run Failed', 'elevoire-database-optimizer' ); ?>
									</span>
									<?php if ( ! empty( $last_run['error'] ) ) : ?>
										<p style="color:#991b1b;margin:6px 0 0 0;font-size:12px;"><?php echo esc_html( $last_run['error'] ); ?></p>
									<?php endif; ?>
								<?php endif; ?>
							</td>
						</tr>
					</tbody>
				</table>

				<?php if ( ! empty( $last_run['results'] ) ) : ?>
					<h3 style="font-size:14px;font-weight:600;margin:0 0 10px 0;"><?php esc_html_e( 'Processed Records Summary', 'elevoire-database-optimizer' ); ?></h3>
					<div style="display:flex;flex-direction:column;gap:8px;">
						<?php foreach ( $last_run['results'] as $edbo_slug => $edbo_count ) : ?>
							<?php $edbo_module = EDBO_Cleanup_Registry::get( $edbo_slug ); ?>
							<div style="display:flex;justify-content:space-between;align-items:center;background:#f8fafc;border:1px solid var(--edbo-border);padding:10px 14px;border-radius:6px;font-size:13px;">
								<span><?php echo esc_html( $edbo_module ? $edbo_module->get_label() : $edbo_slug ); ?></span>
								<strong style="color:var(--edbo-primary);"><?php echo esc_html( number_format_i18n( $edbo_count ) ); ?> <?php esc_html_e( 'pruned', 'elevoire-database-optimizer' ); ?></strong>
							</div>
						<?php endforeach; ?>
					</div>
				<?php endif; ?>
			<?php endif; ?>
		</div>
	</div>
</div>
