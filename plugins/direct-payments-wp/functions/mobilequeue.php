<?php  
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

// Function to enqueue custom JavaScript for the admin
function digages_dp_enqueue_mobile_scripts() {
    // Check if the current admin page is 'direct-payments-mobile-money'
    if (isset($_GET['page']) && $_GET['page'] === 'direct-payment-settings') {
        

        // Check if the 'tab' is set and matches 'mobile_money'
        $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';

        if ($tab === 'mobile_money') {
     if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'digages_direct_payments_nonce')) {
            wp_die(esc_html__('Nonce verification failed', 'direct-payments-wp'));
        }
        // Enqueue Notice Update

        wp_enqueue_script('digages-dp-notice-update-scripts', plugin_dir_url(__FILE__) . '../assets/js/notice.js', array('jquery'), time(), true);
     
        // Enqueue mobile transfer JavaScript for the modal
        wp_enqueue_script('mobile-dp-transfer-edit', plugin_dir_url(__FILE__) . '../assets/js/mobilemon/mobile-transfer-edit.js', array('jquery'), time(), true);

        $saved_mobile_accounts = get_option('digages_dp_direct_mobile_accounts', array());
        // Localize the script with data for AJAX and translation
        wp_localize_script('mobile-dp-transfer-edit', 'mobile_transfer_object', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('edit_mobile_account_nonce'),
            'success_message' => __('Mobile account updated successfully.', 'direct-payments-wp'),
            'error_message' => __('An error occurred while updating the account.', 'direct-payments-wp'),
            'savedMobileAccounts' => wp_json_encode($saved_mobile_accounts) // Add saved mobile accounts to the localized object
        ));

        // Enqueue the script for saving mobile transfer settings
        wp_enqueue_script(
            'mobile-dp-transfer-save',
            plugin_dir_url(__FILE__) . '../assets/js/mobilemon/mobile-transfer-save.js', // Path to your JavaScript file
            array('jquery'), // Dependencies
            time(),
            true // Load in the footer
        );

        // Localize the save script with data for AJAX
        wp_localize_script('mobile-dp-transfer-save', 'mobileTransferData', array(
            'savedMobileAccounts' => get_option('digages_dp_direct_mobile_accounts', array()),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('save_mobile_transfer_settings')
        ));

        
        
        wp_enqueue_script(
            'digages-dp-mob-transfer-checkbox',
            plugins_url('../assets/js/mobilemon/mobile-transfer-checkbox.js', __FILE__), 
            array('jquery'), 
            time(), 
            true
        );

        wp_localize_script(
            'digages-dp-mob-transfer-checkbox',
            'digages_ajax',
            array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('digages_ajax_nonce')
            )
        );


    }
}
}

// Hook into the admin_enqueue_scripts action for admin scripts
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_mobile_scripts');
?>