<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function digages_dp_plugin_notice_firstpay() {
    if (get_user_meta(get_current_user_id(), 'digages_plugin_notice_dismissed_firstpay', true)) {
        return;
    }
$logo = plugins_url('img/logo.svg', __FILE__);  
$dismiss = plugins_url('img/dismiss.svg', __FILE__); 
$crown = plugins_url('img/crown.svg', __FILE__);   
 
// Get the installation time from options
$install_time = get_option( 'digages_dp_woodp_install_time');

// Convert to timestamp for comparison
$install_timestamp = strtotime( $install_time );

// Define statuses and payment method

  
global $wpdb;

$table_name = $wpdb->prefix . 'digages_direct_payment';   // wp_digages_direct_payment
 
$sql = $wpdb->prepare(
    "
    SELECT COUNT(*) 
    FROM `$table_name`
    WHERE `created_at` >= %s
    ",
    date( 'Y-m-d H:i:s', $install_timestamp )   // MySQL datetime format
);

$count = (int) $wpdb->get_var( $sql ); 
 
 
// Uncomment to output count
// echo $count;

if ($count == 1) {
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
🥳 Cheers to your first payment! You can confirm or cancel it right from your dashboard. Need help? <br/>
Check out our <a href="https://digages.com/article/setting-up-direct-payments-wp/" target="_blank">step-by-step guide.</a>
</div>

<div class="digages-notice-container-item1-btn">

<div class="">
<a href="admin.php?page=direct-payment"><button type="button" class="btn1">Manage Payments</button></a>
</div>


<div class="">
<a href="https://wordpress.org/support/plugin/direct-payments-wp/reviews/#new-post" target="_blank"><button type="button" class="btn2">Leave a Review</button></a>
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
<?php
    }

}
add_action('admin_notices', 'digages_dp_plugin_notice_firstpay');


function digages_dp_dismiss_notice_firstpay() {
    check_ajax_referer('digages-dismiss-notice', 'security');
    update_user_meta(get_current_user_id(), 'digages_dp_plugin_notice_dismissed_firstpay', true);
    wp_die();
}
add_action('wp_ajax_digages_dp_dismiss_notice_firstpay', 'digages_dp_dismiss_notice_firstpay');

?>
