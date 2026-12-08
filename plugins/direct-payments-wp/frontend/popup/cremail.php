
<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>
<div class="d-none"> 
<div style="background-color: #F0F0F0;"> 
<div class="loolsx" style="width: 90%; max-width: 600px;margin-left: auto;margin-right: auto;margin-top: 24px;"> 
<!-- header info --> 
<div style="padding: 24px 32px; background: #F6F7F7;border: 1px solid #F0F0F1;text-align: center;"> 
<div style="font-weight: 400;font-size: 14px;line-height: 22px;color: #3858E9;">
<span class="tumaz_displayEmail">
</span> 
<span style="color: #1D2327;">just paid you
</span>
</div>  
<div style="font-weight: 700;font-size: 24px;line-height: 29px;color: #1D2327;padding-top:8px;">

<?php
$popconvertoptiondb = get_option( 'digages_dp_crypto_transfer_convert' );
$digagespopcyp = 'no'; 
if ($popconvertoptiondb =='yes' ) 
    {
?>
<span class="digages-woodp-crypto-currency-gen"></span><span class="digages-woodp-crypto-amount"></span>
<?php
} 
else 
{
?>
<span class="digages-woodp-order-currency"></span> <span class="digages-woodp-order-amount"></span>
<?php
}        
?> 

</div>
</div> 
<!-- header info --> 
<!-- body main --> 
<div style="background-color: #fff;padding-bottom: 24px;margin-bottom: 20px;padding-left: 20px;padding-right: 20px;"> 
<div style="border-bottom: 1px dashed #F0F0F1;padding-top: 16px;padding-bottom: 20px;"> 
<div style="color: #1D2327;text-align: center;">Transaction Details
</div> 
</div> 
<!-- order details -->  
<table style="width: 100%; border-collapse: collapse;font-size: 14px;line-height: 22px;">  
<tr style="border-bottom: 1px dashed #F0F0F1;"> 
<td style="padding-top: 12px;padding-bottom: 12px;text-align: left;font-weight: 400;font-size: 14px;line-height: 22px;color: #646970;">Full name: <span style="color: #1D2327;"><span class="tumaz_displayFirstName"></span> <span class="tumaz_displayLastName">
</span>
</td>
</tr>  
<tr style="border-bottom: 1px dashed #F0F0F1;"> 
<td style="padding-top: 12px;padding-bottom: 12px;text-align: left;font-weight: 400;font-size: 14px;line-height: 22px;color: #646970;">Ref: <span style="color: #1D2327;">#<span class="orderNumberDisplay"></span></span>
</td> 
</tr>  
<tr style="border-bottom: 1px dashed #F0F0F1;"> 
<td style="padding-top: 12px;padding-bottom: 12px;text-align: left;font-weight: 400;font-size: 14px;line-height: 22px;color: #646970;">Date: <span style="color: #1D2327;"><?php $formatted_date = gmdate('m/d/y, g:ia'); echo esc_html($formatted_date);?>
</span>
</td> 
</tr> 
<tr style="border-bottom: 1px dashed #F0F0F1;"> 
<td style="padding-top: 12px;padding-bottom: 12px;text-align: left;font-weight: 400;font-size: 14px;line-height: 22px;color: #646970;">Cryptocurrency: <span style="color: #1D2327;"><span class="tumazcryname"></span></span>
</td> 
</tr>  
<tr style="border-bottom: 1px dashed #F0F0F1;"> 
<td style="padding-top: 12px;padding-bottom: 12px;text-align: left;font-weight: 400;font-size: 14px;line-height: 22px;color: #646970;">Wallet Address: <span style="color: #1D2327;"><span class="tumazcrynumber"></span></span>
</td> 
</tr>  
<tr style="border-bottom: 1px dashed #F0F0F1;"> 
<td style="padding-top: 12px;padding-bottom: 12px;text-align: left;font-weight: 400;font-size: 14px;line-height: 22px;color: #646970;">Network: <span style="color: #1D2327;"><span class="tumazcryaccount"></span></span>
</td> 
</tr>  
</table> 

<div style="padding-top: 12px;">Upgrade to <a href="https://digages.com/direct-payments-wp" style="color: #3858E9;text-decoration: none;">Direct Payments WP Pro</a> to easily confirm or cancel payments via email!
</div>
<div style="text-align: center;padding-top: 20px;padding-bottom: 0px;"><a href="<?php echo esc_html(site_url()); ?>/wp-admin/admin.php?page=direct-payment" style="color: #3858E9;">View on Direct Payments WP Page</a>
</div>      
<!-- body main --> 
</div>  
<div style="padding-bottom: 20px; text-align: center; font-style: normal;font-weight: 400;font-size: 12px;line-height: 16px;color: #50575E;">© 
<?php echo esc_html( get_option( 'blogname' ) ); ?> — Powered by 
<a href="https://digages.com/direct-payments-wp" style="color: #50575E;">Direct Payments WP
</a>
</div>   
</div> 
</div> 
</div>         