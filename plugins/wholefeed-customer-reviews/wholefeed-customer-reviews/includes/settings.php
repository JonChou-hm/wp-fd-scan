<?php
/**
 * Reviews → Display Settings screen (Settings API).
 *
 * @package Wholefeed
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Add "Display Settings" under the Reviews menu.
 */
function wholefeed_add_settings_page() {

	add_submenu_page(
		'edit.php?post_type=wholefeed_review',
		__( 'Reviews Display Settings', 'wholefeed-customer-reviews' ),
		__( 'Display Settings', 'wholefeed-customer-reviews' ),
		'manage_options',
		'wholefeed-settings',
		'wholefeed_render_settings_page'
	);
}
add_action( 'admin_menu', 'wholefeed_add_settings_page' );

/**
 * Register the option, sections and fields.
 */
function wholefeed_register_settings() {

	register_setting(
		'wholefeed_settings_group',
		WHOLEFEED_OPTION_KEY,
		array(
			'type'              => 'array',
			'sanitize_callback' => 'wholefeed_sanitize_options',
			'default'           => wholefeed_default_options(),
		)
	);

	/* Display ------------------------------------------------------ */

	add_settings_section(
		'wholefeed_display_section',
		__( 'Display', 'wholefeed-customer-reviews' ),
		function () {
			echo '<p>' . esc_html__( 'Defaults for the [wholefeed_reviews] shortcode and the Reviews block. Most can be changed for a single shortcode or block; see the shortcode reference below.', 'wholefeed-customer-reviews' ) . '</p>';
		},
		'wholefeed-settings'
	);

	$display_fields = array(
		'show_header'       => array(
			'type'        => 'checkbox',
			'label'       => __( 'Summary header', 'wholefeed-customer-reviews' ),
			'text'        => __( 'Show the overall rating, review count and sources above the cards', 'wholefeed-customer-reviews' ),
			'description' => __( 'The header counts every published review, including hidden ones.', 'wholefeed-customer-reviews' ),
		),
		'header_title'      => array(
			'type'        => 'text',
			'label'       => __( 'Header title', 'wholefeed-customer-reviews' ),
			'placeholder' => __( 'Leave blank for automatic', 'wholefeed-customer-reviews' ),
			'description' => __( 'Blank means automatic: "Google Reviews" when every review came from Google, "Reviews" otherwise. Set your own, e.g. "What our clients say".', 'wholefeed-customer-reviews' ),
		),
		'show_source_icons' => array(
			'type'        => 'checkbox',
			'label'       => __( 'Source icons', 'wholefeed-customer-reviews' ),
			'text'        => __( 'Show a small icon next to the source name on badges and in the header', 'wholefeed-customer-reviews' ),
			'description' => __( 'The source name is always shown as text; this only toggles the icon.', 'wholefeed-customer-reviews' ),
		),
		'layout'            => array(
			'type'        => 'select',
			'label'       => __( 'Layout', 'wholefeed-customer-reviews' ),
			'choices'     => wholefeed_get_layouts(),
			'description' => __( 'Grid for a handful of reviews, list for long text, carousel when you have many.', 'wholefeed-customer-reviews' ),
		),
		'columns'           => array(
			'type'        => 'number',
			'label'       => __( 'Grid columns', 'wholefeed-customer-reviews' ),
			'min'         => 1,
			'max'         => 4,
			'description' => __( 'Maximum columns on wide screens (grid layout only). Collapses automatically on smaller screens.', 'wholefeed-customer-reviews' ),
		),
		'limit'             => array(
			'type'        => 'number',
			'label'       => __( 'Reviews to show', 'wholefeed-customer-reviews' ),
			'min'         => 0,
			'max'         => 500,
			'description' => __( '0 shows every visible review, loaded 24 at a time (a "Show more" button in grids and lists; the carousel loads more as visitors scroll). With a limit, grids and lists show that many and add a "Show more" button for the rest; the carousel stops at the limit.', 'wholefeed-customer-reviews' ),
		),
		'show_more'         => array(
			'type'        => 'checkbox',
			'label'       => __( '"Show more" button', 'wholefeed-customer-reviews' ),
			'text'        => __( 'Let visitors reveal the remaining reviews when a limit is set', 'wholefeed-customer-reviews' ),
			'description' => __( 'Untick to stop strictly at the limit, with no button. Visitors then see one line such as "Showing 5 of 24 reviews."', 'wholefeed-customer-reviews' ),
			'note'        => __( 'Locked on because the order is "Highest rating first": showing only the top-rated reviews with no way to see the rest would hide the others because of their rating. To show only particular reviews instead, add Featured Review blocks and choose each review.', 'wholefeed-customer-reviews' ),
		),
		'order'             => array(
			'type'    => 'select',
			'label'   => __( 'Order', 'wholefeed-customer-reviews' ),
			'choices' => wholefeed_get_orders(),
		),
		'carousel_autoplay' => array(
			'type'        => 'number',
			'label'       => __( 'Carousel autoplay (seconds)', 'wholefeed-customer-reviews' ),
			'min'         => 0,
			'max'         => 60,
			'description' => __( '0 turns autoplay off. Otherwise the carousel moves on one card every this many seconds. It pauses on hover or focus, has a pause button, and never runs for visitors who prefer reduced motion.', 'wholefeed-customer-reviews' ),
		),
		'excerpt_length'    => array(
			'type'        => 'number',
			'label'       => __( '"Read more" after (characters)', 'wholefeed-customer-reviews' ),
			'min'         => 0,
			'max'         => 5000,
			'description' => __( '0 shows the full text. Otherwise longer reviews are cut at the nearest word, with a "Read more" button. Minimum 40; try 280.', 'wholefeed-customer-reviews' ),
		),
		'show_import_label' => array(
			'type'        => 'checkbox',
			'label'       => __( 'Imported reviews', 'wholefeed-customer-reviews' ),
			'text'        => __( 'Show "Imported from Google" on reviews synced from your Google Business Profile', 'wholefeed-customer-reviews' ),
			'description' => __( 'A plain statement of where the review came from, for reviews brought in by the Google import. Off by default.', 'wholefeed-customer-reviews' ),
		),
		'show_review_links' => array(
			'type'        => 'checkbox',
			'label'       => __( 'Review links', 'wholefeed-customer-reviews' ),
			'text'        => __( 'Show a "View on Google" style link on reviews that have a URL', 'wholefeed-customer-reviews' ),
			'description' => __( 'Set the URL on each review. Links open in a new tab and let visitors check the original.', 'wholefeed-customer-reviews' ),
		),
		'show_date'         => array(
			'type'  => 'checkbox',
			'label' => __( 'Review dates', 'wholefeed-customer-reviews' ),
			'text'  => __( 'Show the date under the reviewer\'s name', 'wholefeed-customer-reviews' ),
		),
		'show_source_badge' => array(
			'type'  => 'checkbox',
			'label' => __( 'Review source', 'wholefeed-customer-reviews' ),
			'text'  => __( 'Show where each review came from (for example "Google") under the reviewer\'s name', 'wholefeed-customer-reviews' ),
		),
	);

	foreach ( $display_fields as $key => $field ) {
		$field['key'] = $key;
		add_settings_field( 'wholefeed_' . $key, $field['label'], 'wholefeed_render_field', 'wholefeed-settings', 'wholefeed_display_section', $field );
	}

	/* "Leave us a review" buttons ---------------------------------- */

	add_settings_section(
		'wholefeed_cta_section',
		__( '"Leave us a review" buttons', 'wholefeed-customer-reviews' ),
		function () {
			echo '<p>' . esc_html__( 'Optional buttons under the reviews that take visitors straight to your review page on each platform. Off by default. Add a link for each platform you want a button for. To place the buttons elsewhere, use the [wholefeed_buttons] shortcode.', 'wholefeed-customer-reviews' ) . '</p>';
		},
		'wholefeed-settings'
	);

	$cta_fields = array(
		'cta_enabled' => array(
			'type'        => 'checkbox',
			'label'       => __( 'Show buttons', 'wholefeed-customer-reviews' ),
			'text'        => __( 'Show the buttons under the reviews', 'wholefeed-customer-reviews' ),
			'description' => __( 'Only platforms with a link below get a button. To override for one shortcode, add buttons="yes" or buttons="no"; in the block, use the "Leave us a review" buttons option.', 'wholefeed-customer-reviews' ),
		),
		'cta_heading' => array(
			'type'        => 'text',
			'label'       => __( 'Heading above the buttons', 'wholefeed-customer-reviews' ),
			'placeholder' => __( 'Had a good experience? Leave us a review.', 'wholefeed-customer-reviews' ),
			'description' => __( 'Leave blank to use the text shown in grey. Enter a single hyphen (-) for no heading.', 'wholefeed-customer-reviews' ),
		),
		'cta_new_tab' => array(
			'type'  => 'checkbox',
			'label' => __( 'Open in a new tab', 'wholefeed-customer-reviews' ),
			'text'  => __( 'Open the review page in a new browser tab so visitors keep your site open', 'wholefeed-customer-reviews' ),
		),
		'cta_links'   => array(
			'type'  => 'cta_links',
			'label' => __( 'Platforms', 'wholefeed-customer-reviews' ),
		),
	);

	foreach ( $cta_fields as $key => $field ) {
		$field['key'] = $key;
		add_settings_field( 'wholefeed_' . $key, $field['label'], 'wholefeed_render_field', 'wholefeed-settings', 'wholefeed_cta_section', $field );
	}

	/* Appearance --------------------------------------------------- */

	add_settings_section(
		'wholefeed_appearance_section',
		__( 'Appearance', 'wholefeed-customer-reviews' ),
		function () {
			echo '<p>' . esc_html__( 'Colours and shape of the reviews display. Changes apply site-wide when you save; the preview shows them as you go.', 'wholefeed-customer-reviews' ) . '</p>';
			wholefeed_render_style_preview();
		},
		'wholefeed-settings'
	);

	$options = wholefeed_get_options();
	$choices = wholefeed_style_choices();

	$style_fields = array(
		'color_scheme' => array(
			'type'        => 'select',
			'label'       => __( 'Colour scheme', 'wholefeed-customer-reviews' ),
			'choices'     => $choices['color_scheme'],
			'description' => __( '"Match my theme" takes the text and card colours from your theme, so the reviews follow its light and dark modes (including a light/dark switch on your site). Light and Dark each have card colours you can change below; following the visitor\'s device uses both. Only the settings that apply to your choices are shown.', 'wholefeed-customer-reviews' ),
		),
		'card_style'   => array(
			'type'    => 'select',
			'label'   => __( 'Card style', 'wholefeed-customer-reviews' ),
			'choices' => $choices['card_style'],
		),
		'hover_lift'   => array(
			'type' => 'checkbox',
			'label' => __( 'Hover effect', 'wholefeed-customer-reviews' ),
			'text'  => __( 'Lift cards slightly when the mouse is over them', 'wholefeed-customer-reviews' ),
		),
		'density'      => array(
			'type'        => 'select',
			'label'       => __( 'Spacing', 'wholefeed-customer-reviews' ),
			'choices'     => $choices['density'],
			'description' => __( 'Compact suits sidebars and footers.', 'wholefeed-customer-reviews' ),
		),
		'text_size'    => array(
			'type'    => 'select',
			'label'   => __( 'Text size', 'wholefeed-customer-reviews' ),
			'choices' => $choices['text_size'],
		),
		'summary_position' => array(
			'type'        => 'select',
			'label'       => __( 'Summary position', 'wholefeed-customer-reviews' ),
			'choices'     => $choices['summary_position'],
			'description' => __( 'Where the rating summary sits. Beside the reviews moves it above them when there isn\'t room, such as on phones.', 'wholefeed-customer-reviews' ),
		),
		'summary_align'    => array(
			'type'    => 'select',
			'label'   => __( 'Summary alignment', 'wholefeed-customer-reviews' ),
			'choices' => $choices['summary_align'],
		),
		'card_align'       => array(
			'type'        => 'select',
			'label'       => __( 'Review alignment', 'wholefeed-customer-reviews' ),
			'choices'     => $choices['card_align'],
			'description' => __( 'Lines up the name, stars and text inside each review. Centred puts the avatar above the name.', 'wholefeed-customer-reviews' ),
		),
		'avatar_shape'     => array(
			'type'    => 'select',
			'label'   => __( 'Avatars', 'wholefeed-customer-reviews' ),
			'choices' => $choices['avatar_shape'],
		),
	);

	foreach ( $style_fields as $key => $field ) {
		$field['key'] = $key;
		add_settings_field( 'wholefeed_' . $key, $field['label'], 'wholefeed_render_field', 'wholefeed-settings', 'wholefeed_appearance_section', $field );
	}

	// Check the stars against the card backgrounds the saved scheme uses,
	// light and dark separately. "Match my theme" takes its background from
	// the page, so it can't be checked here.
	$light_star = '' !== $options['star_color'] ? $options['star_color'] : $options['accent_color'];
	$dark_star  = $options['dark_star_color'];
	if ( '' === $dark_star ) {
		$dark_star = '' !== $options['star_color'] ? $options['star_color'] : ( '' !== $options['dark_accent_color'] ? $options['dark_accent_color'] : $options['accent_color'] );
	}
	$star_note = function ( $star, $background ) {
		$ratio = wholefeed_contrast_ratio( $star, $background );
		/* translators: %s: contrast ratio, e.g. 2.1 */
		return $ratio < 3 ? ' ' . sprintf( __( 'Note: the stars contrast with the card background at only %s:1; 3:1 or more is easier to see.', 'wholefeed-customer-reviews' ), number_format_i18n( $ratio, 1 ) ) : '';
	};
	$light_note = in_array( $options['color_scheme'], array( 'light', 'auto' ), true ) ? $star_note( $light_star, $options['card_bg_color'] ) : '';
	$dark_note  = in_array( $options['color_scheme'], array( 'dark', 'auto' ), true ) ? $star_note( $dark_star, $options['dark_card_bg_color'] ) : '';

	$mark_fields = array(
		'star_color'        => array( __( 'Star colour', 'wholefeed-customer-reviews' ), __( 'The filled part of the star ratings. Blank uses the accent colour.', 'wholefeed-customer-reviews' ) . $light_note ),
		'accent_color'      => array( __( 'Accent colour', 'wholefeed-customer-reviews' ), __( 'Highlights: the border on buttons and arrows when hovered or focused, and the current page number.', 'wholefeed-customer-reviews' ) ),
		'dark_star_color'   => array( __( 'Star colour (dark)', 'wholefeed-customer-reviews' ), __( 'Blank uses the light star colour.', 'wholefeed-customer-reviews' ) . $dark_note ),
		'dark_accent_color' => array( __( 'Accent colour (dark)', 'wholefeed-customer-reviews' ), __( 'Blank uses the light accent colour.', 'wholefeed-customer-reviews' ) ),
	);

	foreach ( $mark_fields as $key => $field ) {
		add_settings_field(
			'wholefeed_' . $key,
			$field[0],
			'wholefeed_render_field',
			'wholefeed-settings',
			'wholefeed_appearance_section',
			array(
				'key'         => $key,
				'type'        => 'color',
				'description' => $field[1],
			)
		);
	}

	add_settings_field(
		'wholefeed_theme_dark_selector',
		__( 'Theme dark mode', 'wholefeed-customer-reviews' ),
		'wholefeed_render_field',
		'wholefeed-settings',
		'wholefeed_appearance_section',
		array(
			'key'         => 'theme_dark_selector',
			'type'        => 'text',
			'code'        => true,
			'description' => __( 'How the reviews tell that your theme is in dark mode, so the dark star and accent colours apply: CSS selectors that match the page, or a section, in dark mode. The default covers common themes and dark mode plugins. Leave it empty if your theme switches with the visitor\'s device setting.', 'wholefeed-customer-reviews' ),
		)
	);

	$color_fields = array(
		'card_bg_color'      => array( __( 'Card background', 'wholefeed-customer-reviews' ), '' ),
		'border_color'       => array( __( 'Card border', 'wholefeed-customer-reviews' ), '' ),
		'text_color'         => array( __( 'Review text', 'wholefeed-customer-reviews' ), '' ),
		'meta_color'         => array( __( 'Dates and labels', 'wholefeed-customer-reviews' ), __( 'The review count line, dates, source badges and links. Small text: aim for 4.5:1 contrast with the card.', 'wholefeed-customer-reviews' ) ),
		'dark_card_bg_color' => array( __( 'Card background (dark)', 'wholefeed-customer-reviews' ), '' ),
		'dark_border_color'  => array( __( 'Card border (dark)', 'wholefeed-customer-reviews' ), '' ),
		'dark_text_color'    => array( __( 'Review text (dark)', 'wholefeed-customer-reviews' ), '' ),
		'dark_meta_color'    => array( __( 'Dates and labels (dark)', 'wholefeed-customer-reviews' ), __( 'The Default button on each colour restores the original.', 'wholefeed-customer-reviews' ) ),
	);

	foreach ( $color_fields as $key => $field ) {
		add_settings_field(
			'wholefeed_' . $key,
			$field[0],
			'wholefeed_render_field',
			'wholefeed-settings',
			'wholefeed_appearance_section',
			array(
				'key'         => $key,
				'type'        => 'color',
				'description' => $field[1],
			)
		);
	}

	add_settings_field(
		'wholefeed_border_radius',
		__( 'Card corner radius (px)', 'wholefeed-customer-reviews' ),
		'wholefeed_render_field',
		'wholefeed-settings',
		'wholefeed_appearance_section',
		array(
			'key'         => 'border_radius',
			'type'        => 'number',
			'min'         => 0,
			'max'         => 60,
			'description' => __( '0 for square corners; 14 is the default.', 'wholefeed-customer-reviews' ),
		)
	);

	add_settings_field(
		'wholefeed_avatar_colors',
		__( 'Avatar colours', 'wholefeed-customer-reviews' ),
		'wholefeed_render_field',
		'wholefeed-settings',
		'wholefeed_appearance_section',
		array(
			'key'  => 'avatar_colors',
			'type' => 'avatar',
		)
	);

	/* Data --------------------------------------------------------- */

	add_settings_section(
		'wholefeed_data_section',
		__( 'Data', 'wholefeed-customer-reviews' ),
		function () {
			$url = admin_url( 'edit.php?post_type=wholefeed_review&page=wholefeed-import-export' );
			echo '<p>' . wp_kses_post(
				sprintf(
					/* translators: %s: link to the Import / Export screen */
					__( 'To add many reviews at once or take a backup, use <a href="%s">Import / Export</a>.', 'wholefeed-customer-reviews' ),
					esc_url( $url )
				)
			) . '</p>';
		},
		'wholefeed-settings'
	);

	add_settings_field(
		'wholefeed_delete_on_uninstall',
		__( 'On uninstall', 'wholefeed-customer-reviews' ),
		'wholefeed_render_field',
		'wholefeed-settings',
		'wholefeed_data_section',
		array(
			'key'         => 'delete_on_uninstall',
			'type'        => 'checkbox',
			'text'        => __( 'Delete all reviews when the plugin is deleted', 'wholefeed-customer-reviews' ),
			'description' => __( 'Off by default so an accidental uninstall cannot destroy your reviews. Settings are always removed on uninstall.', 'wholefeed-customer-reviews' ),
		)
	);

	// Fields with a single input get a real <label> on their title, so
	// screen readers name the input (checkboxes and the tables label their own).
	global $wp_settings_fields;
	if ( isset( $wp_settings_fields['wholefeed-settings'] ) ) {
		foreach ( $wp_settings_fields['wholefeed-settings'] as $section => $fields ) {
			foreach ( $fields as $field_id => $field ) {
				if ( isset( $field['args']['type'] ) && in_array( $field['args']['type'], array( 'text', 'number', 'select', 'color' ), true ) ) {
					$wp_settings_fields['wholefeed-settings'][ $section ][ $field_id ]['args']['label_for'] = 'if-reviews-' . str_replace( '_', '-', $field['args']['key'] );
				}
			}
		}
	}
}
add_action( 'admin_init', 'wholefeed_register_settings' );

