<?php
/**
 * Method Selector Class
 * 
 * Handles the UI and logic for allowing visitors to choose their preferred OTP method
 * 
 * @package Authyo_OTP_CF7
 * @since 1.0.11
 */

if (!defined('ABSPATH'))
	exit;

class CF7_Authyo_Method_Selector
{

	/**
	 * Get enabled phone methods based on admin settings
	 * 
	 * @param array $settings Plugin settings
	 * @return array Array of enabled phone methods
	 */
	public static function get_enabled_phone_methods($settings = null)
	{
		if ($settings === null) {
			$settings = cf7_authyo_get_settings();
		}

		$enabled_methods = [];
		$channels = $settings['channels'] ?? [];

		// Check which phone methods are enabled
		if (!empty($channels['sms'])) {
			$enabled_methods[] = 'sms';
		}
		if (!empty($channels['whatsapp'])) {
			$enabled_methods[] = 'whatsapp';
		}
		if (!empty($channels['voicecall'])) {
			$enabled_methods[] = 'voicecall';
		}

		// If no methods enabled, default to SMS
		if (empty($enabled_methods)) {
			$enabled_methods[] = 'sms';
		}

		return $enabled_methods;
	}

	/**
	 * Check if visitor method choice is enabled
	 * 
	 * @param array $settings Plugin settings
	 * @return bool True if enabled, false otherwise
	 */
	public static function is_visitor_choice_enabled($settings = null)
	{
		if ($settings === null) {
			$settings = cf7_authyo_get_settings();
		}

		return !empty($settings['defaults']['allow_visitor_method_choice']);
	}

	/**
	 * Render method selector UI
	 * 
	 * @param array $enabled_methods Array of enabled method keys
	 * @param string $primary_method Primary method (for highlighting)
	 * @return string HTML for method selector
	 */
	public static function render_method_selector($enabled_methods, $primary_method = 'sms', $can_skip = false)
	{
		if (empty($enabled_methods)) {
			return '';
		}

		// If only one method is enabled, don't show selector
		if (count($enabled_methods) === 1) {
			return '';
		}

		$method_labels = [
			'sms' => __('SMS', 'authyo-otp-for-contact-form-7'),
			'whatsapp' => __('WhatsApp', 'authyo-otp-for-contact-form-7'),
			'voicecall' => __('Voice Call', 'authyo-otp-for-contact-form-7'),
		];

		$method_icons = [
			'sms' => 'email-alt',
			'whatsapp' => 'whatsapp',
			'voicecall' => 'phone',
		];

		ob_start();
		?>
		<div class="cf7-authyo-method-selector" style="display:none;" aria-live="polite">
			<p class="cf7-authyo-method-selector-message">
				<?php esc_html_e('Choose your preferred OTP delivery method:', 'authyo-otp-for-contact-form-7'); ?>
			</p>
			<div class="cf7-authyo-method-selector-buttons">
				<?php foreach ($enabled_methods as $method): ?>
					<button type="button" class="cf7-authyo-method-selector-btn button"
						data-method="<?php echo esc_attr($method); ?>" <?php echo ($method === $primary_method) ? 'data-primary="true"' : ''; ?>>
						<span class="dashicons dashicons-<?php echo esc_attr($method_icons[$method] ?? 'email-alt'); ?>"></span>
						<?php echo esc_html($method_labels[$method] ?? ucfirst($method)); ?>
					</button>
				<?php endforeach; ?>
				<?php if ( $can_skip ) : ?>
					<button type="button" class="cf7-authyo-skip button"
							style="background: red; color: white; border-color: red;">
						<?php esc_html_e( 'Skip Verification', 'authyo-otp-for-contact-form-7' ); ?>
					</button>
				<?php endif; ?>
			</div>
		</div>
		<?php
		return ob_get_clean();
	}

	/**
	 * Get method display name
	 * 
	 * @param string $method Method key
	 * @return string Display name
	 */
	public static function get_method_label($method)
	{
		$labels = [
			'sms' => __('SMS', 'authyo-otp-for-contact-form-7'),
			'whatsapp' => __('WhatsApp', 'authyo-otp-for-contact-form-7'),
			'voicecall' => __('Voice Call', 'authyo-otp-for-contact-form-7'),
		];

		return $labels[$method] ?? ucfirst($method);
	}
}

