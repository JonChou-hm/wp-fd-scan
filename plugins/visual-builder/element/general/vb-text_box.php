<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_text_box_options' ) ) {
add_filter('vb_element_options', 'vb_text_box_options');
function vb_text_box_options($global) {
 	 
	$global['text_box'] = 
	[
		'name'					=> 	__('Text Box','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/text_box.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
 	$option['tbox']=
	[
			"name"					=> __('Title Box','visual-builder'),
			"type"					=> "total_control",
 			"options"				=> 'tbox',
 			"default"				=>  array('tbox_text'=>vb_translate_default('title')),
			"remove_options"		=> array(
											'tbox_start',
											'tbox_end',
 										),
  	]; 
	$option['general']=
	[
			"name"					=> __('General','visual-builder'),
			"type"					=> "heading",
 
  	]; 
	$option['text']=[
		"name"					=> __('Text Editor','visual-builder'),
  		"default"				=> __('Lorem ipsum dolor sit amet, consectetur adipiscing elit. Ut elit tellus, luctus nec ullamcorper mattis, pulvinar dapibus leo.','visual-builder'),
  		"type"					=> "editor",
  		"preview"				=> true,
		"html_preview" 			=> '{{VALUE}}',
   		"full_width"		=> true,
 	];
  
	
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Layout
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
	
	$option['box_style']=
	[
		"name"					=>  __('Box Style','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> 	true,
		"prefix"				=> 	'',
 		"group"					=>  __('Box Style','visual-builder'),
  		"options"				=> "box_normal_style", 
		"default"				=>  '',

 		
	];	
	
	
   	$option['box_style']["change_options"]['box']['options']=['boxed-content'=>__('Boxed Content','visual-builder')];
																		
	if(vb_element_default('blog_box')!=='none' ){

		$option['box_style']["change_options"]['box_style']['or_fold']= [''=>'box'];
 	}
		
	    
	$option['tab_group'][__('Title Box Style','visual-builder')]=
	[
		"or_fold"			=> array(
 									array('isset'=>'tbox_text'),
									array('isset'=>'tab'),
									array('isset'=>'view_all')
									),
	];
	$option['tbox_style']=
	[
		"name"					=>  __('Title Box Style','visual-builder'),
		"type"					=> "total_control",
		"preview"				=> 	true,
		"group"					=>  __('Title Box Style','visual-builder'),
		"options"				=> "tbox_style", 
		"remove_options"		=> array('tab_style','view_all_style'),
		
		 
	];	 
	 
	 
 
	$option['text_style']=
	[
  		"name"					=>  __('Text Style','visual-builder'),
   		"prefix"				=> "text_", 
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"group"					=>  __('Text Style','visual-builder'),
   		"options"				=> "text_normal_style", 
   		"remove_options"		 => array(
		
										'text_space',
										'text_text_shadow',
										'text_text_stroke',
										'text_typography_second',
 										 ), 
  	];	  
	 
	   
 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	
	 
	$global['text_box']['options']=$option;
     return $global;
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_text_box_config' ) ) {
add_filter('vb_element_text_box', 'vb_text_box_config');
 function vb_text_box_config( $args=array() ) {
	extract(vb_extract($args)); 
	
	$data=is_array($data)?$data:array();
 	
	$classes = array(
 		'vb-text_box',
  		'vb-item-wrapper',
     	vb_box_class($data),
	);

 	
	?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
 	 	<?php vb_box_class($data,'box','boxed');?>  
 		<?php vb_tbox($data);?>
        <div class="vb-item-content">
	  	<?php vb_box_class($data,'box','boxed-content');?>  
            <div class="vb-text-wrap"> 
             <div class="vb-txt-text"><?php  echo vb_empty($data,'text',' '); ?></div>
            </div>
  		</div>
    </div>        
	<?php
	 
 
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_text_box_css' ) ) {
add_filter('vb_element_css_text_box', 'vb_text_box_css');
 function  vb_text_box_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';  	 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
	$item_css=''; 
	$item_css.=vb_tbox_style_css($data,$responsive); 
	$item_css.=vb_box_style_css($data,$responsive);
	$item_css.=vb_style_css('--vb-txt',$data,'text',$responsive);
   	$css.=vb_item_css($wrapper,$item_css);
 	return $css;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_text_box_style' ) ) {
add_filter('vb_element_style_text_box', 'vb_text_box_style');
function  vb_text_box_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
  	return vb_fontfamily_style(array(),$data);
   	return $style;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Blog Tags 
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_preview_text_box' ) ) {
add_action('vb_preview_main_element','vb_preview_text_box');
function  vb_preview_text_box() {
	?>
	<script type="text/javascript" >
	jQuery(document).ready(function($) {
  		vb_preview_element_css['text_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
  			var $css='';
			var $item_css='';
			$item_css=''; 
			$item_css+=vb_tbox_style_css($data,$responsive); 
			$item_css+=vb_box_style_css($data,$responsive);
			$item_css+=vb_style_css('--vb-txt',$data,'text',$responsive);
			$css+=vb_item_css($wrapper,$item_css);
   		    return vb_isset($css);
  		};
		 
		vb_preview_element_style['text_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
 			var $style = {};
   			$style= vb_fontfamily_style({},$data); 

			return vb_isset($style);
 		};
 	   
		vb_preview_element_js['text_box'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-text_box');
  			var $data =$args.data;
			var $old_html=$wrapper.find('.vb-txt-text').html();
			var $html =vb_isset($data,'text',' ');
 			if($old_html!==$html){
				$wrapper.find('.vb-txt-text').html('').append($html);
			}
 			$wrapper.vb_box_class_js($data);
 
 	  };

	}); 
	</script>
	<?php
}
}