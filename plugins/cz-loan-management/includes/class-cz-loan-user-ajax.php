<?php
if(!defined( 'ABSPATH' ) ) {
	exit;
}
/** Start Function For Ajax Call For Selected Period Percentage **/
add_action( 'wp_ajax_cz_plugin_for_user_get_percentage', 'cz_plugin_for_user_get_percentage' );
add_action( 'wp_ajax_nopriv_cz_plugin_for_user_get_percentage', 'cz_plugin_for_user_get_percentage' );
function cz_plugin_for_user_get_percentage(){

  $period = sanitize_text_field( $_POST['selectedperiod'] );
  global $wpdb ;
  $getPeriodPercentage = $wpdb->get_results('SELECT `loan_percentage` FROM '.$wpdb->prefix.'cz_loan_management Where 	`loan_period`='.$period);
  echo $getPeriodPercentage[0]->loan_percentage;
  die();
}
/** Close Function For Ajax Call For Selected Period Percentage **/