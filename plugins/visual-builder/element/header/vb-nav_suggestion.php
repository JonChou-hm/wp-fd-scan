<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_suggestion_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_suggestion_options');
function vb_nav_suggestion_options($global) {
 	 
	$global['nav_suggestion'] = 
	[
		'name'					=> 	esc_html__('Nav Suggestions','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_suggestion.png',
 		'type'					=>  'element',
  		'group'				=>__( 'Header', 'visual-builder' ), 
	]; 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu General
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
  
  	$option['suggestion']= 
	[
		"name"					=>__('Select Suggestions','visual-builder'),
   		"type"					=> "select",
  		"default"				=>  vb_header_default('suggestion'),
   		"options"				=>  vb_nav_menus_options(),
	];
	
   
  	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('suggestion_label_type'),
  		"none"					=> 'hide',
		"options"				=> array(
 										"hide" 				=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
  									),
  	];
  	$option['label_text']=
	[
		"name"					=> __('Label Text','visual-builder'),
    	"and_fold"				=>  array(
										"text"  => "label_type",

 									),		
    	"type"					=> "text",
    	"input_width"			=> "100%",
  		"placeholder"			=>  vb_header_default('suggestion_label_text'),
   	];
  
	  
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu - Layout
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
	
 
    $option['nav_between']=
	[
		"name"					=> __('Space Between','visual-builder'),
 		"type"					=> "number",
		"unit"					=> 'px',
		"range"					=> true,
		"max"					=> 100,
		"range_em"				=> true,
		"max_em"				=>  10,
		"step_em"				=>  0.1,
 		"preview"				=> true,
		"group"					=> __('Layout','visual-builder'),
	]; 
	 
  
 	$option['nav_item_box']=
	[
		"name"					=> __('Box Item Layout','visual-builder'),
 		"type"					=> "radio_image",
  		"default"				=> vb_header_default('menu_nav_item_box'),
		"group"					=> __('Layout','visual-builder'),
 		"preview"				=> true,
   		"options"				=> 	'nav_box'
	
	];	
 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu - Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$menu_style=vb_menu_style_options('nav_',__('Style','visual-builder'),__('Style','visual-builder'));
	unset($menu_style['nav_between']);
  	$menu_style['nav_between_border']['or_fold']=['fixed' => 'position'];

	$menu_style['nav_item_padding']['or_fold']=['boxed' => 'nav_item_box'];
	
	$menu_style['nav_item_background_start']['or_fold']=['boxed' => 'nav_item_box'];	
	$menu_style['nav_item_hover_background_start']['or_fold']=['boxed' => 'nav_item_box'];
	
	unset($menu_style['nav_icon_background']);
	unset($menu_style['nav_icon_background_start']);
	unset($menu_style['nav_icon_background_end']);
	unset($menu_style['nav_icon_hover_background_start']);
	unset($menu_style['nav_icon_hover_background_end']);
	unset($menu_style['nav_icon_color_start']);
	unset($menu_style['nav_icon_color_end']);
	unset($menu_style['nav_icon_color']);
	unset($menu_style['nav_icon_hover_color_start']);
	unset($menu_style['nav_icon_hover_color_end']);
	unset($menu_style['nav_icon_size']);
 	
	  
	$menu_style['nav_label_color_start']['or_unfold']=['hide' => 'label_type'];
	$menu_style['nav_label_hover_color_start']['or_unfold']=['hide' => 'label_type'];
	$menu_style['nav_label_typography']['or_unfold']=['hide' => 'label_type'];


	$menu_style['nav_description_color']['name']=__('Suggestion Color','visual-builder');
	$menu_style['nav_description_hover_color']['name']=__('Suggestion Color','visual-builder');
	$menu_style['nav_description_color_start']['or_unfold']=['hide' => 'description_type'];
	$menu_style['nav_description_hover_color_start']['or_unfold']=['hide' => 'description_type'];
	$menu_style['nav_description_typography']['or_unfold']=['hide' => 'description_type'];
	
	
	$menu_style['nav_description_typography']['name']=__('Suggestion Typography','visual-builder');

 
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
	$menu_style['nav_item_shadow_hover_start']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
	$menu_style['nav_item_radius']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
 	$option=array_replace($option,$menu_style);					
	
 	$global['nav_suggestion']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_suggestion_config' ) ) {
add_filter('vb_element_nav_suggestion', 'vb_nav_suggestion_config');
function  vb_nav_suggestion_config( $args=array() ) {
	extract(vb_extract($args));
    
	$suggestion=vb_empty($data,'suggestion');
	$classes = array();
	$classes[]='vb-nav-suggestion';
    $classes[]=vb_nav_classes($data,'suggestion');
  
  
  
	$icon=vb_nav_icon($data,'suggestion');
	$label=vb_nav_label($data,'suggestion');
	$description=vb_nav_description($data,'suggestion');

	 
	
	
	// ---------------------------------------- Sub -----------------------------------------/?>
     <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
 		
        <?php if(!empty($label)){?>
        <li class="vb-suggestion-label"><a><?php echo wp_kses($label,vb_kses());?></a> </li>
        <?php }?> 
            
 		<?php 
		
		wp_nav_menu( 
			array(
				'container'			=> '',
				'items_wrap' => '%3$s',
				'fallback_cb'		=> array(
											'first'				=> true,
											'menu_location'		=> 'main',
											'suggestion'		=> true,
											'wrapper'			=> $wrapper,
 											'icon' 				=> 'icon',
											'label'				=> '',
											'description' 		=> 'text',
											'pointer' 			=> false
										),
				'menu_class'		=> join( ' ', $classes ),
				'theme_location'	=> false,
				'menu' 				=> $suggestion,
				'walker'			=> new vb_Walker_Nav_Menu 
			) 
		); 
		
		?>
	</div>    
	<?php
		
	}
}
 

 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Suggestion
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_suggestion' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_suggestion');
function vb_preview_nav_suggestion() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {

		vb_preview_element_js['nav_suggestion'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > [class*="vb-nav-"]');
  			var $data =$args.data;
	 		$wrapper.vb_nav_class_js($data,'suggestion');	 
			
    	};
	});
	   
	</script>
	<?php
}
}
 
 
 
  