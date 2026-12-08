<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																			Style Array
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/ 
if( ! function_exists( 'vb_element_css' ) ) {
add_filter('vb_element_css_element', 'vb_element_css');
function  vb_element_css( $args=array() ) {
	extract(vb_extract($args));
	$css=array();
	 $css='';
	 $item_css='';
	 $hover_css='';
	 $before_css='';
	 $hover_before_css='';
	 $after_css='';
	 $hover_after_css='';
	 
 
	$wrapper=$wrapper.' .vb-el-'.$key;
	$item_css.=vb_global_style_css('--vb-global',$data,'element_global',$responsive);

	$item_css.=vb_var_padding_block('--vb-el-mg',$data,'element_margin'.$responsive);
	$item_css.=vb_var_padding_block('--vb-el-pd',$data,'element_padding'.$responsive);
	 
 	$item_css.=vb_var_background('--vb-el-bg',$data,'element_background',$responsive);
 	$item_css.=vb_var_background('--vb-el-hv-bg',$data,'element_hover_background',$responsive);
	
 	if(empty($responsive)){
		$item_css.= vb_var_unit('--vb-el-bg-ti',$data,'element_background_transition','ms');
	}
		
  
	if(!empty($data['element_overlay']['color']) ||
	!empty($data['element_overlay']['image']) ||
	!empty($data['element_hover_overlay']['color']) ||
	!empty($data['element_hover_overlay']['image'])  ){
		$item_css.="--vb-el-ol-cn:'';";
	}
	
  	$item_css.=vb_var_background('--vb-el-ol',$data,'element_overlay',$responsive);
	$item_css.=vb_var_background('--vb-el-hv-ol',$data,'element_hover_overlay',$responsive); 

 	if(empty($responsive)){
		$item_css.= vb_var_unit('--vb-el-ol-ti',$data,'element_overlay_transition','ms');
		$item_css.= vb_var('--vb-el-ol-op',$data,'element_overlay_opacity');
		$item_css.= vb_var('--vb-el-hv-ol-op',$data,'element_hover_overlay_opacity');
		
	}
		
	
 
	if(empty($responsive)){
	$item_css.=vb_var_border_block('--vb-el',$data,'element_border');
	$item_css.=vb_var_box_shadow('--vb-el',$data,'element_shadow');
	$item_css.=vb_var_border_block('--vb-el-hv',$data,'element_hover_border');
	$item_css.=vb_var_box_shadow('--vb-el-hv',$data,'element_hover_shadow');
	$item_css.= vb_var_unit('--vb-el-br-ti',$data,'element_border_transition','ms');
	$item_css.=vb_var_border_radius('--vb-el',$data,'element_radius');
	} 
	$item_css.=vb_var_border_radius('--vb-el',$data,'element_radius');
	$item_css.=vb_background_shape_style_css( '--vb-el', $data,'element',$responsive );	
	$item_css.=vb_var_animation('--vb-el',$data,'element_animation'.$responsive);
	$item_css.=vb_var_unit('--vb-el-aos-tr-dr',$data,'element_animation_duration'.$responsive,'ms');
	$item_css.=vb_var_unit('--vb-el-aos-tr-dy',$data,'element_animation_delay'.$responsive,'ms'); 
 		//
	$css.=vb_item_css($wrapper,$item_css);

 	return $css;
 
}
}
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Section JS
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_element_config' ) ) {
 add_action('vb_preview_element','vb_preview_element_config');
