<?php
if ( ! defined( 'ABSPATH' ) ) { exit; }
 

add_action('wp_ajax_digages_update_data_usage_woodp', 'digages_update_data_usage_woodp');
function digages_update_data_usage_woodp() {
    

    // Verify nonce
    check_ajax_referer('digages_data_usage_nonce', '_ajax_nonce');

   
   if (! is_admin() ) return;

    $data_usage = isset($_POST['data_usage']) && $_POST['data_usage'] === 'yes' ? 'yes' : 'no';

    update_option('digages_wdpp_data_usage', $data_usage);

    wp_send_json_success();
}
 

?>