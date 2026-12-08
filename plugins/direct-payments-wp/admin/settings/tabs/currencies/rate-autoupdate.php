<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
/**
 * Auto-update exchange rates function
 * Runs once daily when digages_dp_exchange_rate_mode is set to 'auto-update'
 */
function digages_dp_auto_update_exchange_rates() {
    // Check if auto-update is enabled
    $exchange_rate_mode = get_option('digages_dp_exchange_rate_mode', 'manual');
    if ($exchange_rate_mode !== 'auto-update') {
        return false;
    }
    
    // Check if we've already run today
    $last_run = get_option('digages_dp_last_rate_update', 0);
    $current_time = current_time('timestamp');
    $one_day = 24 * 60 * 60; // 24 hours in seconds
    
    // If less than 24 hours have passed, skip the update
    if (($current_time - $last_run) < $one_day) {
        return false;
    }
    
    // Get default currency and selected currencies
    $default_currency = digages_dp_payments_currencies();
    $selected_currencies = get_option('digages_dp_fiat_currencies', array($default_currency));
    $current_rates = get_option('digages_dp_currency_rates', array());
    
    $updated_rates = array();
    $success_count = 0;
    $error_count = 0;
    
    // Always ensure default currency has rate = 1.00
    $updated_rates[$default_currency] = array(
        'rate' => 1.00,
        'decimals' => isset($current_rates[$default_currency]['decimals']) ? $current_rates[$default_currency]['decimals'] : 2,
        'updated' => current_time('mysql')
    );
    
    // Fetch rates for all selected currencies
    foreach ($selected_currencies as $currency) {
        if ($currency === $default_currency) {
            continue; // Already handled above
        }
        
        // Fetch new rate from API
        $new_rate = digages_dp_fetch_exchange_rate($default_currency, $currency);
        
        if ($new_rate !== false && $new_rate > 0) {
            // Keep existing decimals or default to 2
            $existing_decimals = isset($current_rates[$currency]['decimals']) ? $current_rates[$currency]['decimals'] : 2;
            
            $updated_rates[$currency] = array(
                'rate' => $new_rate,
                'decimals' => $existing_decimals,
                'updated' => current_time('mysql')
            );
            $success_count++;
        } else {
            // Keep existing rate if API call fails
            if (isset($current_rates[$currency])) {
                $updated_rates[$currency] = $current_rates[$currency];
                // Update the timestamp to show we attempted
                $updated_rates[$currency]['updated'] = current_time('mysql');
            } else {
                // If no existing rate, set default
                $updated_rates[$currency] = array(
                    'rate' => 1.00,
                    'decimals' => 2,
                    'updated' => current_time('mysql')
                );
            }
            $error_count++;
        }
    }
    
    // Update the rates option
    update_option('digages_dp_currency_rates', $updated_rates);
    
    // Update last run timestamp
    update_option('digages_dp_last_rate_update', $current_time);
    
    // Log the results
    $log_message = sprintf(
        'digages_dp Auto-Update: Updated %d currencies successfully, %d failed. Total currencies: %d',
        $success_count,
        $error_count,
        count($selected_currencies)
    );
    //error_log($log_message);
    
    // Return summary
    return array(
        'success' => true,
        'updated' => $success_count,
        'errors' => $error_count,
        'total' => count($selected_currencies),
        'timestamp' => current_time('mysql')
    );
}

/**
 * Schedule the auto-update function to run daily
 * Hook this to run on both frontend and backend
 */
function digages_dp_schedule_rate_updates() {
    // Run the auto-update function
    digages_dp_auto_update_exchange_rates();
}

/**
 * Hook the scheduler to WordPress - runs on both frontend and backend
 * Add this to your main plugin file
 */
//add_action('init', 'digages_dp_schedule_rate_updates');


/**
 * Add admin notice when auto-update runs
 * Optional: Shows when rates were last updated
 */
function digages_dp_rate_update_admin_notice() {
    $last_run = get_option('digages_dp_last_rate_update', 0);
    $exchange_rate_mode = get_option('digages_dp_exchange_rate_mode', 'manual');
    
    if ($exchange_rate_mode === 'auto-update' && $last_run > 0) {
        $last_run_formatted = gmdate('Y-m-d H:i:s', $last_run);
        echo '<div class="notice notice-info is-dismissible">
                <p><strong>digages_dp:</strong> Exchange rates last updated automatically on ' . wp_kses_post($last_run_formatted) . '</p>
              </div>';
    }
}

// Uncomment to show admin notice
// add_action('admin_notices', 'digages_dp_rate_update_admin_notice');
?>