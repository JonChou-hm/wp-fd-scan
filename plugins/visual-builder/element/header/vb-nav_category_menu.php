<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Menu Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_category_menu_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_category_menu_options');
function vb_nav_category_menu_options($global) {
 	 
	$global['nav_category_menu'] = 
	[
		'name'					=> 	esc_html__('Nav Category Menu','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_category_menu.png',
 		'type'					=>  'element',
  		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
 
 
	 /*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			General
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
 
  	$option['menu']= 
	[
		"name"					=>__('Select Menu','visual-builder'),
   		"type"					=> "select",
  		"default"				=>  vb_header_default('menu'),
   		"options"				=> vb_nav_menus_options(),
	];
	
 
	$option['icon_type']=
	[
		"name"					=> __('Icon','visual-builder'),
  		"default"				=>  '',
  		"type"					=> "radio",
  		"none"					=> 'hide',
  		"default"				=>  vb_header_default('category_menu_icon_type'),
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
   		"recommended"			=> "category_menu",
   		"and_fold"				=>  array(
										"icon"  => "icon_type",
 									),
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
  		"default"				=>  vb_header_default('category_menu_label_type'),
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
  		"placeholder"			=>  vb_header_default('category_menu_label_text'),
   	];
 	  	 
 
 	$option['description_type']=
	[
		"name"					=> __('Description','visual-builder'),
		"type"					=> "radio",
  		"none"					=> 'hide',
		"default"				=>  vb_header_default('category_menu_description_type'),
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
		"placeholder"			=>  vb_header_default('category_menu_description_text'),
		"and_fold"				=>  array("text"  => "description_type"),
		];
	  
	$option['pointer']=
	[
		"name"					=> __('Pointer','visual-builder'),
  		"default"				=>  '',
  		"type"					=> "radio",
   		"default"				=>  vb_header_default('category_menu_pointer'),
  		"none"					=> 'hide',
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"show"			=> __('Show','visual-builder'),
  									),
   	];
 	$option['homepage']=
	[
		"name"					=> __('Display Menu in Homepage', 'visual-builder' ),
  		"default"				=>  vb_header_default('category_menu_homepage'),
  		"type"					=> "radio",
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
 	];
   	$option['sub_type']= 
	[
		"name"					=> __('Sub Menu Type','visual-builder'),
   		"type"					=> "radio_image",
  		"placeholder"				=>  vb_header_default('category_menu_sub_type'),
   		"or_fold"				=> array('desktop'=>'responsive',),		
  		"options"				=>  array(
 								
 										'dropdown'		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/dropdown.jpg',
 										'side'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/side-start.jpg',
  									),
	];
   	$option['dropdown_position']= 
	[
		"name"					=> __('Dropdown Position','visual-builder'),
   		"type"					=> "radio_image",
    		"column"				=> 2,
   		"or_fold"				=> array('dropdown'=>'sub_type'),		
  		"options"				=>  array(
 								
 										''		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/sub-menu.jpg',
 										'content'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/content-menu.jpg',
  									),
	];
 

 	$option['sub_heading_text']= 
	[
		"name"					=> __('Sub Menu Heading Text','visual-builder'),
   		"type"					=> "text",
   		"default"				=>  vb_header_default('category_menu_sub_heading_text'),
  		"input_width"				=> '100%',
   		"or_fold"				=> array('side'	=>'sub_type','mobile'=>'responsive'),

  
	]; 
	 

/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Menu - Layout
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
   		"default"				=>  vb_header_default('category_menu_nav_layout_width'),
   		"group"					=>  __('Layout','visual-builder'),
   		"or_fold"					=>  array('desktop'=>'responsive'),
		"preview"				=> true,
		"options"				=> array(
										"auto" =>__('Auto','visual-builder'),
										"custom" =>__('Custom Width','visual-builder'),
									),
 	];   
	$option['nav_width']= 
	[
		"name"					=> __('Width','visual-builder'),
   		"type"					=> "number",
		"unit"					=> '%',
		"range"					=> true,
		"max"					=> '100',
		"or_fold"				=> array('custom'=>'nav_layout_width'),
		"group"					=>  __('Layout','visual-builder'),
		"preview"				=> true,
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
  		"default"				=>  vb_header_default('category_menu_nav_layout'),
   		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>  'nav_layout',
	];	
 	$option['nav_item_box']=
	[
		"name"					=> __('Box Layout','visual-builder'),
 		"type"					=> "radio_image",
  		"default"				=> vb_header_default('category_menu_nav_item_box'),
		"group"					=> __('Layout','visual-builder'),
 		"preview"				=> true,
   		"options"				=> 	'nav_box'
	
	];	

	$option['nav_icon_box']=[
		"name"					=> __('Icon Box Layout','visual-builder'),
 		"type"					=> "radio_image",
 		"preview"				=> true,
  		"default"				=> vb_header_default('category_menu_nav_icon_box'),
		"group"					=> __('Layout','visual-builder'),
		"or_unfold"				=> ['hide' => 'icon_type'],
 		"preview"				=> true,
   		"options"				=> 	'nav_icon_box'
	];		

 
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category - Style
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
			
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Box - Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
 
	
	
	$option['cat_box_style']=
	[
   		"name"					=>  __('Category Menu - Box Style','visual-builder'),
  		"type"					=> "total_control",
  		'group'					=> __('Category Menu - Box Style', 'visual-builder'),
  		"prefix"				=> "cat_", 
  		"options"				=> "menu_box_style", 
  		"remove_responsive"		=> true, 
  		"remove_options"		=> ['cat_box_style_start','cat_box_style_end'], 
		
   	]; 
	$option['tab_group'][__('Category Menu - Box Style','visual-builder')]=array(
		 'or_fold'=>['dropdown'=>'sub_type'],
	);
   
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Box - Menu Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$cat_style=vb_menu_style_options('cat_',__('Category Menu - Menu Style','visual-builder'),__('Category Menu - Menu Style','visual-builder'));		
   	unset($cat_style['cat_item_background_start']);
 	unset($cat_style['cat_item_background']);
 	unset($cat_style['cat_item_background_shape']);
 	unset($cat_style['cat_item_background_end']);
	unset($cat_style['cat_item_hover_background_start']);
 	unset($cat_style['cat_item_hover_background']);
 	unset($cat_style['cat_item_hover_background_end']);
 	
   	unset($cat_style['cat_icon_background_start']);
 	unset($cat_style['cat_icon_background']);
 	unset($cat_style['cat_icon_background_end']);
 	unset($cat_style['cat_icon_hover_background_start']);
 	unset($cat_style['cat_icon_hover_background']);
 	unset($cat_style['cat_icon_hover_background_end']);
	
   	unset($cat_style['cat_item_shadow_start']);
 	unset($cat_style['cat_item_shadow']);
 	unset($cat_style['cat_item_shadow_end']);
	
   	unset($cat_style['cat_item_hover_shadow_start']);
 	unset($cat_style['cat_item_hover_shadow']);
 	unset($cat_style['cat_item_hover_shadow_end']);

 	unset($cat_style['cat_item_radius']);
	$option=array_replace($option,$cat_style);	
				
	$option['tab_group'][__('Category Menu - Menu Style','visual-builder')]=array(
		 'or_fold'=>['dropdown'=>'sub_type'],
	);
	  					
 	$global['nav_category_menu']['options']=$option;
     return $global;
} 

}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Menu Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_category_menu_config' ) ) {
add_filter('vb_element_nav_category_menu', 'vb_nav_category_menu_config');
function  vb_nav_category_menu_config( $args=array() ) {
	extract(vb_extract($args));
  	$classes = array();
	$classes[]='vb-nav-category-menu ';
	
     $classes[]=vb_nav_classes($data,'category_menu');
	$menu=vb_empty($data,'menu');

  	$link_class="";
 	$link='';
 	
	$icon=vb_nav_icon($data,'category_menu');
	$label=vb_nav_label($data,'category_menu');
	$description=vb_nav_description($data,'category_menu');
	$pointer=vb_nav_pointer($data,'category_menu');
 	$homepage=vb_empty($data,'homepage',vb_header_default('category_menu_homepage'));
	$sub_type = vb_empty($data,'sub_type',vb_header_default('category_menu_sub_type'));
	$classes[]= $sub_type==='dropdown' && $homepage=='show' && vb_category_sub_front_page() =='enable'?' vb-cat-sub ':'';

	$classes[]= $sub_type==='dropdown' && $homepage=='show' && vb_category_sub_front_page() =='enable'?' vb-cat-sub ':'';
	if($sub_type==='dropdown' && vb_empty($data,'dropdown_position')==='content'){
	$classes[]='vb-nav-category-content-menu ';
	}


	if($sub_type==='side' || $responsive=='mobile'){
		$classes[]='vb-nav-sub-side';
	}else if($sub_type==='dropdown'){
		$classes[]='vb-nav-clicked';
	}
	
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
 				echo wp_kses($pointer,vb_kses());
				
			?></a> 
            	 
		
        <?php
 			if($sub_type==='side' || $responsive=='mobile'){

				echo wp_kses(vb_side_heading($data,'category_menu'),vb_kses());
				if($responsive=='mobile'){
					wp_nav_menu( 
						array(
							'container'			=> '',
							'fallback_cb'		=> array( 
														'mobile' 			=> true,
														'menu_location'		=> 'main',
														'icon' 				=> 'icon',
														'label'				=> 'text',
														'description' 		=> 'text',
														'pointer' 			=> 'show',
							),
							'menu_class'		=> 'vb-mobile-list vb-menu  vb-side-content',
							'theme_location'	=> false,
							'menu' 				=> $menu,
							'walker'			=> new vb_Walker_Nav_Menu_Mobile 
						) 
					);
				}else{
					wp_nav_menu( 
						array(
							'container'			=> '',
							'fallback_cb'		=> array( 
														'side' 			=> true,
														'menu_location'	=> 'main',
														'icon'			=> 'icon',
														'label'			=> 'text',
														'description'	=> 'text',
														'pointer' 		=> 'show',
							),
							'menu_class'		=> 'vb-side-list vb-menu  vb-side-content',
							'theme_location'	=> false,
							'menu' 				=> $menu,
							'walker'			=> new vb_Walker_nav_menu 
						) 
					);
				}
			}else{
				?>
				<div class="vb-cat-box">
				<?php
				wp_nav_menu( 
					array(
						'container'			=> '',
						'fallback_cb'		=> array( 
														'cat' 		=> true,
														'menu_location'		=> 'main',
														'icon' 				=> 'icon',
														'label'				=> 'text',
														'description' 		=> 'text',
														'pointer' 			=> 'show',			
						),
						'menu_class'		=>'vb-cat-list vb-menu',
						'theme_location'	=> false,
						'menu' 				=> $menu,
						'walker'			=> new vb_Walker_nav_menu 
					)
				);?>
				</div>     

		<?php }?>

            
		</li>     
	</div>     
 
<?php 
	
	
}
}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Menu Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_category_menu_css' ) ) {
add_filter('vb_element_css_nav_category_menu', 'vb_nav_category_menu_css');
function  vb_nav_category_menu_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	 $item_css='';
	 $tablet_item_css='';
	 $mobile_item_css='';
	$wrapper=$wrapper.'  aside.vb-el-'.$key.'.vb-element-nav_category_menu';
  

	if(empty($responsive)){
		$item_css='';
		$nav_layout_width=vb_empty($data,'nav_layout_width',vb_header_default('category_menu_nav_layout_width'));
		if($nav_layout_width==='custom'){
			$item_css.=vb_var_unit('--vb-nav-menu-wt',$data,'nav_width','');
 		}else{
			$item_css.='--vb-cat-box-wt:250px;';
 		}
		$item_css.=vb_menu_style_css('--vb-nav',$data,'nav');
	 	$sub_type=vb_empty($data,'sub_type',vb_isset(vb_header_default('category_menu_sub_type')));
		if($sub_type==='dropdown'){
			$item_css.=vb_menu_style_css('--vb-cat',$data,'cat');
 		}
  		$css.=vb_item_css($wrapper,$item_css);
 		
	}
	
 	return $css;
}
}
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Nav Category Menu
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_category_menu' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_category_menu');
function vb_preview_nav_category_menu() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['nav_category_menu'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+'  aside.vb-el-'+$key+'.vb-element-nav_category_menu';
 			var $css='';
 			if($responsive==''){
				var $item_css='';
				var $nav_layout_width=vb_empty($data,'nav_layout_width',vb_isset(vb_header_default,'category_menu_nav_layout_width'));
  				if($nav_layout_width==='custom'){
					$item_css+=vb_var_unit('--vb-nav-menu-wt',$data,'nav_width','');
				}else{
 					$item_css+='--vb-cat-box-wt:250px;';
 				}
				$item_css+=vb_menu_style_css('--vb-nav',$data,'nav');
				
				var $sub_type=vb_empty($data,'sub_type',vb_isset(vb_header_default,'category_menu_sub_type'));
				if($sub_type==='dropdown'){
					$item_css+=vb_menu_style_css('--vb-cat',$data,'cat');
				}
				$css+=vb_item_css($wrapper,$item_css);
 				
   			}
			return vb_isset($css);  
		};
	   
	
		vb_preview_element_js['nav_category_menu'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > [class*="vb-nav-"]');
  			var $data =$args.data;
  			$wrapper.vb_nav_class_js($data,'category_menu');
 
			 
			
    	};
	});
   
	</script>
	<?php
}
}
 
 
 