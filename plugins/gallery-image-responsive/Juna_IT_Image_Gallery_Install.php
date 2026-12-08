<?php
	global $wpdb;
	$table_name  = $wpdb->prefix . "juna_it_gallery_image_manager2";
	$table_name1 = $wpdb->prefix . "juna_it_instal_image_manager2";
	$table_name8 = $wpdb->prefix . "juna_it_instal_link_manager2";
	$table_name10 = $wpdb->prefix . "juna_it_im_effectss_data";
	$table_name2 = $wpdb->prefix . "juna_it_im_effectss_1";
	$table_name4 = $wpdb->prefix . "juna_it_im_effectss_2";
	$table_name5 = $wpdb->prefix . "juna_it_im_effectss_3";
	$table_name6 = $wpdb->prefix . "juna_it_im_effectss_4";
	$table_name7 = $wpdb->prefix . "juna_it_im_effectss_5";
	$table_name9 = $wpdb->prefix . "juna_it_im_effectss_6";
	$table_name3 = $wpdb->prefix . "juna_it_image_font_family";
	
	
	if( $wpdb->get_var("SHOW TABLES LIKE '$table_name'" ) != $table_name )
	{
		$sql='CREATE TABLE IF NOT EXISTS ' .$table_name.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			gallery_title VARCHAR(255) NOT NULL,
			gallery_type VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Show_Image_Type VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Images_Quantity INTEGER(10) NOT NULL,
			PRIMARY KEY (id))';

		$sql1='CREATE TABLE IF NOT EXISTS ' .$table_name1.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			image_title VARCHAR(255) NOT NULL,
			image_description LONGTEXT NOT NULL,
			image_url VARCHAR(255) NOT NULL,
			gallery_number INTEGER(10) NOT NULL,
			image_order_by INTEGER(10) NOT NULL,
			PRIMARY KEY (id))';
			
		$sql8='CREATE TABLE IF NOT EXISTS ' .$table_name8.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Link_URL VARCHAR(255) NOT NULL,
			image_ONT VARCHAR(255) NOT NULL,
			gallery_number INTEGER(10) NOT NULL,
			link_order_by INTEGER(10) NOT NULL,
			PRIMARY KEY (id))';
			
		$sql10 = 'CREATE TABLE IF NOT EXISTS ' .$table_name10 . '(
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			effect_name VARCHAR(255) NOT NULL, 
			effect_type VARCHAR(255) NOT NULL,
			PRIMARY KEY (id))';

		$sql2='CREATE TABLE IF NOT EXISTS ' .$table_name2.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Juna_IT_Image_Gallery_Image_Title_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Title_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Title_Color VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Show VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Color VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_First_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Width VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Place_Between_Images VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Hover_Background_Color VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Hover_Background_Color_Opacity VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Slider_Autoplay VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Slider_Change_Speed INTEGER(10) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Slider_Pause_Time INTEGER(10) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Slider_Effect VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Size VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Color VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Choose_Buttons_Type VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Height VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Width VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Popup_Height VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_TN_Id VARCHAR(255) NOT NULL,
			PRIMARY KEY (id))';
			
		$sql4='CREATE TABLE IF NOT EXISTS ' .$table_name4.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Juna_IT_Image_Gallery_Font_Size_Image_Title_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Title_Font_Family_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Title_Color_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Show_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Color_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Bg_Color_Show_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Bg_Color_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Font_Size_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_First_Font_Size_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Description_Font_Family_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Height_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Place_Between_Images_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Border_Radius_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Border_Color_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Border_Width_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Hover_Background_Color_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Hover_Bg_Color_Op_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Icon_Size_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Image_Icon_Color1_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_TN_Id VARCHAR(255) NOT NULL,
			PRIMARY KEY (id))';
			
		$sql5='CREATE TABLE IF NOT EXISTS ' .$table_name5.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Juna_IT_Par_Slider_Im_Title_Show VARCHAR(255) NOT NULL, 
			Juna_IT_Par_Slider_Im_Title_Font_Size VARCHAR(255) NOT NULL, 
			Juna_IT_Par_Slider_Im_Title_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Title_Text_Color VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_Show_Text VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_Text_Color VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_Show_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_Bg_Color_Opacity VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_First_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Desc_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Big_Im_Height VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Big_Im_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Big_Im_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Small_Im_Height VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Small_Im_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Small_Im_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Small_Im_Border_Color VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Small_Im_Transparensy VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Small_Im_Effect_Speed VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Slider_Effect_Speed VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Bg_Color_Show VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Box_Shadow_Width VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Box_Shadow_Color VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Icon_Type VARCHAR(255) NOT NULL,
			Juna_IT_Par_Slider_Im_Slider_Loading_Type VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_TN_Id VARCHAR(255) NOT NULL,
			PRIMARY KEY (id))';	
			
		$sql6 = 'CREATE TABLE IF NOT EXISTS ' .$table_name6 . '(
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Juna_IT_IG_Polaroids_Title_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Title_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Title_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Desc_Show VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Desc_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Desc_First_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Desc_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Desc_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Desc_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Image_Width VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Image_Background VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Big_Image_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Image_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Image_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Image_Border_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Image_Box_Shadow VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Image_Box_Shadow_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Slider_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Slider_Bg_Image VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Slider_Bg_Color_Show VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Slider_Bg_Image_Show VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Slider_Height VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Slider_Box_Shadow VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Slider_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Radius_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Radius_Bg_Color2 VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Radius_Border_radius VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Radius_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Radius_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Frame_Widthh VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Frame_Height VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Bg_Color_Op VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Effect_Speed VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Slider_Autoplay_Show VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Slider_Effect_Type VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Slider_Effect_Speed VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Slider_Effect_Pause_Time VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Width VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Border_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Popup_Image_Box_Shadow VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Icon_Color VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Icon_Size VARCHAR(255) NOT NULL,
			Juna_IT_IG_Polaroids_Icon_Type VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_TN_Id VARCHAR(255) NOT NULL,
			PRIMARY KEY  (id) )';
			
		$sql7='CREATE TABLE IF NOT EXISTS ' .$table_name7.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Juna_IT_Lightbox_Title_Show VARCHAR(255) NOT NULL, 
			Juna_IT_Lightbox_Title_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_Lightbox_Title_Bg_Opacity VARCHAR(255) NOT NULL,
			Juna_IT_Lightbox_Title_Text_Color VARCHAR(255) NOT NULL,
			Juna_IT_Lightbox_Title_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_Lightbox_Title_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Lightbox_Title_Text_Align VARCHAR(255) NOT NULL,
			Juna_IT_Lightbox_Pop_Icon_Show VARCHAR(255) NOT NULL,
			Juna_IT_Lightbox_Pop_Icon_Font_Size VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Icon_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Icon_Bg_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Icon_Radius VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Icon_Border_Width VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Icon_Border_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Link_Show VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Link_Icon_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Link_Icon_Bg_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Link_Icon_Border_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Width VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Height VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Tiles_Type VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Radius VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Border_Width VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Border_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Box_Shadow VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Box_Shadow_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Place_Between_Imgs VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Place_Between_Imgs_Mobile VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Theme_Gallery_Padding VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Popup_Image_Bg_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Popup_Image_Width VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Popup_Image_Title_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Popup_Image_Title_Font_Size VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Popup_Image_Title_Font_Family VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Popup_Image_Title_Text_Align VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Slider_Option_Icons_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Slider_Effect_Pause_Time VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Slider_Icons_Size VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Slider_Icons_Type VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Icon_Type VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Icons_Show_Bg_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Icons_Show_Border_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Hover_Div_Bg_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Hover_Div_Bg_Color_Op VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Image_Hover_Zoom_Op VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Image_Border_Width VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Pop_Image_Border_Color VARCHAR(255) NOT NULL,
			Juna_It_Lightbox_Link_Open_New_Tab VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_TN_Id VARCHAR(255) NOT NULL,
			PRIMARY KEY (id))';		

		$sql9='CREATE TABLE IF NOT EXISTS ' .$table_name9.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Juna_IT_Wall_Content_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Content_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Content_Border_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Content_Border_Style VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Content_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Content_Box_Shadow VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Height VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Border_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Border_Style VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Border_Radius VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Box_Shadow VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Box_Shadow_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Bg_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Transparency VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Zoom_Text VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Anim_Speed VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Image_Anim_Speed VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Desc_Image_Height VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Title_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Title_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Title_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Title_Text_Shadow VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Desc_Show VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Desc_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Desc_First_Font_Size VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Desc_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Desc_Font_Family VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Image_Border_Width VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Image_Border_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Image_Border_Style VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Image_Box_Shadow VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Popup_Image_Box_Shadow_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Icon_Size VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Icon_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Icon_Type VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Big_Icon_Size VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Big_Icon_Color VARCHAR(255) NOT NULL,
			Juna_IT_Wall_Big_Icon_Type VARCHAR(255) NOT NULL,
			Juna_IT_Image_Gallery_TN_Id VARCHAR(255) NOT NULL,
			PRIMARY KEY (id))';	
			
		$sql3='CREATE TABLE IF NOT EXISTS ' .$table_name3.' (
			id INTEGER(10) UNSIGNED AUTO_INCREMENT,
			Font_family VARCHAR(255) NOT NULL,
			PRIMARY KEY (id))';	
		
		require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
		dbDelta($sql);
		dbDelta($sql1);
		dbDelta($sql2);
		dbDelta($sql3);
		dbDelta($sql4);
		dbDelta($sql5);
		dbDelta($sql6);
		dbDelta($sql7);
		dbDelta($sql8);
		dbDelta($sql9);
		dbDelta($sql10);
		DefaultData();
	}
	 function DefaultData()
	 {
	 	global $wpdb;
	 	$table_name  = $wpdb->prefix . "juna_it_gallery_image_manager2";
		$table_name1 = $wpdb->prefix . "juna_it_instal_image_manager2";
		$table_name8 = $wpdb->prefix . "juna_it_instal_link_manager2";
		$table_name10 = $wpdb->prefix . "juna_it_im_effectss_data";
		$table_name2 = $wpdb->prefix . "juna_it_im_effectss_1";
		$table_name4 = $wpdb->prefix . "juna_it_im_effectss_2";
		$table_name5 = $wpdb->prefix . "juna_it_im_effectss_3";
		$table_name6 = $wpdb->prefix . "juna_it_im_effectss_4";
		$table_name7 = $wpdb->prefix . "juna_it_im_effectss_5";
		$table_name9 = $wpdb->prefix . "juna_it_im_effectss_6";
		$table_name3 = $wpdb->prefix . "juna_it_image_font_family";
		
	 	$family = array('Abadi MT Condensed Light','Aharoni','Aldhabi','Andalus','Angsana New',' AngsanaUPC','Aparajita','Arabic Typesetting','Arial','Arial Black',
	 		'Batang','BatangChe','Browallia New','BrowalliaUPC','Calibri','Calibri Light','Calisto MT','Cambria','Candara','Century Gothic','Comic Sans MS','Consolas',
	 		'Constantia','Copperplate Gothic','Copperplate Gothic Light','Corbel','Cordia New','CordiaUPC','Courier New','DaunPenh','David','DFKai-SB','DilleniaUPC',
			'DokChampa','Dotum','DotumChe','Ebrima','Estrangelo Edessa','EucrosiaUPC','Euphemia','FangSong','Franklin Gothic Medium','FrankRuehl','FreesiaUPC','Gabriola',
	 		'Gadugi','Gautami','Georgia','Gisha','Gulim','GulimChe','Gungsuh','GungsuhChe','Impact','IrisUPC','Iskoola Pota','JasmineUPC','KaiTi','Kalinga','Kartika',
	 		'Khmer UI','KodchiangUPC','Kokila','Lao UI','Latha','Leelawadee','Levenim MT','LilyUPC','Lucida Console','Lucida Handwriting Italic','Lucida Sans Unicode',
	 		'Malgun Gothic','Mangal','Manny ITC','Marlett','Meiryo','Meiryo UI','Microsoft Himalaya','Microsoft JhengHei','Microsoft JhengHei UI','Microsoft New Tai Lue',
			'Microsoft PhagsPa','Microsoft Sans Serif','Microsoft Tai Le','Microsoft Uighur','Microsoft YaHei','Microsoft YaHei UI','Microsoft Yi Baiti','MingLiU_HKSCS',
	 		'MingLiU_HKSCS-ExtB','Miriam','Mongolian Baiti','MoolBoran','MS UI Gothic','MV Boli','Myanmar Text','Narkisim','Nirmala UI','News Gothic MT','NSimSun','Nyala',
	 		'Palatino Linotype','Plantagenet Cherokee','Raavi','Rod','Sakkal Majalla','Segoe Print','Segoe Script','Segoe UI Symbol','Shonar Bangla','Shruti','SimHei','SimKai',
	 		'Simplified Arabic','SimSun','SimSun-ExtB','Sylfaen','Tahoma','Times New Roman','Traditional Arabic','Trebuchet MS','Tunga','Utsaah','Vani','Vijaya');
		
	 	$Juna_IT_Image_Count_Fonts=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name3 WHERE id>%d",0));
	 	if(count($Juna_IT_Image_Count_Fonts)==0)
	 	{
	 		foreach ($family as $font_family) 
	 		{
	 			$wpdb->query($wpdb->prepare("INSERT INTO $table_name3 (id, Font_family) VALUES (%d, %s)", '', $font_family));
	 		}
	 	}	
	 	$JIT_Image_PS=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE id>%d",0));
	 	if(count($JIT_Image_PS)==0)
	 	{
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name (id, gallery_title, gallery_type, Juna_IT_Image_Gallery_Show_Image_Type, Juna_IT_Image_Gallery_Images_Quantity) 
	 			VALUES (%d, %s, %s, %s, %d)", '', 'Image Gallery', 'Image Gallery/Content-Popup', 'Show All', 1));
	 	}
		$JIT_Image_PSP=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name1 WHERE id>%d",0));
	 	if(count($JIT_Image_PSP)==0)
	 	{
	 		$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum', 'Lorem ipsum dolor sit amet, elementum vitae in blandit tempus, netus scelerisque at nullam semper, maecenas sollicitudin tortor dolor nunc, mollit mi condimentum vestibulum, nibh cras viverra. Luctus porttitor condimentum in enim leo pellentesque, mi facilisis turpis odio in tellus aliquam, urna gravida in ipsum natoque quis, egestas id ligula vulputate nascetur turpis, ipsum faucibus aliquam nunc dui at faucibus.', plugins_url('/Images/Demo Images/demo-1.jpg',__FILE__), 1, 1));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 2', 'Lorem ipsum dolor sit amet, elementum vitae in blandit tempus, netus scelerisque at nullam semper, maecenas sollicitudin tortor dolor nunc, mollit mi condimentum vestibulum, nibh cras viverra. Luctus porttitor condimentum in enim leo pellentesque, mi facilisis turpis odio in tellus aliquam, urna gravida in ipsum natoque quis, egestas id ligula vulputate nascetur turpis, ipsum faucibus aliquam nunc dui at faucibus.',plugins_url('/Images/Demo Images/demo-2.jpg',__FILE__), 1, 2));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 3', 'Lorem Ipsum is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industrys standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book. It has survived not only five centuries, but also the leap into electronic typesetting, remaining essentially unchanged. It was popularised in the 1960s with the release of Letraset sheets containing Lorem Ipsum passages, and more recently with desktop publishing software like Aldus PageMaker including versions of Lorem Ipsum.', plugins_url('/Images/Demo Images/demo-3.jpg',__FILE__), 1, 3));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 13', 'There are many variations of passages of Lorem Ipsum available, but the majority have suffered alteration in some form, by injected humour, or randomised words which dont anything embarrassing hidden in the middle of text.', plugins_url('/Images/Demo Images/demo-4.jpg',__FILE__), 1, 4));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 4', 'Lorem Ipsum is simply dummy text of the printing and typesetting industry. Lorem Ipsum has been the industrys standard dummy text ever since the 1500s, when an unknown printer took a galley of type and scrambled it to make a type specimen book. It has survived not only five centuries, but also the leap into electronic typesetting, remaining essentially unchanged. It was popularised in the 1960s with the release of Letraset sheets containing Lorem Ipsum passages, and more recently with desktop publishing software like Aldus PageMaker including versions of Lorem Ipsum.', plugins_url('/Images/Demo Images/demo-5.jpg',__FILE__), 1, 5));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 6', 'It is a long established fact that a reader will be distracted by the readable content of a page when looking at its layout. The point of using Lorem Ipsum is that it has a more-or-less normal distribution of letters, as opposed to using , making it look like readable English.', plugins_url('/Images/Demo Images/demo-6.jpg',__FILE__), 1, 6));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 8', 'Contrary to popular belief, Lorem Ipsum is not simply random text. It has roots in a piece of classical Latin literature from 45 BC, making it over 2000 years old. Richard McClintock, a Latin professor at Hampden-Sydney College in Virginia, looked up one of the more obscure Latin words, consectetur, from a Lorem Ipsum passage, and going through the cites of the word in classical literature, discovered the undoubtable source.', plugins_url('/Images/Demo Images/demo-7.jpg',__FILE__), 1, 7));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 9', 'Contrary to popular belief, Lorem Ipsum is not simply random text. It has roots in a piece of classical Latin literature from 45 BC, making it over 2000 years old. Richard McClintock, a Latin professor at Hampden-Sydney College in Virginia, looked up one of the more obscure Latin words, consectetur, from a Lorem Ipsum passage, and going through the cites of the word in classical literature, discovered the undoubtable source.', plugins_url('/Images/Demo Images/demo-8.jpg',__FILE__), 1, 8));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 10', 'Contrary to popular belief, Lorem Ipsum is not simply random text. It has roots in a piece of classical Latin literature from 45 BC, making it over 2000 years old. Richard McClintock, a Latin professor at Hampden-Sydney College in Virginia, looked up one of the more obscure Latin words, consectetur, from a Lorem Ipsum passage, and going through the cites of the word in classical literature, discovered the undoubtable source.', plugins_url('/Images/Demo Images/demo-9.jpg',__FILE__), 1, 9));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 12', 'There are many variations of passages of Lorem Ipsum available, but the majority have suffered alteration in some form, by injected humour, or randomised words which dont anything embarrassing hidden in the middle of text.', plugins_url('/Images/Demo Images/demo-10.jpg',__FILE__), 1, 10));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name1 (id, image_title, image_description, image_url, gallery_number, image_order_by) VALUES (%d, %s, %s, %s, %d, %d)", '', 'Lorem Ipsum - 11', 'Lorem Ipsum comes from sections 1.10.32 and 1.10.33 of, comes from a line in section 1.10.32.', plugins_url('/Images/Demo Images/demo-11.jpg',__FILE__), 1, 11));
		}

		$Juna_IT_IGallery_Count_IGE=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE id>%d",0));	
		if(count($Juna_IT_IGallery_Count_IGE)==0)
		{
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name10 (id, effect_name, effect_type) VALUES (%d, %s, %s)", '', 'Image Gallery/Content-Popup', 'Image Gallery/Content-Popup'));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name10 (id, effect_name, effect_type) VALUES (%d, %s, %s)", '', 'Image Gallery/Custom Layout', 'Image Gallery/Custom Layout'));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name10 (id, effect_name, effect_type) VALUES (%d, %s, %s)", '', 'Image Gallery/Parallax Slider', 'Image Gallery/Parallax Slider'));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name10 (id, effect_name, effect_type) VALUES (%d, %s, %s)", '', 'Image Gallery/Polaroids Slider', 'Image Gallery/Polaroids Slider'));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name10 (id, effect_name, effect_type) VALUES (%d, %s, %s)", '', 'Image Gallery/Justified', 'Image Gallery/Justified'));
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name10 (id, effect_name, effect_type) VALUES (%d, %s, %s)", '', 'Image Gallery/Image Wall', 'Image Gallery/Image Wall'));
		}
		
	 	$JIT_Image_PSE=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name2 WHERE id>%d",0));
	 	if(count($JIT_Image_PSE)==0)
	 	{
			$Juna_IT_IGallery_EN=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE effect_name=%s", 'Image Gallery/Content-Popup'));
			
	 		$wpdb->query($wpdb->prepare("INSERT INTO $table_name2 (id, Juna_IT_Image_Gallery_Image_Title_Font_Size, Juna_IT_Image_Gallery_Image_Title_Font_Family, Juna_IT_Image_Gallery_Image_Title_Color, Juna_IT_Image_Gallery_Image_Description_Show, Juna_IT_Image_Gallery_Image_Description_Color, Juna_IT_Image_Gallery_Image_Description_Bg_Color, Juna_IT_Image_Gallery_Image_Description_Font_Size, Juna_IT_Image_Gallery_Image_Description_First_Font_Size, Juna_IT_Image_Gallery_Image_Description_Font_Family, Juna_IT_Image_Gallery_Image_Width, Juna_IT_Image_Gallery_Image_Place_Between_Images, Juna_IT_Image_Gallery_Image_Border_Radius, Juna_IT_Image_Gallery_Image_Hover_Background_Color,Juna_IT_Image_Gallery_Image_Hover_Background_Color_Opacity, Juna_IT_Image_Gallery_Image_Popup_Slider_Autoplay, Juna_IT_Image_Gallery_Image_Popup_Slider_Change_Speed, Juna_IT_Image_Gallery_Image_Popup_Slider_Pause_Time, Juna_IT_Image_Gallery_Image_Popup_Slider_Effect, Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Size,Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Color,Juna_IT_Image_Gallery_Choose_Buttons_Type,Juna_IT_Image_Gallery_Image_Height,Juna_IT_Image_Gallery_Image_Popup_Width,Juna_IT_Image_Gallery_Image_Popup_Height, Juna_IT_Image_Gallery_TN_Id) 
	 			VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %d, %d, %s, %s, %s, %d, %s, %s, %s, %s)", '','18','Arial','#ffffff','on','#000000','#dd8500','19','24','Gabriola','208','1','0','#dd8500','60','on','3','4','random','30','#dd8500','1','144','500','348', $Juna_IT_IGallery_EN[0]->id));	
	 	}
		$JIT_Image_PSL=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name4 WHERE id>%d",0));		
		if(count($JIT_Image_PSL)==0)
	 	{
			$Juna_IT_IGallery_EN=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE effect_name=%s", 'Image Gallery/Custom Layout'));
			
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name4 (id, Juna_IT_Image_Gallery_Font_Size_Image_Title_LayOut, Juna_IT_Image_Gallery_Image_Title_Font_Family_LayOut, Juna_IT_Image_Gallery_Image_Title_Color_LayOut, Juna_IT_Image_Gallery_Image_Description_Show_LayOut, Juna_IT_Image_Gallery_Image_Description_Color_LayOut, Juna_IT_Image_Gallery_Image_Description_Bg_Color_Show_LayOut, Juna_IT_Image_Gallery_Image_Description_Bg_Color_LayOut, Juna_IT_Image_Gallery_Image_Description_Font_Size_LayOut, Juna_IT_Image_Gallery_Image_Description_First_Font_Size_LayOut, Juna_IT_Image_Gallery_Image_Description_Font_Family_LayOut, Juna_IT_Image_Gallery_Image_Height_LayOut, Juna_IT_Image_Gallery_Image_Place_Between_Images_LayOut, Juna_IT_Image_Gallery_Image_Border_Radius_LayOut,Juna_IT_Image_Gallery_Image_Border_Color_LayOut, Juna_IT_Image_Gallery_Image_Border_Width_LayOut, Juna_IT_Image_Gallery_Image_Hover_Background_Color_LayOut, Juna_IT_Image_Gallery_Image_Hover_Bg_Color_Op_LayOut, Juna_IT_Image_Gallery_Image_Icon_Size_LayOut, Juna_IT_Image_Gallery_Image_Icon_Color1_LayOut,Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut, Juna_IT_Image_Gallery_TN_Id) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)", '', '17', 'Arial', '#ffffff', 'on', '#000000', 'on', '#dd8500', '12', '20', 'Gabriola', '130', '0', '0', '#dd8500', '3', '#dd9933', '60', '37', '#ffffff', '2', $Juna_IT_IGallery_EN[0]->id));		
		}	
		$JIT_Image_PsLider=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name5 WHERE id>%d",0));		
		if(count($JIT_Image_PsLider)==0)
	 	{
			$Juna_IT_IGallery_EN=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE effect_name=%s", 'Image Gallery/Parallax Slider'));
			
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name5 (id, Juna_IT_Par_Slider_Im_Title_Show, Juna_IT_Par_Slider_Im_Title_Font_Size, Juna_IT_Par_Slider_Im_Title_Font_Family,Juna_IT_Par_Slider_Im_Title_Text_Color,Juna_IT_Par_Slider_Im_Desc_Show_Text,Juna_IT_Par_Slider_Im_Desc_Text_Color,Juna_IT_Par_Slider_Im_Desc_Show_Bg_Color,Juna_IT_Par_Slider_Im_Desc_Bg_Color,Juna_IT_Par_Slider_Im_Desc_Bg_Color_Opacity,Juna_IT_Par_Slider_Im_Desc_Font_Size,Juna_IT_Par_Slider_Im_Desc_First_Font_Size,Juna_IT_Par_Slider_Im_Desc_Font_Family,Juna_IT_Par_Slider_Big_Im_Height,Juna_IT_Par_Slider_Big_Im_Border_Width,Juna_IT_Par_Slider_Big_Im_Border_Radius,Juna_IT_Par_Slider_Small_Im_Height,Juna_IT_Par_Slider_Small_Im_Border_Width,Juna_IT_Par_Slider_Small_Im_Border_Radius,Juna_IT_Par_Slider_Small_Im_Border_Color,Juna_IT_Par_Slider_Small_Im_Transparensy,Juna_IT_Par_Slider_Small_Im_Effect_Speed,Juna_IT_Par_Slider_Im_Slider_Effect_Speed,Juna_IT_Par_Slider_Im_Bg_Color_Show,Juna_IT_Par_Slider_Im_Bg_Color,Juna_IT_Par_Slider_Im_Border_Width,Juna_IT_Par_Slider_Im_Box_Shadow_Width,Juna_IT_Par_Slider_Im_Box_Shadow_Color,Juna_IT_Par_Slider_Im_Icon_Type,Juna_IT_Par_Slider_Im_Slider_Loading_Type, Juna_IT_Image_Gallery_TN_Id) VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)", '', 'on','26','Arial','#000000','on','#000000','on','#dd8500','78','13','20','Gabriola','300','10','0','55','2','14','#dd8500','88','4','5','on', plugins_url('/Images/bg1.png',__FILE__),'9','9','#ffffff','15','1', $Juna_IT_IGallery_EN[0]->id));		
		}	
	 	$JIT_Image_Polaroids_Slider=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name6 WHERE id>%d",0));		
		if(count($JIT_Image_Polaroids_Slider)==0)
	 	{
			$Juna_IT_IGallery_EN=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE effect_name=%s", 'Image Gallery/Polaroids Slider'));
			
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name6 (id, Juna_IT_IG_Polaroids_Title_Font_Size, Juna_IT_IG_Polaroids_Title_Font_Family, Juna_IT_IG_Polaroids_Title_Color, Juna_IT_IG_Polaroids_Desc_Show, Juna_IT_IG_Polaroids_Desc_Font_Size, Juna_IT_IG_Polaroids_Desc_First_Font_Size, Juna_IT_IG_Polaroids_Desc_Font_Family, Juna_IT_IG_Polaroids_Desc_Color, Juna_IT_IG_Polaroids_Desc_Bg_Color, Juna_IT_IG_Polaroids_Image_Width, Juna_IT_IG_Polaroids_Image_Background, Juna_IT_IG_Polaroids_Big_Image_Border_Radius, Juna_IT_IG_Polaroids_Image_Border_Radius, Juna_IT_IG_Polaroids_Image_Border_Width, Juna_IT_IG_Polaroids_Image_Border_Color, Juna_IT_IG_Polaroids_Image_Box_Shadow, Juna_IT_IG_Polaroids_Image_Box_Shadow_Color, Juna_IT_IG_Polaroids_Slider_Bg_Color, Juna_IT_IG_Polaroids_Slider_Bg_Image, Juna_IT_IG_Polaroids_Slider_Bg_Color_Show, Juna_IT_IG_Polaroids_Slider_Bg_Image_Show, Juna_IT_IG_Polaroids_Slider_Height, Juna_IT_IG_Polaroids_Slider_Box_Shadow, Juna_IT_IG_Polaroids_Slider_Border_Radius, Juna_IT_IG_Polaroids_Radius_Bg_Color, Juna_IT_IG_Polaroids_Radius_Bg_Color2, Juna_IT_IG_Polaroids_Radius_Border_radius, Juna_IT_IG_Polaroids_Radius_Font_Size, Juna_IT_IG_Polaroids_Radius_Color, Juna_IT_IG_Polaroids_Popup_Image_Frame_Widthh, Juna_IT_IG_Polaroids_Popup_Image_Frame_Height, Juna_IT_IG_Polaroids_Popup_Image_Bg_Color, Juna_IT_IG_Polaroids_Popup_Image_Bg_Color_Op, Juna_IT_IG_Polaroids_Popup_Effect_Speed, Juna_IT_IG_Polaroids_Popup_Slider_Autoplay_Show, Juna_IT_IG_Polaroids_Popup_Slider_Effect_Type, Juna_IT_IG_Polaroids_Popup_Slider_Effect_Speed, Juna_IT_IG_Polaroids_Popup_Slider_Effect_Pause_Time, Juna_IT_IG_Polaroids_Popup_Image_Width, Juna_IT_IG_Polaroids_Popup_Image_Border_Width, Juna_IT_IG_Polaroids_Popup_Image_Border_Color, Juna_IT_IG_Polaroids_Popup_Image_Border_Radius, Juna_IT_IG_Polaroids_Popup_Image_Box_Shadow, Juna_IT_IG_Polaroids_Icon_Color, Juna_IT_IG_Polaroids_Icon_Size, Juna_IT_IG_Polaroids_Icon_Type, Juna_IT_Image_Gallery_TN_Id) 
						VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)", 
						'', '15', 'Arial', '#dd9933', 'on', '12', '13', 'Arial', '#ffffff', '#dd8500', '200', '#dd8500', '0', '0', '10', '#dd9933', '25', '#ffffff', '#ddbe90', '', 'on', '', '400', '25', '0', '#dd8500', '#dd9933', '0', '85', '#ffffff', '2017', '1956', '#dd8500', '70', '2', 'on', 'effect1', '1', '3','510', '5', '#dd9933', '0', '25', '#dd9933', '35', '15', $Juna_IT_IGallery_EN[0]->id));
		}	
		$JIT_Image_Lightbox=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name7 WHERE id>%d",0));		
		if(count($JIT_Image_Lightbox)==0)
	 	{
			$Juna_IT_IGallery_EN=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE effect_name=%s", 'Image Gallery/Justified'));
			
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name7 (id, Juna_IT_Lightbox_Title_Show, Juna_IT_Lightbox_Title_Bg_Color, Juna_IT_Lightbox_Title_Bg_Opacity, Juna_IT_Lightbox_Title_Text_Color, Juna_IT_Lightbox_Title_Font_Family, Juna_IT_Lightbox_Title_Font_Size, Juna_IT_Lightbox_Title_Text_Align, Juna_IT_Lightbox_Pop_Icon_Show, Juna_IT_Lightbox_Pop_Icon_Font_Size, Juna_It_Lightbox_Pop_Icon_Color, Juna_It_Lightbox_Pop_Icon_Bg_Color, Juna_It_Lightbox_Pop_Icon_Radius, Juna_It_Lightbox_Pop_Icon_Border_Width, Juna_It_Lightbox_Pop_Icon_Border_Color, Juna_It_Lightbox_Link_Show, Juna_It_Lightbox_Link_Icon_Color, Juna_It_Lightbox_Link_Icon_Bg_Color, Juna_It_Lightbox_Link_Icon_Border_Color, Juna_It_Lightbox_Image_Width, Juna_It_Lightbox_Image_Height, Juna_It_Lightbox_Image_Tiles_Type, Juna_It_Lightbox_Image_Radius, Juna_It_Lightbox_Image_Border_Width, Juna_It_Lightbox_Image_Border_Color, Juna_It_Lightbox_Image_Box_Shadow, Juna_It_Lightbox_Image_Box_Shadow_Color, Juna_It_Lightbox_Image_Place_Between_Imgs, Juna_It_Lightbox_Image_Place_Between_Imgs_Mobile, Juna_It_Lightbox_Theme_Gallery_Padding, Juna_It_Lightbox_Popup_Image_Bg_Color, Juna_It_Lightbox_Popup_Image_Width, Juna_It_Lightbox_Popup_Image_Title_Color, Juna_It_Lightbox_Popup_Image_Title_Font_Size, Juna_It_Lightbox_Popup_Image_Title_Font_Family, Juna_It_Lightbox_Popup_Image_Title_Text_Align, Juna_It_Lightbox_Slider_Option_Icons_Color, Juna_It_Lightbox_Slider_Effect_Pause_Time, Juna_It_Lightbox_Slider_Icons_Size, Juna_It_Lightbox_Slider_Icons_Type, Juna_It_Lightbox_Pop_Icon_Type, Juna_It_Lightbox_Icons_Show_Bg_Color, Juna_It_Lightbox_Icons_Show_Border_Color, Juna_It_Lightbox_Image_Hover_Div_Bg_Color, Juna_It_Lightbox_Image_Hover_Div_Bg_Color_Op, Juna_It_Lightbox_Image_Hover_Zoom_Op, Juna_It_Lightbox_Pop_Image_Border_Width, Juna_It_Lightbox_Pop_Image_Border_Color,Juna_It_Lightbox_Link_Open_New_Tab, Juna_IT_Image_Gallery_TN_Id) 
						VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)", 
						'', 'on', '#dd8500', '85', '#ffffff', 'Arial', '15', 'center', 'on', '15', '#000000', '#dd8500', '50', '2', '#000000', 'on', '#dd8500', '#000000', '#dd8500', '160', '120', 'justified', '0', '0', '#dd8500', '3', '#dd9933', '7', '0', '0', '#dd8500', '516', '#ffffff', '24', 'Gabriola', 'center', '#ffffff', '1', '24', '15', '4', 'on', 'on', '#dd9933', '34', '50', '25', '#000000', '', $Juna_IT_IGallery_EN[0]->id));
		}
		$JIT_Image_Wall=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name9 WHERE id>%d",0));		
		if(count($JIT_Image_Wall)==0)
	 	{
			$Juna_IT_IGallery_EN=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE effect_name=%s", 'Image Gallery/Image Wall'));
			
			$wpdb->query($wpdb->prepare("INSERT INTO $table_name9 (id, Juna_IT_Wall_Content_Bg_Color, Juna_IT_Wall_Content_Border_Width, Juna_IT_Wall_Content_Border_Color, Juna_IT_Wall_Content_Border_Style, Juna_IT_Wall_Content_Border_Radius, Juna_IT_Wall_Content_Box_Shadow, Juna_IT_Wall_Image_Height, Juna_IT_Wall_Image_Border_Width, Juna_IT_Wall_Image_Border_Color, Juna_IT_Wall_Image_Border_Style, Juna_IT_Wall_Image_Border_Radius, Juna_IT_Wall_Image_Box_Shadow, Juna_IT_Wall_Image_Box_Shadow_Color, Juna_IT_Wall_Popup_Bg_Color, Juna_IT_Wall_Popup_Transparency, Juna_IT_Wall_Popup_Zoom_Text, Juna_IT_Wall_Popup_Anim_Speed, Juna_IT_Wall_Image_Anim_Speed, Juna_IT_Wall_Desc_Image_Height, Juna_IT_Wall_Title_Font_Size, Juna_IT_Wall_Title_Font_Family, Juna_IT_Wall_Title_Color, Juna_IT_Wall_Title_Text_Shadow, Juna_IT_Wall_Desc_Show, Juna_IT_Wall_Desc_Font_Size, Juna_IT_Wall_Desc_First_Font_Size, Juna_IT_Wall_Desc_Color, Juna_IT_Wall_Desc_Font_Family, Juna_IT_Wall_Popup_Image_Border_Width, Juna_IT_Wall_Popup_Image_Border_Color, Juna_IT_Wall_Popup_Image_Border_Style, Juna_IT_Wall_Popup_Image_Box_Shadow, Juna_IT_Wall_Popup_Image_Box_Shadow_Color, Juna_IT_Wall_Icon_Size, Juna_IT_Wall_Icon_Color, Juna_IT_Wall_Icon_Type, Juna_IT_Wall_Big_Icon_Size, Juna_IT_Wall_Big_Icon_Color, Juna_IT_Wall_Big_Icon_Type, Juna_IT_Image_Gallery_TN_Id) 
						VALUES (%d, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)", 
						'', '#ffffff', '0', '#dd9933', 'solid', '0', '0', '130', '2', '#dd9933', 'solid', '0', '4', '#dd9933', '#000000', '61', 'CLICK THUMB TO ZOOM', '4', '4', '194', '15', 'Arial', '#dd9933', '2', 'on', '12', '15', '#dd8500', 'Arial', '3', '#dd9933', 'solid', '0', '#eeee22', '22', '#dd8500', '3', '30', '#8224e3', '1', $Juna_IT_IGallery_EN[0]->id));
		}
	}
?>