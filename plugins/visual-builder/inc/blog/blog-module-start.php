<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}


/*****************************************************************************************************************************************************
******************************************************************************************************************************************************
 
																	Blog Module Start
 
*//////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_blog_module_start' ) ) {
function vb_blog_module_start($module=[]){
  	global $post_data;
  	$module_data= $post_data;
	if(vb_empty($module,'second') && vb_empty($post_data,'item_box_second')){
		$post_data['item_box']=vb_empty($post_data,'item_box_second');
	}

	if(vb_empty($module,'image_second')){
		$post_data['image']=vb_empty($post_data,'image_second','show');
	}
	if(vb_empty($module,'image_size_second')){
		$post_data['image_size']=vb_empty($post_data,'image_size_second');
	}
	
 	if(vb_empty($module,'excerpt_second')){
 		$post_data['excerpt']=vb_empty($post_data,'excerpt_second','show');
	}
 	if(vb_empty($module,'post_meta_second')){
 		$post_data['post_meta']=vb_empty($post_data,'post_meta_second');
	}
 	if(vb_empty($module,'read_more_second')){
 		$post_data['read_more']=vb_empty($post_data,'read_more_second');
	}
 	if(vb_empty($module,'ratio_second')){
		$post_data['ratio']=vb_empty($post_data,'ratio_second');
	}
   
	
 
      ?>
	<div class="vb-item vb-aw vb-module-start <?php echo esc_attr(vb_empty($module,'class').' '.vb_item_box_class($post_data,'blog'));?>">
		<div class="vb-post-blog  ">
			<?php vb_blog_thumb(vb_blog_category());?>
            
            <div class="vb-details vb-aw">
                <?php 				
                vb_blog_title();
				vb_blog_meta();
				vb_blog_excerpt();
				vb_readmore(); 
            	?>
		</div>
		</div>	
	</div>	

	<?php  
	$post_data= $module_data;

} 
}