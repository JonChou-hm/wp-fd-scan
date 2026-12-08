<?php
/**
 * Local report preview, copy and authenticated download.
 *
 * @package DukkanKit
 */

namespace DukkanKit\Admin;

use RuntimeException;

final class SupportDiagnostics {
	public function register(): void {
		add_action( 'woocommerce_settings_tabs_dukkankit', array( $this, 'render' ), 70 );
		add_action( 'woocommerce_after_settings_dukkankit', array( $this, 'form' ) );
		add_action( 'admin_post_dukkankit_support_download', array( $this, 'handle' ) );
		add_action( 'admin_post_nopriv_dukkankit_support_download', array( $this, 'handle' ) );
		add_action( 'admin_enqueue_scripts', array( $this, 'assets' ), 20 );
	}

	public function assets(): void {
		if ( wp_script_is( 'dukkankit-admin-settings', 'enqueued' ) && current_user_can( 'manage_woocommerce' ) ) {
			wp_enqueue_script( 'dukkankit-support-diagnostics', plugins_url( 'assets/js/support-diagnostics.js', DUKKANKIT_PLUGIN_FILE ), array(), DUKKANKIT_VERSION . '.' . filemtime( dirname( DUKKANKIT_PLUGIN_FILE ) . '/assets/js/support-diagnostics.js' ), true );
			wp_add_inline_style( 'dukkankit-admin-settings', '#dukkankit-support-report{width:100%;max-width:760px;font-family:monospace;resize:vertical}' );
		}
	}

	public function form(): void {
		if ( current_user_can( 'manage_woocommerce' ) ) {
			?>
			<form id="dukkankit-support-form" action="<?php echo esc_url( admin_url( 'admin-post.php?action=dukkankit_support_download' ) ); ?>" method="post"></form>
			<?php
		}
	}

	public function render(): void {
		if ( SettingsPage::is_standalone() && ! SettingsPage::is_current( 'support-diagnostics' ) ) {
			return;
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			return;
		}
		$report   = $this->report();
		$snapshot = $this->snapshot( $report );
		SettingsPage::open_panel( 'support-diagnostics' );
		?>
		<h2><?php echo esc_html__( 'Support / Diagnostics', 'dukkankit' ); ?></h2>
		<p><?php echo esc_html__( 'Review a local technical report before sharing it with support. Available on every plan, even after a paid license expires.', 'dukkankit' ); ?></p>
		<p id="dukkankit-support-help"><?php echo esc_html__( 'Includes software versions, site language, storage and checkout modes, build type and cached license status. Excludes logs, URLs, keys, personal data and order contents. Nothing is uploaded or saved on the server.', 'dukkankit' ); ?></p>
		<div class="wc-settings-prevent-change-event">
			<p><label for="dukkankit-support-report"><strong><?php echo esc_html__( 'Report preview', 'dukkankit' ); ?></strong></label></p>
			<textarea id="dukkankit-support-report" rows="12" readonly spellcheck="false" aria-describedby="dukkankit-support-help dukkankit-support-freshness"><?php echo esc_textarea( $report ); ?></textarea>
			<p id="dukkankit-support-freshness"><?php echo esc_html__( 'Copy and download use this exact preview. Refresh the page for a new report. Downloads expire after 15 minutes.', 'dukkankit' ); ?></p>
			<?php foreach ( $snapshot as $key => $value ) : ?>
				<input form="dukkankit-support-form" type="hidden" name="<?php echo esc_attr( $key ); ?>" value="<?php echo esc_attr( $value ); ?>" />
			<?php endforeach; ?>
			<input form="dukkankit-support-form" type="hidden" name="dukkankit_support_nonce" value="<?php echo esc_attr( wp_create_nonce( 'dukkankit_support_download' ) ); ?>" />
			<p><button type="button" id="dukkankit-support-copy" class="button" hidden><?php echo esc_html__( 'Copy report', 'dukkankit' ); ?></button>
			<button type="submit" form="dukkankit-support-form" class="button button-primary"><?php echo esc_html__( 'Download report', 'dukkankit' ); ?></button></p>
			<p id="dukkankit-support-feedback" role="status" aria-live="polite" data-copied="<?php echo esc_attr__( 'Report copied.', 'dukkankit' ); ?>" data-failed="<?php echo esc_attr__( 'Copy was unavailable. The report is selected; copy it manually.', 'dukkankit' ); ?>"></p>
		</div>
		<h3><?php echo esc_html__( 'Troubleshooting steps', 'dukkankit' ); ?></h3>
		<ol>
			<li><?php echo esc_html__( 'Record the steps to reproduce the problem and the expected result. Avoid including customer or payment information.', 'dukkankit' ); ?></li>
			<li><?php echo esc_html__( 'Review this report, then copy or download it if you choose to share it through your support channel.', 'dukkankit' ); ?></li>
			<li><?php echo esc_html__( 'Inspect existing DükkanKit warnings in WooCommerce logs locally. Logs are not included in this report.', 'dukkankit' ); ?> <a href="<?php echo esc_url( admin_url( 'admin.php?page=wc-status&tab=logs' ) ); ?>"><?php echo esc_html__( 'Open WooCommerce logs', 'dukkankit' ); ?></a></li>
		</ol>
		<p><?php echo esc_html__( 'This screen does not submit a support ticket or change your support entitlement.', 'dukkankit' ); ?></p>
		<?php
		SettingsPage::close_panel();
	}

