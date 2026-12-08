<?php
// Layout 01
if( !defined( 'ABSPATH') ) exit();
function cyt_grid_layout_01( $slider_id, $grid ){
	
	$grid_itens = get_post_meta($slider_id, 'grid_itens', true);
	
	
	$grid_layout = $grid_itens [$grid]['property']['grid_layout']; // get layout number for the grid
	$grid_type = $grid_itens [$grid]['property']['grid_type']; //  get type for the grid
	
	$grid_count = cyt_itens_grid_count($grid_layout); // get number of positions for the grid
	
	// Settings 
	$grid_settings = cyt_get_grid_settings($slider_id);
	
?>
<div id="grid-layout-01" class="content-grid-layout grid-layout-01">
	<div class="grid-container">
	<?php 
	// ********** Default **************
	if( $grid_type == 'default' ){ ?> 
	
		<?php for ($x = 1; $x <= $grid_count; $x++) { ?>
		  
		  <div id="position-0<?php echo $x; ?>" class="position-0<?php echo $x; ?> edit-it-now grid-slider">
		  <?php $post_id = ''; ?>
		  <?php echo cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id ); ?>
		  </div>
		  
		<?php } ?>
		
	<?php } elseif( $grid_type == 'dynamic-posts' ){ // ********** Dynamic Posts ************** ?>
		
		<?php 
		$dynamic_cat = $grid_itens [$grid]['dynamic']['grid_taxonomy_id'];
		$dynamic_taxonomy_skip = $grid_itens [$grid]['dynamic']['grid_taxonomy_skip'];
		if($dynamic_cat != '-1'){
			if($dynamic_cat == '0'){
				$args = array(
							'post_type' => 'post',
							'post_status' => 'publish',									
							'orderby' => 'date',
							'order'   => 'DESC',
							'nopaging'   => false,
							'posts_per_page'  => $grid_count,
							'offset'            => $dynamic_taxonomy_skip,
							
						);	
			} else {
				$args = array(
							'post_type' => 'post',
							'post_status' => 'publish',									
							'orderby' => 'date',
							'order'   => 'DESC',
							'nopaging'   => false,
							'posts_per_page'  => $grid_count,
							'offset'            => $dynamic_taxonomy_skip,
							'tax_query' => array(
									array(
										'taxonomy' => 'category',
										'field' => 'term_id',
										'terms' => $dynamic_cat
									)
								)
						);
			}
			$objeto = new WP_Query($args);	
			global $post;
			//echo '<pre>'; print_r($sub_args); echo '</pre>';
			$x = 1;
			
			if ($objeto->have_posts()){
                while ($objeto->have_posts()) :
                    $objeto->the_post();						
					 		
					$post_id =  get_the_ID();
					echo '<div id="position-0'.$x.'" class="position-0'.$x.' edit-it-now grid-slider">';
					echo cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id );
					echo '</div>';
					$x++;
			
			endwhile;
			wp_reset_postdata();		
			} // end loop	
					
		} else { ?>
				
				<?php 							
				for ($x = 1; $x <= $grid_count; $x++) { ?>
						<?php 
						$taxonomy_id = $grid_itens [$grid]['grid'][$x]['taxonomy_id'];
						$post_type_skip = $grid_itens [$grid]['grid'][$x]['post_type_skip'];
						
						$args = array('post_status' => 'publish', 'numberposts' => '1', 'offset' => $post_type_skip, 'category' => $taxonomy_id);  
								$recent_posts = wp_get_recent_posts($args);
								//print_r($recent_posts);
								foreach ($recent_posts as $recent) {
									$post_id = $recent["ID"];									
						?>
						<div id="position-0<?php echo $x; ?>" class="position-0<?php echo $x; ?> edit-it-now grid-slider">							
							<?php echo cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id ); ?>
					    </div>
					  
					  <?php } ?>		  
				<?php } ?>

	<?php	}	?>
	
	
	<?php } elseif( $grid_type == 'dynamic-products' ){ // ********** Dynamic Products ************** ?>
	
	<?php 
		$dynamic_cat = $grid_itens [$grid]['products']['grid_product_cat_id'];
		$dynamic_taxonomy_skip = $grid_itens [$grid]['products']['grid_product_cat_skip'];
		if($dynamic_cat != '-1'){
			if($dynamic_cat == '0'){
				$args = array(
							'post_type' => 'product',
							'post_status' => 'publish',									
							'orderby' => 'date',
							'order'   => 'DESC',
							'nopaging'   => false,
							'posts_per_page'  => $grid_count,
							'offset'            => $dynamic_taxonomy_skip,
							
						);	
			} else {
				$args = array(
							'post_type' => 'product',
							'post_status' => 'publish',									
							'orderby' => 'date',
							'order'   => 'DESC',
							'nopaging'   => false,
							'posts_per_page'  => $grid_count,
							'offset'            => $dynamic_taxonomy_skip,
							'tax_query' => array(
									array(
										'taxonomy' => 'product_cat',
										'field' => 'term_id',
										'terms' => $dynamic_cat
									)
								)
						);
			}
			$objeto = new WP_Query($args);	
			global $post;
			//echo '<pre>'; print_r($sub_args); echo '</pre>';
			$x = 1;
			
			if ($objeto->have_posts()){
                while ($objeto->have_posts()) :
                    $objeto->the_post();						
					 		
					$post_id =  get_the_ID();
					echo '<div id="position-0'.$x.'" class="position-0'.$x.' edit-it-now grid-slider">';
					echo cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id );
					echo '</div>';
					$x++;
			
			endwhile;
			wp_reset_postdata();		
			} // end loop	
					
		} else { ?>
				
				<?php 							
				for ($x = 1; $x <= $grid_count; $x++) { ?>
						<?php 
						$taxonomy_id = $grid_itens [$grid]['grid'][$x]['product_cat_id'];
						$post_type_skip = $grid_itens [$grid]['grid'][$x]['product_skip'];
						
						$args = array(
						'post_type' => 'product', 
						'post_status' => 'publish', 
						'numberposts' => '1', 
						'offset' => $post_type_skip, 
						'tax_query' => array(
									array(
										'taxonomy' => 'product_cat',
										'field' => 'term_id',
										'terms' => $taxonomy_id
									)
								));  
						$recent_posts = wp_get_recent_posts($args);
						//print_r($recent_posts);
						foreach ($recent_posts as $recent) {
									$post_id = $recent["ID"];									
						?>
						<div id="position-0<?php echo $x; ?>" class="position-0<?php echo $x; ?> edit-it-now grid-slider">							
							<?php echo cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id ); ?>
					    </div>
					  
					  <?php } ?>		  
				<?php } ?>

	<?php	}	?>	
	<?php } elseif( $grid_type == 'lightbox-gallery' ){ // ********** Lightbox ************** ?>
		
		<?php for ($x = 1; $x <= $grid_count; $x++) { ?>
		  
		  <div id="position-0<?php echo $x; ?>" class="position-0<?php echo $x; ?> edit-it-now grid-slider">
		  <?php $post_id = ''; ?>
		  <?php echo cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id ); ?>
		  </div>
		  
		<?php } ?>



<?php } elseif( $grid_type == 'videos' ){ // ********** Videos ************** ?>

		<?php for ($x = 1; $x <= $grid_count; $x++) { ?>
		  
		  <div id="position-0<?php echo $x; ?>" class="position-0<?php echo $x; ?> edit-it-now grid-slider">
			<?php $post_id = ''; ?>
			<?php echo cyt_grid_type_content( $slider_id, $grid_layout, $grid_itens, $grid, $grid_type, $grid_settings, $x, $post_id ); ?>
		  </div>
		  
		<?php } ?>


<?php } ?>
	</div>
</div>
<?php }