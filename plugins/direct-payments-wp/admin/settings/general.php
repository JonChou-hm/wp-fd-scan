<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly
 
 
?>
<div class="tumaz-direct-container">
<div class="wrap"> 
    
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<h3>General Settings</h3>
</div>
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
Configure the core settings for Direct Payments.<br/><br/>
</div>

</div>
</div>

<form method="post" action="options.php">
<?php
settings_fields('digages_direct_payment_settings_group');
do_settings_sections('digages_direct_payment_settings_group');

$digages_settings = get_option('digages_direct_payments_settings', []); 
if (!is_array($digages_settings)) {
    $digages_settings = []; // Ensure it is an array
}
$bank_transfers = "bank_transfers"; 
$mobile_money = "mobile_money";
$crypto_money = "crypto_money";
$p2p_payments = "p2p_payments";
$email_notifications = "email_notifications";
$payment_confirmations = "payment_confirmations";
//$accent_color = "#222222";
$auto_cancel_pending = "auto_cancel_pending";

$enable_telegram = "enable_telegram"; 
$enable_telegram_proof = "enable_telegram_proof"; 

$enable_payment_proof = "enable_payment_proof";
?>

<!-- currencyList -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Default Currency</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php 
$digages_currencies = get_option('digages_direct_payments_currencies'); 
?>
<label class="digages-settings-inputs">
<select id="currencyList" class="custom-plugin-select2" style="width:100px" name="digages_direct_payments_currencies"> 
<?php include_once(plugin_dir_path(__FILE__) . 'currencies.php'); ?>
</select>
</label><br/>
    <div class="digages-settings-spaces">Choose the currency for transactions and payments.</div>
    <br/>

</div>

</div>
</div>



<!-- Payout Methods Available section -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Payout Methods Available</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php 
$bank_transfers_check = in_array($bank_transfers, $digages_settings) ? 'checked' : ''; 
$mobile_money_check = in_array($mobile_money, $digages_settings) ? 'checked' : '';
$crypto_money_check = in_array($crypto_money, $digages_settings) ? 'checked' : '';
$p2p_payments_check = in_array($p2p_payments, $digages_settings) ? 'checked' : '';
$email_notifications_check = in_array($email_notifications, $digages_settings) ? 'checked' : '';
$payment_confirmations_check = in_array($payment_confirmations, $digages_settings) ? 'checked' : ''; 
?>
<label class="digages-settings-inputs">
    <input type="checkbox" class="digages-admininput" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($bank_transfers); ?>" <?php echo esc_attr($bank_transfers_check); ?> >
    Enable Bank Transfer</label><br/>
    <div class="digages-settings-spaces">Accept payments to your bank accounts directly. Configure <a href="./admin.php?page=direct-payment-settings&tab=bank_transfer" class="digageslinka">Bank Transfer</a>. </div> 

<label class="digages-settings-inputs">
    <input type="checkbox" class="digages-admininput" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($mobile_money); ?>" <?php echo esc_attr($mobile_money_check); ?> >
    Enable Mobile Money</label><br/>
    <div class="digages-settings-spaces">Accept payments through mobile money platforms. Configure <a href="./admin.php?page=direct-payment-settings&tab=mobile_money" class="digageslinka">Mobile Money</a>. </div>

    <label class="digages-settings-inputs">
    <input type="checkbox" class="digages-admininput" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($crypto_money); ?>" <?php echo esc_attr($crypto_money_check); ?> >
    Enable Crypto payments</label><br/>
    <div class="digages-settings-spaces">Accept payments via Cryptocurrency. Configure 
    <?php
    
    $tab_url = add_query_arg( 
        [ 
            'page' => 'direct-payment-settings', 
            'tab' => 'crypto', 
            '_wpnonce' => wp_create_nonce( 'digages_direct_payments_nonce' ) // Generate nonce
        ], 
        admin_url( 'admin.php' ) 
    );
    ?>    
    <a href="<?php echo  esc_url( $tab_url ); ?>" class="digageslinka" >Crypto</a>. </div>

    
<label class="digages-settings-inputs">
    <input type="checkbox" class="digages-admininput" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($p2p_payments); ?>" <?php echo esc_attr($p2p_payments_check); ?> >
    Enable Peer-to-Peer payments</label><br/>
    <div class="digages-settings-spaces">Accept payments via peer-to-peer apps like Venmo, Zelle, GCash e.tc. Configure <a href="./admin.php?page=direct-payment-settings&tab=peer_to_peer" class="digageslinka">Peer-to-Peer</a>. </div>
 
    <div class="container-fluid-fluid text-start digages_settings_notice_topspace upgrbgtum digages_settings_notice">
                    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
                    <div class="colt upgrbgtumtxt">Only 1 payment method is allowed in the Free version. Upgrade to Pro  to unlock all methods and more features.
                    </div>
                    <div class="colt"><a href="https://digages.com/direct-payments-wp" target="_blank"><button type="button" class="trddbtn">Upgrade to Pro</button></a></div> 
                    </div>
                    </div>
                <br/> 

<br/>
</div>

