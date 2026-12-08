<?php
/*
Plugin Name: Direct Payments WP
Description: Direct Payments WP is the ultimate plugin for WordPress users who want a simple way to accept payments via bank transfers, mobile money, and P2P platforms—all with zero transaction fees. No API keys or KYC required.
Version: 1.4.1
Author: Digages
Author URI: http://digages.com 
License: GPL2
License URI: https://www.gnu.org/licenses/gpl-2.0.html
*/

// Prevent direct access to the file
if (!defined('ABSPATH')) {
    exit;
}
ob_start(); // Start output buffering


// Create the database table on plugin activation
register_activation_hook(__FILE__, 'digages_direct_payment_create_table');
// Run table upgrade check in admin
add_action('admin_init', 'digages_direct_maybe_upgrade_table');
include_once(plugin_dir_path(__FILE__) . 'tables/digages-direct-payment.php'); // sets custom page titles for all the admin pages



//include_once(plugin_dir_path(__FILE__) . 'functions/enqueue.php'); //this line adds the wordpress enqueue function
include_once(plugin_dir_path(__FILE__) . 'functions/frontadminenqueue.php'); //this line adds the wordpress enqueue function
include_once(plugin_dir_path(__FILE__) . 'functions/bankenqueue.php'); //this line adds the Bank transfer enqueue function
include_once(plugin_dir_path(__FILE__) . 'functions/mobilequeue.php'); //this line adds the Mobile Money enqueue function
include_once(plugin_dir_path(__FILE__) . 'functions/cryptoqueue.php'); //this line adds the Bank transfer enqueue function
include_once(plugin_dir_path(__FILE__) . 'functions/p2penqueue.php'); //this line adds the P2P enqueue function 
include_once(plugin_dir_path(__FILE__) . 'functions/register-settings.php'); // sets custom page titles for all the admin pages

include_once(plugin_dir_path(__FILE__) . 'functions/add-new-enqueue.php'); //this line adds the wordpress enqueue function

// Hook for plugin activation
register_activation_hook(__FILE__, 'digages_direct_email_default_settings');
include_once(plugin_dir_path(__FILE__) . 'functions/emailsettings.php'); // sets custom page titles for all the admin pages



// frontend form shortcode and backend proccesing
include_once(plugin_dir_path(__FILE__) . 'frontend/form/form-backend.php'); // sets custom page titles for all the admin pages
//Frontend Popup payment codes
include_once(plugin_dir_path(__FILE__) . 'functions/popupenqueue.php'); //this line adds the wordpress enqueue function
include_once(plugin_dir_path(__FILE__) . 'frontend/popup/paymentpopup.php'); // frontend popup interface entry file
include_once(plugin_dir_path(__FILE__) . 'frontend/popup/paymethods.php'); // Gets the Bank transfer and Mobile Money details


include_once(plugin_dir_path(__FILE__) . 'admin/menu.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/payments/payments.php'); // sets custom page titles for all the admin pages
// Adds all forms features
include_once(plugin_dir_path(__FILE__) . 'admin/forms/add-forms.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/forms/frontend-shortcode.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/forms/manage-form.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/forms/formbackend.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/forms/view-form.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/payments/preview-email.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/settings/settings.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/payments/orderdetails.php'); // sets custom page titles for all the admin pages
include_once(plugin_dir_path(__FILE__) . 'admin/about.php'); // sets custom page titles for all the admin pages

// Bank transfer, Mobile Money and P2P settings 
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/banktransfer/bank_transfer_common.php');  // Checks if Bank transfer is selected from General settings, then shows options in frontend payment
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/mobilemoney/mobile_transfer_common.php');  // Checks if Mobile Money is selected from General settings, then shows options in frontend payment
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/p2p/p2p_transfer_common.php');  // Checks if P2P is selected from General settings, then shows options in frontend payment
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/banktransfer/bank_transfer_backend.php'); // Calls Bank transfer Backend Processing
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/mobilemoney/mobile_transfer_backend.php'); // Calls Mobile Money Backend Processing
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/p2p/p2p_transfer_backend.php'); // Calls P2P Backend Processing

include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/crypto/crypto_transfer_common.php');  // Checks if Bank transfer is selected from General settings, then shows options in frontend payment
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/crypto/crypto_transfer_backend.php'); // Calls Bank transfer Backend Processing



