<?php  
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

// Function to enqueue custom JavaScript for the admin
function digages_dp_enqueue_crypto_scripts() {
    // Check if the current admin page is 'direct-payments-crypto'
    if (isset($_GET['page']) && $_GET['page'] === 'direct-payment-settings') {
        

        // Check if the 'tab' is set and matches 'crypto'
        $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';

        if ($tab === 'crypto') {
     if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'digages_direct_payments_nonce')) {
            wp_die(esc_html__('Nonce verification failed', 'direct-payments-wp'));
        }
        // Enqueue Notice Update

        wp_enqueue_script('digages-dp-notice-update-scripts', plugin_dir_url(__FILE__) . '../assets/js/notice.js', array('jquery'), time(), true);
     
        // Enqueue crypto transfer JavaScript for the modal
        wp_enqueue_script('crypto-dp-transfer-edit', plugin_dir_url(__FILE__) . '../assets/js/crypto/crypto-transfer-edit.js', array('jquery'), time(), true);

        $saved_crypto_accounts = get_option('digages_dp_direct_crypto_accounts', array());
        // Localize the script with data for AJAX and translation
        wp_localize_script('crypto-dp-transfer-edit', 'crypto_transfer_object', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('edit_crypto_account_nonce'),
            'success_message' => __('crypto account updated successfully.', 'direct-payments-wp'),
            'error_message' => __('An error occurred while updating the account.', 'direct-payments-wp'),
            'savedcryptoAccounts' => wp_json_encode($saved_crypto_accounts) // Add saved crypto accounts to the localized object
        ));

        // Enqueue the script for saving crypto transfer settings
        wp_enqueue_script(
            'crypto-dp-transfer-save',
            plugin_dir_url(__FILE__) . '../assets/js/crypto/crypto-transfer-save.js', // Path to your JavaScript file
            array('jquery'), // Dependencies
            time(),
            true // Load in the footer
        );

        // Localize the save script with data for AJAX
        wp_localize_script('crypto-dp-transfer-save', 'cryptoTransferData', array(
            'savedcryptoAccounts' => get_option('digages_dp_direct_crypto_accounts', array()),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('save_crypto_transfer_settings')
        ));

        
        wp_enqueue_script(
            'digages-dp-crypto-transfer-checkbox',
            plugins_url('../assets/js/crypto/crypto-transfer-checkbox.js', __FILE__), 
            array('jquery'), 
            time(), 
            true
        );

        wp_localize_script(
            'digages-dp-crypto-transfer-checkbox',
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
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_crypto_scripts');
?>