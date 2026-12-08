<?php
/**
 * Deactivation Feedback Handler
 * 
 * Handles deactivation feedback collection and submission to the feedback API.
 */
if (!defined('ABSPATH'))
	exit;

class CF7_Authyo_Deactivation
{

	const FEEDBACK_API_URL = 'https://app.authyo.io/api/v1/user/WordpressWebhook';
	const PLUGIN_SLUG = 'authyo-otp-for-contact-form-7';

	/**
	 * Constructor
	 */
	public function __construct()
	{
		// Hook into admin scripts to enqueue deactivation popup scripts
		add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);

		// Register AJAX endpoint for feedback submission (admin only)
		add_action('wp_ajax_authyo_cf7_submit_deactivation_feedback', [$this, 'handle_feedback_submission']);

		// Register REST API endpoint as alternative (available everywhere, but permission-checked)
		add_action('rest_api_init', [$this, 'register_rest_endpoint']);

		// Hook into settings save to trigger tracking (server-side, more reliable than JavaScript)
		// Use the specific option hook to avoid duplicate calls
		add_action('update_option_authyo_cf7_settings', [$this, 'handle_settings_save_tracking_hook'], 10, 3);
		// Hook for when option is added (first time save) - different signature
		add_action('add_option_authyo_cf7_settings', [$this, 'handle_settings_add_tracking_hook'], 10, 2);

		// Email subscription popup hooks
		add_action('admin_notices', [$this, 'maybe_show_email_subscription_popup']);
		add_action('wp_ajax_authyo_cf7_submit_email_subscription', [$this, 'handle_email_subscription']);
		add_action('wp_ajax_authyo_cf7_dismiss_email_subscription', [$this, 'handle_email_subscription_dismiss']);

