<?php
/**
 * Test &amp; Tools screen.
 *
 * @package DadsFam_SMTP
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dfsmtp_s       = get_option( 'dfsmtp_settings', array() );
$dfsmtp_has_cfg = ! empty( $dfsmtp_s['host'] );
$dfsmtp_wc_ok   = class_exists( 'WooCommerce' );
$dfsmtp_from    = $dfsmtp_s['from_email'] ?? '';

DFSMTP_Admin::page_header( __( 'DadsFam SMTP', 'dadsfam-email-smtp' ), __( 'Test &amp; Tools', 'dadsfam-email-smtp' ) );
?>

<!-- Health score -->
<div class="dfsmtp-card dfsmtp-health-card">
	<div class="dfsmtp-health-row">
		<div class="dfsmtp-health-ring-wrap">
			<div id="dfsmtp-health-ring" class="dfsmtp-health-ring">
				<div class="dfsmtp-health-inner">
					<span id="dfsmtp-health-num">&mdash;</span>
					<span class="dfsmtp-health-max"><?php esc_html_e( '/ 100', 'dadsfam-email-smtp' ); ?></span>
				</div>
			</div>
		</div>
		<div class="dfsmtp-health-text">
			<div class="dfsmtp-health-title">
				<?php esc_html_e( 'Email Health Score', 'dadsfam-email-smtp' ); ?>
				<span id="dfsmtp-health-grade"></span>
			</div>
			<p><?php esc_html_e( 'Combines DNS authentication (SPF, DKIM, DMARC), your SMTP configuration, and real send success rate.', 'dadsfam-email-smtp' ); ?></p>
			<button type="button" class="dfsmtp-btn dfsmtp-btn-primary dfsmtp-btn-sm" id="dfsmtp-btn-health"><?php esc_html_e( 'Calculate my score', 'dadsfam-email-smtp' ); ?></button>
		</div>
	</div>
	<div id="dfsmtp-health-breakdown" style="display:none;"></div>
</div>

<div class="dfsmtp-grid dfsmtp-grid-2 dfsmtp-grid-top">
<div>

	<!-- Send test -->
	<div class="dfsmtp-card">
		<div class="dfsmtp-card-title"><?php esc_html_e( 'Send Test Email', 'dadsfam-email-smtp' ); ?></div>

		<?php if ( ! $dfsmtp_has_cfg ) : ?>
			<div class="dfsmtp-notice dfsmtp-notice-warning">
				<?php esc_html_e( 'No SMTP host configured yet.', 'dadsfam-email-smtp' ); ?>
				<a href="<?php echo esc_url( admin_url( 'admin.php?page=dfsmtp-settings' ) ); ?>"><?php esc_html_e( 'Go to Settings', 'dadsfam-email-smtp' ); ?></a>
			</div>
		<?php endif; ?>

		<p class="dfsmtp-muted-note"><?php esc_html_e( 'Sends a real branded HTML email through your SMTP connection. Use this whenever you change provider or credentials.', 'dadsfam-email-smtp' ); ?></p>

		<div class="dfsmtp-summary">
			<strong class="dfsmtp-summary-title"><?php esc_html_e( 'Current configuration', 'dadsfam-email-smtp' ); ?></strong>
			<?php
			$dfsmtp_prov = DFSMTP_Mailer::$providers[ $dfsmtp_s['provider'] ?? 'smtp' ]['label'] ?? __( 'Custom SMTP', 'dadsfam-email-smtp' );
			$dfsmtp_rows = array(
				__( 'Provider', 'dadsfam-email-smtp' )    => $dfsmtp_prov,
				__( 'Host : port', 'dadsfam-email-smtp' ) => $dfsmtp_has_cfg ? $dfsmtp_s['host'] . ':' . ( $dfsmtp_s['port'] ?? 587 ) : __( 'Not configured', 'dadsfam-email-smtp' ),
				__( 'Encryption', 'dadsfam-email-smtp' )  => strtoupper( $dfsmtp_s['encryption'] ?? 'tls' ),
				__( 'From', 'dadsfam-email-smtp' )        => trim( ( $dfsmtp_s['from_name'] ?? '' ) . ' <' . ( $dfsmtp_from ? $dfsmtp_from : get_option( 'admin_email' ) ) . '>' ),
				__( 'Default Reply-To', 'dadsfam-email-smtp' ) => ! empty( $dfsmtp_s['reply_to'] ) ? $dfsmtp_s['reply_to'] : __( 'Not set', 'dadsfam-email-smtp' ),
			);
			foreach ( $dfsmtp_rows as $dfsmtp_k => $dfsmtp_v ) :
				?>
				<div class="dfsmtp-summary-row"><span><?php echo esc_html( $dfsmtp_k ); ?></span><span><?php echo esc_html( $dfsmtp_v ); ?></span></div>
			<?php endforeach; ?>
		</div>

		<div class="dfsmtp-field">
			<label for="dfsmtp-test-to"><?php esc_html_e( 'Send test to', 'dadsfam-email-smtp' ); ?></label>
			<input type="email" id="dfsmtp-test-to" value="<?php echo esc_attr( get_option( 'admin_email' ) ); ?>" placeholder="you@example.com">
		</div>
		<div class="dfsmtp-btn-group">
			<button type="button" class="dfsmtp-btn dfsmtp-btn-primary" id="dfsmtp-btn-send-test" <?php disabled( ! $dfsmtp_has_cfg ); ?>><?php esc_html_e( 'Send test email', 'dadsfam-email-smtp' ); ?></button>
			<button type="button" class="dfsmtp-btn dfsmtp-btn-secondary" id="dfsmtp-btn-conn-test" <?php disabled( ! $dfsmtp_has_cfg ); ?>><?php esc_html_e( 'Test connection only', 'dadsfam-email-smtp' ); ?></button>
		</div>

		<div id="dfsmtp-test-result" style="display:none;"></div>
		<div id="dfsmtp-debug-wrap" class="dfsmtp-debug-wrap" style="display:none;">
			<p class="dfsmtp-debug-label"><?php esc_html_e( 'SMTP diagnostic output', 'dadsfam-email-smtp' ); ?></p>
			<div class="dfsmtp-debug-output" id="dfsmtp-debug-out"></div>
		</div>
	</div>

	<!-- Deliverability -->
	<div class="dfsmtp-card">
		<div class="dfsmtp-card-title"><?php esc_html_e( 'Deliverability Checker', 'dadsfam-email-smtp' ); ?></div>
		<p class="dfsmtp-muted-note"><?php esc_html_e( 'Checks the DNS records that keep your email out of spam — SPF, DKIM, DMARC and MX — live, for your From address domain.', 'dadsfam-email-smtp' ); ?></p>
		<div class="dfsmtp-grid dfsmtp-grid-2 dfsmtp-grid-end">
			<div class="dfsmtp-field">
				<label for="dfsmtp-dkim-selector"><?php esc_html_e( 'DKIM selector', 'dadsfam-email-smtp' ); ?></label>
				<input type="text" id="dfsmtp-dkim-selector" value="<?php echo esc_attr( $dfsmtp_s['dkim_selector'] ?? 'default' ); ?>" placeholder="default">
				<p class="dfsmtp-field-hint"><?php esc_html_e( 'cPanel: default · Microsoft 365: selector1 · Google: google · SendGrid: s1', 'dadsfam-email-smtp' ); ?></p>
			</div>
			<div class="dfsmtp-field">
				<button type="button" class="dfsmtp-btn dfsmtp-btn-primary" id="dfsmtp-btn-check-dns"><?php esc_html_e( 'Run deliverability check', 'dadsfam-email-smtp' ); ?></button>
			</div>
		</div>
		<div id="dfsmtp-dns-results"></div>
	</div>

	<!-- WooCommerce -->
	<div class="dfsmtp-card">
		<div class="dfsmtp-card-title"><?php esc_html_e( 'WooCommerce Email Diagnostics', 'dadsfam-email-smtp' ); ?></div>
		<?php if ( ! $dfsmtp_wc_ok ) : ?>
			<div class="dfsmtp-notice dfsmtp-notice-info"><?php esc_html_e( 'WooCommerce is not active on this site. This section only applies to WooCommerce stores.', 'dadsfam-email-smtp' ); ?></div>
		<?php else : ?>
			<div class="dfsmtp-notice dfsmtp-notice-success">
				<?php
				printf(
					/* translators: %s: WooCommerce version */
					esc_html__( 'WooCommerce %s detected and active.', 'dadsfam-email-smtp' ),
					esc_html( defined( 'WC_VERSION' ) ? 'v' . WC_VERSION : '' )
				);
				?>
			</div>

			<p class="dfsmtp-muted-note">
				<?php
				printf(
					/* translators: %s: admin email address */
					esc_html__( 'Click any Test button below and a real email is sent to %s through your configured SMTP. Check the From address to confirm routing.', 'dadsfam-email-smtp' ),
					'<strong>' . esc_html( get_option( 'admin_email' ) ) . '</strong>'
				);
				?>
			</p>

			<?php
			$dfsmtp_wc_from = get_option( 'woocommerce_email_from_address', '' );
			if ( $dfsmtp_wc_from && ! empty( $dfsmtp_from ) && $dfsmtp_wc_from !== $dfsmtp_from ) :
				?>
				<div class="dfsmtp-notice dfsmtp-notice-warning">
					<?php
					printf(
						/* translators: 1: WooCommerce From address, 2: DadsFam SMTP From address */
						esc_html__( 'Address mismatch: WooCommerce is set to %1$dfsmtp_s but DadsFam SMTP uses %2$dfsmtp_s. DadsFam SMTP wins, so your emails will send as the second address. Update WooCommerce → Settings → Emails to match and avoid confusion.', 'dadsfam-email-smtp' ),
						'<code>' . esc_html( $dfsmtp_wc_from ) . '</code>',
						'<code>' . esc_html( $dfsmtp_from ) . '</code>'
					);
					?>
				</div>
			<?php endif; ?>

			<div class="dfsmtp-wc-list">
			<?php
			$dfsmtp_wc_emails = array(
				'new_order'                 => __( 'New order (admin)', 'dadsfam-email-smtp' ),
				'customer_processing_order' => __( 'Processing order (customer)', 'dadsfam-email-smtp' ),
				'customer_completed_order'  => __( 'Completed order (customer)', 'dadsfam-email-smtp' ),
				'customer_cancelled_order'  => __( 'Cancelled order (admin)', 'dadsfam-email-smtp' ),
				'customer_refunded_order'   => __( 'Refunded order (customer)', 'dadsfam-email-smtp' ),
				'customer_invoice'          => __( 'Customer invoice', 'dadsfam-email-smtp' ),
				'customer_note'             => __( 'Customer note', 'dadsfam-email-smtp' ),
				'customer_reset_password'   => __( 'Password reset', 'dadsfam-email-smtp' ),
				'customer_new_account'      => __( 'New account', 'dadsfam-email-smtp' ),
			);
			foreach ( $dfsmtp_wc_emails as $dfsmtp_type => $dfsmtp_label ) :
				?>
				<div class="dfsmtp-wc-row">
					<span><?php echo esc_html( $dfsmtp_label ); ?></span>
					<button type="button" class="dfsmtp-btn dfsmtp-btn-secondary dfsmtp-btn-sm dfsmtp-btn-wc-test" data-type="<?php echo esc_attr( $dfsmtp_type ); ?>"><?php esc_html_e( 'Test send', 'dadsfam-email-smtp' ); ?></button>
				</div>
			<?php endforeach; ?>
			</div>
			<div id="dfsmtp-wc-result" style="display:none;"></div>
		<?php endif; ?>
	</div>

