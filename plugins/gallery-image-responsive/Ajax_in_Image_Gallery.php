<?php
	add_action( 'wp_ajax_Edit_Juna_IT_Image_Gallery_Click', 'Edit_Juna_IT_Image_Gallery_Click_Callback' );
	add_action( 'wp_ajax_nopriv_Edit_Juna_IT_Image_Gallery_Click', 'Edit_Juna_IT_Image_Gallery_Click_Callback' );
	
	function Edit_Juna_IT_Image_Gallery_Click_Callback()
	{
		$Edit_gallery_id = sanitize_text_field($_POST['foobar']);
		
		global $wpdb;
		$table_name  = $wpdb->prefix . "juna_it_gallery_image_manager2";
		$table_name1 = $wpdb->prefix . "juna_it_instal_image_manager2";
		$table_name8 = $wpdb->prefix . "juna_it_instal_link_manager2";

		$Juna_IT_Gallery_title=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE id= %d", $Edit_gallery_id));

		$Juna_IT_Image_Gallery_Image_params=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name1 WHERE gallery_number= %d order by image_order_by", $Juna_IT_Gallery_title[0]->id));
		$Juna_IT_Image_Gallery_Link_params=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name8 WHERE gallery_number= %d  order by link_order_by", $Juna_IT_Gallery_title[0]->id));
		
		echo $Juna_IT_Gallery_title[0]->gallery_title . '^%^' . $Juna_IT_Gallery_title[0]->gallery_type . '^%^' . $Juna_IT_Gallery_title[0]->Juna_IT_Image_Gallery_Show_Image_Type . '^%^' . $Juna_IT_Gallery_title[0]->Juna_IT_Image_Gallery_Images_Quantity . '^%^' . count($Juna_IT_Image_Gallery_Image_params) . '^%^' . $Juna_IT_Gallery_title[0]->id . '^%^' . $Juna_IT_Image_params;
		
		for($i=0;$i<count($Juna_IT_Image_Gallery_Image_params);$i++)
		{
			$u = explode(')*^*(', $Juna_IT_Image_Gallery_Image_params[$i]->image_title);
			$y = implode('"', $u);
			$t = explode(")*&*(", $y);
			$Image_Title = implode("'", $t);
			
			$w = explode(')*^*(', $Juna_IT_Image_Gallery_Image_params[$i]->image_description);
			$s = implode('"', $w);
			$x = explode(")*&*(", $s);
			$Description_textarea = implode("'", $x);

			$Juna_IT_Image_params = $Image_Title . '$#$' . $Description_textarea . '$#$' . $Juna_IT_Image_Gallery_Image_params[$i]->image_url . '$#$' . $Juna_IT_Image_Gallery_Link_params[$i]->Link_URL . '$#$' . $Juna_IT_Image_Gallery_Link_params[$i]->image_ONT .')*(';
			echo $Juna_IT_Image_params;
		}
		die();
	}
	
	add_action( 'wp_ajax_Delete_Juna_IT_Image_Gallery_Click', 'Delete_Juna_IT_Image_Gallery_Click_Callback' );
	add_action( 'wp_ajax_nopriv_Delete_Juna_IT_Image_Gallery_Click', 'Delete_Juna_IT_Image_Gallery_Click_Callback' );

	function Delete_Juna_IT_Image_Gallery_Click_Callback()
	{
		$Delete_gallery_id = sanitize_text_field($_POST['foobar']);
		
		global $wpdb;
		$table_name  = $wpdb->prefix . "juna_it_gallery_image_manager2";
		$table_name1 = $wpdb->prefix . "juna_it_instal_image_manager2";

		$wpdb->query($wpdb->prepare("DELETE FROM $table_name WHERE id= %d", $Delete_gallery_id));
		$wpdb->query($wpdb->prepare("DELETE FROM $table_name1 WHERE gallery_number= %d", $Delete_gallery_id));

		die();
	}
	
	
	add_action( 'wp_ajax_Search_Juna_IT_Image_Gallery_Click', 'Search_Juna_IT_Image_Gallery_Click_Callback' );
	add_action( 'wp_ajax_nopriv_Search_Juna_IT_Image_Gallery_Click', 'Search_Juna_IT_Image_Gallery_Click_Callback' );

	function Search_Juna_IT_Image_Gallery_Click_Callback()
	{
		$Search_Juna_IT_Image_Gallery = strtolower(sanitize_text_field($_POST['foobar']));
		global $wpdb;		

		$table_name  = $wpdb->prefix . "juna_it_gallery_image_manager2";
		$table_name1 = $wpdb->prefix . "juna_it_instal_image_manager2";

		$Searched_Juna_IT_Gallery=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE id > %d",0));

		for($i=0;$i<count($Searched_Juna_IT_Gallery);$i++)
		{
			for($j=1;$j<strlen($Searched_Juna_IT_Gallery[$i]->gallery_title);$j++)
			{
				if($Search_Juna_IT_Image_Gallery==substr(strtolower($Searched_Juna_IT_Gallery[$i]->gallery_title),0,$j))
				{
					$Quantity_Gallery_Images=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name1 WHERE gallery_number=%d",$Searched_Juna_IT_Gallery[$i]->id));
					echo $Searched_Juna_IT_Gallery[$i]->id . ')&*&(' . $Searched_Juna_IT_Gallery[$i]->gallery_title . ')&*&('. $Searched_Juna_IT_Gallery[$i]->gallery_type . ')&*&('. count($Quantity_Gallery_Images) . ')*^*(';
				}
				else
				{
					echo "";
				}
			}
		}
		die();
	}
	
	
	
	
?>