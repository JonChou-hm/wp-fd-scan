<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
 																Single Blog Related Options
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/  
if( ! function_exists( 'vb_single_blog_related_options' ) ) {
add_filter('vb_element_options_vb_single_blog', 'vb_single_blog_related_options');
function vb_single_blog_related_options($global) {
 	
	
	$global['single_blog_related'] = 
	[
		'name'			=> 	esc_html__('Single Blog Related','visual-builder'),
 		'img'			=>  VISUALBUILDER_DIR.'framework/assets/image/element/blog/single_blog_related.png',
 		'type'			=>  'element',
		'group'			=>__( 'Blog', 'visual-builder' ), 
   	]; 
 	$option=[];
   
	$related_type=true;
 	$tbox=true;
	$tbox_text=vb_translate_default('blog_related');	
 	$second=true;

	
	$option['general']['group']					= __('General','visual-builder');
	$option['layout']['group']					= __('Layout','visual-builder');
 	$option['box-style']['group']		 		= __('Box Style','visual-builder'); 
 	$option['title-box-style']['group']			= __('Title Box Style','visual-builder'); 
 	$option['image-style']['group']				= __('Image Style','visual-builder'); 
 	$option['content-style']['group']			= __('Content Style','visual-builder'); 
 	$option['pagination-style']['group']		= __('Pagination Style','visual-builder');  
	
 

  	include VISUALBUILDER_PATH . 'element/blog/blog/blog-query.php';
  	include VISUALBUILDER_PATH . 'element/blog/blog/blog-tbox.php';
  	include VISUALBUILDER_PATH . 'element/blog/blog/blog-general.php';
   	include VISUALBUILDER_PATH . 'element/blog/blog/blog-layout.php';
  	include VISUALBUILDER_PATH . 'element/blog/blog/blog-style.php';
   
 	$option['element']=
	[
  		"type"					=> "total_control",
		"preview"				=> 	true,
  		"options"				=> "element", 
  	];	 
	 
	 
    
	$global['single_blog_related']['options']=$option;
     return $global;
} 
}
/*************************************************************************************************************************************************************************
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
															Single Blog Related Config
--------------------------------------------------------------------------------------------------------------------------------------------------------------------------
**************************************************************************************************************************************************************************/
if( ! function_exists( 'vb_single_blog_related_config' ) ) {
add_filter('vb_element_single_blog_related', 'vb_single_blog_related_config');
function  vb_single_blog_related_config( $args=array() ) {
  
	extract(vb_extract($args));
	$data=is_array($data)?$data:array();
	$data['post_type']='post';
 
 	$classes = array(
 		'vb-blog',
 		'vb-blog-related',
		'vb-item-wrapper',
    	vb_box_class($data,'blog'),
  	);
  	 ?>
	<div class="<?php echo  esc_attr(join( ' ', $classes ));?>">
		<?php vb_date_ajax($data);?>
        <?php vb_tbox($data,'blog');?>
        <div class="vb-item-content">
        <div class="vb-item-wrap ">
            <div class="vb-item-list <?php echo esc_attr(vb_item_list_class($data,'','dragscroll'));?>">
                 <?php vb_post_list($data);?>
             </div>	
        </div>
        </div>
 
	</div>	  
    
<?php
}
}
  
  