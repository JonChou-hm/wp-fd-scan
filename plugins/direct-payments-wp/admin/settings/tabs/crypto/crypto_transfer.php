<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}     

// Fetch saved crypto Accounts from the database or settings
$saved_crypto_accounts = get_option('digages_dp_direct_crypto_accounts', array());

// Fetch saved title and instructions
$title = sanitize_text_field(get_option('digages_dp_crypto_transfer_title', 'Crypto')); // Sanitize the title
$instructions = wp_kses_post(get_option('digages_dp_crypto_transfer_instructions', 'After making the payment, make sure you take a screenshot or save your receipt.')); // Sanitize the instructions
$instructions_transaction = wp_kses_post(get_option('digages_dp_crypto_transfer_instructions_transaction', 'Transfer [Amount] to the wallet address below')); // Sanitize the instructions


$convert = wp_kses_post(get_option('digages_dp_crypto_transfer_convert', 'no')); // Sanitize the convert
$convertoptiondb = get_option( 'digages_dp_crypto_transfer_convert' );
include plugin_dir_path(__FILE__) . '../others/conditions.php';
include plugin_dir_path(__FILE__) . './cypto/disclaimer.php';


$webimg = plugins_url('../../../../assets/img/coin.svg', __FILE__);  
$qrcodeimg = plugins_url('../../../../assets/img/qrcode.svg', __FILE__);  
$editqrcodeimg = plugins_url('../../../../assets/img/editqrcode.svg', __FILE__);    
$placqrcodeimg = plugins_url('../../../../assets/img/noimage.jpg', __FILE__);     
$ideaimg= plugins_url('../../../../assets/img/idea.svg', __FILE__);   

$currencies = '';
$multi_currency_system = get_option('digages_dp_multi_currency_system', 'default');
if($multi_currency_system == 'yaycurrency')
{
  
if ( function_exists( 'digages_dp_yay_currency_get_serialized' ) ) {
    $currencies = digages_dp_yay_currency_get_serialized();
} 
else 
{
  $currencies = get_option( 'digages_dp_fiat_currencies', [] ); 
}
}
else
{
  $currencies = get_option( 'digages_dp_fiat_currencies', [] ); 
}

$countries = digages_dpwp_countries();  

