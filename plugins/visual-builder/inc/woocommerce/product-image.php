<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit; // Exit if accessed directly.
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Image
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_product_image' ) ) {
function vb_product_image($module_layout='') { 
if ( function_exists( "is_woocommerce" ) ) {
	
	
	global $post_data,$post;
	$image=vb_empty($post_data,'image','show');
	if ($image === 'show') {
	ob_start();
		vb_product_image_details($module_layout);
	$html = ob_get_clean();

	$image_size = vb_empty($post_data, 'image_size', 'full');

	if (has_post_thumbnail()) {
		$thumbnail = wp_get_attachment_image_src(get_post_thumbnail_id($post->ID), $image_size);
		
		$the_permalink = get_permalink();
		$class = 'vb-img-' . vb_empty($post_data, 'image_stretch', vb_element_default('product_image_stretch'));
	
		if (!empty($thumbnail[0])) {
 			$product = wc_get_product($post->ID);
			$gallery_ids = $product ? $product->get_gallery_image_ids() : array();
 			$image_swap=vb_empty($post_data,'image_swap',vb_element_default('product_image_swap'));
			global $image_swap_count;
			$image_swap_count=0;
 			?>
			<div class="vb-img-product vb-aw <?php echo esc_attr($class); ?>">
				<div class="vb-image-stretch">
					<a href="<?php echo esc_url($the_permalink); ?>">
                    <?php 
					if (vb_str($image_swap,['slider','scrubbing']) && count($gallery_ids) > 0) {
			 			vb_product_image_slider($post_data);
					}else if ($image_swap=='hover'  && count($gallery_ids) > 0) {
			 			vb_product_image_hover($post_data);

					}else{
 						the_post_thumbnail($image_size, array('alt' => esc_attr(get_the_title())));
					}?>
				 
					</a>
	
				 
				</div>
	
				<?php if (!empty($html)) { ?>
					<div class="vb-image-container"><?php echo wp_kses($html, vb_kses()); ?></div>
				<?php } ?>
                <?php 
				if ( strpos($image_swap, 'scrubbing') !== false && count($gallery_ids) > 0) {
 					vb_product_image_scrubbing_pager($post_data,$image_swap_count);
 				}elseif(strpos($image_swap, 'thumbnail') !== false){
					vb_product_image_thumbnail($post_data);
				}
 				?>
			</div>
            
            
			<?php
		$image_swap_count=0;
		}
	}
	}
	
	
}
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Image Hover
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_image_hover' ) ) {
function vb_product_image_hover($data = []) {
	global $post;
	$product = wc_get_product($post->ID);
	$image_size = vb_empty($data, 'image_size', 'full');
 	the_post_thumbnail($image_size, array('alt' => esc_attr(get_the_title())));
	$gallery_ids = $product ? $product->get_gallery_image_ids() : array();
	$second_image_id = !empty($gallery_ids[0]) ? $gallery_ids[0] : 0;
 	$second_image = wp_get_attachment_image_src($second_image_id, $image_size);
	if(!empty($second_image[0])){
		echo '<img class="vb-image-second" src="' . esc_url($second_image[0]) . '"  loading="lazy" decoding="async">';
	}
 	 
}
}
 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Image Slider
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
 if( ! function_exists( 'vb_product_image_slider' ) ) {
function vb_product_image_slider($data = []) {
	global $post;
   
	$image_size = vb_empty($data, 'image_size', 'full');
	$image_swap=vb_empty($data,'image_swap',vb_element_default('product_image_swap'));
	$product = wc_get_product($post->ID);
	$gallery_ids = $product ? $product->get_gallery_image_ids() : array();
	
	$max=3;	
  	if(vb_str($image_swap,'2')){
		$max=2;	
	}elseif(vb_str($image_swap,'3')){
		$max=3;	
	}elseif(vb_str($image_swap,'4')){
		$max=4;	
	}elseif(vb_str($image_swap,'5')){
		$max=5;	
	}elseif(vb_str($image_swap,'6')){
		$max=5;	
	}elseif(vb_str($image_swap,'max')){
		$max=20;	
	}
 	$class='';
 	if(vb_str($image_swap,'slider')){
 		$class.='-slider';
 	 
	}elseif(vb_str($image_swap, 'scrubbing')){
 		$class.='-scrubbing';
 	 
	}  
 	if(vb_str($image_swap, 'horizontal')){
 		$class.='-horizontal';
 	 
	}elseif(vb_str($image_swap, 'vertical')){
 		$class.='-vertical';
 	 
	}  

	global $image_swap_count;
	$image_swap_count = 0;
	
  

	echo '<div class="vb-image-swap'.esc_attr($class).'">';
 
		the_post_thumbnail($image_size, array('class'=>'active','alt' => esc_attr(get_the_title())));
 		$image_swap_count++;
 
		foreach ($gallery_ids as $id) {
			if ($image_swap_count >= $max ) {
 			 		break;
 			}
 			$image = wp_get_attachment_image_src($id, $image_size);
			if(!empty($image[0])){
				echo '<img  src="' . esc_url($image[0]) . '" loading="lazy" decoding="async">';
			}
 			$image_swap_count++;
		}
		 
	echo '</div>';
   if(vb_str($image_swap, 'slider')){
	   echo '<span class="vb-image-arrow-prev vbicon-arrow-left"></span>';
	   echo '<span class="vb-image-arrow-next vbicon-arrow-right"></span>';
   	 
	}
  
     
}
} 
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Image Scrubbing Pager
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_image_scrubbing_pager' ) ) {
function vb_product_image_scrubbing_pager($data=[],$image_swap_count = 3) {
	$image_swap=vb_empty($data,'image_swap',vb_element_default('product_image_swap'));	
	$class='';
	if(vb_str($image_swap, 'horizontal')  ) {
		$class='horizontal';
	}else{
		$class='vertical';
	}
	if ($image_swap_count > 1) :  
		echo '<div class="vb-image-scrubbing-pager-'.esc_attr($class).'">';
			for ($i = 0; $i < $image_swap_count; $i++) :  
				$classs= $i === 0 ? ' active' : ''; 
				echo '<span class="'.esc_attr( $classs).'"></span>';
			endfor; 
		echo '</div>';
	endif;
}
}
/*****************************************************************************************************************************************************
******************************************************************************************************************************************************

 															 	Product Image Thumbnail
																		
*///////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////////
if( ! function_exists( 'vb_product_image_thumbnail' ) ) {
function vb_product_image_thumbnail($data = []) {
	global $post;

	$image_size = vb_empty($data, 'image_size', 'full');
	$image_swap=vb_empty($data,'image_swap',vb_element_default('product_image_swap'));
	$image_thumbnail_size = vb_empty($data, 'image_thumbnail_size', 'thumbnail');
	 
	$product = wc_get_product($post->ID);
	$gallery_ids = $product ? $product->get_gallery_image_ids() : array();
	
	$max=3;	
	 
  	if(vb_str($image_swap, '2')){
		$max=2;	
	}elseif(vb_str($image_swap, '3')){
		$max=3;	
	}elseif(vb_str($image_swap, '4')){
		$max=4;	
	}elseif(vb_str($image_swap, '5') ){
		$max=5;	
	} elseif(vb_str($image_swap, '6') ){
		$max=6;	
	} 
	
 	$count = 0;
	
	$class='';
	if(vb_str($image_swap, 'horizontal')) {
		$class='horizontal';

	}else{
		$class='vertical';
	}
  	echo '<div class="vb-image-thumbnail-'.esc_attr($class).'" data-thumb="'.esc_attr($max).'">';

		$id = get_post_thumbnail_id($product->get_id());
		
		$thumbnail = wp_get_attachment_image_src($id, $image_thumbnail_size);
		$full = wp_get_attachment_image_src($id, $image_size);
		echo '<div class="vb-image-stretch active" data-full-src="' . esc_url($full[0]) . '">';
  		echo '<img src="' . esc_url($thumbnail[0]) . '"   loading="lazy" decoding="async">';
		echo '</div>';
				$count++;

		foreach ($gallery_ids as $id) {
		if ($count >= $max) {
			break;
		}

		$thumbnail = wp_get_attachment_image_src($id, $image_thumbnail_size);
		$full = wp_get_attachment_image_src($id, $image_size);
		echo '<div class="vb-image-stretch" data-full-src="' . esc_url($full[0]) . '" >';
  		echo '<img src="' . esc_url($thumbnail[0]) . '"  loading="lazy" decoding="async">';
		echo '</div>';
		$count++;
	}

	echo '</div>';
}
}
