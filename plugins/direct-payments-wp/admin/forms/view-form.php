<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

// Function to render the form details page
function digages_render_view_form() {
    // Check if the form ID is provided in the URL

    $digages_page_title = 'Forms Details'; 
    $image_url = plugins_url('../../assets/img/formcopy.svg', __FILE__); 
    include_once(plugin_dir_path(__FILE__) . '../settings/header.php');

    // Sanitize the form ID
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended 
    $form_id = isset($_GET['form_id']) ? sanitize_text_field(wp_unslash($_GET['form_id'])) : '';

    // Retrieve the saved forms
    $forms = get_option('digages_dp_saved_forms', []);

    // Check if the form exists
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended 
    if (!isset($forms[$form_id])) {
        echo '<div class="notice notice-error"><p>Form not found!</p></div>';
        return;
    }

    // Get the form data
    $form_data = $forms[$form_id];
    ?> 

<div class="tumaz-direct-container custom-sidebard custom-admin-paged">
    <div class="wrap">
        <div class="digages-form-details">
<div class="rowt">

<div class="colt-4 colt-sm-4 colts-md-4 colts-lg-4 digages-form-details-left-bg custom-admin-page">    
<?php include_once(plugin_dir_path(__FILE__) . 'view-form-left.php'); ?>
</div>
 
<div class="colt-8 colt-sm-8 colts-md-8 colts-lg-8">    
<?php include_once(plugin_dir_path(__FILE__) . 'form-payments.php'); ?>
</div>


</div>


       

</div>     
</div>    
</div>


<?php


include_once(plugin_dir_path(__FILE__) . 'pop.php');

 wp_enqueue_style('view-form-css', plugin_dir_url(__FILE__) . '../../assets/css/viewform.css', array(), time(), 'all');
   
}

?>