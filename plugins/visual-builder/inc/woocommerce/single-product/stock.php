<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Woocommerce Get Stock Html
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_wc_get_stock_html' ) ) {
function vb_wc_get_stock_html( $product ) {
if ( function_exists( "is_woocommerce" ) ) {
	
	$html         = '';
	$availabilitys = $product->get_availability();
	$class        = $availabilitys['class']; 
	$availability = $availabilitys['availability'];
	$icon_type = vb_element_default('single_product_stock_icon_type','product_stock_icon_type');
	$icon=$icon_type=='icon'?'vb-stock-icon':'';	
	if ( ! empty( $availabilitys['availability'] ) ) {
 
		if ( $class == 'in-stock' ) {
			 $html= '<div class="vb-stock '.esc_attr($icon).'">';	
			$html=sprintf (
				'<div class="stock in-stock">%s</div>',
				esc_html(vb_number_replace(sprintf(vb_translate_default('instockitemavailable'),$product->get_stock_quantity())))
			);
			 $html= '</div>';	
			
 		} elseif ( $class == 'out-of-stock' ) {
			$html=  '<div class="vb-stock">';
			$html=  '<div class="stock out-of-stock">' . vb_translate_default('outofstock') . '</div>';
			$html=  '</div>';
		} elseif ( $class == 'available-on-backorder' ) {
			$html=  '<div class="vb-stock">';
			$html=  '<div class="stock available-on-backorder">' . vb_translate_default('backorder') . '</div>';
			$html=  '</div>';
		}else{
			 $html= '<div class="vb-stock">';	
			 $html= '<div class="stock ' . esc_attr( $class ) . '">' . $availability  . '</div>';	
			 $html= '</div>';	
		}
 
 	} 
	return $html;
}
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Woocommerce template Single Stock Preview
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_stock_preview' ) ) {
function vb_woocommerce_template_single_stock_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	$label=vb_get_label($data,'single_product_stock','label_type','label_text','availability');	
	$icon_type = vb_empty($data,'stock_icon_type',vb_element_default('single_product_stock_icon_type','product_stock_icon_type'));
	$icon=$icon_type=='icon'?'vb-stock-icon':'';

	$stock = vb_empty($data,'preview_stock','instock');
	 
   
 	if( $stock =='outofstock' ){ 
		
		echo '<div class="vb-stock-wrap">';
		if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
		}
			
		echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock out-of-stock">'.wp_kses(vb_translate_default('outofstock'),vb_kses()).'</div></div>';
		echo '</div>';
		  
	}else if( $stock =='instockquantity' ){ 
	
		echo '<div class="vb-stock-wrap">';
		if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
		}
		printf('<div class="vb-stock '.esc_attr($icon).'"><div class="stock in-stock">%s</div></div>',
						esc_html(
							vb_number_replace(sprintf(vb_translate_default('instockitemavailable'),99))
						)
		);
		echo '</div>';

	}else if( $stock =='instock' ){ 
		echo '<div class="vb-stock-wrap">';
		if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
		}
 		echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock in-stock">'.wp_kses(vb_translate_default('instock'),vb_kses()). '</div></div>';
		echo '</div>';
 
	}elseif($stock =='backorder' ){  
	
		echo '<div class="vb-stock-wrap">';
		if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
		}
		echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock available-on-backorder">'.wp_kses(vb_translate_default('backorder'),vb_kses()). '</div></div>';
		echo '</div>';
		
	}  elseif($stock =='otherstock' ){  
	
		echo '<div class="vb-stock-wrap">';
		if(!empty($label)){
			echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
		}		
		echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock">'.wp_kses(vb_translate_default('otherstock'),vb_kses()). '</div></div>';
		echo '</div>';
	}  
}
}
}
 
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																Woocommerce Template Single Stock
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_stock' ) ) {
function vb_woocommerce_template_single_stock($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	
  	 
	global $product;
	$label=vb_get_label($data,'single_product_stock','label_type','label_text','availability');	
	$icon_type = vb_empty($data,'stock_icon_type',vb_element_default('single_product_stock_icon_type','product_stock_icon_type'));
	$icon=$icon_type=='icon'?'vb-stock-icon':'';


	$outofstock = vb_empty($data,'outofstock');
	$instock = vb_empty($data,'instock');
  	$instockquantity = vb_isset($data,'instockquantity');
	$backorder = vb_empty($data,'backorder');
	$otherstock = vb_empty($data,'otherstock');
	 
	$stock = !empty($product->get_stock_status())?$product->get_stock_status():'';
	$availabilitys = $product->get_availability();
	$availability = vb_empty($availabilitys,'availability');
 	if(!empty($availabilitys)){
		if( $outofstock ==='show' && $stock =='outofstock' ){ 
		
			echo '<div class="vb-stock-wrap">';
			if(!empty($label)){
				echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
			}
 			echo'<div class="vb-stock '.esc_attr($icon).'"><div class="stock out-of-stock">'.esc_html(vb_translate_default('outofstock')).'</div></div>';
			echo'</div>';
	  
		}else if($instock ==='show' && $stock =='instock' ){ 
		
			 $get_stock_quantity = !empty($product->get_stock_quantity())? intval($product->get_stock_quantity()):'';
			$instockquantity =  (isset($instockquantity) && is_numeric($instockquantity)) ?intval($instockquantity):99;
			if( !empty($get_stock_quantity)){
				 if($instockquantity > $get_stock_quantity){
					 
					echo '<div class="vb-stock-wrap">';
					if(!empty($label)){
						echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
					}
					
					printf('<div class="vb-stock '.esc_attr($icon).'"><div class="stock in-stock">%s</div></div>',
						esc_html(
							vb_number_replace(sprintf(vb_translate_default('instockitemavailable'),$product->get_stock_quantity()))
						)
					);
					echo '</div>'; 
				} else{
					echo '<div class="vb-stock-wrap">';
					if(!empty($label)){
						echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
					}
					echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock in-stock">'.esc_html(vb_translate_default('instock')). '</div></div>';
					echo '</div>';
				}
			}
		}elseif($backorder ==='show' && $stock =='onbackorder' ){ 
			echo  '<div class="vb-stock-wrap">';
			if(!empty($label)){
				echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
			}
			echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock available-on-backorder">'.esc_html(vb_translate_default('backorder')). '</div></div>';
			echo '</div>';
		}elseif($otherstock ==='show' && !empty($availability)){ 
			echo '<div class="vb-stock-wrap">';
			if(!empty($label)){
				echo '<span class="vb-txt-label  ">'.esc_html($label).'</span>';
			}
			echo '<div class="vb-stock '.esc_attr($icon).'"><div class="stock">'.wp_kses($availability,vb_kses()). '</div></div>';
			echo '</div>';
			
		}
	} 
 
}
}
}
 
 