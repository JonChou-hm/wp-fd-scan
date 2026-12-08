<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Google Map Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_google_map_options' ) ) {
add_filter('vb_element_options', 'vb_google_map_options');
function vb_google_map_options($global) {
 	
	$global['google_map'] = 
	[
		'name'					=>  __('Google Map','visual-builder'),
 		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/google_map.png',
 		'type'					=>  'element',
		'group'					=>	__( 'Basic', 'visual-builder' ), 
   	]; 
	
 	$option=[];
  	$option['location']=
	[
		"name"					=> __('Location','visual-builder'),
  		"default"				=> __('London Eye, London, United Kingdom','visual-builder'),		 
  		"type"					=> "textarea",
		"html_preview" 			=> '{{VALUE}}',
  		"full_width"		=> true,
  	];
	$option['google_map_style_heading']=
	[
  		"name"					=>  __('Google Map Style','visual-builder'),
  		"type"					=> "heading",
		
		"preview"				=> 	true,
   		"group"					=> __('Googe Map Style','visual-builder'),
   	];	 	
	
	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option['google_map_align'.$id]=
	[
		"name"					=> __('Alignment','visual-builder'),
   		"type"					=> "choose",
  		"preview"				=> true,
  		"responsive"			=> $responsive,
   		"group"					=> __('Googe Map Style','visual-builder'),
  		"options"				=>   'align',
  	];
 	}
	
	$option['google_map_zoom']=
	[
		"name"					=> __('Zoom','visual-builder'),
   		"type"					=> "number",
 		"range"					=> true,
		"max"					=> '20',
   		"group"					=> __('Googe Map Style','visual-builder'),
  	];
	
 	foreach (vb_repsonsive_array() as $id =>$responsive) {
 	$option['google_map_width'.$id ]=
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
  		"responsive"			=> $responsive,
  		"preview"				=> true,
   		"group"					=> __('Googe Map Style','visual-builder'),
  	];
 
 	$option['google_map_max_width'.$id ]=
	[
		"name"					=> __('Max Width','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'%','px'=>'px'),
		"range"					=> true,
		"max"					=> '100',
		"range_px"				=> true,
		"max_px"				=> '1500',
   		"preview"				=> true,
  		"responsive"				=> $responsive,
   		"group"					=> __('Googe Map Style','visual-builder'),
  	];
	
	
 	$option['google_map_height'.$id ]=
	[
		"name"					=> __('Height','visual-builder'),
   		"type"					=> "size",
		"unit"					=> array(''=>'px','%'=>'%'),
		"range"					=> true,
		"max"					=> '1000',
		"range_%"				=> true,
		"max_%"					=> '100',
   		"preview"				=> true,
  		"responsive"			=> $responsive,
   		"group"					=> __('Googe Map Style','visual-builder'),
  	];
	}
 
  	$option['google_map_border']=
	[
		"name"					=> __('Border','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"side_full_width" 	 		=>true,
		"number_set" 	 		=>true,
   		"group"					=> __('Googe Map Style','visual-builder'),
		"options"				=>  'border',						
	]; 	
  
	$option['google_map_shadow']=
	[
		"name"					=> __('Box Shadow','visual-builder'),
  		"type"					=> "popover",
		"preview"				=>true,
		"side_full_width" 			=>true,
		"number_set" 	 		=>true,
   		"group"					=> __('Googe Map Style','visual-builder'),
		"options"				=>  'shadow',						
	]; 	
    
  	$option['google_map_radius']=
	[
		"name"					=> __('Border Radius','visual-builder'),
  		"type"					=> "multi_options",
		"preview"				=>true,
		"side_full_width"		=>true,
		"name_bottom"			=>true,
		"flex"		 			=>true,
		"number_set" 	 		=>true,
   		"group"					=> __('Googe Map Style','visual-builder'),
		"options"				=>  'radius',						
	]; 	
	 

	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	$global['google_map']['options']=$option;
     return $global;
}
}

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Google Map Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_google_map_config' ) ) {
add_filter('vb_element_google_map', 'vb_google_map_config');
function vb_google_map_config( $args=array() ) {
	extract(vb_extract($args));
	?>
    <div class="vb-google-map-wrap">
    <div class="vb-google-map">
    <?php $google_map= 'https://maps.google.com/maps?q='.vb_empty($data,'location').'&amp;t=m&amp;z='.vb_empty($data,'google_map_zoom','10').'&amp;output=embed&amp;iwloc=near';?>
    <iframe loading="lazy" src="<?php echo esc_url($google_map)?>" title="<?php echo esc_attr(vb_empty($data,'location'));?>" aria-label="<?php echo esc_attr(vb_empty($data,'location'));?>"></iframe>
    </div>
    </div>
	<?php
} 
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Google Map Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_google_map_css' ) ) {
add_filter('vb_element_css_google_map', 'vb_google_map_css');
function vb_google_map_css( $args=array() ) {
	extract(vb_extract($args));
   	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$css='';
 return vb_item_css($wrapper,vb_style_css('--vb-gg-mp',$data,'google_map',$responsive)); 
   
} 
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Google Map
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_google_map' ) ) {
add_action('vb_preview_main_element','vb_preview_google_map');
function  vb_preview_google_map() {
	?>
	<script type="text/javascript" >
 	jQuery(document).ready(function($) {
		vb_preview_element['google_map'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $data=$args.data;
			var $location = vb_isset($data.location);
 			var $google_map= 'https://maps.google.com/maps?q='+vb_isset($location)+'&amp;t=m&amp;z=10&amp;output=embed&amp;iwloc=near'; 
			var html ='<div class="vb-google-map-wrap"><div class="vb-google-map"><iframe loading="lazy" src="'+$google_map+'" title="'+vb_isset($location)+'" aria-label="'+vb_isset($location)+'"></iframe></div></div>';
			return html;
		}; 
		
		vb_preview_element_css['google_map'] = function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
  			var $css='';
 			$css+=vb_item_css($wrapper,vb_style_css('--vb-gg-mp',$data,'google_map',$responsive)); 
			return vb_isset($css);
 		}; 
	 }); 
	</script>
	<?php
 
}
}
 