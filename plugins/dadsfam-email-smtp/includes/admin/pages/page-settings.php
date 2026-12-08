<?php
/**
 * Settings screen.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dfsmtp_s           = get_option( 'dfsmtp_settings', array() );
$dfsmtp_wizard_done = get_option( 'dfsmtp_wizard_done', 0 );
$dfsmtp_needs_setup = empty( $dfsmtp_s['host'] ) && ! $dfsmtp_wizard_done;
$dfsmtp_totals      = DFSMTP_Logger::instance()->get_totals();

DFSMTP_Admin::page_header( __( 'DadsFam SMTP', 'dadsfam-email-smtp' ), __( 'Settings', 'dadsfam-email-smtp' ) );
?>

<?php if ( $dfsmtp_needs_setup ) : ?>
<div id="dfsmtp-wizard-banner" class="dfsmtp-card dfsmtp-welcome">
	<div class="dfsmtp-welcome-inner">
		<div>
			<div class="dfsmtp-welcome-title"><?php esc_html_e( 'Welcome to DadsFam SMTP', 'dadsfam-email-smtp' ); ?></div>
			<p class="dfsmtp-welcome-text"><?php esc_html_e( 'Pick your provider below, enter your credentials, then send a test email. It takes about two minutes.', 'dadsfam-email-smtp' ); ?></p>
		</div>
		<button type="button" class="dfsmtp-btn dfsmtp-btn-secondary dfsmtp-btn-sm" id="dfsmtp-wizard-dismiss"><?php esc_html_e( 'Dismiss', 'dadsfam-email-smtp' ); ?></button>
	</div>
</div>
<?php endif; ?>

<div class="dfsmtp-stats">
	<div class="dfsmtp-stat-card dfsmtp-stat--blue">
		<div class="dfsmtp-stat-icon">&#9993;</div>
		<div class="dfsmtp-stat-value"><?php echo esc_html( (int) $dfsmtp_totals['sent_today'] ); ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'Sent today', 'dadsfam-email-smtp' ); ?></div>
	</div>
	<div class="dfsmtp-stat-card <?php echo $dfsmtp_totals['failed_today'] > 0 ? 'dfsmtp-stat--red' : 'dfsmtp-stat--green'; ?>">
		<div class="dfsmtp-stat-icon"><?php echo $dfsmtp_totals['failed_today'] > 0 ? '&#9888;' : '&#10003;'; ?></div>
		<div class="dfsmtp-stat-value"><?php echo esc_html( (int) $dfsmtp_totals['failed_today'] ); ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'Failed today', 'dadsfam-email-smtp' ); ?></div>
	</div>
	<div class="dfsmtp-stat-card dfsmtp-stat--indigo">
		<div class="dfsmtp-stat-icon">&#128202;</div>
		<div class="dfsmtp-stat-value"><?php echo esc_html( (int) $dfsmtp_totals['sent_7day'] ); ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'Sent (7 days)', 'dadsfam-email-smtp' ); ?></div>
	</div>
	<div class="dfsmtp-stat-card <?php echo empty( $dfsmtp_s['host'] ) ? 'dfsmtp-stat--red' : 'dfsmtp-stat--green'; ?>">
		<div class="dfsmtp-stat-icon">&#9889;</div>
		<div class="dfsmtp-stat-value dfsmtp-stat-value--icon"><?php echo empty( $dfsmtp_s['host'] ) ? '&#10007;' : '&#10003;'; ?></div>
		<div class="dfsmtp-stat-label"><?php esc_html_e( 'SMTP ready', 'dadsfam-email-smtp' ); ?></div>
	</div>
</div>

<!-- Provider -->
<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'SMTP Provider', 'dadsfam-email-smtp' ); ?></div>
	<div class="dfsmtp-field">
		<label for="dfsmtp-provider"><?php esc_html_e( 'Select provider', 'dadsfam-email-smtp' ); ?></label>
		<select id="dfsmtp-provider" name="provider">
			<?php foreach ( DFSMTP_Mailer::$providers as $dfsmtp_k => $dfsmtp_p ) : ?>
				<option value="<?php echo esc_attr( $dfsmtp_k ); ?>" <?php selected( $dfsmtp_s['provider'] ?? 'smtp', $dfsmtp_k ); ?>><?php echo esc_html( $dfsmtp_p['label'] ); ?></option>
			<?php endforeach; ?>
		</select>
		<p class="dfsmtp-field-hint"><?php esc_html_e( 'Selecting a provider auto-fills the host, port and encryption below.', 'dadsfam-email-smtp' ); ?></p>
	</div>
	<div id="dfsmtp-provider-guide" class="dfsmtp-notice dfsmtp-notice-info" style="display:none;"><div id="dfsmtp-provider-guide-text"></div></div>
</div>

<!-- Connection -->
<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Connection', 'dadsfam-email-smtp' ); ?></div>
	<div class="dfsmtp-field-row">
		<div class="dfsmtp-field dfsmtp-flex-2">
			<label for="dfsmtp-host"><?php esc_html_e( 'SMTP host', 'dadsfam-email-smtp' ); ?></label>
			<input type="text" id="dfsmtp-host" name="host" value="<?php echo esc_attr( $dfsmtp_s['host'] ?? '' ); ?>" placeholder="smtp.example.com">
		</div>
		<div class="dfsmtp-field dfsmtp-flex-port">
			<label for="dfsmtp-port"><?php esc_html_e( 'Port', 'dadsfam-email-smtp' ); ?></label>
			<input type="number" id="dfsmtp-port" name="port" value="<?php echo esc_attr( $dfsmtp_s['port'] ?? 587 ); ?>" min="1" max="65535">
		</div>
		<div class="dfsmtp-field dfsmtp-flex-enc">
			<label for="dfsmtp-encryption"><?php esc_html_e( 'Encryption', 'dadsfam-email-smtp' ); ?></label>
			<select id="dfsmtp-encryption" name="encryption">
				<option value="tls" <?php selected( $dfsmtp_s['encryption'] ?? 'tls', 'tls' ); ?>><?php esc_html_e( 'TLS (recommended)', 'dadsfam-email-smtp' ); ?></option>
				<option value="ssl" <?php selected( $dfsmtp_s['encryption'] ?? 'tls', 'ssl' ); ?>><?php esc_html_e( 'SSL', 'dadsfam-email-smtp' ); ?></option>
				<option value="none" <?php selected( $dfsmtp_s['encryption'] ?? 'tls', 'none' ); ?>><?php esc_html_e( 'None', 'dadsfam-email-smtp' ); ?></option>
			</select>
		</div>
	</div>

	<div class="dfsmtp-toggle-row">
		<input type="checkbox" id="dfsmtp-auth" name="auth" value="1" <?php checked( ! empty( $dfsmtp_s['auth'] ) ); ?>>
		<label for="dfsmtp-auth"><?php esc_html_e( 'Enable SMTP authentication', 'dadsfam-email-smtp' ); ?></label>
	</div>

	<div id="dfsmtp-auth-fields" <?php echo empty( $dfsmtp_s['auth'] ) ? 'style="display:none;"' : ''; ?>>
		<div class="dfsmtp-field-row dfsmtp-mt-12">
			<div class="dfsmtp-field">
				<label for="dfsmtp-username"><?php esc_html_e( 'Username / email', 'dadsfam-email-smtp' ); ?></label>
				<input type="text" id="dfsmtp-username" name="username" value="<?php echo esc_attr( $dfsmtp_s['username'] ?? '' ); ?>" autocomplete="off">
			</div>
			<div class="dfsmtp-field">
				<label for="dfsmtp-password">
					<?php esc_html_e( 'Password / API key', 'dadsfam-email-smtp' ); ?>
					<?php if ( ! empty( $dfsmtp_s['password'] ) ) : ?>
						<span class="dfsmtp-saved-flag"><?php esc_html_e( 'Saved', 'dadsfam-email-smtp' ); ?></span>
					<?php endif; ?>
				</label>
				<div class="dfsmtp-password-wrap">
					<input type="password" id="dfsmtp-password" name="password" value=""
						placeholder="<?php echo esc_attr( ! empty( $dfsmtp_s['password'] ) ? __( 'Saved — leave blank to keep, or type a new one', 'dadsfam-email-smtp' ) : __( 'Enter your SMTP password or API key', 'dadsfam-email-smtp' ) ); ?>"
						autocomplete="new-password">
					<button type="button" class="dfsmtp-password-toggle" data-target="dfsmtp-password" aria-label="<?php esc_attr_e( 'Show or hide password', 'dadsfam-email-smtp' ); ?>">&#128065;</button>
				</div>
				<p class="dfsmtp-field-hint"><?php esc_html_e( 'Stored with AES-256-GCM encryption. Leave blank to keep the existing value.', 'dadsfam-email-smtp' ); ?></p>
			</div>
		</div>
	</div>

	<hr class="dfsmtp-sep">
	<div class="dfsmtp-btn-group">
		<button type="button" class="dfsmtp-btn dfsmtp-btn-secondary dfsmtp-btn-sm" id="dfsmtp-btn-test-connect"><?php esc_html_e( 'Test connection', 'dadsfam-email-smtp' ); ?></button>
		<span id="dfsmtp-connect-result" class="dfsmtp-inline-result"></span>
	</div>
	<div id="dfsmtp-connect-debug-wrap" class="dfsmtp-debug-wrap" style="display:none;">
		<p class="dfsmtp-debug-label"><?php esc_html_e( 'SMTP diagnostic output', 'dadsfam-email-smtp' ); ?></p>
		<div id="dfsmtp-connect-debug-out" class="dfsmtp-debug-output"></div>
	</div>
</div>

<!-- Sender identity -->
<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Sender Identity', 'dadsfam-email-smtp' ); ?></div>
	<div class="dfsmtp-grid dfsmtp-grid-2">
		<div class="dfsmtp-field">
			<label for="dfsmtp-from-name"><?php esc_html_e( 'From name', 'dadsfam-email-smtp' ); ?></label>
			<input type="text" id="dfsmtp-from-name" name="from_name" value="<?php echo esc_attr( $dfsmtp_s['from_name'] ?? get_bloginfo( 'name' ) ); ?>">
		</div>
		<div class="dfsmtp-field">
			<label for="dfsmtp-from-email"><?php esc_html_e( 'From email', 'dadsfam-email-smtp' ); ?></label>
			<input type="email" id="dfsmtp-from-email" name="from_email" value="<?php echo esc_attr( $dfsmtp_s['from_email'] ?? '' ); ?>" placeholder="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>">
		</div>
		<div class="dfsmtp-field">
			<label for="dfsmtp-reply-to"><?php esc_html_e( 'Default Reply-To email', 'dadsfam-email-smtp' ); ?></label>
			<input type="email" id="dfsmtp-reply-to" name="reply_to" value="<?php echo esc_attr( $dfsmtp_s['reply_to'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Optional', 'dadsfam-email-smtp' ); ?>">
			<p class="dfsmtp-field-hint"><?php esc_html_e( 'Replies go here unless the email sets its own. Contact forms and shop emails that name who to reply to keep it, so replies reach the right person.', 'dadsfam-email-smtp' ); ?></p>
		</div>
		<div class="dfsmtp-field">
			<label for="dfsmtp-return-path"><?php esc_html_e( 'Return-Path / envelope sender', 'dadsfam-email-smtp' ); ?></label>
			<input type="email" id="dfsmtp-return-path" name="return_path" value="<?php echo esc_attr( $dfsmtp_s['return_path'] ?? '' ); ?>" placeholder="<?php esc_attr_e( 'Optional — used for bounce tracking', 'dadsfam-email-smtp' ); ?>">
			<p class="dfsmtp-field-hint"><?php esc_html_e( 'Must match your SMTP sender domain.', 'dadsfam-email-smtp' ); ?></p>
		</div>
	</div>
</div>

<!-- Logging -->
<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Logging &amp; Alerts', 'dadsfam-email-smtp' ); ?></div>

	<div class="dfsmtp-toggle-row">
		<input type="checkbox" id="dfsmtp-log-enabled" name="log_enabled" value="1" <?php checked( $dfsmtp_s['log_enabled'] ?? true ); ?>>
		<label for="dfsmtp-log-enabled"><?php esc_html_e( 'Enable email logging', 'dadsfam-email-smtp' ); ?></label>
	</div>
	<p class="dfsmtp-field-hint dfsmtp-mb-14"><?php esc_html_e( 'Every send is recorded in full, with no entry limit.', 'dadsfam-email-smtp' ); ?></p>

	<div class="dfsmtp-field">
		<label for="dfsmtp-log-retention"><?php esc_html_e( 'Keep logs for (days)', 'dadsfam-email-smtp' ); ?></label>
		<input type="number" id="dfsmtp-log-retention" name="log_retention_days" min="0" max="3650" value="<?php echo esc_attr( $dfsmtp_s['log_retention_days'] ?? 90 ); ?>">
		<p class="dfsmtp-field-hint"><?php esc_html_e( 'Older entries are purged daily. Set to 0 to keep everything forever.', 'dadsfam-email-smtp' ); ?></p>
	</div>

	<div class="dfsmtp-toggle-row">
		<input type="checkbox" id="dfsmtp-failure-alert" name="failure_alert" value="1" <?php checked( ! empty( $dfsmtp_s['failure_alert'] ) ); ?>>
		<label for="dfsmtp-failure-alert"><?php esc_html_e( 'Email me when a delivery fails', 'dadsfam-email-smtp' ); ?></label>
	</div>
	<p class="dfsmtp-field-hint">
		<?php
		printf(
			/* translators: %s: admin email address */
			esc_html__( 'Alerts are sent to %s.', 'dadsfam-email-smtp' ),
			'<code>' . esc_html( get_option( 'admin_email' ) ) . '</code>'
		);
		?>
	</p>
