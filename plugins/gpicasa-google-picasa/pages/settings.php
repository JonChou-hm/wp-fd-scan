<?php
require_once(GP_PLUGIN_DIR.'/functions/function.inc.php');
require_once(GP_PLUGIN_DIR.'/classes/class.admin.php');
$admin = new GP_Admin();
if ( isset($_POST['stage']) AND 'process' == $_POST['stage'] ) {
	$admin->update_options($_POST);
	$message ="Settings saved.";
}
$settings = $admin->option_array;
?>
<div class="wrap">
	<div class="icon32 admin_settings_icon"><br></div>
	<h2><?php _e('Google Picasa', 'gpicasa') ?></h2>
	<?php
	if (isset($message) and strlen($message)) {
		echo '<div id="message" class="updated fade"><p><strong>'.$message.'</strong></p></div>';
		unset($message);
	}
	?>
	<form method="post" action="">
		<input type="hidden" name="stage" value="process" />
		<table width="100%" cellspacing="2" cellpadding="5" class="form-table">
                        <tr valign="baseline">
                            <th scope="row" colspan="2">
                                <h3><?php _e('User properties', 'gpicasa') ?></h3>
                            </th>
                        </tr>
                        <?php
			for ($i=1; $i<=5; $i++){
			?>
			<tr valign="baseline">
				<th scope="row"><?php _e('Picasa user name', 'gpicasa') ?> <?php print $i; ?>:</th>
				<td>
				<input type='text' class='form_element' name="user_id_<?php print $i?>" value="<?php print $settings['user_id_'.$i]?>" />
				</td>
			</tr>
			<?php
			}
			?>
                        <tr valign="baseline">
                            <th scope="row" colspan="2">
                                <h3><?php _e('Display properties', 'pe2') ?></h3>
                            </th>
                        </tr>
                        <tr valign="baseline">
                            <th scope="row"><?php _e('Picasa icon', 'gpicasa') ?>:</th>
                            <td>
                            <?php
                            foreach ($admin->icon_opts as $key=>$row) {
                                $checked = '';
                                if ($settings['picasa_icon'] == $key){
                                    $checked = 'checked="checked"';
                                }
                                print "<label>";
                                print "<input type='radio' name='picasa_icon' value='$key' $checked/>";
                                print "<img src='".GP_PLUGIN_URL."/assets/images/icon/icon_picasa$key.gif' alt='$row' title='$row'/> ";
                                print "</label>";
                            }
                            ?>
                                <span class="description">
                                    This icon marks the dialog activation link in the edit post page
                                </span>
                            </td>
			</tr>
                        <tr valign="baseline">
                            <th scope="row" colspan="2">
                                <h3><?php _e('Image properties', 'pe2') ?></h3>
                            </th>
                        </tr>
                        <tr valign="baseline">
                            <th scope="row"><?php _e('Add caption as title', 'gpicasa') ?>:</th>
                            <td>
                                <label>
                                <input type='radio' name='add_caption' value='1' <?php print$settings['add_caption']?"checked='checked'":"" ?>/>
                                Yes
                                </label>
                                <label>
                                <input type='radio' name='add_caption' value='0' <?php print$settings['add_caption']?"":"checked='checked'" ?>/>
                                No
                                </label>
                                <span class="description">
                                    Show the caption by mouse hover tip
                                </span>
                            </td>
			</tr>
			<tr valign="baseline">
				<th scope="row"><?php _e('Default photo thumbnail size', 'gpicasa') ?>:</th>
				<td>
				<select name='thumbnail_size' class='form_element'>
				<?php
				foreach($admin->image_sizes as $key => $val){
					$selected = '';
					if ($key == $settings['thumbnail_size']){
						$selected = "selected='selected'";
					}
					echo "<option value='$key' $selected>";
					echo $val;
					echo "</option>\n";
				}
				?>
				</select>
                                    <span class="description">
                                        Default photo thumnail size.
                                    </span>
				</td>
			</tr>
			<tr valign="baseline">
				<th scope="row"><?php _e('Default photo full size', 'gpicasa') ?>:</th>
				<td>
				<select name='full_size' class='form_element'>
				<?php
				foreach($admin->image_sizes as $key => $val){
					$selected = '';
					if ($key == $settings['full_size']){
						$selected = "selected='selected'";
					}
					echo "<option value='$key' $selected>";
					echo $val;
					echo "</option>\n";
				}
				?>
				</select>
                                    <span class="description">
                                        Default photo full size.
                                    </span>
				</td>
			</tr>
                        <tr valign="baseline">
				<th scope="row"><?php _e('Default lightbox library', 'gpicasa') ?>:</th>
				<td>
				<select name='lightbox' class='form_element'>
				<?php
				foreach($admin->libraries as $key => $val){
					$selected = '';
					if ($key == $settings['lightbox']){
						$selected = "selected='selected'";
					}
					echo "<option value='$key' $selected>";
					echo $val;
					echo "</option>\n";
				}
				?>
				</select>
                                    <span class="description">
                                        Default lightbox library, appear in rel attribute.
                                    </span>
				</td>
			</tr>
                        <tr valign="baseline">
                            <th scope="row"><?php _e('CSS Class', 'gpicasa') ?>:</th>
                            <td>
                                <input type='text' class='form_element' name="css_class" value="<?php print $settings['css_class']?>" />
                                    <span class="description">
                                        You can define default class for images from theme's style.css
                                    </span>
                            </td>
			</tr>
                        <tr valign="baseline">
                            <th scope="row"><?php _e('Style', 'gpicasa') ?>:</th>
                            <td>
                                <input type='text' class='form_element' name="style" value="<?php print $settings['style']?>" />
                                    <span class="description">
                                        You can hardcode some css attributes
                                    </span>
                            </td>
			</tr>
                        <tr valign="baseline">
				<th scope="row"><?php _e('Before image', 'gpicasa') ?>:</th>
				<td>
                                    <textarea name="before_image" class="form_element_textarea"><?php print $settings['before_image'];?></textarea>
                                    <span class="description">
                                        You can define text that appear before image
                                    </span>
				</td>
			</tr>
                        <tr valign="baseline">
				<th scope="row"><?php _e('After image', 'gpicasa') ?>:</th>
				<td>
                                    <textarea name="after_image" class="form_element_textarea"><?php print $settings['after_image'];?></textarea>
                                    <span class="description">
                                        You can define text that appear after image
                                    </span>
				</td>
			</tr>
                        <tr valign="baseline">
                            <th scope="row" colspan="2">
                                <h3><?php _e('Gallery properties', 'gpicasa') ?></h3>
                                <span class="description">
                                    Use for situation when you apply over the button 'Add gallery'
                                </span>
                            </th>
                        </tr>
                        <tr valign="baseline">
                            <th scope="row"><?php _e('Insert gallery title', 'gpicasa') ?>:</th>
                            <td>
                                <label>
                                <input type='radio' name='add_gallery_title' value='1' <?php print$settings['add_gallery_title']?"checked='checked'":"" ?>/>
                                Yes
                                </label>
                                <label>
                                <input type='radio' name='add_gallery_title' value='0' <?php print$settings['add_gallery_title']?"":"checked='checked'" ?>/>
                                No
                                </label>
                                <span class="description">
                                    Show the title before images from selected gallery
                                </span>
                            </td>
			</tr>
                        <tr valign="baseline">
				<th scope="row"><?php _e('Before gallery title', 'gpicasa') ?>:</th>
				<td>
                                    <textarea name="before_gallery_title" class="form_element_textarea"><?php print $settings['before_gallery_title'];?></textarea>
                                    <span class="description">
                                        You can define text that appear before gallery title
                                    </span>
				</td>
			</tr>
                        <tr valign="baseline">
				<th scope="row"><?php _e('After gallery title', 'gpicasa') ?>:</th>
				<td>
                                    <textarea name="after_gallery_title" class="form_element_textarea"><?php print $settings['after_gallery_title'];?></textarea>
                                    <span class="description">
                                        You can define text that appear after gallery title
                                    </span>
				</td>
			</tr>
                        <tr valign="baseline">
				<th scope="row"><?php _e('Before gallery', 'gpicasa') ?>:</th>
				<td>
                                    <textarea name="before_gallery" class="form_element_textarea"><?php print $settings['before_gallery'];?></textarea>
                                    <span class="description">
                                        You can define text that appear before gallery block
                                    </span>
				</td>
			</tr>
                        <tr valign="baseline">
				<th scope="row"><?php _e('After gallery', 'gpicasa') ?>:</th>
				<td>
                                    <textarea name="after_gallery" class="form_element_textarea"><?php print $settings['after_gallery'];?></textarea>
                                    <span class="description">
                                        You can define text that appear after gallery block
                                    </span>
				</td>
			</tr>
		</table>
		
		<p class="submit">
			<input type="submit" name="Submit" value="<?php _e('Save Changes', 'gpicasa') ?>" class="button-primary"/>
		</p>
	</form>
</div>