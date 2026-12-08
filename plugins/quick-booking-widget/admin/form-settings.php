<?php
/**
 * Form style & label settings.
 *
 * @package Quick_Booking_Widget
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This file is only ever included from within a prefixed qbwdgt_ function; these are local template variables, not real globals.

$qbwdgt_settings = qbwdgt_get_settings();
?>
<div class="wrap qbwdgt-settings-wrap">
	<h1><?php esc_html_e( 'Booking Form — Design & Style', 'quick-booking-widget' ); ?></h1>
	<?php if ( isset( $_GET['settings-updated'] ) ) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended ?>
		<div class="notice notice-success is-dismissible"><p><?php esc_html_e( 'Settings saved successfully.', 'quick-booking-widget' ); ?></p></div>
	<?php endif; ?>
	<p class="description">
		<?php esc_html_e( 'Customize colors, fonts, layout and calendar labels. No coding needed — changes apply to every page that uses the booking shortcode.', 'quick-booking-widget' ); ?>
	</p>
	<div class="notice notice-info inline" style="margin:12px 0;">
		<p><strong><?php esc_html_e( 'Shortcode:', 'quick-booking-widget' ); ?></strong> <code>[qbwdgt_booking]</code></p>
		<p><?php esc_html_e( 'Per-page overrides (optional):', 'quick-booking-widget' ); ?></p>
		<p><code>[qbwdgt_booking mode="popup" trigger="Book Now"]</code></p>
		<p><code>[qbwdgt_booking layout="stacked" columns="2"]</code></p>
		<p><code>[qbwdgt_booking layout="horizontal" align="center" max_width="800px"]</code></p>
		<p><strong><?php esc_html_e( 'Elementor:', 'quick-booking-widget' ); ?></strong> <?php esc_html_e( 'Search widget "Booking Calendar Form" or use Shortcode widget with [qbwdgt_booking].', 'quick-booking-widget' ); ?></p>
	</div>

	<form method="post" action="options.php">
		<?php settings_fields( 'qbwdgt_settings_group' ); ?>

		<h2 class="title"><?php esc_html_e( 'Form content', 'quick-booking-widget' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="qbwdgt_form_title"><?php esc_html_e( 'Form title', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="regular-text" id="qbwdgt_form_title" name="qbwdgt_settings[form_title]" value="<?php echo esc_attr( $qbwdgt_settings['form_title'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_business_type"><?php esc_html_e( 'Booking type (calendar labels)', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_business_type" name="qbwdgt_settings[business_type]">
						<option value="hotel" <?php selected( $qbwdgt_settings['business_type'], 'hotel' ); ?>><?php esc_html_e( 'Hotel — Check-in / Check-out', 'quick-booking-widget' ); ?></option>
						<option value="car_rental" <?php selected( $qbwdgt_settings['business_type'], 'car_rental' ); ?>><?php esc_html_e( 'Car rental — Arrival / Return', 'quick-booking-widget' ); ?></option>
						<option value="appointment" <?php selected( $qbwdgt_settings['business_type'], 'appointment' ); ?>><?php esc_html_e( 'Appointment — Start / End', 'quick-booking-widget' ); ?></option>
						<option value="rental" <?php selected( $qbwdgt_settings['business_type'], 'rental' ); ?>><?php esc_html_e( 'Rental — Pick-up / Drop-off', 'quick-booking-widget' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_btn_step1"><?php esc_html_e( 'Service step button', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="regular-text" id="qbwdgt_btn_step1" name="qbwdgt_settings[btn_step1]" value="<?php echo esc_attr( $qbwdgt_settings['btn_step1'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_btn_step2"><?php esc_html_e( 'Submit button', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="regular-text" id="qbwdgt_btn_step2" name="qbwdgt_settings[btn_step2]" value="<?php echo esc_attr( $qbwdgt_settings['btn_step2'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Progress tracker', 'quick-booking-widget' ); ?></th>
				<td>
					<label>
						<input type="checkbox" name="qbwdgt_settings[show_progress_tracker]" value="1" <?php checked( isset( $qbwdgt_settings['show_progress_tracker'] ) ? $qbwdgt_settings['show_progress_tracker'] : '1', '1' ); ?>>
						<?php esc_html_e( 'Show progress bar on Pro multi-step form (after license activation)', 'quick-booking-widget' ); ?>
					</label>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Form design (styling)', 'quick-booking-widget' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Pick a ready-made theme, then fine-tune colors below.', 'quick-booking-widget' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="qbwdgt_theme_preset"><?php esc_html_e( 'Style preset', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_theme_preset" name="qbwdgt_settings[theme_preset]">
						<option value="dark_gold" <?php selected( $qbwdgt_settings['theme_preset'], 'dark_gold' ); ?>><?php esc_html_e( 'Dark gold (default)', 'quick-booking-widget' ); ?></option>
						<option value="dark" <?php selected( $qbwdgt_settings['theme_preset'], 'dark' ); ?>><?php esc_html_e( 'Dark blue accent', 'quick-booking-widget' ); ?></option>
						<option value="light" <?php selected( $qbwdgt_settings['theme_preset'], 'light' ); ?>><?php esc_html_e( 'Light / white panel', 'quick-booking-widget' ); ?></option>
						<option value="hotel" <?php selected( $qbwdgt_settings['theme_preset'], 'hotel' ); ?>><?php esc_html_e( 'Hotel luxury (gold)', 'quick-booking-widget' ); ?></option>
						<option value="mint" <?php selected( $qbwdgt_settings['theme_preset'], 'mint' ); ?>><?php esc_html_e( 'Mint green (spa / clinic)', 'quick-booking-widget' ); ?></option>
						<option value="rose" <?php selected( $qbwdgt_settings['theme_preset'], 'rose' ); ?>><?php esc_html_e( 'Rose pink (boutique)', 'quick-booking-widget' ); ?></option>
						<option value="ocean" <?php selected( $qbwdgt_settings['theme_preset'], 'ocean' ); ?>><?php esc_html_e( 'Ocean blue', 'quick-booking-widget' ); ?></option>
						<option value="bookly_orange" <?php selected( $qbwdgt_settings['theme_preset'], 'bookly_orange' ); ?>><?php esc_html_e( 'Bookly orange (neat white form)', 'quick-booking-widget' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Saving applies preset colors; you can override them in the fields below.', 'quick-booking-widget' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_font_family"><?php esc_html_e( 'Font', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_font_family" name="qbwdgt_settings[font_family]">
						<option value="barlow" <?php selected( $qbwdgt_settings['font_family'], 'barlow' ); ?>>Barlow</option>
						<option value="inter" <?php selected( $qbwdgt_settings['font_family'], 'inter' ); ?>>Inter</option>
						<option value="system" <?php selected( $qbwdgt_settings['font_family'], 'system' ); ?>><?php esc_html_e( 'System default', 'quick-booking-widget' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_title_size"><?php esc_html_e( 'Title size (px)', 'quick-booking-widget' ); ?></label></th>
				<td><input type="number" min="16" max="42" id="qbwdgt_title_size" name="qbwdgt_settings[title_size]" value="<?php echo esc_attr( $qbwdgt_settings['title_size'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_border_radius"><?php esc_html_e( 'Corner roundness (px)', 'quick-booking-widget' ); ?></label></th>
				<td><input type="number" min="0" max="24" id="qbwdgt_border_radius" name="qbwdgt_settings[border_radius]" value="<?php echo esc_attr( $qbwdgt_settings['border_radius'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_wrapper_bg"><?php esc_html_e( 'Outer background', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_wrapper_bg" name="qbwdgt_settings[wrapper_bg]">
						<option value="dark_stripes" <?php selected( $qbwdgt_settings['wrapper_bg'], 'dark_stripes' ); ?>><?php esc_html_e( 'Dark textured', 'quick-booking-widget' ); ?></option>
						<option value="dark_flat" <?php selected( $qbwdgt_settings['wrapper_bg'], 'dark_flat' ); ?>><?php esc_html_e( 'Dark flat', 'quick-booking-widget' ); ?></option>
						<option value="light" <?php selected( $qbwdgt_settings['wrapper_bg'], 'light' ); ?>><?php esc_html_e( 'Light grey', 'quick-booking-widget' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_accent_color"><?php esc_html_e( 'Button / accent color', 'quick-booking-widget' ); ?></label></th>
				<td><input type="color" id="qbwdgt_accent_color" name="qbwdgt_settings[accent_color]" value="<?php echo esc_attr( $qbwdgt_settings['accent_color'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_accent_text"><?php esc_html_e( 'Button text color', 'quick-booking-widget' ); ?></label></th>
				<td><input type="color" id="qbwdgt_accent_text" name="qbwdgt_settings[accent_text]" value="<?php echo esc_attr( $qbwdgt_settings['accent_text'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_panel_bg"><?php esc_html_e( 'Form panel background', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="regular-text" id="qbwdgt_panel_bg" name="qbwdgt_settings[panel_bg]" value="<?php echo esc_attr( $qbwdgt_settings['panel_bg'] ); ?>" placeholder="#1a1a1a or rgba(...)"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_text_color"><?php esc_html_e( 'Title & text color', 'quick-booking-widget' ); ?></label></th>
				<td><input type="color" id="qbwdgt_text_color" name="qbwdgt_settings[text_color]" value="<?php echo esc_attr( $qbwdgt_settings['text_color'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_label_color"><?php esc_html_e( 'Field label color', 'quick-booking-widget' ); ?></label></th>
				<td><input type="color" id="qbwdgt_label_color" name="qbwdgt_settings[label_color]" value="<?php echo esc_attr( $qbwdgt_settings['label_color'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_input_bg"><?php esc_html_e( 'Input background', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="regular-text" id="qbwdgt_input_bg" name="qbwdgt_settings[input_bg]" value="<?php echo esc_attr( $qbwdgt_settings['input_bg'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_input_text"><?php esc_html_e( 'Input text color', 'quick-booking-widget' ); ?></label></th>
				<td><input type="color" id="qbwdgt_input_text" name="qbwdgt_settings[input_text]" value="<?php echo esc_attr( $qbwdgt_settings['input_text'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_title_weight"><?php esc_html_e( 'Title font weight', 'quick-booking-widget' ); ?></label></th>
				<td><input type="number" min="400" max="900" step="100" id="qbwdgt_title_weight" name="qbwdgt_settings[title_weight]" value="<?php echo esc_attr( $qbwdgt_settings['title_weight'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_body_font_weight"><?php esc_html_e( 'Body / label font weight', 'quick-booking-widget' ); ?></label></th>
				<td><input type="number" min="400" max="700" step="100" id="qbwdgt_body_font_weight" name="qbwdgt_settings[body_font_weight]" value="<?php echo esc_attr( $qbwdgt_settings['body_font_weight'] ); ?>"></td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Layout & structure (flex / popup)', 'quick-booking-widget' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="qbwdgt_display_mode"><?php esc_html_e( 'Display mode', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_display_mode" name="qbwdgt_settings[display_mode]">
						<option value="inline" <?php selected( $qbwdgt_settings['display_mode'], 'inline' ); ?>><?php esc_html_e( 'Inline on page', 'quick-booking-widget' ); ?></option>
						<option value="popup" <?php selected( $qbwdgt_settings['display_mode'], 'popup' ); ?>><?php esc_html_e( 'Popup — button opens form (good for header)', 'quick-booking-widget' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_inline_layout_mode"><?php esc_html_e( 'Inline page — step 1 layout', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_inline_layout_mode" name="qbwdgt_settings[inline_layout_mode]">
						<option value="horizontal" <?php selected( $qbwdgt_settings['inline_layout_mode'], 'horizontal' ); ?>><?php esc_html_e( 'Horizontal bar (4 fields + button in one row) — recommended', 'quick-booking-widget' ); ?></option>
						<option value="custom" <?php selected( $qbwdgt_settings['inline_layout_mode'], 'custom' ); ?>><?php esc_html_e( 'Custom % widths (table below)', 'quick-booking-widget' ); ?></option>
					</select>
					<p style="margin-top:8px;">
						<label><input type="checkbox" name="qbwdgt_settings[inline_guests_same_row]" value="1" <?php checked( $qbwdgt_settings['inline_guests_same_row'], '1' ); ?>> <?php esc_html_e( 'Wide screens only: keep Guests in the same top row (auto-wraps on smaller screens)', 'quick-booking-widget' ); ?></label>
					</p>
					<p class="description"><?php esc_html_e( 'Popup always uses custom % widths. Colors, fonts, and icons still apply in both modes.', 'quick-booking-widget' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_popup_trigger_text"><?php esc_html_e( 'Popup button text', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="regular-text" id="qbwdgt_popup_trigger_text" name="qbwdgt_settings[popup_trigger_text]" value="<?php echo esc_attr( $qbwdgt_settings['popup_trigger_text'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_layout_structure"><?php esc_html_e( 'Structure', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_layout_structure" name="qbwdgt_settings[layout_structure]">
						<option value="horizontal" <?php selected( $qbwdgt_settings['layout_structure'], 'horizontal' ); ?>><?php esc_html_e( 'Horizontal flex (wrap)', 'quick-booking-widget' ); ?></option>
						<option value="stacked" <?php selected( $qbwdgt_settings['layout_structure'], 'stacked' ); ?>><?php esc_html_e( 'Stacked vertical', 'quick-booking-widget' ); ?></option>
						<option value="compact" <?php selected( $qbwdgt_settings['layout_structure'], 'compact' ); ?>><?php esc_html_e( 'Compact', 'quick-booking-widget' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_fields_columns"><?php esc_html_e( 'Date fields per row', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_fields_columns" name="qbwdgt_settings[fields_columns]">
						<option value="4" <?php selected( $qbwdgt_settings['fields_columns'], '4' ); ?>>4</option>
						<option value="2" <?php selected( $qbwdgt_settings['fields_columns'], '2' ); ?>>2</option>
						<option value="1" <?php selected( $qbwdgt_settings['fields_columns'], '1' ); ?>>1</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_flex_align"><?php esc_html_e( 'Flex align', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_flex_align" name="qbwdgt_settings[flex_align]">
						<option value="stretch" <?php selected( $qbwdgt_settings['flex_align'], 'stretch' ); ?>><?php esc_html_e( 'Stretch', 'quick-booking-widget' ); ?></option>
						<option value="start" <?php selected( $qbwdgt_settings['flex_align'], 'start' ); ?>><?php esc_html_e( 'Start', 'quick-booking-widget' ); ?></option>
						<option value="center" <?php selected( $qbwdgt_settings['flex_align'], 'center' ); ?>><?php esc_html_e( 'Center', 'quick-booking-widget' ); ?></option>
						<option value="end" <?php selected( $qbwdgt_settings['flex_align'], 'end' ); ?>><?php esc_html_e( 'End', 'quick-booking-widget' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_flex_justify"><?php esc_html_e( 'Flex justify', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_flex_justify" name="qbwdgt_settings[flex_justify]">
						<option value="flex-start" <?php selected( $qbwdgt_settings['flex_justify'], 'flex-start' ); ?>><?php esc_html_e( 'Start', 'quick-booking-widget' ); ?></option>
						<option value="center" <?php selected( $qbwdgt_settings['flex_justify'], 'center' ); ?>><?php esc_html_e( 'Center', 'quick-booking-widget' ); ?></option>
						<option value="flex-end" <?php selected( $qbwdgt_settings['flex_justify'], 'flex-end' ); ?>><?php esc_html_e( 'End', 'quick-booking-widget' ); ?></option>
						<option value="space-between" <?php selected( $qbwdgt_settings['flex_justify'], 'space-between' ); ?>><?php esc_html_e( 'Space between', 'quick-booking-widget' ); ?></option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_max_width"><?php esc_html_e( 'Form max width', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_max_width" name="qbwdgt_settings[max_width]">
						<option value="100%" <?php selected( $qbwdgt_settings['max_width'], '100%' ); ?>>100% (full)</option>
						<option value="900px" <?php selected( $qbwdgt_settings['max_width'], '900px' ); ?>>900px</option>
						<option value="800px" <?php selected( $qbwdgt_settings['max_width'], '800px' ); ?>>800px</option>
						<option value="700px" <?php selected( $qbwdgt_settings['max_width'], '700px' ); ?>>700px</option>
					</select>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_field_layout_preset"><?php esc_html_e( 'Quick layout preset', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_field_layout_preset" name="qbwdgt_settings[field_layout_preset]">
						<option value=""><?php esc_html_e( '— Keep custom widths below —', 'quick-booking-widget' ); ?></option>
						<option value="contact_50"><?php esc_html_e( 'Contact form style (50% + 50%, message full)', 'quick-booking-widget' ); ?></option>
						<option value="all_full"><?php esc_html_e( 'All fields full width (100%)', 'quick-booking-widget' ); ?></option>
					</select>
					<p class="description"><?php esc_html_e( 'Choose a preset and click Save — or set each field width manually in the table below.', 'quick-booking-widget' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_popup_max_width"><?php esc_html_e( 'Popup window max width', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_popup_max_width" name="qbwdgt_settings[popup_max_width]">
						<?php
						$popup_widths = array( '640px', '720px', '800px', '900px', '100%' );
						foreach ( $popup_widths as $pw ) :
							?>
						<option value="<?php echo esc_attr( $pw ); ?>" <?php selected( $qbwdgt_settings['popup_max_width'], $pw ); ?>><?php echo esc_html( $pw ); ?></option>
						<?php endforeach; ?>
					</select>
					<p class="description"><?php esc_html_e( 'Wider popup helps horizontal layout (date fields side by side).', 'quick-booking-widget' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_field_input_width"><?php esc_html_e( 'Input field width', 'quick-booking-widget' ); ?></label></th>
				<td>
					<select id="qbwdgt_field_input_width" name="qbwdgt_settings[field_input_width]">
						<option value="100%" <?php selected( $qbwdgt_settings['field_input_width'], '100%' ); ?>><?php esc_html_e( '100% of column', 'quick-booking-widget' ); ?></option>
						<option value="75%" <?php selected( $qbwdgt_settings['field_input_width'], '75%' ); ?>>75%</option>
						<option value="50%" <?php selected( $qbwdgt_settings['field_input_width'], '50%' ); ?>>50%</option>
						<option value="400px" <?php selected( $qbwdgt_settings['field_input_width'], '400px' ); ?>>400px</option>
						<option value="320px" <?php selected( $qbwdgt_settings['field_input_width'], '320px' ); ?>>320px</option>
						<option value="280px" <?php selected( $qbwdgt_settings['field_input_width'], '280px' ); ?>>280px</option>
					</select>
					<p class="description"><?php esc_html_e( 'Width of the input box inside each column. Use the arrow on the right to open calendar/time — works at 50% and 75% too.', 'quick-booking-widget' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Field arrow icons', 'quick-booking-widget' ); ?></th>
				<td>
					<label><input type="checkbox" name="qbwdgt_settings[show_field_icons]" value="1" <?php checked( $qbwdgt_settings['show_field_icons'], '1' ); ?>> <?php esc_html_e( 'Show clickable arrow/icon inside inputs', 'quick-booking-widget' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_field_icon_color"><?php esc_html_e( 'Arrow color', 'quick-booking-widget' ); ?></label></th>
				<td><input type="color" id="qbwdgt_field_icon_color" name="qbwdgt_settings[field_icon_color]" value="<?php echo esc_attr( $qbwdgt_settings['field_icon_color'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_field_icon_size"><?php esc_html_e( 'Arrow size (px)', 'quick-booking-widget' ); ?></label></th>
				<td><input type="number" min="14" max="32" id="qbwdgt_field_icon_size" name="qbwdgt_settings[field_icon_size]" value="<?php echo esc_attr( $qbwdgt_settings['field_icon_size'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_custom_css"><?php esc_html_e( 'Custom CSS (advanced)', 'quick-booking-widget' ); ?></label></th>
				<td>
					<textarea id="qbwdgt_custom_css" name="qbwdgt_settings[custom_css]" rows="6" class="large-text code"><?php echo esc_textarea( $qbwdgt_settings['custom_css'] ); ?></textarea>
					<p class="description"><?php esc_html_e( 'Extra rules for .qb-booking-root, .qb-fields-row, etc.', 'quick-booking-widget' ); ?></p>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Field width per row (% layout)', 'quick-booking-widget' ); ?></h2>
		<p class="description">
			<?php esc_html_e( 'Used for Popup and for Inline when “Custom % widths” is selected above. Example: 50% + 50% = two fields per row.', 'quick-booking-widget' ); ?>
			<strong><?php esc_html_e( 'Save Changes, then Ctrl+F5 on the site.', 'quick-booking-widget' ); ?></strong>
		</p>
		<table class="widefat striped" style="max-width:720px;margin-bottom:16px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Field', 'quick-booking-widget' ); ?></th>
					<th><?php esc_html_e( 'Width on row', 'quick-booking-widget' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<?php
				$col_opts = array( '25%', '33%', '50%', '66%', '75%', '100%' );
				foreach ( qbwdgt_field_layout_labels() as $fw_key => $fw_label ) :
					$opt_name = 'fw_' . $fw_key;
					$current  = qbwdgt_get_field_col_width( $fw_key );
					?>
				<tr>
					<td><strong><?php echo esc_html( $fw_label ); ?></strong></td>
					<td>
						<select name="qbwdgt_settings[<?php echo esc_attr( $opt_name ); ?>]">
							<?php foreach ( $col_opts as $pct ) : ?>
							<option value="<?php echo esc_attr( $pct ); ?>" <?php selected( $current, $pct ); ?>><?php echo esc_html( $pct ); ?></option>
							<?php endforeach; ?>
						</select>
					</td>
				</tr>
				<?php endforeach; ?>
			</tbody>
		</table>

		<h2 class="title"><?php esc_html_e( 'Booking rules & fields', 'quick-booking-widget' ); ?></h2>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="qbwdgt_thank_you_url"><?php esc_html_e( 'Thank-you page URL', 'quick-booking-widget' ); ?></label></th>
				<td>
					<input type="url" class="large-text" id="qbwdgt_thank_you_url" name="qbwdgt_settings[thank_you_url]" value="<?php echo esc_attr( $qbwdgt_settings['thank_you_url'] ); ?>" placeholder="https://yoursite.com/thank-you">
					<p class="description"><?php esc_html_e( 'Redirect after successful booking (optional).', 'quick-booking-widget' ); ?></p>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Extra fields', 'quick-booking-widget' ); ?></th>
				<td>
					<label><input type="checkbox" name="qbwdgt_settings[show_guests_field]" value="1" <?php checked( $qbwdgt_settings['show_guests_field'], '1' ); ?>> <?php esc_html_e( 'Show guests / rooms count (step 1)', 'quick-booking-widget' ); ?></label><br>
					<input type="text" class="regular-text" name="qbwdgt_settings[guests_label]" value="<?php echo esc_attr( $qbwdgt_settings['guests_label'] ); ?>" style="margin-top:6px;">
					<br><label style="margin-top:8px;display:inline-block;"><input type="checkbox" name="qbwdgt_settings[show_notes_field]" value="1" <?php checked( $qbwdgt_settings['show_notes_field'], '1' ); ?>> <?php esc_html_e( 'Show special requests (step 2)', 'quick-booking-widget' ); ?></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Stay rules', 'quick-booking-widget' ); ?></th>
				<td>
					<label><?php esc_html_e( 'Min nights (0 = no limit)', 'quick-booking-widget' ); ?> <input type="number" min="0" max="365" name="qbwdgt_settings[min_stay_days]" value="<?php echo esc_attr( $qbwdgt_settings['min_stay_days'] ); ?>" class="small-text"></label>
					<label style="margin-left:12px;"><?php esc_html_e( 'Max nights (0 = no limit)', 'quick-booking-widget' ); ?> <input type="number" min="0" max="3650" name="qbwdgt_settings[max_stay_days]" value="<?php echo esc_attr( $qbwdgt_settings['max_stay_days'] ); ?>" class="small-text"></label>
					<label style="margin-left:12px;"><?php esc_html_e( 'Book at least X days ahead', 'quick-booking-widget' ); ?> <input type="number" min="0" max="365" name="qbwdgt_settings[min_days_ahead]" value="<?php echo esc_attr( $qbwdgt_settings['min_days_ahead'] ); ?>" class="small-text"></label>
					<label style="margin-left:12px;"><?php esc_html_e( 'Max advance days (0 = no limit)', 'quick-booking-widget' ); ?> <input type="number" min="0" max="730" name="qbwdgt_settings[max_days_ahead]" value="<?php echo esc_attr( isset( $qbwdgt_settings['max_days_ahead'] ) ? $qbwdgt_settings['max_days_ahead'] : '0' ); ?>" class="small-text"></label>
				</td>
			</tr>
			<tr>
				<th scope="row"><?php esc_html_e( 'Date picker', 'quick-booking-widget' ); ?></th>
				<td>
					<label><input type="checkbox" name="qbwdgt_settings[use_flatpickr]" value="1" <?php checked( $qbwdgt_settings['use_flatpickr'], '1' ); ?>> <?php esc_html_e( 'Use Flatpickr (consistent on mobile & desktop)', 'quick-booking-widget' ); ?></label>
				</td>
			</tr>
		</table>

		<h2 class="title"><?php esc_html_e( 'Email templates (plain text)', 'quick-booking-widget' ); ?></h2>
		<p class="description"><?php esc_html_e( 'Tags: {name}, {email}, {phone}, {guests}, {notes}, {arrival_date}, {arrival_time}, {return_date}, {return_time}, {booking_id}, {site_name}', 'quick-booking-widget' ); ?></p>
		<table class="form-table" role="presentation">
			<tr>
				<th scope="row"><label for="qbwdgt_admin_email_subject"><?php esc_html_e( 'Admin subject', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="large-text" id="qbwdgt_admin_email_subject" name="qbwdgt_settings[admin_email_subject]" value="<?php echo esc_attr( $qbwdgt_settings['admin_email_subject'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_admin_email_body"><?php esc_html_e( 'Admin body', 'quick-booking-widget' ); ?></label></th>
				<td><textarea id="qbwdgt_admin_email_body" name="qbwdgt_settings[admin_email_body]" rows="5" class="large-text"><?php echo esc_textarea( $qbwdgt_settings['admin_email_body'] ); ?></textarea></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_customer_email_subject"><?php esc_html_e( 'Customer subject', 'quick-booking-widget' ); ?></label></th>
				<td><input type="text" class="large-text" id="qbwdgt_customer_email_subject" name="qbwdgt_settings[customer_email_subject]" value="<?php echo esc_attr( $qbwdgt_settings['customer_email_subject'] ); ?>"></td>
			</tr>
			<tr>
				<th scope="row"><label for="qbwdgt_customer_email_body"><?php esc_html_e( 'Customer body', 'quick-booking-widget' ); ?></label></th>
				<td>
					<textarea id="qbwdgt_customer_email_body" name="qbwdgt_settings[customer_email_body]" rows="6" class="large-text"><?php echo esc_textarea( $qbwdgt_settings['customer_email_body'] ); ?></textarea>
					<p class="description">
						<?php esc_html_e( 'Codes:', 'quick-booking-widget' ); ?>
						<code>{name}</code> <code>{email}</code> <code>{phone}</code>
						<code>{arrival_date}</code> <code>{arrival_time}</code>
						<code>{payment_method_label}</code> <code>{payment_status_label}</code>
						<code>{online_meeting_url}</code>
					</p>
					<p class="description">
						<?php esc_html_e( 'Example line: Payment status: {payment_status_label} — Online meeting: {online_meeting_url}', 'quick-booking-widget' ); ?>
					</p>
					<p class="description">
						<?php esc_html_e( 'To avoid Spam: install WP Mail SMTP (or similar) and send with your domain email / SPF+DKIM. Mismatched From addresses often land in Spam.', 'quick-booking-widget' ); ?>
					</p>
				</td>
			</tr>
		</table>

		<?php submit_button( __( 'Save form design', 'quick-booking-widget' ) ); ?>
	</form>
</div>