// Handle form submission
if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST' && 
    isset($_POST['crypto_transfer_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['crypto_transfer_nonce'])), 'save_crypto_transfer_settings') ) {
      
    // Sanitize and save title
   // Check if title and instructions are set before using them
   if ( isset($_POST['digages_dp_crypto_transfer_title']) ) {
    // Unsplash and sanitize title
    $new_title = sanitize_text_field(wp_unslash($_POST['digages_dp_crypto_transfer_title'])); // Unsplash before sanitization
    update_option('digages_dp_crypto_transfer_title', $new_title);
}

    // Sanitize and save instructions

    if ( isset($_POST['digages_dp_crypto_transfer_instructions']) ) {
        // Unsplash and sanitize instructions
        $new_instructions = wp_kses_post(wp_unslash($_POST['digages_dp_crypto_transfer_instructions'])); // Unsplash before sanitization
        update_option('digages_dp_crypto_transfer_instructions', $new_instructions);
    }

    // Sanitize and save convert

    if ( isset($_POST['digages_dp_crypto_transfer_convert']) ) {
        // Unsplash and sanitize convert
        $new_convert = wp_kses_post(wp_unslash($_POST['digages_dp_crypto_transfer_convert'])); // Unsplash before sanitization
        update_option('digages_dp_crypto_transfer_convert', $new_convert);
    }
    
    
    if ( isset($_POST['digages_dp_crypto_transfer_instructions_transaction']) ) {
        // Unsplash and sanitize instructions
        $new_instructions_transaction = wp_kses_post(wp_unslash($_POST['digages_dp_crypto_transfer_instructions_transaction'])); // Unsplash before sanitization
        update_option('digages_dp_crypto_transfer_instructions_transaction', $new_instructions_transaction);
    }
    
    // Display success message
          echo '<div class="digages_messages_updated digages_messages_notice"><p>Settings saved successfully! Refreshing...</p></div>'; 
 
}
?>

<div class="tumaz-direct-container"> 
<div class="wrap">
    <h1><b>Crypto Payments</b></h1><br/>

    <form method="post" action="">
        <?php wp_nonce_field('save_crypto_transfer_settings', 'crypto_transfer_nonce'); ?>

    <div class="text-start">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3 llbd"><label for="crypto_transfer_title">Title</label></div>
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp"><input type="text" name="digages_dp_crypto_transfer_title" value="<?php echo esc_attr($title); ?>" readonly /></div>
  </div>
</div>


<div class="text-start" style="margin-top:22px;">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3 llbd"><label for="crypto_transfer_instructions_transaction">Top Instructions</label></div>
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp"><textarea name="digages_dp_crypto_transfer_instructions_transaction" class="digage_widthmodalbord"><?php echo esc_textarea($instructions_transaction); ?></textarea> 
      <div>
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
                  <div>[Amount] is a shortcode that displays the total order amount</div>
              </div> 
            
        </div>
    </div>
  </div>
</div>

<div class="text-start" style="margin-top:22px;">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3 llbd"><label for="crypto_transfer_instructions">Bottom Instructions</label></div>
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp"><textarea name="digages_dp_crypto_transfer_instructions" class="digage_widthmodalbord"><?php echo esc_textarea($instructions); ?></textarea></div>
  </div>
</div>


<!-- Convert -->


<div class="text-start" style="margin-top:22px;">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3 llbd"><label for="crypto_transfer_convert">Conversion options</label></div>
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp">
      <div class="digage_crypto_checkbg">
        <div class="digage_crypto_checkbg_item">
          <div><input type="radio" name="digages_dp_crypto_transfer_convert" value="no" 
          <?php
          if($convert =='no') 
          echo 'checked'; ?> /></div>
          <div>Don't Convert</div>
        </div>
        <div class="digage_crypto_checkbg_item">
          Displays the order amount in your store’s currency (fiat) and instructs customers to send the equivalent in crypto.
        </div>
        <div class="digage_crypto_checkbg_item" style="margin-top:12px">
          <div><input type="radio" name="digages_dp_crypto_transfer_convert" value="yes" <?php echo esc_attr($convert); ?> 
          <?php
          if($convert =='yes') 
          echo 'checked'; ?> /></div>
          <div>Auto-Convert</div>
        </div>
        <div class="digage_crypto_checkbg_item2">
          Automatically converts the order amount from fiat to crypto and display the exact crypto amount. 
          <span class="open-add-popup-pay-import digagagescryptdisclaim" >View Important Disclaimer</span>
           
        </div>

      </div>
    </div>
  </div>
</div>




<div class="text-start" style="margin-top:22px">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3">
  <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
    <div class="colt rrwtp llbd">Crypto details</div>
    <div class="colt rrwtp">Add the wallet addresses your customers can use for payments.</div>
    <div class="colt rrwtp">
      <?php if ($cryptolimits < 1) { ?>
              <button type="button" id="add_account_button" class="trddbtnot22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="crypto" > <i class="bi bi-plus"></i> Add Account</button> 
<?php }  else { ?>
              <button type="button" id="add_account_button" class="trddbtnot22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="paywall" > <i class="bi bi-plus"></i> Add Account</button>
<?php }  ?>  
    </div>
  </div>
    </div>
    
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp table-responsive">
        
    <table class="wp-list-table widefat striped" style="margin-bottom:160px;">
    <thead>
        <tr>
            <th class="teeb" style="padding:16px 20px !important;">
              <?php
                // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                ?> 
                <img src="<?php echo esc_url($webimg) ?>" />
                <?php
                // phpcs:enable
              ?>
            </th>
            <th class="teeb" style="padding:16px 20px !important; width:50%;">Payment Details</th> 
            <th class="teeb" style="padding:16px 20px !important;">Countries</th>  
            <th class="teeb" style="padding:16px 20px !important;"> 
              <?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?>
              <img src="<?php echo wp_kses_post($qrcodeimg); ?>" />
            <?php
                    // phpcs:enable
                    ?>
                    </th>
            <?php if ($cryptolimits < 1) { ?>
                <th class="teeb text-end digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="crypto" style="padding:16px 20px !important;"><span class="btact"><i class="bi bi-plus"></i></span></th> 
<?php }  else { ?>
                <th class="teeb text-end digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="crypto" style="padding:16px 20px !important;"><span class="btact"><i class="bi bi-plus"></i></span></th>
<?php }  ?>  
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($saved_crypto_accounts)): ?>
            <?php foreach ($saved_crypto_accounts as $index => $account): ?>
                <tr> 
     
                    <td style="padding:16px 20px !important;">
                      <span class="digages-woodp-table-currency">
                        <?php
                        $convertoption = ($account['crypto_symbol']);
                        if ( ! empty( $convertoption ) ) {
                                // Value exists
                                echo  esc_html($account['crypto_symbol']);
                            } else {
                                // Value is empty or not set
                                echo esc_html( '❓' );
                            }
                            ?></span> 
                    </td>
                    <td style="padding:16px 20px !important;">  
                        <span class="digages-woodp-table-texts"><?php echo esc_html($account['phone_number']); ?>  <span class="digages-woodp-table-slash"> | </span> 
                        <?php echo esc_html($account['account_name']); ?>    
                        <?php
                        if ( ! empty( $convertoption ) ) {
                                // Value exists
                            } else {
                                // Value is empty or not set
                                echo ' ('. esc_html($account['crypto_name']).')';
                            }
                            ?> 
                        </span> 
                        
                    </td>  
                    <td style="padding:16px 20px !important;">
                        <?php
                        if (!empty($account['crypto_country']) && is_array($account['crypto_country'])) {
                            if (in_array('all', $account['crypto_country'])) {
                                echo 'All';
                            } else {
                                echo count($account['crypto_country']) ;
                            }
                        } else {
                            echo 'N/A';
                        }
                        ?>  
                        </td>  
                        
                        <td style="padding:16px 20px !important;"><?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?> 
                          <img src="<?php echo !empty($account['crypto_qr_code_url']) ? esc_url($account['crypto_qr_code_url']) : esc_url( $placqrcodeimg); ?>" class="digages-woodp-table-qrimg" /><?php
                    // phpcs:enable
                    ?> 
                        </td>

    <td class="text-end" style="padding:16px 20px !important;"> 
      
      <div class="tumaz_mob_tab_menu2">
        <div>
    <input type="checkbox" id="tbkp" name="status"  
           class="digages-form-check-input digages-form-check-input-crypto-transfer" 
           data-account="<?php echo esc_attr($index); ?>" 
           <?php checked($account['enabled'], 1); ?>  >
            </div>
          <div class="digages-pay-table-actionbgn">
 
