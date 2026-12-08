<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
// Enqueue scripts and styles
function digages_dp_direct_pop_payments_enqueue_scripts(){

    global $post;

    if (is_a($post, 'WP_Post') 
    &&
    (
        has_shortcode($post->post_content, 'digagesdp_form')          
    )
    ) {
     
     
    // Enqueue custom styles and scripts for both frontend and admin

    $digages_accent_color = get_option('digages_direct_payments_accent_color');  
    $accent_color = esc_attr($digages_accent_color) ? esc_attr($digages_accent_color) : '#222222'; 

    //$accent_color = "#222222";
    wp_enqueue_style('digages-dp-direct-payments-css', plugin_dir_url(__FILE__) . '../assets/css/digages-direct-payments.css', array(), time());
    $popup_centering_css = " 
        #exampleModal .modal-body.depopmet,
        #exampleModal .digages_popup-contentw > .digages-container {
            width: 100%;
            max-height: calc(100vh - 48px);
            max-height: calc(100dvh - 48px);
            display: flex !important;
            align-items: center !important;
            justify-content: center !important;
            padding: 0;
        } 
    ";
    wp_add_inline_style( 'digages-dp-direct-payments-css', ":root { --accent-color: $accent_color; }\n" . $popup_centering_css );
    
    $site_url = get_site_url();
     
    // // Enqueue custom JS to handle modal behavior
    // wp_enqueue_script('custom-digages-mobilemoney-modal', plugin_dir_url(__FILE__) . '../assets/js/custom-digages-mobilemoney-modal.js', array('jquery'), time(), true);
    
    // // Pass the SVG path to JavaScript
    // wp_localize_script('custom-digages-mobilemoney-modal', 'loadersvg', array(
    //     'svgPath' => plugins_url('../assets/img/poploader.svg', __FILE__)
    // ));
    
    $payment_methods_js = plugin_dir_path(__FILE__) . '../assets/js/payment-methods.js';
    $direct_payment_js = plugin_dir_path(__FILE__) . '../assets/js/direct-payment.js';

    wp_enqueue_script('payment-dp-methods', plugin_dir_url(__FILE__) . '../assets/js/payment-methods.js', array('jquery'), file_exists($payment_methods_js) ? filemtime($payment_methods_js) : time(), true);
    wp_localize_script('payment-dp-methods', 'digagesPaymentMethodsVars', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('digages_dp_fetch_payment_methods_nonce')
    ));


    // Enqueue custom JS
    wp_enqueue_script('direct-dp-payment-js', plugin_dir_url(__FILE__) . '../assets/js/direct-payment.js', ['jquery'], file_exists($direct_payment_js) ? filemtime($direct_payment_js) : time(), true);

    // Localize script for AJAX URL and nonce
    wp_localize_script('direct-dp-payment-js', 'directPaymentVars', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('direct_payment_form'),
        'siteUrl' => $site_url
    ]);

    wp_localize_script('direct-dp-payment-js', 'digagesPaymentMethodsVars', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('digages_dp_fetch_payment_methods_nonce')
    ));

 
}
}

add_action('wp_enqueue_scripts', 'digages_dp_direct_pop_payments_enqueue_scripts'); // Frontend 

 

?>
