<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function digages_dp_plugin_notice_tenpay() {
    if (get_user_meta(get_current_user_id(), 'digages_dp_plugin_notice_dismissed_tenpay', true)) {
        return;
    }
$logo = plugins_url('img/logo.svg', __FILE__);  
$dismiss = plugins_url('img/dismiss.svg', __FILE__); 
$crown = plugins_url('img/crown.svg', __FILE__);   
 
 

// Get the installation time from options
$install_time = get_option( 'digages_dp_woodp_install_time' );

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
 

    if ($count == 10) {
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
👏 10 payments milestone! Thanks for being part of our journey. Share your experience in a quick <br/>
review to help us grow and build even better features.
</div>

<div class="digages-notice-container-item1-btn">
  
<div class="">
<a href="https://wordpress.org/support/plugin/direct-payments-wp/reviews/#new-post" target="_blank"><button type="button" class="btn1">Leave a Review</button></a>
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
add_action('admin_notices', 'digages_dp_plugin_notice_tenpay');



function digages_dp_dismiss_notice_tenpay() {
    check_ajax_referer('digages-dismiss-notice', 'security');
    update_user_meta(get_current_user_id(), 'digages_dp_plugin_notice_dismissed_tenpay', true);
    wp_die();
}
add_action('wp_ajax_digages_dp_dismiss_notice_tenpay', 'digages_dp_dismiss_notice_tenpay');



?>
