<?php 
if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly 
?>
<div class="tumaz-direct-container">
<div class="d-sm-none">

    <?php
    
if (!empty($results)) {
    foreach ($results as $entry) {
        
      include_once(plugin_dir_path(__FILE__) . '../../functions/getcurrency.php'); 
      $currency = wp_kses_post($entry['currency']); 
      $currencysign = digages_get_currency_sign($currency); // Call a function to return the sign
      //echo $currencysign;
      
      $form_idmv = esc_html($entry['digages_form_id']);
$formsmv = get_option('digages_dp_saved_forms', []);
// Retrieve the form's name
$form_datamv = $formsmv[$form_idmv];
$form_namemv = isset($form_datamv['name']) ? $form_datamv['name'] : '';
// Return or display the redirect URL securely

        ?>

            <div> 

                <div class="container text-start tumazrebgor">
                    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">

                        <div class="colt"> 
                            <div class="rowt">  

                                <div class="colt-1t position-relative">  
                                    <span class="position-absolute top-50 start-50 translate-middle">
                                        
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
                                    </span>
                                </div>

                                <div class="colt-11">
                                    <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">  

                                        <div class="colt">
                                            <span><?php echo esc_html( $entry['account_provider'] ); ?></span>
                                            &nbsp;&nbsp;| &nbsp;&nbsp;<span class="ordat">Amount: </span>
                                            <span class="ordat2"> <?php echo wp_kses_post($currencysign).esc_attr(number_format((float) $entry['amount'], 2)) .' | <span class="eedtbt">'. esc_html($form_namemv) .'</span>'; ?></span>
                                        </div>
                                        <div class="colt">
                                            <a href="#">
                                                # <?php echo esc_attr( $entry['id'] ); ?> <?php echo esc_html($entry['first_name']); ?> <?php echo esc_html($entry['last_name']); ?> 
                                            </a>
                                        </div>
                                        
                                    </div> 
                                </div>
                            </div> 
                        </div> 

                    </div>
                </div>

                <div class="container text-center tebgor">
                    <div class="rowt">
                        <div class="colt-1t">
                            <input type="checkbox" class="digages-payment-checkbox" name="post[]" value="<?php echo esc_attr( $entry['id'] ); ?>">
                        </div>
                        <div class="colt-7">
                            <span class="ordat"> 
                            <?php echo esc_html(gmdate('F Y', strtotime($entry['created_at']))); ?></span> 
                        </div>
                        <div class="colt-4">
                            <button type="button" class="mtwov view-details-btn" data-id="<?php echo esc_attr($entry['id']); ?>" data-bs-toggle="modal" data-bs-target="#digagesrecordDetailsModal">
                                <span class="dashicons dashicons-visibility"></span> View
                            </button>
                        </div>
                    </div>
                </div>
            </div>
<?php
  }
} 
else {
    ?>
    <div class="container text-center tumazrebgor">
        <div class="rowt rowt-colts-1 rowt-colts-sm-1 rowt-colts-md-1">
            <div class="colt">No payments found</div>
        </div>
    </div>
<?php
}
?>


    
</div> 
</div> 
