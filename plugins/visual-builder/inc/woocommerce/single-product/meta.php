<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														 Woocommerce Template Single Meta Prview
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_meta_preview' ) ) {
function vb_woocommerce_template_single_meta_preview($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {
	
	$meta=vb_empty($data,'meta');
 	$taxonomy_display=vb_empty($data,'taxonomy_display','stacked');

	if(!empty($meta)){
		
   	echo '<div class="vb-product-meta ">';	
	foreach($meta as $key => $value){
 		$type= vb_empty($value,'type');
 		$value['taxonomy_display']= vb_empty($data,'taxonomy_display');
		//********************************************* Product Cat ************************************/
		if($type==='product_cat'){  
 
			vb_taxonomy('preview',$value,'product_cat','category','categories'); 
			
		}
		//********************************************* Product Tag ************************************/
		elseif($type==='product_tag'){  
	 
			vb_taxonomy('preview',$value,'product_tag','tag','tags'); 
			
		}
		//********************************************* Product Brand ************************************/
		elseif($type==='product_brand'){  
 
 			vb_taxonomy('preview',$value,'product_brand','brand','brands'); 
			
		}elseif($type==='product_sku'){
			 
			$label= vb_get_label($value,'product_sku','product_sku_label_type','product_sku_label_text','sku');
  			$icon= vb_get_icon($value,'product_sku','icon_type','icon','product_sku_icon');	
			
  			$sku_missing= vb_empty($value,'sku_missing_text',__( 'N/A', 'woocommerce' ));	
			$taxonomy_display=vb_empty($data,'taxonomy_display','stacked');

 			?>
            <div class="vb-product-sku vb-taxonomy  vb-taxonomy-<?php echo esc_attr($taxonomy_display);?>">
            	<?php if(!empty($label) || !empty($icon)){?>
                <span class="vb-txt-label <?php echo esc_attr($icon);?>"><?php echo esc_html($label);?></span>
                <?php }?>
                <span class="vb-txt-taxonomy"><?php echo esc_html($sku_missing); ?></span>
             </div>  
		<?php
        }
		
	 
		
	}
	 echo  '</div>';
	}
 }
}
}
 /*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														 Woocommerce Template Single Meta 
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_woocommerce_template_single_meta' ) ) {
function vb_woocommerce_template_single_meta($data=array()) {
if ( function_exists( "is_woocommerce" ) ) {

	global $product;
	$meta=vb_empty($data,'meta');
	$hide_meta=vb_empty($data,'hide_meta');
 	if(!empty($meta)){
	if(empty($hide_meta)){
   	echo '<div class="vb-product-meta">';	
	}
	foreach($meta as $key => $value){
 		$type= vb_empty($value,'type');
 		$value['taxonomy_display']= vb_empty($data,'taxonomy_display');
 
		//********************************************* Product Cat ************************************/
		if($type==='product_cat'){  
		
 			vb_taxonomy('product_cat',$value,'product_cat','category','categories'); 
			
		}
		//********************************************* Tag ************************************/
		elseif($type==='product_tag'){  
	 
			vb_taxonomy('product_tag',$value,'product_tag','tag','tags'); 
			
		}
		//********************************************* Tag ************************************/
		elseif($type==='product_brand'){  
		
 			vb_taxonomy('product_brand',$value,'product_brand','brand','brands'); 
			
		}elseif($type==='product_sku'){
			 
			$label= vb_get_label($value,'product_sku','product_sku_label_type','product_sku_label_text','sku');
  			$icon= vb_get_icon($value,'product_sku','icon_type','icon','product_sku_icon');	
  			$sku_missing= vb_empty($value,'sku_missing_text',__( 'N/A', 'woocommerce' ));	
 
             if ( $product->get_sku()  ) { ?>
				<div class="vb-product-sku vb-taxonomy">
					<?php if(!empty($label) || !empty($icon)){?>
                    <span class="vb-txt-label <?php echo esc_attr($icon);?>"><?php echo esc_html($label);?></span>
					<?php }?>
					<span class="vb-txt-taxonomy"><?php echo wp_kses(( $sku = $product->get_sku() ) ? $sku : $sku_missing,vb_kses()); ?></span>
				</div>
			<?php
			}
              
        }
		
	 
		
	}
	if(empty($hide_meta)){
 	 echo  '</div>';
	}
	}
}
}
}

