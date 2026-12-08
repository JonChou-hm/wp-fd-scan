<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Module 1
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_module' ) ) {
function vb_product_module(){
if ( function_exists( "is_woocommerce" ) ) {
	 
	 
 	global $post_data,$product;
 	$layout =vb_empty($post_data,'layout','top');
	if($layout==='start'){
		vb_product_module_start();
	}elseif($layout==='top'){
		vb_product_module_top();
	}elseif($layout==='end'){
		vb_product_module_end();
	} 
	 
}
} 
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Module 1
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_module_top' ) ) {
function vb_product_module_top($module=[]){
if ( function_exists( "is_woocommerce" ) ) {	 
 	global $product,$post_data;
	$module_data= $post_data;
 	$position =vb_empty($post_data,'details_top_element_position',vb_element_default('product_details_top_element_position'));
	vb_product_second($module,'top');
 	?>
	<div class="vb-item vb-aw vb-module-top <?php echo esc_attr(vb_item_box_class($post_data,'product').' '.vb_empty($module,'class')); ?>">
	<div  <?php wc_product_class( 'vb-post-product vb-'.$position, $product ); ?>  >
 		<?php vb_product_above_image_details($position,'top');?>
        <?php vb_product_image('top');?> 
 		<?php vb_product_details($position,'top');?>
   		<?php vb_product_wrap_hover();?>
		<?php vb_product_button('wrap');?>
 		<?php vb_product_badge('wrap');?>
	</div>
 	</div>
	<?php
	$post_data= $module_data;

}
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Module Start
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_module_start' ) ) {
function vb_product_module_start($module=[]){
if ( function_exists( "is_woocommerce" ) ) {	 
 	global $product,$post_data;
	$module_data= $post_data;
 	$position =vb_empty($post_data,'details_start_element_position',vb_element_default('product_details_start_element_position'));
	vb_product_second($module,'start');
	 
  	?>
	<div class="vb-item vb-aw vb-module-start <?php echo esc_attr(vb_item_box_class($post_data,'product').' '.vb_empty($module,'class')); ?>">
	<div  <?php wc_product_class( 'vb-post-product vb-'.$position, $product ); ?>  >
		<?php vb_product_image('start');?> 
 		<?php vb_product_details($position,'start');?>
   		<?php vb_product_wrap_hover();?>
		<?php vb_product_button('wrap');?>
 		<?php vb_product_badge('wrap');?>
	</div>
 	</div>
	<?php
	$post_data= $module_data;

}
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Module Start
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_module_end' ) ) {
function vb_product_module_end($module=[]){
if ( function_exists( "is_woocommerce" ) ) {	 
 	global $product,$post_data;
	$module_data= $post_data;
 	$position =vb_empty($post_data,'details_start_element_position',vb_element_default('product_details_start_element_position'));
	vb_product_second($module,'end');
 	?>
	<div class="vb-item vb-aw vb-module-end <?php echo esc_attr(vb_item_box_class($post_data,'product').' '.vb_empty($module,'class')); ?>">
	<div  <?php wc_product_class( 'vb-post-product vb-'.$position, $product ); ?>  >
         <?php vb_product_image('start');?> 
 		<?php vb_product_details($position,'start');?>
   		<?php vb_product_wrap_hover();?>
		<?php vb_product_button('wrap');?>
 		<?php vb_product_badge('wrap');?>
	</div>
 	</div>
	<?php
	$post_data= $module_data;

}
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Second
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_second' ) ) {
function vb_product_second($module=[],$module_layout=''){
	global $post_data;
	if(vb_empty($module,'second') && vb_empty($post_data,'details_top_element_position_second')){
		$post_data['details_top_element_position']=vb_empty($post_data,'details_top_element_position_second');
	}
	if(vb_empty($module,'second') && vb_empty($post_data,'details_start_element_position_second')){
		$post_data['details_start_element_position']=vb_empty($post_data,'details_start_element_position_second');
	}

	if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

	if(vb_empty($module,'image_second')){
		$post_data['image']=vb_empty($post_data,'image_second','show');
	}
	if(vb_empty($module,'image_size_second') && vb_empty($post_data,'image_swap_second')){
		$post_data['image_swap']=vb_empty($post_data,'image_swap_second');
	}
 
	if(vb_empty($module,'image_size_second') && vb_empty($post_data,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	
	if(vb_empty($module,'image_size_second') && vb_empty($post_data,'image_thumbnail_size_second')){
		$post_data['image_thumbnail_size']=vb_empty($post_data,'image_thumbnail_size_second');
	}
	
	 
  	if(vb_empty($module,'excerpt_second')){
 		$post_data['excerpt']=vb_empty($post_data,'excerpt_second','show');
	}
 	if(vb_empty($module,'post_meta_second')){
 		$post_data['post_meta']=vb_empty($post_data,'post_meta_second');
	} 
 	if(vb_empty($module,'countdown_second')){
 		$post_data['countdown']=vb_empty($post_data,'countdown_second');
	}
	if(vb_empty($module,'countdown_second')){
 		$post_data['progress']=vb_empty($post_data,'progress_second');
	}
	if(vb_empty($module,'rating_second')){
 		$post_data['rating']=vb_empty($post_data,'rating_second');
	}
	
	if(vb_empty($module,'button_second') && vb_empty($post_data,'button_position_second')){
 		$post_data['button_position']=vb_empty($post_data,'button_position_second');
	} 
	if(vb_empty($module,'button_second') && vb_empty($post_data,'addcart_position_second')){
 		$post_data['addcart_position']=vb_empty($post_data,'addcart_position_second');
	} 
	
	if(vb_empty($module,'stock_second') && vb_empty($post_data,'stock_position_second')){
 		$post_data['stock_position']=vb_empty($post_data,'stock_position_second');
	} 
	$button_position=vb_empty($post_data,'button_position');
	$addcart_position=vb_empty($post_data,'addcart_position');
 	$item_box=vb_empty($post_data,'item_box'); 
	
	if(($module_layout=='start' || $module_layout=='end') && vb_str($item_box,'details')){
		if($button_position=='wrap'   ){
			$post_data['button_position']='details';
		}
		if($button_position=='wrap-hover'   ){
		//	$post_data['button_position']='image-center';
		}
		if($addcart_position=='wrap'){
			$post_data['addcart_position']='details';
		}
		if($addcart_position=='wrap-hover'){
		//	$post_data['addcart_position']='image';
		}
		
 	}
	
	 
 	
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Image Details
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_image_details' ) ) {
function vb_product_image_details($module_layout=''){
	vb_product_stock('image');
	vb_product_badge('image');
	vb_product_countdown($module_layout,'image');
	vb_product_button('image-center');		
	vb_product_button('image-side');	
	vb_product_button('image-bottom');

}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Details
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_details' ) ) {
function vb_product_details($position='',$module_layout=''){
	
	echo '<div class="vb-details vb-aw">';
		if($position==='position_1'){
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_product_rating('details');
			vb_product_price();
			vb_product_stock('details');
			 vb_product_excerpt();
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
					
		}elseif($position==='position_2'){
			vb_product_details_badge('details');
			vb_product_rating('details');
			vb_product_title();
			vb_product_meta(); 
			vb_product_price();
			vb_product_stock('details');				
			vb_product_excerpt();
			vb_product_progress();	
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
				
		}elseif($position==='position_3'){
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_product_price();
			vb_product_rating('details');
			vb_product_stock('details');
			vb_product_excerpt();
			vb_product_countdown($module_layout,'details');
			vb_product_progress();
			vb_product_button('details');	
				
		}elseif($position==='position_4'){
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_product_rating('details');
			vb_product_excerpt();
			vb_product_stock('details');
			vb_product_price();
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
					
		}elseif($position==='position_5'){
			vb_product_details_badge('details');
			vb_product_price();
			vb_product_title();
			vb_product_meta(); 
			vb_product_rating('details');
			vb_product_stock('details');
			vb_product_excerpt();
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
				
		}elseif($position==='position_6'){
			vb_product_meta(); 
			vb_product_title();
			vb_product_details_badge('details');
			vb_product_stock('details');
			vb_product_price();		
			vb_product_rating('details');
			vb_product_countdown($module_layout,'details');
			vb_product_excerpt();
			vb_product_progress();
			vb_product_button('details');	
					
		}elseif($position==='position_7'){
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_details_row_start();
			vb_product_stock('details');
			vb_product_rating('details');
			vb_details_row_end();
			vb_product_price();
			vb_product_excerpt();
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
					
		} elseif($position==='position_8'){
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_product_rating('details');
					
		} elseif($position==='position_9'){
			vb_product_details_badge('details'); 
			vb_product_meta(); 
			vb_product_title();
			vb_product_rating('details');
			vb_product_stock('details');
			vb_product_excerpt();
			
		}elseif($position==='position_10'){
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_details_row_start();
			vb_product_stock('details');
			vb_product_rating('details');
			vb_details_row_end();
								
		} elseif($position==='position_11'){
			
			vb_product_rating('details');
			vb_product_price();
			vb_product_stock('details');
			vb_product_excerpt();
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
					
		} elseif($position==='position_12'){
			vb_product_excerpt();
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
					
		} elseif($position==='position_13'){
			vb_product_rating('details');
			vb_product_price();
			vb_product_stock('details');
			vb_product_progress();
			vb_product_button('details');
					
		} elseif($position==='position_14'){
					
			vb_product_excerpt();
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');	
		}
		
		vb_product_details_bottom($position,$module_layout);
		
		if($position==='position_9'){
			vb_product_progress();
			vb_product_countdown($module_layout,'details');
			vb_product_button('details');
		}
		
		vb_product_details_hover($position);
	echo '</div>';
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Above Image Details
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_above_image_details' ) ) {
function vb_product_above_image_details($position=''){
	
	if($position==='position_11' || $position==='position_12' || $position==='position_13'|| $position==='position_14'|| $position==='position_15'){
		echo '<div class="vb-details vb-aw">';
		
		if($position==='position_11'){
			
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
					
		} elseif($position==='position_12'){
				 
			vb_product_details_badge('details');
			vb_product_title();
			vb_product_meta(); 
			vb_product_price();
			vb_product_rating('details');
			vb_product_stock('details');
					
		 } elseif($position==='position_13'){
				 
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_product_excerpt();
			vb_product_countdown('top','details');
					
		 }  elseif($position==='position_14'){
				 
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_details_row_start();
			vb_product_stock('details');
			vb_product_rating('details');
			vb_details_row_end();
			vb_product_price();
					
		} elseif($position==='position_15'){
				 
			vb_product_details_badge('details');
			vb_product_meta(); 
			vb_product_title();
			vb_product_rating('details');
			vb_product_price();
			vb_product_stock('details');
			vb_product_excerpt();
			vb_product_progress();
			vb_product_countdown('top','details');
			vb_product_button('details');	
		} 
		 
	echo '</div>';
	} 
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product  Details Bottom
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_details_bottom' ) ) {
function vb_product_details_bottom($position='',$module=''){
	
	if($position==='position_8' || $position==='position_9' || $position==='position_10'){
		
		echo '<div class="vb-details-bottom">';
		
 			if($position==='position_8'){
				vb_product_price();
				vb_product_stock('details');
				vb_product_excerpt();
				vb_product_progress();
				vb_product_countdown('top','details');
				vb_product_button('details');	
				
			}elseif($position==='position_9'){
				vb_product_price();
						
			}elseif($position==='position_10'){
					vb_product_price();
					vb_product_excerpt();
					vb_product_progress();
					vb_product_countdown('top','details');
					vb_product_button('details');	
			}
			
		echo '</div>';
	}
}
};


 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Details Hover
 
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_product_details_hover' ) ) {
function vb_product_details_hover(){
	global $post_data;
	ob_start(); 
  	 vb_product_button('details-hover');
 	$details_html = ob_get_clean();
	
 	if(!empty($details_html)){
  		$layout =vb_empty($post_data,'details_hover_layout',vb_element_default('product_details_hover_layout'));
		$class='';	
		if($layout=='layout_2'|| $layout=='layout_3'){
			$class='vb-'.$layout;
		}
		echo '<div class="vb-details-hover '.esc_attr($class).'">';
 			echo wp_kses($details_html,vb_kses());
		echo '</div>';
	}
}
}
  /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Product Wrap Hover
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_product_wrap_hover' ) ) {
function vb_product_wrap_hover(){
	ob_start(); 
	vb_product_button('wrap-hover');
 	$wrap_html = ob_get_clean();
 	if(!empty($wrap_html)){
	echo '<div class="vb-wrap-hover">';
	echo wp_kses($wrap_html,vb_kses());
 	echo '</div>';
	}
}
}
 