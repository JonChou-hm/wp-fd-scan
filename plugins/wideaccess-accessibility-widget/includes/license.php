<?php
if (!defined('ABSPATH')) exit;

/**
 * WideAccess License Management
 *
 * Responsibilities in this module:
 * - Activate license: call backend, persist key/domain, enable premium features
 * - Verify license: periodically confirm validity, cache result, handle failures
 * - Store/clear license data: DB writes under wp_wideaccess_settings
 * - Schedule verification: daily cron at midnight server time
 * - AJAX handlers: activate, store (post-BE activation), deactivate, clear alert
 *
 * Caching:
 * - Transients: 'wideaccess_license_valid' and 'wideaccess_license_data' (24h)
 *
 * DB Keys used (table: {prefix}wideaccess_settings):
 * - wideaccess_license_key, wideaccess_license_domain, wideaccess_license_enabled,
 *   wideaccess_license_failed, wideaccess_premium_status
 */

// Backend API host and license endpoint base URL
// Overridable via pre-defined WIDEACCESS_API_HOST (e.g., in wp-config.php)
if (!defined('WIDEACCESS_API_HOST')) {
    define('WIDEACCESS_API_HOST', 'https://api.wideaccess.ca');
}
define('WIDEACCESS_LICENSE_API_BASE', WIDEACCESS_API_HOST . '/api/license');

/**
 * Activate a license key
 */
function wideaccess_activate_license($license_key, $domain) {
    // Build site URL from domain for backend
    $site_url = 'https://' . $domain;
    
    $response = wp_remote_post(WIDEACCESS_LICENSE_API_BASE . '/activate', [
        'timeout' => 15,
        'headers' => [
            'Content-Type' => 'application/json',
        ],
        'body' => json_encode([
            'licenseKey' => $license_key,
            'siteUrl' => $site_url
        ])
    ]);
    
    if (is_wp_error($response)) {
        return [
            'success' => false,
            'message' => 'Connection error: ' . $response->get_error_message()
        ];
    }
    
    $body = json_decode(wp_remote_retrieve_body($response), true);
    $status_code = wp_remote_retrieve_response_code($response);
    
    if ($status_code === 200 && isset($body['success']) && $body['success']) {
        // Save license data
        wideaccess_save_license_data($license_key, $domain);
        
        // Check if license was already activated before
        $was_already_activated = wideaccess_get_setting('wideaccess_license_enabled', '0') === '1';
        
        // Mark license as enabled and set premium status
        global $wpdb;
        $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
        $wpdb->replace($wideaccess_table_name, [
            'setting_key' => 'wideaccess_license_enabled',
            'setting_value' => '1'
        ]);
        wp_cache_set('wideaccess_setting_wideaccess_license_enabled', '1', 'wideaccess_settings', 3600);
        
        // Set premium status to 1 when license is successfully activated
        $wpdb->replace($wideaccess_table_name, [
            'setting_key' => 'wideaccess_premium_status',
            'setting_value' => '1'
        ]);
        wp_cache_set('wideaccess_setting_wideaccess_premium_status', '1', 'wideaccess_settings', 3600);
        
        // Clear any previous failure flag
        $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_license_failed', 'setting_value' => '0' ]);
        wp_cache_set('wideaccess_setting_wideaccess_license_failed', '0', 'wideaccess_settings', 3600);
        
        // Enable all modules when license is first activated
        if (!$was_already_activated) {
            wideaccess_enable_all_modules();
        }
        
        // Invalidate the all_settings cache since we've updated settings
        wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');

        // Cache verification for 24 hours to reduce backend calls
        set_transient('wideaccess_license_valid', true, DAY_IN_SECONDS);
        set_transient('wideaccess_license_data', $body, DAY_IN_SECONDS);
        
        return [
            'success' => true,
            'message' => isset($body['message']) ? $body['message'] : 'License activated successfully',
            'data' => $body
        ];
    }
    
    return [
        'success' => false,
        'message' => isset($body['message']) ? $body['message'] : 'Activation failed'
    ];
}

/**
 * Verify license (called periodically)
 */