<?php include plugin_dir_path(__FILE__) . './menu/menu.php'; ?>  
    
            </div>
                      </div>

                    </td> 

                    </td>  
                </tr>
            <?php endforeach; ?>
        <?php else: ?>
            
          <tr>
          
          <td colspan="5" style="padding:16px 20px !important;">
              <div class="digagescontainerm text-center digages_no_recordstable d-none d-sm-block">
                
  <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1"> 
    <div class="colt">Start by adding a Cryptocurrency below to accept payments via Crypto transfer.<br/><br/></div>
    <div class="colt">
      <?php if ($cryptolimits < 1) { ?>
              <button type="button" id="add_account_button" class="trddbtnot22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="crypto" > <i class="bi bi-plus"></i> Add Account</button> 
<?php }  else { ?>
              <button type="button" id="add_account_button" class="trddbtnot22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="paywall" > <i class="bi bi-plus"></i> Add Account</button>
<?php }  ?>  
    </div>

  </div>
</div>    
</td>
            </tr>
        <?php endif; ?>
    </tbody>
</table>

</div>


</div>
</div>
 
<!-- Add Account Button -->

<div class="text-start">
  <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
    <div class="colt"> <p class="submit">
            <button type="submit" class="trddbtn">Save Changes</button>
        </p></div>
  </div>
</div>
 
    </form>
</div>

<!-- Modal -->
  
<?php
include plugin_dir_path(__FILE__) . 'cypto/edit.php';
?>
    <form id="crypto_account_form">

    <!-- for popup --> 
             <?php
        if (count($saved_crypto_accounts) < 1) {
         include plugin_dir_path(__FILE__) . 'cypto/add.php';
            } 
           else {
             include plugin_dir_path(__FILE__) . 'cypto/paywall.php';
           } 
            ?> 
    </form> 
