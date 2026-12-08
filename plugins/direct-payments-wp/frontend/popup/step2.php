<?php
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly
$nonce = wp_create_nonce('digages_add_order_to_cart_nonce');
$image_upl = plugins_url('../../assets/img/uploimg.svg', __FILE__); 


$instruction = get_option('digages_dp_popup_messages_instructions');
// If it's empty or null, use a default
$instruction = !empty($instruction) ? $instruction : 'We’ll confirm your payment soon. The receipt will be sent to [Customer_email]';
// Replace placeholder with HTML
$instruction = str_replace('[Customer_email]', '<span class="links"><span class="tumaz_displayEmail"></span></span>', $instruction);


?>
<div class="conta step digage_stylenone" id="step2" ><!-- side bar -->
<div class="rowt rowt-colts-auto">
<div class="colt yusd digages_popmodal allbtn digages_hidden"> <!-- side tab -->
<div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1 btnx">
<div class="colt d-sm-none"> 
<div class="modal-headerx modhe">
<div class="container text-center">
<div class="rowt">
<div class="colt-10 text-start urtmidkk"><?php echo esc_html__('Direct Payments', 'direct-payments-wp') ;?></div>
<div class="colt-2t xcsxt"><i class="bi bi-x ticonduzs digages_add-order-to-cart-button" data-nonce="<?php echo esc_attr($nonce); ?>"></i></div>
</div>
</div> 
</div>
</div>
<div class="colt ppsjzzx trstxt d-sm-none"><?php echo esc_html__('Use one of the payment methods below to pay', 'direct-payments-wp') ;?> <b> <span class="digages-woodp-order-currency"></span><span class="digages-woodp-order-amount"></span> </b> <?php echo esc_html__('for Order #', 'direct-payments-wp') ;?> <b> <span class="orderNumberDisplay"></span><span class="orderNumberDisplaynew"></span></b></div>
<div class="colt rsdsd text-start lpllx d-none d-sm-block"><?php echo esc_html__('PAY WITH', 'direct-payments-wp') ;?></div>
<?php include(plugin_dir_path(__FILE__) . 'sidebar.php');  ?>
</div> 
</div> 
<div class="colt digages_popmodal2 llks"><!-- side tab ends --><!-- Content section -->
<div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
<div class="colt d-sm-none"> 
<div class="modal-headerx modheq">
<div class="rowt">
<div class="colt-10 text-start urtmidkk">
<span class="mobhedtumaz">
<?php
// Determine the active payment method name
$activePaymentMethod = null;
if (isset($options['enable_bank_transfers']) && $options['enable_bank_transfers'] === 'yes') {
$activePaymentMethod = 'Bank Transfer';
} elseif (isset($options['enable_mobile_money']) && $options['enable_mobile_money'] === 'yes') {
$activePaymentMethod = 'Mobile Money';
}
 elseif (isset($options['enable_crypto_money']) && $options['enable_crypto_money'] === 'yes') {
$activePaymentMethod = 'Cryptocurrency';
}
elseif (isset($options['enable_p2p_payments']) && $options['enable_p2p_payments'] === 'yes') {
// For P2P, get the exact account name
$p2pAccounts = get_option('digages_dp_direct_p2p_accounts');
if (is_array($p2pAccounts) && !empty($p2pAccounts)) {
$activePaymentMethod = $p2pAccounts[0]['p2p_name']; // Use the first P2P account's name
}
}
// Print the active payment method name
echo esc_html($activePaymentMethod);
?>
</span>
</div>
<div class="colt-2t xcsxt text-center ticonduzs"><i class="bi bi-x digages_add-order-to-cart-button" data-nonce="<?php echo esc_attr($nonce); ?>"></i></div>
</div>
</div> 
</div>
<div class="colt dvvcsb"><!-- Top details -->
<div class="rowt">
<div class="colt-12 text-center xzzs">
<div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
    


                                <?php                                
                                    if ($digages_currency_conversion =='1')
                                    { ?>
                                    
                                <div class="colt digages-woodp-payment-popup-currency-bg">
                                    <div class="digages-woodp-payment-popup-currency-item-left">
                                        <div class="tumaz_paaeer"><?php echo esc_html__('Order #', 'direct-payments-wp') ;?><span class="orderNumberDisplay"></span><span class="orderNumberDisplaynew"></span></div>
                                        <div class="dvvcs text-truncate"><span class="tumaz_displayEmail"></span></div>
                                    </div>
                                    <div class="digages-woodp-payment-popup-currency-item-right2">
                                        <?php include(plugin_dir_path(__FILE__) . 'geocurrencies.php'); ?>
                                    </div>
                                </div>

                                  <?php  }
                                    else
                                    { ?>
                                    
                                <div class="colt digages-woodp-payment-popup-currency-bg2">
                                    <div class="digages-woodp-payment-popup-currency-item-left2" style="padding-bottom: 1px;">
                                        <div class="tumaz_paaeer"><?php echo esc_html__('Order #', 'direct-payments-wp') ;?><span class="orderNumberDisplay"></span><span class="orderNumberDisplaynew"></span></div>
                                        <div class="dvvcs text-truncate"><span class="tumaz_displayEmail"></span></div>
                                    </div> 
                                </div>

                                    <?php }
                                ?>