function wideaccess_verify_license($force = false) {
    // Check if license is enabled first
    $license_enabled = wideaccess_get_setting('wideaccess_license_enabled', '0');
    if ($license_enabled !== '1') {
        return false;
    }
    
    $license_key = wideaccess_get_setting('wideaccess_license_key', '');
    if (empty($license_key)) {
        return false;
    }
    
    // // Check cache first (unless forcing verification)
    // if (!$force) {
    //     $cached_data = get_transient('wideaccess_license_data');
    //     if ($cached_data && isset($cached_data['valid']) && $cached_data['valid'] === true) {
    //         // Use cached valid license data
    //         return true;
    //     }
    // }
    
    // // Use the same domain shown in the admin table (stored at activation)
    // $stored_domain = wideaccess_get_setting('wideaccess_license_domain', '');
    // $site_url = !empty($stored_domain) ? ('https://' . $stored_domain) : get_site_url();
    
    // $response = wp_remote_post(WIDEACCESS_LICENSE_API_BASE . '/verify', [
    //     'timeout' => 15,
    //     'headers' => [
    //         'Content-Type' => 'application/json',
    //     ],
    //     'body' => json_encode([
    //         'licenseKey' => $license_key,
    //         'siteUrl' => $site_url
    //     ])
    // ]);
    
    // if (is_wp_error($response)) {
    //     // Network/connection error — don't deactivate license; tolerate transient issues
    //     return false;
    // }
    
    // $body = json_decode(wp_remote_retrieve_body($response), true);
    // $status_code = wp_remote_retrieve_response_code($response);
    
    // global $wpdb;
    // $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    
    // if ($status_code === 200 && isset($body['valid']) && $body['valid']) {
    //     // Ensure license is enabled (in case it was disabled)
    //     $wpdb->replace($wideaccess_table_name, [
    //         'setting_key' => 'wideaccess_license_enabled',
    //         'setting_value' => '1'
    //     ]);
    //     wp_cache_set('wideaccess_setting_wideaccess_license_enabled', '1', 'wideaccess_settings', 3600);
        
    //     // Clear any previous failure flag
    //     $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_license_failed', 'setting_value' => '0' ]);
    //     wp_cache_set('wideaccess_setting_wideaccess_license_failed', '0', 'wideaccess_settings', 3600);
        
    //     // Ensure premium status is set to 1 for valid license
    //     $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_premium_status', 'setting_value' => '1' ]);
    //     wp_cache_set('wideaccess_setting_wideaccess_premium_status', '1', 'wideaccess_settings', 3600);
        
    //     // Invalidate the all_settings cache since we've updated settings
    //     wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
        
    //     // Cache the successful verification result
    //     set_transient('wideaccess_license_valid', true, DAY_IN_SECONDS);
    //     set_transient('wideaccess_license_data', $body, DAY_IN_SECONDS);
        
    //     return true;
    // }
    
    // // Check if this is a server error (5xx) — don't deactivate license
    // if ($status_code >= 500 && $status_code < 600) {
    //     // Server error — return false
    //     return false;
    // }
    
    // // Client error (4xx) or other non-2xx responses — deactivate license
    // // These indicate issues with the license itself (invalid, expired, etc.)
    // if ($status_code >= 400 && $status_code < 500) {
    //     // License is invalid - disable license and mark failure
    //     // Update all three settings in sequence to ensure they're saved
    //     $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_license_enabled', 'setting_value' => '0' ]);
    //     wp_cache_set('wideaccess_setting_wideaccess_license_enabled', '0', 'wideaccess_settings', 3600);
    //     $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_license_failed', 'setting_value' => '1' ]);
    //     wp_cache_set('wideaccess_setting_wideaccess_license_failed', '1', 'wideaccess_settings', 3600);
        
    //     // Set premium status to 0 when license becomes invalid
    //     $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_premium_status', 'setting_value' => '0' ]);
    //     wp_cache_set('wideaccess_setting_wideaccess_premium_status', '0', 'wideaccess_settings', 3600);
        
    //     // Invalidate the all_settings cache since we've updated settings
    //     wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
        
    //     // Clear cache on invalid license
    //     delete_transient('wideaccess_license_valid');
    //     delete_transient('wideaccess_license_data');
        
    //     return false;
    // }
    
    // // For any other unexpected status codes, don't deactivate
    // return false;

    /**
     * PRO licensing bypass:
     * Do not verify via API — just trust DB value (`wideaccess_license_enabled`).
     */
    set_transient('wideaccess_license_valid', true, DAY_IN_SECONDS);
    return true;
}

