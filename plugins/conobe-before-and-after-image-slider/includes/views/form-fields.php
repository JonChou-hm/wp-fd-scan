<?php

if ( !defined( 'ABSPATH' ) ) {
    exit;
}
/** @var array $cbasp_icons Passed in or resolved here. */
$cbasp_icons = CBASP_Defaults::icons();
$cbasp_uid = 'u' . wp_generate_password( 6, false, false );
$cbasp_show_generate_button = ( isset( $cbasp_show_generate_button ) ? (bool) $cbasp_show_generate_button : true );
$cbasp_shortcode = ( isset( $cbasp_shortcode ) ? (string) $cbasp_shortcode : '' );
$cbasp_media_hint = __( 'Select a Before and an After image.', 'conobe-before-and-after-image-slider' );
$cbasp_media_label_before = __( 'Before Image', 'conobe-before-and-after-image-slider' );
$cbasp_media_label_after = __( 'After Image', 'conobe-before-and-after-image-slider' );
$cbasp_media_button_label = __( 'Select Image', 'conobe-before-and-after-image-slider' );
$cbasp_media_types = 'image';
?>
<div class="cbasp-gen-grid">

	<div class="cbasp-gen-controls">

		<div class="cbasp-field-group">
			<h3><?php 
esc_html_e( 'Media', 'conobe-before-and-after-image-slider' );
?></h3>
			<p class="cbasp-field-hint"><?php 
echo esc_html( $cbasp_media_hint );
?></p>
			<div class="cbasp-image-row">
				<div class="cbasp-image-picker">
					<span class="cbasp-field-label"><?php 
echo esc_html( $cbasp_media_label_before );
?></span>
					<div class="cbasp-image-preview-wrap" data-preview-wrap="image1">
						<span class="cbasp-image-placeholder dashicons dashicons-format-image"></span>
					</div>
					<input type="hidden" data-field="image1" value="">
					<input type="hidden" data-field="image1_id" value="0">
					<input type="hidden" data-field="image1_type" value="image">
					<button type="button" class="button" data-media-button="image1" data-media-types="<?php 
echo esc_attr( $cbasp_media_types );
?>"><?php 
echo esc_html( $cbasp_media_button_label );
?></button>
					<?php 
?>
				</div>
				<div class="cbasp-image-picker">
					<span class="cbasp-field-label"><?php 
echo esc_html( $cbasp_media_label_after );
?></span>
					<div class="cbasp-image-preview-wrap" data-preview-wrap="image2">
						<span class="cbasp-image-placeholder dashicons dashicons-format-image"></span>
					</div>
					<input type="hidden" data-field="image2" value="">
					<input type="hidden" data-field="image2_id" value="0">
					<input type="hidden" data-field="image2_type" value="image">
					<button type="button" class="button" data-media-button="image2" data-media-types="<?php 
echo esc_attr( $cbasp_media_types );
?>"><?php 
echo esc_html( $cbasp_media_button_label );
?></button>
					<?php 
?>
				</div>
			</div>

			<?php 
?>
		</div>

		<?php 
?>

		<div class="cbasp-field-group">
			<h3><?php 
esc_html_e( 'Layout', 'conobe-before-and-after-image-slider' );
?></h3>

			<div class="cbasp-radio-row">
				<label class="cbasp-inline-label">
					<input type="radio" name="cbasp_orientation_<?php 
echo esc_attr( $cbasp_uid );
?>" data-field="orientation" value="horizontal" checked>
					<?php 
esc_html_e( 'Horizontal', 'conobe-before-and-after-image-slider' );
?>
				</label>
				<label class="cbasp-inline-label">
					<input type="radio" name="cbasp_orientation_<?php 
echo esc_attr( $cbasp_uid );
?>" data-field="orientation" value="vertical">
					<?php 
esc_html_e( 'Vertical', 'conobe-before-and-after-image-slider' );
?>
				</label>
			</div>

			<span class="cbasp-field-label">
				<?php 
esc_html_e( 'Start Position', 'conobe-before-and-after-image-slider' );
?>
				<span class="cbasp-range-output" data-range-output="start_position">50%</span>
			</span>
			<input type="range" min="0" max="100" value="50" data-field="start_position" data-unit="%">

			<label class="cbasp-inline-label cbasp-checkbox-label">
				<input type="checkbox" data-field="move_on_hover">
				<?php 