	public function report(): string {
		return SupportReport::format(
			( new SupportEnvironment() )->collect(),
			array(
				'plugin'      => __( 'DükkanKit version', 'dukkankit' ),
				'wordpress'   => __( 'WordPress version', 'dukkankit' ),
				'woocommerce' => __( 'WooCommerce version', 'dukkankit' ),
				'php'         => __( 'PHP version', 'dukkankit' ),
				'locale'      => __( 'Site language', 'dukkankit' ),
				'hpos'        => __( 'HPOS storage', 'dukkankit' ),
				'checkout'    => __( 'Checkout mode', 'dukkankit' ),
				'build'       => __( 'Plugin build', 'dukkankit' ),
				'plan'        => __( 'Cached plan', 'dukkankit' ),
				'entitlement' => __( 'Cached entitlement', 'dukkankit' ),
			),
			array(
				'unknown'  => __( 'Unknown', 'dukkankit' ),
				'enabled'  => __( 'Enabled', 'dukkankit' ),
				'disabled' => __( 'Disabled', 'dukkankit' ),
				'classic'  => __( 'Classic', 'dukkankit' ),
				'blocks'   => __( 'Blocks', 'dukkankit' ),
				'free'     => __( 'Free', 'dukkankit' ),
				'premium'  => __( 'Premium', 'dukkankit' ),
				'pro'      => __( 'Pro', 'dukkankit' ),
				'business' => __( 'Business', 'dukkankit' ),
				'active'   => __( 'Active', 'dukkankit' ),
				'trial'    => __( 'Trial', 'dukkankit' ),
				'expired'  => __( 'Expired', 'dukkankit' ),
				'inactive' => __( 'Inactive', 'dukkankit' ),
			)
		);
	}

	/** @return array<string, string> */
	public function snapshot( string $report, ?int $issued = null ): array {
		$issued ??= time();
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_encode -- Preserve UTF-8 and LF bytes across HTML form submission.
		$payload = base64_encode( $report );
		return array(
			'report'    => $payload,
			'issued'    => (string) $issued,
			'signature' => $this->signature( $payload, (string) $issued ),
		);
	}

	private function signature( string $payload, string $issued ): string {
		return wp_hash( 'dukkankit-support|' . get_current_user_id() . '|' . $issued . '|' . $payload );
	}

	/** @param array<string, mixed> $request Untrusted download fields. */
	public function download_report( array $request ): string {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			throw new RuntimeException( 'invalid_support_request' );
		}
		foreach ( array( 'report', 'issued', 'signature', 'dukkankit_support_nonce' ) as $key ) {
			if ( ! isset( $request[ $key ] ) || ! is_string( $request[ $key ] ) || strlen( $request[ $key ] ) > ( 'report' === $key ? 8192 : 64 ) ) {
				throw new RuntimeException( 'invalid_support_request' );
			}
		}
		if ( ! wp_verify_nonce( sanitize_text_field( $request['dukkankit_support_nonce'] ), 'dukkankit_support_download' ) || ! ctype_digit( $request['issued'] ) || (int) $request['issued'] > time() || (int) $request['issued'] < time() - 900 || ! hash_equals( $this->signature( $request['report'], $request['issued'] ), $request['signature'] ) ) {
			throw new RuntimeException( 'invalid_support_request' );
		}
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode the authenticated text snapshot, never executable content.
		$report = base64_decode( $request['report'], true );
		if ( false === $report ) {
			throw new RuntimeException( 'invalid_support_request' );
		}
		return $report;
	}

	public function handle(): void {
		try {
			// Preserve signed snapshot bytes; download_report() sanitizes the nonce and validates the snapshot.
			// phpcs:ignore WordPress.Security.NonceVerification.Missing,WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated in download_report().
			$report = $this->download_report( wp_unslash( $_POST ) );
		} catch ( RuntimeException $error ) {
			wp_die( esc_html__( 'The report download is unavailable. Refresh DükkanKit settings and try again with an authorized account.', 'dukkankit' ), '', array( 'response' => 403 ) );
		}
		nocache_headers();
		header( 'Cache-Control: private, no-store, max-age=0' );
		header( 'Content-Type: text/plain; charset=UTF-8' );
		header( 'Content-Disposition: attachment; filename="dukkankit-diagnostics.txt"' );
		header( 'X-Content-Type-Options: nosniff' );
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Authentic plain-text snapshot, served as a nosniff attachment.
		echo $report;
		exit;
	}
}
