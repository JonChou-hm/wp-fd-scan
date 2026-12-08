<?php 
if( !defined( 'ABSPATH') ) { exit(); }
function cyt_grid_slider_settings($edit_slider, $screen_page){ 
$var = get_post_meta($edit_slider, 'grid_settings', true); // get settings for the grid
$slider_name = get_the_title($edit_slider);
$slider_status = $var['slider_status'];
$slider_preview = $var['slider_preview'];
$title_color = $var['title_color'];
$title_weight = $var['title_weight'];
$letter_spacing = $var['letter_spacing'];
$word_spacing = $var['word_spacing'];
$enable_caps = $var['enable_caps'];
$title_font_default = $var['title_font_default'];
$title_standard_family = $var['title_standard_family'];
$title_google_family = $var['title_google_family'];
$subtitle_color = $var['subtitle_color'];
$subtitle_decoration = $var['subtitle_decoration'];
$subtitle_decoration_color = $var['subtitle_decoration_color'];
$subtitle_grid = $var['subtitle_grid'];
$subtitle_font_default = $var['subtitle_font_default'];
$subtitle_standard_family = $var['subtitle_standard_family'];
$fullscreen_mode = $var['fullscreen_mode'];
$layout_width = $var['layout_width'];
$width_property = $var['width_property'];
$layout_height = $var['layout_height'];
$margin_top = $var['margin_top'];
$margin_right = $var['margin_right'];
$margin_bottom = $var['margin_bottom'];
$margin_left = $var['margin_left'];
$margin_property = $var['margin_property'];
$padding_top = $var['padding_top'];
$padding_right = $var['padding_right'];
$padding_bottom = $var['padding_bottom'];
$padding_left = $var['padding_left'];
$transition_mode = $var['transition_mode'];
$hover_effects = $var['hover_effects'];
$inner_effects = $var['inner_effects'];
$inner_shadow = $var['inner_shadow'];
$inner_shadow_opacity = $var['inner_shadow_opacity'];
$bullets = $var['bullets'];
$border = $var['border'];
$navigation_style = $var['navigation_style'];
$navigation = $var['navigation'];
$animate_duration = $var['animate_duration'];
$animate_speed = $var['animate_speed'];
$auto_play = $var['auto_play'];
$fonts_responsive = $var['fonts_responsive'];
$large_titles_max = $var['large_titles_max'];
$large_titles_min = $var['large_titles_min'];
$medium_titles_max = $var['medium_titles_max'];
$medium_titles_min = $var['medium_titles_min'];
$small_titles_max = $var['small_titles_max'];
$small_titles_min = $var['small_titles_min'];
$images_smartsize = $var['images_smartsize'];
$lightbox_settings = $var['lightbox_settings'];
$video_settings = $var['video_settings'];
$responsive_hide = $var['responsive_hide'];

if(empty($responsive_hide)){
	$responsive_hide = array(); 
}
?>
<form method="post" action="<?php echo $screen_page."&edit=$edit_slider"; ?>" id="grid-form" name="grid-form" class="repeater" enctype="multipart/form-data">
<div class="grid-box grid-settings">
	<h3 class="header medium"><?php _e('Slider Settings', GRID_TEXT_DOMAIN); ?></h3>
	<div class="inner">
		<ul class="grid-settings-sidebar">
			<li data-link="general" class="nav-subpanel active">
				<i class="dashicons dashicons-admin-generic"></i>
				<strong><?php _e('General', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="typography" class="nav-subpanel">
				<i class="dashicons dashicons-art"></i>
				<strong><?php _e('Typography', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="fontsresponsive" class="nav-subpanel">
				<i class="dashicons dashicons-editor-textcolor"></i>
				<strong><?php _e('Fonts Responsive', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="layout" class="nav-subpanel">
				<i class="dashicons dashicons-editor-distractionfree"></i>
				<strong><?php _e('Layout', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="appearance" class="nav-subpanel">
				<i class="dashicons dashicons-admin-appearance"></i>
				<strong><?php _e('Appearance', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="default" class="nav-subpanel">
				<i class="dashicons dashicons-admin-settings"></i>
				<strong><?php _e('Default Options', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="responsive" class="nav-subpanel">
				<i class="dashicons dashicons-smartphone"></i>
				<strong><?php _e('Responsive', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="smartsize" class="nav-subpanel">
				<i class="dashicons dashicons-images-alt2"></i>
				<strong><?php _e('Images Settings', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="lightbox_settings" class="nav-subpanel">
				<i class="dashicons dashicons-editor-expand"></i>
				<strong><?php _e('Lightbox Settings', GRID_TEXT_DOMAIN); ?></strong>
			</li>
			<li data-link="video_settings" class="nav-subpanel">
				<i class="dashicons dashicons-video-alt3"></i>
				<strong><?php _e('Video Settings', GRID_TEXT_DOMAIN); ?></strong>
			</li>
		</ul>
		<div class="grid-settings-contents">
			<div id="sub-general" class="sub-panel" style="display: block;">
				<div class="box-section">
					<h3 class="header-section"><?php _e('General', GRID_TEXT_DOMAIN); ?></h3>
					<div style="padding: 20px 30px;">	
						<h3><?php _e('Slider Status', GRID_TEXT_DOMAIN); ?></h3>
						<input type="hidden" value="slider_status_disabled" name="slider_status">
						<ul class="control-wrap" style="padding: 0px;">	        
							<li class="dimension-wrap">
								<p id="label-text-status"><?php _e('Disabled', GRID_TEXT_DOMAIN); ?></p>
							</li>
							<li class="dimension-wrap">
								<label class="switch">
								  <input type="checkbox" name="slider_status" value="slider_status_activated"  <?php if ($slider_status == 'slider_status_activated'){echo 'checked="checked"';}?>>
								  <span class="slider round"></span>
								</label>	                
							</li>						 
							<li class="dimension-wrap">
								<p id="label-text-status"><?php _e('Activated', GRID_TEXT_DOMAIN); ?></p>
							</li>	
						</ul>	
						<h3><?php _e('Slider Name', GRID_TEXT_DOMAIN); ?></h3>
						<input type="text" class="" name="slider_name" value="<?php echo $slider_name; ?>" autocomplete="off" />
						
						<h3><?php _e('Slide Thumbnail', GRID_TEXT_DOMAIN); ?></h3>
						 <div class="attachment-preview-image"> 
							<div class="divpreview"<?php if( $slider_preview != '' ){ ?> style="background-image: url('<?php echo $slider_preview; ?>');"  <?php } ?>></div>
							<input type="button" class="button image-upload-button" value="Upload" />
							<input type="text" class="widefat image-url" name="slider_preview" value="<?php echo $slider_preview; ?>" />
						 </div>
					</div>
				</div>	
			</div>	
			<div id="sub-typography" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Typography Title', GRID_TEXT_DOMAIN); ?></h3>
					<div style="padding: 20px 30px;">	        
							<h3><?php _e('Title color', GRID_TEXT_DOMAIN); ?></h3>
							<label><?php _e('Select color:', GRID_TEXT_DOMAIN); ?></label>
							<input type="text" class="gridslider-color-field" name="title_color" value="<?php echo $title_color; ?>" />
							<h3><?php _e('Font Weight', GRID_TEXT_DOMAIN); ?></h3>
							<label><?php _e('Select an option.', GRID_TEXT_DOMAIN); ?></label>							
							<select id="title_weight" name="title_weight">
                                    <option id="0" value="normal" <?php if($title_weight == 'normal'){echo 'selected="selected"';}?>><?php _e('Normal', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="1" value="bold" <?php if($title_weight == 'bold'){echo 'selected="selected"';}?>><?php _e('Bold', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="2" value="bolder" <?php if($title_weight == 'bolder'){echo 'selected="selected"';}?>><?php _e('Bolder', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="3" value="lighter" <?php if($title_weight == 'lighter'){echo 'selected="selected"';}?>><?php _e('Lighter', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="4" value="100" <?php if($title_weight == '100'){echo 'selected="selected"';}?>>100</option>
                                    <option id="5" value="200" <?php if($title_weight == '200'){echo 'selected="selected"';}?>>200</option>
                                    <option id="6" value="300" <?php if($title_weight == '300'){echo 'selected="selected"';}?>>300</option>
                                    <option id="7" value="400" <?php if($title_weight == '400'){echo 'selected="selected"';}?>>400</option>
                                    <option id="8" value="500" <?php if($title_weight == '500'){echo 'selected="selected"';}?>>500</option>
                                    <option id="9" value="600" <?php if($title_weight == '600'){echo 'selected="selected"';}?>>600</option>
                                    <option id="10" value="700" <?php if($title_weight == '700'){echo 'selected="selected"';}?>>700</option>
                                    <option id="11" value="800" <?php if($title_weight == '800'){echo 'selected="selected"';}?>>800</option>
                                    <option id="12" value="900" <?php if($title_weight == '900'){echo 'selected="selected"';}?>>900</option>
                                    <option id="13" value="inherit" <?php if($title_weight == 'inherit'){echo 'selected="selected"';}?>><?php _e('inherit', GRID_TEXT_DOMAIN); ?></option>
                            </select>							
							<h3><?php _e('Text Spacing', GRID_TEXT_DOMAIN); ?></h3>
							<p><?php _e('You can type values positive or negative values.', GRID_TEXT_DOMAIN); ?></p>
                            <p>
                                <label>
                                    <?php _e('Letter spacing', GRID_TEXT_DOMAIN); ?>
									<input id="letter_spacing" name="letter_spacing" min="-9999" max="9999" step="1" type="number" class="dimension" value="<?php echo $letter_spacing; ?>">	
                                </label>
                            </p>
                            <p>
                                <label>
                                    <?php _e('Word spacing', GRID_TEXT_DOMAIN); ?>
									<input id="word_spacing" name="word_spacing" min="-9999" max="9999" step="1" type="number" class="dimension" value="<?php echo $word_spacing; ?>">	
                                </label>
                            </p>							
							<h3><?php _e('Enable Caps', GRID_TEXT_DOMAIN); ?></h3>                           
                            <p><?php _e('To enable select ON.', GRID_TEXT_DOMAIN); ?></p>
                            <p>
                                <select id="enable_caps" name="enable_caps" >
									<option value="off" <?php if (!empty($enable_caps) && ($enable_caps === 'off')) { echo 'selected="selected"'; } ?> /><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
									<option value="on" <?php if (!empty($enable_caps) && ($enable_caps === 'on')) { echo 'selected="selected"'; } ?> /><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
                                </select>
                            </p>							
							<h3><?php _e('Font Family - Choose an option', GRID_TEXT_DOMAIN); ?></h3>                           
                            <p>
                                <label class="coy-label">
                                    <input type="radio" name="title_font_default" value="inherit" data="radio-01" class="font_default" <?php if($title_font_default == 'inherit'){echo 'checked="checked"';}?> /> <?php _e('Inherit the theme', GRID_TEXT_DOMAIN); ?>
                                </label>
                                <label class="coy-label">
                                    <input type="radio" name="title_font_default" value="standart" data="radio-02" class="font_default" <?php if($title_font_default == 'standart'){echo 'checked="checked"';}?> /> <?php _e('Standard Fonts', GRID_TEXT_DOMAIN); ?>
                                </label>
                                <label class="coy-label">
                                    <input type="radio" name="title_font_default" value="google" data="radio-03" class="font_default" <?php if($title_font_default == 'google'){echo 'checked="checked"';}?> /> <?php _e('Google Fonts', GRID_TEXT_DOMAIN); ?>
                                </label>
                            </p>
							<div id="radio-01" class="hide-it radio-font_default" <?php if($title_font_default == 'inherit'){ echo 'style="display: block;"'; } ?>></div>
							<div id="radio-02" class="hide-it radio-font_default" <?php if($title_font_default == 'standart'){ echo 'style="display: block;"'; } ?>>
								<h3><?php _e('Standard Fonts', GRID_TEXT_DOMAIN); ?></h3>								
								<p>
									<strong><?php _e('Select Font Family', GRID_TEXT_DOMAIN); ?></strong><br />
									<select class="select of-input" name="title_standard_family" id="standard_family">
										<?php cyt_grid_slider_select_return_standart_fonts($title_standard_family); ?>
									</select>
								</p>
							</div>
							<div id="radio-03" class="hide-it radio-font_default" <?php if($title_font_default == 'google'){ echo 'style="display: block;"'; } ?>>
								<h3><?php _e('Google Fonts', GRID_TEXT_DOMAIN); ?></h3> 								
								<p>
									<strong><?php _e('Select Font Family', GRID_TEXT_DOMAIN); ?></strong><br />
									<?php $response = wp_remote_get( 'https://www.googleapis.com/webfonts/v1/webfonts?key=AIzaSyCpfnm5kVng8hhP_jnAnnTXVP7MEUM89-k' ); 
									//var_dump($response);
									echo '<pre>';
									//print_r($response);
									echo '</pre>';
									?>
									<select class="select of-input" name="title_google_family" id="google_family">                                
										<?php cyt_grid_slider_select_return_google_fonts($title_google_family); ?>
									</select>
								</p>
								<p><?php _e('Search and preview fonts: ', GRID_TEXT_DOMAIN); ?> <a href="https://fonts.google.com/" target="_blank"><?php _e('Click Here', GRID_TEXT_DOMAIN); ?></a></p>
                            </div>							
					</div>	
				</div>	
				<div class="box-section">
					<h3 class="header-section"><?php _e('Typography Subtitle', GRID_TEXT_DOMAIN); ?></h3>
					<div style="padding: 20px 30px;">	        
							<h3><?php _e('Subtitle color', GRID_TEXT_DOMAIN); ?></h3>
							<label><?php _e('Select color:', GRID_TEXT_DOMAIN); ?></label>
							<input type="text" class="gridslider-color-field" name="subtitle_color" value="<?php echo $subtitle_color; ?>" />
														
							<h3><?php _e('Subtitles decoration', GRID_TEXT_DOMAIN); ?></h3>
							<select name="subtitle_decoration" class="dimension-property">
										<option value="none" <?php if($subtitle_decoration == 'none'){echo 'selected="selected"';}?>><?php _e('None', GRID_TEXT_DOMAIN); ?></option>
										<option value="underline" <?php if($subtitle_decoration == 'underline'){echo 'selected="selected"';}?>><?php _e('Underline', GRID_TEXT_DOMAIN); ?></option>
										<option value="fill" <?php if($subtitle_decoration == 'fill'){echo 'selected="selected"';}?>><?php _e('Fill', GRID_TEXT_DOMAIN); ?></option>								
							</select>							
							<h3><?php _e('Secundary color', GRID_TEXT_DOMAIN); ?></h3>
							<label><?php _e('Select color:', GRID_TEXT_DOMAIN); ?></label>
							<input type="text" class="gridslider-color-field" name="subtitle_decoration_color" value="<?php echo $subtitle_decoration_color; ?>" />							
							<h3><?php _e('Subtitles grid', GRID_TEXT_DOMAIN); ?></h3>
							<select name="subtitle_grid" class="dimension-property">										
										<option value="top-left" <?php if($subtitle_grid == 'top-left'){echo 'selected="selected"';}?>><?php _e('Top Left', GRID_TEXT_DOMAIN); ?></option>
										<option value="top-right" <?php if($subtitle_grid == 'top-right'){echo 'selected="selected"';}?>><?php _e('Top Right', GRID_TEXT_DOMAIN); ?></option>
										<option value="above-title" <?php if($subtitle_grid == 'above-title'){echo 'selected="selected"';}?>><?php _e('Above Title', GRID_TEXT_DOMAIN); ?></option>								
							</select>							
							<h3><?php _e('Font Family - Choose an option', GRID_TEXT_DOMAIN); ?></h3>
                            <p>
                                <label class="coy-label">
                                    <input type="radio" name="subtitle_font_default" value="inherit" data="radio2-01" class="sub_font_default" <?php if($subtitle_font_default == 'inherit'){echo 'checked="checked"';}?> /> <?php _e('Inherit the theme', GRID_TEXT_DOMAIN); ?>
                                </label>
                                <label class="coy-label">
                                    <input type="radio" name="subtitle_font_default" value="standart" data="radio2-02" class="sub_font_default" <?php if($subtitle_font_default == 'standart'){echo 'checked="checked"';}?> /> <?php _e('Standard Fonts', GRID_TEXT_DOMAIN); ?>
                                </label>                                
                            </p>
							<div id="radio2-01" class="hide-it radio-sub-font_default" style="display: block;"></div>
							<div id="radio2-02" class="hide-it radio-sub-font_default">
								<h3><?php _e('Standard Fonts', GRID_TEXT_DOMAIN); ?></h3>								
								<p>
									<strong><?php _e('Select Font Family', GRID_TEXT_DOMAIN); ?></strong><br />
									<select class="select of-input" name="subtitle_standard_family" id="standard_family">
										<?php cyt_grid_slider_select_return_standart_fonts($subtitle_standard_family); ?>
									</select>
								</p>
							</div>													
					</div>	
				</div>				
			</div>	
			<div id="sub-fontsresponsive" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Fonts Responsive', GRID_TEXT_DOMAIN); ?></h3>															
						<ul class="control-wrap">	        
							<li>
								<h3><?php _e('Enable responsive fonts', GRID_TEXT_DOMAIN); ?></h3>
								<p><?php _e('Select an option', GRID_TEXT_DOMAIN); ?></p>	
							</li>
							<li class="dimension-wrap">									
								<select name="fonts_responsive">
									<option value="on" <?php if($fonts_responsive == 'on'){echo 'selected="selected"';}?>><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
									<option value="off" <?php if($fonts_responsive == 'off'){echo 'selected="selected"';}?>><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
								</select>  
							</li>							
						</ul>
						<ul class="control-wrap">
							<li>
								<h3><?php _e('Large Titles', GRID_TEXT_DOMAIN); ?></h3>
							</li>
							<li class="dimension-wrap">
								<span class="dimension-label"><?php _e('Maximum Size', GRID_TEXT_DOMAIN); ?></span>								
								<input name="large_titles_max" min="1" max="999" step="1" type="number" class="dimension" value="<?php echo $large_titles_max; ?>">
								<br /><em><?php _e('Default value: 48', GRID_TEXT_DOMAIN); ?></em>		
							</li>
							 <li class="dimension-wrap">
								<span class="dimension-label"><?php _e('Minimum Size', GRID_TEXT_DOMAIN); ?></span>								
								<input name="large_titles_min" min="1" max="999" step="1" type="number" class="dimension" value="<?php echo $large_titles_min; ?>">
								<br /><em><?php _e('Default value: 20', GRID_TEXT_DOMAIN); ?></em>								
							</li>						
						</ul>
						<ul class="control-wrap">
							<li>
								<h3><?php _e('Medium Titles', GRID_TEXT_DOMAIN); ?></h3>
							</li>
							<li class="dimension-wrap">
								<span class="dimension-label"><?php _e('Maximum Size', GRID_TEXT_DOMAIN); ?></span>								
								<input name="medium_titles_max" min="1" max="999" step="1" type="number" class="dimension" value="<?php echo $medium_titles_max; ?>">
								<br /><em><?php _e('Default value: 32', GRID_TEXT_DOMAIN); ?></em>		
							</li>
							 <li class="dimension-wrap">
								<span class="dimension-label"><?php _e('Minimum Size', GRID_TEXT_DOMAIN); ?></span>								
								<input name="medium_titles_min" min="1" max="999" step="1" type="number" class="dimension" value="<?php echo $medium_titles_min; ?>">
								<br /><em><?php _e('Default value: 16', GRID_TEXT_DOMAIN); ?></em>								
							</li>						
						</ul>
						<ul class="control-wrap">
							<li>
								<h3><?php _e('Small Titles', GRID_TEXT_DOMAIN); ?></h3>
							</li>
							<li class="dimension-wrap">
								<span class="dimension-label"><?php _e('Maximum Size', GRID_TEXT_DOMAIN); ?></span>								
								<input name="small_titles_max" min="1" max="999" step="1" type="number" class="dimension" value="<?php echo $small_titles_max; ?>">
								<br /><em><?php _e('Default value: 26', GRID_TEXT_DOMAIN); ?></em>		
							</li>
							 <li class="dimension-wrap">
								<span class="dimension-label"><?php _e('Minimum Size', GRID_TEXT_DOMAIN); ?></span>								
								<input name="small_titles_min" min="1" max="999" step="1" type="number" class="dimension" value="<?php echo $small_titles_min; ?>">
								<br /><em><?php _e('Default value: 14', GRID_TEXT_DOMAIN); ?></em>								
							</li>						
						</ul>					
				</div>	
			</div>	
			<div id="sub-layout" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Fullscreen mode', GRID_TEXT_DOMAIN); ?></h3>					
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
						<p><?php _e('Activating this, the slider will adapt to the full width and height of the screen', GRID_TEXT_DOMAIN); ?></p>	
						<p class="grid-admin-alert"><?php _e('Coming soon!', GRID_TEXT_DOMAIN); ?></p>	
							<select name="" class="dimension-property" disabled>
										<option value="no"><?php _e('No', GRID_TEXT_DOMAIN); ?></option>
										<option value="yes"><?php _e('Yes', GRID_TEXT_DOMAIN); ?></option>								
							</select>
							<input type="hidden" name="fullscreen_mode" value="no">
						</li>	
					</ul>	
				</div>
				<div class="box-section">
					<h3 class="header-section"><?php _e('Width', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<p><?php _e('Container Width', GRID_TEXT_DOMAIN); ?></p>							
							<input name="layout_width" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $layout_width; ?>">	                
						</li>						 
						<li class="dimension-wrap">
							<select name="width_property" class="dimension-property">	
								<option value="%" <?php if($width_property == '%'){echo 'selected="selected"';}?>>%</option>
								<option value="px" <?php if($width_property == 'px'){echo 'selected="selected"';}?>>px</option>
							</select>
						</li>	
					</ul>
				</div>	
				<div class="box-section">
					<h3 class="header-section"><?php _e('Height', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<p><?php _e('Container Height (px)', GRID_TEXT_DOMAIN); ?></p>
							<input name="layout_height" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $layout_height; ?>">	                
						</li>
					</ul>
				</div>
				<div class="box-section">
					<h3 class="header-section"><?php _e('Custom Margin', GRID_TEXT_DOMAIN); ?></h3>
					<p style="padding: 0px 30px;"><?php _e('Use', GRID_TEXT_DOMAIN); ?> -1 = auto. <?php _e('To center use left margin = -1 and right margin = -1', GRID_TEXT_DOMAIN); ?></p>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Top', GRID_TEXT_DOMAIN); ?></span>
							<input name="margin_top" min="-1" max="9999" step="1" type="number" class="dimension" value="<?php echo $margin_top; ?>">	                
						</li>
						 <li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Right', GRID_TEXT_DOMAIN); ?></span>
							<input name="margin_right" min="-1" max="9999" step="1" type="number" class="dimension" value="<?php echo $margin_right; ?>">	                
						</li>	
						<li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Bottom', GRID_TEXT_DOMAIN); ?></span>
							<input name="margin_bottom" min="-1" max="9999" step="1" type="number" class="dimension" value="<?php echo $margin_bottom; ?>">	                
						</li>
						<li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Left', GRID_TEXT_DOMAIN); ?></span>
							<input name="margin_left" min="-1" max="9999" step="1" type="number" class="dimension" value="<?php echo $margin_left; ?>">	                
						</li>
						<li class="dimension-wrap">
							<select name="margin_property" class="dimension-property">
								<option value="px" <?php if($margin_property == 'px'){echo 'selected="selected"';}?>>px</option>
								<option value="%" <?php if($margin_property == '%'){echo 'selected="selected"';}?>>%</option>
							</select>
						</li>	
					</ul>
				</div>	
				<div class="box-section">
					<h3 class="header-section"><?php _e('Custom Padding', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Top', GRID_TEXT_DOMAIN); ?> (px)</span>
							<input name="padding_top" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $padding_top; ?>">	                
						</li>
						 <li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Right', GRID_TEXT_DOMAIN); ?> (px)</span>
							<input name="padding_right" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $padding_right; ?>">	                
						</li>	
						<li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Bottom', GRID_TEXT_DOMAIN); ?> (px)</span>
							<input name="padding_bottom" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $padding_bottom; ?>">	                
						</li>
						<li class="dimension-wrap">
							<span class="dimension-label"><?php _e('Left', GRID_TEXT_DOMAIN); ?> (px)</span>
							<input name="padding_left" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $padding_left; ?>">	                
						</li>							
					</ul>
				</div>	
			</div>
			<div id="sub-appearance" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Transition Mode', GRID_TEXT_DOMAIN); ?></h3>
					<p style="padding: 0px 30px;"><?php _e('Select an option', GRID_TEXT_DOMAIN); ?></p>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="transition_mode">
								<option value="horizontal" <?php if($transition_mode == 'horizontal'){echo 'selected="selected"';}?>><?php _e('Horizontal', GRID_TEXT_DOMAIN); ?></option>
								<option value="fade" <?php if($transition_mode == 'fade'){echo 'selected="selected"';}?>><?php _e('Fade', GRID_TEXT_DOMAIN); ?></option> 
								<option value="vertical" <?php if($transition_mode == 'vertical'){echo 'selected="selected"';}?>><?php _e('Vertical', GRID_TEXT_DOMAIN); ?></option> 
							</select>
						</li>	
					</ul>
				</div>		
				<div class="box-section">
					<h3 class="header-section"><?php _e('Hover Effects', GRID_TEXT_DOMAIN); ?></h3>
					<p style="padding: 0px 30px;"><?php _e('Select an option', GRID_TEXT_DOMAIN); ?></p>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="hover_effects">
								<option value="off" <?php if($hover_effects == 'off'){echo 'selected="selected"';}?>><?php _e('None', GRID_TEXT_DOMAIN); ?></option>
								<option value="zoom-in" <?php if($hover_effects == 'zoom-in'){echo 'selected="selected"';}?>><?php _e('Zoom In', GRID_TEXT_DOMAIN); ?></option>
								<option value="zoom-out" <?php if($hover_effects == 'zoom-out'){echo 'selected="selected"';}?>><?php _e('Zoom Out', GRID_TEXT_DOMAIN); ?></option>
								<option value="zoom-rotate-left" <?php if($hover_effects == 'zoom-rotate-left'){echo 'selected="selected"';}?>><?php _e('Zoom Rotate Left', GRID_TEXT_DOMAIN); ?></option>
								<option value="zoom-rotate-right" <?php if($hover_effects == 'zoom-rotate-right'){echo 'selected="selected"';}?>><?php _e('Zoom Rotate Right', GRID_TEXT_DOMAIN); ?></option>
							</select>
						</li>	
					</ul>
				</div>	
				<div class="box-section">
					<h3 class="header-section"><?php _e('Inner Effects', GRID_TEXT_DOMAIN); ?></h3>
					<p style="padding: 0px 30px;"><?php _e('Select an option', GRID_TEXT_DOMAIN); ?></p>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="inner_effects">
								<option value="off" <?php if($inner_effects == 'off'){echo 'selected="selected"';}?>><?php _e('None', GRID_TEXT_DOMAIN); ?></option>
								<option value="grayscale-in" <?php if($inner_effects == 'grayscale-in'){echo 'selected="selected"';}?>><?php _e('Gray Scale In', GRID_TEXT_DOMAIN); ?></option>
								<option value="grayscale-out" <?php if($inner_effects == 'grayscale-out'){echo 'selected="selected"';}?>><?php _e('Gray Scale Out', GRID_TEXT_DOMAIN); ?></option>
								<option value="sepia-in" <?php if($inner_effects == 'sepia-in'){echo 'selected="selected"';}?>><?php _e('Sepia In', GRID_TEXT_DOMAIN); ?></option>
								<option value="sepia-out" <?php if($inner_effects == 'sepia-out'){echo 'selected="selected"';}?>><?php _e('Sepia Out', GRID_TEXT_DOMAIN); ?></option>
							</select>  
						</li>	
					</ul>
				</div>	
				<div class="box-section">
					<h3 class="header-section"><?php _e('Inner Shadow', GRID_TEXT_DOMAIN); ?></h3>
					<p style="padding: 0px 30px;"><?php _e('Select an option', GRID_TEXT_DOMAIN); ?></p>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="inner_shadow">								
								<option value="off" <?php if($inner_shadow == 'off'){echo 'selected="selected"';}?>><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
								<option value="on" <?php if($inner_shadow == 'on'){echo 'selected="selected"';}?>><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
							</select>  
						</li>	
					</ul>
					<p style="padding: 0px 30px;"><?php _e('Transparency', GRID_TEXT_DOMAIN); ?></p>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<input name="inner_shadow_opacity" min="0" max="1" step="0.1" type="number" class="dimension" value="<?php echo $inner_shadow_opacity; ?>">							 
						</li>	
					</ul>
				</div>	
				<div class="box-section">
					<h3 class="header-section"><?php _e('Show Bullets', GRID_TEXT_DOMAIN); ?></h3>
					<p style="padding: 0px 30px;"><?php _e('Select an option', GRID_TEXT_DOMAIN); ?></p>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="bullets">
								<option value="true" <?php if($bullets == 'true'){echo 'selected="selected"';}?>><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
								<option value="false" <?php if($bullets == 'false'){echo 'selected="selected"';}?>><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
							</select>  
						</li>	
					</ul>
				</div>
				<div class="box-section">
					<h3 class="header-section"><?php _e('Borders', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<input name="border" min="0" max="10" step="1" type="number" class="dimension" value="<?php echo $border; ?>">	 							
						</li>	
					</ul>
				</div>
				<div class="box-section">
					<h3 class="header-section"><?php _e('Navigation Style', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="navigation_style">
								<option value="round" <?php if($navigation_style == 'round'){echo 'selected="selected"';}?>><?php _e('Round', GRID_TEXT_DOMAIN); ?></option>
								<option value="square" <?php if($navigation_style == 'square'){echo 'selected="selected"';}?>><?php _e('Square', GRID_TEXT_DOMAIN); ?></option> 
							</select>  							
						</li>	
					</ul>
				</div>
				<div class="box-section">
					<h3 class="header-section"><?php _e('Show Navigation', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="navigation">
								<option value="true" <?php if($navigation == 'true'){echo 'selected="selected"';}?>><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
								<option value="false" <?php if($navigation == 'false'){echo 'selected="selected"';}?>><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
							</select>  							
						</li>	
					</ul>
				</div>
			
			
			</div>
			<div id="sub-default" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Animate Duration', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<p><?php _e('The default is 3000, enter only numbers', GRID_TEXT_DOMAIN); ?></p>
							<input name="animate_duration" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $animate_duration; ?>">								
						</li>	
					</ul>
				</div>
				<div class="box-section">
					<h3 class="header-section"><?php _e('Animate Speed', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<p><?php _e('The default is 1000, enter only numbers', GRID_TEXT_DOMAIN); ?></p>
							<input name="animate_speed" min="0" max="9999" step="1" type="number" class="dimension" value="<?php echo $animate_speed; ?>">								
						</li>	
					</ul>
				</div>
				<div class="box-section">
					<h3 class="header-section"><?php _e('Auto Play', GRID_TEXT_DOMAIN); ?></h3>
					<ul class="control-wrap">	        
						<li class="dimension-wrap">
							<select name="auto_play">
								<option value="true" <?php if($auto_play == 'true'){echo 'selected="selected"';}?>><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
								<option value="false" <?php if($auto_play == 'false'){echo 'selected="selected"';}?>><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
							</select>  
						</li>	
					</ul>
				</div>
			
			</div>
			<div id="sub-responsive" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Hide on devices', GRID_TEXT_DOMAIN); ?></h3>
					   <ul class="control-wrap">	        
							<li class="dimension-wrap responsive-device">
                                <label class="coy-label">
								<span class="dashicons dashicons-smartphone"></span>
                                    <input type="checkbox" name="responsive_hide[]" value="smartphone" <?php if (in_array("smartphone", $responsive_hide)){echo 'checked="checked"';}?> /> <?php _e('Hide on smartphone', GRID_TEXT_DOMAIN); ?>
                                </label>
							</li>
							<li class="dimension-wrap responsive-device">							
                                <label class="coy-label">
								<span class="dashicons dashicons-tablet"></span>
                                    <input type="checkbox" name="responsive_hide[]" value="tablet" <?php if (in_array("tablet", $responsive_hide)){echo 'checked="checked"';}?> /> <?php _e('Hide on tablet', GRID_TEXT_DOMAIN); ?>
                                </label>
							</li>
							<li class="dimension-wrap responsive-device">		
                                <label class="coy-label">
								<span class="dashicons dashicons-laptop"></span>
                                    <input type="checkbox" name="responsive_hide[]" value="laptop"  <?php if (in_array("laptop", $responsive_hide)){echo 'checked="checked"';}?> /> <?php _e('Hide in laptop', GRID_TEXT_DOMAIN); ?>
                                </label>
							</li>
							<li class="dimension-wrap responsive-device">		
								<label class="coy-label">
								<span class="dashicons dashicons-desktop"></span>
                                    <input type="checkbox" name="responsive_hide[]" value="desktop"  <?php if (in_array("desktop", $responsive_hide)){echo 'checked="checked"';}?> /> <?php _e('Hide in desktop', GRID_TEXT_DOMAIN); ?>
                                </label>
							</li>                           
						</ul>				
				</div>
			
			</div>
			<div id="sub-smartsize" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Images Settings', GRID_TEXT_DOMAIN); ?></h3>
					   <ul class="control-wrap">
							<li>
								<?php $images_settings = get_option('gridslider_images_settings', 'yes'); ?>
								<p><?php _e('Status Global: ', GRID_TEXT_DOMAIN); ?><?php if($images_settings == 'yes'){ echo 'Activated'; } else { echo 'Disabled'; }; ?></p>
								<h3><?php _e('Use Smart Size Here?', GRID_TEXT_DOMAIN); ?></h3>								
							</li>
							<li class="dimension-wrap">
								<select name="images_smartsize">
									<option value="on" <?php if($images_smartsize == 'on'){echo 'selected="selected"';}?>><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
									<option value="off" <?php if($images_smartsize == 'off'){echo 'selected="selected"';}?>><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
								</select>  
							</li>
							<li>
								<p><strong><?php _e('Observation', GRID_TEXT_DOMAIN); ?></strong><br /> 
								<?php _e('By enabling this feature, the plugin will load cropped images in sizes suitable for placement within the grid.', GRID_TEXT_DOMAIN); ?></p>
								<?php _e('This feature can also be enabled or disabled globally in the global options.',GRID_TEXT_DOMAIN); ?><br />
								</p>
							</li>							
						</ul>				
				</div>
			
			</div>
			<div id="sub-lightbox_settings" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Lightbox Settings', GRID_TEXT_DOMAIN); ?></h3>
					   <ul class="control-wrap">							
							<li class="dimension-wrap">
								<select name="lightbox_settings">
									<option value="on" <?php if($lightbox_settings == 'on'){echo 'selected="selected"';}?>><?php _e('On', GRID_TEXT_DOMAIN); ?></option>
									<option value="off" <?php if($lightbox_settings == 'off'){echo 'selected="selected"';}?>><?php _e('Off', GRID_TEXT_DOMAIN); ?></option> 
								</select>  
							</li>
							<li>
								<p><strong><?php _e('Observation', GRID_TEXT_DOMAIN); ?></strong><br /> 
								<?php _e('When you select on, all the same grid lightbox function as a gallery, or you can scroll through the images once maximized.', GRID_TEXT_DOMAIN); ?></p>
								<?php _e('When selecting off, each image is an independent lightbox',GRID_TEXT_DOMAIN); ?><br />
								</p>
							</li>							
						</ul>				
				</div>
			
			</div>
			<div id="sub-video_settings" class="sub-panel">
				<div class="box-section">
					<h3 class="header-section"><?php _e('Lightbox Settings', GRID_TEXT_DOMAIN); ?></h3>
					<p style="padding: 0px 30px;"><?php _e('Select an option', GRID_TEXT_DOMAIN); ?></p>
					   <ul class="control-wrap">							
							<li class="dimension-wrap">								
								<select id="video-settings" name="video_settings" >
                                    <option id="v1" value="01" <?php if($video_settings == '01'){echo 'selected="selected"';}?>><?php _e('Style 01', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="v2" value="02" <?php if($video_settings == '02'){echo 'selected="selected"';}?>><?php _e('Style 02', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="v3" value="03" <?php if($video_settings == '03'){echo 'selected="selected"';}?>><?php _e('Style 03', GRID_TEXT_DOMAIN); ?></option>
                                    <option id="v4" value="04" <?php if($video_settings == '04'){echo 'selected="selected"';}?>><?php _e('Style 04', GRID_TEXT_DOMAIN); ?></option>
                                </select>	
							</li>
							<li>
								<p><strong><?php _e('Observation', GRID_TEXT_DOMAIN); ?></strong><br /> 
								<?php _e('When you select on, all the same grid lightbox function as a gallery, or you can scroll through the images once maximized.', GRID_TEXT_DOMAIN); ?></p>
								<?php _e('When selecting off, each image is an independent lightbox',GRID_TEXT_DOMAIN); ?><br />
								</p>
							</li>							
						</ul>				
				</div>
			
			</div>
		</div><!-- end .grid-settings-contents -->	
		<div class="clear"></div>
	</div>	<!-- end .inner -->	
</div>	<!-- end .grid-box grid-settings -->	
		<div class="grid-publish">
					<button type="submit" class="button button-primary button-hero" name="submit_grid" value="save"><?php _e('Save changes', GRID_TEXT_DOMAIN); ?></button>			
		</div>
		<div class="grid-save-shortcode">
				<p><span><?php _e('Use shortcode:', GRID_TEXT_DOMAIN); ?></span><br><span class="coy-shortcode">
					<input type="text" onfocus="this.select();" readonly="readonly" value="[show-grid-slider id=&quot;<?php echo $edit_slider; ?>&quot;]" class="large-text code">
				</span></p>
				<p><span><?php _e('Use PHP function:', GRID_TEXT_DOMAIN); ?></span><br><span class="coy-shortcode">
					<input type="text" onfocus="this.select();" readonly="readonly" value="echo do_shortcode('[show-grid-slider id=&quot;<?php echo $edit_slider; ?>&quot;]');" class="large-text code">
				</span></p>
		</div>
	</form>
<?php
}