<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
?>
<?php
$logo = plugins_url('../../../notice/img/logo.svg', __FILE__);    
$dismiss = plugins_url('../../../notice/img/dismiss.svg', __FILE__); 
$crown = plugins_url('../../../notice/img/crown.svg', __FILE__);   

?>

<div class="digages-plugin-notice notice is-dismissible " style="border-left-color:  #7B90FF !important;padding:0 !important;">
<div class="digages-notice-container">

<div class="digages-notice-container-item1-content">

<!-- logo -->
 
<div class="digages-notice-container-item4">
<?php
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
?> 
<img src="<?php echo esc_url($logo) ?>" />
<?php
// phpcs:enable
?>
</div>

<!--  -->

<div class="digages-notice-container-item1">

<div>
🎉 Congrats! Use the 
<a href="https://digages.com/article/setting-up-direct-payments-wp/" target="_blank">getting started guide</a> to easily set up and start receiving direct payments. Would <br/>
you agree to share general usage data to help improve the plugin for everyone?
</div>

<div class="digages-notice-container-item1-btn">

<div class="">
<?php
// Generate nonce-protected URL for "I Will Help"
$yes_url = wp_nonce_url(
add_query_arg('digages_dp_data_usage_action', 'yes'),
'digages_dp_data_usage_action_nonce'
);
?>
<a href="<?php echo esc_url($yes_url); ?>">
<button type="button" class="btn1">Yes, I agree</button>
</a>
</div>


<div class="">
<?php
// Generate nonce-protected URL for "I Don’t Help"
$no_url = wp_nonce_url(
add_query_arg('digages_dp_data_usage_action', 'no'),
'digages_dp_data_usage_action_nonce'
);
?>
<a href="<?php echo esc_url($no_url); ?>">
<button type="button" class="btn2">No, Thanks</button>
</a>
</div>

<div class="">
<a href="admin.php?page=direct-payment" target="_blank"><button type="button" class="btn2">Dashboard</button></a>
</div>
<div class="">
<a href="admin.php?page=digages-manage-forms" target="_blank"><button type="button" class="btn2">Forms</button></a>
</div>
<div class="">
<a href="admin.php?page=direct-payment-settings" target="_blank"><button type="button" class="btn2">Settings</button></a>
</div> 


<?php 
        $aakey = get_option('digages_dpwp_activation_key');
        if(!$aakey)
        {
            ?>
           <div class="">
<a href="https://digages.com/direct-payments-wp" target="_blank">
<button class="btn2">
<div>
<?php
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
?> 
<img src="<?php echo esc_url($crown) ?>" />
<?php
// phpcs:enable
?>
</div>
<div>
Buy PRO
</div>
</button></a>
</div>

            <?php
        }
?>   



</div>
</div>


</div>


<div class="digages-notice-container-item3">
<div class="digages-notice-container-item1-btn-dismiss">
<a href="#" class="digages-dismiss-notice-firstpay">
<?php
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
?> 
<img src="<?php echo esc_url($dismiss) ?>" />
<?php
// phpcs:enable
?>
</a>
</div>
</div>


</div>
</div> 


<!--  -->
