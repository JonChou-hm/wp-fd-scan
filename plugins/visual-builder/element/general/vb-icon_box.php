<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Icon Box Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_icon_box_options' ) ) {
add_filter('vb_element_options', 'vb_icon_box_options');
function vb_icon_box_options($global) {
 	
	
	
	$global['icon_box'] = 
	[
		'name'			=> 	esc_html__('Icon Box','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/icon_box.png',
 		'type'			=>  'element',
		'group'				=>__( 'General', 'visual-builder' ), 
   	]; 
 	$option=[];
	
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  'vbicon-star',
  		"type"					=> "icon",
  		"preview"					=>true,
  	];
 
   	$option['title']=
	[
		"name"					=> __('Title','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet','visual-builder'),
  		"type"					=> "text",
  		"input_width"			 => "100%",
  		"html_preview"			 => "{{VALUE}}",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 	];

 	 
   	$option['excerpt']=
	[
		"name"					=> __('Excerpt','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit, sed do eiusmod tempor incididunt ut labore et dolore','visual-builder'),
  		"type"					=> "textarea",
  		"preview"				=> true,
  		"side_full_width"			=> true,
 	];
  
	$option['html_tag']= 
	[
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
  		"options"				=> 'html_tag',						

 		  
	];
	
	
	
 	$option['button']=
	[
		"name"					=> __('Button Text','visual-builder'),
  		"default"				=> __('Button','visual-builder'),
  		"type"					=> "text",
  		"preview"				=> true,
  	];
 

  	$option['button_icon']=
	[
		"name"					=> __('Button Icon','visual-builder'),
   		"type"					=> "icon",
		 'or_fold'				=>'button',
  		"preview"				=> true,
  	];	
	
   	$option['link']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "url",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
   		"options"				=> 'url',
 	];
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	
	 $option['module']=
	[
		"name"					=>  __('Icon Alignment','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Layout','visual-builder'),
  		"options"				=> "module", 
  		"default"				=>  array(
										'layout'	=> 'top',
 									),
   		"remove_options"		 => array(	
										'grid',
										'row',
										'between'
									), 
 		
	];
  
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Box Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
 
	$option['item_style']=
	[
		"name"					=>  __('Item Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "item_style", 
  		"remove_options"		=>  array(
				
				
 									'between',
									'between_border',
 									'item_box_second',
									'item_style_second'
 
 								),
		
	];	
	$option['item_style']['change_options']['item_style']['remove_options']=['item_details_offset'];
	$option['item_style']['change_options']['item_box']['remove_options']=['boxed-2','boxed-3','details-boxed','details-boxed-2'];
	 
 	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Icon Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	$option['tab_group'][__('Icon Style','visual-builder')]=array(
		 'or_fold'=>'icon',
	);
   
 
	$option['icon_style']=
	[
  		"name"					=>  __('Icon Style','visual-builder'),
  		"type"					=> "total_control",
  		"prefix"				=> "icon_",
		"preview"				=> 	true,
  		"options"				=> "icon_style", 
 		"group"					=>  __('Icon Style','visual-builder'),
 		"remove_options"		=>  array(
				
				
									'icon_align'
								),
		
  	];	
	$option['icon_style']['change_options']['icon_color']['type']= 'gradient_color';	
	$option['icon_style']['change_options']['icon_hover_color']['type']= 'gradient_color';
	
 	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Title Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
	  $option['tab_group'][__('Content Style','visual-builder')]=
	 [
		 'or_fold'=>array(array('isset'=>'title'),array('isset'=>'excerpt')),
 	 ];
 	 			
 	$option['title_style']=
	[
  		"name"					=>  __('Title Style','visual-builder'),
   		"prefix"				=> "title_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_style", 
   		"remove_options"		 => array(

										'title_space',
										'title_align',
										'title_typography_second'
									), 
  	];	  
	
	$option['title_style']['change_options']['title_color']['type']= 'gradient_color';	
	$option['title_style']['change_options']['title_hover_color']['type']= 'gradient_color';	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Excerpt Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
  
 	$option['excerpt_style']=
	[
  		"name"					=>  __('Excerpt Style','visual-builder'),
   		"prefix"				=> "excerpt_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Content Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
										'excerpt_align',
										'excerpt_text_stroke',
										'excerpt_typography_second'

									), 
  	];	   
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																		Button Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/ 
  	
	  $option['tab_group'][__('Button Style','visual-builder')]=
	 [
		 'or_fold'=>'button',
 	 ];
 	 	
	$option['button_style']=
	[
 		"name"					=> __('Button Style','visual-builder'),		
  		"type"					=> "total_control",
		"preview"				=> 	true,
 		"prefix"				=> 	'button_',
  		"group"					=>  __('Button Style','visual-builder'),
  		"options"				=> "button_style", 
	 	"remove_options"		=>  array(	
  										'button_align', 
				  						'button_between',	
										'button_typography_second'
					
									),
  	];	 
	
 
	/********************************************* Element ***********************************************/
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  					
    
	$global['icon_box']['options']=$option;
     return $global;
} 
}

 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Icon Box Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_box_config' ) ) {
 add_filter('vb_element_icon_box', 'vb_icon_box_config');
