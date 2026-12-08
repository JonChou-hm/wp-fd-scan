<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Search Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_search_options' ) ) {
add_filter('vb_element_options_vb_header', 'vb_nav_search_options');
function vb_nav_search_options($global) {
 	 
	$global['nav_search'] = 
	[
		'name'					=> 	esc_html__('Nav Search','visual-builder'),
		'img'					=>  VISUALBUILDER_DIR.'framework/assets/image/element/header/nav_search.png',
 		'type'					=>  'element',
 		'group'				=>__( 'Header', 'visual-builder' ), 
   	]; 
	
 	$option=[]; 
  
 	$id='search';
 
 	include VISUALBUILDER_PATH . 'element/header/nav_search/nav_search-general.php';
 	include VISUALBUILDER_PATH . 'element/header/nav_search/nav_search-layout.php';
 	include VISUALBUILDER_PATH . 'element/header/nav_search/nav_search-style.php';
  	include VISUALBUILDER_PATH . 'element/header/nav_search/nav_search-search_style.php';

 		
 	$global['nav_search']['options']=$option;
     return $global;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Search Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_search_config' ) ) {
add_filter('vb_element_nav_search', 'vb_nav_search_config');
function  vb_nav_search_config( $args=array() ) {
	extract(vb_extract($args));
  
	$classes[]='vb-nav-search';
	
  	$classes[]=vb_nav_classes($data,'search');
	
	$position= vb_empty($data,'position',vb_header_default('search_position'));
 	 
 	$classes[]='vb-search-'.$position; 
 
	if($position=='sub' || $responsive=='mobile'){
		$classes[]='vb-nav-clicked';
	}
	$sub_type = vb_empty($data,'sub_type',vb_header_default('search_sub_type'));
	if($sub_type==='side' || $responsive=='mobile'){
		$classes[]='vb-nav-sub-side';
		$sub_menu_class='vb-side-content';
 	} else{
		$sub_menu_class='vb-drop-box';
	}	
 
	$data_search=array();
	 
 	$data_search['search_layout']= vb_empty($data,'search_layout',vb_header_default('search_layout'));
 	$data_search['search_post_type']= vb_empty($data,'search_post_type',vb_header_default('search_post_type'));
	$data_search['search_placeholder']= vb_empty($data,'search_placeholder',vb_header_default('search_placeholder'));	
	$data_search['search_placeholder_text']= vb_empty($data,'search_placeholder_text',vb_header_default('search_placeholder_text'));		
	$data_search['search_category']= vb_empty($data,'search_category',vb_header_default('search_category'));
	$data_search['search_category_text']= vb_empty($data,'search_category_text',vb_header_default('search_category_text'));
	$data_search['search_button']= vb_empty($data,'search_button',vb_header_default('search_button'));
	$data_search['search_button_text']= vb_empty($data,'search_button_text',vb_header_default('search_button_text'));
	$data_search['search_button_icon']= vb_empty($data,'search_button_icon',vb_header_default('search_button_icon'));
 	$data_search['search_ajax']= vb_empty($data,'search_ajax',vb_header_default('search_ajax'));



	?>
 	 
    
     <div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
            <li>
                  
 			<?php  if( $position=='sub' ){?>
            
				<a> 
                	<?php vb_background_shape($data,'nav_item');?>
					<?php echo wp_kses(vb_nav_icon($data,'search'),vb_kses());?>
                    <?php echo wp_kses(vb_nav_label($data,'search'),vb_kses());?>
				</a> 
                <?php 
				if($sub_type==='side'  ){
 					echo wp_kses(vb_side_heading($data,'search'),vb_kses());
				}
				?>
				<ul class="<?php echo esc_attr($sub_menu_class);?>">
  			<?php } ?>
          			<?php vb_search($data_search);?>
            
			<?php if( $position=='sub' ){ ?>
                  </ul>	 
            <?php }?>
                            
            </li>     
		</div>     
	<?php
	
}
} 
 
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Search Css
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_search_css' ) ) {
add_filter('vb_element_css_nav_search', 'vb_nav_search_css');
function  vb_nav_search_css( $args=array() ) {
	extract(vb_extract($args));
	$css='';
 
	$wrapper=$wrapper.' aside.vb-el-'.$key.'.vb-element-nav_search';
 
	if(empty($responsive)){
 		$css.=vb_item_css($wrapper,vb_menu_style_css('--vb-nav',$data,'nav'));
		$css.=vb_item_css($wrapper.',body div.vb-sub-'.$key,vb_search_style_css($data,'',''));
	}
	 
	
 	return $css;
}
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Nav Search Style
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_nav_search_style' ) ) {
 add_filter('vb_element_style_nav_search', 'vb_nav_search_style');
 function  vb_nav_search_style( $args=array() ) {
	extract(vb_extract($args));
	$style=array();
	
	$style=vb_icon_fontfamily($style,$data,'icon');
 	$style=vb_style_fontfamily($style,$data,'nav_label_typography','font_family');
	$style=vb_style_fontfamily($style,$data,'search_category_typography','font_family');
 	$style=vb_style_fontfamily($style,$data,'search_button_typography','font_family');
	$style=vb_icon_fontfamily($style,$data,'search_button_icon');
 			
  	return $style;
} 
}
 /*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																		Preview Nav Search
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_preview_nav_search' ) ) {
add_action('vb_preview_main_element','vb_preview_nav_search');
function vb_preview_nav_search() {
	?>
	<script type="text/javascript" >
	 
 	jQuery(document).ready(function($) {
		vb_preview_element_css['nav_search'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper;
			var $data =$args.data;
			var $responsive =$args.responsive;
  			$wrapper=$wrapper+'  aside.vb-el-'+$key+'.vb-element-nav_search';
 			var $css='';
 			if($responsive==''){
				
				$css+=vb_item_css($wrapper,vb_menu_style_css('--vb-nav',$data,'nav'));
 				$css+=vb_item_css($wrapper+',body div.vb-sub-'+$key,vb_search_style_css($data,'',''));
 
   			}
			return vb_isset($css);  
		};
	  
		vb_preview_element_style['nav_search'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
			$style=vb_icon_fontfamily($style,$data,'icon');
			$style=vb_style_fontfamily($style,$data,'nav_label_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'search_category_typography','font_family');
			$style=vb_style_fontfamily($style,$data,'search_button_typography','font_family');
			$style=vb_icon_fontfamily($style,$data,'search_button_icon');
 			
			return vb_isset($style);

 		
		};
		vb_preview_element_js['nav_search'] =  function($object_args){
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > [class*="vb-nav-"]');
  			var $data =$args.data;
			 $wrapper.find('.vb-search-wrap').first().vb_add_class_4($data,'search_layout',['layout_2','layout_3','layout_4'],'vb-search-',vb_isset(vb_header_default,'seach_layout'));
	 		$wrapper.vb_nav_class_js( $data,'search');
    	};
	});
	   
	</script>
	<?php
}
}
 
 
 