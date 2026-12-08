<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_grid_bulk_actions(){ 
?>
			<div class="grid-bulk-actions">
					<select name="action">
						<option value=""><?php _e('Bulk Actions', GRID_TEXT_DOMAIN); ?></option>
						<?php /*<option value="export"><?php _e('Export selected', GRID_TEXT_DOMAIN); ?></option>*/ ?>
						<option value="activate"><?php _e('Activate selected', GRID_TEXT_DOMAIN); ?></option>
						<option value="disable"><?php _e('Disable selected', GRID_TEXT_DOMAIN); ?></option>
						<option value="delete"><?php _e('Delete permanently', GRID_TEXT_DOMAIN); ?></option>
					</select>
					<button class="button"><?php _e('Apply', GRID_TEXT_DOMAIN); ?></button>
			</div>	
<?php  } 