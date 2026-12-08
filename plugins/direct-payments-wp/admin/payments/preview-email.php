<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly

// Function to render the form details page
function digages_render_preview_email() {
    ?>
<div class="tumaz-direct-container">
<div class="wrap">
<div class="digages-form-details">
<div class="rowt">

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">    
<?php include_once(plugin_dir_path(__FILE__) . 'previewtemplate.php'); 
echo wp_kses_post($headerdetails);
?>
</div>

</div>
</div>     
</div>    
</div>
    <?php
}
?>