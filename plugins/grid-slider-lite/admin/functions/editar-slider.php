<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_grid_slider_edit_slider($edit_slider){ 

$screen_page = site_url().'/wp-admin/admin.php?page=cyt_create_main_grid_slides';
if(isset($_GET['aba'])){
	$aba = sanitize_text_field($_GET['aba']);
} else {
	$aba = 1;
}

if(isset($_GET['grid'])){
	$grid = sanitize_text_field($_GET['grid']);
} else {
	$grid = '';
}

if(isset($_POST['submit_grid'])){
	$slider_name = sanitize_text_field($_POST['slider_name']);
	if(isset($_POST['slider_status'])){
		$slider_status = sanitize_text_field($_POST['slider_status']);
	} else { $slider_status = ''; }	
	$slider_preview = sanitize_text_field($_POST['slider_preview']);
	$title_color = sanitize_hex_color($_POST['title_color']);
	$title_weight = sanitize_text_field($_POST['title_weight']);
	$letter_spacing = sanitize_text_field($_POST['letter_spacing']);
	$word_spacing = sanitize_text_field($_POST['word_spacing']);
	$enable_caps = sanitize_text_field($_POST['enable_caps']);
	$title_font_default = sanitize_text_field($_POST['title_font_default']);
	$title_standard_family = sanitize_text_field($_POST['title_standard_family']);
	$title_google_family = sanitize_text_field($_POST['title_google_family']);
	$subtitle_color = sanitize_hex_color($_POST['subtitle_color']);
	$subtitle_decoration = sanitize_text_field($_POST['subtitle_decoration']);
	$subtitle_decoration_color = sanitize_hex_color($_POST['subtitle_decoration_color']);
	$subtitle_grid = sanitize_text_field($_POST['subtitle_grid']);
	$subtitle_font_default = $_POST['subtitle_font_default'];
	$subtitle_standard_family = sanitize_text_field($_POST['subtitle_standard_family']);
	$fullscreen_mode = sanitize_text_field($_POST['fullscreen_mode']);
	$layout_width = sanitize_text_field($_POST['layout_width']);
	$width_property = sanitize_text_field($_POST['width_property']);
	$layout_height = sanitize_text_field($_POST['layout_height']);
	$margin_top = sanitize_text_field($_POST['margin_top']);
	$margin_right = sanitize_text_field($_POST['margin_right']);
	$margin_bottom = sanitize_text_field($_POST['margin_bottom']);
	$margin_left = sanitize_text_field($_POST['margin_left']);
	$margin_property = sanitize_text_field($_POST['margin_property']);
	$padding_top = sanitize_text_field($_POST['padding_top']);
	$padding_right = sanitize_text_field($_POST['padding_right']);
	$padding_bottom = sanitize_text_field($_POST['padding_bottom']);
	$padding_left = sanitize_text_field($_POST['padding_left']);
	$transition_mode = sanitize_text_field($_POST['transition_mode']);
	$hover_effects = sanitize_text_field($_POST['hover_effects']);
	$inner_effects = sanitize_text_field($_POST['inner_effects']);
	$inner_shadow = sanitize_text_field($_POST['inner_shadow']);
	$inner_shadow_opacity = sanitize_text_field($_POST['inner_shadow_opacity']);
	$bullets = sanitize_text_field($_POST['bullets']);
	$border = sanitize_text_field($_POST['border']);
	$navigation_style = sanitize_text_field($_POST['navigation_style']);
	$navigation = sanitize_text_field($_POST['navigation']);
	$animate_duration = sanitize_text_field($_POST['animate_duration']);
	$animate_speed = sanitize_text_field($_POST['animate_speed']);
	$auto_play = sanitize_text_field($_POST['auto_play']);
	$fonts_responsive = sanitize_text_field($_POST['fonts_responsive']);
	$large_titles_max = sanitize_text_field($_POST['large_titles_max']);
	$large_titles_min = sanitize_text_field($_POST['large_titles_min']);
	$medium_titles_max = sanitize_text_field($_POST['medium_titles_max']);
	$medium_titles_min = sanitize_text_field($_POST['medium_titles_min']);
	$small_titles_max = sanitize_text_field($_POST['small_titles_max']);
	$small_titles_min = sanitize_text_field($_POST['small_titles_min']);
	$images_smartsize = sanitize_text_field($_POST['images_smartsize']);
	$lightbox_settings = sanitize_text_field($_POST['lightbox_settings']);
	$video_settings = sanitize_text_field($_POST['video_settings']);
	if(isset($_POST['responsive_hide'])){
		$responsive_hide = sanitize_text_field($_POST['responsive_hide']);
	} else { $responsive_hide = ''; }
	
	$grid_settings = array(
		
			'slider_status' => $slider_status,
			'slider_preview' => $slider_preview,
			'title_color' => $title_color,
			'title_weight' => $title_weight,
			'letter_spacing' => $letter_spacing,
			'word_spacing'	 => $word_spacing,
			'enable_caps' => $enable_caps,
			'title_font_default' => $title_font_default,
			'title_standard_family' => $title_standard_family,
			'title_google_family' => $title_google_family,
			'subtitle_color' => $subtitle_color,
			'subtitle_decoration' => $subtitle_decoration,
			'subtitle_decoration_color' => $subtitle_decoration_color,
			'subtitle_grid' => $subtitle_grid,
			'subtitle_font_default' => $subtitle_font_default,
			'subtitle_standard_family' => $subtitle_standard_family,
			'fullscreen_mode' => $fullscreen_mode,
			'layout_width' => $layout_width,
			'width_property' => $width_property,
			'layout_height' => $layout_height,
			'margin_top' => $margin_top,
			'margin_right' => $margin_right,
			'margin_bottom' => $margin_bottom,
			'margin_left' => $margin_left,
			'margin_property' => $margin_property,
			'padding_top' => $padding_top,
			'padding_right' => $padding_right,
			'padding_bottom' => $padding_bottom,
			'padding_left' => $padding_left,
			'transition_mode' => $transition_mode,
			'hover_effects' => $hover_effects,
			'inner_effects' => $inner_effects,
			'inner_shadow' => $inner_shadow,
			'inner_shadow_opacity' => $inner_shadow_opacity,
			'bullets' => $bullets,
			'border' => $border,
			'navigation_style' => $navigation_style,
			'navigation' => $navigation,
			'animate_duration' => $animate_duration,
			'animate_speed' => $animate_speed,
			'auto_play' => $auto_play,
			'fonts_responsive' => $fonts_responsive,
			'large_titles_max' => $large_titles_max,
			'large_titles_min' => $large_titles_min,
			'medium_titles_max' => $medium_titles_max,
			'medium_titles_min' => $medium_titles_min,
			'small_titles_max' => $small_titles_max,
			'small_titles_min' => $small_titles_min,
			'images_smartsize' => $images_smartsize,
			'lightbox_settings' => $lightbox_settings,
			'video_settings' => $video_settings,
			'responsive_hide' => $responsive_hide	
		);
	
	
	update_post_meta( $edit_slider, 'grid_settings', $grid_settings );	
	
	$slider = array(
		  'ID'           => $edit_slider,
		  'post_title'   => $slider_name,		  
	  );
 
	wp_update_post( $slider );

}

if(isset($_POST['submit_grid_grids'])){
	$grid_itens = get_post_meta($edit_slider, 'grid_itens', true);
	cyt_update_grid_positions($grid_itens, $grid, $edit_slider);
}

if( $grid != ''){
	$grid_itens = get_post_meta($edit_slider, 'grid_itens', true);
	$grid_settings = get_post_meta($edit_slider, 'grid_settings', true); // get settings for the slide
	$grid_layout = $grid_itens [$grid]['property']['grid_layout'];
	$grid_type = $grid_itens [$grid]['property']['grid_type'];
?>
<div id="top-mode-panel">
<h3><?php _e('Grid:', GRID_TEXT_DOMAIN); ?> <?php echo $grid+1; ?>  <span class="grid-preview-image" style="background-image: url('<?php echo $image = plugin_dir_url(__FILE__) . "../../images/layout-$grid_layout.png"; ?>');"></span></h3>
</div>
<div id="edit-mode-panel"><?php cyt_get_grid_edit_mode( $edit_slider, $grid, $grid_settings ); ?></div>
<div class="controls-publish">
	<div class="grid-publish">		
		<a href="<?php echo $screen_page.'&edit='.$edit_slider.'&aba=2'; ?>" class="display-link"><span id="close-mode-panel" class="button button-secundary button-hero" data="back"><?php _e('Back to list', GRID_TEXT_DOMAIN); ?></span></a>				
	</div>
	<p class="grid-details">
	<?php _e('Layout:', GRID_TEXT_DOMAIN); ?> <?php echo $grid_layout; ?><br>
	<?php _e('Type:', GRID_TEXT_DOMAIN); ?> <?php echo $grid_type; ?><br>
	<?php _e('Index:', GRID_TEXT_DOMAIN); ?> <?php echo $grid; ?>
	</p>	
</div>
<div id="form-edit-grid" class="">
	<header id="edit-panel-header-wrapper">
		<div id="edit-panel-header">
			<div id="edit-panel-header-menu-button" class="edit-header-button">				
				<span class="arrow-menu-bar dashicons dashicons-arrow-right-alt arrow-active"></span>
				<span class="arrow-menu-bar dashicons dashicons-arrow-left-alt arrow-back" style="display: none;"></span>				
			</div>
			<div id="edit-panel-header-title"><?php _e('Edit panel', GRID_TEXT_DOMAIN); ?></div>
		</div>
	</header>
	<div id="form-edit-grid-content">
	<form method="post" action="<?php echo $screen_page.'&edit='.$edit_slider.'&aba=2'.'&grid='.$grid; ?>" id="grid-form" name="grid-form" class="repeater" enctype="multipart/form-data">
		<?php cyt_get_form_edit_grid( $edit_slider, $grid_itens, $grid ); ?>		
		<div id="publish-changes">
			<button type="submit" class="button button-primary" name="submit_grid_grids" value="save"><?php _e('Save changes', GRID_TEXT_DOMAIN); ?></button>
		</div>
	</form>
	</div>
</div>
<?php } else { ?>
<div id="create_main_grid_slides" class="wrap">	
		<h2 class="wrap-title"><?php _e('Editing slider:', GRID_TEXT_DOMAIN); ?> <?php echo get_the_title($edit_slider); ?> <a href="?page=cyt_create_main_grid_slides" class="add-new-h2"><span class="dashicons dashicons-arrow-left-alt"></span> <?php _e('Sliders', GRID_TEXT_DOMAIN); ?></a></h2>
		<div id="grid-main-nav-bar">
			<a href="<?php echo $screen_page."&edit=$edit_slider&aba=1"; ?>" data-link="slider-settings" class="nav-panel settings active"><i class="dashicons dashicons-admin-tools"></i><?php _e('Slider Settings', GRID_TEXT_DOMAIN); ?></a>
			<a href="<?php echo $screen_page."&edit=$edit_slider&aba=2"; ?>" data-link="grids-slider" class="nav-panel grids"><i class="dashicons dashicons-images-alt"></i><?php _e('Grids', GRID_TEXT_DOMAIN); ?></a>	
			<a href="http://docs.coyotewp.com/grid-sldier-pro/" target="_blank" class="support right unselectable"><i class="dashicons dashicons-editor-help"></i><?php _e('Documentation', GRID_TEXT_DOMAIN); ?></a>
			<span class="right help"><?php _e('Need help? Try these:', GRID_TEXT_DOMAIN); ?></span>			
		</div>
		<div class="clear"></div>		
	<?php if($aba == 1){ // show settings ?>
		<div id="slider-settings" class="panel-content" style="display: block;"><?php echo cyt_grid_slider_settings($edit_slider, $screen_page); ?></div>	
	<?php } elseif($aba == 2){ // show grids ?>
		<div id="grids-slider" class="panel-content" style="display: block;"><?php echo cyt_grid_slider_itens($edit_slider, $screen_page); ?></div>
	<?php } ?>	
	<div class="clear"></div>
</div><!-- end wrap -->
<?php } ?>
    <div class="clear"></div>
<?php	
}		