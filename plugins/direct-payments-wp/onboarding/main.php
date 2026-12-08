<?php
if (!defined('ABSPATH')) {
    exit; // Exit if accessed directly
}
// phpcs:disable
 
// Redirect to onboarding page after activation
function digages_plugin_redirect_on_activation() {
    // Only redirect once after plugin activation
    if ( get_option( 'digages_plugin_onboarding_redirect', false ) ) {

        delete_option( 'digages_plugin_onboarding_redirect' );

        if ( is_admin() ) {

            // Check if not a multi-activation
            $is_multi_activate = isset( $_GET['activate-multi'] ) ? sanitize_text_field( wp_unslash( $_GET['activate-multi'] ) ) : '';

            if ( empty( $is_multi_activate ) ) {

                // Create a secure nonce for the onboarding page
                $nonce = wp_create_nonce( 'digages_onboarding_nonce' );

                // Build redirect URL with nonce appended
                $redirect_url = add_query_arg(
                    array(
                        'page'     => 'digages-woodp-onboarding',
                        '_wpnonce' => $nonce,
                    ),
                    admin_url( 'admin.php' )
                );

                wp_safe_redirect( $redirect_url );
                exit;
            }
        }
    }
}


// Add onboarding page to the admin menu
function digages_woodp_add_onboarding_page() {
    add_menu_page(
        'Woodp',
        'Woodp',
        'manage_options',
        'digages-woodp-onboarding',
        'digages_woodp_onboarding_content',
        plugin_dir_url(__FILE__) . '../assets/img/logo.svg', 
        2
    );
}
add_action('admin_menu', 'digages_woodp_add_onboarding_page');

// Onboarding page content
function digages_woodp_onboarding_content() {
      
     include_once(plugin_dir_path(__FILE__) . 'enqueue.php'); //this line adds the wordpress enqueue function
   
    include_once(plugin_dir_path(__FILE__) . 'allpages.php'); //this line adds the wordpress enqueue function

    //include_once(plugin_dir_path(__FILE__) . 'step1/setup.php'); //this line adds the wordpress enqueue function

    //include_once(plugin_dir_path(__FILE__) . 'addaccounts/main.php'); //this line adds the wordpress enqueue function 
    include_once(plugin_dir_path(__FILE__) . 'step1/setup.php'); //this line adds the wordpress enqueue function 

}

// <div class="wrap"></div>

// phpcs:enable

?>