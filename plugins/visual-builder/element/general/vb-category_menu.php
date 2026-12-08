<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Menu Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_category_menu_options' ) ) {
add_filter('vb_element_options', 'vb_category_menu_options');
function vb_category_menu_options($global) {
 	 
	$global['category_menu'] = 
	[
		'name'					=> 	esc_html__('Category Menu','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_category_menu.png',
 		'type'					=>  'element',
  		'group'				=>__( 'General', 'visual-builder' ), 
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
	


 	$option['title_text']=
	[
		"name"					=> __('Title Text','visual-builder'),
    	"type"					=> "text",
    	"input_width"			=> "100%",
  		"placeholder"				=>  vb_translate_default('allcategories'),
   	];
  	$option['icon_type']=
	[
		"name"					=> __('Icon Type','visual-builder'),
  		"default"				=>  vb_element_default('category_menu_icon_type'),

  		"type"					=> "radio",
     	"options"				=> array(
 										"none" 			=> __('None','visual-builder'),
 										"icon"			=> __('Icon','visual-builder'),
  									),
   	];
	
	
 	$option['icon']=
	[
		"name"					=> __('Icon','visual-builder'),
   		"type"					=> "icon",
  		"recommended"			=> "category_menu",
 		"or_fold"				=>  array("icon"  => "icon_type"),
	];	


	$option['html_tag']= 
	[
		"name"					=> __('HTML Tag','visual-builder'),
   		"type"					=> "select",
  		"preview"				=> true,
  		"options"				=>  'html_tag',
 		  
	];
	
	$option['number']= array( 
		"name"			=> __('Count Number To Show','visual-builder'),
 		"default"		=> 10,
 		"placeholder"	=> 10,
  		"type"			=> "number",
 		  
	);

	$option['category_menu_more_text']= array( 
		"name"			=> __('Custom "More Categories" Text','visual-builder'),
  		"type"			=> "text",
    	"input_width"			=> "100%",
  		"placeholder"	=> vb_translate_default("more_categories"),
 		  
	);

	$option['category_menu_more_close']= array( 
		"name"			=> __('Custom "Close" Text','visual-builder'),
  		"type"			=> "text",
    	"input_width"			=> "100%",
  		"placeholder"	=> vb_translate_default("close"),
	);

   	$option['dropdown_position']= 
	[
		"name"					=> __('Dropdown Position','visual-builder'),
   		"type"					=> "radio_image",
    	"or_fold"				=> array('desktop'=>'responsive',),		
    	"column_300"				=> 2,		
    	"column_400"				=> 2,		
  		"options"				=>  array(
 								
 										''		=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/horizontal.jpg',
 										'vertical'			=> VISUALBUILDER_DIR.'framework/assets/image/nav-layout/vertical.jpg',
  									),
	];	
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Nav Category Menu - Layout
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/

	$option['box_style']=
	[
		"name"					=> __('Box Style','visual-builder'),
		"type"					=> "total_control",
		"group"					=> __('Box Style','visual-builder'),
		"prefix"				=> 'box_',
		"options"				=> 'prefix_normal_style',
		"remove_options"		=> array(
										'box_color',
										'box_icon_color',
										'box_text_stroke',
										'box_text_shadow', 
										'box_background', 
										'box_border', 
 										),
		 
 	]; 
 
 
	/*************************************************************************************************************************************************************************
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
																			Title Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/
	
	$option['tab_group'][__('Title Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"text"=>'title_type',
 									),
 	];

	$or_fold_icon= array('or_fold'=>array('icon'=>'icon_type'));
	$option['title_style']=
	[
			"name"					=> __('Title Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('Title Style','visual-builder'),
			"prefix"				=> 'title_',
			"options"				=> 'button_normal_style',
			"remove_options"		=> array(
											'title_style_start',
											'title_style_end',
											'title_space',
											'title_align',
											'title_between',
											'title_height',
											'title_icon_position', 
											'title_radius', 
											'title_typography_second', 
										),
			"change_options"		=> array(
											'title_icon_color'			=>$or_fold_icon,
											'title_icon_space'			=>$or_fold_icon,
											'title_icon_space_tablet'	=>$or_fold_icon,
											'title_icon_space_mobile'	=>$or_fold_icon,
 											'title_icon_size'			=>$or_fold_icon,
											'title_icon_size_tablet'	=>$or_fold_icon,
											'title_icon_size_mobile'	=>$or_fold_icon,
										),
										
 	];
	


/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Box - Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/	
	
	$option['cat_box_style']=
	[
   		"name"					=>  __('Menu - Box Style','visual-builder'),
  		"type"					=> "total_control",
  		'group'					=> __('Menu - Box Style', 'visual-builder'),
  		"prefix"				=> "cat_", 
  		"options"				=> "menu_box_style", 
  		"remove_options"		=> ['cat_box_style_start','cat_box_radius','cat_box_style_end','cat_box_width'], 
		
   	]; 
	
	
   
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Box - Menu Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$cat_style=vb_menu_style_options('cat_',__('Menu Style','visual-builder'),__('Menu Style','visual-builder'),true);		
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
	$option['more_style']=
	[
			"name"					=> __('More Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('More Style','visual-builder'),
			"prefix"				=> 'more_',
			"options"				=> 'button_style',
			"remove_options"		=> array(
											'more_style_start',
											'more_style_end',
											'more_space',
											'more_align',
											'more_between',
											'more_height',
											'more_icon_position', 
											'more_icon_space', 
										),


										
 	];
					
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		More - Menu Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['more_style']=
	[
			"name"					=> __('More Style','visual-builder'),
			"type"					=> "total_control",
			"group"					=> __('More Style','visual-builder'),
			"prefix"				=> 'more_',
			"options"				=> 'button_style',
			"remove_options"		=> array(
											'more_style_start',
											'more_style_end',
											'more_space',
											'more_align',
											'more_between',
											'more_height',
											'more_icon_position', 
											'more_icon_space', 
										),


										
 	];
	
					
 	$global['category_menu']['options']=$option;
     return $global;
} 

}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Menu Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_category_menu_config' ) ) {
add_filter('vb_element_category_menu', 'vb_category_menu_config');
function  vb_category_menu_config( $args=array() ) {
	extract(vb_extract($args));
  	$classes = array();
	$classes[]='vb-category-menu vb-boxed';
 	$menu=vb_empty($data,'menu');

  	$link_class="";
 	$link='';
 	
 
 
	$title=vb_empty($data,'title_text',vb_translate_default("allcategories"));
	$icon=vb_get_icon($data,'category_menu_icon','icon_type','icon','category_menu_icon');
	$number=vb_empty($data,'number');
	$html_tag = vb_empty($data,'html_tag','h4');
 
	
	?>
    
    <div class="<?php echo  esc_attr(join( ' ', $classes ));?>" data-number="<?php echo esc_attr($number);?>">
        
      	<?php
        if(!empty($title)){
			echo wp_kses('<'.$html_tag.' class="vb-tl-category-menu-title '.esc_attr($icon).'">'.esc_html($title).'</'.$html_tag.'>',vb_kses());
		}		
		?> 
            	 
		<div class="vb-category-menu-wrap " >
        
			<div class="vb-cat-box">

			<?php
			if(vb_mobile() || vb_empty($data,'dropdown_position')==='vertical' ){
 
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
							'menu_class'		=> 'vb-mobile-list vb-menu',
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
				); 
			}?>
            </div>
            <?php 
			if(!empty($data['number'])){?>
                <div class="vb-category-menu-more">
  
                    <a class="vb-btn-category-menu-more-text"><?php echo wp_kses(vb_empty($data,'category_menu_more_text',vb_translate_default("more_categories")),vb_kses());?></a>
                    <a class="vb-btn-category-menu-more-close"><?php echo wp_kses(vb_empty($data,'category_menu_more_close',vb_translate_default("close")),vb_kses());?></a>
                </div>
            <?php }?>
            
  		</div> 
            
 	</div>     
 
<?php 
	
	
}
}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Category Menu Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_category_menu_css' ) ) {
add_filter('vb_element_css_category_menu', 'vb_category_menu_css');
function  vb_category_menu_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
	$item_css='';
	
	$wrapper=$wrapper.'  aside.vb-el-'.$key.'.vb-element-category_menu .vb-category-menu ';
	
	$item_css.=vb_box_style_css($data,$responsive); 
 	$item_css.=vb_style_css('--vb-cat-menu-tl',$data,'title',$responsive);
 	$item_css.=vb_style_css('--vb-cat-menu-more',$data,'more',$responsive);
	$item_css.=vb_menu_style_css('--vb-cat',$data,'cat',$responsive);
	$css.=vb_item_css($wrapper,$item_css);
 
 	return $css;
}
}
  /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Share Buttons Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_category_menu_style' ) ) {
add_filter('vb_element_style_category_menu', 'vb_category_menu_style');
function  vb_category_menu_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
  	$style=vb_fontfamily_style($style,$data); 
	return $style;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Nav Category Menu
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_category_menu' ) ) {
add_action('vb_preview_main_element','vb_preview_category_menu');
function vb_preview_category_menu() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['category_menu'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+'  aside.vb-el-'+$key+'.vb-element-category_menu .vb-category-menu ';
 			var $css='';
			var $item_css='';
			$item_css+=vb_box_style_css($data,$responsive); 
			$item_css+=vb_style_css('--vb-cat-menu-tl',$data,'title',$responsive);
			$item_css+=vb_style_css('--vb-cat-menu-more',$data,'more',$responsive);
			$item_css+=vb_menu_style_css('--vb-cat',$data,'cat',$responsive);
     		$css+=vb_item_css($wrapper,$item_css);
			return vb_isset($css);
		};
	   
	
 	 	vb_preview_element_style['category_menu'] = function($object_args){
			var $args =Object.assign({}, $object_args);
 			var $key =$args.key;
 			var $data =$args.data;
  			return vb_fontfamily_style({},$data)
 		}; 
		
	
	});
   
	</script>
	<?php
}
}
 
 
 