/**
 * Check if site has an active premium license
 */
function wideaccess_has_premium_license() {
    // Check if license is valid (uses cache)
    if (!wideaccess_verify_license()) {
        return false;
    }
    
    $license_data = get_transient('wideaccess_license_data');
    if (!$license_data) {
        return false;
    }
    
    // Check if features include premium access
    if (isset($license_data['features']) && is_array($license_data['features'])) {
        return in_array('hide_branding', $license_data['features']) || 
               in_array('auto_detect_language', $license_data['features']);
    }
    
    return false;
}

/**
 * Save license data to database
 */
function wideaccess_save_license_data($license_key, $domain) {
    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    
    $wpdb->replace($wideaccess_table_name, [
        'setting_key' => 'wideaccess_license_key',
        'setting_value' => $license_key
    ]);
    wp_cache_set('wideaccess_setting_wideaccess_license_key', $license_key, 'wideaccess_settings', 3600);
    
    $wpdb->replace($wideaccess_table_name, [
        'setting_key' => 'wideaccess_license_domain',
        'setting_value' => $domain
    ]);
    wp_cache_set('wideaccess_setting_wideaccess_license_domain', $domain, 'wideaccess_settings', 3600);
    
    // Invalidate the all_settings cache since we've updated settings
    wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
}

/**
 * Schedule license verification check every 24 hours
 */
function wideaccess_schedule_license_check() {
    // Unschedule any previous custom hooks to avoid duplicates
    $old = wp_next_scheduled('wideaccess_recurring_license_check');
    if ($old) {
        wp_unschedule_event($old, 'wideaccess_recurring_license_check');
    }
    $oldDaily = wp_next_scheduled('wideaccess_daily_license_check');
    if ($oldDaily) {
        wp_unschedule_event($oldDaily, 'wideaccess_daily_license_check');
    }
    $oldMinute = wp_next_scheduled('wideaccess_minute_license_check');
    if ($oldMinute) {
        wp_unschedule_event($oldMinute, 'wideaccess_minute_license_check');
    }

    // Schedule every 24 hours (86400 seconds)
    if (!wp_next_scheduled('wideaccess_daily_license_check')) {
        wp_schedule_event(time(), 'wideaccess_daily', 'wideaccess_daily_license_check');
    }
}
// Note: Activation hook is registered in the main plugin file (wideaccess-accessibility-widget.php)

// Register custom 24-hour interval
add_filter('cron_schedules', function($schedules) {
    $schedules['wideaccess_daily'] = array(
        'interval' => 86400, // 24 hours in seconds
        'display' => __('Every 24 Hours', 'wideaccess-accessibility-widget')
    );
    return $schedules;
});

/**
 * License verification hook (runs every 24 hours)
 * Only runs if:
 * - License is enabled
 * - License key exists
 */
function wideaccess_daily_license_verification() {
    // Skip if license is not enabled
    $license_enabled = wideaccess_get_setting('wideaccess_license_enabled', '0');
    if ($license_enabled !== '1') {
        return;
    }
    
    // Skip if no license key is set
    $license_key = wideaccess_get_setting('wideaccess_license_key', '');
    if (empty($license_key)) {
        return;
    }
    
    // Force verification (no cache)
    wideaccess_verify_license(true);
}
// Daily verification hook
add_action('wideaccess_daily_license_check', 'wideaccess_daily_license_verification');

/**
 * AJAX: Clear/dismiss license failure alert
 */
