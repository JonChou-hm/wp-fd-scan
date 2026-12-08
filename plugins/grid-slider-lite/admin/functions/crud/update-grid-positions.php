<?php 
if( !defined( 'ABSPATH') ) { exit(); }
// function to display layout options
function cyt_update_grid_positions($grid_itens, $grid, $edit_slider) {
	$grid_layout = $grid_itens [$grid]['property']['grid_layout'];
	$grid_type = $grid_itens [$grid]['property']['grid_type'];
	$grid_status = $grid_itens [$grid]['property']['grid_status'];
	
//	if( $grid_type == 'default' ){ 			
		//$dynamic_global = $_POST['dynamic_global'];
		$dynamic_post_type = sanitize_text_field($_POST['dynamic_post_type']);
		$dynamic_taxonomy = sanitize_text_field($_POST['dynamic_taxonomy']);
		$dynamic_taxonomy_id = sanitize_text_field($_POST['dynamic_taxonomy_id']);
		$dynamic_taxonomy_skip	= sanitize_text_field($_POST['dynamic_taxonomy_skip']);	
		//$products_global = $_POST['products_global'];
		$products_product_cat_id = sanitize_text_field($_POST['products_product_cat_id']);
		$products_product_cat_skip = sanitize_text_field($_POST['products_product_cat_skip']);
			
		// The variables below are arrays and are handled within the for loop.
		$title = $_POST['title']; // array
		$title_color = $_POST['title-color']; // array
		$subtitle = $_POST['subtitle']; // array
		$subtitle_color = $_POST['subtitle-color']; // array
		$subtitle_secundary_color = $_POST['subtitle-secundary-color']; // array
		$link = $_POST['link']; // array
		$link_target = $_POST['link-target']; // array
		$image_bg = $_POST['image-bg']; // array
		$video_type = $_POST['video_type']; // array
		$video_id = $_POST['video_id']; // array
		$specific_post = $_POST['specific_post']; // array
		$post_type = $_POST['gd_post_type']; // array
		$taxonomy = $_POST['gd_taxonomy']; // array
		$taxonomy_id = $_POST['gd_taxonomy_id']; // array
		$post_type_skip = $_POST['post_type_skip']; // array
		$specific_product = $_POST['specific_product']; // array
		$product_cat_id = $_POST['gd_product_cat_id']; // array
		$product_skip = $_POST['product_skip']; // array
		
		
	$grids = cyt_itens_grid_count($grid_layout);					
				$grid_property_new [$grid]['property']['grid_layout'] = $grid_layout;
				$grid_property_new [$grid]['property']['grid_type'] = $grid_type; 
				$grid_property_new [$grid]['property']['grid_status'] = $grid_status; 
				
				// for dynamics grids
				//$grid_property_new [$grid]['dynamic']['grid_global'] = $dynamic_global;
				$grid_property_new [$grid]['dynamic']['grid_post_type'] = $dynamic_post_type;
				$grid_property_new [$grid]['dynamic']['grid_taxonomy'] = $dynamic_taxonomy;
				$grid_property_new [$grid]['dynamic']['grid_taxonomy_id'] = $dynamic_taxonomy_id;
				$grid_property_new [$grid]['dynamic']['grid_taxonomy_skip'] = $dynamic_taxonomy_skip;
				
					
				// for products grids
				//$grid_property_new [$grid]['products']['grid_global'] = $products_global;
				$grid_property_new [$grid]['products']['grid_product_cat_id'] = $products_product_cat_id;
				$grid_property_new [$grid]['products']['grid_product_cat_skip'] = $products_product_cat_skip;
				
				
	for ($x = 1; $x <= $grids; $x++) {				
				$grid_property_new [$grid]['grid'][$x]['title'] = sanitize_text_field($title[$x]);
				$grid_property_new [$grid]['grid'][$x]['title-color'] = sanitize_text_field($title_color[$x]);
				$grid_property_new [$grid]['grid'][$x]['subtitle'] = sanitize_text_field($subtitle[$x]);
				$grid_property_new [$grid]['grid'][$x]['subtitle-color'] = sanitize_text_field($subtitle_color[$x]);
				$grid_property_new [$grid]['grid'][$x]['subtitle-secundary-color'] = sanitize_text_field($subtitle_secundary_color[$x]); 
				$grid_property_new [$grid]['grid'][$x]['link'] = sanitize_text_field($link[$x]);
				$grid_property_new [$grid]['grid'][$x]['link-target'] = sanitize_text_field($link_target[$x]);
				$grid_property_new [$grid]['grid'][$x]['image-bg'] = sanitize_text_field($image_bg[$x]);
					
				// for videos
				$grid_property_new [$grid]['grid'][$x]['video_type'] = sanitize_text_field($video_type[$x]);
				$grid_property_new [$grid]['grid'][$x]['video_id'] = sanitize_text_field($video_id[$x]);
				// for dynamic
				$grid_property_new [$grid]['grid'][$x]['specific_post'] = sanitize_text_field($specific_post[$x]);
				$grid_property_new [$grid]['grid'][$x]['post_type'] = sanitize_text_field($post_type[$x]);
				$grid_property_new [$grid]['grid'][$x]['taxonomy'] = sanitize_text_field($taxonomy[$x]);
				$grid_property_new [$grid]['grid'][$x]['taxonomy_id'] = sanitize_text_field($taxonomy_id[$x]);
				$grid_property_new [$grid]['grid'][$x]['post_type_skip'] = sanitize_text_field($post_type_skip[$x]);
				// for products
				$grid_property_new [$grid]['grid'][$x]['specific_product'] = sanitize_text_field($specific_product[$x]);
				$grid_property_new [$grid]['grid'][$x]['product_cat_id'] = sanitize_text_field($product_cat_id[$x]);				
				$grid_property_new [$grid]['grid'][$x]['product_skip'] = sanitize_text_field($product_skip[$x]);		
	}
	
	$new = array_replace( $grid_itens, $grid_property_new );	
	update_post_meta( $edit_slider, 'grid_itens', $new );
	
// }	// ************** End Default ***************

/*elseif( $grid_type == 'dynamic-posts' ){
	
	echo 'dynamic-posts';
}
elseif($grid_type == 'dynamic-products'){
	
	echo 'dynamic-products';
}
elseif($grid_type == 'videos'){
	
	echo 'videos';
}
elseif($grid_type == 'lightbox-gallery'){
	
	echo 'lightbox-gallery';
}*/

}