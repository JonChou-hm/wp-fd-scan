<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_create_slider($title){ 
	$user = wp_get_current_user();
		$user_id = $user->ID;		
		$grid_settings = array(
			'slider_status' => 'slider_status_activated',
			'slider_preview' => '',
			'title_color' => '#ffffff',
			'title_weight' => 'normal',
			'letter_spacing' => '3',
			'word_spacing'	 => '5',
			'enable_caps' => 'off',
			'title_font_default' => 'inherit',
			'title_standard_family' => 'Arial, Helvetica, sans-serif',
			'title_google_family' => 'Open+Sans',
			'subtitle_color' => '#ffffff',
			'subtitle_decoration' => 'underline',
			'subtitle_decoration_color' => '#ff6a00',
			'subtitle_grid' => 'top-left',
			'subtitle_font_default' => 'inherit',
			'subtitle_standard_family' => 'Arial, Helvetica, sans-serif',
			'fullscreen_mode' => 'no',
			'layout_width' => '100',
			'width_property' => '%',
			'layout_height' => '460',
			'margin_top' => '0',
			'margin_right' => '0',
			'margin_bottom' => '60',
			'margin_left' => '0',
			'margin_property' => 'px',
			'padding_top' => '0',
			'padding_right' => '0',
			'padding_bottom' => '0',
			'padding_left' => '0',
			'transition_mode' => 'slide',
			'hover_effects' => 'off',
			'inner_effects' => 'off',
			'inner_shadow' => 'off',
			'inner_shadow_opacity' => '0.7',
			'bullets' => 'true',
			'border' => '1',
			'navigation_style' => 'round',
			'navigation' => 'true',
			'animate_duration' => '3000',
			'animate_speed' => '1000',
			'auto_play' => 'true',
			'fonts_responsive' => 'on',
			'large_titles_max' => '48',
			'large_titles_min' => '20',
			'medium_titles_max' => '32',
			'medium_titles_min' => '16',
			'small_titles_max' => '26',
			'small_titles_min' => '14',
			'images_smartsize' => 'on',
			'lightbox_settings' => 'on',
			'video_settings' => '01',
			'responsive_hide' => ''
		);		
		// Create post object				
		$args = array(
		  'post_title'    => $title,
		  'post_content'  => '',
		  'post_type' => 'cyt-gridslider',
		  'post_status'   => 'publish',
		  'post_author'   => $user_id,
		  'meta_input'   => array(
				'grid_settings' => $grid_settings,		   
		   )
		);		 
		// Insert the post into the database
		$grid_id = wp_insert_post( $args );		
		$screen_page = site_url().'/wp-admin/admin.php?page=cyt_create_main_grid_slides';
		echo "<script>window.location = '$screen_page&edit=$grid_id';</script>";

}