function  vb_icon_box_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	$classes = array(
 		'vb-icon-box vb-item',
    	vb_box_class($data),
		vb_item_box_class($data),
  		vb_module_class($data),
  		vb_icon_class($data),
  		vb_button_class($data),
     );
 	
	?>
    <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
	<div class="vb-post-icon">
    	<?php if(!empty($data['icon']))  vb_element_icon($data);?>
  		 <div class="vb-details vb-aw">
         	<?php 
			if(!empty($data['title'])) vb_element_title($data);
			if(!empty($data['excerpt'])) vb_element_excerpt($data);
			if(!empty($data['button'])) vb_element_button($data);
			?>
		</div>
	</div>	
	</div>	
 
 <?php
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Icon Box Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_box_css' ) ) {
add_filter('vb_element_css_icon_box', 'vb_icon_box_css');
function vb_icon_box_css( $args=array() ) {
	extract(vb_extract($args));
  	$wrapper=$wrapper.' .vb-el-'.$key.' *';

	$css='';
	$item_css=''; 
  	$item_css.=vb_module_style_css($data,$responsive); 
 	$item_css.=vb_box_style_css($data,$responsive); 
  	$item_css.=vb_style_css('--vb-icn',$data,'icon',$responsive); 
 	$item_css.=vb_style_css('--vb-tl',$data,'title',$responsive);
 	$item_css.=vb_style_css('--vb-ex',$data,'excerpt',$responsive);
 	$item_css.=vb_style_css('--vb-btn',$data,'button',$responsive,'','px','%','em'); 
 	$css.=vb_item_css($wrapper,$item_css);
    
	return $css;
 
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Icon Box Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_icon_box_style' ) ) {
 add_filter('vb_element_style_icon_box', 'vb_icon_box_style');
 function  vb_icon_box_style( $args=array() ) {
	extract(vb_extract($args));
  	return vb_fontfamily_style(array(),$data);
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Icon Box
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_icon_box' ) ) {
add_action('vb_preview_main_element','vb_preview_icon_box');
function  vb_preview_icon_box() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['icon_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $data=$args.data;
			
  			var $html='<div class="vb-icon-box vb-item vb-module-top">';
 			$html+='<div class="vb-post-icon">';
 			$html+=$().vb_element_icon($data);
 			$html+='<div class="vb-details vb-aw">';
			$html+=$().vb_element_title($data);
			$html+=$().vb_element_excerpt($data);
			$html+=$().vb_element_button($data);
		 	$html+='</div>';
			$html+='</div>';
			$html+='</div>';
			return $html;
		}; 
		
 
		vb_preview_element_css['icon_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
			var $css='';
			var $item_css='';
 		 	$item_css+=vb_module_style_css($data,$responsive); 
   			$item_css+=vb_box_style_css($data,$responsive); 
			$item_css+=vb_style_css('--vb-icn',$data,'icon',$responsive); 
			$item_css+=vb_style_css('--vb-tl',$data,'title',$responsive);
			$item_css+=vb_style_css('--vb-ex',$data,'excerpt',$responsive);
			$item_css+=vb_style_css('--vb-btn',$data,'button',$responsive,'','px','%','em'); 
			$css+=vb_item_css($wrapper,$item_css);
  			return vb_isset($css);  
		};
		
 		vb_preview_element_style['icon_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);
  			var $data =$args.data;
   			$style= vb_fontfamily_style({},$data); 
 			return vb_isset($style);
  		
		};
		
 		vb_preview_element_js['icon_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-icon-box');
  			var $data =$args.data;
			
			var $old_html =$wrapper.find('.vb-post-icon').html();
   			var $html=$().vb_element_icon($data);
 			$html+='<div class="vb-details vb-aw">';
			$html+=$().vb_element_title($data);
			$html+=$().vb_element_excerpt($data);
			$html+=$().vb_element_button($data);
			$html+='</div>';
 			if($html!==$old_html){
				$wrapper.find('.vb-post-icon').html('').append( $html);
			}
  		
			$wrapper.vb_module_class_js($data);
			$wrapper.vb_box_class_js($data);
 			$wrapper.vb_icon_class_js($data);
 			$wrapper.vb_button_class_js($data);
 		 
				 
 	  }; 
	 }); 

	</script>
	<?php
 
}
}