
<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}    

$hintimg= plugins_url('../../assets/img/hint.svg', __FILE__); 
$ideaimg= plugins_url('../../assets/img/idea.svg', __FILE__); 
  

// Fetch saved title and instructions
$title = sanitize_text_field(get_option('digages_dp_popup_messages_title', 'Success! Your payment proof has been submitted.')); // Sanitize the title
$instructions = sanitize_textarea_field(get_option('digages_dp_popup_messages_instructions', 'We’ll confirm your payment soon. The receipt will be sent to [Customer_email]')); // Sanitize the instructions
$method = sanitize_textarea_field(get_option('digages_dp_popup_messages_method', 'Oops! This payment method doesn’t support the selected currency. Please change payment method or currency')); // Sanitize the instructions

$paymentproof = sanitize_textarea_field(get_option('digages_dp_popup_messages_paymentproof', 'Upload your proof of payment below - receipt or screenshot. We’ll verify and confirm your payment soon.')); // Sanitize the instructions

$changepayment = sanitize_textarea_field(get_option('digages_dp_popup_messages_changepayment', 'Choose your preferred [Payment_method] to make payment')); // Sanitize the instructions
 
// Handle form submission
if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST' && 
    isset($_POST['popup_messages_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['popup_messages_nonce'])), 'save_popup_messages_settings') ) {
      
    // Sanitize and save title
   // Check if title and instructions are set before using them
   if ( isset($_POST['digages_dp_popup_messages_title']) ) {
    // Unsplash and sanitize title
    $new_title = sanitize_text_field(wp_unslash($_POST['digages_dp_popup_messages_title'])); // Unsplash before sanitization
    update_option('digages_dp_popup_messages_title', $new_title);
    }

    // Sanitize and save instructions

    if ( isset($_POST['digages_dp_popup_messages_instructions']) ) {
        // Unsplash and sanitize instructions
        $new_instructions = sanitize_textarea_field(wp_unslash($_POST['digages_dp_popup_messages_instructions'])); // Unsplash before sanitization
        update_option('digages_dp_popup_messages_instructions', $new_instructions);
    }

    if ( isset($_POST['digages_dp_popup_messages_method']) ) {
        // Unsplash and sanitize instructions
        $new_method = sanitize_textarea_field(wp_unslash($_POST['digages_dp_popup_messages_method'])); // Unsplash before sanitization
        update_option('digages_dp_popup_messages_method', $new_method);
    }
    

    if ( isset($_POST['digages_dp_popup_messages_paymentproof']) ) {
        // Unsplash and sanitize instructions
        $new_paymentproof = sanitize_textarea_field(wp_unslash($_POST['digages_dp_popup_messages_paymentproof'])); // Unsplash before sanitization
        update_option('digages_dp_popup_messages_paymentproof', $new_paymentproof);
    }
 

    if ( isset($_POST['digages_dp_popup_messages_changepayment']) ) {
        // Unsplash and sanitize instructions
        $new_changepayment = sanitize_textarea_field(wp_unslash($_POST['digages_dp_popup_messages_changepayment'])); // Unsplash before sanitization
        update_option('digages_dp_popup_messages_changepayment', $new_changepayment);
    }

 

    // Display success message
     echo '<div class="digages_messages_updated digages_messages_notice"><p>Settings saved successfully! Refreshing...</p></div>'; 
}
?>
 
<div class="wrap">

  <div class="digages-woodp-messages-bg-title">Messages</div>

  <form method="post" action="">
    <?php wp_nonce_field('save_popup_messages_settings', 'popup_messages_nonce'); ?>
    
    <div class="digages-woodp-messages-bg">
      <div class="digages-woodp-messages-bg-item"> 
          <div class="digages-woodp-messages-bg-item-left"><b>Success heading</b></div>
          <div class="digages-woodp-messages-bg-item-right"> 
            <div><input type="text" maxlength="64" class="digages-woodp-messages-bg-item-input" name="digages_dp_popup_messages_title" value="<?php echo esc_attr($title); ?>" /></div>
          </div> 
      </div> 

      <div class="digages-woodp-messages-bg-item"> 
          <div class="digages-woodp-messages-bg-item-left"><b>Description</b></div>
          <div class="digages-woodp-messages-bg-item-right"> 
            <div class="digages-woodp-messages-bg-item-left-label-bg">
              <div><textarea name="digages_dp_popup_messages_instructions" class="digages-woodp-messages-bg-item-textarea"><?php echo esc_textarea($instructions); ?></textarea></div>
              <div class="digages-woodp-messages-bg-item-left-label">
                  <div>
                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
                    <img src="<?php echo esc_url($ideaimg) ?>" />
                    <?php
                    // phpcs:enable
                    ?>
                  </div>
                  <div>[Customer_email] is a shortcode to get customer email address e.g johndoe@gmail.com</div>
              </div> 
            </div>
          </div> 
      </div>
         

      <div class="digages-woodp-messages-bg-item"> 
          <div class="digages-woodp-messages-bg-item-left"><b>No payment method</b></div>
          <div class="digages-woodp-messages-bg-item-right"> 
            <div class="digages-woodp-messages-bg-item-left-label-bg">
              <div><textarea name="digages_dp_popup_messages_method" class="digages-woodp-messages-bg-item-textarea" ><?php echo esc_textarea($method); ?></textarea></div>
               <div>Shown when the payment method doesn't support the selected currency</div>  
            </div>
          </div> 
      </div>

      
      <div class="digages-woodp-messages-bg-item"> 
          <div class="digages-woodp-messages-bg-item-left"><b>Payment proof</b></div>
          <div class="digages-woodp-messages-bg-item-right"> 
            <div class="digages-woodp-messages-bg-item-left-label-bg">
              <div><textarea name="digages_dp_popup_messages_paymentproof" class="digages-woodp-messages-bg-item-textarea" ><?php echo esc_textarea($paymentproof); ?></textarea></div>
               <div>Shows when customer is at the payment proof screen.</div>  
            </div>
          </div> 
      </div>


      <div class="digages-woodp-messages-bg-item"> 
          <div class="digages-woodp-messages-bg-item-left"><b>Change Payment</b></div>
          <div class="digages-woodp-messages-bg-item-right"> 
            <div class="digages-woodp-messages-bg-item-left-label-bg">
              <div><textarea name="digages_dp_popup_messages_changepayment" class="digages-woodp-messages-bg-item-textarea" ><?php echo esc_textarea($changepayment); ?></textarea></div>
              
              <div class="digages-woodp-messages-bg-item-left-label">
                  <div>
                    <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
                    <img src="<?php echo esc_url($ideaimg) ?>" />
                    <?php
                    // phpcs:enable
                    ?>
                  </div>
                  <div>[Payment_method] is a shortcode to get payment method e.g Bank Transfer, <br/>Mobile Money or Cryptocurrency</div>
              </div>  
            </div>
          </div> 
      </div>
 

        <div><button type="submit" class="trddbtn">Save Changes</button></div> 

    </div>
  </form>
</div> 

  