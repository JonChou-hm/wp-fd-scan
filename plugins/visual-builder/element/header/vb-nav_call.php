<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Call Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_call_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_call_options');
function vb_nav_call_options($global) {
 	 
	$global['nav_call'] = 
	[
		'name'					=> 	esc_html__('Nav Call','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_call.png',
 		'type'					=>  'element',
 		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
 
 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			General
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	
	
	
  	$option['icon_type']=
	[
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  vb_header_default('call_icon_type'),
  		"type"					=> "radio",
     	"options"				=> array(
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Custom Icon','visual-builder'),
   		"type"					=> "icon",
 		"recommended"			=> "call",
		"or_fold"				=>  array("icon"  => "icon_type"),
	];
	

 	$option['image']=
	[
		"name"					=> __('Custom Image','visual-builder'),
   		"type"					=> "image",
   		"and_fold"				=>  array(
										"image"  => "icon_type",
  									),
	]; 	
	
	 
  
  	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('call_label_type'),
		
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
    									),
  	];
 
 	$option['label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"				=>  vb_header_default('call_label_text'),
   	];
 	 
	
	$option['description_type']=
	[
		"name"					=> __('Description','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('call_description_type'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
    									),
  	];
 
 	$option['description_text']=
	[
		"name"					=> __('Description Text','visual-builder'),
   		"type"					=> "text",
   		"input_width"			=> "100%",
   		"or_fold"				=>  array("text"  => "description_type"),
  		"placeholder"				=>  vb_header_default('call_description_text'),
  	];

	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
	$option['nav_margin']=
	[
		"name"					=> __('Margin','visual-builder'),
		"type"					=> "multi_options" ,
		"side_full_width"		=> true,
		"name_bottom"		 	=> true,
		"flex"		 		=> true,
		"preview"				=> true,
		"options"				=> 'padding' ,
		"number_set"			=>true,
		"group"					=>  __('Layout','visual-builder'),
 					  
	]; 	  	
	$option['nav_layout_width']= 
	[
		"name"					=> __('Width Layout','visual-builder'),
   		"type"					=> "radio",
   		"group"					=>  __('Layout','visual-builder'),
 		"preview"				=> true,
		"options"				=> array(
										"" =>__('Auto','visual-builder'),
 										"full" =>__('Full Width','visual-builder'),
									),
 	];   	
	
  	$option['nav_height_element']= 
	[
		"name"					=> __('Element Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	];  
	
  	$option['nav_sticky_height_element']= 
	[
		"name"					=> __('Sticky Element Height','visual-builder'),
		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> '500',
   		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
 	];  
	
  
	 
 
	$option['nav_layout']= [
		"name"					=> __('Layout Position','visual-builder'),
   		"type"					=> "radio_image",
 		"preview"				=> true,
  		"default"				=>  vb_header_default('wish_nav_layout'),
   		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>  'nav_layout',
	];	
 	$option['nav_item_box']=
	[
		"name"					=> __('Box Layout','visual-builder'),
 		"type"					=> "radio_image",
  		"default"				=> vb_header_default('wish_nav_item_box'),
		"group"					=> __('Layout','visual-builder'),
 		"preview"				=> true,
   		"options"				=> 	'nav_box'
	
	];	

	$option['nav_icon_box']=[
		"name"					=> __('Icon Box Layout','visual-builder'),
 		"type"					=> "radio_image",
 		"preview"				=> true,
  		"default"				=> vb_header_default('wish_nav_icon_box'),
		"group"					=> __('Layout','visual-builder'),
		"or_unfold"				=> ['hide' => 'icon_type'],
 		"preview"				=> true,
   		"options"				=> 	'nav_icon_box'
	];		 
    
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	$menu_style=vb_menu_style_options('nav_',__('Style','visual-builder'),__('Style','visual-builder'));
	unset($menu_style['nav_between']);
	unset($menu_style['nav_between_border']);
 	$menu_style['nav_between_border']['or_fold']=['fixed' => 'position'];
 
	$menu_style['nav_item_padding']['or_fold']=['boxed' => 'nav_item_box'];
	$menu_style['nav_item_background_start']['or_fold']=['boxed' => 'nav_item_box'];	
	
	$menu_style['nav_icon_background_start']['and_fold']=['boxed' => 'nav_icon_box'];
	$menu_style['nav_icon_hover_background_start']['and_fold']=['boxed' => 'nav_icon_box'];
	
 	$menu_style['nav_icon_color_start']['or_unfold']=['hide' => 'icon_type'];
	$menu_style['nav_icon_hover_color_start']['or_unfold']=['hide' => 'icon_type'];
 	$menu_style['nav_icon_size']['or_unfold']=['hide' => 'icon_type'];
	
	$menu_style['nav_label_color_start']['or_unfold']=['hide' => 'label_type'];
	$menu_style['nav_label_hover_color_start']['or_unfold']=['hide' => 'label_type'];
	$menu_style['nav_label_typography']['or_unfold']=['hide' => 'label_type'];
 	 
	$menu_style['nav_description_color_start']['or_unfold']=['hide' => 'description_type'];
	$menu_style['nav_description_hover_color_start']['or_unfold']=['hide' => 'description_type'];
	$menu_style['nav_description_typography']['or_unfold']=['hide' => 'description_type'];
	

	unset($menu_style['nav_pointer_color_start']);
	unset($menu_style['nav_pointer_color']);
	unset($menu_style['nav_pointer_color_end']);
	
	unset($menu_style['nav_pointer_hover_color_start']);
	unset($menu_style['nav_pointer_hover_color']);
	unset($menu_style['nav_pointer_hover_color_end']); 
	unset($menu_style['nav_pointer_size']);
  	
 	unset($menu_style['nav_primary_start']);
 	unset($menu_style['nav_primary_hover_start']);
	unset($menu_style['nav_primary_background']);
	unset($menu_style['nav_primary_hover_background']);
	unset($menu_style['nav_primary_color']);
	unset($menu_style['nav_primary_hover_color']);
	unset($menu_style['nav_primary_end']);
	unset($menu_style['nav_primary_hover_end']);
 	
 	$menu_style['nav_item_shadow_start']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
	$menu_style['nav_item_radius']['or_fold']=[['boxed' => 'nav_box'],['boxed' => 'nav_icon_box']];
 	$option=array_replace($option,$menu_style);		
			
 	$global['nav_call']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Call Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_call_config' ) ) {
add_filter('vb_element_nav_call', 'vb_nav_call_config');
function  vb_nav_call_config( $args=array() ) {
	extract(vb_extract($args));
  	$classes = array();
	$classes[]='vb-nav-call';
     $classes[]=vb_nav_classes($data,'call');

  	$link_class="";
 	$link='';
 	
	$icon=vb_nav_icon($data,'call');
	$label=vb_nav_label($data,'call');
	$description=vb_nav_description($data,'call'); 

	?>
    
    <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">

        <li>
 			<a><?php
                vb_background_shape($data,'nav_item');
				echo wp_kses($icon,vb_kses());
 				if($label && $description) echo '<span class="vb-twoline">';
 				echo wp_kses($label,vb_kses());
 				echo wp_kses($description,vb_kses());
				if($label && $description) echo '</span>';
			?></a> 
            	 
		
		</li>     
	</div>     
 
<?php 
	
	
}
}
  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Nav Call
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_call' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_call');
function vb_preview_nav_call() {
	?>
	<script type="text/javascript" >
	 
	jQuery(document).ready(function($) {
 
		vb_preview_element_js['nav_call'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > [class*="vb-nav-"]');
  			var $data =$args.data;
  	 
	 		$wrapper.vb_nav_class_js($data,'contact_us');	 
			
    	};
	});

	</script>
	<?php
}
}
 
 
 