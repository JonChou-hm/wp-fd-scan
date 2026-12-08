<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	Social Icons Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_social_options' ) ) {
add_filter('vb_element_options', 'vb_social_options');
function vb_social_options($global) {
 	 
	
	$global['social'] = 
	[
		'name'					=> 	esc_html__('Social Icons','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/social.png',
 		'type'					=>  'element',
		'group'					=>__( 'General', 'visual-builder' ), 
   	]; 
	
 	$option=[];
   	$option['social_list']=[
		"name"					=> __('Social Icons List','visual-builder'),
   		"type"					=> "radio",
    	"default"				=>  vb_element_default( 'social_list'),
  		"options"				=> array(
 										"default" 			=> __('default','visual-builder'),
 										"custom"			=> __('Custom','visual-builder'),
										),
   	];
 	$list['icon']=[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
  		"preview"				=>true,
		"recommended"			=> "social_icons",
   	];
   
 
   	$list['link']=
	[
		"name"					=> __('Link','visual-builder'),
   		"type"					=> "text",
   		"input_width"			=> "100%",
   		"placeholder"			=> __('Paste URL or type','visual-builder'),
   		"side_full_width"			=> true,
  		"preview"				=> true,
		
   		"options"				=> array(
										
									),
 	];
  	$list['social_color']=
	[
		"name"					=> __('Icon Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
		"color_picker"			=>true,
  	];		 
  	$list['social_background']=
	[
		"name"					=> __('Background Color','visual-builder'),
   		"type"					=> "color",
   		"preview"				=> true,
		"color_picker"			=>true,
  	];	
	
 
	
	$default=array(
		'l'.wp_rand(100000000, 999999999)	=>  array( 
			"icon"		=> "vbicon-youtube",
 			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"icon"		=> "vbicon-instagram",
   			),
		'l'.wp_rand(100000000, 999999999)	=> array( 
			"icon"		=> "vbicon-facebook",

 			), 		 
		 
		 
	);	 
	
 	$option['social']=
	[
		"name"					=> __('Social Icons','visual-builder'),
   		"type"					=> "list",
   		"full_width"			=> true,
   		"preview"				=> true,
   		"preview_title"				=> 'icon',
   		"options"				=> $list,
 		"or_fold"				=>array( 'custom' => 'social_list'),
		"default" 				=>$default,
	];

	$option['is_external' ]=
	[
		"name"			=> __('Open in new window','visual-builder'),			
		"type"			=> "checkbox",
	];
	
	$option['nofollow' ]=
	[
		"name"			=> __('Add nofollow','visual-builder'),			
		"type"			=> "checkbox",
	];	
									 

 	$option['social_icons_style']=
	[
		"name"					=> __('Social Icons','visual-builder'),
   		"type"					=> "total_control",
		"preview"				=> true,
 		"group"					=> __('Social Icons','visual-builder'),
		 
   		"options"				=> 'social_icons_style',
 	];
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	  								
    
	$global['social']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Social Icons Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_social_config' ) ) {
add_filter('vb_element_social', 'vb_social_config');
function  vb_social_config( $args=array() ) {
  
	extract(vb_extract($args));
	
  	$social_list= vb_empty($data,'social_list',vb_element_default('social_list'));
	$social= vb_empty($data,'social');

	if($social_list==='default' && has_filter('vb_social_default')){
			$social=apply_filters('vb_social_default',array());
	}
 	$social_style= vb_empty($data,'social_style',vb_element_default('social_style'));
	if($social_style!=='custom'){
		$social_style='main';
	}
	 ?>
	<div class="vb-social vb-aw vb-social-style-<?php echo esc_attr($social_style);?>">
		<?php
		if(!empty($social)){
		foreach($social as $value){
			$icon = vb_empty($value,'icon');

			$url=array();
			$url['url']=vb_empty($value,'link');
			$url['is_external']=vb_empty($data,'is_external');
			$url['nofollow']=vb_empty($data,'nofollow');
  			echo wp_kses('<a class="'.vb_icon_return($icon).'" '.vb_element_url($url).'></a>',vb_kses());	
		}
		}?>
	</div>	
 <?php
}
}

 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Social Icons Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 if( ! function_exists( 'vb_social_css' ) ) {
 add_filter('vb_element_css_social', 'vb_social_css');
 function  vb_social_css( $args=array() ) {
	extract(vb_extract($args));
 	$wrapper=$wrapper.' .vb-el-'.$key.'';
 	$css='';
	$item_css=''; 
	$item_css.=vb_style_css('--vb-scl',$data,'social',$responsive); 
  	$css.=vb_item_css($wrapper.' *',$item_css);
 	
  	$count=0;
	$social_list= vb_empty($data,'social_list',vb_element_default('social_list'));
	
	
	$social= vb_empty($data,'social');

	if($social_list==='default' && has_filter('vb_social_default')){
			$social=apply_filters('vb_social_default',array());
	}
 	
	if(empty($responsive) && !empty($social) && $social_list==='custom'){
	foreach($social as $value){
		$count++;
		$social_css=vb_var('--scl-bg',$value,'social_background',true);
		$social_css.=vb_var('--scl-cr',$value,'social_color',true);
		$css.=vb_item_css($wrapper.' a:nth-child('.$count.')',$social_css);

	}
	}
 
	return $css;
 
} 
 }
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Social Icons Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_social_style' ) ) {
add_filter('vb_element_style_social', 'vb_social_style');
function  vb_social_style( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	$style=array();
	$social_list= vb_empty($data,'social_list',vb_element_default('social_list'));
	
	
	$social= vb_empty($data,'social');

	if($social_list==='default' && has_filter('vb_social_default')){
			$social=apply_filters('vb_social_default',array());
	}	
	if( !empty($social) && $social_list==='custom'){
 	foreach($social as $value){
  		$style=vb_icon_fontfamily($style,$value,'icon');
 	}
	}
   	return $style;
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Social Icons
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_social' ) ) {
add_action('vb_preview_main_element','vb_preview_social');
function  vb_preview_social() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
 
		vb_preview_element_css['social'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+'';
			var $data =$args.data;
			var $responsive =$args.responsive;
  			var $css='';
			var $item_css='';
    		$item_css+=vb_style_css('--vb-scl',$data,'social',$responsive); 
  			$css+=vb_item_css($wrapper+' *',$item_css);
			
			$count=0;
			if(vb_isset($responsive) ===''){ 
				var $social_list= vb_empty($data,'social_list',vb_isset(vb_element_default,'social_list'));
 				
				var $social=vb_empty($data,'social');
				if($social_list==='default' && typeof vb_social_default !== 'undefined' && vb_social_default){
					$social=vb_social_default;
				}				
				jQuery.each($social, function ($id,$value) {
					if(vb_isset($value['icon'])){ 
						$count++;
						var $social_css=vb_var('--scl-bg',$value,'social_background',true);
						$social_css+=vb_var('--scl-cr',$value,'social_color',true);
						$css+=vb_item_css($wrapper+' a:nth-child('+$count+')',$social_css);
					}
				});
 			}
			return vb_isset($css);
		
		};
	 
		vb_preview_element_style['social'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
 			var $data =$args.data;
 			 var $style = {};
			var $social_list= vb_empty($data,'social_list',vb_isset(vb_element_default,'social_list'));
 			var $social=vb_empty($data,'social');
			if($social_list==='default' && typeof vb_social_default !== 'undefined' && vb_social_default){
				$social=vb_social_default;
			}
			
			if($social_list==='custom'){
 		 	jQuery.each($social, function ($id, $value) {
 			if(vb_isset($value['icon'])){ 
				$style=vb_icon_fontfamily($style,$value,'icon');
 			}
			});
			}
			return vb_isset($style);
		};
		 
		vb_preview_element_js['social'] = function($object_args){
			var $args =Object.assign({}, $object_args);

			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-social' );
  			var $data =$args.data;
 			var $count=0;
 			
			var $html='';
			var $social_list= vb_empty($data,'social_list',vb_isset(vb_element_default,'social_list'));
			
			var $social=vb_empty($data,'social');
			if($social_list==='default' && typeof vb_social_default !== 'undefined' && vb_social_default){
				$social=vb_social_default;
			}
			
 			jQuery.each($social, function ($id, $value) {
 				var $icon =  vb_isset($value,'icon');
   	 			$html+='<a class="'+$().vb_icon_return($icon)+'"  ></a>';	
			});
			 
			var $social = $wrapper;
			var $social_html=$social.html();
			if($social_html!==$html){
				$social.html('').append($html);
			}
 			$wrapper.vb_social_style_js($data);
  	  };
	 }); 
    
	</script>
	<?php
}
}
 