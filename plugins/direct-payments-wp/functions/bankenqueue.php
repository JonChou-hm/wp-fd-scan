<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

// Function to enqueue custom JavaScript for the admin
function digages_dp_enqueue_bank_scripts() {
    // Check if the current admin page is 'direct-payments-bank-transfer' 
            if ( isset( $_GET['page'] ) && $_GET['page'] === 'direct-payment-settings' ) {
             


        // Check if the 'tab' is set and matches 'mobile_money'
        $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';

        if ($tab === 'bank_transfer') {
        // Enqueue Notice Update
                if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'digages_direct_payments_nonce')) {
            wp_die(esc_html__('Nonce verification failed', 'direct-payments-wp'));
        }

        wp_enqueue_script('digages-dp-notice-update-scripts', plugin_dir_url(__FILE__) . '../assets/js/notice.js', array('jquery'), time(), true);
     
        // Enqueue bank transfer JavaScript for the modal
        wp_enqueue_script('bank-dp-transfer-edit', plugin_dir_url(__FILE__) . '../assets/js/bank/bank-transfer-edit.js', array('jquery'), time(), true);

        $saved_bank_accounts = get_option('digages_dp_direct_bank_accounts', array());
        // Localize the script with data for AJAX and translation
        wp_localize_script('bank-dp-transfer-edit', 'bank_transfer_object', array(
            'ajax_url' => admin_url('admin-ajax.php'), 
            'nonce' => wp_create_nonce('edit_bank_account_nonce'),
            'success_message' => __('Bank account updated successfully.', 'direct-payments-wp'),
            'error_message' => __('An error occurred while updating the account.', 'direct-payments-wp'),
            'savedBankAccounts' => wp_json_encode($saved_bank_accounts) // Add saved bank accounts to the localized object
        ));
        
        wp_enqueue_script(
            'bank-dp-transfer-save',
            plugin_dir_url(__FILE__) . '../assets/js/bank/bank-transfer-save.js', // Path to your JavaScript file.
            array('jquery'), // Dependencies.
            time(),
            true // Load in the footer.
        );
 
        wp_localize_script('bank-dp-transfer-save', 'bankTransferData', array(
            'savedBankAccounts' => get_option('digages_dp_direct_bank_accounts', array()),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('save_bank_transfer_settings')
        ));

        
        wp_enqueue_script(
            'digages-dp-bank-transfer-checkbox',
            plugins_url('../assets/js/bank/bank-transfer-checkbox.js', __FILE__), 
            array('jquery'), 
            time(), 
            true
        );

        wp_localize_script(
            'digages-dp-bank-transfer-checkbox',
            'digages_ajax',
            array(
                'ajax_url' => admin_url('admin-ajax.php'),
                'nonce'    => wp_create_nonce('digages_ajax_nonce')
            )
        );


    }
}
}

//}

// Hook into the admin_enqueue_scripts action for admin scripts
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_bank_scripts');
?>