<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_grid_slider_filters($type){ 		
		$screen_page = site_url().'/wp-admin/admin.php?page=cyt_create_main_grid_slides';
		if(isset($_GET['filter'])){ $filter = sanitize_text_field($_GET['filter']); } else { $filter = '';}			
		if(isset($_GET['search_term'])){ $search_term = sanitize_text_field($_GET['search_term']); } else { $search_term = '';}
		if(isset($_GET['number'])){ $number = sanitize_text_field($_GET['number']); } else { $number = ''; }
?>
			<form method="get" id="grid-slider-filters">
				<input type="hidden" name="page" value="cyt_create_main_grid_slides">
				<div class="layout">
					<a href="?page=cyt_create_main_grid_slides&amp;action=layout&amp;type=list" data-help="List View" class="dashicons dashicons-list-view <?php if($type == 'list'){ echo 'active';} ?>"></a>
					<a href="?page=cyt_create_main_grid_slides&amp;action=layout&amp;type=grid" data-help="Grid View" class="dashicons dashicons-grid-view <?php if($type == 'grid'){ echo 'active';} ?>"></a>
				</div>
				<div class="filter">
					<?php _e('Show', GRID_TEXT_DOMAIN); ?>
					<select name="filter" class="select_filter">						
						<option value=""><?php _e('Choose an option', GRID_TEXT_DOMAIN); ?></option>
						<option value="all" <?php if($filter == 'all'){echo 'selected="selected"';}?> ><?php _e('All', GRID_TEXT_DOMAIN); ?></option>
						<option value="slider_status_activated" <?php if($filter == 'slider_status_activated'){echo 'selected="selected"';}?>><?php _e('Activated', GRID_TEXT_DOMAIN); ?></option>
						<option value="slider_status_disabled" <?php if($filter == 'slider_status_disabled'){echo 'selected="selected"';}?>><?php _e('Disabled', GRID_TEXT_DOMAIN); ?></option>
					</select>
					<?php _e('sliders', GRID_TEXT_DOMAIN); ?></div>
					<div class="sort">
						<?php _e('Number per page', GRID_TEXT_DOMAIN); ?>
						<select name="number" class="select_filter">							
							<option value="6" <?php if($number == '6'){ echo 'selected="selected"'; }?>>6</option>
							<option value="12" <?php if($number == '12'){ echo 'selected="selected"'; }?>>12</option>
							<option value="18" <?php if($number == '18'){ echo 'selected="selected"'; }?>>18</option>
							<option value="24" <?php if($number == '24'){ echo 'selected="selected"'; }?>>24</option>
							<option value="30" <?php if($number == '30'){ echo 'selected="selected"'; }?>>30</option>	
						</select>
					</div>
				<div class="right">
					<input type="search" name="search_term" placeholder="Filter by name" value="<?php echo $search_term; ?>">
					<button class="button"><?php _e('Search', GRID_TEXT_DOMAIN); ?></button>
				</div>
			</form>			
<?php  } 