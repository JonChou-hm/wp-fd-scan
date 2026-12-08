<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
														Woocommerce Template Single Add to Wish
 
*/////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 
if ( !function_exists( "vb_woocommerce_template_single_product_button_preview" ) ) {
 function vb_woocommerce_template_single_product_button_preview( $data=array() ) {
if( function_exists( "is_woocommerce" ) && function_exists( 'yith_wishlist_constructor' )  ) {
	$view= vb_empty($data,'view',vb_element_default('single_product_button_view'));	
 
	if(vb_empty($data,'addwish','show')=='show' && vb_empty($data,'addcompare','show')=='show'){
	echo '<div  class="vb-single-product-button-wrap">';
 		
	if(vb_empty($data,'addwish','show')=='show'){
		
		$addwish_icon= vb_get_icon($data,'single_product_addwish','icon_type','icon','single_product_addwish_icon');
		$addedwish_icon= vb_get_icon($data,'single_product_addedwish','icon_type','icon','single_product_addedwish_icon');
 

		echo '<div  class="vb-add-to-wish vb-add-to-wish-'.esc_attr($view).' ">';
  		echo '<div class="yith-add-to-wishlist-button-block yith-add-to-wishlist-button-block--initialized" data-product-id="0" data-attributes="[]" data-><a class="yith-wcwl-add-to-wishlist-button yith-wcwl-add-to-wishlist-button--anchor"><span class="yith-wcwl-add-to-wishlist-button__label '.esc_attr($addwish_icon).' "  data-icon="'.esc_attr($addwish_icon).'"   data-added-icon="'.esc_attr($addedwish_icon).'">'.esc_html__('Add to Wishlist','visual-builder').'</span></a></div>';
		echo '</div>';
	}
	if(vb_empty($data,'addcompare','show')=='show'){
		echo '<div  class="vb-add-to-compare vb-add-to-compare-'.esc_attr($view).'">';
		$home = get_home_url();
		global $post;
	
		echo wp_kses('<a  class="compare button" href="'.esc_url($home.'?action=yith-woocompare-view-table&amp;iframe=yes').'"  data-product_id="'.esc_attr($post->ID).'" rel="nofollow"><span>'.vb_translate_default('compare').'</span></a>',vb_kses());
		echo '</div>';
	}
	
	echo '</div>';
	}
}	
}
}

if ( !function_exists( "vb_woocommerce_template_single_product_button" ) ) {
 function vb_woocommerce_template_single_product_button( $data=array() ) {
if( function_exists( "is_woocommerce" ) && function_exists( 'yith_wishlist_constructor' )  ) {
	
	$view= vb_empty($data,'view',vb_element_default('single_product_button_view'));	
	if(vb_empty($data,'addwish','show')=='show' && vb_empty($data,'addcompare','show')=='show'){
	echo '<div  class="vb-single-product-button-wrap">';
 		
	if(vb_empty($data,'addwish','show')=='show'){
		$addwish_icon= vb_icon_return(vb_empty($data,'addwish_icon',vb_element_default('single_product_addwish_icon')));
  		$addedwish_icon= vb_icon_return(vb_empty($data,'addedwish_icon',vb_element_default('single_product_addedwish_icon')));
 	 
		$add_class=$addwish_icon;
		if ( vb_is_product_in_wishlist() ){
			$add_class = $addedwish_icon;
			 
		}	
		echo '<div  class="vb-add-to-wish vb-add-to-wish-'.esc_attr($view).' '.esc_attr($add_class).'" data-add-icon="'.esc_attr($addwish_icon).'"  data-added-icon="'.esc_attr($addedwish_icon).'">';
  		echo do_shortcode( "[yith_wcwl_add_to_wishlist]" );
		echo '</div>';
		global $product;
	}
	if(vb_empty($data,'addcompare','show')=='show'){
  		$addcompare_icon= vb_icon_return(vb_empty($data,'addcompare_icon',vb_element_default('single_product_addcompare_icon')));
 		
		echo '<div  class="vb-add-to-compare vb-add-to-compare-'.esc_attr($view).' '.esc_attr($addcompare_icon).'">';
		$home = get_home_url();
		global $post;
	
		echo wp_kses('<a  class="compare button" href="'.esc_url($home.'?action=yith-woocompare-view-table&amp;iframe=yes').'"  data-product_id="'.esc_attr($post->ID).'" rel="nofollow"><span>'.vb_translate_default('compare').'</span></a>',vb_kses());
		echo '</div>';
	}
	
	echo '</div>';
	}
}	
}
}