function  vb_preview_element_config() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		  
		vb_preview_element_css['element'] =function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
			
			
			$wrapper=$wrapper+' .vb-el-'+$key;

			var $css='';
			var  $item_css='';
			var $hover_css='';
			var $before_css='';
			var $hover_before_css='';
			var $after_css='';
			var $hover_after_css='';
 	 
			//Space
			
 			$item_css+=vb_global_style_css('--vb-global',$data,'element_global',$responsive);
	 		$item_css+=vb_var_padding_block('--vb-el-mg',$data,'element_margin'+$responsive);
			$item_css+=vb_var_padding_block('--vb-el-pd',$data,'element_padding'+$responsive);
			//Backgrounds
			$item_css+=vb_var_background('--vb-el-bg',$data,'element_background',$responsive);
			$item_css+=vb_var_background('--vb-el-hv-bg',$data,'element_hover_background',$responsive); 

	$item_css+=vb_background_shape_style_css( '--vb-el', $data,'element',$responsive );	

			if(vb_isset($responsive)==''){
			$item_css+= vb_var_unit('--vb-el-bg-ti',$data,'element_background_transition','ms');
			}
			var $element_overlay = vb_isset($data.element_overlay);
			var $element_hover_overlay = vb_isset($data.element_hover_overlay);
			if(vb_isset($element_overlay.color) ||
			  vb_isset($element_overlay.image) ||  
			  vb_isset($element_hover_overlay.image) || 
			  vb_isset($element_hover_overlay.color)
			 ){
				$item_css+="--vb-el-ol-cn:'';";
			}
			
			$item_css+=vb_var_background('--vb-el-ol',$data,'element_overlay',$responsive);
			$item_css+=vb_var_background('--vb-el-ol',$data,'element_hover_overlay',$responsive);
			
			
			if(vb_isset($responsive)==''){
				$item_css+= vb_var_unit('--vb-el-ol-tr',$data,'element_overlay_transition','ms');
				$item_css+= vb_var('--vb-el-ol-op',$data,'element_overlay_opacity');
				$item_css+= vb_var('--vb-el-hv-ol-op',$data,'element_hover_overlay_opacity');
			}
			 
			if(vb_isset($responsive)==''){
 				$item_css+=vb_var_border_block('--vb-el',$data,'element_border');
				$item_css+=vb_var_box_shadow('--vb-el',$data,'element_shadow');
				$item_css+=vb_var_border_block('--vb-el-hv',$data,'element_hover_border');
				$item_css+=vb_var_box_shadow('--vb-el-hv',$data,'element_hover_shadow');
				$item_css+= vb_var_unit('--vb-el-br-ti',$data,'element_border_transition','ms');
				$item_css+=vb_var_border_radius('--vb-el',$data,'element_radius');
			}
			
			
			$item_css+=vb_var_animation('--vb-el',$data,'element_animation'+$responsive);
			$item_css+=vb_var_unit('--vb-el-aos-tr-dr',$data,'element_animation_duration'+$responsive,'ms');
			$item_css+=vb_var_unit('--vb-el-aos-tr-dy',$data,'element_animation_delay'+$responsive,'ms'); 
			 
			 $css+=vb_item_css($wrapper,$item_css); 
  
			return vb_isset($css);  
		}; 
		vb_preview_element_js['element'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+'');
  			var $data =$args.data; 
			 var $shape= $().vb_element_background_shape($data,'element');
			$wrapper.vb_element_html( vb_isset($data['element_background_shape']),'shape','','[class*="vb-background-shape-"]',$shape );
			$wrapper.vb_add_class(
				$data,
				'element_hide_desktop',
				'vb-desktop-hide',
				'vb-desktop-hide'
  			);
			$wrapper.vb_add_class(
 				$data,
				'element_hide_tablet',
				'vb-tablet-hide',
				'vb-tablet-hide'
  			);
			
			$wrapper.vb_add_class(
 				$data,
				'element_hide_mobile',
				'vb-mobile-hide',
				'vb-mobile-hide'
  			);
			var $old_custom_id = $wrapper.attr('id');
			var $element_custom_id = vb_isset($data,'element_custom_id'); 
 			 if($element_custom_id !==$old_custom_id){
 				 $wrapper.attr('id',$element_custom_id);
 			 
			 }
			 if(!vb_isset($element_custom_id)){
 				 $wrapper.removeAttr('id');
			 }
			 
			var $old_custom_class = $wrapper.attr('element-custom-class');
			var $element_custom_class = vb_isset($data,'element_custom_class'); 
 			 if($element_custom_class !==$old_custom_class){
				$wrapper.removeClass($old_custom_class);
				 $wrapper.addClass($element_custom_class);
				 $wrapper.attr('element-custom-class',$element_custom_class);
 			 }
		
   	  };
	});
	</script>
	<?php
 
}
}