<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Mobile Menu Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_mobile_menu_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_mobile_menu_options');
function vb_nav_mobile_menu_options($global) {
 	 
	$global['nav_mobile_menu'] = 
	[
		'name'					=> 	esc_html__('Nav Mobile Menu','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_mobile_menu.png',
 		'type'					=>  'element',
 		'responsive'			=>  'mobile',
 		'group'				=>__( 'Header', 'visual-builder' ), 
    	]; 
 
 
 	$option=[]; 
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
   		"options"				=>  vb_nav_menus_options(),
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
  									),
	]; 
	
	$option['image']=
	[
		"name"					=> __('Custom Image','visual-builder'),
   		"type"					=> "icon",
   		"and_fold"				=>  array(
										"image"  => "icon_type",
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
 
 	$option['sub_heading_text']= 
	[
		"name"					=> __('Sub Menu Heading Text','visual-builder'),
   		"type"					=> "text",
   		"default"				=>  vb_header_default('mobile_menu_sub_heading_text'),
  		"input_width"				=> '100%',
  		
  
	]; 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Social
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
*************************************************************************************************************************************************************************/
	include VISUALBUILDER_PATH . 'element/header/nav_social/nav_social-social.php';
	$option['social']['preview']=false;
  	$option['social_list']["options"]["none"] = __('None','visual-builder');
   /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Contact us
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	
	$option['contact_us_heading']=
	[
  		"name"					=>  __('Contact us','visual-builder'),
  		"type"					=> "heading",
		"preview"				=> 	true,
  ];
  	$option['contact_us_label_type']=
	[
		"name"					=> __('Contact us Type','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('contact_us_label_type'),
		
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
    									),
  	];
 
 	$option['contact_us_label_text']=
	[
		"name"					=> __('Contact us Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "contact_us_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"				=>  vb_header_default('contact_us_label_text'),
   	];
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Call
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['call_heading']=
	[
  		"name"					=>  __('Call','visual-builder'),
  		"type"					=> "heading",
		"preview"				=> 	true,
  ];
  	$option['call_label_type']=
	[
		"name"					=> __('Call Type','visual-builder'),
   		"type"					=> "radio",
  		"default"				=>  vb_header_default('call_label_type'),
		
     	"options"				=> array(
 										"hide" 			=> __('Hide','visual-builder'),
 										"text" 				=> __('Show','visual-builder'),
    									),
  	];
 
 	$option['call_label_text']=
	[
		"name"					=> __('Call Text','visual-builder'),
   		"or_fold"				=>  array("text"  => "call_label_type"),
    	"type"					=> "text",
   		"input_width"			=> "100%",
  		"placeholder"				=>  vb_header_default('call_label_text'),
   	];
 	 	
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Shortcode
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
	$option['text_html']=[
		"name"					=> __('Text & HTML & Shortcode ','visual-builder'),
   		"type"					=> "textarea",
   		"side_full_width"		=> true,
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
  		"default"				=>  vb_header_default('menu_nav_layout'),
   		"group"					=>  __('Layout','visual-builder'),
 		"options"				=>  'nav_layout',
	];	
 	$option['nav_item_box']=
	[
		"name"					=> __('Box Layout','visual-builder'),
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
																			Style
	--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
	**************************************************************************************************************************************************************************/	
	$menu_style=vb_menu_style_options('nav_',__('Style','visual-builder'),__('Style','visual-builder'));
	unset($menu_style['nav_between']);
	unset($menu_style['nav_between_border']);
 
 	$menu_style['nav_between_border']['or_fold']=['fixed' => 'position'];
 
	$menu_style['nav_item_padding']['or_fold']=['boxed' => 'nav_item_box'];
	$menu_style['nav_item_background_start']['or_fold']=['boxed' => 'nav_item_box'];	
	$menu_style['nav_item_background_shape']['removee_responsive']=true;
	$menu_style['nav_icon_background_start']['and_fold']=['boxed' => 'nav_icon_box'];
	$menu_style['nav_icon_hover_background_start']['and_fold']=['boxed' => 'nav_icon_box'];
	
 	$menu_style['nav_icon_color_start']['or_unfold']=['hide' => 'icon_type'];
	$menu_style['nav_icon_hover_color_start']['or_unfold']=['hide' => 'icon_type'];
 	$menu_style['nav_icon_size']['or_unfold']=['hide' => 'icon_type'];
	
	$menu_style['nav_label_color_start']['or_unfold']=['hide' => 'label_type'];
	$menu_style['nav_label_hover_color_start']['or_unfold']=['hide' => 'label_type'];
	$menu_style['nav_label_typography']['or_unfold']=['hide' => 'label_type'];
 	 
	unset($menu_style['nav_description_color_start']);
	unset($menu_style['nav_description_color']);
	unset($menu_style['nav_description_color_end']);
	
	unset($menu_style['nav_description_hover_color_start']);
	unset($menu_style['nav_description_hover_color']);
	unset($menu_style['nav_description_hover_color_end']);
	unset($menu_style['nav_description_typography']);
  
  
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
	$menu_style['nav_item_radius']['or_fold']=[['boxed' => 'nav_item_box'],['boxed' => 'nav_icon_box']];
 	$option=array_replace($option,$menu_style);		
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																	  Social Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
   	include VISUALBUILDER_PATH . 'element/header/nav_social/nav_social-social_style.php';
	$option['tab_group'][__('Social Icons Style','visual-builder')]=
	[
		"or_fold"			=> array(
										"default"=>'social_list',
										"custom"=>'social_list'
									),
 	];	
 	$global['nav_mobile_menu']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Mobile Menu Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_mobile_menu_config' ) ) {
add_filter('vb_element_nav_mobile_menu', 'vb_nav_mobile_menu_config');
function  vb_nav_mobile_menu_config( $args=array() ) {
	
	$data=array();
	extract(vb_extract($args));
    
	$menu=vb_empty($data,'menu');
	$classes = array();
	$classes[]='vb-nav-mobile_menu vb-nav-sub-side';
 	$classes[]=vb_nav_classes($data,'mobile_menu');
 	
 
				
				
	$social_list= vb_empty($data,'social_list',vb_header_default('social_list'));
	$social='';
 	if($social_list==='default'){
		if(has_filter('vb_social_default')){
		$social=apply_filters('vb_social_default',array());
		} 
	}elseif($social_list==='custom'){
	 	$social= vb_empty($data,'social');
	}	
 	$social_style= vb_empty($data,'social_style',vb_element_default('social_style'));
	
	$contact_us_icon=vb_header_default('contact_us_icon');
	$contact_us_label=vb_nav_label($data,'contact_us','contact_us_');
	$call_icon=vb_header_default('call_icon');
	$call_label=vb_nav_label($data,'call','call_');	
	
	

	
		?>
		<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
			<li>
        
                <a><?php
			 		vb_background_shape($data,'nav_item');
                    echo wp_kses(vb_nav_icon($data,'mobile_menu'),vb_kses());
                    echo wp_kses(vb_nav_label($data,'mobile_menu'),vb_kses());
                    echo wp_kses(vb_nav_pointer($data,'mobile_menu'),vb_kses());
                ?></a> 
            	 
					<?php
                    echo wp_kses(vb_side_heading($data,'mobile_menu',true),vb_kses());
					?>
                    
					<div class="vb-side-content">
				
                	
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
													),
							'menu_class'		=> ' vb-mobile-list vb-menu ',
							'theme_location'	=> false,
							'menu' 				=> $menu,
							'walker'			=> new vb_Walker_nav_menu_mobile
						) 
               	 	);?> 
					<?php if(!empty($contact_us_label)){?>
						<ul class="vb-mobile-list vb-menu vb-flex-center">
						<li><span><i class="<?php echo esc_attr(vb_icon_return($contact_us_icon));?>"></i><?php echo wp_kses($contact_us_label,vb_kses());?></span></li>
						</ul>
					<?php }?>
                    
					<?php if(!empty($call_label)){?>
						<ul class="vb-mobile-list vb-menu vb-flex-center">
						<li><span><i class="<?php echo esc_attr(vb_icon_return($call_icon));?>"></i><?php echo wp_kses($call_label,vb_kses());?></span></li>
						</ul>
 					<?php }	 ?>
                    
                    
					<?php if(!empty($data['text_html'])){?>
						<ul class="vb-mobile-list vb-menu vb-flex-center">
                            <li><span class="vb-text-editor"><?php echo wp_kses($data['text_html'],vb_kses()) ;?></span></li>
 						</ul>
 					<?php }	 ?>
                    

				 
                    
                    
                    <?php if(!empty($social)){?>
                 	   <ul class="vb-mobile-list vb-menu">
						<div class="vb-social-wrap">
                            <div class="vb-social vb-social-style-<?php echo esc_attr($social_style);?>">
                            <?php
                            if(!empty($social)){
                            foreach($social as $value){
                                $icon = vb_empty($value,'icon');
								$url=array();
								
								$url['url']=vb_empty($value,'link');
								$url['is_external']=vb_empty($data,'is_external');
								$url['nofollow']=vb_empty($data,'nofollow');	
                                echo wp_kses('<a class="'.esc_attr(vb_icon_return($icon)).'" '.vb_element_url($url).'></a>',vb_kses());
                            }
                            }?>
                        </div>	       
						</div>	 
						</ul>	 
                     <?php }?>
					</div>	 
				</li>     
			</div>     
		<?php
	 
}
}
 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Mobile Menu Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_mobile_menu_css' ) ) {
