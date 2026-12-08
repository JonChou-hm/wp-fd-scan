<?php
/**
 * Elements tab sections (timer + counter bar).
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Summary.
 *
 * @return array<int, array<string, mixed>>
 */
function wpext_dealpulse_deal_elements_sections() {
	$h       = 'WPEXT_Dealpulse_Deal_Fields_Helper';
	$dep     = $h::dep_show( 'timer_visibility' );
	$dep_bar = $h::dep_show( 'bar_visibility' );

	$timer_skins = $h::timer_skin_options();

	return array(
		array(
			'id'     => 'timer',
			'title'  => __( 'Single Product Countdown Timer', 'dealpulse' ),
			'fields' => array(
				$h::show_hide(
					'timer_visibility',
					__( 'Visibility', 'dealpulse' ),
					'show',
					array(
						'description' => __( 'Enable this to show Countdown Timer.', 'dealpulse' ),
					)
				),
				$h::help(
					__( 'Need Help with setting up Countdown Timer?', 'dealpulse' ),
					'https://wpextender.dev/dealpulse/doc/campaigns/elements-overview/single-product-countdown-timer/'
				),
				array(
					'id'         => 'timer_hide_mobile',
					'type'       => 'checkbox',
					'label'      => __( 'Hide on mobile', 'dealpulse' ),
					'default'    => false,
					'depends_on' => $dep,
				),
				array(
					'id'         => 'timer_hide_tablet',
					'type'       => 'checkbox',
					'label'      => __( 'Hide on tablet', 'dealpulse' ),
					'default'    => false,
					'depends_on' => $dep,
				),
				array(
					'id'         => 'timer_hide_desktop',
					'type'       => 'checkbox',
					'label'      => __( 'Hide on desktop', 'dealpulse' ),
					'default'    => false,
					'depends_on' => $dep,
				),
				array(
					'id'          => 'timer_position',
					'type'        => 'select',
					'label'       => __( 'Position', 'dealpulse' ),
					'description' => __( 'Select Position for Single Product Page.', 'dealpulse' ),
					'default'     => 'below_price',
					'options'     => array(
						array(
							'value' => 'below_price',
							'label' => __( 'Below the Price', 'dealpulse' ),
						),
						array(
							'value' => 'above_price',
							'label' => __( 'Above the Price', 'dealpulse' ),
						),
						array(
							'value' => 'below_title',
							'label' => __( 'Below the Title', 'dealpulse' ),
						),
					),
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_skin',
					'type'        => 'radio',
					'label'       => __( 'Timer style', 'dealpulse' ),
					'description' => __( 'Pick a layout or unit style. Width, height, radius, and colors are controlled below.', 'dealpulse' ),
					'default'     => 'default',
					'options'     => $timer_skins,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_preview',
					'type'        => 'timer_preview',
					'label'       => __( 'Preview', 'dealpulse' ),
					'description' => __( 'Live preview of countdown timer skin, colors, and sizes.', 'dealpulse' ),
					'store'       => false,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_bg_color',
					'type'        => 'color',
					'label'       => __( 'Unit background', 'dealpulse' ),
					'description' => __( 'Background color for each countdown unit on Default, Vertical, Circle, and Flip styles.', 'dealpulse' ),
					'default'     => '#f6f7f7',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_label_color',
					'type'        => 'color',
					'label'       => __( 'Accent color', 'dealpulse' ),
					'description' => __( 'Fill color for Fill style units, border color for Outline style, and fallback text color.', 'dealpulse' ),
					'default'     => '#1d2327',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_value_color',
					'type'        => 'color',
					'label'       => __( 'Number color', 'dealpulse' ),
					'description' => __( 'Color for countdown digits. Leave empty to auto-pick a readable color.', 'dealpulse' ),
					'default'     => '',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_caption_color',
					'type'        => 'color',
					'label'       => __( 'Unit label color', 'dealpulse' ),
					'description' => __( 'Color for Day, Hours, Minutes, Seconds labels. Leave empty to match the number color.', 'dealpulse' ),
					'default'     => '',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_unit_width',
					'type'        => 'number',
					'label'       => __( 'Unit width (px)', 'dealpulse' ),
					'description' => __( 'Width of each countdown box.', 'dealpulse' ),
					'default'     => 72,
					'min'         => 40,
					'max'         => 200,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_unit_height',
					'type'        => 'number',
					'label'       => __( 'Unit height (px)', 'dealpulse' ),
					'description' => __( 'Height of each countdown box.', 'dealpulse' ),
					'default'     => 72,
					'min'         => 40,
					'max'         => 200,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_unit_padding',
					'type'        => 'number',
					'label'       => __( 'Unit padding (px)', 'dealpulse' ),
					'description' => __( 'Inner padding inside each countdown box.', 'dealpulse' ),
					'default'     => 10,
					'min'         => 0,
					'max'         => 40,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_unit_border_radius',
					'type'        => 'number',
					'label'       => __( 'Unit border radius (px)', 'dealpulse' ),
					'description' => __( 'Corner roundness for each box. Use 0 for square corners or 99+ for pill shapes.', 'dealpulse' ),
					'default'     => 8,
					'min'         => 0,
					'max'         => 99,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_unit_gap',
					'type'        => 'number',
					'label'       => __( 'Gap between units (px)', 'dealpulse' ),
					'description' => __( 'Space between Day, Hours, Minutes, and Seconds boxes.', 'dealpulse' ),
					'default'     => 10,
					'min'         => 0,
					'max'         => 40,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_font_size',
					'type'        => 'number',
					'label'       => __( 'Timer Font Size (px)', 'dealpulse' ),
					'description' => __( 'Font size for the countdown numbers.', 'dealpulse' ),
					'default'     => 26,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_label_font_size',
					'type'        => 'number',
					'label'       => __( 'Label Font Size (px)', 'dealpulse' ),
					'description' => __( 'Font size for unit labels (days, hours, etc.).', 'dealpulse' ),
					'default'     => 13,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_label_days',
					'type'        => 'text',
					'label'       => __( 'Timer Labels — days', 'dealpulse' ),
					'description' => __( 'Custom label shown under the days value.', 'dealpulse' ),
					'default'     => 'days',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_label_hrs',
					'type'        => 'text',
					'label'       => __( 'hrs', 'dealpulse' ),
					'description' => __( 'Custom label shown under the hours value.', 'dealpulse' ),
					'default'     => 'hours',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_label_mins',
					'type'        => 'text',
					'label'       => __( 'mins', 'dealpulse' ),
					'description' => __( 'Custom label shown under the minutes value.', 'dealpulse' ),
					'default'     => 'minutes',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_label_secs',
					'type'        => 'text',
					'label'       => __( 'secs', 'dealpulse' ),
					'description' => __( 'Custom label shown under the seconds value.', 'dealpulse' ),
					'default'     => 'seconds',
					'depends_on'  => $dep,
				),
				$h::show_hide(
					'timer_seconds_pulse',
					__( 'Pulse seconds', 'dealpulse' ),
					'hide',
					array(
						'description' => __( 'Animate the seconds digit with a subtle pulse each tick.', 'dealpulse' ),
						'depends_on'  => $dep,
					)
				),
				array(
					'id'          => 'timer_show_upcoming',
					'type'        => 'checkbox',
					'label'       => __( 'Show timer for upcoming campaign', 'dealpulse' ),
					'description' => __( 'When checked, a scheduled campaign shows a countdown to its start time before it goes live. When unchecked, the timer only appears while the campaign is running.', 'dealpulse' ),
					'default'     => false,
					'depends_on'  => $dep,
				),
				$h::dynamic_textarea(
					'timer_upcoming_text',
					__( 'Upcoming text', 'dealpulse' ),
					'Prices go up when the timer hits zero.',
					array(
						'description'         => __( 'Text shown with the countdown while the campaign is upcoming. Use Dynamic Tags for countdown, dates, inventory, and personalization.', 'dealpulse' ),
						'rows'                => 3,
						'dynamic_tag_context' => 'product',
						'depends_on'          => array(
							$h::dep_show( 'timer_visibility' ),
							$h::dep_enabled( 'timer_show_upcoming' ),
						),
					)
				),
				$h::dynamic_textarea(
					'timer_display_text',
					__( 'Display', 'dealpulse' ),
					'Prices go up when the timer hits zero.',
					array(
						'description'         => __( 'Use Dynamic Tags for countdown, dates, inventory, and personalization.', 'dealpulse' ),
						'rows'                => 3,
						'dynamic_tag_context' => 'product',
						'depends_on'          => $dep,
					)
				),
				array(
					'id'          => 'timer_border_style',
					'type'        => 'select',
					'label'       => __( 'Border Style', 'dealpulse' ),
					'description' => __( 'Optional border around the countdown timer wrapper.', 'dealpulse' ),
					'default'     => 'none',
					'options'     => array(
						array(
							'value' => 'none',
							'label' => __( 'None', 'dealpulse' ),
						),
						array(
							'value' => 'solid',
							'label' => __( 'Solid', 'dealpulse' ),
						),
					),
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_border_width',
					'type'        => 'number',
					'label'       => __( 'Border Width (px)', 'dealpulse' ),
					'description' => __( 'Border thickness when a border style is selected.', 'dealpulse' ),
					'default'     => 0,
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_border_color',
					'type'        => 'color',
					'label'       => __( 'Border Color', 'dealpulse' ),
					'description' => __( 'Color of the timer wrapper border.', 'dealpulse' ),
					'default'     => '#cccccc',
					'depends_on'  => $dep,
				),
				array(
					'id'          => 'timer_mobile_scale',
					'type'        => 'number',
					'label'       => __( 'Reduce Countdown Timer Size on Mobile (%)', 'dealpulse' ),
					'description' => __( 'Scales timer font size, unit width, and unit height equally on small screens (50–100%).', 'dealpulse' ),
					'default'     => 90,
					'min'         => 50,
					'max'         => 100,
					'depends_on'  => $dep,
				),
			),
		),
		array(
			'id'     => 'counter_bar',
			'title'  => __( 'Single Product Counter Bar', 'dealpulse' ),
			'fields' => array(
				$h::show_hide(
					'bar_visibility',
					__( 'Visibility', 'dealpulse' ),
					'hide',
					array(
						'description' => __( 'Enable this to show Counter Bar. Inventory Goal should be enabled to display the Counter Bar.', 'dealpulse' ),
					)
				),
				$h::help(
					__( 'Need Help with setting up Counter Bar', 'dealpulse' ),
					'https://wpextender.dev/dealpulse/doc/campaigns/elements-overview/single-product-counter-bar/'
				),
				array(
					'id'         => 'bar_hide_mobile',
					'type'       => 'checkbox',
					'label'      => __( 'Hide on mobile', 'dealpulse' ),
					'default'    => false,
					'depends_on' => $dep_bar,
				),
				array(
					'id'         => 'bar_hide_tablet',
					'type'       => 'checkbox',
					'label'      => __( 'Hide on tablet', 'dealpulse' ),
					'default'    => false,
					'depends_on' => $dep_bar,
				),
				array(
					'id'         => 'bar_hide_desktop',
					'type'       => 'checkbox',
					'label'      => __( 'Hide on desktop', 'dealpulse' ),
					'default'    => false,
					'depends_on' => $dep_bar,
				),
				$h::dynamic_text(
					'bar_headline',
					__( 'Headline', 'dealpulse' ),
					'',
					array(
						'dynamic_tag_context' => 'product',
						'depends_on'          => $dep_bar,
					)
				),
				array(
					'id'          => 'bar_headline_font_size',
					'type'        => 'number',
					'label'       => __( 'Headline font size (px)', 'dealpulse' ),
					'description' => __( 'Font size for the headline above the counter bar.', 'dealpulse' ),
					'default'     => 16,
					'min'         => 10,
					'max'         => 48,
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_position',
					'type'        => 'select',
					'label'       => __( 'Position', 'dealpulse' ),
					'description' => __( 'Select Positions for Single Product Page.', 'dealpulse' ),
					'default'     => 'below_price',
					'options'     => array(
						array(
							'value' => 'above_title',
							'label' => __( 'Above the Title', 'dealpulse' ),
						),
						array(
							'value' => 'below_title',
							'label' => __( 'Below the Title', 'dealpulse' ),
						),
						array(
							'value' => 'below_rating',
							'label' => __( 'Below the Review Rating', 'dealpulse' ),
						),
						array(
							'value' => 'below_price',
							'label' => __( 'Below the Price', 'dealpulse' ),
						),
						array(
							'value' => 'above_price',
							'label' => __( 'Above the Price', 'dealpulse' ),
						),
						array(
							'value' => 'below_short_desc',
							'label' => __( 'Below Short Description', 'dealpulse' ),
						),
						array(
							'value' => 'below_add_to_cart',
							'label' => __( 'Below Add to Cart Button', 'dealpulse' ),
						),
						array(
							'value' => 'none',
							'label' => __( 'None', 'dealpulse' ),
						),
					),
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_edges',
					'type'        => 'radio',
					'label'       => __( 'Edges', 'dealpulse' ),
					'description' => __( 'Corner style for the counter bar track and fill.', 'dealpulse' ),
					'default'     => 'rounded',
					'options'     => array(
						array(
							'value' => 'rounded',
							'label' => __( 'Rounded', 'dealpulse' ),
						),
						array(
							'value' => 'smooth',
							'label' => __( 'Smooth', 'dealpulse' ),
						),
						array(
							'value' => 'sharp',
							'label' => __( 'Sharp', 'dealpulse' ),
						),
					),
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_skin',
					'type'        => 'radio',
					'label'       => __( 'Counter Bar Skins', 'dealpulse' ),
					'description' => __( 'Solid fill, striped, or animated diagonal stripes for the progress fill.', 'dealpulse' ),
					'default'     => 'fill',
					'options'     => array(
						array(
							'value' => 'fill',
							'label' => __( 'Solid Fill', 'dealpulse' ),
						),
						array(
							'value' => 'stripe',
							'label' => __( 'Striped', 'dealpulse' ),
						),
						array(
							'value' => 'stripe_animate',
							'label' => __( 'Animated Stripes', 'dealpulse' ),
						),
					),
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_preview',
					'type'        => 'bar_preview',
					'label'       => __( 'Preview', 'dealpulse' ),
					'description' => __( 'Live preview of counter bar edges, skin, width, and colors.', 'dealpulse' ),
					'store'       => false,
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_width',
					'type'        => 'range_slider',
					'label'       => __( 'Bar width (%)', 'dealpulse' ),
					'description' => __( 'How wide the counter bar is within its container.', 'dealpulse' ),
					'default'     => 100,
					'min'         => 1,
					'max'         => 100,
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_position_offset',
					'type'        => 'position_slider',
					'label'       => __( 'Bar horizontal position', 'dealpulse' ),
					'description' => __( 'Click and drag the bar left or right to set its position (1–100%).', 'dealpulse' ),
					'default'     => 50,
					'min'         => 1,
					'max'         => 100,
					'width_field' => 'bar_width',
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_direction',
					'type'        => 'radio',
					'label'       => __( 'Direction', 'dealpulse' ),
					'description' => __( 'Right to Left indicates decrease in stocks.', 'dealpulse' ),
					'default'     => 'ltr',
					'options'     => array(
						array(
							'value' => 'ltr',
							'label' => __( 'Left to Right', 'dealpulse' ),
						),
						array(
							'value' => 'rtl',
							'label' => __( 'Right to Left', 'dealpulse' ),
						),
					),
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_bg_color',
					'type'        => 'color',
					'label'       => __( 'Background/Border', 'dealpulse' ),
					'description' => __( 'Track background and optional border color for the counter bar.', 'dealpulse' ),
					'default'     => '#f0f0f1',
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_active_color',
					'type'        => 'color',
					'label'       => __( 'Active', 'dealpulse' ),
					'description' => __( 'Fill color for sold progress (and stripe color for striped skins).', 'dealpulse' ),
					'default'     => '#d63638',
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_height',
					'type'        => 'number',
					'label'       => __( 'Height (px)', 'dealpulse' ),
					'description' => __( 'Height of the counter bar in pixels.', 'dealpulse' ),
					'default'     => 12,
					'depends_on'  => $dep_bar,
				),
				$h::dynamic_textarea(
					'bar_display_text',
					__( 'Display', 'dealpulse' ),
					'Hurry up! Just <span>{{remaining_units}}</span> items left in stock',
					array(
						'description'         => __( 'Use Dynamic Tags for counter bar, remaining stock, and deal dates.', 'dealpulse' ),
						'rows'                => 3,
						'dynamic_tag_context' => 'product',
						'depends_on'          => $dep_bar,
					)
				),
				array(
					'id'          => 'bar_border_style',
					'type'        => 'select',
					'label'       => __( 'Border Style', 'dealpulse' ),
					'description' => __( 'Optional box border around the label and progress bar.', 'dealpulse' ),
					'default'     => 'none',
					'options'     => array(
						array(
							'value' => 'none',
							'label' => __( 'None', 'dealpulse' ),
						),
						array(
							'value' => 'solid',
							'label' => __( 'Solid', 'dealpulse' ),
						),
					),
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_border_width',
					'type'        => 'number',
					'label'       => __( 'Border Width (px)', 'dealpulse' ),
					'description' => __( 'Box border thickness when a border style is selected.', 'dealpulse' ),
					'default'     => 0,
					'min'         => 0,
					'max'         => 20,
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_border_color',
					'type'        => 'color',
					'label'       => __( 'Border Color', 'dealpulse' ),
					'description' => __( 'Color of the counter bar border.', 'dealpulse' ),
					'default'     => '#cccccc',
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_delay',
					'type'        => 'number',
					'label'       => __( 'Delay before show (seconds)', 'dealpulse' ),
					'description' => __( 'Enable this to delay showing Counter Bar.', 'dealpulse' ),
					'default'     => 0,
					'min'         => 0,
					'depends_on'  => $dep_bar,
				),
				array(
					'id'          => 'bar_delay_item',
					'type'        => 'number',
					'label'       => __( 'Delay after N items sold', 'dealpulse' ),
					'description' => __( 'Show the bar only after this many units have sold.', 'dealpulse' ),
					'default'     => 0,
					'min'         => 0,
					'depends_on'  => array(
						$dep_bar,
						array(
							'field'    => 'bar_delay',
							'operator' => '!=',
							'value'    => 0,
						),
					),
				),
				array(
					'id'          => 'bar_delay_item_remaining',
					'type'        => 'number',
					'label'       => __( 'Delay when remaining units reach', 'dealpulse' ),
					'description' => __( 'Show the bar when remaining stock drops to this number or below.', 'dealpulse' ),
					'default'     => 0,
					'min'         => 0,
					'depends_on'  => array(
						$dep_bar,
						array(
							'field'    => 'bar_delay',
							'operator' => '!=',
							'value'    => 0,
						),
					),
				),
			),
		),
		array(
			'id'     => 'product_cta',
			'title'  => __( 'Product page extras', 'dealpulse' ),
			'fields' => array(
				$h::show_hide(
					'product_cta_visibility',
					__( 'Visibility', 'dealpulse' ),
					'hide',
					array(
						'description' => __( 'Enable this to show optional product page content.', 'dealpulse' ),
					)
				),
				$h::help(
					__( 'Need Help with setting', 'dealpulse' ),
					'https://wpextender.dev/documentation/campaigns/elements-overview/product-page-extras/'
				),
				array(
					'id'          => 'product_cta_position',
					'type'        => 'select',
					'label'       => __( 'Position', 'dealpulse' ),
					'description' => __( 'Select position for single product page.', 'dealpulse' ),
					'default'     => 'below_price',
					'options'     => array(
						array(
							'value' => 'above_title',
							'label' => __( 'Above the Title', 'dealpulse' ),
						),
						array(
							'value' => 'below_title',
							'label' => __( 'Below the Title', 'dealpulse' ),
						),
						array(
							'value' => 'below_rating',
							'label' => __( 'Below the Review Rating', 'dealpulse' ),
						),
						array(
							'value' => 'below_price',
							'label' => __( 'Below the Price', 'dealpulse' ),
						),
						array(
							'value' => 'above_price',
							'label' => __( 'Above the Price', 'dealpulse' ),
						),
						array(
							'value' => 'below_short_desc',
							'label' => __( 'Below Short Description', 'dealpulse' ),
						),
						array(
							'value' => 'below_add_to_cart',
							'label' => __( 'Below Add to Cart Button', 'dealpulse' ),
						),
					),
					'depends_on'  => $h::dep_show( 'product_cta_visibility' ),
				),
				$h::dynamic_textarea(
					'product_description',
					__( 'Product description', 'dealpulse' ),
					'',
					array(
						'description'         => __( 'Optional text shown near the deal elements.', 'dealpulse' ),
						'rows'                => 4,
						'dynamic_tag_context' => 'product',
						'depends_on'          => $h::dep_show( 'product_cta_visibility' ),
					)
				),
				$h::dynamic_text(
					'product_button_label',
					__( 'Button label', 'dealpulse' ),
					__( 'Shop now', 'dealpulse' ),
					array(
						'dynamic_tag_context' => 'product',
						'depends_on'          => $h::dep_show( 'product_cta_visibility' ),
					)
				),
				array(
					'id'          => 'product_button_link',
					'type'        => 'url',
					'label'       => __( 'Button link', 'dealpulse' ),
					'description' => __( 'URL opened when the optional product page button is clicked.', 'dealpulse' ),
					'placeholder' => 'https://',
					'default'     => '',
					'depends_on'  => $h::dep_show( 'product_cta_visibility' ),
				),
			),
		),
	);
}
