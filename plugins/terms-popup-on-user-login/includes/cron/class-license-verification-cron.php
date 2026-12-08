<?php

/**
 * License Verification Cron Job Handler
 * 
 * This class handles the weekly license verification cron job
 * for the Terms Popup on User Login plugin.
 */
class TPUL_License_Verification_Cron {

    /**
     * Cron hook name
     */
    const CRON_HOOK = 'tpul_weekly_system_check';

    /**
     * Constructor
     */
    public function __construct() {
        add_action('init', array($this, 'init_cron'));
        add_action(self::CRON_HOOK, array($this, 'system_check'));
    }

    /**
     * Initialize the cron job
     */
    public function init_cron() {
        // Only schedule if not already scheduled
        if (!wp_next_scheduled(self::CRON_HOOK)) {
            wp_schedule_event(time(), 'weekly', self::CRON_HOOK);
        }
    }

    /**
     * System check method - runs weekly
     * This method is called by the cron job
     */
    public function system_check() {
        // Check if local license is present - if so, skip system check
        $pluginsDirectoryPath = WP_PLUGIN_DIR;
        $licenseFilePath = $pluginsDirectoryPath . '/terms-popup-on-user-login/local-license/license.pem';
        $publicKeyPath = $pluginsDirectoryPath . '/terms-popup-on-user-login/local-license/public_key.pem';
        
        if (file_exists($licenseFilePath) && file_exists($publicKeyPath)) {
            // Local license present - skip system check
            error_log('TPUL: Weekly system check skipped - local license detected at ' . date('Y-m-d H:i:s'));
            return;
        }
        
        // Get the current license key
        $license_key_handler = new TPUL_LicenseKeyHandler(new TPUL_LicsenseKeyDataProvider());
        $license_key = $license_key_handler->get_license_key();
        
        if (empty($license_key)) {
            error_log('TPUL: No license key found for system check at ' . date('Y-m-d H:i:s'));
            return;
        }
        
        // Get consumer key and secret for authentication
        $data_provider = new TPUL_LicsenseKeyDataProvider();
        $consumer_key = $data_provider->get_consumer_key();
        $consumer_secret = $data_provider->get_consumer_secret();

        // Make API call to License Manager for WooCommerce with authentication
        $api_url = 'https://matyus.me/wp-json/lmfwc/v2/licenses/' . $license_key . '?consumer_key=' . $consumer_key . '&consumer_secret=' . $consumer_secret;
        
        $response = wp_remote_get($api_url, array(
            'timeout' => 30,
            'headers' => array(
                'User-Agent' => 'Terms-Popup-Plugin/1.0'
            )
        ));
        
        if (is_wp_error($response)) {
            error_log('TPUL: System check API call failed: ' . $response->get_error_message() . ' at ' . date('Y-m-d H:i:s'));
            return;
        }
        
        $response_code = wp_remote_retrieve_response_code($response);
        $response_body = wp_remote_retrieve_body($response);
        
        // Check if license is valid
        $is_valid = $this->is_license_still_valid($response_code, $response_body);
        
        if ($is_valid) {
            error_log('TPUL: License validation successful - license is valid');
        } else {
            error_log('TPUL: License validation failed');
            
            // Invalidate the license key in WordPress options
            $this->invalidate_license_key();
            
            // Notify admin about license invalidation
            $this->notify_admin_license_invalid();
        }
    }

    /**
     * Check if license is valid based on API response
     * 
     * @param int $response_code HTTP response code
     * @param string $response_body Response body
     * @return bool True if license is valid, false otherwise
     */
    private function is_license_still_valid($response_code, $response_body) {
        if ($response_code !== 200) {
            return false;
        }
        
        if (empty($response_body)) {
            return false;
        }
        
        $license_data = json_decode($response_body, true);
        
        // Check if JSON decoding failed (license removed or error)
        if (json_last_error() !== JSON_ERROR_NONE) {
            return false;
        }
        
        if (!$license_data || !isset($license_data['success'])) {
            return false;
        }
        
        if ($license_data['success'] !== true) {
            return false;
        }
        
        // Check if license has expired
        if (isset($license_data['data']['expiresAt'])) {
            $expires_at = $license_data['data']['expiresAt'];
            $current_time = date('Y-m-d H:i:s');
            
            if ($expires_at < $current_time) {
                return false; // License has expired
            }
        }
        
        return true;
    }

