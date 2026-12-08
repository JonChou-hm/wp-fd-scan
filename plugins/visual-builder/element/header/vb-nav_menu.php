<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_menu_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_menu_options');
function vb_nav_menu_options($global) {
 	 
	$global['nav_menu'] = 
	[
		'name'					=> 	esc_html__('Nav Menu','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_menu.png',
 		'type'					=>  'element',
 		'responsive'					=>  'desktop',
 		'group'				=>__( 'Header', 'visual-builder' ), 
	]; 
 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu General
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
  
  	$option['menu']= 
	[
		"name"					=>__('Select Menu','visual-builder'),
   		"type"					=> "select",
  		"default"				=>  vb_header_default('menu'),
   		"options"				=>  vb_nav_menus_options(),
	];
	
 	$option['position']= 
	[
		"name"					=> __('Menu Position','visual-builder'),
   		"type"					=> "radio",
   		"default"				=> vb_header_default('menu_position'),
  		"options"				=>  array(
  										'fixed'		=> __('Fixed','visual-builder'), 
 										'sub'		=> __('Sub Menu','visual-builder'), 
  								),
   	];
 	$option['icon_type']=
	[
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  '',
  		"type"					=> "radio",
  		"none"					=> 'hide',
  		"default"				=>  vb_header_default('menu_icon_type'),
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
 										"image"			=> __('Image','visual-builder'),
  									),
   	];
  
 
 	$option['icon']=
	[
		"name"					=> __('Custom Icon','visual-builder'),
   		"type"					=> "icon",
   		"recommended"			=> "menu",
   		"and_fold"				=>  array(
										"icon"  => "icon_type",
										"sub" 	 => "position",
 									),
	]; 

 
 	$option['image']=
	[
		"name"					=> __('Custom Image','visual-builder'),
   		"type"					=> "image",
   		"and_fold"				=>  array(
										"image"  => "icon_type",
										"sub" 	 => "position",
 									),
	]; 	
	
	 
  	$option['label_type']=
	[
		"name"					=> __('Label','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('menu_label_type'),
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
										"sub"  => "position",
 									),		
    	"type"					=> "text",
    	"input_width"			=> "100%",
  		"placeholder"			=>  vb_header_default('menu_label_text'),
   	];
  
 	$option['description_type']=
	[
		"name"					=> __('Description','visual-builder'),
		"type"					=> "radio",
  		"none"					=> 'hide',
		"default"				=>  vb_header_default('menu_description_type'),
     	"options"				=> array(
 										"hide" 				=> __('Hide','visual-builder'), 
										"text" 				=> __('Show','visual-builder'),
  									),
  	];
	
 
	$option['description_text']=
	[
		"name"					=> __('Description Text','visual-builder'),
		"type"					=> "text",
		"input_width"			=> "100%",		
		"placeholder"			=>  vb_header_default('menu_description_text'),
		"and_fold"				=>  array("text"  => "description_type","sub"  => "position"),
	];
 		 
	$option['pointer']=
	[
		"name"					=> __('Pointer','visual-builder'),
  		"default"				=>  '',
  		"type"					=> "radio",
   		"default"				=>  vb_header_default('menu_pointer'),
  		"none"					=> 'hide',
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show"			=> __('Show','visual-builder'),
  									),
   	];
	 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu - Heading
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
*************************************************************************************************************************************************************************/
	$option['sub_heading']= 
	[
		"name"					=> __('Sub Menu','visual-builder'),
   		"type"					=> "heading",
   		"and_fold"				=> array( 'sub'=>'position')
 	];
   	$option['sub_type']= 
	[
		"name"					=> __('Sub Menu Type','visual-builder'),
   		"type"					=> "radio_image",
  		"default"				=>  vb_header_default('menu_sub_type'),
   		"and_fold"				=> array( 'sub'=>'position'),
  		"options"				=>  array(
   										'dropdown'		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/dropdown.jpg',
 										'side'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/side-start.jpg',
  									),
	];
	
 	$option['sub_heading_text']= 
	[
		"name"					=> __('Sub Menu Heading Text','visual-builder'),
   		"type"					=> "text",
   		"placeholder"				=>  vb_header_default('menu_sub_heading_text'),
  		"input_width"				=> '100%',
   		"and_fold"				=> array('side'	=>'sub_type','sub'=>'position')
 		
  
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
	 
 
	$option['nav_layout']= [
		"name"					=> __('Layout Position','visual-builder'),
   		"type"					=> "radio_image",
 		"preview"				=> true,
  		"default"				=>  vb_header_default('menu_nav_layout'),
   		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>  'nav_layout',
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

	$option['nav_icon_box']=[
		"name"					=> __('Icon Box Layout','visual-builder'),
 		"type"					=> "radio_image",
 		"preview"				=> true,
  		"default"				=> vb_header_default('menu_nav_icon_box'),
		"group"					=> __('Layout','visual-builder'),
		"or_unfold"				=> ['hide' => 'icon_type'],
 		"preview"				=> true,
   		"options"				=> 	'nav_icon_box'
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
	
 	$menu_style['nav_pointer_color_start']['or_unfold']=['hide' => 'pointer'];
	$menu_style['nav_pointer_hover_color_start']['or_unfold']=['hide' => 'pointer'];
	$menu_style['nav_pointer_size']['or_unfold']=['hide' => 'pointer'];
  	$menu_style['nav_primary_start']['or_fold']=['fixed' => 'position'];
  	
	
	$menu_style['nav_item_shadow_start']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
	$menu_style['nav_item_shadow_hover_start']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
	$menu_style['nav_item_radius']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
 	$option=array_replace($option,$menu_style);					
	
 	$global['nav_menu']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_menu_config' ) ) {
add_filter('vb_element_nav_menu', 'vb_nav_menu_config');
function  vb_nav_menu_config( $args=array() ) {
	extract(vb_extract($args));
    
	$menu=vb_empty($data,'menu');
	$classes = array();
	$classes[]='vb-nav-menu';
    $classes[]=vb_nav_classes($data,'menu');
  
  
  	$sub_type=vb_empty($data,'sub_type');

	$position=vb_empty($data,'position',vb_header_default('menu_position'));
	
 	if($sub_type==='side' && $position==='sub'){
		$classes[]='vb-nav-sub-side';
	}else if($sub_type==='sub' && $position==='sub'){
		$classes[]='vb-nav-clicked';
		
	}
  	
	$icon=vb_nav_icon($data,'menu');
	$label=vb_nav_label($data,'menu');
	$description=vb_nav_description($data,'menu');
	$pointer=vb_nav_pointer($data,'menu');
	 
	
	
	// ---------------------------------------- Sub -----------------------------------------/
	if($position==='sub'){?>
    
    
		<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
        
			<li>
            	<a><?php
					echo wp_kses($icon,vb_kses());
					if($label && $description) echo '<span class="vb-twoline">';
					echo wp_kses($label,vb_kses());
					echo wp_kses($description,vb_kses());
					if($label && $description) echo '</span>';
					echo wp_kses($pointer,vb_kses());
					
				?></a> 
    
 	   			<?php
				
				if($sub_type==='side' ){
					echo wp_kses(vb_side_heading($data,'menu'),vb_kses());
					wp_nav_menu( 
						array(
							'container'			=> '',
							'fallback_cb'		=> array( 
														'menu_location'		=> 'main',
														'icon' 				=> 'icon',
														'label'				=> 'text',
														'description' 		=> 'text',
														'pointer' 			=> 'show',
													),
							'menu_class'		=> 'vb-side-list vb-menu  vb-side-content',
							'theme_location'	=> false,
							'menu' 				=> $menu,
							'walker'			=> new vb_Walker_Nav_Menu 
						) 
					);
				}else{
					
					?>
                    <div class="vb-drop-box">
                    <?php
 					wp_nav_menu( 
						array(
							'container'			=> '',
							'fallback_cb'		=> array( 
														'menu_location'		=> 'main',
														'icon' 				=> 'icon',
														'label'				=> 'text',
														'description' 		=> 'text',
														'pointer' 			=> 'show',
														'drop' 				=> true,
													),
							'menu_class'		=> 'vb-drop-list vb-menu',
							'theme_location'	=> false,
							'menu' 				=> $menu,
							'walker'			=> new vb_Walker_Nav_Menu 
						) 
					);
                    ?>
                    </div>
					<?php
				}
				?>
			</li>   
 
  		</div>
		
		<?php
	}else{
		
		wp_nav_menu( 
			array(
				'container'			=> '',
				'fallback_cb'		=> array(
											'first'				=> true,
											'menu_location'		=> 'main',
											'wrapper'			=> $wrapper,
 											'icon' 				=> vb_empty($data,'icon_type',vb_header_default('menu_icon_type')),
											'label'				=> vb_empty($data,'label_type',vb_header_default('menu_label_type')),
											'description' 		=> vb_empty($data,'description_type',vb_header_default('menu_description_type')),
											'pointer' 			=> vb_empty($data,'pointer',vb_header_default('menu_pointer'))
										),
				'menu_class'		=> join( ' ', $classes ),
				'theme_location'	=> false,
				'menu' 				=> $menu,
				'walker'			=> new vb_Walker_Nav_Menu 
			) 
		); 
		
		
		
	}
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Menu Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_menu_css' ) ) {
add_filter('vb_element_css_nav_menu', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_account', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_wish', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_contact_us', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_call', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_text', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_shortcode', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_sidebar', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_html', 'vb_nav_menu_css');
add_filter('vb_element_css_nav_suggestion', 'vb_nav_menu_css');
   
function  vb_nav_menu_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
  	if(empty($responsive)){
   		$css.=vb_item_css($wrapper.' aside.vb-el-'.$key.'[class*="vb-element-nav"]' ,vb_menu_style_css('--vb-nav',$data,'nav'));
    }
	
 	return $css;
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Perview Nav Menu
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_menu' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_menu');
function vb_preview_nav_menu() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
 		function vb_preview_element_css_nav_menu($object_args) {
 			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+' aside.vb-el-'+$key+'[class*="vb-element-nav"]';
 			var $css='';
 			if($responsive==''){
				$css+=vb_item_css($wrapper,vb_menu_style_css('--vb-nav',$data,'nav'));
			}
			return vb_isset($css);  
		};
	   
		vb_preview_element_js['nav_menu'] = function($args){
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-nav-list');
  			var $data =$args.data;
 			$wrapper.vb_nav_class_js($data,'menu');
      	};
		
		vb_preview_element_css['nav_menu'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_account'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_wish'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_contact_us'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_call'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_text'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_shortcode'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_sidebar'] =  vb_preview_element_css_nav_menu;
		vb_preview_element_css['nav_html'] =  vb_preview_element_css_nav_menu; 
		vb_preview_element_css['nav_suggestion'] =  vb_preview_element_css_nav_menu; 
		 
	});

	</script>
	<?php
}
}
 
 
 