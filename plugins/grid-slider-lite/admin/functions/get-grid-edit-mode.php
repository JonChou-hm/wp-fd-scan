<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_get_grid_edit_mode( $grid_id, $grid, $grid_settings ){ 
	
	$var = get_post_meta($grid_id, 'grid_itens', true);
	$grid_layout = $var [$grid]['property']['grid_layout'];
	
	/* ------ Global Customization ------- */
		/* Title */
		$title_weight = 'font-weight: '.$grid_settings['title_weight'].'; ';
		$letter_spacing = 'letter-spacing: '.$grid_settings['letter_spacing'].'px; ';
		$word_spacing = 'word-spacing: '.$grid_settings['word_spacing'].'px; ';
		$enable_caps = $grid_settings['enable_caps'];
		if($enable_caps != 'off'){
			$enable_caps = 'text-transform: uppercase; ';
		} else { $enable_caps = 'text-transform: inherit; '; }
		$title_font_default = $grid_settings['title_font_default'];
		if($title_font_default == 'inherit'){
			$title_font_default = 'font-family: inherit; ';
		} elseif ($title_font_default == 'standart') { 
			$title_standard_family = $grid_settings['title_standard_family'];
			$title_font_default = 'font-family: '.$title_standard_family.'; ';
		} else { 
			$title_google_family = $grid_settings['title_google_family'];
			$title_google_family = str_replace("+"," ",$title_google_family);
			$title_font_default = 'font-family: '.$title_google_family.'; ';
		}
		/* Subtitle */	
		$subtitle_font_default = $grid_settings['subtitle_font_default'];
		if($subtitle_font_default == 'inherit'){
			$subtitle_font_default = 'font-family: inherit; ';
		} else { 
			$subtitle_standard_family = $grid_settings['subtitle_standard_family'];
			$subtitle_font_default = 'font-family: '.$subtitle_standard_family.'; ';
		}
		/* Settings */
		$layout_width = $grid_settings['layout_width'];
		$width_property = $grid_settings['width_property'];
		$layout_height = $grid_settings['layout_height'];
		
		$margin_property = $grid_settings['margin_property'];
		$margin_top = $grid_settings['margin_top'];
		if($margin_top != '-1'){ $m01 = $margin_top.$margin_property; } else { $m01 = 'auto'; }
		$margin_right = $grid_settings['margin_right'];
		if($margin_right != '-1'){ $m02 = $margin_right.$margin_property; } else { $m02 = 'auto'; }
		$margin_bottom = $grid_settings['margin_bottom'];
		if($margin_bottom != '-1'){ $m03 = $margin_bottom.$margin_property; } else { $m03 = 'auto'; }
		$margin_left = $grid_settings['margin_left'];
		if($margin_left != '-1'){ $m04 = $margin_left.$margin_property; } else { $m04 = 'auto'; }	
		$custom_margin = $m01.' '.$m02.' '.$m03.' '.$m04;	
		
		$padding_top = $grid_settings['padding_top'].'px';	
		$padding_right = $grid_settings['padding_right'].'px';
		$padding_bottom = $grid_settings['padding_bottom'].'px';
		$padding_left = $grid_settings['padding_left'].'px';
		$custom_padding = $padding_top.' '.$padding_right.' '.$padding_bottom.' '.$padding_left;
		
		$transition_mode = $grid_settings['transition_mode'];
		$inner_shadow_opacity = $grid_settings['inner_shadow_opacity'];
		$bullets = $grid_settings['bullets'];
		$border = $grid_settings['border'];
		$navigation_style = $navigation_style = $grid_settings['navigation_style'];
		$navigation = $navigation_style = $grid_settings['navigation'];
		$animate_duration = $grid_settings['animate_duration'];
		$animate_speed = $grid_settings['animate_speed'];
		$auto_play = $grid_settings['auto_play'];
		// Fonts
		$control_fonts = $grid_settings['fonts_responsive'];
		$large_titles_max = $grid_settings['large_titles_max'];
		$large_titles_min = $grid_settings['large_titles_min'];
		$medium_titles_max = $grid_settings['medium_titles_max'];
		$medium_titles_min = $grid_settings['medium_titles_min'];
		$small_titles_max = $grid_settings['small_titles_max'];
		$small_titles_min = $grid_settings['small_titles_min'];
		?>
		
		<style type="text/css">
			.content-grid-layout { width: <?php echo $layout_width.$width_property; ?>; height: <?php echo $layout_height; ?>px; margin: <?php echo $custom_margin; ?>; padding: <?php echo $custom_padding; ?>;  }
			.content-grid-layout { width: 100%; height: <?php echo $layout_height; ?>px; }
			
			#edit-mode-panel .gridslider-title-font-family {  <?php echo $title_weight . $letter_spacing . $word_spacing . $enable_caps . $title_font_default; ?> }
			#edit-mode-panel .gridslider-subtitle-font-family { <?php echo $subtitle_font_default . $subtitle_font_default; ?>}
			#edit-mode-panel .coy-effect-shadow { opacity: <?php echo $inner_shadow_opacity; ?>;}
			#edit-mode-panel .grid-slider { border: <?php echo $border; ?>px solid #ffffff;}
		</style>
	<?php
	switch ($grid_layout) {
	 case 1:
        echo cyt_grid_layout_01( $grid_id, $grid );
        break;
	 case 2:
        echo cyt_grid_layout_02( $grid_id, $grid );
        break;
	 case 3:
        echo cyt_grid_layout_03( $grid_id, $grid );
        break;
	 case 4:
        echo cyt_grid_layout_04( $grid_id, $grid );
        break;	
	 case 5:
        echo cyt_grid_layout_05( $grid_id, $grid );
        break;	
	 case 6:
        echo cyt_grid_layout_06( $grid_id, $grid );
        break;	
	 case 7:
        echo cyt_grid_layout_07( $grid_id, $grid );
        break;	
	 case 8:
        echo cyt_grid_layout_08( $grid_id, $grid );
        break;
	 case 9:
        echo cyt_grid_layout_09( $grid_id, $grid );
        break;
	 case 10:
        echo cyt_grid_layout_10( $grid_id, $grid );
        break;	
	 case 11:
        echo cyt_grid_layout_11( $grid_id, $grid );
        break;	
	 case 12:
        echo cyt_grid_layout_12( $grid_id, $grid );
        break;	
	 case 13:
        echo cyt_grid_layout_13( $grid_id, $grid );
        break;
	 case 14:
        echo cyt_grid_layout_14( $grid_id, $grid );
        break;
	 case 15:
        echo cyt_grid_layout_15( $grid_id, $grid );
        break;
	 case 16:
        echo cyt_grid_layout_16( $grid_id, $grid );
        break;	
	 case 17:
        echo cyt_grid_layout_17( $grid_id, $grid );
        break;		
	}

}