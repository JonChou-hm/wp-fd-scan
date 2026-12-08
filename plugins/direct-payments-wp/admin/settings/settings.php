<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

/**
 * Callback function for the "Settings" submenu page.
 */
    
 function digages_dp_direct_payment_settings_page() {
    
$digages_page_title = "Settings";
// echo '<div class="wrap">';
    // Define the tabs and their corresponding IDs
    $tabs = [
        'general' => esc_html__( 'General', 'direct-payments-wp' ),
        'currencies' => esc_html__( 'Currencies', 'direct-payments-wp' ),
        'email' => esc_html__( 'Email', 'direct-payments-wp' ),
        'bank_transfer' => esc_html__( 'Bank Transfer', 'direct-payments-wp' ),
        'mobile_money' => esc_html__( 'Mobile Money', 'direct-payments-wp' ),
        'crypto' => esc_html__( 'Crypto', 'direct-payments-wp' ),
        'peer_to_peer' => esc_html__( 'Peer-to-Peer', 'direct-payments-wp' ), 
        'messages' => esc_html__( 'Messages', 'direct-payments-wp' ), 
    ];
    
    // Determine the current tab based on the query parameter
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended
    $current_tab = isset( $_GET['tab'] ) ? sanitize_text_field(wp_unslash($_GET['tab']) ) : 'general';

    include_once(plugin_dir_path(__FILE__) . 'header.php');  
?>
 
 <div class="tumaz-direct-container">
 <div class="wrap"> 
<div class="container-fluid text-start">
<div class="rowt">
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<?php
    // Display the tabs
    echo '<h2 class="nav-tab-wrapper">';
foreach ( $tabs as $tab_id => $tab_name ) {
    // Generate the tab URL with a nonce
    $tab_url = add_query_arg( 
        [ 
            'page' => 'direct-payment-settings', 
            'tab' => $tab_id, 
            '_wpnonce' => wp_create_nonce( 'digages_direct_payments_nonce' ) // Generate nonce
        ], 
        admin_url( 'admin.php' ) 
    );
    $active_class = $current_tab === $tab_id ? 'nav-tab-active' : '';
    echo '<a href="' . esc_url( $tab_url ) . '" class="nav-tab ' . esc_attr( $active_class ) . '">' . esc_html( $tab_name ) . '</a>';
}

    echo '</h2></div></div></div></div></div>';

    // Add a nonce field for security
    wp_nonce_field( 'digages_direct_payments_nonce', '_direct_payment_nonce' );

    // Display content based on the current tab
    echo '<div class="tab-content">';
    switch ( $current_tab ) {
        case 'general':
            digages_dp_direct_payment_general_tab();
            break;
        case 'currencies':
            digages_dp_direct_payment_currencies_tab();
            break;
            case 'email':
                digages_dp_direct_payment_email_tab();
                break;
        case 'bank_transfer':
            digages_direct_payment_bank_transfer_tab();
            break;
        case 'mobile_money':
            digages_direct_payment_mobile_money_tab();
            break;
            case 'crypto':
                digages_direct_payment_crypto_tab();
                break;
        case 'peer_to_peer':
            digages_direct_payment_peer_to_peer_tab();
            break;
        case 'messages':
            digages_direct_payment_messages_tab();
            break; 
        default:
            digages_dp_direct_payment_general_tab();
            break;
    }
    echo '</div>';
}

/**
 * Verifies the nonce on form submissions.
 */
function digages_dp_direct_payment_verify_nonce() {
    if ( ! isset( $_POST['_direct_payment_nonce'] ) || ! wp_verify_nonce( sanitize_text_field(wp_unslash($_POST['_direct_payment_nonce'], 'digages_direct_payments_nonce' ))) ) {
        wp_die( esc_html__( 'Security check failed. Please refresh the page and try again.', 'direct-payments-wp' ) );
    }
}

/**
 * Content for the "General" tab.
 */
function digages_dp_direct_payment_general_tab() { 
    include_once(plugin_dir_path(__FILE__) . 'general.php'); // sets custom page titles for all the admin pages

}

/**
 * Content for the "currencies" tab.
 */
function digages_dp_direct_payment_currencies_tab() { 
    include_once(plugin_dir_path(__FILE__) . 'tabs/currencies/currencies.php'); // sets custom page titles for all the admin pages

}


/**
 * Content for the "email" tab.
 */
function digages_dp_direct_payment_email_tab() { 
    include_once(plugin_dir_path(__FILE__) . 'email.php'); // sets custom page titles for all the admin pages

}



/**
 * Content for the "Bank Transfer" tab.
 */
function digages_direct_payment_bank_transfer_tab() {
    include_once(plugin_dir_path(__FILE__) . 'tabs/banktransfer/bank_transfer.php'); // sets custom page titles for all the admin pages
}

/**
 * Content for the "Mobile Money" tab.
 */
function digages_direct_payment_mobile_money_tab() {
    include_once(plugin_dir_path(__FILE__) . 'tabs/mobilemoney/mobile_transfer.php'); // sets custom page titles for all the admin pages
}


/**
 * Content for the "Cryptocurrency" tab.
 */
function digages_direct_payment_crypto_tab() {
    include_once(plugin_dir_path(__FILE__) . 'tabs/crypto/crypto_transfer.php'); // sets custom page titles for all the admin pages
}



/**
 * Content for the "Peer-to-Peer" tab.
 */
function digages_direct_payment_peer_to_peer_tab() {
    include_once(plugin_dir_path(__FILE__) . 'tabs/p2p/p2p_transfer.php'); // sets custom page titles for all the admin pages
}
 
function digages_direct_payment_messages_tab() {
    include_once(plugin_dir_path(__FILE__) . 'messages.php'); // sets custom page titles for all the admin pages
}
 


    // this function prevents users from choosing more than one payment method
    function digages_dp_enqueue_payment_method_script() {
        // Only enqueue on the settings page
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended
        if (isset($_GET['page']) && $_GET['page'] === 'direct-payment-settings') {
            wp_enqueue_script(
                'digages-dp-payment-method-handler',
                plugins_url('../../assets/js/settings-payment-method-handler.js', __FILE__),
                array('jquery'),
                time(),
                true
            );
            wp_enqueue_style('digages-dp-custom-tab', plugin_dir_url(__FILE__) . '../../assets/css/settings-tab.css', array(), time(), 'all');
        }
        
    }
    add_action('admin_enqueue_scripts', 'digages_dp_enqueue_payment_method_script');  

//echo '</div>';

?>