include_once(plugin_dir_path(__FILE__) . 'payment-records.php'); // sets custom page titles for all the admin pages

include_once(plugin_dir_path(__FILE__) . 'others.php'); // Calls functions of frontend pop after step 3

include_once(plugin_dir_path(__FILE__) . 'functions/titles.php'); // sets custom page titles for all the admin pages

function digages_dp_enqueue_admin_styles() {
    wp_enqueue_style('wp-admin');
}
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_admin_styles');




function digages_dp_enqueue_admin_scripts() { 
    wp_enqueue_media();

    wp_enqueue_script('tumaz-form-management', plugins_url('admin/forms/form-manager.js', __FILE__), ['jquery'], time(), true);
    wp_localize_script('tumaz-form-management', 'tumaz_form_management', [
        'nonce' => wp_create_nonce('form-builder-save'),
        'ajaxurl' => admin_url('admin-ajax.php')
    ]);

}
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_admin_scripts');


function digages_dp_hide_admin_menu_item_js() {
    wp_enqueue_script('tumaz-form-managements', plugins_url('/assets/js/hide-view-form.js', __FILE__), ['jquery'], time(), true);
    
}
add_action('admin_footer', 'digages_dp_hide_admin_menu_item_js');


function digages_dp_custom_plugin_enqueue_select2() {
    // Enqueue Select2 CSS and JS
    wp_enqueue_style('custom-plugin-select2-css', plugin_dir_url(__FILE__) . 'select.css', array(), time(), 'all');
    
    wp_enqueue_script('custom-plugin-select2-js', plugin_dir_url(__FILE__) . 'select2.min.js', array('jquery'), time(), true);

    // Ensure jQuery is loaded before initializing Select2
    wp_add_inline_script('custom-plugin-select2-js', "
        jQuery(document).ready(function($) {
            if ($.fn.select2) {
                $('.custom-plugin-select2').select2({
                    placeholder: 'Select an option',
                    allowClear: true,
                    width: '1000px !important'
                });
            } else {
                console.error('Select2 is not loaded.');
            }
        });
    ");
    
}
add_action('admin_enqueue_scripts', 'digages_dp_custom_plugin_enqueue_select2');
 


// Add custom links to the plugin row
function digages_dp_dpwcm_plugin_custom_meta($links, $file) { 
    if ($file === plugin_basename(__FILE__)) {
        $links[] = '<a href="https://digages.com/docs" target="_blank">Docs</a>'; 
        $links[] = '<a href="https://digages.com/contact" target="_blank">Support</a>';
    }
    return $links;
}

add_filter('plugin_row_meta', 'digages_dp_dpwcm_plugin_custom_meta', 10, 2);


 
// Add custom links to the plugin row
function digages_dp_dpwcm_settings_custom_links($links) {
    $custom_links = array(
        
        '<a href="https://digages.com/direct-payments-wp" target="_blank" class="tumaz_pro_pulg">Buy PRO Version</a>',
        '<a href="./admin.php?page=direct-payment-settings">Settings</a>',
    );
    
    return array_merge($links, $custom_links);
}

// Replace 'your-plugin-slug' with the correct plugin slug
add_filter('plugin_action_links_' . plugin_basename(__FILE__), 'digages_dp_dpwcm_settings_custom_links');




//

//all currencies functions
include_once(plugin_dir_path(__FILE__) . 'functions/dpwp-currencies.php');  
include_once(plugin_dir_path(__FILE__) . 'functions/dpwp-currencies-symbols.php'); 
include_once(plugin_dir_path(__FILE__) . 'functions/allcrypto.php'); 
include_once(plugin_dir_path(__FILE__) . 'functions/cryptoidsymbol.php'); 
include_once(plugin_dir_path(__FILE__) . 'functions/cryptofiat.php');  
include_once(plugin_dir_path(__FILE__) . 'functions/cryptpopamount.php');  
include_once(plugin_dir_path(__FILE__) . 'functions/payment-handler.php'); 
include_once(plugin_dir_path(__FILE__) . 'functions/user-ip.php'); 

include_once(plugin_dir_path(__FILE__) . 'frontend/popup/realtime-currency.php');


include_once(plugin_dir_path(__FILE__) . 'admin/install_plugin.php');
include_once(plugin_dir_path(__FILE__) . 'admin/activate_plugin.php');


//Currency management AJAX handlers
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/currencies/functions.php');
include_once(plugin_dir_path(__FILE__) . 'admin/settings/tabs/currencies/rate-autoupdate.php'); 
add_action('init', 'digages_dp_schedule_rate_updates'); 

 
 
// //Help improve Ads
// add_action('admin_notices', 'digages_dp_data_usage_notice_currency_settings');
// add_action('admin_init', 'digages_dp_handle_data_usage_actions_currency_settings');
// include_once(plugin_dir_path(__FILE__) . 'ads/others/currencysettings.php');
 
//Help improve Ads
add_action('admin_notices', 'digages_dp_data_usage_notice_help_improve');
add_action('admin_init', 'digages_dp_handle_data_usage_actions_help_improve');
include_once(plugin_dir_path(__FILE__) . 'ads/others/help-improve.php');

//Help improve Ads
add_action('admin_notices', 'digages_dp_optional_proof_notice_optional_proof');
add_action('admin_init', 'digages_dp_handle_optional_proof_actions_optional_proof');
include_once(plugin_dir_path(__FILE__) . 'ads/others/optional-proof.php');



/**
 * Create or update the digages_fiat_currencies option with WooCommerce default currency
 * This function runs on both plugin activation and update
 */
function digages_dp_create_fiat_currencies_option() {
    // Get the existing option
    $existing_option = get_option('digages_dp_fiat_currencies', '');
    
    // Check if option doesn't exist or is empty
    if (empty($existing_option)) {
        // Get WooCommerce default currency, fallback to 'USD' if WooCommerce is not active
        $default_currency = 'USD';
         
        // Create the serialized array with the default currency
        $fiat_currencies = array($default_currency);
        
        // Add or update the option
       // update_option('digages_dp_fiat_currencies', $fiat_currencies);
        
        // Optional: Log the action for debugging
        if (WP_DEBUG) {
           // error_log('digages_fiat_currencies option created/updated with currency: ' . $default_currency);
        }
    }
}

//


// Hook for plugin activation
function digages_dp_plugin_on_activation() {
    $current_version = time(); // your plugin's current version
    update_option('digages_dp_woodp_option_plugin_version', $current_version);

    // Only set defaults if no currency is already saved (don't overwrite existing values on re-activation)
    if ( false === get_option( 'digages_direct_payments_currencies' ) ) {
        add_option( 'digages_direct_payments_currencies', 'USD' );
    }
    if ( false === get_option( 'digages_dp_fiat_currencies' ) ) {
        add_option( 'digages_dp_fiat_currencies', array( 'USD' ) );
    }
    update_option('digages_direct_payments_settings', array('bank_transfers')); 

    update_option('digages_dp_wdpp_data_usage', 'yes'); 
    update_option('digages_dp_wdpp_onboard_interest', 'none'); 
    add_option('digages_dp_plugin_onboarding_redirect', true);

    add_option('digages_dp_wdpp_data_usage_second', 'no');
    add_option('digages_dp_wdpp_optional_wadsowainot', 'no');
}
register_activation_hook(__FILE__, 'digages_dp_plugin_on_activation');


// All notifications
include_once(plugin_dir_path(__FILE__) . 'notice/enqueue.php');

include_once(plugin_dir_path(__FILE__) . 'notice/firstpay.php');
include_once(plugin_dir_path(__FILE__) . 'notice/tenpay.php');
// include_once(plugin_dir_path(__FILE__) . 'notice/home.php');
// include_once(plugin_dir_path(__FILE__) . 'notice/interests.php');
// include_once(plugin_dir_path(__FILE__) . 'notice/available.php');
// include_once(plugin_dir_path(__FILE__) . 'notice/addaccountsmain.php');

function digages_dp_woodp_check_install_time_option() {
    if ( get_option( 'digages_dp_woodp_install_time' ) === false ) {
        $current_time = current_time('mysql'); // Get current time in site timezone
        add_option( 'digages_dp_woodp_install_time', $current_time );
    }
}
add_action('admin_init', 'digages_dp_woodp_check_install_time_option');



ob_end_clean(); // Clean (erase) the output buffer and turn off output buffering
?>
