<?php
// Function create-main-grid-slides
if( !defined( 'ABSPATH') ) exit();
function cyt_create_main_grid_slides() {
   if(isset($_POST['add_new_slider'])){
	    if(isset($_POST['title'])){ 
			$title = sanitize_text_field($_POST['title']);
			} else {
				$title = '';
			}
		if(!empty($title)){ cyt_create_slider($title); }	else { _e('Could not create slide, it must have a name.', GRID_TEXT_DOMAIN); }	
   }
   if(isset($_POST['remove_slider'])){
	    $remove_id = sanitize_text_field($_POST['remove_id']);
		cyt_remove_slider($remove_id);	
   }
   if(isset($_POST['duplicate_slider'])){
	    $duplicate_id = sanitize_text_field($_POST['duplicate_id']);
		cyt_duplicate_slider($duplicate_id);	
   }
   if(isset($_GET['action'])){		
		// Create post object
		$action = sanitize_text_field($_GET['action']);
		if(!empty($action)){
			$type = sanitize_text_field($_GET['type']);
			update_option( 'gridslider_layout_type', $type );
		}
		$screen_page = site_url().'/wp-admin/admin.php?page=cyt_create_main_grid_slides';
		echo "<script>document.location = '$screen_page';</script>";
   }	

if(isset($_GET['edit'])){		
	$edit_slider = sanitize_text_field($_GET['edit']);
} else {
	$edit_slider = '';
}
if(!empty($edit_slider)){
	cyt_grid_slider_edit_slider($edit_slider);
} else { ?>
<div id="my-custom-forms">
	<div id="close"></div>
	<div id="grid-new-slider">
		<button title="<?php _e('Close this', GRID_TEXT_DOMAIN); ?>" type="button" class="mfp-close">×</button>
		<div class="content-form">
			<form method="post">	
				<?php wp_nonce_field('add-slider'); ?>
					<h3><?php _e('Name your new slider', GRID_TEXT_DOMAIN); ?></h3>
					<div class="inner">
						<input type="text" name="title" placeholder="<?php _e('e.g. Homepage slider', GRID_TEXT_DOMAIN); ?>" autocomplete="off">
						<input type="hidden" name="add_new_slider" value="1">
						<button class="button"><?php _e('Add slider', GRID_TEXT_DOMAIN); ?></button>
					</div>
			</form>
		</div>
	</div>
</div>
<div id="form-remove-slider" style="display: none;">
		<form id="target-remove" method="post">	
				<?php wp_nonce_field('remove-slider'); ?>					
					<div class="inner">
						<input id="remove-now" type="hidden" name="remove_id" value="">
						<input type="hidden" name="remove_slider" value="">						
					</div>
		</form>
</div>
<div id="form-duplicate-slider" style="display: none;">
		<form id="target-duplicate" method="post">	
				<?php wp_nonce_field('duplicate-slider'); ?>					
					<div class="inner">
						<input id="duplicate-now" type="hidden" name="duplicate_id" value="">
						<input type="hidden" name="duplicate_slider" value="">						
					</div>
		</form>
</div>
	<?php cyt_show_all_slides(); 
	}
}