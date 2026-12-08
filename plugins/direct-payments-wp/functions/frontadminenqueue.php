<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
 
// Function to enqueue custom JavaScript for the admin
function digages_dp_enqueue_frontadmin_scripts() { 

    
    // Get the current screen
    $screen = get_current_screen();
    
    // Array of allowed page parameters
    $allowed_pages = array(
        'digages-manage-forms',
        'digages-custom-forms',
        'direct-payment-settings',
        'direct-payment-about', 
        'direct-payment-license', 
        'direct-payment',
        'direct-payment-view-form',
    );
    
    // Check if we're on an admin page and on one of our specific pages
    if (is_admin() && $screen && (
        in_array($screen->base, array('toplevel_page_digages-direct-payments')) || 
        (isset($_GET['page']) && in_array($_GET['page'], $allowed_pages)) 
    )) {

        //Bootstrap js
        
        // Enqueue Bootstrap CSS and JS
        wp_enqueue_style('digages-dp-admin-direct-payments', plugin_dir_url(__FILE__) . '../assets/css/digages-direct-payments.css', array(), time(), 'all');
        wp_enqueue_style('bootstrap-dp-css', plugin_dir_url(__FILE__) . '../assets/css/bootstrap.min.css', array(), time(), 'all');
        wp_enqueue_style('bootstrap-dp-font', plugin_dir_url(__FILE__) . '../assets/css/bootstrap-icons.min.css', array(), time(), 'all');
        wp_enqueue_script('bootstrap-dp-js', plugin_dir_url(__FILE__) . '../assets/js/bootstrap.bundle.min.js', array('jquery'), time(), true);

        wp_enqueue_style('icomoon-css-dp', plugin_dir_url(__FILE__) . '../assets/css/icomoon.css', array(), time(), 'all');
        
    
            // Enqueue popup CSS and JS
            wp_enqueue_style('digages-dp-new-popup-css', plugin_dir_url(__FILE__) . '../assets/css/popup.css', array(), time(), 'all');
            wp_enqueue_script('digages-dp-new-popup-js', plugin_dir_url(__FILE__) . '../assets/js/popup.js', array('jquery'), time(), true);
            wp_enqueue_style('digages-dp-new-grid-css', plugin_dir_url(__FILE__) . '../assets/css/grid.css', array(), time(), 'all');
            
            wp_enqueue_script('digages-auto-adjust-popup-js-dwp', plugin_dir_url(__FILE__) . '../assets/js/adjustpopup.js', array('jquery'), time(), true); 
            
        wp_enqueue_script('digages-dp-payment-report', plugins_url('../assets/js/payment-report.js', __FILE__), ['jquery'], time(), true);
        wp_localize_script('digages-dp-payment-report', 'digagesDirectPayment', [
            'ajax_url' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('payment_records')
        ]); 

    
        wp_enqueue_script('digages-mobile-option-change-wp', plugin_dir_url(__FILE__) . '../assets/js/mobile-option-change.js', array('jquery'), time(), true);
  
        wp_enqueue_style('digages-dp-admin-direct-payments-currency', plugin_dir_url(__FILE__) . '../assets/css/digages-direct-payments-currency.css', array(), time(), 'all');
    
        wp_enqueue_style('digages-dp-admin-direct-payments-on-board', plugin_dir_url(__FILE__) . '../assets/css/on-board.css', array(), time(), 'all');



        //custom select2 for admin
    
        // Enqueue custom script for admin select form   

         wp_enqueue_script('jquery');

        // Enqueue jQuery UI CSS (optional, if needed for styling)
        wp_enqueue_style('digagespqselect-style-dp', plugin_dir_url(__FILE__) . '../assets/css/digagespqselect.dev.css', array(), '2.3.1', 'all');
 
       wp_enqueue_style('digagesjquery-uijquery-ui-dp', plugin_dir_url(__FILE__) . '../assets/css/jquery-ui.css', array(), '2.3.1', 'all');  

        wp_enqueue_style('digagesjquery-jquerysctipttop-dp', plugin_dir_url(__FILE__) . '../assets/css/jquerysctipttop.css', array(), '2.3.1', 'all');  
 
        wp_enqueue_script('digages-woodp-jquery-min-dp', plugin_dir_url(__FILE__) . '../assets/js/ajquery.min.js', array('jquery'), '2.3.1', true); 

        wp_enqueue_script('digages-woodp-jquery-ui-min-dp', plugin_dir_url(__FILE__) . '../assets/js/ajquery-ui.min.js', array('jquery'), '2.3.1', true);

        wp_enqueue_script('digages-woodp-digagespqselect-dev-dp', plugin_dir_url(__FILE__) . '../assets/js/digagespqselect.dev.js', array('jquery'), '2.3.1', true); 

        wp_enqueue_script('digages-woodp-select-single-correction-dp', plugin_dir_url(__FILE__) . '../assets/js/select-single-correction.js', array('jquery'), '2.3.1', true); 
        
        wp_enqueue_script(
            'digages-woodp-selectd-dp',
            plugin_dir_url(__FILE__) . '../assets/js/selectd.js',
            array('jquery'),
            time(),
            true
        );

        // End custom select2 for admin

        //admin popup

        
        wp_enqueue_style('digages-admin-woodp-onboarding-popup-dp', plugin_dir_url(__FILE__) . '../onboarding/assets/css/popup.css', array(), time(), 'all'); 

        wp_enqueue_style('digages-admin-woodp_onboarding-dp', plugin_dir_url(__FILE__) . '../onboarding/assets/css/styles.css', array(), time(), 'all'); 
        wp_enqueue_script(
            'digages-admin-script-onboaard-popup-dp',
            plugin_dir_url(__FILE__) . '../onboarding/assets/js/popup.js',
            array('jquery'), 
            time(), 
            true
        );

        
        wp_enqueue_script(
            'digages-bank-transfer-fixaccountselect-dp',
            plugins_url('../assets/js/fixaccountselect.js', __FILE__), 
            array('jquery'), 
            time(), 
            true
        );


        // Enqueue form-manager.js for the manage-forms page
        if ( isset( $_GET['page'] ) && $_GET['page'] === 'digages-manage-forms' ) {
            wp_enqueue_script(
                'digages-form-manager-js',
                plugins_url('../admin/forms/form-manager.js', __FILE__),
                array('jquery'),
                time(),
                true
            );
            wp_localize_script(
                'digages-form-manager-js',
                'tumaz_form_management',
                array(
                    'ajaxurl' => admin_url('admin-ajax.php'),
                    'nonce'   => wp_create_nonce('form-builder-save'),
                )
            );
        }

        
wp_enqueue_script('digages-dp-formcheck-scripts', plugin_dir_url(__FILE__) . '../assets/js/formcheck.js', array('jquery'), time(), true);


    wp_enqueue_script('payment-methodsxs', plugin_dir_url(__FILE__) . '../assets/js/adminformidcopy.js', array('jquery'), time(), true);


    
wp_enqueue_script('digages-pop-order-details', plugin_dir_url(__FILE__) . '../assets/js/order-details.js', ['jquery'], time(), true);
    wp_localize_script('digages-pop-order-details', 'digagesAjax', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce'    => wp_create_nonce('digages_modal_nonce'),
    ]);





        
        // Enqueue Notice Update
        wp_enqueue_style('digages-admin-woodp-cryptopop-popup-dp', plugin_dir_url(__FILE__) . '../assets/css/cryptopop.css', array(), time(), 'all'); 
        wp_enqueue_script('digages-admin-woodp-cryptopop-popup-js-dp', plugin_dir_url(__FILE__) . '../assets/js/cryptopop.js', array('jquery'), time(), true);

        // End admin popup


        wp_enqueue_style('digages-admin-woodp-removenotice', plugin_dir_url(__FILE__) . '../assets/css/removenotice.css', array(), time(), 'all'); 

        wp_enqueue_script('digages-notice-update-scripts', plugin_dir_url(__FILE__) . '../assets/js/notice.js', array('jquery'), time(), true); 
                
        
        // wp_enqueue_script('digages-wpdp-script-admincurrencies', plugin_dir_url(__FILE__) . '../assets/js/admincurrencies.js', array('jquery'), time(), true);
    
        // $default_currency = get_woocommerce_currency();
        // // Localize script for AJAX
        // wp_localize_script('digages-wpdp-script-admincurrencies', 'wpdpadmincurrenciesAjax', array(
        //     'ajaxurl' => admin_url('admin-ajax.php'),
        //     'nonce' => wp_create_nonce('currency_nonce'),
        //     'currency' => $default_currency
        // ));


        
    }
}

