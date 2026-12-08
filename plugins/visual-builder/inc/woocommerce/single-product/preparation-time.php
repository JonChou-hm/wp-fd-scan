<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Woocommerce Temeplate Single Rating
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_preparation_time_preview' ) ) {
function vb_woocommerce_template_single_preparation_time_preview($data=[]) {
if ( function_exists( "is_woocommerce" ) ) {
	$time=1;
	$label=vb_empty($data,'ready_send_text',vb_translate_default('readtoship'));
  	$icon=vb_get_icon($data,'single_product_preparation_time','icon_type','icon','single_product_preparation_time_icon');	
  	$class='';	
 	if(!empty($time)){
 		$label=vb_empty($data,'preparation_time_active_text',vb_translate_default('shipinbusiness'));
 		$class='vb-has-time';
	}
	?>
 	<div class="vb-preparation-time-wrap <?php echo esc_attr($class);?>">
	<div class="vb-txt-preparation-time <?php echo esc_attr($icon);?>"><span><?php echo esc_html(vb_number_replace(sprintf($label,$time)));?></span></div>
	</div>
	<?php
}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
													  Woocommerce Temeplate Single Rating
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_preparation_time' ) ) {
function vb_woocommerce_template_single_preparation_time($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	$time=vb_meta('preparation_time');
	$label=vb_empty($data,'ready_send_text',vb_translate_default('readtoship'));
  	$icon=vb_get_icon($data,'single_product_preparation_time','icon_type','icon','single_product_preparation_time_icon');	
 	$class='';
	
 	if(!empty($time)){
 		$label=vb_empty($data,'preparation_time_active_text',vb_translate_default('shipinbusiness'));
 		$class='vb-has-time';
	}
	?>

	<div class="vb-preparation-time-wrap <?php echo esc_attr($class);?>">
	<div class="vb-txt-preparation-time <?php echo esc_attr($icon);?>"><span><?php echo esc_html(vb_number_replace(sprintf($label,$time)));?></span></div>
	</div>
<?php
}
}
}

