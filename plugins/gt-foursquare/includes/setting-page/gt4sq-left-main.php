<?php
/**
 * @author Global Task
 * Plugin: GT Foursquare
 */
?>
<div class="postbox">
	<h3>Main settings</h3>
	<div>
		<table class="form-table">
			<tr valign="top">
				<th scope="row" style="width:35%;"><label>Foursquare Feed Value:</label></th>
				<td><input id="styled" name="wp_gt4sq_feed_url" type="text" 
							size="50" value="<?php echo get_option('wp_gt4sq_feed_url'); ?>" /> 
						 &nbsp;<?php echo $gt4sq_feed_tip?>
 
						<br>Visit <a href="http://foursquare.com/feeds" target="_blank">Foursquare</a> to get Feed Value.
				</td>
			</tr>
			<tr>
				<td colspan="2">Look for the FEED value
					<br>(http://feeds.foursquare.com/history/<b><font color="#ff9100">BJI35C4F3BO5TX12RN0QBZA2OZ4TTFDV</font></b>.rss) 
				</td>
			</tr>
			<tr valign="top" class="alternate">
				<th scope="row" style="width:35%;"><label>Number of feed entries: </label></th>
				<td><input id="styled" name="wp_gt4sq_feed_count" type="text" 
							size="15" value="<?php echo get_option('wp_gt4sq_feed_count'); ?>" />
				</td>
			</tr>
			<tr>
				<th>Custom map marker icon</th>
				<td>
					<div class="uploader">
						<input id="gt4sq_icon" name="wp_gt4sq_icon" type="hidden" 
								value="<?php echo get_option('wp_gt4sq_icon'); ?>" />
						<img id="gt4sq_icon_image" src="<?php echo get_option('wp_gt4sq_icon'); ?>" 
								style="width:50px;height:50px;" />
						<input id="gt4sq_upload_button" type="button" class="button upload_image_button" 
								name="gt4sq_upload_button" value="Upload" />
						<input id="gt4sq_remove_button" type="button" class="button remove_image_button" 
								name="gt4sq_remove_button" value="Remove" />
					</div>
				</td>
			</tr>
		</table>
	</div>
</div>