add_filter('vb_element_css_nav_mobile_menu', 'vb_nav_mobile_menu_css');
function  vb_nav_mobile_menu_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 	$wrapper=$wrapper.' aside.vb-el-'.$key.'.vb-element-nav_mobile_menu';

	if(empty($responsive)){ 
		$css.=vb_item_css($wrapper,vb_menu_style_css('--vb-nav',$data,'nav'));
		$css.=vb_item_css($wrapper.',body div.vb-sub-'.$key,vb_style_css('--vb-scl',$data,'social'));
 
   		$count=0;
		$social_list= vb_empty($data,'social_list',vb_element_default('social_list'));
 		if($social_list=='custom' &&!empty($data['social'])){
		foreach($data['social'] as $value){
			$count++;
			$social_item_css=vb_var('--scl-bg',$value,'social_background');
			$social_item_css.=vb_var('--scl-cr',$value,'social_color');
			$css.=vb_item_css($wrapper.' .vb-social a:nth-child('.$count.'),body div.vb-sub-'.$key.' .vb-social a:nth-child('.$count.')',$social_item_css);
	
		}
		}	
	}
	
 	return $css;
}
}

 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Mobile Menu Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_mobile_menu_style' ) ) {
add_filter('vb_element_style_nav_mobile_menu', 'vb_nav_mobile_menu_style');
 function  vb_nav_mobile_menu_style( $args=array() ) {
	extract(vb_extract($args));
	$style=array();
  	$style= vb_fontfamily_style($style,$data);
  	$social_list= vb_empty($data,'social_list',vb_element_default('social_list'));
	if($social_list=='custom' &&!empty($data['social'])){
 	foreach($data['social'] as $value){
  		$style=vb_icon_fontfamily($style,$value,'icon');
 	}
	}
   	return $style;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Nav Mobile Menu
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_mobile_menu' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_mobile_menu');
function vb_preview_nav_mobile_menu() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['nav_mobile_menu'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+' aside.vb-el-'+$key+'.vb-element-nav_mobile_menu';
 			var $css='';
			if($responsive==''){
 				
				$css+=vb_item_css($wrapper,vb_menu_style_css('--vb-nav',$data,'nav'));
 				$css+=vb_item_css($wrapper+',body div.vb-sub-'+$key,vb_style_css('--vb-scl',$data,'social'));
 
  
				var $count=0;
				var $social_list= vb_empty($data,'social_list',vb_isset(vb_element_default,'social_list'));
				if($social_list=='custom'){
				
				jQuery.each($data.social, function ($id,$value) {
				if(vb_isset($value['icon'])){ 
					$count++;
					var $social_css=vb_var('--vb-scl-bg',$value,'social_background');
					$social_css+=vb_var('--vb-scl-cr',$value,'social_color');
					$css+=vb_item_css($wrapper+' .vb-social a:nth-child('+$count+'),body div.vb-sub-'+$key+' .vb-social a:nth-child('+$count+')',$social_css);
				}
				});
				}
  
   			}
			return vb_isset($css);  
		};
	  
	  
		vb_preview_element_style['nav_mobile_menu'] =  function($object_args){
		var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
  			$style=vb_fontfamily_style($style,$data);
 			var $social_list= vb_empty($data,'social_list',vb_isset(vb_element_default,'social_list'));
			if($social_list=='custom'){
			jQuery.each($data.social, function ($id, $value) {
 			if(vb_isset($value['icon'])){ 
				$style=vb_icon_fontfamily($style,$value,'icon');
 			}
			});
			} 
			return vb_isset($style);
 		};
		
		vb_preview_element_js['nav_mobile_menu'] = function($args){
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-nav-list');
  			var $data =$args.data;
    
			var $html='';
			var $social =$wrapper
			var $social_list= vb_empty($data,'social_list',vb_isset(vb_element_default,'social_list'));
			
			var $social=vb_empty($data,'social');
 			if($social_list==='default' && typeof vb_social_default !== 'undefined' && vb_social_default){
				$social=vb_social_default;
			}
			jQuery.each($social, function ($id, $value) {
 				var $icon =  vb_isset($value,'icon');
   	 			$html+='<a class="'+$().vb_icon_return($icon)+'"  ></a>';	
			});
			var $social = $wrapper.find('.vb-social').first();
 			var $social_html=$social.html();
			if($social_html!==$html){
				$social.html('').append($html);
			}
			
			$social.vb_social_style_js($data);
			$wrapper.vb_nav_class_js($data,'mobile_menu');
			var $shape= $().vb_element_background_shape($data,'nav_item');
			 $wrapper.find('> li > a').vb_element_html($data,'nav_item_background_shape','','[class*="vb-background-shape-"]',$shape );
			  
			 
    	};
	});

	</script>
	<?php
}
}
 
 
 