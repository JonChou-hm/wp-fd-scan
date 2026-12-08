<?php
if (!defined('ABSPATH')) exit; // Exit if accessed directly
?>
<div class="tumaz-direct-container">
<div class="wrap"> 
 
<div class="container-fluid text-start ">
<div class="rowt">
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<h3>Emails</h3>
</div>
</div>
</div>

        <form method="post" action="options.php">
<?php
settings_fields('digages_direct_payment_emailsettings_group');
do_settings_sections('digages_direct_payment_emailsettings_group');

$digages_email_settings = get_option('digages_direct_email_settings', []); 
if (!is_array($digages_email_settings)) {
    $digages_email_settings = []; // Ensure it is an array
}
$email_notifications = "email_notifications";
$payment_confirmations = "payment_confirmations";
$digages_notification_emails = get_option('digages_direct_email_notifications_id', get_option('admin_email'));
if (empty($digages_notification_emails)) {
    $digages_notification_emails = get_option('admin_email');
}
?>

<div class="container-fluid text-start ">
<div class="rowt">
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<div class="digages-settings-bold-text">Email Sender Options<br/><br/></div>
</div>
</div>
</div>


<!-- currencyList -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">"From" name</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$digages_email_from = get_option('digages_direct_payments_email_from'); 
?>    
<label class="digages-settings-inputs">
<input type="text" name="digages_direct_payments_email_from" value="<?php echo esc_attr($digages_email_from) ? esc_attr($digages_email_from) : 'Digages LLC'; ?>" placeholder="Digages LLC" >
 </label><br/><br/> 
</div>

</div>
</div>


<!-- currencyList -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">"From" address</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$digages_email_address = get_option('digages_direct_payments_email_address'); 
?>    
<label class="digages-settings-inputs">
<input type="email" name="digages_direct_payments_email_address" value="<?php echo esc_attr($digages_email_address) ? esc_attr($digages_email_address) : 'info@digages.com'; ?>">
 </label><br/> 
</div>

</div>
</div>

<br/>
<hr/>
<br/>



<div class="container-fluid text-start ">
<div class="rowt">
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<div class="digages-settings-bold-text">Admin Emails<br/><br/></div>
<div class="">Manage notifications sent to administrators for payment activities<br/><br/></div>
</div>
</div>
</div>


<!-- Payment settings section -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Payment settings</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7">  
<?php  
$email_notifications_check = in_array($email_notifications, $digages_email_settings) ? 'checked' : '';
$payment_confirmations_check = in_array($payment_confirmations, $digages_email_settings) ? 'checked' : ''; 
?>
<label class="digages-settings-inputs">
    <input type="checkbox" name="digages_direct_email_settings[]" value="<?php echo esc_attr($email_notifications); ?>" <?php echo esc_attr($email_notifications_check); ?> >
    Enable email notifications</label><br/>
    <div class="digages-settings-spaces">Get alerts to the configured email recipients for every payment received</div>
    <label class="digages-settings-inputs">
<input type="text" class="accent-color-readonly" name="digages_direct_email_notifications_id" value="<?php echo esc_attr($digages_notification_emails); ?>" placeholder="<?php echo esc_attr(get_option('admin_email')); ?>" readonly>
 </label><br/>
 <div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka">Upgrade to Pro</a>  to add multiple emails for notification
 </div><br/>

<label class="digages-settings-inputs">
    <input type="checkbox" name="digages_direct_email_settings[]" value="<?php echo esc_attr($payment_confirmations); ?>" <?php echo esc_attr($payment_confirmations_check); ?> disabled readonly>
    Enable payment confirmations via emails </label><br/> 
<div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka">Upgrade to Pro</a> to enable email payment confirmation.</div><br/>

</div>

</div>
</div>

 <hr/>
 <br/>


 <div class="container-fluid text-start ">
<div class="rowt">
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<div class="digages-settings-bold-text">Payment Receipts<br/><br/></div>
<div class="">Customize the payment receipt emails sent to customers as confirmation of their payments. <a href="./admin.php?page=direct-payment-preview-email" target="_blank" class="digageslinka" >Click here to preview receipt</a><br/><br/></div>
</div>
</div>
</div>


<!-- Payment settings section -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Enable reciepts</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$enable_reciepts = "enable_reciepts";
$enable_reciepts_check = in_array($enable_reciepts, $digages_email_settings) ? 'checked' : '';
?>
<label class="digages-settings-inputs">
    <input type="checkbox" name="digages_direct_email_settings[]" value="<?php echo esc_attr($enable_reciepts); ?>" <?php echo esc_attr($enable_reciepts_check); ?> >
    Enable customer reciepts</label><br/><br/>
</div>

</div>
</div>

 


