<?php
/**
 * @author Global Task
 * Plugin: GT Foursquare
 */
?>
		<div class="postbox">
			<h3>Shortcode default settings</h3>
			<div>
				<table class="form-table">

					<tr valign="top" class="alternate">
						<th scope="row" style="width:35%;"><label>Enable Map</label></th>
						<td>
						<input id="styled" name="wp_gt4sq_map_enable" type="checkbox"<?php if(get_option('wp_gt4sq_map_enable')!='-1') echo 'checked="checked"'; ?> value="1" /> <code>Check</code> to Enable Map
						</td>
					</tr>
					
					<tr valign="top" class="alternate">
						<th scope="row" style="width:35%;"><label>Enable List</label></th>
						<td>
						<input id="styled" name="wp_gt4sq_list_enable" type="checkbox"<?php if(get_option('wp_gt4sq_list_enable')!='-1') echo 'checked="checked"'; ?> value="1" /> <code>Check</code> to Enable List
						</td>
					</tr>
	
					<tr valign="top">
						<th scope="row" style="width:35%;"><label>Map Width</label></th>
						<td>
						 <input id="styled" name="wp_gt4sq_width" type="text" size="15" value="<?php echo get_option('wp_gt4sq_width'); ?>" />
						</td>
					</tr>
	
					<tr valign="top" class="alternate">
						<th scope="row" style="width:35%;"><label>Map Height</label></th>
						<td>
						 <input id="styled" name="wp_gt4sq_height" type="text" size="15" value="<?php echo get_option('wp_gt4sq_height'); ?>" />
						</td>
					</tr>
				</table>
			</div>
		</div>
  		 