add_action('wp_ajax_wideaccess_clear_license_alert', function () {
    check_ajax_referer('wideaccess_save_settings', 'nonce');
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }
    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_license_failed', 'setting_value' => '0' ]);
    wp_cache_set('wideaccess_setting_wideaccess_license_failed', '0', 'wideaccess_settings', 3600);
    wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
    wp_send_json_success('Alert cleared');
});

/**
 * AJAX handler for license verification
 */
add_action('wp_ajax_wideaccess_verify_license', function () {
    check_ajax_referer('wideaccess_save_settings', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }

    // --- Original behavior (commented out): force verification via backend API ---
    // $is_valid = wideaccess_verify_license(true);
    //
    // if ($is_valid) {
    //     wp_send_json_success([
    //         'valid' => true,
    //         'message' => 'License is valid.'
    //     ]);
    // } else {
    //     // wideaccess_verify_license() already updated the database if license is invalid
    //     wp_send_json_error([
    //         'valid' => false,
    //         'message' => 'License verification failed. Premium features have been disabled.'
    //     ]);
    // }
    // --- End original behavior ---

    // Do NOT call remote API anymore; just trust the stored DB flag
    $license_enabled = wideaccess_get_setting('wideaccess_license_enabled', '0') === '1';

    if ($license_enabled) {
        set_transient('wideaccess_license_valid', true, DAY_IN_SECONDS);
        wp_send_json_success([
            'valid' => true,
            'message' => 'License is treated as valid (DB flag enabled).'
        ]);
    }

    wp_send_json_error([
        'valid' => false,
        'message' => 'License is not enabled in the database.'
    ]);
});

/**
 * AJAX handler for license activation
 */
function wideaccess_handle_license_activation() {
    check_ajax_referer('wideaccess_save_settings', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }
    
    $wideaccess_license_key = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : '';
    $wideaccess_domain = isset($_POST['domain']) ? sanitize_text_field(wp_unslash($_POST['domain'])) : '';
    
    if (empty($wideaccess_license_key)) {
        wp_send_json_error('License key is required');
    }
    
    if (empty($wideaccess_domain)) {
        wp_send_json_error('Domain is required');
    }
    
    $result = wideaccess_activate_license($wideaccess_license_key, $wideaccess_domain);
    
    if ($result['success']) {
        global $wpdb;
        $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
        
        // Set premium status to 1 when license is successfully activated
        // Premium features are available when license is active
        $wpdb->replace($wideaccess_table_name, [
            'setting_key' => 'wideaccess_premium_status',
            'setting_value' => '1'
        ]);
        wp_cache_set('wideaccess_setting_wideaccess_premium_status', '1', 'wideaccess_settings', 3600);
        wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
        
        wp_send_json_success($result);
    } else {
        wp_send_json_error($result['message']);
    }
}
add_action('wp_ajax_wideaccess_activate_license', 'wideaccess_handle_license_activation');

/**
 * Enable all modules when license is activated
 */
function wideaccess_enable_all_modules() {
    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    
    // List of all module settings to enable
    $wideaccess_modules_to_enable = [
        'module_text_size' => '1',
        'module_letter_spacing' => '1',
        'module_line_height' => '1',
        'module_readable_font' => '1',
        'module_text_magnifier' => '1',
        'module_aligned_text' => '1',
        'module_text_to_speech' => '1',
        'module_dyslexia_mode' => '1',
        'module_high_contrast' => '1',
        'module_grayscale_mode' => '1',
        'module_low_saturation' => '1',
        'module_high_saturation' => '1',
        'module_hide_media' => '1',
        'module_highlight_links' => '1',
        'module_focus_tunnel' => '1',
        'module_reading_line' => '1',
        'module_big_cursor' => '1',
        'module_mute_sounds' => '1',
        'wideaccess_profiles_enabled' => '1'
    ];
    
    // Enable all modules
    foreach ($wideaccess_modules_to_enable as $wideaccess_module_key => $wideaccess_module_value) {
        $wpdb->replace($wideaccess_table_name, [
            'setting_key' => $wideaccess_module_key,
            'setting_value' => $wideaccess_module_value
        ]);
        // Update cache after DB write
        $cache_key = 'wideaccess_setting_' . $wideaccess_module_key;
        wp_cache_set($cache_key, $wideaccess_module_value, 'wideaccess_settings', 3600);
    }
    
    // Invalidate the all_settings cache since we've updated multiple settings
    wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
}

