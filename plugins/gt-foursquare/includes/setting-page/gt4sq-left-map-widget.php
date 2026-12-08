<?php
/**
 * @author Global Task
 * Plugin: GT Foursquare
 */
?>
<div class="postbox">
	<h3>
		Map details for Widgets
	</h3>
	<div>
		<table class="form-table">
			<tr valign="top" class="alternate">
				<th scope="row" style="width: 35%;"><label>Enable Map on <code>Widget
							Area?</code>
				</label></th>
				<td><input id="styled" name="wp_gt4sq_widget_map_enable"
					type="checkbox"
					<?php if(get_option('wp_gt4sq_widget_map_enable')!='-1') echo 'checked="checked"'; ?>
					value="1" />  <code>Check</code> to Enable Map
				</td>
			</tr>
			
			<tr valign="top" class="alternate">
				<th scope="row" style="width: 35%;"><label>Enable List on <code>Widget
							Area?</code>
				</label></th>
				<td><input id="styled" name="wp_gt4sq_widget_list_enable"
					type="checkbox"
					<?php if(get_option('wp_gt4sq_widget_list_enable')!='-1') echo 'checked="checked"'; ?>
					value="1" /> <code>Check</code> to Enable List <br>
				</td>
			</tr>

			<tr valign="top" class="alternate">
				<th scope="row" style="width: 35%;"><label>Widget Title</label></th>
				<td><input id="styled" name="wp_gt4sq_widget_title"
					type="text" size="25"
					value="<?php echo get_option('wp_gt4sq_widget_title'); ?>" />
				</td>
			</tr>

			<tr valign="top">
				<th scope="row" style="width: 35%;"><label>Widget Width</label></th>
				<td><input id="styled" name="wp_gt4sq_widget_width"
					type="text" size="15"
					value="<?php echo get_option('wp_gt4sq_widget_width'); ?>" />
				</td>
			</tr>

			<tr valign="top" class="alternate">
				<th scope="row" style="width: 35%;"><label>Widget Height</label></th>
				<td><input id="styled" name="wp_gt4sq_widget_height"
					type="text" size="15"
					value="<?php echo get_option('wp_gt4sq_widget_height'); ?>" />
				</td>
			</tr>
		</table>
	</div>
</div>


