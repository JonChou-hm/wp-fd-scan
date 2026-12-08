<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function digages_dp_data_usage_notice_currency_settings() { 
    $data_usage_second = get_option('digages_dp_wdpp_data_usage_second','no');  

    // Never include if data_usage_second is 'wont'
    if ($data_usage_second === 'wont') {
        return;
    }
    elseif ($data_usage_second === 'yes') {
        return;
    }
    else{
    // Include the template to display the notice
    include(plugin_dir_path(__FILE__) . 'templates/currencysettings.php');
    }  

}

function digages_dp_handle_data_usage_actions_currency_settings() {
    // Run only in admin and for authorized users
 
    if (! is_admin() ) return;

    // Process only if the action is set
    if ( isset( $_GET['digages_dp_data_usage_action'] ) ) {

        // Verify nonce
        if ( ! isset( $_GET['_wpnonce'] ) || 
             ! wp_verify_nonce( sanitize_text_field( wp_unslash( $_GET['_wpnonce'] ) ), 'digages_dp_data_usage_action_nonce' ) ) {
            wp_die( esc_html__( 'Security check failed. Please refresh and try again.', 'direct-payments-for-woocommerce-pro' ) );
        }

        // Sanitize the action
        $action = sanitize_text_field( wp_unslash( $_GET['digages_dp_data_usage_action'] ) );

        // Handle user action
        if ( $action === 'yes' ) { 
            update_option( 'digages_dp_wdpp_data_usage_second', 'yes' );
        } elseif ( $action === 'no' ) { 
            update_option( 'digages_dp_wdpp_data_usage_second', 'wont' );
        }

        // Redirect safely to remove query params
        $redirect_url = remove_query_arg( array( 'digages_dp_data_usage_action', '_wpnonce' ) );
        wp_safe_redirect( $redirect_url );
        exit;
    }
}
