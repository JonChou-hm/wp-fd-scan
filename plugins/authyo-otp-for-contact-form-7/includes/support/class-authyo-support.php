<?php
/**
 * Support / Help Module
 *
 * Self-contained module that adds a "Support" tab to the plugin settings page.
 * Provides a contact email display and a quick help request form that sends
 * data to the Authyo webhook (same endpoint used by the deactivation module).
 *
 * To remove this module: delete includes/support/ and remove the two lines
 * that load it in the main plugin file.
 *
 * @package Authyo_OTP_CF7
 * @since   1.0.29
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class CF7_Authyo_Support {

	/** Authyo webhook endpoint (same as deactivation feedback). */
	const WEBHOOK_URL   = 'https://app.authyo.io/api/v1/user/WordpressWebhook';

	/** Support email displayed to users. */
	const SUPPORT_EMAIL = 'info@authyo.io';

	/** Nonce action for the support form. */
	const NONCE_ACTION  = 'authyo_cf7_support';

	/** Rate-limit: max requests per window. */
	const RATE_LIMIT    = 3;

	/** Rate-limit: window in seconds (1 hour). */
	const RATE_WINDOW   = 3600;

	/**
	 * Constructor — hooks everything.
	 */
	public function __construct() {
		if ( ! is_admin() ) {
			return;
		}

		add_action( 'admin_enqueue_scripts', [ $this, 'enqueue_assets' ] );
		add_action( 'wp_ajax_authyo_cf7_support_submit', [ $this, 'ajax_submit' ] );
	}

	/**
	 * Enqueue support JS + CSS only on the Authyo OTP settings page.
	 *
	 * @param string $hook Current admin page hook suffix.
	 */
	public function enqueue_assets( string $hook ): void {
		if ( $hook !== 'toplevel_page_authyo-cf7' ) {
			return;
		}

		$base_url = AUTHYO_CF7_URL . 'includes/support/';
		$version  = AUTHYO_CF7_VERSION;

		wp_enqueue_style(
			'authyo-cf7-support',
			$base_url . 'support.css',
			[],
			$version
		);

		wp_enqueue_script(
			'authyo-cf7-support',
			$base_url . 'support.js',
			[],
			$version,
			true
		);

		// Get admin email for pre-filling.
		$current_user = wp_get_current_user();
		$admin_email  = $current_user->user_email ?? get_option( 'admin_email', '' );

		wp_localize_script( 'authyo-cf7-support', 'AUTHYO_CF7_SUPPORT', [
			'ajax_url'    => admin_url( 'admin-ajax.php' ),
			'nonce'       => wp_create_nonce( self::NONCE_ACTION ),
			'admin_email' => sanitize_email( $admin_email ),
			'i18n'        => [
				'copied'       => __( 'Copied!', 'authyo-otp-for-contact-form-7' ),
				'copy'         => __( 'Copy Email', 'authyo-otp-for-contact-form-7' ),
				'sending'      => __( 'Sending...', 'authyo-otp-for-contact-form-7' ),
				'sent'         => __( 'Your details have been sent successfully! The Authyo team will connect with you as soon as possible.', 'authyo-otp-for-contact-form-7' ),
				'error'        => __( 'Something went wrong. Please email us directly at info@authyo.io', 'authyo-otp-for-contact-form-7' ),
				'fill_fields'  => __( 'Please fill in all required fields.', 'authyo-otp-for-contact-form-7' ),
				'invalid_email' => __( 'Please enter a valid email address.', 'authyo-otp-for-contact-form-7' ),
				'rate_limited' => __( 'You have already sent multiple messages recently. Please try again later or email us directly.', 'authyo-otp-for-contact-form-7' ),
			],
		] );
	}

	/**
	 * AJAX: handle support form submission.
	 */
	public function ajax_submit(): void {
		check_ajax_referer( self::NONCE_ACTION, 'nonce' );

		if ( ! current_user_can( 'manage_options' ) ) {
			wp_send_json_error( [ 'message' => __( 'Permission denied.', 'authyo-otp-for-contact-form-7' ) ] );
		}

		// --- Rate limiting ---
		$rate_key = 'authyo_cf7_support_rate_' . get_current_user_id();
		$bucket   = get_transient( $rate_key );

		if ( ! is_array( $bucket ) ) {
			$bucket = [ 'count' => 0 ];
		}

		if ( $bucket['count'] >= self::RATE_LIMIT ) {
			wp_send_json_error( [
				'message' => __( 'Too many requests. Please try again later or email us directly at info@authyo.io', 'authyo-otp-for-contact-form-7' ),
				'code'    => 'rate_limited',
			] );
		}

		// --- Validate inputs ---
		$category = isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '';
		$message  = isset( $_POST['message'] ) ? sanitize_textarea_field( wp_unslash( $_POST['message'] ) ) : '';
		$email    = isset( $_POST['email'] ) ? sanitize_email( wp_unslash( $_POST['email'] ) ) : '';

		if ( empty( $category ) || empty( $message ) || empty( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'Please fill in all required fields.', 'authyo-otp-for-contact-form-7' ) ] );
		}

		if ( ! is_email( $email ) ) {
			wp_send_json_error( [ 'message' => __( 'Please enter a valid email address.', 'authyo-otp-for-contact-form-7' ) ] );
		}

		// --- Build payload (same structure as deactivation webhook) ---
		$settings = function_exists( 'authyo_cf7_get_settings' ) ? authyo_cf7_get_settings() : [];
		$app_id   = $settings['app_id'] ?? '';

		// Fallback to direct option read if empty.
		if ( empty( $app_id ) ) {
			$opt = get_option( 'authyo_cf7_settings', null );
			if ( $opt === null ) {
				$opt = get_option( 'cf7_authyo_settings', [] );
			}
			if ( isset( $opt['app_id'] ) && class_exists( 'CF7_Authyo_Security' ) ) {
				$app_id = CF7_Authyo_Security::decrypt( $opt['app_id'] );
			}
		}

		$payload = [
			'subject' => 'CF7_Plugin_Support_Request',
			'api_key' => $app_id ?: '',
			'data'    => [
				'category'       => $category,
				'message'        => $message,
				'contact_email'  => $email,
				'site_url'       => home_url(),
				'plugin'         => 'authyo-otp-for-contact-form-7',
				'version'        => AUTHYO_CF7_VERSION,
				'wp_version'     => get_bloginfo( 'version' ),
				'php_version'    => PHP_VERSION,
				'timestamp'      => gmdate( 'c' ),
				'plugin-category' => 'authyo-cf7',
			],
		];

		// --- Send to webhook ---
		$response = wp_remote_post( self::WEBHOOK_URL, [
			'headers'     => [
				'Content-Type' => 'application/json',
				'Accept'       => 'application/json',
			],
			'body'        => wp_json_encode( $payload ),
			'timeout'     => 15,
			'blocking'    => true,
			'redirection' => 5,
		] );

		// --- Update rate limit ---
		$bucket['count']++;
		set_transient( $rate_key, $bucket, self::RATE_WINDOW );

		if ( is_wp_error( $response ) ) {
			// Still count as sent (message was attempted). Tell user to email directly.
			wp_send_json_success( [
				'message' => __( 'We could not deliver your message automatically. Please email us directly at info@authyo.io and we will assist you promptly.', 'authyo-otp-for-contact-form-7' ),
				'partial' => true,
			] );
		}

		$http_code = wp_remote_retrieve_response_code( $response );

		if ( $http_code < 200 || $http_code >= 300 ) {
			// API returned an error status code.
			wp_send_json_success( [
				'message' => __( 'We could not deliver your message automatically. Please email us directly at info@authyo.io and we will assist you promptly.', 'authyo-otp-for-contact-form-7' ),
				'partial' => true,
			] );
		}

		wp_send_json_success( [
			'message' => __( 'Your details have been sent successfully! The Authyo team will connect with you as soon as possible.', 'authyo-otp-for-contact-form-7' ),
		] );
	}

	/**
	 * Render the Support tab content.
	 * Called from CF7_Authyo_Admin::render_settings().
	 */
	public static function render_tab(): void {
		$support_email = self::SUPPORT_EMAIL;
		?>
		<div class="authyo-support-container">

			<!-- Direct Contact Card -->
			<div class="authyo-settings-card authyo-support-contact-card">
				<div class="authyo-card-header">
					<h3 class="authyo-card-title">
						<span class="dashicons dashicons-email-alt"></span>
						<?php esc_html_e( 'Contact Us Directly', 'authyo-otp-for-contact-form-7' ); ?>
					</h3>
					<p class="authyo-card-subtitle">
						<?php esc_html_e( 'For quick help, send us an email. We typically respond within 24 hours.', 'authyo-otp-for-contact-form-7' ); ?>
					</p>
				</div>
				<div class="authyo-card-body">
					<div class="authyo-support-email-row">
						<span class="dashicons dashicons-email authyo-support-email-icon"></span>
						<div class="authyo-support-email-info">
							<span class="authyo-support-email-address" id="authyo-support-email"><?php echo esc_html( $support_email ); ?></span>
						</div>
						<button type="button" class="button authyo-support-copy-btn" id="authyo-support-copy-btn" data-email="<?php echo esc_attr( $support_email ); ?>">
							<span class="dashicons dashicons-clipboard"></span>
							<span class="authyo-support-copy-text"><?php esc_html_e( 'Copy Email', 'authyo-otp-for-contact-form-7' ); ?></span>
						</button>
					</div>
				</div>
			</div>

			<!-- Quick Help Form Card -->
			<div class="authyo-settings-card authyo-support-form-card">
				<div class="authyo-card-header">
					<h3 class="authyo-card-title">
						<span class="dashicons dashicons-sos"></span>
						<?php esc_html_e( 'Send a Help Request', 'authyo-otp-for-contact-form-7' ); ?>
					</h3>
					<p class="authyo-card-subtitle">
						<?php esc_html_e( 'Tell us how we can help and we will reach out to you.', 'authyo-otp-for-contact-form-7' ); ?>
					</p>
				</div>
				<div class="authyo-card-body">
					<form id="authyo-support-form" class="authyo-support-form">

						<div class="authyo-support-row-2col">
							<div class="authyo-support-field">
								<label for="authyo-support-category" class="authyo-field-label">
									<span class="dashicons dashicons-category"></span>
									<?php esc_html_e( 'How can we help?', 'authyo-otp-for-contact-form-7' ); ?>
								</label>
								<select id="authyo-support-category" name="category" class="authyo-field-input" required>
									<option value=""><?php esc_html_e( 'Select a topic...', 'authyo-otp-for-contact-form-7' ); ?></option>
									<option value="setup_help"><?php esc_html_e( 'Setup Help', 'authyo-otp-for-contact-form-7' ); ?></option>
									<option value="otp_not_working"><?php esc_html_e( 'OTP Not Working', 'authyo-otp-for-contact-form-7' ); ?></option>
									<option value="google_sheets"><?php esc_html_e( 'Google Sheets Issue', 'authyo-otp-for-contact-form-7' ); ?></option>
									<option value="billing"><?php esc_html_e( 'Billing / Account', 'authyo-otp-for-contact-form-7' ); ?></option>
									<option value="feature_request"><?php esc_html_e( 'Feature Request', 'authyo-otp-for-contact-form-7' ); ?></option>
									<option value="bug_report"><?php esc_html_e( 'Bug Report', 'authyo-otp-for-contact-form-7' ); ?></option>
									<option value="other"><?php esc_html_e( 'Other', 'authyo-otp-for-contact-form-7' ); ?></option>
								</select>
							</div>

							<div class="authyo-support-field">
								<label for="authyo-support-email-input" class="authyo-field-label">
									<span class="dashicons dashicons-admin-users"></span>
									<?php esc_html_e( 'Your Email', 'authyo-otp-for-contact-form-7' ); ?>
								</label>
								<input type="email" id="authyo-support-email-input" name="email" class="authyo-field-input" required
									placeholder="<?php esc_attr_e( 'your@email.com', 'authyo-otp-for-contact-form-7' ); ?>" />
							</div>
						</div>

						<div class="authyo-support-field">
							<label for="authyo-support-message" class="authyo-field-label">
								<span class="dashicons dashicons-edit"></span>
								<?php esc_html_e( 'Your Message', 'authyo-otp-for-contact-form-7' ); ?>
							</label>
							<textarea id="authyo-support-message" name="message" class="authyo-field-input" rows="5" required
								placeholder="<?php esc_attr_e( 'Please describe your issue or question in detail...', 'authyo-otp-for-contact-form-7' ); ?>"></textarea>
						</div>

						<!-- External service disclosure (WordPress.org requirement) -->
						<div class="authyo-support-disclosure" style="padding: 10px 14px; background: #f6f7f7; border: 1px solid #dcdcde; border-radius: 4px; font-size: 12px; color: #50575e; line-height: 1.5;">
							<span class="dashicons dashicons-info" style="font-size: 14px; width: 14px; height: 14px; color: #2271b1; vertical-align: text-bottom; margin-right: 4px;"></span>
							<?php esc_html_e( 'By submitting this form, your message, email address, and basic site information (site URL, plugin version, WordPress version, PHP version) will be sent to Authyo (authyo.io) for support purposes.', 'authyo-otp-for-contact-form-7' ); ?>
							<a href="https://authyo.io/privacy-policy" target="_blank" rel="noopener"><?php esc_html_e( 'Privacy Policy', 'authyo-otp-for-contact-form-7' ); ?></a>
						</div>

						<div class="authyo-support-submit-row">
							<button type="submit" class="button button-primary authyo-support-submit-btn" id="authyo-support-submit">
								<span class="dashicons dashicons-paperplane"></span>
								<?php esc_html_e( 'Send Message', 'authyo-otp-for-contact-form-7' ); ?>
							</button>
							<p class="description" style="margin-top: 8px;">
								<?php esc_html_e( 'We will reply to your email address.', 'authyo-otp-for-contact-form-7' ); ?>
							</p>
						</div>

						<div class="authyo-support-status" id="authyo-support-status" style="display: none;" aria-live="polite"></div>

					</form>
				</div>
			</div>

		</div>
		<?php
	}
}
