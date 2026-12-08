<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_grid_quick_access(){ 
?>
		<div id="grid-quick-access">
			<?php /*<a class="button" href="#" id="grid-import-button">
						<i class="import dashicons dashicons-upload"></i>
						<span><?php _e('Import Sliders', GRID_TEXT_DOMAIN); ?></span>
			</a> */ ?>
			<a class="button" href="#" id="grid-add-slider-button">
						<i class="add dashicons dashicons-plus"></i>
						<span><?php _e('Add New Slider', GRID_TEXT_DOMAIN); ?></span>
			</a>
		</div>
<?php  } 