</div>
</div>
</div>
</div> 
<div class="lpll"></div>

<div class="colt tab-content " id="myTabContent"><!-- Top details ends --><!-- Payment details --><!-- Bank transfer content --> 
<div class="ppsj trstxt">
<?php
$paymentproofinstructions = get_option('digages_dp_popup_messages_paymentproof', __('Upload your proof of payment below - receipt or screenshot. We’ll verify and confirm your payment soon.', 'direct-payments-wp') );
echo esc_html(wp_strip_all_tags($paymentproofinstructions)) ;
?>    
</div> 
<div class="text-start kflsqq ppsj2">
<div class="trstxt rettds" id="file-upload-error"></div>
<div class="upload-container">
<div class="image-placeholder kfls" id="imagePreviewi">
<?php
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
?>
<img class="kfls digage_popimgsize" src="<?php echo esc_url($image_upl) ?>" alt="Placeholder">
<?php
// phpcs:enable
?>
</div>
<div class="rowt">
<!-- show uploaded img -->
<div class="colt-2t">
<div class="image-placeholder kflsqq " id="imagePreview">
<?php
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
?>
<img class="kfls digagagesuploadimg" id="previewImage" src="">
<?php
// phpcs:enable
?>
</div>
</div>
<div class="colt-10 d-flex align-items-center" id="uploadDetails" style="display: none;"><!-- show uploaded image --><!-- Image details -->
<div class="rowt uploaddetailsww"><!-- Image name -->
<div class="colt-11 text-start digages-leftpad">
<span id="fileName" style="font-weight: 400;font-size: 12px;line-height: 20px;color: #2C3338;"></span>
</div>
<div class="colt-1"></div><!-- Progress bar and x -->
<div class="colt-12 digages-leftpad" id="progressWrapper" style="display: none;">
<div class="rowt"> 
<div class="colt-10 text-start">
<progress id="uploadProgress" value="10" max="100" style=" border-radius: 6px;height: 6px;"></progress>
</div>
<div class="colt-2t" style="margin-top:-7px;">
<span id="cancelUpload" class="cancel-icon" style="cursor: pointer;margin-top:-15px;"><i class="bi bi-x-lg"></i></span>
</div>
</div> 
</div><!-- Progress bar and x --><!-- after upload image size and delete icon -->
<div class="colt-12 digages-leftpad">
<div class="rowt"> 
<div class="colt-10 text-start">
<div id="fileSize" style="display: none;font-weight: 400;font-size: 12px;line-height: 16px;color: #8C8F94;"></div>
</div>
<div class="colt-2t" style="margin-top:-7px;">
<span id="deleteUpload" class="delete-icon" style="display: none; cursor: pointer;margin-top:-15px;"><span class="icon-trash"></span></span>
</div>
</div> 
</div><!-- after upload image size and delete icon -->
</div>
</div><!-- image details -->
</div><!---->
<label class="file-input-container" for="screenshotFile">
<input type="file" class="form-control digage_stylenone" id="screenshotFile" accept="image/*" required style="display:none;">
<div class="text-center iiopsimg">
<div class="rowt">
<div class="colt">
<div class="tumaz_mob_tab_menu2">
<span class="tumaz_mob_tab_menu_start2">
<i class="bi bi-arrow-bar-up"></i>
<span class="chtxtdrc"><?php echo esc_html__('Choose file', 'direct-payments-wp') ;?>&nbsp;&nbsp;&nbsp;</span>
</span>
<span class="tumaz_mob_tab_menu_end2 text-end"><?php echo esc_html__('Max size: 10MB', 'direct-payments-wp') ;?></span>
</div>
</div>
</div>
</div>
</label><!---->
</div>
</div> 
</div>
<div class="colt kflsm  imageprocess"><!-- Navigation Buttons for Step 2 -->
<button type="button" class="ppopbtnq" id="sendimagedetails" disabled><?php echo esc_html__('Submit for confirmation', 'direct-payments-wp') ;?></button></div>
</div>
<div class="colt text-center qqwqm">
<span class="trstxt crtts digage_stylecursor " id="backToStep1" ><?php echo esc_html__('Show account details', 'direct-payments-wp') ;?></span> 
</div> 
 
<div class="colt text-center qqwqm kllftyesp ppsjqq"> 
<div class="trstxt rettds digagesuploaderror "></div>
</div> 
</div>
</div>
</div>
