<?php if ( ! defined( 'ABSPATH' ) ) exit; // Exit if accessed directly ?>  
 
<p>Hello there, <span class="tumaz_displayEmail"></span> just paid you <span class="digages-woodp-order-currency"></span><span class="digages-woodp-order-amount"></span></p>

<p></p>
<p><u>Transaction Details:</u></p> 
<p><b>Full name:</b> <span class="tumaz_displayFirstName"></span> <span class="tumaz_displayLastName"></span></p>
<p><b>Order:</b> #<span class="orderNumberDisplay"></span></span>, <?php $formatted_date = gmdate('m/d/y, g:ia'); echo esc_html($formatted_date);?></p>    
<p><b>Payment Method:</b> <span class="tumazbankname"></span>, <span class="tumazbanknumber"></span>, <span class="tumazbankaccount"></span></p>

<p></p>
<p> 
⭐ <a href="https://digages.com/direct-payments-wp/">Upgrade to PRO</a> to confirm or cancel payment from Telegram | <a href="<?php echo esc_html(site_url()); ?>/wp-admin/admin.php?page=direct-payment/">View on Dashboard</a> 
</p> 