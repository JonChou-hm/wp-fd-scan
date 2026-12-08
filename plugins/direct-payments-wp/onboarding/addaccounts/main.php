<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }

$logo = plugins_url('../assets/img/logo1.svg', __FILE__); 
$bank= plugins_url('../assets/img/bank.svg', __FILE__); 
$crypto = plugins_url('../assets/img/crypto.svg', __FILE__); 
$mobile = plugins_url('../assets/img/mobile.svg', __FILE__); 
$p2p = plugins_url('../assets/img/p2p.svg', __FILE__); 

// Fetch saved bank accounts from the database or settings
$saved_bank_accounts = get_option('digages_dp_direct_bank_accounts', array());
$saved_crypto_accounts = get_option('digages_dp_direct_crypto_accounts', array());
$saved_mobile_accounts = get_option('digages_dp_direct_mobile_accounts', array());
$saved_p2p_accounts = get_option('digages_dp_direct_p2p_accounts', array()); 


$currencies = '';
$multi_currency_system = get_option('digages_multi_currency_system', 'default');
if($multi_currency_system == 'yaycurrency')
{
  
if ( function_exists( 'digages_yay_currency_get_serialized' ) ) {
    $currencies = digages_yay_currency_get_serialized();
} 
else 
{
  $currencies = get_option( 'digages_fiat_currencies', [] ); 
}
}
else
{
  $currencies = get_option( 'digages_fiat_currencies', [] ); 
}

$convertoptiondb = get_option( 'digages_crypto_transfer_convert' );
$countries = digages_dpwp_countries();  
$all_currencies = digages_dpwp_currencies();
$limits = count($saved_bank_accounts) + count($saved_mobile_accounts) + count($saved_crypto_accounts) + count($saved_p2p_accounts);

include(plugin_dir_path(__FILE__) . 'bank/paywall.php'); 

?>
<div class="digages-onboard-main-container" id="digages-content">
<div class="digages-onboard-progress3"></div>
<div class="digages-onboard-container-topme">
    
        <div class="">
        <div class="digages-onboard-logo-part-container">
        <div class=""><?php
        // phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
        ?>
        <img class="digages-onboard-logo-top" src="<?php echo esc_url($logo) ?>" alt="logo">
        <?php
        // phpcs:enable
        ?></div>
        <div class="digages-onboard-logo-part">Direct Payments</div>
        </div>
        </div>

        <div class=""><a href='admin.php?page=wc-settings&tab=checkout&section=digages_direct_payments' class="digages-onboard-skip-setup-top">Skip guided setup</a></div>
</div>

 
<div class="digages-onboard-mainnewconta">

<div class="digages-onboard-headertxt">
Add your accounts
</div>
<div class="digages-onboard-newconta">
<div class="digages-onboard-newtxt">
Click the <span class="digages-onboard-addacntbold">Add account</span> button to add your bank account, mobile money, crypto wallet address, and P2P account.
</div> 

<!-- choose interest -->


    <style>
    </style>

    <div> 

        <!-- <div class="digages-onboard-addacnt-info">
            <span>Type: <strong>Free</strong></span>
            <span>
        <div class="digages-onboard-addacnt-infofill">
            <div class="digages-onboard-addacnt-infofillitemfr"></div> 
            <div class="digages-onboard-addacnt-infofillitem digages-onboard-addacnt-infofillitembg digages-onboard-addacnt-infofillitemfr"></div> 
            <div class="digages-onboard-addacnt-infofillitem digages-onboard-addacnt-infofillitembg"></div> 
            <div class="digages-onboard-addacnt-infofillitem"></div> 
            <div class="digages-onboard-addacnt-infofillitem2"></div>
        </div></span>
            <span>Limits: <strong>/4 accounts</strong></span>
        </div> -->
        
        <details class="digages-onboard-addacnt-checked" open>
            <summary> 
                <div class="digages-onboard-addacnt-summarytxtalign"><div class="digages-onboard-addacnt-radio" onclick="toggleRadio(event, this)"></div> <div>Bank Accounts</div></div> 
                <div class="digages-onboard-addacnt-summarytxtalign2"><div class="digages-onboard-addacnt-count"><?php echo count($saved_bank_accounts);?></div><div class="digages-onboard-addacnt-chevron"></div></div> 
                </summary> 
            <?php include(plugin_dir_path(__FILE__) . 'bank/addeddetails.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'bank/add.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'bank/edit.php'); ?>
            
        </details>
        
        <details>
            <summary> 
                <div class="digages-onboard-addacnt-summarytxtalign"><div class="digages-onboard-addacnt-radio" onclick="toggleRadio(event, this)"></div> <div>Mobile Money Accounts</div></div> 
                <div class="digages-onboard-addacnt-summarytxtalign2"><div class="digages-onboard-addacnt-count"><?php echo count($saved_mobile_accounts);?></div><div class="digages-onboard-addacnt-chevron"></div></div> 
            </summary>
            <?php include(plugin_dir_path(__FILE__) . 'mobile/addeddetails.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'mobile/add.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'mobile/edit.php'); ?>
        </details>
        
        <details>
            <summary> 
                <div class="digages-onboard-addacnt-summarytxtalign"><div class="digages-onboard-addacnt-radio" onclick="toggleRadio(event, this)"></div> <div>Crypto Wallet Addresses</div></div> 
                <div class="digages-onboard-addacnt-summarytxtalign2"><div class="digages-onboard-addacnt-count"><?php echo count($saved_crypto_accounts);?></div><div class="digages-onboard-addacnt-chevron"></div></div> 
            </summary>
            
            <?php include(plugin_dir_path(__FILE__) . 'crypto/addeddetails.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'crypto/add.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'crypto/edit.php'); ?>
        </details>
        
        <details>
            <summary> 
                <div class="digages-onboard-addacnt-summarytxtalign"><div class="digages-onboard-addacnt-radio" onclick="toggleRadio(event, this)"></div> <div>Peer-to-Peer (P2P) Accounts</div></div> 
                <div class="digages-onboard-addacnt-summarytxtalign2"><div class="digages-onboard-addacnt-count"><?php echo count($saved_p2p_accounts);?></div><div class="digages-onboard-addacnt-chevron"></div></div> 
            </summary>
            
            <?php include(plugin_dir_path(__FILE__) . 'p2p/addeddetails.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'p2p/add.php'); ?>
            <?php include(plugin_dir_path(__FILE__) . 'p2p/edit.php'); ?>
        </details>
        
    </div> 

    
    
    

    <!-- Continue button -->

<div>
    <button class="digages-onboard-continuebtn" data-page='methods'>Continue</button>
</div> 
    

</div>


    

</div>