// Hook into the admin_enqueue_scripts action for admin scripts
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_frontadmin_scripts');

//add_action('wp_enqueue_scripts', 'digages_dp_enqueue_frontadmin_scripts'); // Frontend 




// Function to enqueue custom JavaScript for the frontend only when shortcode is present
function digages_dp_enqueue_frontadmin_scriptsq() {
  
    global $post;

    if (is_a($post, 'WP_Post') 
    &&
    (
        has_shortcode($post->post_content, 'digagesdp_form')          
    )
    ) {
     
    // Enqueue Bootstrap CSS and JS
    wp_enqueue_style('digages-dp-admin-direct-payments', plugin_dir_url(__FILE__) . '../assets/css/digages-direct-payments.css', array(), time(), 'all');
    wp_enqueue_style('bootstrap-dp-css', plugin_dir_url(__FILE__) . '../assets/css/bootstrap.min.css', array(), time(), 'all');
    wp_enqueue_style('bootstrap-dp-font', plugin_dir_url(__FILE__) . '../assets/css/bootstrap-icons.min.css', array(), time(), 'all');
    wp_enqueue_script('bootstrap-dp-js', plugin_dir_url(__FILE__) . '../assets/js/bootstrap.bundle.min.js', array('jquery'), time(), true);
    
    
        wp_enqueue_style('icomoon-css-dp', plugin_dir_url(__FILE__) . '../assets/css/icomoon.css', array(), time(), 'all');
        
        
            // Enqueue popup CSS and JS
            wp_enqueue_style('digages-dp-new-popup-css', plugin_dir_url(__FILE__) . '../assets/css/popup.css', array(), time(), 'all');
            wp_enqueue_script('digages-dp-new-popup-js', plugin_dir_url(__FILE__) . '../assets/js/popup.js', array('jquery'), time(), true);
            wp_enqueue_style('digages-dp-new-grid-css', plugin_dir_url(__FILE__) . '../assets/css/grid.css', array(), time(), 'all');
            
            wp_enqueue_script('digages-auto-adjust-popup-js-dwp', plugin_dir_url(__FILE__) . '../assets/js/adjustpopup.js', array('jquery'), time(), true);
       

            
    wp_enqueue_script('digages-dp-payment-report', plugins_url('../assets/js/payment-report.js', __FILE__), ['jquery'], time(), true);
    wp_localize_script('digages-dp-payment-report', 'digagesDirectPayment', [
        'ajax_url' => admin_url('admin-ajax.php'),
        'nonce' => wp_create_nonce('payment_records')
    ]); 

    
  wp_enqueue_script('digages-mobile-option-change-wp', plugin_dir_url(__FILE__) . '../assets/js/mobile-option-change.js', array('jquery'), time(), true);
 
    // Enqueue jQuery (WordPress includes it by default)
    wp_enqueue_script('jquery');
    
    wp_enqueue_script(
        'digages-payment-handler-js',
        plugin_dir_url(__FILE__) . '../assets/js/payment-handler.js',
        array('jquery'),
        file_exists($payment_handler_js) ? filemtime($payment_handler_js) : time(),
        true
    ); 
    
    // Localize script to pass AJAX URL and nonce to JavaScript
    wp_localize_script('digages-payment-handler-js', 'digagesdppaymenthandlerAjax', array(
        'ajaxurl' => admin_url('admin-ajax.php'),
        'nonce'   => wp_create_nonce('digages_payment_nonce'),
        'currency' => esc_html(get_option('digages_direct_payments_currencies'))

    ));
    

}

}
// Hook into wp_enqueue_scripts with a later priority to ensure post content is available
add_action('wp_enqueue_scripts', 'digages_dp_enqueue_frontadmin_scriptsq', 20);
 