    /**
     * Invalidate the license key by clearing it from WordPress options
     */
    private function invalidate_license_key() {
        $data_provider = new TPUL_LicsenseKeyDataProvider();
        $options_bundle = $data_provider->get_name_for_options_licensekey_bundle();
        $license_key_name = $data_provider->get_name_for_license_key();
        $license_date_bundle = $data_provider->get_name_for_options_licensedate_bundle();
        $license_date_name = $data_provider->get_name_for_license_key_date();
        
        // Get current options
        $license_options = get_option($options_bundle, array());
        $license_date_options = get_option($license_date_bundle, array());
        
        // Clear the license key
        $license_options[$license_key_name] = '';
        $license_date_options[$license_date_name] = '';
        
        // Update the options
        update_option($options_bundle, $license_options);
        update_option($license_date_bundle, $license_date_options);
        
        error_log('TPUL: License key invalidated and cleared from WordPress options');
    }

    /**
     * Notify admin about license invalidation
     */
    private function notify_admin_license_invalid() {
        // Get admin email
        $admin_email = get_option('admin_email');
        
        if (empty($admin_email)) {
            error_log('TPUL: Could not send license invalidation notification - no admin email found');
            return;
        }
        
        // Email subject
        $subject = 'Terms Popup Plugin - License Invalidated';
        
        // Email message
        $message = "Hello,\n\n";
        $message .= "Your Terms Popup on User Login plugin license has expired.\n\n";
        $message .= "This could be due to:\n";
        $message .= "- Payment failed\n";
        $message .= "- License expired\n";
        $message .= "Please visit your WordPress admin panel and re-activate your license key to restore premium features.\n\n";
        $message .= "Plugin: Terms Popup on User Login\n";
        $message .= "Site: " . get_site_url() . "\n";
        $message .= "Date: " . date('Y-m-d H:i:s') . "\n\n";
        $message .= "Best regards,\n";
        $message .= "Terms Popup Plugin System";
        
        // Send email
        $headers = array('Content-Type: text/plain; charset=UTF-8');
        $sent = wp_mail($admin_email, $subject, $message, $headers);

        if ($sent) {
            error_log('TPUL: License invalidation notification sent to admin: ' . $admin_email);
        } else {
            error_log('TPUL: Failed to send license invalidation notification to admin: ' . $admin_email);
        }

        
        // Also add admin notice for next admin login
        $this->add_admin_notice();
    }

    /**
     * Add admin notice for license invalidation
     */
    private function add_admin_notice() {
        $notice_data = array(
            'type' => 'error',
            'message' => 'Your Terms Popup on User Login plugin license has been invalidated. Please re-activate your license key to restore premium features.',
            'dismissible' => true,
            'expires' => time() + (7 * DAY_IN_SECONDS) // Show for 7 days
        );
        
        // Store notice in WordPress options
        $notices = get_option('tpul_admin_notices', array());
        $notices[] = $notice_data;
        update_option('tpul_admin_notices', $notices);
        
        error_log('TPUL: Admin notice added for license invalidation');
    }

    /**
     * Clear the scheduled cron job
     */
    public function clear_cron() {
        wp_clear_scheduled_hook(self::CRON_HOOK);
    }

    /**
     * Get the next scheduled run time
     */
    public function get_next_run_time() {
        return wp_next_scheduled(self::CRON_HOOK);
    }

    /**
     * Check if the cron job is scheduled
     */
    public function is_scheduled() {
        return wp_next_scheduled(self::CRON_HOOK) !== false;
    }
} 