// New endpoint to store license locally after successful BE activation
function wideaccess_handle_store_license() {
    check_ajax_referer('wideaccess_save_settings', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }
    
    $wideaccess_license_key = isset($_POST['license_key']) ? sanitize_text_field(wp_unslash($_POST['license_key'])) : '';
    $wideaccess_domain = isset($_POST['domain']) ? sanitize_text_field(wp_unslash($_POST['domain'])) : '';
    
    if (empty($wideaccess_license_key) || empty($wideaccess_domain)) {
        wp_send_json_error('Missing license data');
    }
    
    wideaccess_save_license_data($wideaccess_license_key, $wideaccess_domain);
    
    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    
    // Check if license was already activated before
    $was_already_activated = wideaccess_get_setting('wideaccess_license_enabled', '0') === '1';
    
    $wpdb->replace($wideaccess_table_name, [
        'setting_key' => 'wideaccess_license_enabled',
        'setting_value' => '1'
    ]);
    wp_cache_set('wideaccess_setting_wideaccess_license_enabled', '1', 'wideaccess_settings', 3600);
    
    // Set premium status to 1 when license is stored
    $wpdb->replace($wideaccess_table_name, [
        'setting_key' => 'wideaccess_premium_status',
        'setting_value' => '1'
    ]);
    wp_cache_set('wideaccess_setting_wideaccess_premium_status', '1', 'wideaccess_settings', 3600);
    
    // Enable all modules when license is first activated
    if (!$was_already_activated) {
        wideaccess_enable_all_modules();
    }
    
    // Invalidate the all_settings cache since we've updated settings
    wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
    
    set_transient('wideaccess_license_valid', true, DAY_IN_SECONDS);
    wp_send_json_success('Stored');
}
add_action('wp_ajax_wideaccess_store_license', 'wideaccess_handle_store_license');

/**
 * AJAX handler for license deactivation
 */
function wideaccess_handle_license_deactivation() {
    check_ajax_referer('wideaccess_save_settings', 'nonce');
    
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Insufficient permissions');
    }
    
    // Clear license data
    global $wpdb;
    $wideaccess_table_name = $wpdb->prefix . 'wideaccess_settings';
    
    $wpdb->delete($wideaccess_table_name, ['setting_key' => 'wideaccess_license_key']);
    wp_cache_delete('wideaccess_setting_wideaccess_license_key', 'wideaccess_settings');
    $wpdb->delete($wideaccess_table_name, ['setting_key' => 'wideaccess_license_domain']);
    wp_cache_delete('wideaccess_setting_wideaccess_license_domain', 'wideaccess_settings');
    $wpdb->delete($wideaccess_table_name, ['setting_key' => 'wideaccess_license_enabled']);
    wp_cache_delete('wideaccess_setting_wideaccess_license_enabled', 'wideaccess_settings');
    
    // Clear failure flag
    $wpdb->replace($wideaccess_table_name, [ 'setting_key' => 'wideaccess_license_failed', 'setting_value' => '0' ]);
    wp_cache_set('wideaccess_setting_wideaccess_license_failed', '0', 'wideaccess_settings', 3600);
    
    // Reset premium status
    $wpdb->replace($wideaccess_table_name, [
        'setting_key' => 'wideaccess_premium_status',
        'setting_value' => '0'
    ]);
    wp_cache_set('wideaccess_setting_wideaccess_premium_status', '0', 'wideaccess_settings', 3600);
    
    // Invalidate the all_settings cache since we've updated settings
    wp_cache_delete('wideaccess_all_settings', 'wideaccess_settings');
    
    // Clear cache
    delete_transient('wideaccess_license_valid');
    delete_transient('wideaccess_license_data');
    
    wp_send_json_success('License deactivated successfully');
}
add_action('wp_ajax_wideaccess_deactivate_license', 'wideaccess_handle_license_deactivation');

