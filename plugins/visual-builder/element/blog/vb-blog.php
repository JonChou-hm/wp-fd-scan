<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Blog  Options
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_blog_options' ) ) {
add_filter('vb_element_options', 'vb_blog_options');
function vb_blog_options($global) {
  	$global['blog'] = 
	[
		'name'			=> 	esc_html__('Blog','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/blog.png',
 		'type'			=>  'element',
		'group'				=>__( 'Blog', 'visual-builder' ), 
   	]; 
 	$option=[];
	$query_category=true;
	$tbox_text = vb_translate_default('blog');	
 	$disable_ajax=true;
 
		
  	$tab=true;
	$view_all=true; 
	$pagination=true;
	
 	$second=true;
	
	$option['general']['group']					= __('General','visual-builder');
	$option['layouts']['group']					= __('Layout','visual-builder');
 	$option['box-style']['group']		 		= __('Box Style','visual-builder'); 
 	$option['title-box-style']['group']			= __('Title Box Style','visual-builder'); 
 	$option['image-style']['group']				= __('Image Style','visual-builder'); 
 	$option['content-style']['group']			= __('Content Style','visual-builder'); 
 	$option['pagination-style']['group']		= __('Pagination Style','visual-builder');  
	
   	include VISUALBUILDER_PATH . 'element/blog/blog/blog-query.php';
 	include VISUALBUILDER_PATH . 'element/blog/blog/blog-tbox.php';
 	include VISUALBUILDER_PATH . 'element/blog/blog/blog-general.php';
	include VISUALBUILDER_PATH . 'element/blog/blog/blog-pagination.php';
  	include VISUALBUILDER_PATH . 'element/blog/blog/blog-layout.php';
 	include VISUALBUILDER_PATH . 'element/blog/blog/blog-style.php'; 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  								
    
	$global['blog']['options']=$option;
     return $global;
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Blog Config
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_blog_config' ) ) {
add_filter('vb_element_blog', 'vb_blog_config');
function  vb_blog_config( $args=array() ) {
  wp_reset_postdata();
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	
	$data['post_type']='post';
	$data['ajax']='post';
 	
  
 	$classes = array(
 		'vb-blog',
 		'vb-item-wrapper',
   		vb_tab_class($data),
    	vb_box_class($data,'blog'),
   		vb_tab_class($data),
  	);

   	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
  		<?php vb_box_class($data,'box','boxed');?>  
		<?php vb_date_ajax($data);?>
        <?php vb_tbox($data,'blog');?>
        
        <div class="vb-item-content">
  		<?php vb_box_class($data,'box','boxed-content');?>  
        <?php
		$count=0;
		foreach (vb_qurey_tabs($data) as  $tab_key => $tab_value) {
		$data=array_replace($data,$tab_value);
		$count++;  	?>
        
        <div class="vb-item-wrap <?php echo esc_attr(vb_item_wrap_class($data,$tab_key,$count));?>">
            <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data,'','dragscroll'));?>">
                 <?php vb_post_list($data);?>
             </div>	
        </div>
		<?php }?>
        
        </div>
        
        
		<?php vb_pagination($data,'blog');  ?>

	</div>	
<?php
  wp_reset_postdata();

}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Blog Css
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_blog_css' ) ) {
add_filter('vb_element_css_blog', 'vb_blog_css');
add_filter('vb_element_css_blog_carousel', 'vb_blog_css');
add_filter('vb_element_css_single_blog_related', 'vb_blog_css');
add_filter('vb_element_css_single_blog_related_carousel', 'vb_blog_css');
function  vb_blog_css( $args=array() ) {
	extract(vb_extract($args));
 
	$wrapper=$wrapper.' .vb-el-'.$key.' *';
 	$item_css=vb_blog_style_css($data,$responsive); 
  	$css =vb_item_css($wrapper,$item_css); 
	$css.=vb_post_second_style_css($wrapper,$data,$responsive); 
 	return $css;
 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Blog Style
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_blog_style' ) ) {
add_filter('vb_element_style_blog', 'vb_blog_style');
add_filter('vb_element_style_blog_carousel', 'vb_blog_style');
add_filter('vb_element_style_single_blog_related', 'vb_blog_style');
add_filter('vb_element_style_single_blog_related_carousel', 'vb_blog_style');
function  vb_blog_style( $args=array() ) {
	extract(vb_extract($args));
  	$style=array();
	$style= vb_fontfamily_style($style,$data);
   	return $style;
 
} 
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

																 Blog Preview Js
																		
*////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////// 
if( ! function_exists( 'vb_preview_blog' ) ) {
 add_action('vb_preview_main_element','vb_preview_blog');
function  vb_preview_blog() {
	?>
	<script type="text/javascript" >
	
		function vb_preview_element_css_blog($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper =$args.wrapper+' .vb-el-'+$key+' *';
			var $data =$args.data;
			var $responsive =$args.responsive;
 			var $item_css=vb_blog_style_css($data,$responsive); 
			var $css =vb_item_css($wrapper,$item_css);
			$css+=vb_post_second_style_css($wrapper,$data,$responsive);
 			return vb_isset($css);
		};
		function vb_preview_element_style_blog($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
 			var $data =$args.data;
  			var $style = {};
	 		$style=vb_fontfamily_style($style,$data);
 			return vb_isset($style);
		};
		function vb_preview_element_js_blog($object_args) {
			var $args =Object.assign({}, $object_args);
			var $key =$args.key;
			var $wrapper=$args.wrapper.find('.vb-el-'+$key+' > .vb-blog');
  			var $data =$args.data;
 			var $count=0;
 			$wrapper.vb_box_class_js($data,'blog');
 			$wrapper.vb_image_class_js($data,'blog');
		};
		
		vb_preview_element_css['blog']= vb_preview_element_css_blog;  
		vb_preview_element_css['blog_carousel']=vb_preview_element_css_blog;  
		vb_preview_element_css['single_blog_related']=vb_preview_element_css_blog;  
		vb_preview_element_css['single_blog_related_carousel']=vb_preview_element_css_blog; 
		 
		vb_preview_element_style['blog']=vb_preview_element_style_blog;  
		vb_preview_element_style['blog_carousel']=vb_preview_element_style_blog;  
		vb_preview_element_style['single_blog_related']=vb_preview_element_style_blog;  
		vb_preview_element_style['single_blog_related_carousel']=vb_preview_element_style_blog; 
		 
		vb_preview_element_js['blog']=vb_preview_element_js_blog;   
		vb_preview_element_js['blog_carousel']=vb_preview_element_js_blog;  
		vb_preview_element_js['single_blog_related']=vb_preview_element_js_blog;    
		vb_preview_element_js['single_blog_related_carousel']=vb_preview_element_js_blog;   
		
	</script>
	<?php
 
}

}
 