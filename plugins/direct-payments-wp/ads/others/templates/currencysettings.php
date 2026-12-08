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
    🚀 Welcome! Start by visiting the Settings page to configure your currency, payment methods, and other key options for smooth setup and payments.
</div>

<div class="digages-notice-container-item1-btn">

<div class="">
    <?php
// Build the base admin page URL
$base_url = admin_url('admin.php?page=direct-payment-settings');

// Add your custom query argument
$url_with_arg = add_query_arg('digages_dp_data_usage_action', 'yes', $base_url);

// Add a security nonce to the URL
$yes_url = wp_nonce_url($url_with_arg, 'digages_dp_data_usage_action_nonce');

// Output the final link
?>
<a href="<?php echo esc_url($yes_url); ?>">
    <button type="button" class="btn1">Go to settings</button>
</a>
 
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
