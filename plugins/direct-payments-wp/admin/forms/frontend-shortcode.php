<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

function digages_render_saved_form($atts) {
    
    if (defined('REST_REQUEST') && REST_REQUEST) {
        return ''; // Skip rendering in REST API context
    }


    $atts = shortcode_atts(['id' => ''], $atts);
    $form_id = sanitize_text_field($atts['id']);
    $forms = get_option('digages_dp_saved_forms', []);

    if (!isset($forms[$form_id])) {
        return esc_html__('Form not found.', 'direct-payments-wp');
    }

    ob_start();
    $nonce = wp_create_nonce('digages_add_order_to_cart_nonce');
    // Use microtime(true) for full float precision + random digits to guarantee uniqueness across page reloads
    $digages_transaction_id = gmdate('YmdHis') . str_pad((string)round(fmod(microtime(true) * 1000, 1000)), 3, '0', STR_PAD_LEFT) . str_pad((string)random_int(0, 99999999), 8, '0', STR_PAD_LEFT);

    $form_redata = $forms[$form_id];
    $url_redirect = isset($form_redata['fields']['redirect_url']) ? $form_redata['fields']['redirect_url'] : '';
    $formcurrency = isset($form_redata['fields']['currency']) ? $form_redata['fields']['currency'] : '';

    $formphone = isset($form_redata['fields']['phone']) ? $form_redata['fields']['phone'] : '';
    $formdescription = isset($form_redata['fields']['description']) ? $form_redata['fields']['description'] : '';
    
    
    include_once(plugin_dir_path(__FILE__) . '../../functions/getcurrency.php'); 
    $currency = wp_kses_post($formcurrency); 
    $currencysign = digages_get_currency_sign($currency); // Call a function to return the sign
?>

<form id="direct-payment-form" method="post"> 
    <input type="hidden" id="digages_form_currency" name="digages_form_currency" value="<?php echo esc_html($formcurrency); ?>" />
    <input type="hidden" id="digages_form_currencysign" name="digages_form_currencysign" value="<?php echo wp_kses_post($currencysign); ?>" />
    <input type="hidden" id="digages_form_id" name="digages_form_id" value="<?php echo esc_attr($form_id); ?>" />
    <input type="hidden" id="digages_url_redirect" name="digages_url_redirect" value="<?php echo esc_url($url_redirect); ?>" />
    <input type="hidden" id="digages_transaction_id" name="digages_transaction_id" value="<?php echo esc_attr($digages_transaction_id); ?>" />
    <div class="container text-start" style="width:100%">
        <div class="rowt"> 
    
        <div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
        <div class="mb-3">             
        <div class="rowt"> 

        <div class="colt me-3">
        <label for="first_name">First Name <abbr class="required">*</abbr></label>
        <input type="text" name="first_name" id="first_name" required class="form-control">
        </div>

        <div class="colt">
        <label for="last_name">Last Name <abbr class="required">*</abbr></label>
        <input type="text" name="last_name" id="last_name" required class="form-control">
        </div>

        </div> 
        </div> 
        </div> 

        <div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
        <div class="mb-3">
        <label for="email">Email <abbr class="required">*</abbr></label>
        <input type="email" name="email" id="email" required class="form-control">
        </div>
        </div>

<?php   
    foreach ($forms[$form_id]['fields'] as $key => $field) {
        // Check for specific fields and print a message
        if ($key === 'amount') {
            if (esc_html($field) >0)
            {
                echo '<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12"><div class="mb-3"><label for="amount">Amount ('.$currencysign.') <abbr class="required">*</abbr></label><input type="number" name="amount" id="amount" value="'.esc_html($field).'" required class="form-control" style="text-align:left;padding-left:20px;" readonly></div></div>';
            }
            else
            {
                echo '<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12"><div class="mb-3"><label for="amount">Amount ('.$currencysign.') <abbr class="required">*</abbr></label><input type="number" name="amount" id="amount" step="0.01" required class="form-control" style="text-align:left;padding-left:20px;"></div></div>';        
            }
            }  
            if ($key === 'phone') {
                if($formphone == '1')
                {
                 echo '<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12"><div class="mb-3"><label for="phone">Phone <abbr class="required">*</abbr></label><input type="text" name="phone" id="phone" required class="form-control"></div></div>';
                }
                else
                {

                }
            }
        if ($key === 'description') {
            if($formdescription == '1')
            {
            echo '<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12"><div class="mb-3"><label for="description">Payment Description <abbr class="required">*</abbr></label><textarea name="description" id="description" class="form-control" required></textarea></div></div>';
            }
            else
            {

            }
        }
        
    } 

    // Retrieve the form's redirect URL
    $form_data = $forms[$form_id];
    $submit_text = isset($form_data['fields']['submit_text']) ? $form_data['fields']['submit_text'] : '';
    // Return or display the redirect URL securely
    
?>

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<div class="mb-3"> 
<button type="button" id="submit-button" class="btn btn-primary digages-pay-button"><?php echo esc_attr($submit_text); ?></button>
</div>
</div>
            
</div>
</div>
</form>

 
<!-- Modal -->
<div class="tumaz-direct-container">
    <div class="modal fade" id="exampleModal" tabindex="-1" aria-labelledby="exampleModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content lsastum" style="background-color: rgba(0, 0, 0, 0.4);;border-color: transparent;border-radius: 0px !important;height: 100vh;"> 
                <div class="modal-body depopmet">  
                    <div class="rowt rowt-colts-1 rowt-colts-sm-auto">
                        <div class="colt">
                            <?php digages_dp_display_enabled_payment_methods(); ?>
                        </div>
                        <div class="colt cccbs d-none d-sm-block">
                            <i class="bi bi-x digage_stylecursor digages_add-order-to-cart-button" data-nonce="<?php echo esc_attr($nonce); ?>"></i>
                        </div>
                    </div> 
                </div>
            </div>
        </div>
    </div>    
</div>

<?php

wp_enqueue_script('digages-dp-formcheck-scripts', plugin_dir_url(__FILE__) . '../../assets/js/formcheck.js', array('jquery'), time(), true);
     
    return ob_get_clean();
}
add_shortcode('digagesdp_form', 'digages_render_saved_form');

 