</div>

<!-- Delivery controls -->
<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Delivery Controls', 'dadsfam-email-smtp' ); ?></div>

	<div class="dfsmtp-toggle-row">
		<input type="checkbox" id="dfsmtp-blocking-mode" name="blocking_mode" value="1" <?php checked( ! empty( $dfsmtp_s['blocking_mode'] ) ); ?>>
		<label for="dfsmtp-blocking-mode"><?php esc_html_e( 'Block all outgoing email (staging mode)', 'dadsfam-email-smtp' ); ?></label>
	</div>
	<p class="dfsmtp-field-hint dfsmtp-mb-14"><?php esc_html_e( 'Nothing is delivered, but every attempt is still logged. Ideal for staging and development copies of a live site.', 'dadsfam-email-smtp' ); ?></p>

	<div class="dfsmtp-field">
		<label for="dfsmtp-suppression"><?php esc_html_e( 'Suppression list', 'dadsfam-email-smtp' ); ?></label>
		<textarea id="dfsmtp-suppression" name="suppression_list" rows="4" placeholder="unsubscribed@example.com&#10;@competitor.com"><?php echo esc_textarea( $dfsmtp_s['suppression_list'] ?? '' ); ?></textarea>
		<p class="dfsmtp-field-hint"><?php esc_html_e( 'One entry per line. Use a full address to block that address, or start with @ to block a whole domain.', 'dadsfam-email-smtp' ); ?></p>
	</div>
