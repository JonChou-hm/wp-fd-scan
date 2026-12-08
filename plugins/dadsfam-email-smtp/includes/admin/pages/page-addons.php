<?php
/**
 * Add-ons screen — informational only.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dfsmtp_pro_active = DFSMTP_Admin::is_pro();

DFSMTP_Admin::page_header( __( 'DadsFam SMTP', 'dadsfam-email-smtp' ), __( 'Add-ons', 'dadsfam-email-smtp' ) );
?>

<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Extending DadsFam SMTP', 'dadsfam-email-smtp' ); ?></div>
	<p class="dfsmtp-muted-note">
		<?php esc_html_e( 'Everything this plugin does is available to every site, with nothing held back or switched off. If you need multi-account sending or delivery automation on top, an optional add-on is available.', 'dadsfam-email-smtp' ); ?>
	</p>
</div>

<div class="dfsmtp-addon-grid">
	<div class="dfsmtp-addon-card">
		<h3><?php esc_html_e( 'DadsFam SMTP PRO', 'dadsfam-email-smtp' ); ?></h3>
		<p><?php esc_html_e( 'A separate add-on plugin for stores and agencies sending from more than one mailbox.', 'dadsfam-email-smtp' ); ?></p>
		<ul class="dfsmtp-addon-list">
			<li><?php esc_html_e( 'Multiple saved SMTP connections', 'dadsfam-email-smtp' ); ?></li>
			<li><?php esc_html_e( 'Smart routing by subject, sender or recipient domain', 'dadsfam-email-smtp' ); ?></li>
			<li><?php esc_html_e( 'Automatic failover to a backup server', 'dadsfam-email-smtp' ); ?></li>
			<li><?php esc_html_e( 'Auto-retry of failed emails', 'dadsfam-email-smtp' ); ?></li>
			<li><?php esc_html_e( 'Open and click tracking', 'dadsfam-email-smtp' ); ?></li>
			<li><?php esc_html_e( 'Slack, Discord and webhook failure alerts', 'dadsfam-email-smtp' ); ?></li>
			<li><?php esc_html_e( 'Weekly delivery digest and hourly send limits', 'dadsfam-email-smtp' ); ?></li>
		</ul>
		<?php if ( $dfsmtp_pro_active ) : ?>
			<p class="dfsmtp-addon-active"><?php esc_html_e( 'Installed and active on this site.', 'dadsfam-email-smtp' ); ?></p>
		<?php else : ?>
			<a class="dfsmtp-btn dfsmtp-btn-secondary dfsmtp-btn-sm" href="https://www.dadsfam.co.za/plugins/smtp" target="_blank" rel="noopener noreferrer">
				<?php esc_html_e( 'More information', 'dadsfam-email-smtp' ); ?>
			</a>
		<?php endif; ?>
	</div>

	<div class="dfsmtp-addon-card">
		<h3><?php esc_html_e( 'Build your own', 'dadsfam-email-smtp' ); ?></h3>
		<p><?php esc_html_e( 'DadsFam SMTP ships a documented hook API, so you can layer your own behaviour onto the send pipeline without touching the plugin.', 'dadsfam-email-smtp' ); ?></p>
		<ul class="dfsmtp-addon-list">
			<li><code>dfsmtp_configure_mailer</code></li>
			<li><code>dfsmtp_after_configure_mailer</code></li>
			<li><code>dfsmtp_mail_failed</code></li>
			<li><code>dfsmtp_mail_logged</code></li>
			<li><code>dfsmtp_save_settings</code></li>
			<li><code>dfsmtp_settings_page_end</code></li>
			<li><code>dfsmtp_nav_pages</code></li>
			<li><code>dfsmtp_brain_checks</code></li>
			<li><code>dfsmtp_brain_error_rules</code></li>
		</ul>
		<p class="dfsmtp-field-hint"><?php esc_html_e( 'The full list is documented in the header of dadsfam-email-smtp.php.', 'dadsfam-email-smtp' ); ?></p>
	</div>
</div>

<?php DFSMTP_Admin::page_footer(); ?>
