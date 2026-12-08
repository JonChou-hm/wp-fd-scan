<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

// Function to enqueue custom JavaScript for the admin
function digages_dp_enqueue_p2p_scripts() {
    // Check if the current admin page is 'direct-payments-p2p' 
    //if ( check_admin_referer( 'direct-payments-p2p' ) ) {
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'direct-payment-settings' ) {
            
       
     
        // Check if the 'tab' is set and matches 'mobile_money'
        $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';

        if ($tab === 'peer_to_peer') {
        // Enqueue Notice Update

        if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'digages_direct_payments_nonce')) {
            wp_die(esc_html__('Nonce verification failed', 'direct-payments-wp'));
        }
        wp_enqueue_script('digages-dp-notice-update-scripts', plugin_dir_url(__FILE__) . '../assets/js/notice.js', array('jquery'), time(), true);
     
        // Enqueue p2p transfer JavaScript for the modal
        wp_enqueue_script('p2p-dp-transfer-edit', plugin_dir_url(__FILE__) . '../assets/js/p2p/p2p-transfer-edit.js', array('jquery'), time(), true);

        $saved_p2p_accounts = get_option('digages_dp_direct_p2p_accounts', array());
        // Localize the script with data for AJAX and translation
        wp_localize_script('p2p-dp-transfer-edit', 'p2p_transfer_object', array(
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('edit_p2p_account_nonce'),
            'success_message' => __('p2p account updated successfully.', 'direct-payments-wp'),
            'error_message' => __('An error occurred while updating the account.', 'direct-payments-wp'),
            'savedp2pAccounts' => wp_json_encode($saved_p2p_accounts) // Add saved P2P accounts to the localized object
        ));
 

        wp_enqueue_script(
            'p2p-dp-transfer-save',
            plugin_dir_url(__FILE__) . '../assets/js/p2p/p2p-transfer-save.js', // Path to your JavaScript file.
            array('jquery'), // Dependencies.
            time(),
            true // Load in the footer.
        ); 

        wp_localize_script('p2p-dp-transfer-save', 'p2pTransferData', array(
            'savedp2pAccounts' => get_option('digages_dp_direct_p2p_accounts', array()),
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('save_p2p_transfer_settings')
        ));

        
        wp_enqueue_script(
            'digages-dp-p2p-transfer-checkbox',
            plugins_url('../assets/js/p2p/p2p-transfer-checkbox.js', __FILE__), 
            array('jquery'), 
            time(), 
            true
        );

        wp_localize_script(
            'digages-dp-p2p-transfer-checkbox',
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
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_p2p_scripts');
?>