</div>
</div>



 
<!-- Wadsow AI --> 
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">
<div class="digages-wpdp-general-ai"><div>AI Auto-confirmation</div><div class="digages-wpdp-general-ai-text">New</div></div>
</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php 
$enable_wadsowai_check = in_array($enable_wadsowai, $digages_settings) ? '' : ''; 
?>
<label class="digages-settings-inputs">
    <input type="checkbox" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($enable_wadsowai); ?>" <?php echo esc_attr($enable_wadsowai_check); ?> disabled>
    Enable AI-Powered Payment Confirmation</label><br/>
    <div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp/" target="_blank">Upgrade to PRO</a> to automatically verify incoming payments and confirm orders using WadSow AI, reducing manual checks and speeding up fulfillment.</div> 
  

<br/>
</div>

</div>
</div>




<!-- telegram --> 
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Telegram alerts</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php 
$enable_telegram_check = in_array($enable_telegram, $digages_settings) ? 'checked' : ''; 
$enable_telegram_proof_check = in_array($enable_telegram_proof, $digages_settings) ? 'checked' : ''; 
?>
<label class="digages-settings-inputs">
    <input type="checkbox" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($enable_telegram); ?>" <?php echo esc_attr($enable_telegram_check); ?> >
    Enable Telegram notifications</label><br/>
    <div class="digages-settings-spaces">Get alerts to telegram for every payment received. </div> 

  
<?php 
$enable_telegram_proof_check = ' '; 
    ?>
    
<label class="digages-settings-inputs">
    <input type="checkbox" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($enable_telegram_proof); ?>" <?php echo esc_attr($enable_telegram_proof_check); ?> disabled >
    Enable payment confirmations via Telegram</label><br/>

    <div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka">Upgrade to Pro</a> to enable payment confirmation via Telegram </div>
  

<br/>
</div>

</div>
</div>


<!-- Telegram ID -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Telegram Chat ID</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$telegram_id = get_option('digages_direct_payments_telegram_id'); 
?>

<div class="rowt">
<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<input type="text" name="digages_direct_payments_telegram_id" value="<?php echo esc_attr($telegram_id); ?>" >
</div>

<br/>

<div class="digages-settings-spaces">To get your Chat ID, send /start to <a href="https://t.me/DigagesBot" target="_blank" class="digageslinka" >@DigagesBot</a> on Telegram</div>
 
 </div>

</div>

</div>
</div>

<br/>



<!-- telegram --> 
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Payment Proof</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php 
$enable_payment_proof_check = in_array($enable_payment_proof, $digages_settings) ? 'checked' : '';  
?>
<?php 
$enable_payment_proof_check = 'checked';  
    ?> 
<label class="digages-settings-inputs">
    <input type="checkbox" class="digages_enable_payment_proof" name="digages_direct_payments_settings[]" value="<?php echo esc_attr($enable_payment_proof); ?>" <?php echo esc_attr($enable_payment_proof_check); ?> disabled>
    Collect payment proof from customers</label><br/>  

    <div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka" >Upgrade to Pro</a> to make payment proof upload optional. </div> 
 
<br/>
</div>

</div>
</div> 


<!-- Accent color section -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Accent color</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$digages_accent_color = get_option('digages_direct_payments_accent_color'); 
//$accent_color_check = in_array($accent_color, $digages_accent_color) ? 'checked' : ''; 
?>

<div class="rowt">

<div class="colt-1 colt-sm-1 colts-md-1 colts-lg-1">
<input type="color" class="digagescolorpickpreview" name="digages_direct_payments_accent_color" value="<?php echo esc_attr($digages_accent_color) ? esc_attr($digages_accent_color) : '#222222'; ?>" > 
<input type="hidden" name="wdigages_direct_payments_accent_color" value="<?php echo esc_attr($digages_accent_color) ? esc_attr($digages_accent_color) : '#222222'; ?>"> 

</div>
<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<input type="text" value="<?php echo esc_attr($digages_accent_color) ? esc_attr($digages_accent_color) : '#222222'; ?>" readonly>
</div>

<br/>
 
 <div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka" >Upgrade to Pro</a> to change the accent colors of your payment popup.</div> 


 </div>

</div>

</div>
</div>

<br/>

<!-- Auto-cancel pending payments section -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Auto-cancel pending payments</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php   
$digages_cancel_pending = get_option('digages_direct_payments_cancel_pending'); 
$digages_cancel_pending_days = get_option('digages_direct_payments_cancel_pending_days'); 
?> 

<div class="rowt">
<div class="colt-2t colt-sm-2t colts-md-2t colts-lg-2t">
<input type="number" name="digages_direct_payments_cancel_pending" value="<?php echo esc_attr($digages_cancel_pending); ?>" placeholder="N/A" style="width:100px;">
</div>
<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<select name="digages_direct_payments_cancel_pending_days">
<option value="Days">Days</option>
</select>
</div>
<br/>
<div class="digages-settings-spaces">Set time to auto-cancel pending payments. Leave empty to disable auto-cancel</div>
 </div>

</div>

</div>
</div>


 






<?php submit_button('Save Changes'); ?>
</form>
</div>

</div>