<?php
if ( ! defined( 'ABSPATH' ) ) {
    exit; // Exit if accessed directly.
}    
 

// Fetch saved Mobile Accounts from the database or settings
$saved_mobile_accounts = get_option('digages_dp_direct_mobile_accounts', array());

// Fetch saved title and instructions
$title = sanitize_text_field(get_option('digages_dp_mobile_transfer_title', 'Mobile Transfer')); // Sanitize the title
$instructions = wp_kses_post(get_option('digages_dp_mobile_transfer_instructions', 'After making the payment, make sure you take a screenshot or save your receipt.')); // Sanitize the instructions

$instructions_transaction = wp_kses_post(get_option('digages_dp_mobile_transfer_instructions_transaction', 'Transfer [Amount] to the mobile money account details below')); // Sanitize the instructions


include plugin_dir_path(__FILE__) . '../others/conditions.php';

$webimg = plugins_url('../../../../assets/img/web.svg', __FILE__);   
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
$all_currencies = digages_dpwp_currencies();  

// Handle form submission
if ( isset($_SERVER['REQUEST_METHOD']) && $_SERVER['REQUEST_METHOD'] == 'POST' && 
    isset($_POST['mobile_transfer_nonce']) && wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['mobile_transfer_nonce'])), 'save_mobile_transfer_settings') ) {
      
    // Sanitize and save title
   // Check if title and instructions are set before using them
   if ( isset($_POST['digages_dp_mobile_transfer_title']) ) {
    // Unsplash and sanitize title
    $new_title = sanitize_text_field(wp_unslash($_POST['digages_dp_mobile_transfer_title'])); // Unsplash before sanitization
    update_option('digages_dp_mobile_transfer_title', $new_title);
}

    // Sanitize and save instructions

    if ( isset($_POST['digages_dp_mobile_transfer_instructions']) ) {
        // Unsplash and sanitize instructions
        $new_instructions = wp_kses_post(wp_unslash($_POST['digages_dp_mobile_transfer_instructions'])); // Unsplash before sanitization
        update_option('digages_dp_mobile_transfer_instructions', $new_instructions);
    }

    if ( isset($_POST['digages_dp_mobile_transfer_instructions_transaction']) ) {
        // Unsplash and sanitize instructions
        $new_instructions_transaction = wp_kses_post(wp_unslash($_POST['digages_dp_mobile_transfer_instructions_transaction'])); // Unsplash before sanitization
        update_option('digages_dp_mobile_transfer_instructions_transaction', $new_instructions_transaction);
    }
    
    // Display success message
          echo '<div class="digages_messages_updated digages_messages_notice"><p>Settings saved successfully! Refreshing...</p></div>'; 
 
}
?>

<div class="tumaz-direct-container"> 
<div class="wrap">
    <h1><b>Mobile Money</b></h1><br/>

    <form method="post" action="">
        <?php wp_nonce_field('save_mobile_transfer_settings', 'mobile_transfer_nonce'); ?>

    <div class="text-start">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3 llbd"><label for="mobile_transfer_title">Title</label></div>
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp"><input type="text" name="digages_dp_mobile_transfer_title" value="<?php echo esc_attr($title); ?>" readonly /></div>
  </div>
</div>



<div class="text-start" style="margin-top:22px;">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3 llbd"><label for="mobile_transfer_instructions_transaction">Top Instructions</label></div>
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp"><textarea name="digages_dp_mobile_transfer_instructions_transaction" class="digage_widthmodalbord"><?php echo esc_textarea($instructions_transaction); ?></textarea>
      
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
                  <div>[Amount] is a shortcode to get total order amount</div>
              </div> 
            
        </div>
        
    </div>
  </div>
</div>



<div class="text-start" style="margin-top:22px;">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3 llbd"><label for="mobile_transfer_instructions">Bottom Instructions</label></div>
    <!-- <div class="colt-2t"></div> -->
    <div class="colt-12 colt-sm-9 colt-md-9 colt-lg-9 rrwtp"><textarea name="digages_dp_mobile_transfer_instructions" class="digage_widthmodalbord"><?php echo esc_textarea($instructions); ?></textarea>
    </div>
  </div>