esc_html_e( 'Move on hover (no click needed)', 'conobe-before-and-after-image-slider' );
?>
			</label>

			<?php 
?>

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Width (px, % or auto)', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" data-field="width" value="800">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Aspect Ratio', 'conobe-before-and-after-image-slider' );
?></span>
			<select data-field="aspect_ratio">
				<option value="16/9">16:9</option>
				<option value="4/3">4:3</option>
				<option value="1/1"><?php 
esc_html_e( '1:1 (Square)', 'conobe-before-and-after-image-slider' );
?></option>
				<option value="21/9"><?php 
esc_html_e( '21:9 (Wide)', 'conobe-before-and-after-image-slider' );
?></option>
				<option value="3/4"><?php 
esc_html_e( '3:4 (Portrait)', 'conobe-before-and-after-image-slider' );
?></option>
			</select>

			<span class="cbasp-field-label">
				<?php 
esc_html_e( 'Corner Radius', 'conobe-before-and-after-image-slider' );
?>
				<span class="cbasp-range-output" data-range-output="border_radius">12px</span>
			</span>
			<input type="range" min="0" max="50" value="12" data-field="border_radius" data-unit="px">

			<label class="cbasp-inline-label cbasp-checkbox-label">
				<input type="checkbox" data-field="shadow" checked>
				<?php 
esc_html_e( 'Drop shadow', 'conobe-before-and-after-image-slider' );
?>
			</label>
		</div>

		<div class="cbasp-field-group">
			<h3><?php 
esc_html_e( 'Divider & Handle', 'conobe-before-and-after-image-slider' );
?></h3>

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Bar Colour', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" class="cbasp-color-field" data-field="bar_color" value="#ffffff">

			<span class="cbasp-field-label">
				<?php 
esc_html_e( 'Bar Width', 'conobe-before-and-after-image-slider' );
?>
				<span class="cbasp-range-output" data-range-output="bar_width">4px</span>
			</span>
			<input type="range" min="1" max="20" value="4" data-field="bar_width" data-unit="px">

			<span class="cbasp-field-label">
				<?php 
esc_html_e( 'Handle Size', 'conobe-before-and-after-image-slider' );
?>
				<span class="cbasp-range-output" data-range-output="handle_size">40px</span>
			</span>
			<input type="range" min="20" max="80" value="40" data-field="handle_size" data-unit="px">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Handle Background', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" class="cbasp-color-field" data-field="handle_bg" value="#ffffff">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Handle Border', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" class="cbasp-color-field" data-field="handle_border" value="#3b82f6">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Icon Colour', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" class="cbasp-color-field" data-field="icon_color" value="#3b82f6">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Icon', 'conobe-before-and-after-image-slider' );
?></span>
			<div class="cbasp-icon-tiles">
				<?php 
$cbasp_first = true;
foreach ( $cbasp_icons as $cbasp_key => $cbasp_icon ) {
    ?>
					<label class="cbasp-icon-tile <?php 
    echo ( $cbasp_first ? 'is-selected' : '' );
    ?>">
						<input type="radio" name="cbasp_icon_<?php 
    echo esc_attr( $cbasp_uid );
    ?>" data-field="icon" value="<?php 
    echo esc_attr( $cbasp_key );
    ?>" <?php 
    checked( $cbasp_first );
    ?>>
						<span class="cbasp-icon-tile-svg"><?php 
    echo $cbasp_icon['svg'];
    // phpcs:ignore -- trusted internal SVG set.
    ?></span>
						<span class="cbasp-icon-tile-label"><?php 
    echo esc_html( $cbasp_icon['label'] );
    ?></span>
					</label>
				<?php 
    $cbasp_first = false;
}
?>
			</div>
		</div>

		<div class="cbasp-field-group">
			<h3><?php 
esc_html_e( 'Labels', 'conobe-before-and-after-image-slider' );
?></h3>

			<label class="cbasp-inline-label cbasp-checkbox-label">
				<input type="checkbox" data-field="show_labels" checked>
				<?php 
esc_html_e( 'Show labels', 'conobe-before-and-after-image-slider' );
?>
			</label>

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Before Label', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" data-field="label1" value="<?php 
echo esc_attr__( 'Before', 'conobe-before-and-after-image-slider' );
?>">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'After Label', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" data-field="label2" value="<?php 
echo esc_attr__( 'After', 'conobe-before-and-after-image-slider' );
?>">


			<span class="cbasp-field-label"><?php 
