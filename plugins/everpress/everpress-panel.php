<?php if (isset($_POST['ep_action'])) { ?>
<div id="message" class="updated fade" style="background-color: rgb(255, 251, 204);">
  <p><strong><?php echo $status; ?></strong></p>
</div>
<?php } ?>
<style type="text/css">
table
{
    background-color: #fff;
    border: 2px solid #ccc;
    -moz-border-radius: 10px;
    -webkit-border-radius: 10px;
    border-radius: 10px;
    width:100%;
    padding: 2px;
}
.form-table th {
	width:auto;
}
</style>
<div class="wrap"><h2>EverPress</h2>
<h3>Add Feed</h3>
  <div class="gdsr">
    <form method="post">
      <?php if ( function_exists('wp_nonce_field') )
			wp_nonce_field('everpress-0', 'everpress-add');
			?>
      <input type="hidden" name="ep_action" value="add" />
      <table>
        <tbody>
          <tr>
            <th valign="top" scope="row">Evernote url:</th>
            <td align="left"><input type="text" name="ep_share_url" id="ep_share_url" style="width: 530px" />
              <br/>
e.g. http://www.evernote.com/pub/mhawksey/Public/#Thumbs/<br>
<a href="http://www.evernote.com/Sharing.action" target="_blank">Click here to share one of your existing notebooks</a><br>
For more information on sharing Evernote notebooks <a href="http://www.rsc-ne-scotland.org.uk/mashe/everpress-plugin/" target="_blank">visit the Everpress plugin page</a> </td>
          </tr>
          <tr>
            <th scope="row"></th>
            <td><span class="submit">
              <input class="inputbutton" type="submit" value="Add Feed" name="saving"/>
              </span></td>
          </tr>
        </tbody>
      </table>
    </form>
  </div>
  <div class="gdsr">
    <h3>Current Feeds</h3>
    <form method="post">
      <?php wp_nonce_field('everpress-4' ); ?>
      <input type="hidden" name="ep_action" value="delete" />
      <table class="widefat">
        <thead>
          <tr>
            <th scope="col">Feed</th>
            <th scope="col">Last Item</th>
            <th scope="col">Last Refresh</th>
            <th scope="col">Remove</th>
          </tr>
        </thead>
        <?php
if(!(empty($options['ep_feeds']))) {
	foreach ($options['ep_feeds'] as $idx => $tps) {
		 	echo "<tr><td><a href=\"".$tps['share_url']."\">".$tps['share_url']."</a> [<a href=\"".$tps['feed_url']."\">RSS</a>]</td><td>".date("d M y  H:i:s", $tps['last_crawl'])."</td><td>".date("d M y  H:i:s",$tps['last_refresh_feed'])."</td><td align='center'><input name='epfeed[]' type='checkbox' value='".$idx."'></td></tr>";
	  	}
	$showRemove = true;
	} else {
		echo "<tr><td colspan='5' align='center'><strong><em>None</em></strong></td></tr>";
	}
	if ($showRemove) echo "<tr><td colspan='5' align='right'><input class=\"inputbutton\" type=\"submit\" value=\"Remove\" name=\"saving\" /></td></tr>";
 ?>
      </table>
    </form>
  </div>

<div class="gdsr">
<h3>Options</h3>
<form method="post">
	<?php if ( function_exists('wp_nonce_field') )
			wp_nonce_field('everpress-1', 'everpress-main'); ?>