// Function to enqueue custom JavaScript for the admin
function digages_dp_enqueue_currency_scripts() {
    // Check if the current admin page is 'direct-payments-bank-transfer' 
            if ( isset( $_GET['page'] ) && $_GET['page'] === 'direct-payment-settings' ) { 

        // Check if the 'tab' is set and matches 'mobile_money'
        $tab = isset($_GET['tab']) ? sanitize_text_field(wp_unslash($_GET['tab'])) : '';

        if ($tab === 'currencies') {
        // Enqueue Notice Update
                if (!isset($_GET['_wpnonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_GET['_wpnonce'])), 'digages_direct_payments_nonce')) {
            wp_die(esc_html__('Nonce verification failed', 'direct-payments-wp'));
        }
   
    wp_enqueue_style('digages-dp-admin-direct-payments-currencyqw', plugin_dir_url(__FILE__) . '../assets/css/digages-dp-currency.css', array(), time(), 'all');  

    }
}
}

// Hook into the admin_enqueue_scripts action for admin scripts
add_action('admin_enqueue_scripts', 'digages_dp_enqueue_currency_scripts');



// Admin currency script

add_action('admin_enqueue_scripts', 'digages_wpdp_currencyadmin_enqueue_admin_scripts');

function digages_wpdp_currencyadmin_enqueue_admin_scripts($hook) {
    // Sanitize query params
    $page = isset($_GET['page']) ? sanitize_text_field($_GET['page']) : '';
    $tab  = isset($_GET['tab']) ? sanitize_text_field($_GET['tab']) : '';

    // Define allowed pages
    $allowed = false;

    if (
        // direct-payment-settings with tab=currencies
        ($page === 'direct-payment-settings' && $tab === 'currencies') ||

        // digages-manage-forms
        ($page === 'digages-manage-forms') ||

        // direct-payment
        ($page === 'direct-payment') ||

        // direct-payment-view-form (form_id optional)
        ($page === 'direct-payment-view-form')
    ) {
        $allowed = true;
    }

    if (!$allowed) {
        return;
    }

    // Enqueue script
    wp_enqueue_script(
        'digages-wpdp-script-admincurrencies',
        plugin_dir_url(__FILE__) . '../assets/js/admincurrencies.js',
        array('jquery'),
        time(),
        true
    );

    // Get default currency safely
    $default_currency = function_exists('get_woocommerce_currency') 
        ? get_woocommerce_currency() 
        : '';

    // Localize script
    wp_localize_script(
        'digages-wpdp-script-admincurrencies',
        'wpdpadmincurrenciesAjax',
        array(
            'ajaxurl' => admin_url('admin-ajax.php'),
            'nonce'   => wp_create_nonce('currency_nonce'),
            'currency'=> $default_currency
        )
    );
}


?>

    $payment_handler_js = plugin_dir_path(__FILE__) . '../assets/js/payment-handler.js';
