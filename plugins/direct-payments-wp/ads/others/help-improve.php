<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

function digages_dp_data_usage_notice_help_improve() {
    $data_usage = get_option('digages_dp_wdpp_data_usage');
    $data_usage_second = get_option('digages_dp_wdpp_data_usage_second');
    $optional_proof = get_option('digages_dp_wdpp_optional_wadsowainot'); 
    $current_version = '1.4.1'; // plugin's current version
    $saved_version = get_option('digages_dp_woodp_option_plugin_version');

    // // Never include if data_usage is 'yes'
    // if ($data_usage === 'yes') {
    //     return;
    // }


    // Never include if data_usage_second is 'wont'
    if ($data_usage_second === 'wont') {
        return;
    }
    elseif ($data_usage_second === 'yes') {
        return;
    }
    else{
    // Include the template to display the notice
    include(plugin_dir_path(__FILE__) . 'templates/help-improve.php');
    }

    // // If optional proof is 'no', include only if saved_version <= current_version
    // if ($optional_proof === 'no') {
    //     if ($saved_version <= $current_version) {
    //         include(plugin_dir_path(__FILE__) . 'templates/help-improve.php');
    //     }
    //     return;
    // }

    // // If both data usage and data usage second are 'no', and proof is yes
    // if ($data_usage === 'no' && $data_usage_second === 'no' && $optional_proof === 'yes') {
    //     include(plugin_dir_path(__FILE__) . 'templates/help-improve.php');
    //     return;
    // }

    

    // All other cases — do not include
}

function digages_dp_handle_data_usage_actions_help_improve() {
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
            update_option( 'digages_dp_wdpp_data_usage', 'yes' );
            update_option( 'digages_dp_wdpp_data_usage_second', 'yes' );
        } elseif ( $action === 'no' ) {
            update_option( 'digages_dp_wdpp_data_usage', 'no' );
            update_option( 'digages_dp_wdpp_data_usage_second', 'wont' );
        }

        // Redirect safely to remove query params
        $redirect_url = remove_query_arg( array( 'digages_dp_data_usage_action', '_wpnonce' ) );
        wp_safe_redirect( $redirect_url );
        exit;
    }
}