<input type="hidden" name="ep_action" value="save" />
<table><tbody>
    <tr><th valign="top" scope="row">Refresh:</th>
        <td align="left">
            <table cellpadding="0" cellspacing="0" class="previewtable">
                <tr>
                    <td width="150" height="25">Period:</td>
                    <td align="left">
                    <select style="width: 180px;" name="ep_refresh_period" id="ep_refresh_period">
                        <option value="monthly"<?php echo $options["ep_refresh_period"] == 'monthly' ? ' selected="selected"' : ''; ?>>Monthly</option>
                        <option value="weekly"<?php echo $options["ep_refresh_period"] == 'weekly' ? ' selected="selected"' : ''; ?>>Weekly</option>
                        <option value="daily"<?php echo $options["ep_refresh_period"] == 'daily' ? ' selected="selected"' : ''; ?>>Daily</option>
                    </select>
                    </td>
                </tr>
                <tr>
                    <td width="150" height="25">Time:</td>
                    <td align="left">
                        <input maxlength="8" type="text" name="ep_refresh_time" id="ep_refresh_time" value="<?php echo $options["ep_refresh_time"]; ?>" style="width: 170px" /> [format: HH:MM or HH:MM AP (AM/PM)]
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    <tr><th valign="top" scope="row">Post Settings:</th>
        <td align="left">
            <table cellpadding="0" cellspacing="0" class="previewtable">
                <tr>
                    <td width="150" height="25">Author:</td>
                    <td align="left">
                    <select name="ep_post_author" id="ep_post_author">
                    <?php
                        $all_users = get_users_of_blog();
                        foreach ($all_users as $u) {
                            $selected = "";
                            if ($u->user_id == $options["ep_post_author"]) $selected = ' selected="selected"';
                            echo '<option value="'.$u->user_id.'"'.$selected.'>'.$u->display_name.'</option>';
                        }
                    ?>
                    </select>
                    </td>
                </tr>
                <tr>
                    <td width="150" height="25">Post Status:</td>
                    <td align="left">
                      <label><input type="radio" name="ep_post_status" value="draft" <?php if ($options["ep_post_status"] =="draft") echo "checked";?>> Draft </label> |   
                      <label><input type="radio" name="ep_post_status" value="publish" <?php if ($options["ep_post_status"] =="publish") echo "checked";?>> Publish</label> | 
        			  <label><input type="radio" name="ep_post_status" value="private" <?php if ($options["ep_post_status"] =="private") echo "checked";?>> Private</label> | 
                    </td>
                <tr>
                    <td width="150" height="25">Category:</td>
                    <td align="left">
                    <?php 
                        $dropdown_options = array('show_option_all' => '', 'hide_empty' => 0, 'hierarchical' => 1,
                            'show_count' => 0, 'depth' => 0, 'orderby' => 'ID', 'selected' => $options["ep_post_category"], 'name' => 'ep_post_category');
                        wp_dropdown_categories($dropdown_options);
                    ?>
                    </td>
                </tr>
                <tr>
                    <td width="150" height="25">Tags:</td>
                    <td align="left">
                    <input type="text" name="ep_post_tags" id="ep_post_tags" value="<?php echo $options["ep_post_tags"]; ?>" style="width: 450px" />
                    </td>
                </tr>
                <tr>
                    <td width="150" height="25">Comments:</td>
                    <td align="left">
                    <input type="checkbox" name="ep_post_comments" id="ep_post_comments"<?php if ($options["ep_post_comments"] == 1) echo " checked"; ?> /><label style="margin-left: 5px;" for="ep_post_comments">Allow posting of comments</label>
                    </td>
                </tr>
				<tr>
                    <td width="150" height="25">Evernote Logo:</td>
                    <td align="left">
                    <input type="checkbox" name="ep_post_evernote_logo" id="ep_post_evernote_logo"<?php if ($options["ep_post_evernote_logo"] == 1) echo " checked"; ?> /><label style="margin-left: 5px;" for="ep_post_evernote_logo">Show <img src="<?php echo RSSEVERPOST_URL; ?>evernote.gif" alt="Created with ... Evernote.com"></label>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
    <tr>
      <th valign="top" scope="row">&nbsp;</th>
      <td align="left"><span class="submit">
        <input class="inputbutton" type="submit" value="Save Options" name="saving"/>
      </span></td>
    </tr>
</tbody></table>
</form>
</div>
<div class="gdsr">
<h3>Debug</h3>
<table><tbody>
    <tr><th scope="row">Read feed:</th>
        <td align="left">
            <form method="post">
            	<?php wp_nonce_field('everpress-2' ); ?>
            <input type="hidden" name="ep_action" value="runow" />
                <input class="inputbutton" type="submit" value="Run Now" name="saving" />
            </form>
        </td>
    </tr>
    <tr><th scope="row">Reset settings:</th>
        <td align="left">
            <form method="post">
            	<?php wp_nonce_field('everpress-3' ); ?>

            <input type="hidden" name="ep_action" value="reset" />
                <input class="inputbutton" type="submit" value="Reset" name="saving" />
            </form>
        </td>
    </tr>
	<tr><th valign="top" scope="row">Diagnostics:</th>
	<td align="left">Last Refresh:<?php echo date("Y-m-d H:i:s", $options["ep_last_refresh"]); ?></td></tr>
</table>
</div>
</div>
