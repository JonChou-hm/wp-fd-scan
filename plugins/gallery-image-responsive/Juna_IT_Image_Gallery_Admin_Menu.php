<?php
	if(!current_user_can('manage_options'))
	{
		die('Access Denied');
	}
	global $wpdb;
	wp_enqueue_media();
	wp_enqueue_script( 'custom-header' );
	add_filter( 'upload_size_limit', 'PBP_increase_upload' );
	function PBP_increase_upload(  )
	{
	 	return 100048576;
	}
	$table_name  = $wpdb->prefix . "juna_it_gallery_image_manager2";
	$table_name1 = $wpdb->prefix . "juna_it_instal_image_manager2";
	$table_name8 = $wpdb->prefix . "juna_it_instal_link_manager2";
	$table_name10 = $wpdb->prefix . "juna_it_im_effectss_data";
	
	if(isset($_POST['Add_new_Image_Gallery_Save_button']))
	{
		$image_title_text_field=sanitize_text_field($_POST['image_title_text_field']);
		Juna_IT_Image_Gallery_Delete_Gallery($image_title_text_field);
		$Juna_IT_Image_Gallery_Type=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Type']);
		$Juna_IT_Image_Gallery_Show_Image_Type=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Show_Image_Type']);
		$Juna_IT_Image_Gallery_Images_Quantity=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Images_Quantity']);
		$wpdb->query($wpdb->prepare("INSERT INTO $table_name (id, gallery_title, gallery_type, Juna_IT_Image_Gallery_Show_Image_Type, Juna_IT_Image_Gallery_Images_Quantity) VALUES (%d, %s, %s, %s, %d)", '', $image_title_text_field, $Juna_IT_Image_Gallery_Type, $Juna_IT_Image_Gallery_Show_Image_Type, $Juna_IT_Image_Gallery_Images_Quantity));
		$Gallery_number=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE gallery_title=%s ", $image_title_text_field));
		$Juna_IT_Image_Gallery_Images_id=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Images_id']);
		$Juna_IT_Image_Gallery_Images_id_split=explode(',',$Juna_IT_Image_Gallery_Images_id);
		for($i=0;$i<=count($Juna_IT_Image_Gallery_Images_id_split);$i++)
		{
			if($Juna_IT_Image_Gallery_Images_id_split[$i]!=0)
			{
				$Image_title=sanitize_text_field($_POST['Image_title_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$image_description_textarea = sanitize_text_field($_POST['image_description_textarea_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$Image_url=sanitize_text_field($_POST['Image_url_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);				
				$Juna_IT_Image_Gallery_order_id=sanitize_text_field($_POST['Juna_IT_Image_Gallery_order_id_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);			
				$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', $Image_title, $image_description_textarea, $Image_url, $Gallery_number[0]->id,$Juna_IT_Image_Gallery_order_id));
				
				$Link_URL=sanitize_text_field($_POST['input_Link_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$nTabAnswer=sanitize_text_field($_POST['nTabAnswer_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$Juna_IT_Link_Gallery_order_id=sanitize_text_field($_POST['Juna_IT_Link_Gallery_order_id_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$wpdb->query($wpdb->prepare("INSERT INTO $table_name8 (id, Link_URL, image_ONT, gallery_number, link_order_by) VALUES (%d, %s, %s, %d, %d)", '', $Link_URL, $nTabAnswer, $Gallery_number[0]->id, $Juna_IT_Link_Gallery_order_id));
			}			
		}
	}
	else if(isset($_POST['Add_new_Image_Gallery_Update_button']))
	{
		$Juna_IT_Image_Gallery_Hidden_Id_Gallery=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Hidden_Id_Gallery']);
		$image_title_text_field=sanitize_text_field($_POST['image_title_text_field']);

		$Juna_IT_Image_Gallery_Type=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Type']);
		$Juna_IT_Image_Gallery_Show_Image_Type=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Show_Image_Type']);
		$Juna_IT_Image_Gallery_Images_Quantity=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Images_Quantity']);
		
		Juna_IT_Image_Gallery_Delete_Gallery($image_title_text_field);

		$wpdb->replace( $table_name, array('id' => $Juna_IT_Image_Gallery_Hidden_Id_Gallery,
			'gallery_title' => $image_title_text_field,
			'gallery_type' => $Juna_IT_Image_Gallery_Type,
			'Juna_IT_Image_Gallery_Show_Image_Type' => $Juna_IT_Image_Gallery_Show_Image_Type,
			'Juna_IT_Image_Gallery_Images_Quantity' => $Juna_IT_Image_Gallery_Images_Quantity,), 
		array('%d', '%s', '%s', '%s', '%d',));
		$Juna_IT_Image_Gallery_Images_id=sanitize_text_field($_POST['Juna_IT_Image_Gallery_Images_id']);
		$Juna_IT_Image_Gallery_Images_id_split=explode(',',$Juna_IT_Image_Gallery_Images_id);
		for($i=0;$i<=count($Juna_IT_Image_Gallery_Images_id_split);$i++)
		{
			if($Juna_IT_Image_Gallery_Images_id_split[$i]!=0)
			{
				$Image_title=sanitize_text_field($_POST['Image_title_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$image_description_textarea = sanitize_text_field($_POST['image_description_textarea_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$Image_url=sanitize_text_field($_POST['Image_url_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);				
				$Juna_IT_Image_Gallery_order_id=sanitize_text_field($_POST['Juna_IT_Image_Gallery_order_id_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);		
				$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', $Image_title, $image_description_textarea, $Image_url, $Juna_IT_Image_Gallery_Hidden_Id_Gallery, $Juna_IT_Image_Gallery_order_id));
				
				$Link_URL=sanitize_text_field($_POST['input_Link_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$nTabAnswer=sanitize_text_field($_POST['nTabAnswer_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$Juna_IT_Link_Gallery_order_id=sanitize_text_field($_POST['Juna_IT_Link_Gallery_order_id_'.$Juna_IT_Image_Gallery_Images_id_split[$i]]);
				$wpdb->query($wpdb->prepare("INSERT INTO $table_name8 (id, Link_URL, image_ONT, gallery_number, link_order_by) VALUES (%d, %s, %s, %d, %d)", '', $Link_URL, $nTabAnswer, $Juna_IT_Image_Gallery_Hidden_Id_Gallery, $Juna_IT_Link_Gallery_order_id));
			}			
		}
	}
	$Gallery_title_table=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE id > %d",0));
	$Gallery_effects=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE id > %d",0));
?>
<div id='modal'>
	<div id='modal_content'>
		<div id='modal_content_absolute'>
			<div id='modal_content_header'>
				Add Image
			</div>
			<div id='image_content'>
				<label class='label'>
					Title:
				</label>
				<input type='text'  class='img_title_title' /><br />
				<label class='label'>
					Title Description:
				</label>
				<textarea class='img_description'>
					
				</textarea><br />
				<label class='label'>
					Link:
				</label>
				<input type='text'  class='img_link' /><br />
				<label style='display:none;' class='label'>
					New Tab:
				</label>
				<i style='display:none;' class='NewTabYes junaiticons-style junaiticons-check' onclick='NewTabYON("_blank")'></i>
				<i style='display:none;'  class='NewTabNo junaiticons-style junaiticons-remove' onclick='NewTabYON("")'></i>
				<input type='text' style='display:none;' class='YesNoAnswer' value='' />
			</div>
			<hr />
				<div id='upl'>
					<div id="wp-content-media-buttons" class="wp-media-buttons" >													
						<a href="#" class="button insert-media add_media" data-editor="input_file_111" title="Add Media" id="" onclick="Juna_IT_Image_Gallery_Uploaded_Image()">
							<span class="wp-media-buttons-icon"></span>Add Media
						</a><br /><br />
						<input type="hidden" class="input_file"  id="input_file_111">	
						<input type='hidden' name="input_file_1" id="input_file_211">
						<input type='text' class='upload_img' readonly />
					</div>
				</div>
			<hr />
			<div id='saveCansel'>
				<input type='button' class='cansel_but' value='Cancel' onclick='cansel_modal()' />
				<input type='button' class='save_but' value='Save' onclick='add_img_clicked()' />
			</div>
		</div>
	</div>
</div>

<div id='bigCont'>
	<div class='Juna_IT_Image_Gallery_Content'>
		<a href="<?php echo plugins_url('/Images/logo-white.png',__FILE__);?>" target="_blank"<abbr title="Click to Visit"><img src="<?php echo plugins_url('/Images/logo-white.png',__FILE__);?>" class="Juna_IT_Logo_Orange_Image_Gallery"></a>
			<br><br>
		<span class="Image_Title_Span">Name:</span> 
		<input type="text"   class="image_search_text_field" id="image_search_text_field"   onclick='Search_Button_Clicked()' placeholder="Search">
		<input type="button" class="Reset_but"      value="Reset"   onclick='Reset_Button_Clicked()'                       >
		<span class="searched_image_gallery_does_not_exist" id="searched_image_gallery_does_not_exist"></span>
		<input type="button" class="Add_Image_button" id='Add_Image1' value="Add New Gallery" onclick="Add_Image_Button_Clicked()"                >
	</div>
	<div class="JIT_IGallery_Short_Div">
		<table class="JIT_IGallery_Short_Table">
			<tr>
				<td>Shortcode</td>
				<td>Copy & paste the shortcode directly into any WordPress post or page.</td>
				<td><?php echo 'Example:  [Juna_Image_Gallery id="1"]';?></td>
			</tr>
			<tr>
				<td>Templete Include</td>
				<td>Copy & paste this code into a template file to include the slideshow within your theme.</td>
				<td><input type="text" value='<?php echo 'Example:   <?php echo do_shortcode("[Juna_Image_Gallery id="1"]");?>';?>' style="width:100%;background-color:#0073aa;color:#ffffff;border:none;text-align: center" readonly></td>
			</tr>
		</table>
	</div>
	<table class = 'Image_Main_Table'>
		<tr class="first_row">
			<td class='image_main_id_item'><B><I>No</I></B></td>
			<td class='image_main_title_item'><B><I>Gallery Title</I></B></td>
			<td class='image_main_quantity_item'><B><I>Quantity</I></B></td>
			<td class='image_main_type_item'><B><I>Type</I></B></td>
			<td class='image_main_views_item'><B><I>Shortcode</I></B></td>
			<td class='image_main_actions_item'><B><I>Actions</I></B></td>
		</tr>
	</table>
	<table class = 'Images_Table'>
		<?php for($i=0;$i<count($Gallery_title_table);$i++) {
			$Quantity_Image_table=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name1 WHERE gallery_number=(SELECT id FROM $table_name WHERE gallery_title= %s) ", $Gallery_title_table[$i]->gallery_title ));
		?>
		<tr>
			<td class='image_id_item'><B><I><?php echo $i+1 ;?></I></B></td>
			<td class='image_title_item'><B><I><?php echo $Gallery_title_table[$i]->gallery_title ; ?></I></B></td>
			<td class='image_quantity_item'><B><I><?php echo count($Quantity_Image_table); ?></I></B></td>
			<td class='image_type_item'><B><I><?php echo $Gallery_title_table[$i]->gallery_type; ?></I></B></td>
			<td class='image_views_item'><B><I title ='Copy & paste the shortcode directly into any WordPress post or page.'><?php echo '[Juna_Image_Gallery id="'.$Gallery_title_table[$i]->id.'"]' ; ?></I></B></td>
			<td class='image_edit_item' onclick='Edit_Image_Gallery(<?php echo $Gallery_title_table[$i]->id ; ?>)' ><B><I>Edit</I></B></td>
			<td class='image_delete_item' onclick='Delete_Image_Gallery(<?php echo $Gallery_title_table[$i]->id ; ?>)'  ><B><I>Delete</I></B></td>
		</tr>
		<?php } ?>
	</table>
	<table class = 'Images_Table1' style='display:none;'></table>
</div>
<form method="POST" enctype="multipart/form-data">
	<div id = 'bigCont2'>
		<div class='Juna_IT_Image_Gallery_Content'>
			<a href="http://juna-it.com" target="_blank"<abbr title="Click to Visit"><img style='width:120px;height:70px;' src="<?php echo plugins_url('/Images/logo-white.png',__FILE__);?>"></a>
				<br><br>
			<span class="Image_Title_Span">Gallery Name:</span> 
			<input type="text"   class="image_title_text_field" id="image_title_text_field" name='image_title_text_field'                    required>
			<input type="submit" class="Add_new_Image_Gallery_Cansel_button" id='update_but'    value="Cancel" name="" onclick="Add_new_Image_Gallery_Cancel_button_clicked()">
			<input type="submit" class="Add_new_Image_Gallery_Save_button"  id='save_but'     value="Save"   name="Add_new_Image_Gallery_Save_button">
			<input type="submit" class="Add_new_Image_Gallery_Update_button"    value="Update" name="Add_new_Image_Gallery_Update_button">
			<input type="hidden" id="count_div_image" value="0" name="count_div_image">
			<input type="hidden" id="Juna_IT_Image_Gallery_Images_id" value="" name="Juna_IT_Image_Gallery_Images_id">
			<input type="hidden" id="Juna_IT_Image_Gallery_Hidden_Id_Gallery"   name="Juna_IT_Image_Gallery_Hidden_Id_Gallery">
			<input type="hidden" id="Juna_IT_Image_Gallery_Hidden_Image_Src" value="<?php echo plugins_url('Images/',__FILE__);?>">
		</div>
		<div class="Juna_IT_Image_Gallery_Sub1_Page3">
			<table class="Juna_IT_Image_Gallery_Sub1_Page3_Table">
				<tr>
					<td>Gallery Type:</td>
					<td>Displaying Content:</td>
					<td>Image Per Page:</td>
				</tr>
				<tr>
					<td>
						<select name="Juna_IT_Image_Gallery_Type" id="Juna_IT_Image_Gallery_Type"                           >
							<?php for($i=0;$i<count($Gallery_effects);$i++){?>
								<option value="<?php echo $Gallery_effects[$i]->effect_name;?>"><?php echo $Gallery_effects[$i]->effect_name;?></option>
							<?php }?>
						</select>
					</td>
					<td>
						<select name="Juna_IT_Image_Gallery_Show_Image_Type" id="Juna_IT_Image_Gallery_Show_Image_Type"                                    >
							<option value="Pageination" selected>Pageination</option>
							<option value="Load More">Load More</option>
							<option value="Show All">Show All</option>
						</select>
					</td>
					<td>
						<input type="text" name="Juna_IT_Image_Gallery_Images_Quantity" id="Juna_IT_Image_Gallery_Images_Quantity" value="1">
					</td>
				</tr>
			</table>			
		</div>
		<div id='add_image_gallery'>
			<div id='add_icon' onclick='Add_img()'>
				<div id='add'>
					<div class='back'>
						<span>+</span>
					</div>
					<div class='front'>
						<span>+</span>
					</div>
				</div><br />
				<a href='#' class='info'>
					Add New Image
				</a>
			</div>
		</div>
		<div id="Add_New_Image_Gallery" class="Add_New_Image_Gallery">
			<ul id="Juna_IT_Image_Gallery_Ul">
			</ul>
		</div>
	</div>
</form>
<?php
	function Juna_IT_Image_Gallery_Delete_Gallery($gallery_title)
	{
		global $wpdb;
		$table_name  = $wpdb->prefix . "juna_it_gallery_image_manager2";
		$table_name1 = $wpdb->prefix . "juna_it_instal_image_manager2";
		$table_name8 = $wpdb->prefix . "juna_it_instal_link_manager2";
		$Juna_IT_Image_Gallery_Delete_Count=$wpdb->get_var($wpdb->prepare("SELECT count(*) FROM $table_name WHERE gallery_title= %s", $gallery_title));
		$Juna_IT_Image_Gallery_Delete_id=$wpdb->get_var($wpdb->prepare("SELECT id FROM $table_name WHERE gallery_title= %s limit 1", $gallery_title));
		if($Juna_IT_Image_Gallery_Delete_Count!=0)
		{
			$wpdb->query($wpdb->prepare("DELETE FROM $table_name WHERE gallery_title= %s", $gallery_title));
			$results=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name1 WHERE gallery_number= %d", $Juna_IT_Image_Gallery_Delete_id));
			$results2=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name8 WHERE gallery_number= %d", $Juna_IT_Image_Gallery_Delete_id));
			for($i=0;$i<count($results);$i++)
			{		
				$wpdb->query($wpdb->prepare("DELETE FROM $table_name1 WHERE id= %d", $results[$i]->id));
			}
			for($i=0;$i<count($results2);$i++)
			{		
				$wpdb->query($wpdb->prepare("DELETE FROM $table_name8 WHERE id= %d", $results2[$i]->id));
			}
		}
		else
		{
			return;
		}
	}
?>	