/**
 * Generic field renderer.
 *
 * @param array $args Field definition (key, type, and type-specific extras).
 */
function wholefeed_render_field( $args ) {

	$options  = wholefeed_get_options();
	$defaults = wholefeed_default_options();
	$key      = $args['key'];
	$value    = isset( $options[ $key ] ) ? $options[ $key ] : '';
	$name     = WHOLEFEED_OPTION_KEY . '[' . $key . ']';
	$id       = 'if-reviews-' . str_replace( '_', '-', $key );

	// Help text below the field is linked to it, so it is read with the input.
	$described = ! empty( $args['description'] ) ? ' aria-describedby="' . esc_attr( $id . '-description' ) . '"' : '';
	// Selectors and similar code: no spellcheck or autocorrect.
	$code = ! empty( $args['code'] ) ? ' spellcheck="false" autocapitalize="none" autocorrect="off"' : '';

	switch ( $args['type'] ) {

		case 'checkbox':
			?>
			<label for="<?php echo esc_attr( $id ); ?>">
				<input type="checkbox" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="1" <?php checked( (int) $value, 1 ); ?><?php echo $described; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr above. ?>>
				<?php echo esc_html( isset( $args['text'] ) ? $args['text'] : '' ); ?>
			</label>
			<?php
			break;

		case 'text':
			?>
			<input type="text" class="regular-text" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" placeholder="<?php echo esc_attr( isset( $args['placeholder'] ) ? $args['placeholder'] : '' ); ?>"<?php echo $described . $code; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- fixed strings and esc_attr. ?>>
			<?php
			break;

		case 'number':
			?>
			<input type="number" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" min="<?php echo esc_attr( isset( $args['min'] ) ? $args['min'] : 0 ); ?>" max="<?php echo esc_attr( isset( $args['max'] ) ? $args['max'] : '' ); ?>" step="1" style="width: 90px;"<?php echo $described; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr above. ?>>
			<?php
			break;

		case 'select':
			?>
			<select id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>"<?php echo $described; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr above. ?>>
				<?php foreach ( $args['choices'] as $choice => $label ) : ?>
					<option value="<?php echo esc_attr( $choice ); ?>" <?php selected( $value, $choice ); ?>><?php echo esc_html( $label ); ?></option>
				<?php endforeach; ?>
			</select>
			<?php
			break;

		case 'color':
			?>
			<input type="text" class="if-reviews-color-picker" id="<?php echo esc_attr( $id ); ?>" name="<?php echo esc_attr( $name ); ?>" value="<?php echo esc_attr( $value ); ?>" data-default-color="<?php echo esc_attr( $defaults[ $key ] ); ?>"<?php echo $described; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built with esc_attr above. ?>>
			<?php
			break;

		case 'cta_links':
			$links = is_array( $value ) ? $value : array();
			?>
			<table class="widefat striped if-cta-table" style="max-width: 900px;">
				<thead>
					<tr>
						<th style="width: 22%;"><?php esc_html_e( 'Platform', 'wholefeed-customer-reviews' ); ?></th>
						<th style="width: 28%;"><?php esc_html_e( 'Button text', 'wholefeed-customer-reviews' ); ?></th>
						<th><?php esc_html_e( 'Link to your review page', 'wholefeed-customer-reviews' ); ?></th>
					</tr>
				</thead>
				<tbody>
					<?php foreach ( wholefeed_get_sources() as $source_key => $source ) : ?>
						<?php
						if ( 'direct' === $source_key ) {
							continue;
						}

						$row_text = isset( $links[ $source_key ]['text'] ) ? $links[ $source_key ]['text'] : '';
						$row_url  = isset( $links[ $source_key ]['url'] ) ? $links[ $source_key ]['url'] : '';
						$row_name = $name . '[' . $source_key . ']';
						$row_id   = $id . '-' . $source_key;
						$default  = ( 'other' === $source_key )
							? __( 'Leave a review', 'wholefeed-customer-reviews' )
							/* translators: %s: platform name */
							: sprintf( __( 'Review us on %s', 'wholefeed-customer-reviews' ), $source['label'] );
						?>
						<tr>
							<td>
								<label for="<?php echo esc_attr( $row_id ); ?>-url" style="display:inline-flex;align-items:center;gap:6px;font-weight:600;">
									<?php echo wholefeed_source_icon_html( wholefeed_get_source( $source_key ) ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- sanitised with wp_kses. ?>
									<?php echo esc_html( $source['label'] ); ?>
								</label>
							</td>
							<td>
								<input type="text" class="widefat" id="<?php echo esc_attr( $row_id ); ?>-text" name="<?php echo esc_attr( $row_name ); ?>[text]" value="<?php echo esc_attr( $row_text ); ?>" placeholder="<?php echo esc_attr( $default ); ?>" aria-label="<?php echo esc_attr( sprintf( /* translators: %s: platform name, e.g. Google */ __( 'Button text for %s', 'wholefeed-customer-reviews' ), $source['label'] ) ); ?>">
							</td>
							<td>
								<input type="url" class="widefat" id="<?php echo esc_attr( $row_id ); ?>-url" name="<?php echo esc_attr( $row_name ); ?>[url]" value="<?php echo esc_attr( $row_url ); ?>" placeholder="https://">
								<details class="if-help">
									<summary><?php esc_html_e( 'Where do I find this link?', 'wholefeed-customer-reviews' ); ?></summary>
									<p><?php echo esc_html( wholefeed_cta_help( $source_key ) ); ?></p>
								</details>
							</td>
						</tr>
					<?php endforeach; ?>
				</tbody>
			</table>
			<p class="description">
				<?php esc_html_e( 'Leave the link blank for any platform you do not want a button for. Leave the button text blank to use the text shown in grey.', 'wholefeed-customer-reviews' ); ?>
			</p>
			<?php
			break;

		case 'avatar':
			$colors    = wholefeed_get_avatar_colors( $options );
			$list_name = WHOLEFEED_OPTION_KEY . '[avatar_colors_list][]';
			?>
			<div class="if-swatches" id="<?php echo esc_attr( $id ); ?>">
				<div class="if-swatch-list">
					<?php foreach ( $colors as $hex ) : ?>
						<div class="if-swatch-row">
							<input type="text" class="if-reviews-color-picker" name="<?php echo esc_attr( $list_name ); ?>" value="#<?php echo esc_attr( $hex ); ?>" aria-label="<?php esc_attr_e( 'Avatar colour', 'wholefeed-customer-reviews' ); ?>">
							<button type="button" class="button-link if-swatch-remove" aria-label="<?php esc_attr_e( 'Remove this colour', 'wholefeed-customer-reviews' ); ?>"><?php esc_html_e( 'Remove', 'wholefeed-customer-reviews' ); ?></button>
						</div>
					<?php endforeach; ?>
				</div>
				<template class="if-swatch-template">
					<div class="if-swatch-row">
						<input type="text" class="if-reviews-color-picker" name="<?php echo esc_attr( $list_name ); ?>" value="" aria-label="<?php esc_attr_e( 'Avatar colour', 'wholefeed-customer-reviews' ); ?>">
						<button type="button" class="button-link if-swatch-remove" aria-label="<?php esc_attr_e( 'Remove this colour', 'wholefeed-customer-reviews' ); ?>"><?php esc_html_e( 'Remove', 'wholefeed-customer-reviews' ); ?></button>
					</div>
				</template>
				<p style="margin:8px 0 0;">
					<button type="button" class="button if-swatch-add"><?php esc_html_e( 'Add colour', 'wholefeed-customer-reviews' ); ?></button>
				</p>
			</div>
			<p class="description">
				<?php esc_html_e( 'Each reviewer gets a colour based on their name, so the same person always has the same colour. If two neighbouring avatars would match, one takes the next colour in the list. Avatar text is set light or dark automatically. Remove every colour to restore the defaults.', 'wholefeed-customer-reviews' ); ?>
			</p>
			<?php
			break;
	}

	if ( ! empty( $args['description'] ) ) {
		echo '<p class="description" id="' . esc_attr( $id . '-description' ) . '">' . esc_html( $args['description'] ) . '</p>';
	}

	// A note the settings script shows only when it applies.
	if ( ! empty( $args['note'] ) ) {
		echo '<p class="description if-reviews-field-note" id="' . esc_attr( $id . '-note' ) . '" hidden>' . esc_html( $args['note'] ) . '</p>';
	}
}

/**
 * The settings page itself, plus a shortcode reference.
 */
function wholefeed_render_settings_page() {

	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}
	?>
	<div class="wrap">
		<h1><?php esc_html_e( 'Reviews Display Settings', 'wholefeed-customer-reviews' ); ?></h1>

		<form method="post" action="options.php" id="if-reviews-settings-form">
			<?php
			settings_fields( 'wholefeed_settings_group' );
			do_settings_sections( 'wholefeed-settings' );
			submit_button();
			?>
		</form>

		<hr>

		<h2><?php esc_html_e( 'Shortcode reference', 'wholefeed-customer-reviews' ); ?></h2>
		<p>
			<?php esc_html_e( 'Place the shortcode in any page, post, widget or block. Attributes override the defaults above for that one instance.', 'wholefeed-customer-reviews' ); ?>
		</p>
		<table class="widefat striped" style="max-width: 900px;">
			<thead>
				<tr>
					<th><?php esc_html_e( 'Example', 'wholefeed-customer-reviews' ); ?></th>
					<th><?php esc_html_e( 'What it does', 'wholefeed-customer-reviews' ); ?></th>
				</tr>
			</thead>
			<tbody>
				<tr><td><code>[wholefeed_reviews]</code></td><td><?php esc_html_e( 'All visible reviews with the defaults above.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews layout="carousel"]</code></td><td><?php esc_html_e( 'Horizontal carousel with previous/next buttons. Also: grid, list.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews columns="2"]</code></td><td><?php esc_html_e( 'Grid with up to two columns (1-4).', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews limit="6"]</code></td><td><?php esc_html_e( 'Show six, with a "Show more" button for the rest.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews limit="6" show_more="no"]</code></td><td><?php esc_html_e( 'Show six and stop.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews source="google"]</code></td><td><?php esc_html_e( 'Only reviews from one source. The header then describes that source alone. Comma-separate several: "google,facebook".', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews order="highest"]</code></td><td><?php esc_html_e( 'Sort order: newest, oldest, highest, random.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews show_header="no"]</code></td><td><?php esc_html_e( 'Cards only, no summary header.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews title="What our clients say"]</code></td><td><?php esc_html_e( 'Custom header title for this instance.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews category="mortgages"]</code></td><td><?php esc_html_e( 'Only reviews in one category (by slug; comma-separate several). The header then describes that subset.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews paginate="12"]</code></td><td><?php esc_html_e( 'Numbered pages of twelve instead of a "Show more" button. Use one paginated shortcode per page.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews layout="carousel" autoplay="6"]</code></td><td><?php esc_html_e( 'Carousel that moves on every six seconds (0 to disable).', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews scheme="dark"]</code></td><td><?php esc_html_e( 'Colour scheme for this instance: theme (match my theme), light, dark or auto (follow the visitor\'s device).', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews card_style="outlined"]</code></td><td><?php esc_html_e( 'Card style for this instance: shadow, outlined, flat or minimal.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews density="compact"]</code></td><td><?php esc_html_e( 'Spacing for this instance: compact, comfortable or spacious.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews summary="left"]</code></td><td><?php esc_html_e( 'Where the rating summary sits for this instance: top, bottom, left or right.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews summary_align="center" card_align="center"]</code></td><td><?php esc_html_e( 'Alignment of the summary and of the text inside each review: start (left), center or end (right).', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_review id="42"]</code></td><td><?php esc_html_e( 'One review on its own as a featured quote (or use the Featured Review block). The ID is in the address bar when editing the review. Accepts scheme, card_style, density and card_align too.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_rating]</code></td><td><?php esc_html_e( 'Inline badge: "★★★★★ 4.8 from 120 reviews". Accepts source and category; stars="no" or count="no" trims it.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_reviews buttons="yes"]</code></td><td><?php esc_html_e( 'Force the "Leave us a review" buttons on (or "no" to hide them) for this instance.', 'wholefeed-customer-reviews' ); ?></td></tr>
				<tr><td><code>[wholefeed_buttons]</code></td><td><?php esc_html_e( 'The "Leave us a review" buttons on their own, anywhere. Add heading="..." for a different heading or heading="-" for none.', 'wholefeed-customer-reviews' ); ?></td></tr>
			</tbody>
		</table>

		<h3 style="margin-top:24px;"><?php esc_html_e( 'Source keys', 'wholefeed-customer-reviews' ); ?></h3>
		<p>
			<?php
			$keys = array();
			foreach ( wholefeed_get_sources() as $key => $source ) {
				$keys[] = '<code>' . esc_html( $key ) . '</code> (' . esc_html( $source['label'] ) . ')';
			}
			echo wp_kses_post( implode( ', ', $keys ) );
			?>
		</p>
	</div>
	<?php
}

/**
 * Load the WordPress colour picker only on our settings screen.
 *
 * @param string $hook Current admin page hook.
 */
function wholefeed_settings_assets( $hook ) {

	if ( 'wholefeed_review_page_wholefeed-settings' !== $hook ) {
		return;
	}

	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_script( 'wp-color-picker' );

	// The live preview uses the real front-end stylesheet.
	wholefeed_register_assets();
	wp_enqueue_style( 'wholefeed-style' );
	wp_add_inline_style( 'wholefeed-style', wholefeed_build_dynamic_css() );

	wp_add_inline_style(
		'common',
		'.if-cta-table td{vertical-align:top}'
		. '.if-cta-table .if-source-icon{width:16px;height:16px;color:#646970}'
		. '.if-help{margin-top:6px}'
		. '.if-help summary{cursor:pointer;font-size:12px;color:#2271b1}'
		. '.if-help summary:hover{color:#135e96}'
		. '.if-help p{margin:4px 0 0;font-size:12px;color:#646970;max-width:520px}'
		. '.if-swatch-row{display:flex;align-items:flex-start;gap:12px;margin:0 0 8px}'
		. '.if-swatch-row .wp-picker-container{flex:0 0 auto}'
		. '.if-swatch-remove{margin-top:6px;color:#b32d2e}'
		. '.if-swatch-remove:hover{color:#8a1f20}'
		. '.if-style-preview{max-width:760px;margin:12px 0 4px;padding:20px;border:1px solid #dcdcde;border-radius:6px;background:#fff;color:#3c434a}'
		. '.if-style-preview.if-preview-dark{background:#1d1c19;color:#e8e6e1}'
		. '.if-style-preview-bar{display:flex;flex-wrap:wrap;gap:12px;align-items:center;margin:0 0 14px}'
		. '.if-reviews-locked{opacity:.6;cursor:not-allowed}'
		. '.if-reviews-field-note{max-width:640px;color:#3c434a}'
	);

	$js = <<<'JS'
jQuery(function ($) {
	var themePalette = window.wholefeedThemePalette || [];

	function initPickers(scope) {
		$(scope).find('.if-reviews-color-picker').each(function () {
			if (!$(this).closest('.wp-picker-container').length) {
				// The theme's own colours as swatches, when it has a palette.
				$(this).wpColorPicker(themePalette.length ? { palettes: themePalette } : {});
			}
		});
	}

	initPickers(document);

	/* Live preview and presets ---------------------------------- */

	var preview = $('#if-reviews-preview');
	var field = function (key) { return $('[name="wholefeed_options[' + key + ']"]'); };
	// Card colours: [light field, dark field].
	var cardVars = {
		'--if-card-bg-color': ['card_bg_color', 'dark_card_bg_color'],
		'--if-border-color': ['border_color', 'dark_border_color'],
		'--if-text-color': ['text_color', 'dark_text_color'],
		'--if-meta-color': ['meta_color', 'dark_meta_color']
	};
	var classFields = {
		color_scheme: ['if-scheme-', 'light'],
		card_style: ['if-card-', 'shadow'],
		density: ['if-density-', 'comfortable'],
		text_size: ['if-text-', 'default'],
		summary_position: ['if-summary-', 'top'],
		summary_align: ['if-summary-align-', 'start'],
		card_align: ['if-align-', 'start'],
		avatar_shape: ['if-avatar-shape-', 'circle']
	};
	var previewHeader = preview.children('.if-reviews-header');

	// With the Dark scheme alone the light star and accent fields are hidden,
	// so fill blank dark ones with the light colours they would use anyway.
	// Switching away again clears any fill that wasn't changed, so blank
	// still means "same as light" for the other schemes.
	function fillDarkMarks(on) {
		$.each({ dark_accent_color: 'accent_color', dark_star_color: 'star_color' }, function (dark, light) {
			var input = field(dark);
			var filled = input.data('ifFilled');
			if (on && !input.val() && field(light).val()) {
				input.data('ifFilled', field(light).val());
				input.wpColorPicker('color', field(light).val());
			} else if (!on && filled) {
				input.removeData('ifFilled');
				if (input.val() === filled) {
					input.val('');
					input.closest('.wp-picker-container').find('.wp-color-result').css('background-color', '');
				}
			}
		});
	}

	function setVar(name, value) {
		var el = preview.get(0);
		if (!el) { return; }
		if (value) { el.style.setProperty(name, value); } else { el.style.removeProperty(name); }
	}

	function refresh() {
		if (!preview.length) { return; }
		var scheme = field('color_scheme').val();
		var card = field('card_style').val();
		var darkPage = scheme === 'dark' || $('#if-reviews-preview-dark').is(':checked');
		// "Following the visitor's device" previews its dark colours in dark mode.
		var useDark = scheme === 'dark' || (scheme === 'auto' && darkPage);
		fillDarkMarks(scheme === 'dark');
		// Dark star and accent colours: blank ones fall back to the light ones.
		// With "Match my theme", "Preview in dark mode" stands in for the theme's dark mode.
		var darkMarks = useDark || (scheme === 'theme' && darkPage);
		setVar('--if-accent-color', (darkMarks && field('dark_accent_color').val()) || field('accent_color').val());
		setVar('--if-star-color', (darkMarks && field('dark_star_color').val()) || field('star_color').val());
		// "Match my theme" takes its card colours from the page, as on the site.
		$.each(cardVars, function (cssVar, keys) {
			setVar(cssVar, scheme === 'theme' ? '' : field(keys[useDark ? 1 : 0]).val());
		});

		// Summary position: move the preview's summary like the site does.
		var position = field('summary_position').val();
		var side = position === 'left' || position === 'right';
		if (position === 'bottom') { preview.append(previewHeader); } else { preview.prepend(previewHeader); }
		$('#if-reviews-avatar-colors').closest('tr').toggle(field('avatar_shape').val() !== 'none');

		// Show only the settings that apply to the current choices.
		var showLight = scheme === 'light' || scheme === 'auto';
		var showDark = scheme === 'dark' || scheme === 'auto';
		var header = field('show_header').is(':checked');
		previewHeader.toggle(header);
		preview.toggleClass('if-has-side-summary', side && header);
		$.each({
			star_color: scheme !== 'dark',
			accent_color: scheme !== 'dark',
			dark_star_color: scheme !== 'light',
			dark_accent_color: scheme !== 'light',
			theme_dark_selector: scheme === 'theme',
			summary_position: header,
			summary_align: header,
			card_bg_color: showLight && card !== 'minimal',
			border_color: showLight && card !== 'flat',
			text_color: showLight,
			meta_color: showLight,
			dark_card_bg_color: showDark && card !== 'minimal',
			dark_border_color: showDark && card !== 'flat',
			dark_text_color: showDark,
			dark_meta_color: showDark,
			border_radius: card !== 'minimal'
		}, function (key, show) {
			field(key).closest('tr').toggle(show);
		});
		setVar('--if-border-radius', (parseInt(field('border_radius').val(), 10) || 0) + 'px');
		$.each(classFields, function (key, info) {
			var value = field(key).val();
			preview.removeClass(function (i, cls) {
				return (cls.match(new RegExp('(^|\\s)' + info[0] + '\\S+', 'g')) || []).join(' ');
			});
			if (value && value !== info[1]) { preview.addClass(info[0] + value); }
		});
		preview.toggleClass('if-hover-lift', field('hover_lift').is(':checked'));
		$('.if-style-preview').toggleClass('if-preview-dark', darkPage);
	}

	// Colour pickers report changes through their own callbacks.
	$('.if-reviews-color-picker').each(function () {
		var input = $(this);
		if (input.closest('.if-swatches').length) { return; }
		input.wpColorPicker('option', 'change', function (event, ui) {
			input.val(ui.color.toString());
			refresh();
		});
		input.wpColorPicker('option', 'clear', function () {
			input.val('');
			refresh();
		});
	});
	$('#if-reviews-settings-form').on('change input', 'select, input', refresh);

	/* "Show more" is locked on with "Highest rating first" -------- */

	var showMore = field('show_more');
	var showMoreNote = $('#if-reviews-show-more-note');

	function lockShowMore() {
		var locked = field('order').val() === 'highest';
		if (locked && !showMore.prop('disabled')) {
			showMore.data('ifChosen', showMore.prop('checked'));
		}
		if (!locked && showMore.prop('disabled')) {
			showMore.prop('checked', !!showMore.data('ifChosen'));
		}
		if (locked) {
			showMore.prop('checked', true);
		}
		showMore.prop('disabled', locked).attr('aria-describedby', locked ? 'if-reviews-show-more-note' : 'if-reviews-show-more-description');
		showMore.closest('label').toggleClass('if-reviews-locked', locked);
		showMoreNote.prop('hidden', !locked);
		$('#if-reviews-show-more-description').prop('hidden', locked);
	}

	field('order').on('change', lockShowMore);
	lockShowMore();

	// A disabled checkbox isn't submitted; send its locked value instead.
	// (Saving forces it on for this order anyway, see wholefeed_sanitize_options().)
	$('#if-reviews-settings-form').on('submit', function () {
		if (showMore.prop('disabled')) {
			$('<input type="hidden">').attr('name', showMore.attr('name')).val('1').appendTo(this);
		}
	});
	$('#if-reviews-preview-dark').on('change', refresh);

	var presets = {
		theme: { color_scheme: 'theme', card_style: 'shadow', density: 'comfortable', text_size: 'default', hover_lift: false, border_radius: 14, star_color: '#f5a623' },
		classic: { color_scheme: 'light', card_style: 'shadow', density: 'comfortable', text_size: 'default', hover_lift: false, border_radius: 14, accent_color: '#f5a623', star_color: '', card_bg_color: '#ffffff', border_color: '#d6d6d6', text_color: '#4b5563', meta_color: '#6b7280' },
		minimal: { color_scheme: 'light', card_style: 'minimal', density: 'comfortable', text_size: 'default', hover_lift: false, border_radius: 0, accent_color: '#1f2937', star_color: '#f5a623', card_bg_color: '#ffffff', border_color: '#e5e7eb', text_color: '#374151', meta_color: '#6b7280' },
		outlined: { color_scheme: 'light', card_style: 'outlined', density: 'comfortable', text_size: 'default', hover_lift: false, border_radius: 8, accent_color: '#2563eb', star_color: '#f5a623', card_bg_color: '#ffffff', border_color: '#cbd5e1', text_color: '#334155', meta_color: '#64748b' },
		dark: { color_scheme: 'dark', card_style: 'flat', density: 'comfortable', text_size: 'default', hover_lift: false, border_radius: 14, dark_accent_color: '#fbbf24', dark_star_color: '', dark_card_bg_color: '#1c1c1c', dark_border_color: '#333333', dark_text_color: '#e8e8e8', dark_meta_color: '#a6a6a6' },
		compact: { color_scheme: 'light', card_style: 'outlined', density: 'compact', text_size: 'small', hover_lift: false, border_radius: 8, accent_color: '#f5a623', star_color: '', card_bg_color: '#ffffff', border_color: '#d6d6d6', text_color: '#4b5563', meta_color: '#6b7280' }
	};

	$('#if-reviews-preset-apply').on('click', function () {
		var preset = presets[$('#if-reviews-preset').val()];
		if (!preset) { return; }
		$.each(preset, function (key, value) {
			var input = field(key);
			if (input.is(':checkbox')) {
				input.prop('checked', !!value);
			} else if (input.hasClass('if-reviews-color-picker')) {
				if (value) {
					input.wpColorPicker('color', value);
				} else {
					input.val('');
					input.closest('.wp-picker-container').find('.wp-color-result').css('background-color', '');
				}
			} else {
				input.val(value);
			}
		});
		refresh();
		$('#if-reviews-preset-note').prop('hidden', false);
	});

	refresh();

	$('.if-swatches').each(function () {
		var box = $(this);
		var list = box.find('.if-swatch-list');
		var template = box.find('.if-swatch-template');

		box.on('click', '.if-swatch-add', function () {
			var row = $(template.html());
			list.append(row);
			initPickers(row);
			row.find('.wp-color-result').trigger('click');
		});

		box.on('click', '.if-swatch-remove', function () {
			$(this).closest('.if-swatch-row').remove();
		});
	});
});
JS;

	wp_add_inline_script( 'wp-color-picker', 'window.wholefeedThemePalette = ' . wp_json_encode( wholefeed_theme_palette() ) . ';', 'before' );
	wp_add_inline_script( 'wp-color-picker', $js );
}
add_action( 'admin_enqueue_scripts', 'wholefeed_settings_assets' );

/**
 * "Settings" link on the Plugins list page.
 *
 * @param array $links Existing action links.
 * @return array
 */
function wholefeed_plugin_action_links( $links ) {

	$settings_url = admin_url( 'edit.php?post_type=wholefeed_review&page=wholefeed-settings' );

	array_unshift( $links, '<a href="' . esc_url( $settings_url ) . '">' . esc_html__( 'Settings', 'wholefeed-customer-reviews' ) . '</a>' );

	return $links;
}
add_filter( 'plugin_action_links_' . WHOLEFEED_PLUGIN_BASENAME, 'wholefeed_plugin_action_links' );

/**
 * Live preview and style presets at the top of the Appearance section.
 * Rendered with the real card markup and front-end stylesheet.
 */
function wholefeed_render_style_preview() {

	$options = wholefeed_get_options();
	$samples = array(
		array(
			'id'           => 0,
			'name'         => __( 'Alex Turner', 'wholefeed-customer-reviews' ),
			'initials'     => 'AT',
			'date'         => gmdate( 'Y-m-d', time() - 20 * DAY_IN_SECONDS ),
			'timestamp'    => time(),
			'rating'       => 5,
			'text'         => __( 'Clear advice from start to finish, and always quick to get back to us. Highly recommended.', 'wholefeed-customer-reviews' ),
			'url'          => '',
			'display'      => true,
			'pinned'       => false,
			'categories'   => array(),
			'source'       => array( 'key' => 'google', 'label' => 'Google' ),
			'synced'       => true,
			'avatar_index' => 0,
		),
		array(
			'id'           => 0,
			'name'         => __( 'Sam Lee', 'wholefeed-customer-reviews' ),
			'initials'     => 'SL',
			'date'         => gmdate( 'Y-m-d', time() - 75 * DAY_IN_SECONDS ),
			'timestamp'    => time(),
			'rating'       => 4,
			'text'         => __( 'Very helpful through a complicated process.', 'wholefeed-customer-reviews' ),
			'url'          => '',
			'display'      => true,
			'pinned'       => false,
			'categories'   => array(),
			'source'       => array( 'key' => 'direct', 'label' => __( 'Direct', 'wholefeed-customer-reviews' ) ),
			'synced'       => false,
			'avatar_index' => 1,
		),
	);
	$stats   = wholefeed_calculate_stats( $samples );
	$classes = array_merge( array( 'if-reviews-wrap', 'if-layout-grid', 'if-columns-2' ), wholefeed_style_classes( $options ) );
	?>
	<div class="if-style-preview-bar">
		<label for="if-reviews-preset"><strong><?php esc_html_e( 'Start from a style', 'wholefeed-customer-reviews' ); ?></strong></label>
		<select id="if-reviews-preset">
			<option value="theme"><?php esc_html_e( 'Match my theme', 'wholefeed-customer-reviews' ); ?></option>
			<option value="classic"><?php esc_html_e( 'Classic (soft shadow)', 'wholefeed-customer-reviews' ); ?></option>
			<option value="minimal"><?php esc_html_e( 'Minimal (dividers)', 'wholefeed-customer-reviews' ); ?></option>
			<option value="outlined"><?php esc_html_e( 'Outlined', 'wholefeed-customer-reviews' ); ?></option>
			<option value="dark"><?php esc_html_e( 'Dark', 'wholefeed-customer-reviews' ); ?></option>
			<option value="compact"><?php esc_html_e( 'Compact (sidebars)', 'wholefeed-customer-reviews' ); ?></option>
		</select>
		<button type="button" class="button" id="if-reviews-preset-apply"><?php esc_html_e( 'Apply to the fields below', 'wholefeed-customer-reviews' ); ?></button>
		<label style="margin-inline-start:auto"><input type="checkbox" id="if-reviews-preview-dark"> <?php esc_html_e( 'Preview in dark mode', 'wholefeed-customer-reviews' ); ?></label>
		<span id="if-reviews-preset-note" class="description" hidden><?php esc_html_e( 'Applied to the preview. Save Changes to use it on your site.', 'wholefeed-customer-reviews' ); ?></span>
	</div>
	<div class="if-style-preview<?php echo 'dark' === $options['color_scheme'] ? ' if-preview-dark' : ''; ?>" aria-label="<?php esc_attr_e( 'Preview', 'wholefeed-customer-reviews' ); ?>">
		<div id="if-reviews-preview" class="<?php echo esc_attr( implode( ' ', $classes ) ); ?>">
			<?php wholefeed_render_header( $stats, '', $options ); ?>
			<div class="if-reviews-main">
				<div class="if-cards-outer">
					<div class="if-cards">
						<?php
						// Avatars are always rendered here so the preview can
						// switch them back on; the shape class hides them.
						foreach ( $samples as $sample ) {
							wholefeed_render_card( $sample, array_merge( $options, array( 'show_import_label' => 1, 'avatar_shape' => 'circle' ) ) );
						}
						?>
					</div>
				</div>
			</div>
		</div>
	</div>
	<?php
}
