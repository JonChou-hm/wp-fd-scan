<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 

?>
<div class="tumaz-direct-container"> 
<div class='wrap'>
<div class="container">
<div class="rowt">

<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-txt digages_eewr">    
Recent Payments
</div>

<?php
if ($total_records == 0) 
{
  ?>
<!-- 
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages_eer">    
<i class="bi bi-exclamation-circle"></i> This form has not recieved any payments yet
</div> -->

<?php
} 
else {
  ?>
<!-- 
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages_eer">    
<i class="bi bi-exclamation-circle"></i> This form has been received a total amount of <b> -->
  <?php 

include_once(plugin_dir_path(__FILE__) . '../../functions/getcurrency.php'); 
$currency = wp_kses_post(get_option('digages_direct_payments_currencies')); 
$currencysign = digages_get_currency_sign($currency); // Call a function to return the sign
//echo $currencysign;
//echo wp_kses_post($currencysign).esc_html(number_format((float) $total_amount, 2)); 
?>
<!-- </b> by <b>  -->
  
<?php 
//echo esc_html($total_records); 
?>
<!-- </b> customers</div> -->


<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-eborder">    
<div class="rowt">

<div class="colt-1 colt-sm-1 colts-md-1 colts-lg-1">    
<i class="bi bi-circle-fill digages-form-details-staticn"></i> 
</div>

<div class="colt-7 colt-sm-7 colts-md-7 colts-lg-7">  
<b>Payment Information</b>
</div>

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3 text-start">    
<b>Date</b>
</div>

</div>     
</div>


<?php
}
?>




        <?php 
if (!empty($results)) {
  foreach ($results as $entry) {
      // Display data for each entry
      ?>
<!-- currency -->
<div class="colt-12 colt-sm-12 colts-md-12 colts-lg-12 digages-form-details-eborder digages-form-details-left-border">    
<div class="rowt">

<div class="colt-1 colt-sm-1 colts-md-1 colts-lg-1">    

<?php 
              if ($entry['status'] == 'Confirmed') { 
                ?>
                  <i class="bi bi-check-circle-fill Confirmed"></i> 
                <?php
                }
                elseif($entry['status'] == 'Cancelled')
                {
                ?>
                  <i class="bi bi-x-circle-fill Cancelled"></i> 
                <?php
                }
                else
                {
                ?>
                <i class="bi bi-clock-fill Pending"></i> 

                <?php
                } 
                ?>
</div>

<div class="colt-7 colt-sm-7 colts-md-7 colts-lg-7">    
<b>
<?php echo wp_kses_post($currencysign).esc_html(number_format((float) $entry['amount'], 2));?>
</b> from <?php echo esc_html($entry['first_name']); ?> <?php echo esc_html($entry['last_name']); ?>
</div>

<div class="colt-3 colt-sm-3 colts-md-3 colts-lg-3 text-start">    
<?php echo wp_kses_post($entry['created_at']); ?>
</div>

</div>     
</div>

<?php        
  }
  
include_once(plugin_dir_path(__FILE__) . 'pagination.php');
} else {

}



?>


</div>
</div> 
</div>
</div> 

   