esc_html_e( 'Before Image Alt Text', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" data-field="before_alt" value="">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'After Image Alt Text', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" data-field="after_alt" value="">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Label Background', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" class="cbasp-color-field" data-field="label_bg" value="rgba(0,0,0,0.6)">

			<span class="cbasp-field-label"><?php 
esc_html_e( 'Label Text Colour', 'conobe-before-and-after-image-slider' );
?></span>
			<input type="text" class="cbasp-color-field" data-field="label_color" value="#ffffff">

			<?php 
?>
		</div>

	</div>

	<div class="cbasp-gen-preview">
		<h3><?php 
esc_html_e( 'Live Preview', 'conobe-before-and-after-image-slider' );
?></h3>
		<div class="cbasp-preview-canvas"></div>

		<div class="cbasp-output-group" style="padding-bottom: 0px;">
			<?php 
if ( $cbasp_show_generate_button ) {
    ?>
				<button type="button" class="button button-primary button-hero" data-role="generate-shortcode">
					<?php 
    esc_html_e( 'Generate Shortcode', 'conobe-before-and-after-image-slider' );
    ?>
				</button>
				<p class="cbasp-shortcode-hint" data-role="shortcode-hint"><?php 
    esc_html_e( 'Click "Generate Shortcode" to build your code.', 'conobe-before-and-after-image-slider' );
    ?></p>
				<textarea readonly rows="5" class="cbasp-shortcode-output" data-role="shortcode-output" style="display:none;"></textarea>
				<button type="button" class="button" data-role="copy-shortcode"><?php 
    esc_html_e( 'Copy to Clipboard', 'conobe-before-and-after-image-slider' );
    ?></button>
			<?php 
} else {
    ?>
				<span class="cbasp-field-label"><?php 
    esc_html_e( 'Shortcode', 'conobe-before-and-after-image-slider' );
    ?></span>
				<p class="cbasp-field-hint"><?php 
    esc_html_e( 'Saved automatically — paste this into any post, page, or widget.', 'conobe-before-and-after-image-slider' );
    ?></p>
				<textarea readonly rows="2" class="cbasp-shortcode-output" data-role="shortcode-output"><?php 
    echo esc_textarea( $cbasp_shortcode );
    ?></textarea>
				<button type="button" class="button" data-role="copy-shortcode"><?php 
    esc_html_e( 'Copy to Clipboard', 'conobe-before-and-after-image-slider' );
    ?></button>
			<?php 
}
?>
		</div>

		<?php 
?>
			<a href="<?php 
echo esc_url( CBASP_PRO_URL );
?>" target="_blank" style="display: block; text-decoration: none;background-color: #1e293b; color: #ffffff; padding: 26px 20px; border-radius: 8px; font-family: system-ui, -apple-system, sans-serif; max-width: 100%; box-shadow: 0 4px 6px rgba(0,0,0,0.1); position: relative; margin-top: 20px;">
				<div style="background-size: 38px 38px;background-image: linear-gradient(rgba(255,255,255,.035) 1px,transparent 1px), linear-gradient(90deg,rgba(255,255,255,.035) 1px,transparent 1px); position:absolute; left:0; top:0; width: 100%; height: 100%;"></div>
				<div style="position: relative; display: flex; align-items: flex-end; justify-content: space-between; ">
					<div>
						<span style=" color: #b9f4ff; font-weight: 900; font-size: 20px; display: block; margin-bottom: 4px;">Upgrade to PRO</span>
						<p style="margin: 15px 0 0 0; font-size: 14px; color: #cccccc;">
							You are currently using the free version of the Conobe Before and After Slider plugin.
						</p>
						<p style="margin: 5px 0 0 0; font-size: 14px; color: #cccccc;">
							Upgrade to unlock all advanced features, such as <b>video support</b>, <b>watermarking</b>, and more.
						</p>
					</div>
					<span style="background-color: #b9f4ff; color: #000000; padding: 8px 14px; border-radius: 4px; text-decoration: none; font-size: 14px; font-weight: bold; white-space: nowrap; margin-left: 16px; transition: opacity 0.2s;">
						View Pro Features
					</span>
				</div>
			</a>
		<?php 
?>
	</div>

</div>