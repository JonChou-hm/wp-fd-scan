<?php
function cyt_grid_slider($atts) {
    // Attributes
    extract(shortcode_atts(
                    array(
        'id' => '',
                    ), $atts)
    );
    ob_start();
	
	$slider_id = $id;
	$check_id = get_post_status($slider_id); 	

if($check_id){		
	$grid_settings = get_post_meta($slider_id, 'grid_settings', true); // get settings for the slide
    $grid_itens = get_post_meta($slider_id, 'grid_itens', true); // get grids for the slide
	$slider_global_status = $grid_settings['slider_status'];	
	
	if($slider_global_status == 'slider_status_activated'){	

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
		$navigation_style  = $grid_settings['navigation_style'];
		$navigation = $grid_settings['navigation'];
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
		
		$var = $grid_itens;
			$lightbox = NULL;
				if($var){
					$a = 0;
					foreach ( $var as $key => $value ) { 
					
						$grid_layout = $var [$key]['property']['grid_layout']; // get layout number for the grid
						$grid_type = $var [$key]['property']['grid_type']; //  get type for the grid
						$grid_status = $var [$key]['property']['grid_status']; //  get type for the grid					
						if( ($grid_type === 'lightbox-gallery') && ($grid_status === 'activated') ){ $lightbox[$a] = 'lightbox-activated'; }
						$a++;
						
					}
				}
		$video_lightbox = NULL;
				if($var){
					$a = 0;
					foreach ( $var as $key => $value ) { 
					
						$grid_layout = $var [$key]['property']['grid_layout']; // get layout number for the grid
						$grid_type = $var [$key]['property']['grid_type']; //  get type for the grid
						$grid_status = $var [$key]['property']['grid_status']; //  get type for the grid					
						if( ($grid_type === 'videos') && ($grid_status === 'activated') ){ $video_lightbox[$a] = 'video-lightbox-activated'; }
						$a++;
						
					}
				}
		
		?>	
		<style type="text/css">
			#slidershow-<?php echo $slider_id; ?>-content { width: <?php echo $layout_width.$width_property; ?>; height: <?php echo $layout_height; ?>px; margin: <?php echo $custom_margin; ?>; padding: <?php echo $custom_padding; ?>;  }
			#slidershow-<?php echo $slider_id; ?> { width: 100%; height: <?php echo $layout_height; ?>px; }
			#slidershow-<?php echo $slider_id; ?>-content .sy-box { width: 100%; height: <?php echo $layout_height; ?>px; }
		<?php if($navigation_style == 'square'){ ?>	#slidershow-<?php echo $slider_id; ?>-content .sy-box .sy-controls li a:after{ border-radius: 0px; } <?php } ?>
			#slidershow-<?php echo $slider_id; ?>-content .gridslider-title-font-family {  <?php echo $title_weight . $letter_spacing . $word_spacing . $enable_caps . $title_font_default; ?> }
			#slidershow-<?php echo $slider_id; ?>-content .gridslider-subtitle-font-family { <?php echo $subtitle_font_default . $subtitle_font_default; ?>}
			#slidershow-<?php echo $slider_id; ?>-content .coy-effect-shadow { opacity: <?php echo $inner_shadow_opacity; ?>;}
			#slidershow-<?php echo $slider_id; ?>-content .grid-slider { border: <?php echo $border; ?>px solid #ffffff;}
		</style>
		<div id="slidershow-<?php echo $slider_id; ?>-content" class="" >		
			<ul id="slidershow-<?php echo $slider_id; ?>" class="pre-loader-grid">
				<?php 
						if($grid_itens){
							foreach ( $grid_itens as $key => $value ) { 
								$grid_layout = $grid_itens [$key]['property']['grid_layout']; // get layout number for the grid
								$grid_type = $grid_itens [$key]['property']['grid_type']; //  get type for the grid
								$grid_status = $grid_itens [$key]['property']['grid_status']; //  get type for the grid
								if($grid_status == 'activated'){
									
										echo '<li style="display: none;">';
											cyt_get_grids_by_slide( $slider_id, $key );
										echo '</li>';
										
								}
										
							 } 
						}
				?>				
			</ul>
		</div>	
		<?php /*<pre><?php print_r($grid_settings); ?></pre>
		<pre><?php print_r($grid_itens); ?></pre> */ ?>
		
		<script type="text/javascript">
			jQuery(document).ready(function ($) {
				$("#slidershow-<?php echo $slider_id; ?>").delay(2000).removeClass("pre-loader-grid");
				$("#slidershow-<?php echo $slider_id; ?> li").delay(3000).show();
				$("#slidershow-<?php echo $slider_id; ?>").slippry({
						 transition: '<?php echo $transition_mode; ?>', //'fade', 'horizontal', 'vertical'					
						 speed: <?php echo $animate_speed; ?>,
						 pause: <?php echo $animate_duration; ?>,
						 auto: <?php echo $auto_play; ?>,					 
						 autoHover: true,
						 pager: <?php echo $bullets; ?>,
						 controls: <?php echo $navigation; ?>
					});
					
			<?php if ($control_fonts == 'on'){ ?>
				$("#slidershow-<?php echo $slider_id; ?>").coygridfontes ({
								minFontLarge: <?php if ($large_titles_min != '') { echo $large_titles_min; } else { echo '20'; } ?>,
								maxFontLarge: <?php if ($large_titles_max != '') { echo $large_titles_max; } else { echo '48'; } ?>,
								minFontMedium: <?php if ($medium_titles_min != '') { echo $medium_titles_min; } else { echo '16'; } ?>,
								maxFontMedium: <?php if ($medium_titles_max != '') { echo $medium_titles_max; } else { echo '32'; } ?>,
								minFontSmall: <?php if ($small_titles_min != '') { echo $small_titles_min; } else { echo '14'; } ?>,
								maxFontSmall: <?php if ($small_titles_max != '') { echo $small_titles_max; } else { echo '26'; } ?>
								});
			<?php } ?>	
			
					
			});
		</script>

	<?php			
		
		$title_google_family = $grid_settings['title_google_family'];
		$src = "https://fonts.googleapis.com/css?family=$title_google_family";
		if ($title_font_default == 'google') {

			wp_register_style('coygrid_google', "$src", array(), null, 'all');
			wp_enqueue_style('coygrid_google');
		}
	// Register Styles
		wp_register_style('grid_slide_style', plugin_dir_url(__FILE__) . 'css/grid-slide-style.css', false, false); 
		wp_register_style('css_grid', plugin_dir_url(__FILE__) . 'css/css-grid.css', false, false); 
		wp_register_style('css_slippry', plugin_dir_url(__FILE__) . 'css/slippry.css', false, false);
		
		
		wp_enqueue_style('css_grid');
		wp_enqueue_style('grid_slide_style');	
		wp_enqueue_style('css_slippry');
		
	// Register Scripts
		wp_register_script('jquery_slippry', plugin_dir_url(__FILE__) . 'js/slippry.js', false, false, true);
		wp_register_script('jquery_grid_slide', plugin_dir_url(__FILE__) . 'js/grid-slider.js', false, false, true);
		wp_register_script('jquery_grid_fontes', plugin_dir_url(__FILE__) . 'js/grid-fontes.js', false, false, true);		
	   
		wp_enqueue_script('jquery');
		wp_enqueue_script('jquery_slippry');
		wp_enqueue_script('jquery_grid_slide');
		wp_enqueue_script('jquery_grid_fontes');
		
	
		
		
		
	} else {
		 _e('This slideshow has been disabled', GRID_TEXT_DOMAIN); 
	}
} else {
	_e("This slideshow doesn't exist or has been removed", GRID_TEXT_DOMAIN);
}	
        
    /* Get the buffered content into a var */
    $coy_slide = ob_get_contents();
    /* Clean buffer */
    ob_end_clean();
    /* Return the content as usual */
    return $coy_slide;
}
add_shortcode('show-grid-slider', 'cyt_grid_slider');

