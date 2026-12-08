<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly
?>
<div class="rowt">

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-txtcolor">    
Form name
</div>

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-txt">    
<?php echo esc_html($form_data['name']); ?>
</div>

<div class="digages-form-details-left-border">    
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-copy">    
<div class="rowt">

<div class="colt-10 colt-sm-10 colts-md-10 colts-lg-10 digages-form-details-txtcolor"> 
<span class="copy-target">[digagesdp_form id="<?php echo esc_attr($form_id); ?>"]</span>
</div>

<div class="colt-2t colt-sm-2t colts-md-2t colts-lg-2t text-end">   
<span class="copy-trigger"><img src="<?php echo esc_url($image_url); ?>" /></span>
</div>

</div>     
</div>     
</div>



<!-- currency -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-left-border">    
<div class="rowt">

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 digages-form-details-txtcolor">    
Currency
</div>

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 text-end">    
<?php echo esc_html($form_data['fields']['currency']); ?>
</div>

</div>     
</div>


<!-- Amount -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-left-border">    
<div class="rowt">

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 digages-form-details-txtcolor">    
Amount
</div>

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 text-end">
<?php 
if($form_data['fields']['amount'] >0)
{
    echo esc_html(number_format((float) $form_data['fields']['amount'], 2));
}
else
{
    echo '-';
}
 ?>
</div>

</div>     
</div>



<!-- Submit button -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-left-border">    
<div class="rowt">

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 digages-form-details-txtcolor">    
Submit button
</div>

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 text-end">    
<?php echo esc_html($form_data['fields']['submit_text']); ?>
</div>

</div>     
</div>



<!-- redirect url -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-left-border">    
<div class="rowt">

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 digages-form-details-txtcolor">    
Redirect URL
</div>

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 text-end">  
<?php echo esc_html($form_data['fields']['redirect_url']); ?>
</div>

</div>     
</div>




<!-- phone number -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-left-border">    
<div class="rowt">

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 digages-form-details-txtcolor">    
Phone number
</div>

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 text-end">  
<?php 
if ($form_data['fields']['phone'] === true)
{
echo 'Yes'; 
}
else
{
echo '-';
}
?>
</div>

</div>     
</div>




<!-- description -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-left-border">    
<div class="rowt">

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 digages-form-details-txtcolor">    
Payment description
</div>

<div class="colt-6 colt-sm-6 colts-md-6 colts-lg-6 text-end">  
<?php
if ($form_data['fields']['description'] === true)
{
echo 'Yes'; 
}
else
{
echo '-';
}
?>
</div>

</div>     
</div>



<!-- buttons -->
 <div class="digages-form-detailstr">
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">    
<div class="rowt">

<div class="colt">
        <button type="button" class="digages-form-details-editbtn edit edit-form eedtbt digages-onboard-addacnt-add-btn digages-onboard-addacnt-popup-trigger" data-target="addform" id="add-new-form" 
                    data-id="<?php echo esc_attr($form_id); ?>"
                    data-name="<?php echo esc_html($form_data['name']); ?>"
                    data-amount="<?php echo esc_html($form_data['fields']['amount']); ?>"
                    data-submit-text="<?php echo esc_html($form_data['fields']['submit_text']); ?>"
                    data-redirect-url="<?php echo esc_html($form_data['fields']['redirect_url']); ?>"
                    data-currency="<?php echo esc_html($form_data['fields']['currency']); ?>"
                    data-phone="<?php echo $form_data['fields']['phone'] ? 'true' : 'false'; ?>"
                    data-description="<?php echo $form_data['fields']['description'] ? 'true' : 'false'; ?>">
                Edit form 
        </button>
    </div>
<div class="colt">
        <button type="button" class="digages-form-details-deletebtn delete delete-form eedtbt" data-id="<?php echo esc_attr($form_id); ?>"> 
        <i class="bi bi-trash3"></i> Delete</button>
    </div>

</div>     
</div>     
</div>



</div>     
<?php

   wp_enqueue_script('payment-methodsxs', plugin_dir_url(__FILE__) . '../../assets/js/adminformidcopy.js', array('jquery'), time(), true);
 
 ?>
