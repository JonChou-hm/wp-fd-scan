<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
function digages_dp_plugin_notice_available() {
    if (get_user_meta(get_current_user_id(), 'digages_dp_plugin_notice_dismissed_available', true)) {
        return;
    }
$logo = plugins_url('img/logo.svg', __FILE__);  
$dismiss = plugins_url('img/dismiss.svg', __FILE__); 
$crown = plugins_url('img/crown.svg', __FILE__);   
$current_page = get_option('digages_dp_current_page');
$valid_pages = ['available'];

if (in_array($current_page, $valid_pages, true)) 
    {
    ?>
    
<div class="digages-plugin-notice notice is-dismissible " style="border-left-color:  #7B90FF !important;padding:0 !important;">
<div class="digages-notice-container">

<div class="digages-notice-container-item1 digages-notice-container-item1ss">

<div class="digages-notice-container-item1-txt2">
Direct Payments for Woocommerce Configuration • <span class="digages-notice-blue">2/5</span>
</div>
<div class="">
With Direct Payments for Woocommerce, you can receive payments via bank transfer, mobile money, crypto and peer-to-peer (P2P) platforms.
</div>

<div class="digages-notice-container-item1-btn">

<div class="">
    <?php
// Create a secure nonce for the onboarding page
$nonce = wp_create_nonce('digages_dp_onboarding_nonce');

// Build redirect URL with nonce appended
$redirect_url = add_query_arg(
    array(
        'page'     => 'digages-woodp-onboarding',
        '_wpnonce' => $nonce,
    ),
    admin_url('admin.php')
);
?>

<a href="<?php echo esc_url($redirect_url); ?>"><button type="button" class="btn1">Continue Setup</button></a>

</div>
<div class="digages-notice-container-item1-btn-dismiss">
<a href="#" class="digages-dismiss-notice-available">
<div>
<?php
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
?> 
<img src="<?php echo esc_url($dismiss) ?>" />
<?php
// phpcs:enable
?>
</div>
<div>
Dismiss
</div>
</a>
</div>

</div>
</div>


<div class="digages-notice-container-item2">
<?php
// phpcs:disable PluginCheck.CodeAnalysis.ImageFunctions.NonEnqueuedImage
?> 
<img src="<?php echo esc_url($logo) ?>" />
<?php
// phpcs:enable
?>
</div>


</div>
</div> 
<?php
    }

}
add_action('admin_notices', 'digages_dp_plugin_notice_available');


function digages_dp_dismiss_notice_available() {
    check_ajax_referer('digages-dismiss-notice', 'security');
    update_user_meta(get_current_user_id(), 'digages_dp_plugin_notice_dismissed_available', true);
    wp_die();
}
add_action('wp_ajax_digages_dp_dismiss_notice_available', 'digages_dp_dismiss_notice_available');


?>
