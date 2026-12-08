<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single Blog Related Carousel Options
 --------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_related_carousel_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_related_carousel_options');
function vb_single_blog_related_carousel_options($global) {
 	
	
	$global['single_blog_related_carousel'] = 
	[
		'name'			=> 	esc_html__('Single Blog Related Carousel','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_related_carousel.png',
 		'type'			=>  'element',
		'group'			=>__( 'Blog', 'visual-builder' ), 
   	]; 
 	$option=[];
   
 
	$related_type=true;
 	$tbox=true;
	$tbox_text=vb_translate_default('blog_related');	
 	$slider=true;

	$option['general']['group']					= __('General','visual-builder');
	$option['layout']['group']					= __('Layout','visual-builder');
 	$option['slider']['group']		 			= __('Slider','visual-builder'); 
 	$option['box-style']['group']		 		= __('Box Style','visual-builder'); 
 	$option['title-box-style']['group']			= __('Title Box Style','visual-builder'); 
 	$option['image-style']['group']				= __('Image Style','visual-builder'); 
 	$option['content-style']['group']			= __('Content Style','visual-builder'); 

  	include VISUALBUILDER_PATH . 'element/blog/blog/blog-query.php';
  	include VISUALBUILDER_PATH . 'element/blog/blog/blog-tbox.php';
	
 	include VISUALBUILDER_PATH . 'element/blog/blog/blog-general.php';
   	include VISUALBUILDER_PATH . 'element/blog/blog/blog-layout.php';
   	include VISUALBUILDER_PATH . 'element/blog/blog/blog-slider.php';
   	include VISUALBUILDER_PATH . 'element/blog/blog/blog-style.php';
   
	 
	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	  
 												
    
	$global['single_blog_related_carousel']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
														Single Blog Related Carousel Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_related_carousel_config' ) ) {
add_filter('vb_element_single_blog_related_carousel', 'vb_single_blog_related_carousel_config');
function  vb_single_blog_related_carousel_config( $args=array() ) {
  $data=array();
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	$data['post_type']='post';
	$data['carousel']=true;
 	$classes = array(
 		'vb-blog',
 		'vb-carousel',
 		'vb-blog-related',
		'vb-item-wrapper',
    	vb_box_class($data,'blog'),
 		vb_slider_class($data),
   	);
 	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
    
		<?php vb_date_ajax($data);?>
		<?php vb_tbox($data,'blog');?>
        <div class="vb-item-content">
		<div class="vb-slider-content">
            <div class="vb-item-list <?php echo esc_attr(vb_column_width_class($data,'','dragscroll'));?>">
                <?php vb_post_list($data);?>
            </div>	
			<?php vb_post_carousel($data);?>
          
		</div>	
		</div>	
 	</div>		
<?php
}
} 