<!-- currencyList -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Business logo</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$digages_business_logo = get_option('digages_direct_payments_business_logo'); 
?>    
<label class="digages-settings-inputs">
<input type="text" class="accent-color-readonly" id="digages_direct_payments_business_logo" name="digages_direct_payments_business_logo" value="<?php echo esc_attr($digages_business_logo); ?>" placeholder="Upload or choose an image" readonly>
 </label><br/> 
 <button type="button" class="button" >Upload logo</button>
 <button type="button" class="button" >Remove</button>
 <div id="digages_business_logo_preview" style="margin-top:10px;">
<?php if (!empty($digages_business_logo)) : ?>
    <img src="<?php echo esc_url($digages_business_logo); ?>" alt="Business logo preview" style="max-width:180px;height:auto;">
<?php endif; ?>
 </div>
 <div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka">Upgrade to Pro</a> to upload your business logo for customer receipt</div>
</div>

</div>
</div>



<!-- currencyList -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Support email</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$digages_support_email = get_option('digages_direct_payments_support_email'); 
?>
<label class="digages-settings-inputs">
<input type="text" name="digages_direct_payments_support_email" value="<?php echo esc_attr($digages_support_email) ? esc_attr($digages_support_email) : 'support@digages.com'; ?>" >
 </label><br/><br/> 
</div>

</div>
</div>



<!-- currencyList -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Footer text</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
 
<?php  
$digages_footer_text = get_option('digages_direct_payments_footer_text'); 
?>   
<label class="digages-settings-inputs">
<input type="text" name="digages_direct_payments_footer_text" value="<?php echo esc_attr($digages_footer_text) ? esc_attr($digages_footer_text) : '© {site_title} - Powered by {Direct Payments WP}'; ?>" >
 </label><br/> <br/>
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
$digages_accent_color = get_option('digages_direct_payments_email_accent_color'); 
//$accent_color_check = in_array($accent_color, $digages_accent_color) ? 'checked' : ''; 
?>

<div class="rowt">
<div class="colt-1 colt-sm-1 colts-md-1 colts-lg-1">
<input type="color" class="accent-color-readonly" name="digages_direct_payments_email_accent_color" value="<?php echo esc_attr($digages_accent_color) ? esc_attr($digages_accent_color) : '#222222'; ?>" readonly> 
</div>
<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<input type="text" value="<?php echo esc_attr($digages_accent_color) ? esc_attr($digages_accent_color) : '#222222'; ?>" readonly>
</div>
<br/>
<div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka" >Upgrade to Pro</a> to change the accent color of your payment receipts</div><br/>
</div>
</div>

</div>
</div>




<!-- Accent color section -->
<div class="container-fluid text-start ">
<div class="rowt">

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<div class="digages-settings-bold-text">Link color</div>
</div>

<div class="colt-8 colt-sm-7 colts-md-7 colts-lg-7"> 
<?php  
$digages_link_color = get_option('digages_direct_payments_link_color'); 
//$accent_color_check = in_array($accent_color, $digages_accent_color) ? 'checked' : ''; 
?>

<div class="rowt">
<div class="colt-1 colt-sm-1 colts-md-1 colts-lg-1">
<input type="color" class="accent-color-readonly" name="digages_direct_payments_link_color" value="<?php echo esc_attr($digages_link_color) ? esc_attr($digages_link_color) : '#222222'; ?>" readonly> 
</div>
<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3">
<input type="text" value="<?php echo esc_attr($digages_link_color) ? esc_attr($digages_link_color) : '#222222'; ?>" readonly>
</div>
<br/>
<div class="digages-settings-spaces"><a href="https://digages.com/direct-payments-wp" target="_blank" class="digageslinka" >Upgrade to Pro</a> to change the link color of your payment receipts</div><br/>
</div>


</div>

</div>
</div>



<div class="container-fluid text-start ">
<div class="rowt">
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12">
<?php submit_button('Save Changes'); ?>
</div>
</div>
</div>



</form>
</div>

</div>
<script>
jQuery(function($) {
    var logoFrame;
    var allowedExtensions = ['jpg', 'jpeg', 'png'];

    $('#digages_upload_business_logo').on('click', function(e) {
        e.preventDefault();

        if (logoFrame) {
            logoFrame.open();
            return;
        }

        logoFrame = wp.media({
            title: 'Select business logo',
            button: {
                text: 'Use this logo'
            },
            library: {
                type: 'image'
            },
            multiple: false
        });

        logoFrame.on('select', function() {
            var attachment = logoFrame.state().get('selection').first().toJSON();
            var extension = attachment.url.split('.').pop().toLowerCase().split('?')[0];

            if ($.inArray(extension, allowedExtensions) === -1) {
                alert('Please choose a JPG, JPEG, or PNG image.');
                return;
            }

            $('#digages_direct_payments_business_logo').val(attachment.url);
            $('#digages_business_logo_preview').html('<img src="' + attachment.url + '" alt="Business logo preview" style="max-width:180px;height:auto;">');
        });

        logoFrame.open();
    });

    $('#digages_remove_business_logo').on('click', function(e) {
        e.preventDefault();
        $('#digages_direct_payments_business_logo').val('');
        $('#digages_business_logo_preview').empty();
    });
});
</script>
