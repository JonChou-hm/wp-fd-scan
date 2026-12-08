<?php
	class  Juna_IT_Image_Gallery extends WP_Widget
	{
		function __construct()
 	  	{
 			$params=array('name'=>'Juna_IT_Image_Gallery','description'=>'This is the widget of Juna IT Image Gallery plugin');
			parent::__construct('Juna_IT_Image_Gallery','',$params);
 	  	}
 	  	function form($instance)
 		{
 			$Juna_IT_Image_Gallery_Name=$instance['gallery_title'];
		   	?>
		   	<div>			  
			   	<p>
			   		Gallery Name:
			   		<select name="<?php echo $this->get_field_name('gallery_title'); ?>" class="widefat" > 
				   		<?php
				   			global $wpdb;
				   			$table_name=$wpdb->prefix . "juna_it_gal_image_man";
				   			$gallery_name=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE id > %d", 0));

				   			foreach ($gallery_name as $gallery_title)
				   			{
				   				?><option value="<?php echo $gallery_title->id;?>"><?php echo $gallery_title->gallery_title;?></option><?php 
				   			}
				   		?>			   		
			   		</select>
			   	</p>		   
		   	</div>
		   	<?php
 		}
 		function widget($args,$instance)
 		{
			extract($args);			
			$Juna_IT_Image_Gallery_Name=empty($instance['gallery_title']) ? '' : $instance['gallery_title'];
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

			$JIT_IG_GP=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name WHERE id=%d", $Juna_IT_Image_Gallery_Name));

			$JIT_IG_IP1=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name1 WHERE gallery_number=%s", $Juna_IT_Image_Gallery_Name));
			$JIT_IG_IP2=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name8 WHERE gallery_number=%s", $Juna_IT_Image_Gallery_Name));

			$Juna_IT_Image_Gallery_General_Set=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name10 WHERE effect_name=%s", $JIT_IG_GP[0]->gallery_type));

			if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Content-Popup')
			{
				$Juna_IT_Image_Gallery_Draw_Image_Effect=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name2 WHERE Juna_IT_Image_Gallery_TN_Id=%s", $Juna_IT_Image_Gallery_General_Set[0]->id));
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Custom Layout')
			{
				$Juna_IT_Image_Gallery_Draw_Image_Effect=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name4 WHERE Juna_IT_Image_Gallery_TN_Id=%s", $Juna_IT_Image_Gallery_General_Set[0]->id));			
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Parallax Slider')
			{
				$Juna_IT_Image_Gallery_Draw_Image_Effect=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name5 WHERE Juna_IT_Image_Gallery_TN_Id=%s", $Juna_IT_Image_Gallery_General_Set[0]->id));
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Polaroids Slider')
			{
				$Juna_IT_Image_Gallery_Draw_Image_Effect=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name6 WHERE Juna_IT_Image_Gallery_TN_Id=%s", $Juna_IT_Image_Gallery_General_Set[0]->id));
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Justified')
			{
				$Juna_IT_Image_Gallery_Draw_Image_Effect=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name7 WHERE Juna_IT_Image_Gallery_TN_Id=%s", $Juna_IT_Image_Gallery_General_Set[0]->id));
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Image Wall')
			{
				$Juna_IT_Image_Gallery_Draw_Image_Effect=$wpdb->get_results($wpdb->prepare("SELECT * FROM $table_name9 WHERE Juna_IT_Image_Gallery_TN_Id=%s", $Juna_IT_Image_Gallery_General_Set[0]->id));
			}
 		 	$Juna_IT_Image_Gallery_Show_Image_Type=$JIT_IG_GP[0]->Juna_IT_Image_Gallery_Show_Image_Type;
 		 	$Juna_IT_Image_Gallery_Image_Quantity=$JIT_IG_GP[0]->Juna_IT_Image_Gallery_Images_Quantity;
 		 	$Juna_IT_Image_Gallery_Count_Images=count($JIT_IG_IP1);
			
			if($Juna_IT_Image_Gallery_Show_Image_Type == 'Show All'){
				$Juna_IT_Image_Gallery_Quantity=$Juna_IT_Image_Gallery_Count_Images;
 		 		$Juna_IT_Image_Gallery_Per_Page_First='';
 		 		$Juna_IT_Image_Gallery_Per_Page_Second='';
 		 		$Juna_IT_Image_Gallery='Show';
 		 		$Juna_IT_Image_Gallery_Load_More='';
	 		 	$Juna_IT_Image_Gallery_Load_More_hidden='';
			}
			else if($Juna_IT_Image_Gallery_Show_Image_Type=="Pageination")
 		 	{
 		 		if($Juna_IT_Image_Gallery_Image_Quantity>=$Juna_IT_Image_Gallery_Count_Images)
 		 		{
 		 			$Juna_IT_Image_Gallery_Quantity=$Juna_IT_Image_Gallery_Count_Images;
	 		 		$Juna_IT_Image_Gallery_Per_Page_First=1;
	 		 		$Juna_IT_Image_Gallery_Per_Page_Second='/1';
	 		 		$Juna_IT_Image_Gallery='none';
	 		 		$Juna_IT_Image_Gallery_Load_More='';
	 		 		$Juna_IT_Image_Gallery_Load_More_hidden='';
 		 		} 	
 		 		else
 		 		{
 		 			$Juna_IT_Image_Gallery_Quantity=$Juna_IT_Image_Gallery_Count_Images;
	 		 		$Juna_IT_Image_Gallery_Per_Page_First=1;
	 		 		$Juna_IT_Image_Gallery_fg=$Juna_IT_Image_Gallery_Count_Images/$Juna_IT_Image_Gallery_Image_Quantity;
	 		 		$Juna_IT_Image_Gallery_Per_Page_Second='/'.ceil($Juna_IT_Image_Gallery_fg);
	 		 		$Juna_IT_Image_Gallery='done';
	 		 		$Juna_IT_Image_Gallery_Load_More='';
	 		 		$Juna_IT_Image_Gallery_Load_More_hidden='';
 		 		}	 		
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Show_Image_Type=="Load More")
 		 	{
 		 		if($Juna_IT_Image_Gallery_Image_Quantity>=$Juna_IT_Image_Gallery_Count_Images)
 		 		{
 		 			$Juna_IT_Image_Gallery_Quantity=$Juna_IT_Image_Gallery_Count_Images;
	 		 		$Juna_IT_Image_Gallery_Per_Page_First='';
	 		 		$Juna_IT_Image_Gallery_Per_Page_Second='';
	 		 		$Juna_IT_Image_Gallery='none';
	 		 		$Juna_IT_Image_Gallery_Load_More='';
	 		 		$Juna_IT_Image_Gallery_Load_More_hidden='none';
 		 		} 	
 		 		else
 		 		{
 		 			$Juna_IT_Image_Gallery_Quantity=$Juna_IT_Image_Gallery_Count_Images;
	 		 		$Juna_IT_Image_Gallery_Per_Page_First='';
	 		 		$Juna_IT_Image_Gallery_Per_Page_Second='';
	 		 		$Juna_IT_Image_Gallery='done';
	 		 		$Juna_IT_Image_Gallery_Load_More='Load More...';
	 		 		$Juna_IT_Image_Gallery_Load_More_hidden='done';	 		 		
 		 		}
 		 	}
			for($j=0;$j<count($JIT_IG_IP1);$j++)
 		 	{
 		 		$u = explode(')*^*(', $JIT_IG_IP1[$j]->image_title);
				$y = implode('"', $u);
				$t = explode(")*&*(", $y);
				$Juna_IT_Image_Gallery_Images_Title[$j] = implode("'", $t);

				$w = explode(')*^*(', $JIT_IG_IP1[$j]->image_description);
				$s = implode('"', $w);
				$x = explode(")*&*(", $s);
				$Juna_IT_Image_Gallery_Images_Description[$j] = implode("'", $x);

 		 		$Juna_IT_Image_Gallery_Images_URL[$j]=$JIT_IG_IP1[$j]->image_url;
 		 	}
			for($j=0;$j<count($JIT_IG_IP2);$j++){
				$Juna_IT_Image_Gallery_Images_Link[$j]=$JIT_IG_IP2[$j]->Link_URL;
			}
			
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 1){
				$Juna_IT_Image_Gallery_Left_Icon='junaiticons-arrow-circle-o-left';
 		 		$Juna_IT_Image_Gallery_Right_Icon='junaiticons-arrow-circle-o-right';
 		 		$Juna_IT_Image_Gallery_Close_Icon='junaiticons-times-circle-o';
			}
			else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 2)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-arrow-left';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-arrow-right';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-close';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 3)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-chevron-left';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-chevron-right';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-close';
				$Juna_IT_Image_Gallery_Load_More_hidden1='';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 4)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-toggle-left';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-toggle-right';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-times-circle-o';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 5)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-chevron-circle-left';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-chevron-circle-right';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-times-circle';
				$Juna_IT_Image_Gallery_Load_More_hidden1='';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 6)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-arrow-circle-left';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-arrow-circle-right';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-times-circle';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 7)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-angle-double-left';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-angle-double-right';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-times-circle-o';
				$Juna_IT_Image_Gallery_Load_More_hidden1='';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 8)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-caret-left';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-caret-right';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-close';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type == 9)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon='junaiticons-mail-reply';
				$Juna_IT_Image_Gallery_Right_Icon='junaiticons-mail-forward';
				$Juna_IT_Image_Gallery_Close_Icon='junaiticons-times-circle';
 		 	}
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==1){
				$Juna_IT_Image_Gallery_Icon='junaiticons-search';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==2){
				$Juna_IT_Image_Gallery_Icon='junaiticons-search-plus';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==3){
				$Juna_IT_Image_Gallery_Icon='junaiticons-camera';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==4){
				$Juna_IT_Image_Gallery_Icon='junaiticons-image';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==5){
				$Juna_IT_Image_Gallery_Icon='junaiticons-arrows';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==6){
				$Juna_IT_Image_Gallery_Icon='junaiticons-crosshairs';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==7){
				$Juna_IT_Image_Gallery_Icon='junaiticons-expand';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==8){
				$Juna_IT_Image_Gallery_Icon='junaiticons-eye';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==9){
				$Juna_IT_Image_Gallery_Icon='junaiticons-camera-retro';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Choose_Buttons_Type_LayOut==10){
				$Juna_IT_Image_Gallery_Icon='junaiticons-bullseye';
			}
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type == 1){
				$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-arrow-circle-o-left';
 		 		$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-arrow-circle-o-right';
 		 		$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-times-circle-o';
 		 		$Juna_IT_Image_Gallery_Load_More_hidden1='';
			}
			else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==2)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-arrow-left';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-arrow-right';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-close';
				$Juna_IT_Image_Gallery_Load_More_hidden1='';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==3)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-chevron-left';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-chevron-right';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-close';
				$Juna_IT_Image_Gallery_Load_More_hidden1='';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==4)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-toggle-left';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-toggle-right';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-times-circle-o';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==5)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-chevron-circle-left';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-chevron-circle-right';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-times-circle';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==6)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-arrow-circle-left';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-arrow-circle-right';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-times-circle';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==7)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-angle-double-left';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-angle-double-right';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-times-circle-o';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==8)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-caret-left';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-caret-right';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-close';
				$Juna_IT_Image_Gallery_Load_More_hidden1='';
 		 	}
 		 	else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type==9)
 		 	{
 		 		$Juna_IT_Image_Gallery_Left_Icon_Polaroids='junaiticons-mail-reply';
				$Juna_IT_Image_Gallery_Right_Icon_Polaroids='junaiticons-mail-forward';
				$Juna_IT_Image_Gallery_Close_Icon_Polaroids='junaiticons-times-circle';
 		 	}
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Title_Show=='on'){
				$Juna_IT_Image_Gallery_Title_Show=1;
			}else{
				$Juna_IT_Image_Gallery_Title_Show=0;
			}
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Pop_Icon_Show=='on'){
				$Juna_IT_Image_Gallery_Pop_Icon='none';
			}else{
				$Juna_IT_Image_Gallery_Pop_Icon=0;
			}
			
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==1){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-search';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==2){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-search-plus';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==3){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-camera';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==4){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-image';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==5){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-arrows';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==6){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-crosshairs';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==7){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-expand';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==8){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-eye';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==9){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-camera-retro';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Type==10){
				$Juna_IT_Image_Gallery_Icon_Popup='junaiticons-bullseye';
			}
			
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Link_Show=='on'){
				$Juna_IT_Image_Gallery_Link_Icon='true';
			}else{
				$Juna_IT_Image_Gallery_Link_Icon='false';
			}
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Icons_Show_Bg_Color=='on'){
				$Juna_IT_Image_Gallery_Link_Icon_bg_color=$Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Link_Icon_Bg_Color;
				$Juna_IT_Image_Gallery_Icon_Popup_bg_color=$Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Bg_Color;
			}else{
				$Juna_IT_Image_Gallery_Link_Icon_bg_color='none';
				$Juna_IT_Image_Gallery_Icon_Popup_bg_color='none';
			}
			
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Icons_Show_Border_Color=='on'){
				$Juna_IT_Image_Gallery_Link_Icon_border_color=$Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Link_Icon_Border_Color;
				$Juna_IT_Image_Gallery_Icon_Popup_border_color=$Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Border_Color;
			}else{
				$Juna_IT_Image_Gallery_Link_Icon_border_color='none';
				$Juna_IT_Image_Gallery_Icon_Popup_border_color='none';
			}
			
			
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Show=='on'){
				$Juna_IT_Image_Gallery_Description='';
			}else{
				$Juna_IT_Image_Gallery_Description='!important';
			}
			
			if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Type=='1'){
				$Juna_IT_Image_Wall_Desc_Icon_Type = 'junaiticons-close';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Type=='2'){
				$Juna_IT_Image_Wall_Desc_Icon_Type = 'junaiticons-times-circle-o';
			}else if($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Type=='3'){
				$Juna_IT_Image_Wall_Desc_Icon_Type = 'junaiticons-times-circle';
			}
			if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Content-Popup')
 		 	{
			?>
			<style>
				.image:hover .image_animate_hover{
					top:0px !important;
					left:0px !important;
					width:100% !important;
					height:100% !important;
					opacity:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Hover_Background_Color_Opacity)/100; ?> !important;
					box-shadow:0px 0px 80px;
					transition:all 0.4s !important;
				}
				.first{
					font-size:50px;
					position:relative;
					color:#fff;
					z-index:2;
					left:5px;
					top:-15px;
					float:left;
				}
				#image_description_animate1::-webkit-scrollbar {
					width: 0.5em;
				}

				#image_description_animate1::-webkit-scrollbar-track {
					-webkit-box-shadow: inset 0 0 6px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Bg_Color; ?>;
				}

				#image_description_animate1::-webkit-scrollbar-thumb {
				  background-color: <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Color; ?>;
				  outline: 1px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Color; ?>;
				}
			</style>
			<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Load_More_hidden1;?>" id="Juna_IT_Image_Gallery_Load_More_hidden1">
			<div id='modal_popup'>
				
				<div id='modal_popup_image' style='width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Width; ?>px;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Title_Color; ?>;'>
					<i class='del  junaiticons-style <?php echo $Juna_IT_Image_Gallery_Close_Icon;?>' style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Size; ?>px;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Color; ?>;'>		
					</i>
					<span class='titl' style='display:none;'>	
					</span>
					<span style='display:none;' class='titl2 ui-widget-content ui-corner-all'>	
					</span>
					<div id='popup_image_Juna_It_Image_Gallery' style='height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Height; ?>px;'>
						<div class='image_popup'>
							<i id='prev' class=' junaiticons-style <?php echo $Juna_IT_Image_Gallery_Left_Icon;?>' style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Size; ?>px;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Color; ?>;'>
								
							</i>
							<i id='next' class="ui-state-default ui-corner-all junaiticons-style <?php echo $Juna_IT_Image_Gallery_Right_Icon;?>" style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Size; ?>px;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Color; ?>;'>
								
							</i>
							<div  class='image_effect1' ></div>
							<div  class='image_effect2 ui-widget-content ui-corner-all'  ></div>
						</div>
					</div>
					<div id='image_description' >	
						<div id='image_description_text' style='color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Color; ?>;font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Font_Size; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Font_Family; ?>;'>	
							<div id='image_description_animate1' style='float:left;background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Bg_Color; ?>;' >	
							</div>
							<div class='ui-widget-content ui-corner-all' id='image_description_animate2' style='float:left;background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Bg_Color; ?>' >	
							</div>
						</div>
					</div>
				</div>
				<div id='modal_modal'>
				</div>
			</div>
			<div id="main_featured_images_page">
				<div class='featured_image_list'>
				<?php
			 		 for($j=0;$j<$Juna_IT_Image_Gallery_Count_Images;$j++)
			 		 {	
					?>
						<div id='img<?php echo $j+1;?>' class='image-image' style='width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Width; ?>px;margin:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Place_Between_Images; ?>px;'>
							<input type='hidden'  class='disk' value="<?php echo $Juna_IT_Image_Gallery_Images_Description[$j]; ?>">
							<div class='image_wrap<?php echo $j+1;?> image_wrap' style='height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Height; ?>px;'>
								<div class='image<?php echo $j+1;?> image' style='background:url("<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>")no-repeat;background-size:100% 100%;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Border_Radius; ?>px;'>
									<div class='image_animate_hover<?php echo $j+1;?> image_animate_hover' style='border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Border_Radius; ?>px;background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Hover_Background_Color; ?>;'>
										<div class='image_animate_text<?php echo $j+1;?> image_animate_text'>
											<div class="title">
												<strong class="heading" style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Title_Font_Size; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Title_Font_Family; ?>;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Title_Color; ?>;'><?php echo $Juna_IT_Image_Gallery_Images_Title[$j]; ?></strong>
											</div>
										</div>
									</div>
								</div>
							</div>
						</div>
					<?php
					 }
					?>
				</div>
			</div>
			<input type='text' style='display:none;' class='ImgPopupWidth' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Width;?>" >
			<input type='text' style='display:none;' class='ImgPopupHeight' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Height; ?>" >
			<input type='text' style='display:none;' class='ImgPopupTitleFontSize' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Title_Font_Size; ?>" >
			<input type='text' style='display:none;' class='ImgPopupIconSize' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Icon_Size; ?>" >
			<input type='text' style='display:none;' class='ImgBigPopupWidth' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Width; ?>" >
			<input type='text' style='display:none;' class='ImgBigPopupHeight' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Height; ?>" >
			<input type='hidden' class='description descPop' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Show; ?>" />
			<input type='hidden' class='FontSize' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Font_Size; ?>" />
			<input type='hidden' class='firstFontSize' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_First_Font_Size; ?>" />
			<input type='hidden' class='autoPlay' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Autoplay; ?>" />
			<input type='hidden' class='changeSpeed' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Change_Speed; ?>" />
			<input type='hidden' class='pauseTime' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Pause_Time; ?>" />
			<input type='hidden' class='sliderEffect' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Popup_Slider_Effect; ?>" />
			
			<div id="Juna_IT_Image_Gallery_Show_All" style="float:left;font-size:20px;color:black;text-align:center;width:100%">
				<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery;?>" id="Juna_IT_Image_Gallery">
		 		<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Count_Images;?>" id="Juna_IT_Image_Gallery_Count_Images">
		 		<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Image_Quantity;?>" id="Juna_IT_Image_Gallery_Image_Quantity">
		 		<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Image_Quantity;?>" id="Juna_IT_Image_Gallery_Image_Quantity_Hidden">
		 		<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Load_More_hidden;?>" id="Juna_IT_Image_Gallery_Load_More_hidden">
    			<input type="hidden" id="Juna_IT_Image_Gallery_Hidden_Type" value="Content Popup">
				<i class='iticons junaiticons-style junaiticons-fast-backward' onclick="Juna_IT_Image_Gallery_Fast_Backward_Clicked()"></i>
				<i class='iticons junaiticons-style junaiticons-chevron-left' onclick="Juna_IT_Image_Gallery_Chevron_Left_Clicked()"></i>
				<span id="Juna_IT_Image_Gallery_First_Page"><?php echo $Juna_IT_Image_Gallery_Per_Page_First;?></span><span id="Juna_IT_Image_Gallery_End_Page"><?php echo $Juna_IT_Image_Gallery_Per_Page_Second;?></span><span id="Juna_IT_Image_Gallery_Load_More" onclick="Juna_IT_Image_Gallery_Load_More_Clicked()"><?php echo $Juna_IT_Image_Gallery_Load_More;?></span>
				<i class='iticons junaiticons-style junaiticons-chevron-right' onclick="Juna_IT_Image_Gallery_Chevron_Right_Clicked()"></i>
				<i class='iticons junaiticons-style junaiticons-fast-forward' onclick="Juna_IT_Image_Gallery_Fast_Forward_Clicked()"></i>
			</div>
			<?php
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Custom Layout')
			{
			?>
			<style>
				.lb-album li > a:hover span{
					opacity: <?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Hover_Bg_Color_Op_LayOut)/100; ?>;
					filter: alpha(opacity=99); /* internet explorer */
					-ms-filter:"progid:DXImageTransform.Microsoft.Alpha(opacity=99)"; /*IE8*/
				}
				.customDesc::-webkit-scrollbar {
					width: 0.5em;
				}

				.customDesc::-webkit-scrollbar-track {
					-webkit-box-shadow: inset 0 0 6px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Bg_Color_LayOut; ?>;
				}

				.customDesc::-webkit-scrollbar-thumb {
				  background-color: <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Color_LayOut; ?>;
				  outline: 1px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Color_LayOut; ?>;
				}
			</style>
			<section id='sectia'>
				<ul class="lb-album">
				<?php
			 	for($j=0;$j<$Juna_IT_Image_Gallery_Count_Images;$j++)
			 		{	
				?>
					<li class='lulik' id='img_img<?php echo $j+1;?>' style='margin:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Place_Between_Images_LayOut; ?>px;'>
						<a href="#image-<?php echo $j+1; ?>" class='image_LayOut' style='height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Height_LayOut; ?>px;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Border_Radius_LayOut; ?>%;background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Border_Color_LayOut; ?>;padding:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Border_Width_LayOut; ?>px;'>
							<img src="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>" alt="image0<?php echo $j+1; ?>" class='img_img<?php echo $j+1; ?> img_img' style='border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Border_Radius_LayOut; ?>%;' >
							<span style='background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Hover_Background_Color_LayOut; ?>;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Border_Radius_LayOut; ?>%'><strong class='tit'><i class="customSearch junaiticons-style <?php echo $Juna_IT_Image_Gallery_Icon; ?>" style="color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Icon_Color1_LayOut; ?>; font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Icon_Size_LayOut; ?>px;"></i></strong></span>
						</a>
						<div class="lb-overlay" id="image-<?php echo $j+1; ?>">
							<a href="#page" class="lb-close">x Close</a>
							<img src="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>" alt="image0<?php echo $j+1; ?>" class='customPopup' style='width:400px;margin-top:70px;' />
		
							<div class='customDesc'>
								<div class='customDesc' style='height:100px;background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Bg_Color_LayOut; ?>;'>	
									<h3 class='customHeader' style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Font_Size_Image_Title_LayOut; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Title_Font_Family_LayOut; ?>;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Title_Color_LayOut; ?>;'><?php echo $Juna_IT_Image_Gallery_Images_Title[$j]; ?></h3>
									<p class='descr' style='color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Color_LayOut; ?>;font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Font_Size_LayOut; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Font_Family_LayOut; ?>;'><span style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_First_Font_Size_LayOut; ?>px;'><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],0,1); ?></span><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],1); ?></p>
								</div>
							</div>
							
						</div>
					</li>
				<?php
					}
				?>
				</ul>				
			</section>
			<input type='text' style='display:none;' class='customLayoutHeight' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Height_LayOut; ?>'>
			<input type='text' style='display:none;' class='customLayoutIcon' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Icon_Size_LayOut; ?>'>
			<input type='text' style='display:none;' class='customLayoutTitle' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Font_Size_Image_Title_LayOut; ?>'>
			<input type='text' style='display:none;' class='customLayoutDesc' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Font_Size_LayOut; ?>'>
			<input type='text' style='display:none;' class='customLayoutDescFirstFintSize' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_First_Font_Size_LayOut; ?>'>
			<input type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Show_LayOut; ?>' id='description_show' />
			<input type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Bg_Color_Show_LayOut; ?>' id='description_bg_color_show' />
			<div id="Juna_IT_Image_Gallery_Show_All2" style="float:left;font-size:20px;color:black;text-align:center;width:100%">
				<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery;?>" id="Juna_IT_Image_Gallery2">
				<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Count_Images;?>" id="Juna_IT_Image_Gallery_Count_Images2">
				<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Image_Quantity;?>" id="Juna_IT_Image_Gallery_Image_Quantity2">
				<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Image_Quantity;?>" id="Juna_IT_Image_Gallery_Image_Quantity_Hidden">
				<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Load_More_hidden;?>" id="Juna_IT_Image_Gallery_Load_More_hiddenn">
				<input type="hidden" value="<?php echo $Juna_IT_Image_Gallery_Load_More_hidden1;?>" id="Juna_IT_Image_Gallery_Load_More_hidden11">
				<input type="hidden" id="Juna_IT_Image_Gallery_Hidden_Type" value="Custom Layout">	
				<i class='iticons2 junaiticons-style junaiticons-fast-backward' onclick="Juna_IT_Image_Gallery_Fast_Backward_Clicked2()"></i>
				<i class='iticons2 junaiticons-style junaiticons-chevron-left' onclick="Juna_IT_Image_Gallery_Chevron_Left_Clicked2()"></i>
				<span id="Juna_IT_Image_Gallery_First_Page2"><?php echo $Juna_IT_Image_Gallery_Per_Page_First;?></span><span id="Juna_IT_Image_Gallery_End_Page2"><?php echo $Juna_IT_Image_Gallery_Per_Page_Second;?></span><span id="Juna_IT_Image_Gallery_Load_More" onclick="Juna_IT_Image_Gallery_Load_More_Clicked2()"><?php echo $Juna_IT_Image_Gallery_Load_More;?></span> 
				<i class='iticons2 junaiticons-style junaiticons-chevron-right' onclick="Juna_IT_Image_Gallery_Chevron_Right_Clicked2()"></i>
				<i class='iticons2 junaiticons-style junaiticons-fast-forward' onclick="Juna_IT_Image_Gallery_Fast_Forward_Clicked2()"></i>
			</div>
			<?php
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Parallax Slider')
			{
			?>
				<style>
					.ImgTitleDescc2{
						position:absolute;
						width:300px;
						height:100%;
						background:red;
						opacity:0;
						top:50%;
						left:50%;
						transform:translateX(-50%) translateY(-50%) perspective(600px) rotateY(180deg);
						-moz-box-shadow:0px 0px 7px #222;
						-webkit-box-shadow:0px 0px 7px #222;
						-moz-border-radius:4px;
						-webkit-border-radius:4px;
						border-radius:4px;
						backface-visibility:hidden;
						transition:all .5s linear 0s;
						
					}
					.ImgDivContainer:hover > .bgImg{
						transform:perspective(600px) rotateY(-180deg) !important;
					}
					.ImgDivContainer:hover > .ImgTitleDescc2{
						transform:translateX(-50%) translateY(-50%) perspective(600px) rotateY(0deg) !important;	
						opacity:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Bg_Color_Opacity)/100; ?>;
					}
					.parDesc::-webkit-scrollbar {
						width: 0.5em;
					}

					.parDesc::-webkit-scrollbar-track {
						-webkit-box-shadow: inset 0 0 6px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Bg_Color; ?>;
					}

					.parDesc::-webkit-scrollbar-thumb {
					  background-color: <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Text_Color; ?>;
					  outline: 1px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Text_Color; ?>;
					}
				</style>
				<div id="pxs_container" class="pxs_container" style='border-width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Border_Width; ?>px;box-shadow:0px 0px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Box_Shadow_Width; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Box_Shadow_Color; ?>;' >
					<div class="pxs_bg">
						<div class="pxs_bg1" style='background-image:url(<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Bg_Color; ?>);'></div>
						<div class="pxs_bg2"></div>
						<div class="pxs_bg3"></div>
					</div>
					<div class="pxs_loading"><img class='pxs_loading2' src='' style='height:50px;width:50px;'> Loading images...</div>
					<div class="pxs_slider_wrapper">
						
						<ul class="pxs_slider" style='margin:0px;'>
							<?php
							for($j=0;$j<$Juna_IT_Image_Gallery_Count_Images;$j++)
								{	
							?>
								<li>
									<div class='imgs_div' style='top:40%;transform:translateY(-50%);'>
										<div class='ImgDivContainer' style='position:relative;height:100%;'>
											<img class='bgImg bgImg222' id='bgImg<?php echo $j+1;?>' src="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>" alt="First Image" style='width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Big_Im_Height; ?>px;top:50%;left:50%;transform:translateX(-50%) translateY(-50%);border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Big_Im_Border_Width; ?>px solid transparent;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Big_Im_Border_Radius; ?>%;' />
											<div class='ImgTitleDescc2' id='ImgTitleDesc<?php echo $j+1;?>' style='padding:5px;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Big_Im_Border_Radius; ?>%;background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Bg_Color; ?>;'>
												<h2 class='parHeader' style='margin-top:5px;margin-bottom:0px;font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Title_Font_Size; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Title_Font_Family; ?>;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Title_Text_Color; ?>'>
													<?php echo $Juna_IT_Image_Gallery_Images_Title[$j]; ?>
												</h2>
												<p class='parDesc' style='margin:0px;max-height:60%;overflow-x:hidden;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Text_Color; ?>;font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Font_Size; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Font_Family; ?>;'>
													<span style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_First_Font_Size; ?>px;'><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],0,1); ?></span><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],1); ?>
												</p>
											</div>
										</div>
									</div>
								</li>
							<?php
								}
							?>
						</ul>
						<div class="pxs_navigation">
							<span class="pxs_next"><img src='' class='img_ic1' /></span>
							<span class="pxs_prev"><img src='' class='img_ic2' /></span>
						</div>
						<ul class="pxs_thumbnails">
							<?php
							for($j=0;$j<$Juna_IT_Image_Gallery_Count_Images;$j++)
								{	
							?>
								<li><img src="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>" alt="First Image" style='height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Small_Im_Height; ?>px;border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Small_Im_Border_Width; ?>px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Small_Im_Border_Color; ?>;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Small_Im_Border_Radius; ?>%;opacity:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Small_Im_Transparensy)/100; ?>;' /></li>
							<?php
								}		
							?>
						</ul>
					</div>
				</div>
				<input type='text' style='display:none;' class='title_show' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Title_Show; ?>">
				<input type='text' style='display:none;' class='ImgTopSpeed' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Small_Im_Effect_Speed; ?>">
				<input type='text' style='display:none;' class='changeSpeedd' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Slider_Effect_Speed; ?>">
				<input type='text' style='display:none;' class='ImgIcon' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Icon_Type; ?>">
				<!--<input type='text' style='display:none;' class='TitleDesc' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Image_Gallery_Image_Description_Font_Family_LayOut; ?>">-->
				<input type='text' style='display:none;' class='BgShow' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Bg_Color_Show; ?>">
				<input type='text' style='display:none;' class='Loading' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Slider_Loading_Type; ?>">
				<input type='text' style='display:none;' class='DescShow' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Show_Text; ?>">
				<input type='text' style='display:none;' class='parTitleFontSize' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Title_Font_Size; ?>">
				<input type='text' style='display:none;' class='parDescFontSize' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_Font_Size; ?>">
				<input type='text' style='display:none;' class='parDescFirstFontSize' value="<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Desc_First_Font_Size; ?>">
		<!-- The JavaScript -->
				<script src='<?php echo plugins_url('/Scripts/Parallax.js',__FILE__) ?>'></script>
				<script>
					var title_show = jQuery('.title_show').val();
					if(title_show==''){
						jQuery('.parHeader').css('display','none');
					}
					var BgShow = jQuery('.BgShow').val();
					var ImgIcon = jQuery('.ImgIcon').val();
					for(i=1;i<=18;i++){
						if(ImgIcon == i){
							jQuery('.img_ic2').attr('src',"<?php echo plugins_url('/Images/Icons Image/icon-'.       $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Icon_Type .'.png',__FILE__); ?>");
							jQuery('.img_ic1').attr('src',"<?php echo plugins_url('/Images/Icons Image/icon-'.       $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Icon_Type .'-'. $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Icon_Type .'.png',__FILE__); ?>");
						}
					}	
					var loadingg = jQuery('.Loading').val();
					for(i=1;i<=20;i++){
						if(loadingg == i){
							jQuery('.pxs_loading2').attr('src',"<?php echo plugins_url('/Images/Demo Icons/loading_'.       $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Par_Slider_Im_Slider_Loading_Type .'.gif',__FILE__); ?>");
						}
					}
				</script>
				
		<script type="text/javascript">
			jQuery(function() {
				if(jQuery('#pxs_container').width()<0){
					jQuery('#pxs_container').css('height','220px');
					jQuery('.pxs_next').css('height','30px');
					jQuery('.pxs_prev').css('height','30px');
					jQuery('.ImgTitleDesc2').css('padding','10px');
					jQuery('.ImgTitleDesc2 h3').css('font-size','15px');
					jQuery('.ImgTitleDesc2 p').css('font-size','13px');
					jQuery('.ImgTitleDesc2 p').css('margin-top','5px');
				}
				var $pxs_container	= jQuery('#pxs_container');
				$pxs_container.parallaxSlider();
			});
        </script>
			<?php	
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Polaroids Slider')
			{
			?>
				<style>
						#popup_image {
							position: relative;
							width: <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Frame_Widthh; ?>px;
							height: <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Frame_Height; ?>px;
							top: 50%;
							left: 50%;
							transform:translateY(-50%) translateX(-50%) !important;
							-webkit-perspective: 800px;
							-webkit-perspective-origin: 50% 50px;
							perspective: 800px;
							perspective-origin: 50% 50px;  	
						}	
						.piece_image {
							background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Bg_Color; ?>;
							opacity:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Bg_Color_Op)/100; ?> !important;
							float: left;
						}
						.photostack_image .figure::after {
							content: '';
							position: absolute;
							width: 100%;
							height: 100%;
							top: 0;
							left: 0;
							visibility: visible;
							opacity: 1;
							background: rgba(0,0,0,0.05);
							-webkit-transition: opacity 0.6s;
							border-radius:50%;
							transition: opacity 0.6s;
						}
						.photostack_image nav span {
							position: relative;
							display: inline-block;
							margin: 0 5px;
							width: 30px;
							height: 30px;
							cursor: pointer;
							background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Radius_Bg_Color; ?>;
							border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Radius_Border_radius; ?>%;
							text-align: center;
							-webkit-transition: -webkit-transform 0.6s ease-in-out, background 0.3s;
							transition: transform 0.6s ease-in-out, background 0.3s;
							-webkit-transform: scale(0.48);
							transform: scale(0.48);
						}
						.photostack_image nav span::after {
							content: "\e600";
							font-family: 'icons';
							font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Radius_Font_Size; ?>%;
							speak: none;
							display: inline-block;
							vertical-align: top;
							font-style: normal;
							font-weight: normal;
							font-variant: normal;
							text-transform: none;
							line-height: 30px;
							color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Radius_Color; ?>;
							opacity: 0;
							-webkit-font-smoothing: antialiased;
							-moz-osx-font-smoothing: grayscale;
							-webkit-transition: opacity 0.3s;
							transition: opacity 0.3s;
							-webkit-backface-visibility: hidden;
							backface-visibility: hidden;
						}
						.photostack_image nav span.current {
							background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Radius_Bg_Color2; ?>;
							-webkit-transform: scale(1);
							transform: scale(1);
						}
						
						.Juna_IT_Image_Gallery_Polaroids_Image_Src{
							position:fixed;
							top:50%;
							left:50%;
							transform:translateY(-50%) translateX(-50%);
							width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Width; ?>px;
							box-shadow:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Border_Color; ?>;
							border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Border_Width; ?>px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Border_Color; ?>;
							border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Image_Border_Radius; ?>%;
							z-index:99999999;
							transition:all 1s;						
						}
						.Juna_IT_Image_Gallery_Polaroids_Image_Src_Transition1{
							position:fixed;
							top:50%;
							left:50%;
							transform:translateY(-50%) translateX(-50%) rotate(180deg);
							width:0%;
							opacity:0.3;
						}
						.Juna_IT_Image_Gallery_Polaroids_Image_Src_Transition2{
							position:fixed;
							top:50%;
							left:50%;
							transform:translateY(-50%) translateX(-50%) rotateY(180deg);
							width:0%;
							opacity:0.3;
						}
						.Juna_IT_Image_Gallery_Polaroids_Image_Src_Transition3{
							position:fixed;
							top:50%;
							left:50%;
							transform:translateY(-50%) translateX(-50%) rotateX(180deg);
							width:0%;
							opacity:0.3;
						}
						.Juna_IT_Image_Gallery_Polaroids_Image_Src_Transition4{
							position:fixed;
							top:0%;
							left:0%;
							transform:translateY(-50%) translateX(-50%) rotateY(180deg);
							width:0%;
							opacity:0.3;
						}
						.Juna_IT_Image_Gallery_Polaroids_Image_Src_Transition5{
							position:fixed;
							top:0%;
							left:50%;
							transform:translateY(-50%) translateX(-50%) rotateX(180deg);
							width:0%;
							opacity:0.3;
						}
						.Juna_IT_Image_Gallery_Polaroids_Image_Src_Transition6{
							position:fixed;
							top:0%;
							left:100% !important;
							transform:translateY(-50%) translateX(-50%) rotate(-180deg);
							width:0%;
							opacity:0.3;
						}
						.photostack_image nav span.current.flip {
							-webkit-transform: scale(1) rotateY(-180deg) translateZ(-1px);
							transform: scale(1) rotateY(-180deg) translateZ(-1px);
							background: #555;
						}
						.polaroidsDesc::-webkit-scrollbar {
							width: 0.5em;
						}

						.polaroidsDesc::-webkit-scrollbar-track {
							-webkit-box-shadow: inset 0 0 6px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Bg_Color; ?>;
						}

						.polaroidsDesc::-webkit-scrollbar-thumb {
						  background-color: <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Color; ?>;
						  outline: 1px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Color; ?>;
						}
				</style>
					<input class='polaroidsSliderEffect' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Slider_Effect_Type; ?>'>
					<input class='polaroidsSliderSpeedEffect' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Slider_Effect_Speed; ?>'>
					<input class='polaroidsIconWidth' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Size; ?>'>
					<input class='polaroidsImgWidth' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Width; ?>'>
					<input class='polaroidsPopupSpeedEffect' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Effect_Speed; ?>'>
					<input class='polaroidsSliderEffectPauseTime' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Slider_Effect_Pause_Time; ?>'>
					<input class='polaroidsSliderAutoplayShow' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Slider_Autoplay_Show; ?>'>
					<input class='polaroidsHeight2' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Slider_Height; ?>'>
					<input class='polaroidsImgWidth2' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Width; ?>'>
					<input class='polaroidsTitleFontSize2' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Title_Font_Size; ?>'>
					<input class='polaroidsDescFontSize2' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Font_Size; ?>'>
					<input class='polaroidsDescFirstFontSize2' type='text' style='display:none;' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_First_Font_Size; ?>'>
					<img class='polaroidsNextClick' style='width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Size; ?>px;' onclick='polaroidsNextClick()' src=''>
					<img class='polaroidsPrevClick' style='width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Size; ?>px;;' onclick='polaroidsPrevClick()' src=''>
					<input type='text' style='display:none;' class='iconVal' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type; ?>'>
					<input type='text' style='display:none;' class='polImageBorderWidth' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Border_Width; ?>'>
					<div id="wrap_image" style='display:none;' onclick='Juna_IT_Image_Gallery_Polaroids_Big_Closed()' >	
					  <div id="popup_image">
						<span style='top:-50px;' class='delIcon'>
							<i style='color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Color; ?>;font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Size; ?>' class="junaitcontent junaiticons-style <?php echo $Juna_IT_Video_Gallery_Close_Icon;?>"></i>
						</span>
					  </div>
					</div>
					<img class="Juna_IT_Image_Gallery_Polaroids_Image_Src" style='transition:all <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Popup_Slider_Effect_Speed; ?>s;' src=""  />
				
					<div  class="containerJuna">
						<section id="photostack-3_image" class="photostack_image" style="margin-top: 30px;height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Slider_Height; ?>px;background:url('<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Slider_Bg_Image; ?>') <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Slider_Bg_Color; ?>;box-shadow:0px 0px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Slider_Box_Shadow; ?>px;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Slider_Border_Radius; ?>%; ">
							<div class='div_div'>
								<?php
								for($j=0;$j<$Juna_IT_Image_Gallery_Count_Images;$j++)
								{			 		 			
				 		 		?>
									<figure style='width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Width; ?>px;background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Background; ?>;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Big_Image_Border_Radius; ?>%' class='reverse_image figure' onclick = "Juna_IT_Image_Gallery_Polaroids_Big_Clicked('<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>', '<?php echo $j+1; ?>')">
										<img class='imgUrl<?php echo $j+1;?> imgUrl' style='margin:0px;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Border_Radius; ?>%;border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Border_Width; ?>px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Border_Color; ?>;box-shadow:0px 0px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Image_Box_Shadow_Color; ?>;' src="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>" alt="img05"/>
										<figcaption>
											<h2 class="photostack-title_image" style='margin:0px;font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Title_Font_Size; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Title_Font_Family; ?>;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Title_Color; ?>;'><?php echo $Juna_IT_Image_Gallery_Images_Title[$j]; ?></h2>
											<?php
												if($Juna_IT_Image_Gallery_Images_Description[$j] !== '' && $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Show == 'on')
												{
											?>
											<div class="photostack-back_image" style='background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Bg_Color; ?>;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Big_Image_Border_Radius; ?>%'>
												<p class='polaroidsDesc' style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Font_Size; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Font_Family; ?>;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_Color; ?>;'><span style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Desc_First_Font_Size; ?>px;'><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],0,1); ?></span><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],1); ?></p>
											</div>
											<?php
												}
											?>
										</figcaption>
									</figure>
								<?php
								}
								?>
							</div>
						</section>
					</div>
					<script>
						var iconVal = jQuery('.iconVal').val();
						
						for(i=1;i<=18;i++){
							if(iconVal == i){
								jQuery('.polaroidsPrevClick').attr('src',"<?php echo plugins_url('/Images/Icons Image/icon-'.       $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type .'.png',__FILE__); ?>");
								jQuery('.polaroidsNextClick').attr('src',"<?php echo plugins_url('/Images/Icons Image/icon-'.       $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type .'-'. $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_IG_Polaroids_Icon_Type .'.png',__FILE__); ?>");
							}
						}
					</script>
					<script src='<?php echo plugins_url('Scripts/popup.js',__FILE__) ?>'></script>
					<script src='<?php echo plugins_url('Scripts/slider.js',__FILE__) ?>'></script>
					<script src='<?php echo plugins_url('Scripts/popupEffect.js',__FILE__) ?>'></script>
					<script src='<?php echo plugins_url('Scripts/Polaroids.js',__FILE__) ?>'></script>
					<script>
						new Photostack( document.getElementById( 'photostack-3_image' ), {
							callback : function( item ) {
							}
						} );
					</script>
			<?php
				
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Justified')
 		 	{
			?>
				<style>
					.ug-thumb-wrapper.ug-tile .ug-tile-icon.ug-icon-zoom{	
						opacity:<?php echo $Juna_IT_Image_Gallery_Pop_Icon;?> !important;
					}
					.ug-thumb-wrapper.ug-tile .ug-tile-icon.ug-icon-link{
							
					}
					.ug-slider-preloader.ug-loader3{
						width:38px;
						height:38px;
						background-image:url('<?php echo plugins_url('Images/loader-white3.gif',__FILE__);?>');
					}
					
					.ug-tile .ug-textpanel{
						z-index: 5;
						cursor:default;
						opacity:<?php echo $Juna_IT_Image_Gallery_Title_Show;?> !important;
					}
					.ug-gallery-wrapper .ug-textpanel-bg{
						background-color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Title_Bg_Color; ?> !important;
						opacity:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Title_Bg_Opacity)/100; ?> !important;
						filter: alpha(opacity = 40);
						z-index:1;
					}
					.ug-textpanel-textwrapper{
						overflow:hidden;
					}
					.ug-tile .ug-textpanel-title{
						color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Title_Text_Color; ?> !important;
						font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Title_Font_Family; ?> !important;
						font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Title_Font_Size; ?>px !important;
						text-align:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Title_Text_Align; ?>;
						font-weight:bold;
					}
					.ug-thumb-wrapper .ug-thumb-overlay{
						position:absolute;
						top:0px;
						left:0px;
						z-index:3;
						cursor:pointer;
					}
					.ug-thumb-overlay{
						position:relative !important;
						background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Hover_Div_Bg_Color; ?> !important;
						opacity:0 !important;
						transition:all 0.4s !important;
					}
					.ug-thumb-wrapper:hover .ug-thumb-overlay{
						opacity:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Hover_Div_Bg_Color_Op)/100; ?> !important;
					}
					.ug-thumb-wrapper:hover .ug-thumb-image{
						width:140% !important;
						height:140% !important;
						left:-20% !important;
						top:-20% !important;
						opacity<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Hover_Zoom_Op)/100; ?> !important;
						
					}
					.popIcon{
						font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Pop_Icon_Font_Size; ?>px !important;
						color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Color; ?> !important;
						background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Bg_Color; ?> !important;
						padding:10px !important;
						border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Radius; ?>% !important;
						border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Border_Width; ?>px solid <?php echo $Juna_IT_Image_Gallery_Icon_Popup_border_color;?> !important;
					}
					.linkIcon{
						font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Lightbox_Pop_Icon_Font_Size; ?>px !important;
						transform:rotate(-90deg) !important;
						-webkit-transform:rotate(-90deg) !important;
						background:<?php echo $Juna_IT_Image_Gallery_Link_Icon_bg_color ?> !important;
						color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Link_Icon_Color; ?> !important;
						border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Border_Width; ?>px solid <?php echo $Juna_IT_Image_Gallery_Link_Icon_border_color ?> !important;
						padding:10px !important;
						border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Icon_Radius; ?>% !important;
					}	
					.ug-thumb-wrapper.ug-tile{
						display:block;
						position:absolute;
						box-sizing:border-box;
						-moz-box-sizing:border-box;
						overflow:hidden;
						padding:0px;
						margin:0px;
						border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Radius; ?>% !important;
						border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Border_Width; ?>px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Border_Color; ?>;
						box-shadow:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Box_Shadow; ?>px  <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Box_Shadow_Color; ?> !important;
					}					
					#modal_popup_lightbox{
						position:fixed;
						top:0px;
						left:0px;
						width:100%;
						height:100%;
						background:rgba(0,0,0,0.5);
						z-index:99999;
						display:none;
					}
					#lightbox_popup_image_Juna_It_Image_Gallery{
						position:relative;
						width:100%;
						height:100%;
					}
					#lPopup{
						position:relative;
						width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Popup_Image_Width; ?>px;
						margin-left:auto;
						margin-right:auto;
						top:50%;
						transform:translateY(-50%);
						-webkit-transform:translateY(-50%);						
					}
					#lPopup_absolute{
						position:absolute;
						top:50%;
						left:0px;
						width:100%;
						background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Popup_Image_Bg_Color; ?>;						
						border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Image_Border_Width; ?>px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Pop_Image_Border_Color; ?>;
						border-radius:5px;
						transform:translateY(-50%);
						-webkit-transform:translateY(-50%)
					}
					.popTitl{
						color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Popup_Image_Title_Color; ?>;
						font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Popup_Image_Title_Font_Size; ?>px;
						font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Popup_Image_Title_Font_Family; ?>;
						text-align:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Popup_Image_Title_Text_Align; ?>;
					}
					#lPopup_image{
						width:100% !important;
						margin:0px !important;
					}
					#lightboxImageData{
						width:100%;						
					}
					#sliderOptions{
						width:100%;
						position:relative;
					}
					#imgsCount{
						float:left;
						width:70px;
						margin-left:5px;
					}
					#nextPrevAuto{
						float:left;
						width:122px;
						margin-top:-5px;
						margin-left:5%;
					}
					#popupDelClick{
						position:absolute;
						top:-5px;
						right:0px;
						width:30px;						
					}
					.count{
						font-size:16px;
						font-weight:800;
						color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Option_Icons_Color; ?>;
					}
					.slIc{
						display:inline-block !important;
						font-size:10px;
						padding:6px 7px;
						border:1px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Option_Icons_Color; ?>;
						color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Option_Icons_Color; ?>;
						border-radius:50%;
						margin-top:-37px;
						box-shadow:1px 1px 1px;
						cursor:pointer;
					}
					.delImg{
						margin-top:-15px;
						font-size:10px;
						padding:6px 7px;
						border:1px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Option_Icons_Color; ?>;
						color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Option_Icons_Color; ?>;
						border-radius:50%;
						box-shadow:1px 1px 1px;
						cursor:pointer;
					}
					#nextPopupDiv{
						width:45%;
						position:absolute;
						right:0px;
						top:0px;
						z-index:9;
					}
					#prevPopupDiv{
						width:45%;
						position:absolute;
						left:0px;
						top:0px;
						z-index:9;
					}
					.nextCl{
						position:absolute;
						top:50%;
						right:2px;
						width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Icons_Size; ?>px;
						transform:translateY(-50%);
						-webkit-transform:translateY(-50%);
						cursor:pointer;
						opacity:0;
						transition:all 0.3s;
					}
					.prevCl{
						position:absolute;
						top:50%;
						left:2px;
						width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Icons_Size; ?>px;
						transform:translateY(-50%);
						-webkit-transform:translateY(-50%);
						cursor:pointer;
						opacity:0;
						transition:all 0.3s;
					}
					#nextPopupDiv:hover .nextClickSlider{
						opacity:1;
					}
					#prevPopupDiv:hover .prevClickSlider{
						opacity:1;
					}
				</style>
				<input type='text' style='display:none;' class='newTab' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Link_Open_New_Tab; ?>'>
				<input type='text' style='display:none;' class='popIconType' value='<?php echo $Juna_IT_Image_Gallery_Icon_Popup ?>'>
				<input type='text' style='display:none;' class='paddingMobile' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Place_Between_Imgs_Mobile; ?>'>
				<input type='text' style='display:none;' class='themeGalleryPadding' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Theme_Gallery_Padding; ?>'>
				<input type='text' style='display:none;' class='pauseTime' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Effect_Pause_Time; ?>'>
				<input type='text' style='display:none;' class='slIconVal' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Icons_Type; ?>'>
				<div id='modal_popup_lightbox'>
					<div id='lightbox_popup_image_Juna_It_Image_Gallery'>
						<div id='lPopup'>
							<div id='lPopup_absolute'>
								<div id='nextPopupDiv'>
									<img class='nextCl nextClickSlider' src=''>
								</div>
								<div id='prevPopupDiv'>
									<img class='prevCl prevClickSlider' src=''>
								</div>
								<img id='lPopup_image' src='' />
								<div id='lightboxImageData'>
									<h2 class='popTitl'>Lightbox</h2>
									<div id='sliderOptions'>
										<div id='imgsCount'>
											<span class='count countImage'>
												1
											</span>
											<span class='count devide'>
												/
											</span>
											<span class='count allImageCount'>
												8
											</span>
										</div>
										<div id='nextPrevAuto'>
											<i class='slIc prevImg prevClickSlider junaiticons-backward'></i>
											<i class='slIc autoplayImg junaiticons-pause'></i>
											<i class='slIc nextImg nextClickSlider junaiticons-forward' ></i>
										</div>
										<div id='popupDelClick'>
											<i class='delImg junaiticons-close'></i>
										</div>
									</div>
								</div>
							</div>
						</div>
					</div>
				</div>
				<div id="gallery" style="display:none;">
					<?php
					for($j=0;$j<$Juna_IT_Image_Gallery_Count_Images;$j++)
					{	
				 	?>
					<a class="link_link" href="<?php echo $Juna_IT_Image_Gallery_Images_Link[$j];?>" name="<?php echo $Juna_IT_Image_Gallery_Link_New_Tab[$j]; ?>">
						<img alt="<?php echo $Juna_IT_Image_Gallery_Images_Title[$j]; ?>"
						 src="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>"
						 data-image="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>"
						 style="display:none">
					</a>
					<?php
					}
					?>
				</div>
				
				<script src='<?php echo plugins_url('/Scripts/lgallery.min.js',__FILE__) ?>'></script>
				<script src='<?php echo plugins_url('/Scripts/Lightbox-tiles.js',__FILE__) ?>'></script>
				<script type="text/javascript">
					jQuery(document).ready(function(){
						jQuery("#gallery").unitegallery({	
							tiles_type:"<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Tiles_Type; ?>",
							tile_border_color:"#7a7a7a",
							tile_outline_color:"#8B8B8B",
							tile_enable_shadow:true,
							tile_shadow_color:"#8B8B8B",
							tile_overlay_opacity:0.3,
							tile_show_link_icon:<?php echo $Juna_IT_Image_Gallery_Link_Icon;?>,
							tile_image_effect_type:"sepia",
							tile_image_effect_reverse:true,
							tile_enable_textpanel:true,
							lightbox_textpanel_title_color:"e5e5e5",
							tiles_col_width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Width; ?>,		
							tiles_space_between_cols:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Place_Between_Imgs; ?>,
							tiles_justified_space_between:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Place_Between_Imgs; ?>,
							tiles_justified_row_height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Image_Height; ?>								
						});
						var click_click=0;
						jQuery('.autoplayImg').click(function(){
							click_click++
							if(click_click%2 > 0){
								jQuery('.autoplayImg').removeClass('junaiticons-pause');
								jQuery('.autoplayImg').addClass('junaiticons-play');
							}else{
								jQuery('.autoplayImg').removeClass('junaiticons-play');
								jQuery('.autoplayImg').addClass('junaiticons-pause');
							}
						})
						var slIconVal = jQuery('.slIconVal').val();
						
						for(i=1;i<=18;i++){
							if(slIconVal == i){
								jQuery('.prevClickSlider').attr('src',"<?php echo plugins_url('/Images/Icons Image/icon-'.       $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Icons_Type .'.png',__FILE__); ?>");
								jQuery('.nextClickSlider').attr('src',"<?php echo plugins_url('/Images/Icons Image/icon-'.       $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Icons_Type .'-'. $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_It_Lightbox_Slider_Icons_Type .'.png',__FILE__); ?>");
							}
						}
					});
				</script>
				<script type="text/javascript"  src='<?php echo plugins_url('/Scripts/jpopup.js',__FILE__) ?>'></script>
			<?php			
			}
			else if($Juna_IT_Image_Gallery_General_Set[0]->effect_type=='Image Gallery/Image Wall')
 		 	{
			?>
				<style>
					ul.iw_thumbs li div{
						position:absolute;
						top:20px;
						margin-left:10px !important;
						width:550px;
						height:160px;
						padding:0px 10px;
						display:none <?php echo $Juna_IT_Image_Gallery_Description; ?>;
						color:#fff;
						overflow-x:hidden;
						z-index:100;
					}
					.iw_ribbon img{
						position:absolute;
						top:50%;
						left:50%;
						border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Image_Border_Width; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Image_Border_Style; ?> <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Image_Border_Color; ?>;
						box-shadow:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Image_Box_Shadow_Color; ?>;
					}
					.iw_close{
						position:absolute;
						top:3px;
						right:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Size; ?>px;
						width:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Size; ?>px;
						height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Size; ?>px;
						display:none;
						cursor:pointer;
					}
					.wallDescription::-webkit-scrollbar {
						width: 0.5em;
					}
					.wallDescription::-webkit-scrollbar-track {
						-webkit-box-shadow: inset 0 0 6px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Bg_Color; ?>;
					}
					.wallDescription::-webkit-scrollbar-thumb {
						background-color: <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Color; ?>;
						outline: 1px solid <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Color; ?>;
					}
				</style>
				<div class="content" style='background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Bg_Color; ?>;border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Border_Width; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Border_Style; ?> <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Border_Color; ?>;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Border_Radius; ?>px;box-shadow:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Content_Box_Shadow; ?>px;'>
					<div class="iw_wrapper">
						<ul class="iw_thumbs" id="iw_thumbs" style='list-style:none;' >
							<?php
							for($j=0;$j<$Juna_IT_Image_Gallery_Count_Images;$j++)
							{	
							?>
							<li>
								<img src="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>" data-img="<?php echo $Juna_IT_Image_Gallery_Images_URL[$j];?>" style='height:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Height; ?>px;border:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Border_Width; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Border_Style; ?> <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Border_Color; ?>;border-radius:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Border_Radius; ?>%;box-shadow:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Box_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Box_Shadow_Color; ?>;' />
								<div class = 'wallDescription'>
									<h2 style='margin-top:0px;margin-bottom:5px;font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Title_Font_Size; ?>px;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Title_Font_Family; ?>;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Title_Color; ?>;text-shadow:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Title_Text_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Title_Text_Shadow; ?>px <?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Title_Text_Shadow; ?>px;'>
										<?php echo $Juna_IT_Image_Gallery_Images_Title[$j]; ?>
									</h2>
									<p style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Font_Size; ?>px; color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Color; ?>;font-family:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Font_Family; ?>'>
										<span style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_First_Font_Size; ?>px;'><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],0,1); ?></span><?php echo substr($Juna_IT_Image_Gallery_Images_Description[$j],1); ?>
									</p>
								</div>
							</li>
							<?php
							}
							?>
						</ul>
					</div>
					<div id="iw_ribbon" class="iw_ribbon" style='background:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Bg_Color; ?>;opacity:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Transparency)/100; ?>;'>
						<span class="iw_close"><i class='<?php echo $Juna_IT_Image_Wall_Desc_Icon_Type; ?>' style='font-size:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Size; ?>px;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Color; ?>;'></i></span>
						<span class="iw_zoom" style='margin-top:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Size)/2; ?>px;margin-right:<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Size)*2+5; ?>px;color:<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Icon_Color; ?>;'><?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Zoom_Text; ?></span>
					</div>
				</div>
				<input type='text' style='display:none;' class='popAnimSpeed' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Popup_Anim_Speed; ?>'>
				<input type='text' style='display:none;' class='imageAnimSpeed' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Image_Anim_Speed; ?>'>
				<input type='text' style='display:none;' class='descImageHeight' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Image_Height; ?>'>
				<input type='text' style='display:none;' class='descPopHeight' value='<?php echo ($Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Image_Height)*4.3/3; ?>'>
				<input type='text' style='display:none;' class='descHeight' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Image_Height; ?>'>
				<input type='text' style='display:none;' class='descShow' value='<?php echo $Juna_IT_Image_Gallery_Draw_Image_Effect[0]->Juna_IT_Wall_Desc_Show; ?>'>
				<script src='<?php echo plugins_url('/Scripts/jquery.masonry.min.js',__FILE__) ?>'></script>
				<script src='<?php echo plugins_url('/Scripts/wall.js',__FILE__) ?>'></script>
			<?php
			}
 		}
	}
?>