</div>

<!-- Advanced -->
<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Advanced', 'dadsfam-email-smtp' ); ?></div>
	<div class="dfsmtp-field">
		<label for="dfsmtp-dkim-selector-setting"><?php esc_html_e( 'Default DKIM selector', 'dadsfam-email-smtp' ); ?></label>
		<input type="text" id="dfsmtp-dkim-selector-setting" name="dkim_selector" value="<?php echo esc_attr( $dfsmtp_s['dkim_selector'] ?? 'default' ); ?>" placeholder="default">
		<p class="dfsmtp-field-hint"><?php esc_html_e( 'Used by the deliverability checker and health score. cPanel: default · Microsoft 365: selector1 · Google Workspace: google · SendGrid: s1', 'dadsfam-email-smtp' ); ?></p>
	</div>
	<div class="dfsmtp-toggle-row">
		<input type="checkbox" id="dfsmtp-keep-data" name="keep_data_on_uninstall" value="1" <?php checked( ! empty( $dfsmtp_s['keep_data_on_uninstall'] ) ); ?>>
		<label for="dfsmtp-keep-data"><?php esc_html_e( 'Keep all settings and logs if this plugin is deleted', 'dadsfam-email-smtp' ); ?></label>
	</div>
</div>

<?php
/**
 * Add-ons render their own settings cards here.
 *
 * @param array $dfsmtp_s Current settings.
 */
do_action( 'dfsmtp_settings_page_end', $dfsmtp_s );
?>

<div class="dfsmtp-save-bar">
	<button type="button" class="dfsmtp-btn dfsmtp-btn-primary" id="dfsmtp-btn-save"><?php esc_html_e( 'Save settings', 'dadsfam-email-smtp' ); ?></button>
	<span id="dfsmtp-save-result" class="dfsmtp-inline-result"></span>
</div>

<?php DFSMTP_Admin::page_footer(); ?>