</div>
<div>

	<!-- Troubleshooting -->
	<div class="dfsmtp-card">
		<div class="dfsmtp-card-title"><?php esc_html_e( 'Troubleshooting', 'dadsfam-email-smtp' ); ?></div>
		<div class="dfsmtp-help">
			<p class="dfsmtp-help-h"><?php esc_html_e( 'Authentication failed', 'dadsfam-email-smtp' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Gmail and Yahoo need an App Password, not your login password.', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'SendGrid: the username is always the literal word apikey.', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'Postmark: username and password are both your Server API Token.', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'SMTP Senpai: use the SMTP username and SMTP password from your customer area, not the API key that starts with msp_.', 'dadsfam-email-smtp' ); ?></li>
			</ul>
			<p class="dfsmtp-help-h"><?php esc_html_e( 'Connection refused or timing out', 'dadsfam-email-smtp' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Many hosts block port 25 — try 587 (TLS) or 465 (SSL).', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'Use Test Connection Only to separate a network problem from an auth problem.', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'Ask your host to confirm outbound SMTP is permitted.', 'dadsfam-email-smtp' ); ?></li>
			</ul>
			<p class="dfsmtp-help-h"><?php esc_html_e( 'Sent but never arrived', 'dadsfam-email-smtp' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Check the spam folder first.', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'Make sure the From email matches your authenticated sending domain.', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'Publish SPF, DKIM and DMARC records for that domain.', 'dadsfam-email-smtp' ); ?></li>
			</ul>
			<p class="dfsmtp-help-h"><?php esc_html_e( 'SSL certificate errors', 'dadsfam-email-smtp' ); ?></p>
			<ul>
				<li><?php esc_html_e( 'Switch to TLS on port 587 — generally more reliable than SSL on 465.', 'dadsfam-email-smtp' ); ?></li>
				<li><?php esc_html_e( 'Confirm your PHP build has OpenSSL enabled.', 'dadsfam-email-smtp' ); ?></li>
			</ul>
		</div>
	</div>

	<!-- Checklist -->
	<div class="dfsmtp-card">
		<div class="dfsmtp-card-title"><?php esc_html_e( 'Configuration Checklist', 'dadsfam-email-smtp' ); ?></div>
		<?php
		$dfsmtp_checks = array(
			array( __( 'SMTP host configured', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['host'] ) ),
			array( __( 'From email set', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['from_email'] ) ),
			array( __( 'SMTP auth enabled', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['auth'] ) ),
			array( __( 'Username provided', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['username'] ) ),
			array( __( 'Password saved', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['password'] ) ),
			array( __( 'Email logging on', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['log_enabled'] ) ),
			array( __( 'Failure alerts on', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['failure_alert'] ) ),
			array( __( 'Reply-To set', 'dadsfam-email-smtp' ), ! empty( $dfsmtp_s['reply_to'] ) ),
			array( __( 'WooCommerce detected', 'dadsfam-email-smtp' ), $dfsmtp_wc_ok ),
		);
		foreach ( $dfsmtp_checks as $dfsmtp_c ) :
			?>
			<div class="dfsmtp-check<?php echo $dfsmtp_c[1] ? ' is-pass' : ''; ?>">
				<span class="dfsmtp-check-mark"><?php echo $dfsmtp_c[1] ? '&#10003;' : '&#9675;'; ?></span>
				<span><?php echo esc_html( $dfsmtp_c[0] ); ?></span>
			</div>
		<?php endforeach; ?>
	</div>

</div>
</div>

<!-- Backup & migrate -->
<div class="dfsmtp-card">
	<div class="dfsmtp-card-title"><?php esc_html_e( 'Backup &amp; Migrate', 'dadsfam-email-smtp' ); ?></div>
	<p class="dfsmtp-muted-note"><?php esc_html_e( 'Export your configuration to a JSON file, or import it onto another site. SMTP passwords are never included, so re-enter them after importing.', 'dadsfam-email-smtp' ); ?></p>
	<div class="dfsmtp-btn-group">
		<button type="button" class="dfsmtp-btn dfsmtp-btn-secondary" id="dfsmtp-btn-export"><?php esc_html_e( 'Export configuration', 'dadsfam-email-smtp' ); ?></button>
		<label class="dfsmtp-btn dfsmtp-btn-secondary dfsmtp-file-label">
			<?php esc_html_e( 'Import configuration', 'dadsfam-email-smtp' ); ?>
			<input type="file" id="dfsmtp-import-file" accept=".json,application/json" hidden>
		</label>
	</div>
	<div id="dfsmtp-backup-result"></div>
</div>

<?php DFSMTP_Admin::page_footer(); ?>