		// Hook registration complete
	}

	/**
	 * Handle the update_option hook for settings save tracking
	 */
	public function handle_settings_save_tracking_hook($old_value, $value, $option)
	{
		// Check if we have the unencrypted value from sanitize callback
		$unencrypted_value = get_transient('authyo_cf7_trigger_tracking');
		if ($unencrypted_value !== false) {
			delete_transient('authyo_cf7_trigger_tracking');
			$value = $unencrypted_value; // Use unencrypted value which has the real app_id
		}

		// Send tracking whenever settings are saved (non-blocking, won't delay redirect)
		// Pass the value that was just saved so we can decrypt app_id from it
		$this->send_settings_save_to_api($value);
	}

	/**
	 * Handle the add_option hook for settings save tracking (first time save)
	 */
	public function handle_settings_add_tracking_hook($option, $value)
	{
		// Check if we have the unencrypted value from sanitize callback
		$unencrypted_value = get_transient('authyo_cf7_trigger_tracking');
		if ($unencrypted_value !== false) {
			delete_transient('authyo_cf7_trigger_tracking');
			$value = $unencrypted_value; // Use unencrypted value which has the real app_id
		}

		// Send tracking when settings are added for the first time
		$this->send_settings_save_to_api($value);
	}

	/**
	 * Enqueue scripts and styles for deactivation popup
	 */
	public function enqueue_scripts($hook)
	{
		// Load deactivation popup scripts on plugins page
		if ($hook === 'plugins.php') {
			$this->enqueue_deactivation_scripts();
		}

		// Load email subscription popup scripts on plugin settings page
		if ($hook === 'toplevel_page_authyo-cf7') {
			$this->enqueue_email_subscription_scripts();
		}
	}

	/**
	 * Enqueue scripts and styles for deactivation popup (plugins page)
	 */
	private function enqueue_deactivation_scripts()
	{

		wp_enqueue_style(
			'authyo-cf7-deactivation',
			AUTHYO_CF7_URL . 'assets/css/deactivation.css',
			[],
			AUTHYO_CF7_VERSION
		);

		wp_enqueue_script(
			'authyo-cf7-deactivation',
			AUTHYO_CF7_URL . 'assets/js/deactivation.js',
			['jquery'],
			AUTHYO_CF7_VERSION,
			true
		);

		// Get settings to pass app_id to JavaScript
		$settings = function_exists('authyo_cf7_get_settings') ? authyo_cf7_get_settings() : [];
		$app_id = $settings['app_id'] ?? '';

		// Get plugin basename for JavaScript
		$plugin_basename = plugin_basename(AUTHYO_CF7_FILE);

		// Localize script with necessary data
		wp_localize_script('authyo-cf7-deactivation', 'AUTHYO_CF7_DEACTIVATION', [
			'ajax_url' => admin_url('admin-ajax.php'),
			'rest_url' => rest_url('authyo-cf7/v1/deactivation-feedback'),
			'rest_nonce' => wp_create_nonce('wp_rest'),
			'nonce' => wp_create_nonce('authyo_cf7_deactivation_feedback'),
			'plugin_slug' => self::PLUGIN_SLUG,
			'plugin_basename' => $plugin_basename,
			'plugin_version' => AUTHYO_CF7_VERSION,
			'cf7_version' => defined('WPCF7_VERSION') ? WPCF7_VERSION : '0.0.0',
			'i18n' => [
				'title' => __('Quick Feedback', 'authyo-otp-for-contact-form-7'),
				'question' => __('Would you mind sharing why you are deactivating the Authyo OTP for Contact Form 7 plugin?', 'authyo-otp-for-contact-form-7'),
				'reason_temporary' => __('This is temporary — I will re-enable it later.', 'authyo-otp-for-contact-form-7'),
				'reason_complicated' => __('It is too complicated to use.', 'authyo-otp-for-contact-form-7'),
				'reason_alternative' => __('I found a better alternative.', 'authyo-otp-for-contact-form-7'),
				'reason_other' => __('Other (please share below)', 'authyo-otp-for-contact-form-7'),
				'other_placeholder' => __('Please share your feedback...', 'authyo-otp-for-contact-form-7'),
				'contact_placeholder' => __('Email or Phone (Optional)', 'authyo-otp-for-contact-form-7'),
				'contact_label' => __("If you don't mind, you can share your contact information so we can get in touch with you for better support", 'authyo-otp-for-contact-form-7'),
				'skip' => __('Skip', 'authyo-otp-for-contact-form-7'),
				'submit' => __('Submit & Deactivate', 'authyo-otp-for-contact-form-7'),
				'submitting' => __('Submitting...', 'authyo-otp-for-contact-form-7'),
				'thank_you' => __('Thank you for your feedback!', 'authyo-otp-for-contact-form-7'),
			],
		]);
	}

	/**
	 * Enqueue scripts and styles for email subscription popup (settings page)
	 */
	private function enqueue_email_subscription_scripts()
	{
		wp_enqueue_style(
			'authyo-cf7-email-subscription',
			AUTHYO_CF7_URL . 'assets/css/email-subscription.css',
			[],
			AUTHYO_CF7_VERSION
		);

		wp_enqueue_script(
			'authyo-cf7-email-subscription',
			AUTHYO_CF7_URL . 'assets/js/email-subscription.js',
			['jquery'],
			AUTHYO_CF7_VERSION,
			true
		);

		// Localize script with necessary data
		wp_localize_script('authyo-cf7-email-subscription', 'AUTHYO_CF7_EMAIL_SUBSCRIPTION', [
			'ajax_url' => admin_url('admin-ajax.php'),
			'nonce' => wp_create_nonce('authyo_cf7_email_subscription'),
			'plugin_slug' => self::PLUGIN_SLUG,
			'plugin_version' => AUTHYO_CF7_VERSION,
			'i18n' => [
				'submitting' => __('Submitting...', 'authyo-otp-for-contact-form-7'),
			],
		]);
	}

	/**
	 * Register REST API endpoint for feedback submission
	 */
	public function register_rest_endpoint()
	{
		register_rest_route('authyo-cf7/v1', '/deactivation-feedback', [
			'methods' => 'POST',
			'callback' => [$this, 'handle_feedback_submission_rest'],
			'permission_callback' => [$this, 'verify_permission'],
		]);

		// Register REST API endpoint for settings save tracking
		register_rest_route('authyo-cf7/v1', '/settings-save-tracking', [
			'methods' => 'POST',
			'callback' => [$this, 'handle_settings_save_tracking'],
			'permission_callback' => [$this, 'verify_permission'],
		]);
	}

	/**
	 * Verify permission for REST endpoint
	 */
	public function verify_permission()
	{
		// Check nonce
		$nonce = isset($_SERVER['HTTP_X_WP_NONCE']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_X_WP_NONCE'])) : '';
		if (!wp_verify_nonce($nonce, 'wp_rest')) {
			return false;
		}

		// User must be able to manage plugins
		return current_user_can('activate_plugins');
	}

	/**
	 * Handle feedback submission via AJAX
	 */
	public function handle_feedback_submission()
	{
		// Verify nonce
		check_ajax_referer('authyo_cf7_deactivation_feedback', 'nonce');

		// Check user capability
		if (!current_user_can('activate_plugins')) {
			wp_send_json_error(['message' => __('Permission denied.', 'authyo-otp-for-contact-form-7')]);
		}

		$reason = isset($_POST['reason']) ? sanitize_text_field(wp_unslash($_POST['reason'])) : 'skipped';
		$details = isset($_POST['details']) ? sanitize_textarea_field(wp_unslash($_POST['details'])) : '';
		$contact_info = isset($_POST['contact_info']) ? sanitize_text_field(wp_unslash($_POST['contact_info'])) : '';

		// Send to feedback API
		$result = $this->send_feedback_to_api($reason, $details, $contact_info);

		if (is_wp_error($result)) {
			// Even if API call fails, we should allow deactivation
			wp_send_json_success([
				'message' => __('Feedback received. Thank you!', 'authyo-otp-for-contact-form-7'),
				'api_error' => $result->get_error_message(),
			]);
		} else {
			wp_send_json_success([
				'message' => __('Thank you for your feedback!', 'authyo-otp-for-contact-form-7'),
			]);
		}
	}

	/**
	 * Handle feedback submission via REST API
	 */
	public function handle_feedback_submission_rest(WP_REST_Request $request)
	{
		$params = $request->get_params();

		$reason = isset($params['reason']) ? sanitize_text_field($params['reason']) : 'skipped';
		$details = isset($params['details']) ? sanitize_textarea_field($params['details']) : '';
		$contact_info = isset($params['contact_info']) ? sanitize_text_field($params['contact_info']) : '';

		// Send to feedback API
		$result = $this->send_feedback_to_api($reason, $details, $contact_info);

		if (is_wp_error($result)) {
			return new WP_Error(
				'feedback_api_error',
				__('Failed to submit feedback to API, but deactivation can proceed.', 'authyo-otp-for-contact-form-7'),
				['status' => 200, 'api_error' => $result->get_error_message()]
			);
		}

		return new WP_REST_Response([
			'success' => true,
			'message' => __('Thank you for your feedback!', 'authyo-otp-for-contact-form-7'),
		], 200);
	}

	/**
	 * Handle settings save tracking via REST API
	 */
	public function handle_settings_save_tracking(WP_REST_Request $request)
	{
		// Send to tracking API
		$result = $this->send_settings_save_to_api();

		if (is_wp_error($result)) {
			return new WP_Error(
				'settings_tracking_api_error',
				__('Failed to submit settings tracking to API.', 'authyo-otp-for-contact-form-7'),
				['status' => 200, 'api_error' => $result->get_error_message()]
			);
		}

		return new WP_REST_Response([
			'success' => true,
			'message' => __('Settings tracking submitted.', 'authyo-otp-for-contact-form-7'),
		], 200);
	}

	/**
	 * Send settings save tracking data to the feedback API
	 * Made public so it can be called from the update_option hook
	 * 
	 * @param array|null $saved_value Optional. The settings value that was just saved (encrypted)
	 */
	public function send_settings_save_to_api($saved_value = null)
	{
		// First, try to get app_id from the saved value (which is encrypted)
		$app_id = '';
		if (!empty($saved_value) && is_array($saved_value) && isset($saved_value['app_id']) && class_exists('CF7_Authyo_Security')) {
			$app_id = CF7_Authyo_Security::decrypt($saved_value['app_id']);
		}

		// If we don't have app_id yet, try getting from settings helper functions
		if (empty($app_id)) {
			$settings = function_exists('authyo_cf7_get_settings') ? authyo_cf7_get_settings() : [];
			if (empty($settings) && function_exists('cf7_authyo_get_settings')) {
				$settings = cf7_authyo_get_settings();
			}

			// Get app_id - check both 'app_id' and 'api_key' keys for compatibility
			$app_id = $settings['app_id'] ?? '';
			if (empty($app_id) && isset($settings['api_key'])) {
				$app_id = $settings['api_key'];
			}
		}

		// Also try getting directly from option as fallback
		if (empty($app_id)) {
			$opt = get_option('authyo_cf7_settings', null);
			if ($opt === null) {
				$opt = get_option('cf7_authyo_settings', []);
			}
			if (isset($opt['app_id']) && class_exists('CF7_Authyo_Security')) {
				$app_id = CF7_Authyo_Security::decrypt($opt['app_id']);
			}
		}

		// Get current page URL - try multiple methods to get the settings page URL
		$pageurl = '';
		if (is_admin()) {
			// Try to get the referrer first (the settings page that was just saved)
			if (!empty($_SERVER['HTTP_REFERER'])) {
				$pageurl = esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER']));
			} else {
				// Fallback to constructing from current request
				$pageurl = admin_url('admin.php?page=authyo-cf7');
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter for tracking
				if (!empty($_GET['tab'])) {
					// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter for tracking
					$pageurl .= '&tab=' . urlencode(sanitize_text_field(wp_unslash($_GET['tab'])));
				}
				// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only URL parameter for tracking
				if (!empty($_GET['settings-updated'])) {
					$pageurl .= '&settings-updated=true';
				}
			}
		} else {
			$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
			$pageurl = home_url(esc_url_raw($request_uri));
		}

		// Prepare payload - same structure as deactivation feedback but with different subject
		$payload = [
			'subject' => 'CF7_Plugin_Activation',
			'api_key' => $app_id ?: '',
			'data' => [
				'plugin' => self::PLUGIN_SLUG,
				'version' => AUTHYO_CF7_VERSION,
				'timestamp' => gmdate('c'),
				'pageurl' => $pageurl,
				'plugin-category' => 'authyo-cf7',
			],
		];

		// Send to feedback API with shorter timeout for better performance
		// Use blocking=false to make it fire-and-forget (non-blocking)
		// Use POST method to send plugin activation tracking data
		$args = [
			'method' => 'POST', // Explicitly use POST method for webhook
			'headers' => [
				'Content-Type' => 'application/json',
				'Accept' => 'application/json',
			],
			'body' => wp_json_encode($payload),
			'timeout' => 5, // Reduced from 15 to 5 seconds
			'blocking' => false, // Non-blocking request - fire and forget
			'redirection' => 0,
		];

		// Make non-blocking POST request - this will return immediately
		wp_remote_request(self::FEEDBACK_API_URL, $args);

		// Since it's non-blocking, we always return success to not delay settings save
		// The API call will complete in the background
		return true;
	}

	/**
	 * Send feedback data to the feedback API
	 */
	private function send_feedback_to_api($reason, $details = '', $contact_info = '')
	{
		// Get app_id from settings - try multiple methods to ensure we get it
		$settings = function_exists('authyo_cf7_get_settings') ? authyo_cf7_get_settings() : [];
		if (empty($settings) && function_exists('cf7_authyo_get_settings')) {
			$settings = cf7_authyo_get_settings();
		}

		// Get app_id - check both 'app_id' and 'api_key' keys for compatibility
		$app_id = $settings['app_id'] ?? '';
		if (empty($app_id) && isset($settings['api_key'])) {
			$app_id = $settings['api_key'];
		}

		// Also try getting directly from option as fallback
		if (empty($app_id)) {
			$opt = get_option('authyo_cf7_settings', null);
			if ($opt === null) {
				$opt = get_option('cf7_authyo_settings', []);
			}
			if (isset($opt['app_id']) && class_exists('CF7_Authyo_Security')) {
				$app_id = CF7_Authyo_Security::decrypt($opt['app_id']);
			}
		}

		// Get current page URL
		$pageurl = '';
		if (is_admin()) {
			$php_self = isset($_SERVER['PHP_SELF']) ? sanitize_text_field(wp_unslash($_SERVER['PHP_SELF'])) : '';
			$pageurl = admin_url(basename(esc_url_raw($php_self)));
			if (!empty($_SERVER['QUERY_STRING'])) {
				$query_string = sanitize_text_field(wp_unslash($_SERVER['QUERY_STRING']));
				$pageurl .= '?' . esc_url_raw($query_string);
			}
		} else {
			$request_uri = isset($_SERVER['REQUEST_URI']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
			$pageurl = home_url(esc_url_raw($request_uri));
		}

		// Prepare payload
		$payload = [
			'subject' => 'CG7_Plugin_Deactivation_Popup',
			'api_key' => $app_id ?: '',
			'data' => [
				'reason' => $reason,
				'details' => $details,
				'contact_info' => $contact_info,
				'plugin' => self::PLUGIN_SLUG,
				'version' => AUTHYO_CF7_VERSION,
				'timestamp' => gmdate('c'),
				'pageurl' => $pageurl,
			],
		];

		// Send to feedback API with shorter timeout for better performance
		// Use blocking=false to make it fire-and-forget (non-blocking)
		$args = [
			'method' => 'POST',
			'headers' => [
				'Content-Type' => 'application/json',
				'Accept' => 'application/json',
			],
			'body' => wp_json_encode($payload),
			'timeout' => 5, // Reduced from 15 to 5 seconds
			'blocking' => false, // Non-blocking request - fire and forget
			'redirection' => 0,
		];

		// Make non-blocking request - this will return immediately
		$response = wp_remote_request(self::FEEDBACK_API_URL, $args);

		// Since it's non-blocking, we always return success to not delay deactivation
		// The API call will complete in the background
		return true;
	}

	/**
	 * Check if email subscription popup should be shown and render it
	 */
	public function maybe_show_email_subscription_popup()
	{
		// Only show on plugin settings page
		$screen = get_current_screen();
		if (!$screen || $screen->id !== 'toplevel_page_authyo-cf7') {
			return;
		}

		// Check if popup has been dismissed or subscription completed
		$dismissed = get_option('authyo_cf7_email_subscription_dismissed', false);
		$subscribed = get_option('authyo_cf7_email_subscription_completed', false);

		if ($dismissed || $subscribed) {
			return;
		}

		// Check if activation flag is set (popup should show after activation)
		$show_popup = get_transient('authyo_cf7_show_email_subscription');
		if (!$show_popup) {
			return;
		}

		// Clear the transient so popup only shows once
		delete_transient('authyo_cf7_show_email_subscription');

		// Render the popup HTML
		$this->render_email_subscription_popup();
	}

	/**
	 * Render email subscription popup HTML
	 */
	private function render_email_subscription_popup()
	{
		?>
		<div id="authyo-cf7-email-subscription-popup" class="authyo-cf7-email-subscription-popup" style="display: none;">
			<div class="authyo-cf7-email-subscription-overlay"></div>
			<div class="authyo-cf7-email-subscription-content">
				<button type="button" class="authyo-cf7-email-subscription-close"
					aria-label="<?php esc_attr_e('Close', 'authyo-otp-for-contact-form-7'); ?>">
					<span class="dashicons dashicons-no-alt"></span>
				</button>
				<div class="authyo-cf7-email-subscription-header">
					<h2><?php esc_html_e('Stay Updated with Authyo', 'authyo-otp-for-contact-form-7'); ?></h2>
				</div>
				<div class="authyo-cf7-email-subscription-body">
					<p class="authyo-cf7-email-subscription-description">
						<?php esc_html_e('Optional: Enter your email to receive important updates, security notices, and new features related to Authyo plugins. We\'ll never spam you.', 'authyo-otp-for-contact-form-7'); ?>
					</p>
					<form id="authyo-cf7-email-subscription-form">
						<div class="authyo-cf7-email-subscription-field">
							<input type="email" id="authyo-cf7-email-subscription-input" name="email"
								placeholder="<?php esc_attr_e('Enter your email address', 'authyo-otp-for-contact-form-7'); ?>"
								value="" required />
							<span class="authyo-cf7-email-subscription-error" id="authyo-cf7-email-subscription-error"
								style="display: none;"></span>
						</div>
						<div class="authyo-cf7-email-subscription-actions">
							<button type="button" class="authyo-cf7-email-subscription-skip button">
								<?php esc_html_e('Skip for now', 'authyo-otp-for-contact-form-7'); ?>
							</button>
							<button type="submit" class="authyo-cf7-email-subscription-submit button button-primary">
								<?php esc_html_e('Subscribe for updates', 'authyo-otp-for-contact-form-7'); ?>
							</button>
						</div>
					</form>
					<p class="authyo-cf7-email-subscription-footer">
						<?php esc_html_e('Unsubscribe anytime. Privacy policy applies.', 'authyo-otp-for-contact-form-7'); ?>
					</p>
					<div class="authyo-cf7-email-subscription-success" id="authyo-cf7-email-subscription-success"
						style="display: none;">
						<p><?php esc_html_e('Thank you for subscribing!', 'authyo-otp-for-contact-form-7'); ?></p>
					</div>
				</div>
			</div>
		</div>
		<?php
	}

	/**
	 * Handle AJAX request for email subscription submission
	 */
	public function handle_email_subscription()
	{
		// Verify nonce
		check_ajax_referer('authyo_cf7_email_subscription', 'nonce');

		// Check user capability
		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => __('Permission denied.', 'authyo-otp-for-contact-form-7')]);
		}

		// Get and validate email
		$email = isset($_POST['email']) ? sanitize_email(wp_unslash($_POST['email'])) : '';

		if (empty($email) || !is_email($email)) {
			wp_send_json_error(['message' => __('Please enter a valid email address.', 'authyo-otp-for-contact-form-7')]);
		}

		// Send to webhook API (non-blocking, silent failure)
		$this->send_email_subscription_to_api($email);

		// Mark subscription as completed
		update_option('authyo_cf7_email_subscription_completed', true);

		wp_send_json_success([
			'message' => __('Thank you for subscribing!', 'authyo-otp-for-contact-form-7'),
		]);
	}

	/**
	 * Handle AJAX request for email subscription dismissal
	 */
	public function handle_email_subscription_dismiss()
	{
		// Verify nonce
		check_ajax_referer('authyo_cf7_email_subscription', 'nonce');

		// Check user capability
		if (!current_user_can('manage_options')) {
			wp_send_json_error(['message' => __('Permission denied.', 'authyo-otp-for-contact-form-7')]);
		}

		// Mark popup as dismissed
		update_option('authyo_cf7_email_subscription_dismissed', true);

		wp_send_json_success();
	}

	/**
	 * Send email subscription data to the webhook API
	 * Reuses the same webhook URL as deactivation feedback
	 * 
	 * @param string $email User's email address
	 */
	private function send_email_subscription_to_api($email)
	{
		// Get app_id from settings (same as deactivation feedback)
		$settings = function_exists('authyo_cf7_get_settings') ? authyo_cf7_get_settings() : [];
		if (empty($settings) && function_exists('cf7_authyo_get_settings')) {
			$settings = cf7_authyo_get_settings();
		}

		// Get app_id - check both 'app_id' and 'api_key' keys for compatibility
		$app_id = $settings['app_id'] ?? '';
		if (empty($app_id) && isset($settings['api_key'])) {
			$app_id = $settings['api_key'];
		}

		// Also try getting directly from option as fallback
		if (empty($app_id)) {
			$opt = get_option('authyo_cf7_settings', null);
			if ($opt === null) {
				$opt = get_option('cf7_authyo_settings', []);
			}
			if (isset($opt['app_id']) && class_exists('CF7_Authyo_Security')) {
				$app_id = CF7_Authyo_Security::decrypt($opt['app_id']);
			}
		}

		// Prepare payload according to requirements
		$payload = [
			'subject' => 'email_subscription',
			'api_key' => $app_id ?: '',
			'data' => [
				'event_type' => 'email_subscription',
				'email' => $email,
				'site_url' => home_url(),
				'plugin_slug' => self::PLUGIN_SLUG,
				'plugin_version' => AUTHYO_CF7_VERSION,
				'wp_version' => get_bloginfo('version'),
				'php_version' => PHP_VERSION,
				'timestamp' => gmdate('c'),
			],
		];

		// Send to webhook API with non-blocking request (fire and forget)
		$args = [
			'method' => 'POST',
			'headers' => [
				'Content-Type' => 'application/json',
				'Accept' => 'application/json',
			],
			'body' => wp_json_encode($payload),
			'timeout' => 5,
			'blocking' => false, // Non-blocking request - fire and forget
			'redirection' => 0,
		];

		// Make non-blocking POST request - this will return immediately
		// Silently fail if API call fails (no admin errors, no notices)
		wp_remote_request(self::FEEDBACK_API_URL, $args);

		// Always return true since we're using non-blocking requests
		return true;
	}
}