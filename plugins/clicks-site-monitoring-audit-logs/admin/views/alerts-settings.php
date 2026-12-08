<?php
/**
 * Alerts and Notifications settings panel.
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
$clsm_rules_data    = CLSM_Alert_Rules::get_all();
?>

<div class="clsm-wrap">
	<div class="clsm-header">
		<div>
			<h1><?php esc_html_e( 'Alerts & Notifications', 'clicks-site-monitoring-audit-logs' ); ?></h1>
			<p><?php esc_html_e( 'Configure your notification channels, digest preferences, and alert trigger rules.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
	</div>

	<?php // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
	<?php if ( isset( $_GET['settings_updated'] ) ) : ?>
		<div class="notice notice-success is-dismissible" style="margin-left: 0; margin-right: 0;">
			<p><?php esc_html_e( 'Alert settings saved successfully.', 'clicks-site-monitoring-audit-logs' ); ?></p>
		</div>
	<?php endif; ?>

	<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>">
		<input type="hidden" name="action" value="clsm_save_alerts" />
		<?php wp_nonce_field( 'clsm_save_alerts_nonce' ); ?>

		<!-- Panel 1: Channels -->
		<div class="clsm-panel">
			<div class="clsm-panel-title"><?php esc_html_e( 'Notification Channels', 'clicks-site-monitoring-audit-logs' ); ?></div>

			<table class="form-table clsm-form-table">
				<!-- Email Channel -->
				<tr>
					<th scope="row"><label for="email_addresses"><?php esc_html_e( 'Email Addresses', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="text" name="clsm_settings[email_addresses]" id="email_addresses" value="<?php echo esc_attr( $clsm_settings_data['email_addresses'] ); ?>" placeholder="e.g. admin@example.com, tech@example.com" />
						<button type="button" class="button clsm-btn-test" data-channel="email"><?php esc_html_e( 'Test Email', 'clicks-site-monitoring-audit-logs' ); ?></button>
						<p class="description"><?php esc_html_e( 'Comma-separated list of emails to receive notifications.', 'clicks-site-monitoring-audit-logs' ); ?></p>

						<div class="clsm-digest-settings">
							<label>
								<input type="checkbox" name="clsm_settings[digest_enabled_email]" class="clsm-digest-checkbox" data-channel="email" value="1" <?php checked( $clsm_settings_data['digest_enabled_email'], 1 ); ?> />
								<strong><?php esc_html_e( 'Send as Digest Summary', 'clicks-site-monitoring-audit-logs' ); ?></strong>
							</label>
							<div id="clsm-digest-settings-email" style="margin-top: 5px; <?php echo ( $clsm_settings_data['digest_enabled_email'] ) ? '' : 'display:none;'; ?>">
								<label for="digest_interval_email"><?php esc_html_e( 'Interval:', 'clicks-site-monitoring-audit-logs' ); ?></label>
								<select name="clsm_settings[digest_interval_email]" id="digest_interval_email">
									<option value="hourly" <?php selected( $clsm_settings_data['digest_interval_email'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'clicks-site-monitoring-audit-logs' ); ?></option>
									<option value="daily" <?php selected( $clsm_settings_data['digest_interval_email'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'clicks-site-monitoring-audit-logs' ); ?></option>
								</select>
							</div>
						</div>
					</td>
				</tr>

				<!-- Slack Webhook -->
				<tr>
					<th scope="row"><label for="slack_webhook"><?php esc_html_e( 'Slack Webhook URL', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="url" name="clsm_settings[slack_webhook]" id="slack_webhook" value="<?php echo esc_url( $clsm_settings_data['slack_webhook'] ); ?>" placeholder="https://hooks.slack.com/services/..." />
						<button type="button" class="button clsm-btn-test" data-channel="slack"><?php esc_html_e( 'Test Slack', 'clicks-site-monitoring-audit-logs' ); ?></button>
						<p class="description"><?php esc_html_e( 'Slack Incoming Webhook URL to post event cards.', 'clicks-site-monitoring-audit-logs' ); ?></p>

						<div class="clsm-digest-settings">
							<label>
								<input type="checkbox" name="clsm_settings[digest_enabled_slack]" class="clsm-digest-checkbox" data-channel="slack" value="1" <?php checked( $clsm_settings_data['digest_enabled_slack'], 1 ); ?> />
								<strong><?php esc_html_e( 'Send as Digest Summary', 'clicks-site-monitoring-audit-logs' ); ?></strong>
							</label>
							<div id="clsm-digest-settings-slack" style="margin-top: 5px; <?php echo ( $clsm_settings_data['digest_enabled_slack'] ) ? '' : 'display:none;'; ?>">
								<label for="digest_interval_slack"><?php esc_html_e( 'Interval:', 'clicks-site-monitoring-audit-logs' ); ?></label>
								<select name="clsm_settings[digest_interval_slack]" id="digest_interval_slack">
									<option value="hourly" <?php selected( $clsm_settings_data['digest_interval_slack'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'clicks-site-monitoring-audit-logs' ); ?></option>
									<option value="daily" <?php selected( $clsm_settings_data['digest_interval_slack'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'clicks-site-monitoring-audit-logs' ); ?></option>
								</select>
							</div>
						</div>
					</td>
				</tr>

				<!-- Discord Webhook -->
				<tr>
					<th scope="row"><label for="discord_webhook"><?php esc_html_e( 'Discord Webhook URL', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="url" name="clsm_settings[discord_webhook]" id="discord_webhook" value="<?php echo esc_url( $clsm_settings_data['discord_webhook'] ); ?>" placeholder="https://discord.com/api/webhooks/..." />
						<button type="button" class="button clsm-btn-test" data-channel="discord"><?php esc_html_e( 'Test Discord', 'clicks-site-monitoring-audit-logs' ); ?></button>
						<p class="description"><?php esc_html_e( 'Discord channel Webhook URL for rich embedded alerts.', 'clicks-site-monitoring-audit-logs' ); ?></p>

						<div class="clsm-digest-settings">
							<label>
								<input type="checkbox" name="clsm_settings[digest_enabled_discord]" class="clsm-digest-checkbox" data-channel="discord" value="1" <?php checked( $clsm_settings_data['digest_enabled_discord'], 1 ); ?> />
								<strong><?php esc_html_e( 'Send as Digest Summary', 'clicks-site-monitoring-audit-logs' ); ?></strong>
							</label>
							<div id="clsm-digest-settings-discord" style="margin-top: 5px; <?php echo ( $clsm_settings_data['digest_enabled_discord'] ) ? '' : 'display:none;'; ?>">
								<label for="digest_interval_discord"><?php esc_html_e( 'Interval:', 'clicks-site-monitoring-audit-logs' ); ?></label>
								<select name="clsm_settings[digest_interval_discord]" id="digest_interval_discord">
									<option value="hourly" <?php selected( $clsm_settings_data['digest_interval_discord'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'clicks-site-monitoring-audit-logs' ); ?></option>
									<option value="daily" <?php selected( $clsm_settings_data['digest_interval_discord'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'clicks-site-monitoring-audit-logs' ); ?></option>
								</select>
							</div>
						</div>
					</td>
				</tr>

				<!-- Generic Webhook -->
				<tr>
					<th scope="row"><label for="webhook_url"><?php esc_html_e( 'Generic JSON POST Webhook', 'clicks-site-monitoring-audit-logs' ); ?></label></th>
					<td>
						<input type="url" name="clsm_settings[webhook_url]" id="webhook_url" value="<?php echo esc_url( $clsm_settings_data['webhook_url'] ); ?>" placeholder="https://example.com/api/endpoint" />
						<button type="button" class="button clsm-btn-test" data-channel="webhook"><?php esc_html_e( 'Test Webhook', 'clicks-site-monitoring-audit-logs' ); ?></button>
						<p class="description"><?php esc_html_e( 'Generic HTTP POST URL which will receive standard JSON structures of the alerts.', 'clicks-site-monitoring-audit-logs' ); ?></p>

						<div class="clsm-digest-settings">
							<label>
								<input type="checkbox" name="clsm_settings[digest_enabled_webhook]" class="clsm-digest-checkbox" data-channel="webhook" value="1" <?php checked( $clsm_settings_data['digest_enabled_webhook'], 1 ); ?> />
								<strong><?php esc_html_e( 'Send as Digest Summary', 'clicks-site-monitoring-audit-logs' ); ?></strong>
							</label>
							<div id="clsm-digest-settings-webhook" style="margin-top: 5px; <?php echo ( $clsm_settings_data['digest_enabled_webhook'] ) ? '' : 'display:none;'; ?>">
								<label for="digest_interval_webhook"><?php esc_html_e( 'Interval:', 'clicks-site-monitoring-audit-logs' ); ?></label>
								<select name="clsm_settings[digest_interval_webhook]" id="digest_interval_webhook">
									<option value="hourly" <?php selected( $clsm_settings_data['digest_interval_webhook'], 'hourly' ); ?>><?php esc_html_e( 'Hourly', 'clicks-site-monitoring-audit-logs' ); ?></option>
									<option value="daily" <?php selected( $clsm_settings_data['digest_interval_webhook'], 'daily' ); ?>><?php esc_html_e( 'Daily', 'clicks-site-monitoring-audit-logs' ); ?></option>
								</select>
							</div>
						</div>
					</td>
				</tr>
			</table>
		</div>

		<!-- Panel 2: Rules -->
		<div class="clsm-panel">
			<div class="clsm-panel-title"><?php esc_html_e( 'Alert Trigger Rules', 'clicks-site-monitoring-audit-logs' ); ?></div>
			<p class="description" style="margin-bottom: 20px;"><?php esc_html_e( 'Choose which event categories should dispatch alert notifications to active channels above.', 'clicks-site-monitoring-audit-logs' ); ?></p>

			<div class="clsm-rules-grid">
				<div class="clsm-rule-checkbox">
					<input type="checkbox" name="clsm_rules[cron_failed]" id="rule_cron_failed" value="1" <?php checked( $clsm_rules_data['cron_failed'], 1 ); ?> />
					<label for="rule_cron_failed"><?php esc_html_e( 'Cron Job Execution Failure', 'clicks-site-monitoring-audit-logs' ); ?></label>
				</div>
				<div class="clsm-rule-checkbox">
					<input type="checkbox" name="clsm_rules[cron_missed]" id="rule_cron_missed" value="1" <?php checked( $clsm_rules_data['cron_missed'], 1 ); ?> />
					<label for="rule_cron_missed"><?php esc_html_e( 'Missed Cron Schedule', 'clicks-site-monitoring-audit-logs' ); ?></label>
				</div>
				<div class="clsm-rule-checkbox">
					<input type="checkbox" name="clsm_rules[php_fatal]" id="rule_php_fatal" value="1" <?php checked( $clsm_rules_data['php_fatal'], 1 ); ?> />
					<label for="rule_php_fatal"><?php esc_html_e( 'PHP Fatal Error / Exception', 'clicks-site-monitoring-audit-logs' ); ?></label>
				</div>
				<div class="clsm-rule-checkbox">
					<input type="checkbox" name="clsm_rules[suspicious_login]" id="rule_suspicious_login" value="1" <?php checked( $clsm_rules_data['suspicious_login'], 1 ); ?> />
					<label for="rule_suspicious_login"><?php esc_html_e( 'Suspicious Login Attempts', 'clicks-site-monitoring-audit-logs' ); ?></label>
				</div>
				<div class="clsm-rule-checkbox">
					<input type="checkbox" name="clsm_rules[admin_created]" id="rule_admin_created" value="1" <?php checked( $clsm_rules_data['admin_created'], 1 ); ?> />
					<label for="rule_admin_created"><?php esc_html_e( 'New Administrator Promoted/Created', 'clicks-site-monitoring-audit-logs' ); ?></label>
				</div>
				<div class="clsm-rule-checkbox">
					<input type="checkbox" name="clsm_rules[plugin_theme]" id="rule_plugin_theme" value="1" <?php checked( $clsm_rules_data['plugin_theme'], 1 ); ?> />
					<label for="rule_plugin_theme"><?php esc_html_e( 'Plugin / Theme Lifecycles', 'clicks-site-monitoring-audit-logs' ); ?></label>
				</div>
				<div class="clsm-rule-checkbox">
					<input type="checkbox" name="clsm_rules[user_switching]" id="rule_user_switching" value="1" <?php checked( $clsm_rules_data['user_switching'], 1 ); ?> />
					<label for="rule_user_switching"><?php esc_html_e( 'User Impersonation Switching', 'clicks-site-monitoring-audit-logs' ); ?></label>
				</div>
			</div>
		</div>

		<?php submit_button( esc_html__( 'Save Alert Settings', 'clicks-site-monitoring-audit-logs' ), 'primary' ); ?>
	</form>
</div>




