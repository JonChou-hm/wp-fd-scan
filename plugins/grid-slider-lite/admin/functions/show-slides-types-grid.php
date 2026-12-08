<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_show_slides_types_grid($type){     	
	$screen_page = site_url().'/wp-admin/admin.php?page=cyt_create_main_grid_slides';
	$curPage = (!empty($_GET['paged']) && is_numeric($_GET['paged'])) ? (int) $_GET['paged'] : 1;	
	if(isset($_GET['number'])){ $number = sanitize_text_field($_GET['number']); } else { $number = 6; }	
		// Actions
		if(isset($_POST['action'])){ $action = sanitize_text_field($_POST['action']); } else { $action = ''; }		
		if($action == 'activate'){ // Activate
			if(isset($_POST['sliders'])){ $sliders = sanitize_text_field($_POST['sliders']); } else { $sliders = '';}
			if(!empty($sliders)){
				cyt_activate_grid_sliders($sliders);
			} else { _e('You must select at least one slider', GRID_TEXT_DOMAIN); }
		} elseif($action == 'disable') { // Disable
			if(isset($_POST['sliders'])){ $sliders = sanitize_text_field($_POST['sliders']); } else { $sliders = '';}
			if(!empty($sliders)){
				cyt_disabled_grid_sliders($sliders);
			} else { _e('You must select at least one slider', GRID_TEXT_DOMAIN); }
		} elseif($action == 'delete') { // Delete
			if(isset($_POST['sliders'])){ $sliders = sanitize_text_field($_POST['sliders']); } else { $sliders = '';}
			if(!empty($sliders)){
				cyt_remove_slider_multiple($sliders);
			} else { _e('You must select at least one slider', GRID_TEXT_DOMAIN); }
		} else {}		
	?>
		<div class="wrap">	
		<h2 class="wrap-title"><?php _e('Your Sliders', GRID_TEXT_DOMAIN); ?></h2>
		<?php echo cyt_grid_quick_access(); ?>
		<div class="clear"></div>
			<?php echo cyt_grid_slider_filters($type); ?>
			<form method="post" class="grid-slider-list-form">
			<div class="clear"></div>				
			<div class="grid-sliders-grid clearfix">
			<?php
			if(isset($_GET['filter'])){ $filter = sanitize_text_field($_GET['filter']); } else { $filter = '';}			
			if(isset($_GET['search_term'])){ $search_term = sanitize_text_field($_GET['search_term']); } else { $search_term = '';}
			//$paged = (get_query_var('paged')) ? get_query_var('paged') : 1;
			//$grid_status = $grid_itens [$grid]['property']['grid_status'];
			if($search_term!= ''){
				if( ($filter != '') && ($filter != 'all') ){
					$args = array (
					's' => $search_term,
					'post_type' =>  'cyt-gridslider',
					'post_status' => 'publish',
					'orderby' => 'date',
					'order'   => 'DESC',
					'nopaging'   => false,
					'posts_per_page'  => $number,
					'paged' => $curPage,
					'meta_query' => array(
							array(
								'key'        => 'grid_settings',							
								'value'      =>  '"'.$filter.'"',
								'compare'    => 'LIKE'							
								)
							),
					);
				} else {
					$args = array (
					's' => $search_term,
					'post_type' =>  'cyt-gridslider',
					'post_status' => 'publish',
					'orderby' => 'date',
					'order'   => 'DESC',
					'nopaging'   => false,
					'posts_per_page'  => $number,
					'paged' => $curPage,					
					);	
				}			
			} elseif( ($filter != '') && ($filter != 'all') ){
				$args = array (
					'post_type' =>  'cyt-gridslider',
					'post_status' => 'publish',
					'orderby' => 'date',
					'order'   => 'DESC',
					'nopaging'   => false,
					'posts_per_page'  => $number,
					'paged' => $curPage,
					'meta_query' => array(
							array(
								'key'        => 'grid_settings',							
								'value'      =>  '"'.$filter.'"',
								'compare'    => 'LIKE'							
								)
							),
					);
			} else {
				$args = array (
					'post_type' =>  'cyt-gridslider',
					'post_status' => 'publish',
					'orderby' => 'date',
					'order'   => 'DESC',
					'nopaging'   => false,
					'posts_per_page'  => $number,	
					'paged' => $curPage,					
					);
			}			
				// The Query
				$query = new WP_Query( $args );					
				// The Loop
				if ( $query->have_posts() ):
				while ( $query->have_posts() ):
					$query->the_post();
					$slider_id = get_the_id();					
					$var = get_post_meta($slider_id, 'grid_settings', true); // get settings for the grid
					$status = $var['slider_status'];
					if($status != 'slider_status_activated'){ $filter = 'filter-disabled'; } else { $filter = ''; }
					if($status == 'slider_status_activated'){ $show_status = 'Active'; } else { $show_status = 'Disable'; }
					$image = $var['slider_preview'];
					if($image != ''){ $show_image = $image; } else { $show_image = plugin_dir_url(__FILE__) . '../../images/image-default.png'; }					
							?>
					<div class="slider-item">
						<div class="slider-item-wrapper">
							<input type="checkbox" name="sliders[]" class="checkbox grid-hover" value="<?php echo $slider_id; ?>">
							<span class="grid-hover slider-actions dashicons dashicons-arrow-down-alt2"></span>
							<ul class="slider-actions-sheet">
								<li>
									<a href="<?php echo "$screen_page&amp;edit=$slider_id"; ?>" class="embed" data-id="<?php echo $slider_id; ?>">
										<i class="dashicons dashicons-edit"></i><?php _e('Edit Slider', GRID_TEXT_DOMAIN); ?></a>
								</li>								
								<li>
									<a class="duplicate-slider" data-id="<?php echo $slider_id; ?>">
										<i class="dashicons dashicons-admin-page"></i><?php _e('Duplicate', GRID_TEXT_DOMAIN); ?></a>
								</li>							
								<li>
									<a class="remove-slider" data-id="<?php echo $slider_id; ?>">
										<i class="dashicons dashicons-trash"></i><?php _e('Remove', GRID_TEXT_DOMAIN); ?></a>
								</li>
							</ul>	
							<a class="preview display-link <?php echo $filter; ?>" style="background-image: url('<?php echo $show_image; ?>');" href="<?php echo "$screen_page&amp;edit=$slider_id"; ?>" title="<?php echo $show_status; ?>" ></a>
							<div class="info">
								<div class="name">								
									<?php echo get_the_title(); ?>
								</div>
							</div>			
						</div>
					</div><!-- End Grid Slider Item -->
		<?php					
				endwhile;			
				else:
					echo '<p>';
						_e('No sliders found', GRID_TEXT_DOMAIN); 
					echo '</p>';
				endif;
				wp_reset_query(); ?>				
				</div>					
				<?php cyt_grid_bulk_actions(); ?>
				<?php
					$maxItem = $query->found_posts;
					$maxPage = ceil($maxItem / (int) $number);
					$maxPage = $maxPage ? $maxPage : 1;
				?>
				<div class="grid-pagination bottom">
					<div class="tablenav-pages">
						<span class="displaying-num"><?php echo $query->found_posts; ?> <?php _e('sliders', GRID_TEXT_DOMAIN); ?></span>						
						<span class="pagination-links">
							<a class="button first-page<?php echo ($curPage <= 1) ? ' disabled' : ''; ?>" title="<?php _e('Go to the first page', GRID_TEXT_DOMAIN) ?>" href="admin.php?page=cyt_create_main_grid_slides&amp;filter=<?php echo $filter; ?>&amp;search_term=<?php echo $search_term ?>&amp;number=<?php echo $number ?>">«</a>
							<a class="button prev-page <?php echo ($curPage <= 1) ? ' disabled' : ''; ?>" title="<?php _e('Go to the previous page', GRID_TEXT_DOMAIN) ?>" href="admin.php?page=cyt_create_main_grid_slides&amp;paged=<?php echo ($curPage-1) ?>&amp;filter=<?php echo $filter; ?>&amp;search_term=<?php echo $search_term ?>&amp;number=<?php echo $number ?>">‹</a>

							<span class="total-pages"><?php echo sprintf(__('%1$d of %2$d', GRID_TEXT_DOMAIN), $curPage, $maxPage) ?> </span>

							<a class="button next-page <?php echo ($curPage >= $maxPage) ? ' disabled' : ''; ?>" title="<?php _e('Go to the next page', GRID_TEXT_DOMAIN) ?>" href="admin.php?page=cyt_create_main_grid_slides&amp;paged=<?php echo ($curPage+1) ?>&amp;filter=<?php echo $filter; ?>&amp;search_term=<?php echo $search_term ?>&amp;number=<?php echo $number ?>">›</a>
							<a class="button last-page <?php echo ($curPage >= $maxPage) ? ' disabled' : ''; ?>" title="<?php _e('Go to the last page', GRID_TEXT_DOMAIN) ?>" href="admin.php?page=cyt_create_main_grid_slides&amp;paged=<?php echo $maxPage ?>&amp;filter=<?php echo $filter; ?>&amp;search_term=<?php echo $search_term ?>&amp;number=<?php echo $number ?>">»</a>
						</span>
					</div>
				</div>			
				</form>	
    </div><!-- end wrap -->
    <div class="clear"></div>		
<?php }