</div>



<div class="text-start" style="margin-top:22px">
  <div class="rowt">
    <div class="colt-12 colt-sm-3 colt-md-3 colt-lg-3">
  <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
    <div class="colt rrwtp llbd">Mobile money details</div>
    <div class="colt rrwtp">Add the mobile money accounts your customers can use for payments.</div>
    <div class="colt rrwtp">
      <?php if ($mobilelimits < 1) { ?> 
              <button type="button" id="add_account_button" class="trddbtnot22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="qmobilea" > <i class="bi bi-plus"></i> Add Account</button> 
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
            <?php if ($mobilelimits < 1) { ?>
                <th class="teeb text-end digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="qmobilea" style="padding:16px 20px !important;"><span class="btact"><i class="bi bi-plus"></i></span></th> 
<?php }  else { ?>
                <th class="teeb text-end digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger"  data-target="paywall" style="padding:16px 20px !important;"><span class="btact"><i class="bi bi-plus"></i></span></th>
<?php }  ?>    
        </tr>
    </thead>
    <tbody>
        <?php if (!empty($saved_mobile_accounts)): ?>
            <?php foreach ($saved_mobile_accounts as $index => $account): ?>
                <tr> 
                    <td style="padding:16px 20px !important;">
                      <span class="digages-woodp-table-currency"><?php echo esc_html($account['mobile_currency']); ?></span>
                    </td>
                    <td style="padding:16px 20px !important;">  
                        <span class="digages-woodp-table-texts"><?php echo esc_html($account['mobile_name']); ?> <span class="digages-woodp-table-slash"> | </span> 
                        <?php echo esc_html($account['phone_number']); ?> <span class="digages-woodp-table-slash"> | </span> 
                        <?php echo esc_html($account['account_name']); ?>  
                        </span> 
                    </td>  
                    <td style="padding:16px 20px !important;">
                        <?php
                        if (!empty($account['mobile_country']) && is_array($account['mobile_country'])) {
                            if (in_array('all', $account['mobile_country'])) {
                                echo 'All';
                            } else {
                                echo count($account['mobile_country']) ;
                            }
                        } else {
                            echo 'N/A';
                        }
                        ?>  
                        </td> 
                        
                        <td style="padding:16px 20px !important;"><?php
                    // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
                    ?>  
                          <img src="<?php echo !empty($account['mobile_qr_code_url']) ? esc_url($account['mobile_qr_code_url']) : esc_url( $placqrcodeimg); ?>" class="digages-woodp-table-qrimg" /><?php
                    // phpcs:enable
                    ?> 
                        </td>

    <td class="text-end" style="padding:16px 20px !important;"> 
      <div class="tumaz_mob_tab_menu2">
        <div>
    <input type="checkbox" id="tbkp" name="status"  
           class="digages-form-check-input digages-form-check-input-mob-transfer" 
           data-account="<?php echo esc_attr($index); ?>" 
           <?php checked($account['enabled'], 1); ?> >
            </div>
          <div class="digages-pay-table-actionbg">
 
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
    <div class="colt">Start by adding a Mobile Account below to accept payments via mobile transfer.<br/><br/></div>
    <div class="colt">
      <?php if ($mobilelimits < 1) { ?>
              <button type="button" id="add_account_button" class="trddbtnot22 digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="qmobilea" > <i class="bi bi-plus"></i> Add Account</button> 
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
include plugin_dir_path(__FILE__) . 'mob/edit.php';
?>
    <form id="mobile_account_form">

    <!-- for popup --> 
        <?php
        if (count($saved_mobile_accounts) < 1) {
             include plugin_dir_path(__FILE__) . 'mob/add.php';
            } 
            else {
              include plugin_dir_path(__FILE__) . 'mob/paywall.php';
            } 
            ?> 
    </form>