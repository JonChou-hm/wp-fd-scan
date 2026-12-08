<?php
/*
FlipEm
Copyright (c) 2026 Andrei Petcu
Author: Andrei Petcu <hello@andreipetcu.com>
License: GNU General Public License v2.0 (GPLv2)
❤︎: FFF
*/

/**
 * Admin settings for FlipEm.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Register the FlipEm admin page.
 */
function flipem_admin_menu() {
	add_menu_page(
		__( 'FlipEm', 'flipem' ),
		__( 'FlipEm', 'flipem' ),
		'manage_options',
		'flipem',
		'flipem_render_settings_page',
		'dashicons-images-alt2',
		58
	);
}
add_action( 'admin_menu', 'flipem_admin_menu' );

/**
 * Register settings and fields.
 */
function flipem_admin_init() {
	register_setting(
		'flipem_settings_group',
		'flipem_defaults',
		'flipem_sanitize_defaults_option'
	);

	add_settings_section(
		'flipem_defaults_section',
		__( 'Global Settings', 'flipem' ),
		'flipem_render_settings_section_text',
		'flipem'
	);

	add_settings_field( 'flipem_type', flipem_get_settings_label( 'type', __( 'type', 'flipem' ) ), 'flipem_render_select_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'type', 'options' => array( 'over' => 'over', 'click' => 'click', 'button' => 'button', 'auto' => 'auto' ) ) );
	add_settings_field( 'flipem_direction', flipem_get_settings_label( 'direction', __( 'direction', 'flipem' ) ), 'flipem_render_select_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'direction', 'options' => array( 'right' => 'right', 'left' => 'left', 'top' => 'top', 'bottom' => 'bottom' ) ) );
	add_settings_field( 'flipem_autoflip', flipem_get_settings_label( 'autoflip', __( 'auto flip interval (ms)', 'flipem' ) ), 'flipem_render_number_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'autoflip', 'min' => 1 ) );
	add_settings_field( 'flipem_autoflipstart', flipem_get_settings_label( 'autoflipstart', __( 'auto flip start timeout (ms)', 'flipem' ) ), 'flipem_render_number_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'autoflipstart', 'min' => 0 ) );
	add_settings_field( 'flipem_float', flipem_get_settings_label( 'float', __( 'float', 'flipem' ) ), 'flipem_render_select_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'float', 'options' => array( 'none' => 'none', 'left' => 'left', 'right' => 'right' ) ) );
	add_settings_field( 'flipem_margin', flipem_get_settings_label( 'margin', __( 'margin', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'margin' ) );
	add_settings_field( 'flipem_width', flipem_get_settings_label( 'width', __( 'width', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'width' ) );
	add_settings_field( 'flipem_height', flipem_get_settings_label( 'height', __( 'height', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'height' ) );
	add_settings_field( 'flipem_border', flipem_get_settings_label( 'border', __( 'border', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'border' ) );
	add_settings_field( 'flipem_borderradius', flipem_get_settings_label( 'borderradius', __( 'border radius', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'borderradius' ) );
	add_settings_field( 'flipem_padding', flipem_get_settings_label( 'padding', __( 'padding', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'padding' ) );
	add_settings_field( 'flipem_background', flipem_get_settings_label( 'background', __( 'background color', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'background' ) );
	add_settings_field( 'flipem_backgroundimagefront', flipem_get_settings_label( 'backgroundimagefront', __( 'background image (front)', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'backgroundimagefront' ) );
	add_settings_field( 'flipem_backgroundimageback', flipem_get_settings_label( 'backgroundimageback', __( 'background image (back)', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'backgroundimageback' ) );
	add_settings_field( 'flipem_backgroundrepeat', flipem_get_settings_label( 'backgroundrepeat', __( 'background repeat', 'flipem' ) ), 'flipem_render_select_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'backgroundrepeat', 'options' => array( 'no-repeat' => 'no-repeat', 'repeat' => 'repeat', 'repeat-x' => 'repeat-x', 'repeat-y' => 'repeat-y', 'space' => 'space', 'round' => 'round' ) ) );
	add_settings_field( 'flipem_backgroundsize', flipem_get_settings_label( 'backgroundsize', __( 'background size', 'flipem' ) ), 'flipem_render_select_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'backgroundsize', 'options' => array( 'cover' => 'cover', 'contain' => 'contain', 'auto' => 'auto' ) ) );
	add_settings_field( 'flipem_backgroundposition', flipem_get_settings_label( 'backgroundposition', __( 'background position', 'flipem' ) ), 'flipem_render_select_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'backgroundposition', 'options' => array( 'center center' => 'center center', 'center top' => 'center top', 'center bottom' => 'center bottom', 'left center' => 'left center', 'right center' => 'right center', 'left top' => 'left top', 'left bottom' => 'left bottom', 'right top' => 'right top', 'right bottom' => 'right bottom' ) ) );
	add_settings_field( 'flipem_color', flipem_get_settings_label( 'color', __( 'font color', 'flipem' ) ), 'flipem_render_text_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'color' ) );
	add_settings_field( 'flipem_textalign', flipem_get_settings_label( 'textalign', __( 'text align', 'flipem' ) ), 'flipem_render_select_field', 'flipem', 'flipem_defaults_section', array( 'key' => 'textalign', 'options' => array( 'left' => 'left', 'center' => 'center', 'right' => 'right', 'justify' => 'justify', 'start' => 'start', 'end' => 'end' ) ) );
}
add_action( 'admin_init', 'flipem_admin_init' );

/**
 * Enqueue FlipEm admin assets.
 *
 * @param string $hook_suffix Current admin page.
 */
function flipem_admin_enqueue_assets( $hook_suffix ) {
	if ( 'toplevel_page_flipem' !== $hook_suffix ) {
		return;
	}

	if ( function_exists( 'wp_enqueue_media' ) ) {
		wp_enqueue_media();
	}

	if ( function_exists( 'wp_enqueue_editor' ) ) {
		wp_enqueue_editor();
	}

	if ( ! wp_style_is( 'flipem', 'registered' ) ) {
		wp_register_style( 'flipem', FLIPEM_PLUGIN_URL . 'assets/css/flipem.css', array(), FLIPEM_VERSION );
	}

	if ( ! wp_script_is( 'flipem', 'registered' ) ) {
		wp_register_script( 'flipem', FLIPEM_PLUGIN_URL . 'assets/js/flipem.js', array( 'jquery' ), FLIPEM_VERSION, true );
	}

	wp_enqueue_style( 'flipem' );
	wp_enqueue_style( 'wp-color-picker' );
	wp_enqueue_style( 'flipem-admin', FLIPEM_PLUGIN_URL . 'assets/css/flipem-admin.css', array( 'flipem', 'wp-color-picker' ), FLIPEM_VERSION );
	wp_enqueue_script( 'flipem' );
	wp_enqueue_script( 'flipem-admin', FLIPEM_PLUGIN_URL . 'assets/js/flipem-admin.js', array( 'jquery', 'flipem', 'wp-color-picker' ), FLIPEM_VERSION, true );

	wp_localize_script(
		'flipem-admin',
		'flipemAdminData',
		array(
			'defaults' => flipem_get_generator_defaults(),
			'presets'  => flipem_get_generator_presets(),
			'messages' => array(
				'copied' => __( 'Shortcode copied.', 'flipem' ),
				'failed' => __( 'Copy failed. Select and copy manually.', 'flipem' ),
			),
			'media'    => array(
				'selectImageTitle' => __( 'Select Image', 'flipem' ),
				'useImageButton'   => __( 'Use Image', 'flipem' ),
			),
		)
	);
}
add_action( 'admin_enqueue_scripts', 'flipem_admin_enqueue_assets' );

/**
 * Sanitize settings option.
 *
 * @param array $input Raw option value.
 * @return array
 */
function flipem_sanitize_defaults_option( $input ) {
	return flipem_sanitize_options_array( (array) $input, flipem_get_default_options() );
}

/**
 * Section intro text.
 */
function flipem_render_settings_section_text() {
	echo '<p>' . esc_html__( 'Configure global defaults applied to every FlipEm card unless a shortcode or widget overrides them.', 'flipem' ) . '</p>';
}

/**
 * Field help text map.
 *
 * @return array
 */
function flipem_get_field_help_map() {
	return array(
		'type'          => __( 'Choose how the card flips: hover, click, button trigger, or automatic timer.', 'flipem' ),
		'direction'     => __( 'Set the 3D flip direction on the X or Y axis.', 'flipem' ),
		'autoflip'      => __( 'Milliseconds between each automatic flip when type is auto.', 'flipem' ),
		'autoflipstart' => __( 'Delay before the first automatic flip starts.', 'flipem' ),
		'float'         => __( 'Float the card left/right or keep normal flow.', 'flipem' ),
		'margin'        => __( 'Outer spacing around the card. Supports 1-4 CSS values.', 'flipem' ),
		'width'         => __( 'Card width (for example 320px, 60%, 20rem, auto).', 'flipem' ),
		'height'        => __( 'Card height (for example 220px, 45vh, auto).', 'flipem' ),
		'ratio'         => __( 'Aspect ratio as W:H (16:9) or decimal (1.7778) for missing width/height calculation.', 'flipem' ),
		'padding'       => __( 'Inner spacing inside both faces. Supports 1-4 CSS values.', 'flipem' ),
		'border'        => __( 'Border shorthand like 1px solid #dddddd.', 'flipem' ),
		'borderradius'  => __( 'Rounded corners for the card and both faces.', 'flipem' ),
		'background'    => __( 'Background color for both faces.', 'flipem' ),
		'backgroundimagefront' => __( 'Background image URL for the front face.', 'flipem' ),
		'backgroundimageback' => __( 'Background image URL for the back face.', 'flipem' ),
		'backgroundrepeat' => __( 'How the background image repeats across each face.', 'flipem' ),
		'backgroundsize' => __( 'How the background image scales (cover, contain, or auto).', 'flipem' ),
		'backgroundposition' => __( 'Where the background image is anchored inside each face.', 'flipem' ),
		'color'         => __( 'Text color for both faces.', 'flipem' ),
		'textalign'     => __( 'Text alignment inside both faces.', 'flipem' ),
		'front'         => __( 'HTML and nested shortcodes shown on the front side.', 'flipem' ),
		'back'          => __( 'HTML and nested shortcodes shown on the back side.', 'flipem' ),
		'preview'       => __( 'Interactive preview of the exact card behavior and styles.', 'flipem' ),
		'shortcode'     => __( 'Generated shortcode output. Copy and paste into posts, pages, or widgets.', 'flipem' ),
	);
}

/**
 * Get help text by field key.
 *
 * @param string $key Field key.
 * @return string
 */
function flipem_get_field_help_text( $key ) {
	$help_map = flipem_get_field_help_map();
	return isset( $help_map[ $key ] ) ? $help_map[ $key ] : '';
}

/**
 * Render helper icon HTML.
 *
 * @param string $key Field key.
 * @return string
 */
function flipem_get_help_icon_html( $key ) {
	$help = flipem_get_field_help_text( $key );

	if ( '' === $help ) {
		return '';
	}

	return '<span class="flipem-help-icon" tabindex="0" role="img" aria-label="' . esc_attr( $help ) . '" title="' . esc_attr( $help ) . '">?</span>';
}

/**
 * Allowed HTML for help icon output.
 *
 * @return array
 */
function flipem_get_help_icon_allowed_html() {
	return array(
		'span' => array(
			'class'      => true,
			'tabindex'   => true,
			'role'       => true,
			'aria-label' => true,
			'title'      => true,
		),
	);
}

/**
 * Build admin settings field title with tooltip.
 *
 * @param string $key Field key.
 * @param string $label Field label.
 * @return string
 */
function flipem_get_settings_label( $key, $label ) {
	$label_html = '<span class="flipem-settings-field-title">' . esc_html( $label ) . flipem_get_help_icon_html( $key ) . '</span>';
	return wp_kses(
		$label_html,
		array(
			'span' => array(
				'class'      => true,
				'tabindex'   => true,
				'role'       => true,
				'aria-label' => true,
				'title'      => true,
			),
		)
	);
}

/**
 * Render a select field.
 *
 * @param array $args Field arguments.
 */
function flipem_render_select_field( $args ) {
	$key     = isset( $args['key'] ) ? $args['key'] : '';
	$options = isset( $args['options'] ) && is_array( $args['options'] ) ? $args['options'] : array();
	$value   = flipem_get_settings_value( $key );

	echo '<select id="flipem_' . esc_attr( $key ) . '" name="flipem_defaults[' . esc_attr( $key ) . ']">';
	foreach ( $options as $option_value => $option_label ) {
		echo '<option value="' . esc_attr( $option_value ) . '" ' . selected( $value, $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
	}
	echo '</select>';
}

/**
 * Render a text input field.
 *
 * @param array $args Field arguments.
 */
function flipem_render_text_field( $args ) {
	$key   = isset( $args['key'] ) ? $args['key'] : '';
	$value = flipem_get_settings_value( $key );

	if ( in_array( $key, array( 'background', 'color' ), true ) ) {
		echo '<input type="text" id="flipem_' . esc_attr( $key ) . '" class="regular-text flipem-settings-color" data-flipem-settings-color="1" name="flipem_defaults[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" />';
		return;
	}

	echo '<input type="text" id="flipem_' . esc_attr( $key ) . '" class="regular-text" name="flipem_defaults[' . esc_attr( $key ) . ']" value="' . esc_attr( $value ) . '" />';
}

/**
 * Render a number input field.
 *
 * @param array $args Field arguments.
 */
function flipem_render_number_field( $args ) {
	$key   = isset( $args['key'] ) ? $args['key'] : '';
	$min   = isset( $args['min'] ) ? absint( $args['min'] ) : 0;
	$value = flipem_get_settings_value( $key );

	echo '<input type="number" id="flipem_' . esc_attr( $key ) . '" name="flipem_defaults[' . esc_attr( $key ) . ']" min="' . esc_attr( $min ) . '" step="1" value="' . esc_attr( $value ) . '" />';
}

/**
 * Get current setting value.
 *
 * @param string $key Option key.
 * @return string
 */
function flipem_get_settings_value( $key ) {
	$options = flipem_get_options();
	return isset( $options[ $key ] ) ? (string) $options[ $key ] : '';
}

/**
 * Default values for the shortcode generator.
 *
 * @return array
 */
function flipem_get_generator_defaults() {
	$defaults = flipem_get_options();

	return array(
		'type'          => $defaults['type'],
		'direction'     => $defaults['direction'],
		'autoflip'      => $defaults['autoflip'],
		'autoflipstart' => $defaults['autoflipstart'],
		'float'         => $defaults['float'],
		'margin'        => $defaults['margin'],
		'width'         => $defaults['width'],
		'height'        => $defaults['height'],
		'border'        => $defaults['border'],
		'borderradius'  => $defaults['borderradius'],
		'padding'       => $defaults['padding'],
		'background'    => $defaults['background'],
		'backgroundimagefront' => '' !== $defaults['backgroundimagefront'] ? $defaults['backgroundimagefront'] : $defaults['backgroundimage'],
		'backgroundimageback' => '' !== $defaults['backgroundimageback'] ? $defaults['backgroundimageback'] : $defaults['backgroundimage'],
		'backgroundrepeat' => $defaults['backgroundrepeat'],
		'backgroundsize' => $defaults['backgroundsize'],
		'backgroundposition' => $defaults['backgroundposition'],
		'color'         => $defaults['color'],
		'textalign'     => $defaults['textalign'],
		'ratio'         => '',
		'front'         => '<h3>Front Side</h3><p>Put any HTML here.</p><a href="#" class="flipem-flip-button">Flip</a>',
		'back'          => '<h3>Back Side</h3><p>You can add links, images, and nested shortcodes.</p>',
	);
}

/**
 * Generator preset definitions.
 *
 * @return array
 */
function flipem_get_generator_presets() {
	return array(
		'preset1'  => array(
			'label' => __( 'Preset 1', 'flipem' ),
			'atts'  => array(
				'type'                => 'click',
				'direction'           => 'top',
				'width'               => '100%',
				'height'              => '360px',
				'margin'              => '0',
				'border'              => '0',
				'borderradius'        => '18px',
				'background'          => '#eaf3fc',
				'color'               => '#ffffff',
				'padding'             => '0',
				'textalign'           => 'left',
				'backgroundimagefront'=> 'https://andreipetcu.com/wp-content/uploads/2026/02/herofront-scaled.jpg',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<div style="height:100%;display:flex;align-items:center;padding:38px 42px;box-sizing:border-box;"><div style="width:66%;max-width:66%;"><h2 style="margin:0 0 16px 0;font-size:46px;line-height:1.02;font-weight:800;color:#ffffff;text-shadow:0 3px 18px rgba(0,0,0,.42);">Build Stunning 3D Flip Experiences</h2><p style="margin:0;font-size:22px;line-height:1.3;font-weight:600;color:#ffffff;text-shadow:0 2px 14px rgba(0,0,0,.35);">Transform ordinary content into interactive, high-impact cards that grab attention fast.</p></div></div>',
			'back'  => '<div style="height:100%;display:flex;align-items:center;justify-content:center;text-align:center;padding:34px 28px;box-sizing:border-box;background:linear-gradient(135deg,#ff8a00 0%,#ff5a1f 56%,#ff3c00 100%);"><div style="max-width:860px;"><h2 style="margin:0 0 14px 0;font-size:44px;line-height:1.06;font-weight:800;color:#ffffff;">Turn Static Pages Into Action</h2><p style="margin:0 0 20px 0;font-size:22px;line-height:1.35;font-weight:600;color:#fff6ee;">FlipEm gives you per-card control over style, direction, timing, and user interaction.</p><a href="#" style="display:inline-block;padding:14px 24px;background:#ffffff;color:#ff5a1f;font-size:18px;font-weight:700;line-height:1;border-radius:10px;text-decoration:none;">Start Creating</a></div></div>',
		),
		'preset2'  => array(
			'label' => __( 'Preset 2', 'flipem' ),
			'atts'  => array(
				'type'                => 'over',
				'direction'           => 'right',
				'width'               => '100%',
				'height'              => '235px',
				'margin'              => '0',
				'border'              => '1px solid #d8e4ef',
				'borderradius'        => '14px',
				'background'          => '#f7fbff',
				'color'               => '#17384f',
				'padding'             => '18px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<h4 style="margin:0 0 10px 0;color:#0f2f49;">Simple Hover Card</h4><p style="margin:0;color:#234c68;">Hover to flip. Great for service blocks and feature summaries.</p>',
			'back'  => '<h4 style="margin:0 0 10px 0;color:#0f2f49;">Back Side</h4><p style="margin:0;color:#234c68;">Use this side for details, links, and supporting information.</p>',
		),
		'preset3'  => array(
			'label' => __( 'Preset 3', 'flipem' ),
			'atts'  => array(
				'type'                => 'over',
				'direction'           => 'left',
				'width'               => '100%',
				'height'              => '235px',
				'margin'              => '0',
				'border'              => '1px solid #cfe7de',
				'borderradius'        => '14px',
				'background'          => '#f3fff9',
				'color'               => '#1f4d3c',
				'padding'             => '18px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<h4 style="margin:0 0 10px 0;color:#1f4d3c;">Soft UI Palette</h4><p style="margin:0;color:#2b5e4b;">High readability and calm visual style for content-heavy cards.</p>',
			'back'  => '<ul style="margin:0;padding-left:18px;color:#2b5e4b;"><li>Readable contrast</li><li>Smooth 3D animation</li><li>Minimal design</li></ul>',
		),
		'preset4'  => array(
			'label' => __( 'Preset 4', 'flipem' ),
			'atts'  => array(
				'type'                => 'over',
				'direction'           => 'top',
				'width'               => '100%',
				'height'              => '235px',
				'margin'              => '0',
				'border'              => '1px solid #f0d9c7',
				'borderradius'        => '14px',
				'background'          => '#fff8f1',
				'color'               => '#5c3419',
				'padding'             => '18px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<h4 style="margin:0 0 10px 0;color:#5c3419;">Top Flip Motion</h4><p style="margin:0;color:#6b3e1f;">Use top/bottom for vertical reveal effects.</p>',
			'back'  => '<p style="margin:0;color:#6b3e1f;">This mode looks excellent for concise storytelling blocks.</p>',
		),
		'preset5'  => array(
			'label' => __( 'Preset 5', 'flipem' ),
			'atts'  => array(
				'type'                => 'click',
				'direction'           => 'right',
				'width'               => '100%',
				'height'              => '245px',
				'margin'              => '0',
				'border'              => '0',
				'borderradius'        => '15px',
				'background'          => '#dfeaf4',
				'color'               => '#ffffff',
				'padding'             => '0',
				'textalign'           => 'left',
				'backgroundimagefront'=> 'https://andreipetcu.com/wp-content/uploads/2026/02/1.jpg',
				'backgroundimageback' => 'https://andreipetcu.com/wp-content/uploads/2026/02/2.jpg',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<div style="display:flex;align-items:flex-end;height:100%;padding:14px;box-sizing:border-box;"><div style="background:rgba(8,18,30,.62);padding:10px 12px;border-radius:10px;max-width:90%;color:#ffffff;">Click anywhere to flip this image card.</div></div>',
			'back'  => '<div style="display:flex;align-items:flex-end;height:100%;padding:14px;box-sizing:border-box;"><div style="background:rgba(8,18,30,.62);padding:10px 12px;border-radius:10px;max-width:90%;color:#ffffff;">Front/back images can be completely different.</div></div>',
		),
		'preset6'  => array(
			'label' => __( 'Preset 6', 'flipem' ),
			'atts'  => array(
				'type'                => 'click',
				'direction'           => 'left',
				'width'               => '100%',
				'height'              => '245px',
				'margin'              => '0',
				'border'              => '0',
				'borderradius'        => '15px',
				'background'          => '#e8f1fa',
				'color'               => '#ffffff',
				'padding'             => '0',
				'textalign'           => 'left',
				'backgroundimagefront'=> 'https://andreipetcu.com/wp-content/uploads/2026/02/3.jpg',
				'backgroundimageback' => 'https://andreipetcu.com/wp-content/uploads/2026/02/4.jpg',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<div style="display:flex;justify-content:flex-start;align-items:flex-end;height:100%;padding:14px;box-sizing:border-box;"><div style="background:rgba(10,20,30,.60);padding:10px 12px;border-radius:10px;color:#ffffff;">Readable overlay on a vivid image.</div></div>',
			'back'  => '<div style="display:flex;justify-content:flex-end;align-items:flex-start;height:100%;padding:14px;box-sizing:border-box;"><div style="background:rgba(10,20,30,.60);padding:10px 12px;border-radius:10px;color:#ffffff;">Perfect for campaign reveal content.</div></div>',
		),
		'preset7'  => array(
			'label' => __( 'Preset 7', 'flipem' ),
			'atts'  => array(
				'type'                => 'click',
				'direction'           => 'bottom',
				'width'               => '100%',
				'height'              => '245px',
				'margin'              => '0',
				'border'              => '1px solid #d4deea',
				'borderradius'        => '15px',
				'background'          => '#f4f8fe',
				'color'               => '#163b59',
				'padding'             => '18px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<h4 style="margin:0 0 10px 0;color:#163b59;">Click Interaction</h4><p style="margin:0;color:#2a5371;">No image needed: color and spacing still look premium.</p>',
			'back'  => '<h4 style="margin:0 0 10px 0;color:#163b59;">Conversion Block</h4><p style="margin:0;color:#2a5371;">Use the back for a direct CTA and supporting proof points.</p>',
		),
		'preset8'  => array(
			'label' => __( 'Preset 8', 'flipem' ),
			'atts'  => array(
				'type'                => 'button',
				'direction'           => 'right',
				'width'               => '100%',
				'height'              => '235px',
				'margin'              => '0',
				'border'              => '1px solid #d6e2ef',
				'borderradius'        => '14px',
				'background'          => '#ffffff',
				'color'               => '#12344d',
				'padding'             => '18px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<h4 style="margin:0 0 10px 0;color:#12344d;">Button Trigger</h4><p style="margin:0 0 12px 0;color:#2a5371;">Only the button flips this card.</p><a href="#" class="flipem-flip-button" style="display:inline-block;background:#007ced;color:#ffffff;padding:9px 13px;border-radius:8px;text-decoration:none;">Reveal</a>',
			'back'  => '<p style="margin:0 0 12px 0;color:#2a5371;">Useful when cards contain links or selectable text.</p><a href="#" class="flipem-flip-button" style="display:inline-block;background:#0f2f49;color:#ffffff;padding:9px 13px;border-radius:8px;text-decoration:none;">Flip Back</a>',
		),
		'preset9'  => array(
			'label' => __( 'Preset 9', 'flipem' ),
			'atts'  => array(
				'type'                => 'button',
				'direction'           => 'top',
				'width'               => '100%',
				'height'              => '245px',
				'margin'              => '0',
				'border'              => '0',
				'borderradius'        => '15px',
				'background'          => '#edf4fb',
				'color'               => '#ffffff',
				'padding'             => '0',
				'textalign'           => 'left',
				'backgroundimagefront'=> 'https://andreipetcu.com/wp-content/uploads/2026/02/5.jpg',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<div style="display:flex;align-items:flex-end;height:100%;padding:14px;box-sizing:border-box;"><div style="background:rgba(8,18,28,.62);padding:10px 12px;border-radius:10px;color:#fff;">Front image + button mode.<div style="margin-top:10px;"><a href="#" class="flipem-flip-button" style="display:inline-block;background:#ffffff;color:#12344d;padding:8px 12px;border-radius:8px;text-decoration:none;">Open</a></div></div></div>',
			'back'  => '<div style="padding:16px;box-sizing:border-box;color:#12344d;"><p style="margin:0 0 12px 0;color:#2a5371;">Back side remains bright and readable.</p><a href="#" class="flipem-flip-button" style="display:inline-block;background:#007ced;color:#fff;padding:8px 12px;border-radius:8px;text-decoration:none;">Close</a></div>',
		),
		'preset10' => array(
			'label' => __( 'Preset 10', 'flipem' ),
			'atts'  => array(
				'type'                => 'button',
				'direction'           => 'bottom',
				'width'               => '100%',
				'height'              => '245px',
				'margin'              => '0',
				'border'              => '1px solid #d8e4ef',
				'borderradius'        => '15px',
				'background'          => '#f8fbff',
				'color'               => '#12344d',
				'padding'             => '16px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => 'https://andreipetcu.com/wp-content/uploads/2026/02/6.jpg',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '0',
			),
			'front' => '<h4 style="margin:0 0 10px 0;color:#12344d;">Reveal Visual Back</h4><p style="margin:0 0 12px 0;color:#2a5371;">Front stays clean, back can carry atmosphere.</p><a href="#" class="flipem-flip-button" style="display:inline-block;background:#007ced;color:#fff;padding:8px 12px;border-radius:8px;text-decoration:none;">See Back</a>',
			'back'  => '<div style="display:flex;align-items:flex-end;height:100%;"><div style="background:rgba(8,18,28,.62);padding:10px 12px;border-radius:10px;color:#fff;">Readable overlay on back image.<div style="margin-top:10px;"><a href="#" class="flipem-flip-button" style="display:inline-block;background:#fff;color:#12344d;padding:8px 12px;border-radius:8px;text-decoration:none;">Return</a></div></div></div>',
		),
		'preset11' => array(
			'label' => __( 'Preset 11', 'flipem' ),
			'atts'  => array(
				'type'                => 'auto',
				'direction'           => 'right',
				'width'               => '100%',
				'height'              => '235px',
				'margin'              => '0',
				'border'              => '1px solid #d5e2ee',
				'borderradius'        => '14px',
				'background'          => '#f3f9ff',
				'color'               => '#153a57',
				'padding'             => '18px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '2000',
				'autoflipstart'       => '400',
			),
			'front' => '<h4 style="margin:0 0 8px 0;color:#153a57;">Auto Flip</h4><p style="margin:0;color:#2b5675;">Flips on timer and pauses on hover.</p>',
			'back'  => '<p style="margin:0;color:#2b5675;">Tune speed with <strong>autoflip</strong> and start with <strong>autoflipstart</strong>.</p>',
		),
		'preset12' => array(
			'label' => __( 'Preset 12', 'flipem' ),
			'atts'  => array(
				'type'                => 'auto',
				'direction'           => 'left',
				'width'               => '100%',
				'height'              => '245px',
				'margin'              => '0',
				'border'              => '0',
				'borderradius'        => '15px',
				'background'          => '#e9f2fb',
				'color'               => '#ffffff',
				'padding'             => '0',
				'textalign'           => 'left',
				'backgroundimagefront'=> 'https://andreipetcu.com/wp-content/uploads/2026/02/1.jpg',
				'backgroundimageback' => 'https://andreipetcu.com/wp-content/uploads/2026/02/2.jpg',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '2600',
				'autoflipstart'       => '700',
			),
			'front' => '<div style="display:flex;align-items:flex-end;height:100%;padding:14px;box-sizing:border-box;"><div style="background:rgba(10,20,30,.60);padding:10px 12px;border-radius:10px;color:#fff;">Auto slideshow style reveal.</div></div>',
			'back'  => '<div style="display:flex;align-items:flex-end;height:100%;padding:14px;box-sizing:border-box;"><div style="background:rgba(10,20,30,.60);padding:10px 12px;border-radius:10px;color:#fff;">Hover pauses, mouse leave resumes.</div></div>',
		),
		'preset13' => array(
			'label' => __( 'Preset 13', 'flipem' ),
			'atts'  => array(
				'type'                => 'auto',
				'direction'           => 'bottom',
				'width'               => '100%',
				'height'              => '300px',
				'margin'              => '0',
				'border'              => '1px solid #d7e3ee',
				'borderradius'        => '16px',
				'background'          => '#f4f9ff',
				'color'               => '#143b57',
				'padding'             => '24px',
				'textalign'           => 'left',
				'backgroundimagefront'=> '',
				'backgroundimageback' => '',
				'backgroundrepeat'    => 'no-repeat',
				'backgroundsize'      => 'cover',
				'backgroundposition'  => 'center center',
				'float'               => 'none',
				'ratio'               => '',
				'autoflip'            => '3000',
				'autoflipstart'       => '1000',
			),
			'front' => '<h3 style="margin:0 0 12px 0;color:#143b57;">Automatic Reveal Banner</h3><p style="margin:0;color:#2a5674;max-width:800px;">A bright, high-contrast full-width card that auto-flips and remains easy to read across themes.</p>',
			'back'  => '<h3 style="margin:0 0 12px 0;color:#143b57;">Back Side Messaging</h3><p style="margin:0;color:#2a5674;max-width:800px;">Use this for offer details, trust points, and a final call to action.</p>',
		),
	);
}

/**
 * Get hex color value for native color input.
 *
 * @param string $value Candidate color.
 * @param string $fallback Fallback color.
 * @return string
 */
function flipem_get_color_picker_value( $value, $fallback = '#000000' ) {
	$hex = sanitize_hex_color( (string) $value );

	if ( ! empty( $hex ) ) {
		return $hex;
	}

	$fallback_hex = sanitize_hex_color( (string) $fallback );
	if ( ! empty( $fallback_hex ) ) {
		return $fallback_hex;
	}

	return '#000000';
}

/**
 * Render generator field wrapper start.
 *
 * @param string $key Field key.
 * @param string $label Label.
 */
function flipem_render_generator_field_start( $key, $label ) {
	echo '<div class="flipem-generator-field">';
	echo '<label class="flipem-generator-label" for="flipem-generator-' . esc_attr( $key ) . '">';
	echo '<span class="flipem-generator-label-text">' . esc_html( $label ) . '</span>';
	echo wp_kses( flipem_get_help_icon_html( $key ), flipem_get_help_icon_allowed_html() );
	echo '</label>';
}

/**
 * Render generator field wrapper end.
 */
function flipem_render_generator_field_end() {
	echo '</div>';
}

/**
 * Render generator text field.
 *
 * @param string $key Field key.
 * @param string $label Label.
 * @param string $value Value.
 */
function flipem_render_generator_text_field( $key, $label, $value ) {
	flipem_render_generator_field_start( $key, $label );
	echo '<input class="flipem-generator-input" type="text" id="flipem-generator-' . esc_attr( $key ) . '" data-flipem-attr="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" />';
	flipem_render_generator_field_end();
}

/**
 * Render generator number field.
 *
 * @param string $key Field key.
 * @param string $label Label.
 * @param string $value Value.
 * @param int    $min Minimum number.
 */
function flipem_render_generator_number_field( $key, $label, $value, $min ) {
	flipem_render_generator_field_start( $key, $label );
	echo '<input class="flipem-generator-input" type="number" id="flipem-generator-' . esc_attr( $key ) . '" data-flipem-attr="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" min="' . esc_attr( absint( $min ) ) . '" step="1" />';
	flipem_render_generator_field_end();
}

/**
 * Render generator select field.
 *
 * @param string $key Field key.
 * @param string $label Label.
 * @param string $value Value.
 * @param array  $options Select options.
 */
function flipem_render_generator_select_field( $key, $label, $value, $options ) {
	flipem_render_generator_field_start( $key, $label );
	echo '<select class="flipem-generator-input" id="flipem-generator-' . esc_attr( $key ) . '" data-flipem-attr="' . esc_attr( $key ) . '">';
	foreach ( $options as $option_value => $option_label ) {
		echo '<option value="' . esc_attr( $option_value ) . '" ' . selected( $value, $option_value, false ) . '>' . esc_html( $option_label ) . '</option>';
	}
	echo '</select>';
	flipem_render_generator_field_end();
}

/**
 * Render generator color field.
 *
 * @param string $key Field key.
 * @param string $label Label.
 * @param string $value Value.
 * @param string $fallback Fallback color.
 */
function flipem_render_generator_color_field( $key, $label, $value, $fallback ) {
	$picker_value = flipem_get_color_picker_value( $value, $fallback );

	flipem_render_generator_field_start( $key, $label );
	echo '<div class="flipem-generator-color-wrap">';
	echo '<input class="flipem-generator-input" type="text" id="flipem-generator-' . esc_attr( $key ) . '" data-flipem-attr="' . esc_attr( $key ) . '" data-flipem-color-text="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" />';
	echo '<input class="flipem-generator-color" type="color" data-flipem-color-for="' . esc_attr( $key ) . '" value="' . esc_attr( $picker_value ) . '" aria-label="' . esc_attr( $label ) . '" />';
	echo '</div>';
	flipem_render_generator_field_end();
}

/**
 * Render generator media picker field.
 *
 * @param string $key Field key.
 * @param string $label Label.
 * @param string $value Value.
 */
function flipem_render_generator_media_field( $key, $label, $value ) {
	flipem_render_generator_field_start( $key, $label );
	echo '<div class="flipem-generator-media-wrap">';
	echo '<input class="flipem-generator-input" type="text" id="flipem-generator-' . esc_attr( $key ) . '" data-flipem-attr="' . esc_attr( $key ) . '" value="' . esc_attr( $value ) . '" placeholder="' . esc_attr__( 'https://example.com/image.jpg', 'flipem' ) . '" />';
	echo '<button type="button" class="button flipem-generator-media-button" data-flipem-media-button="' . esc_attr( $key ) . '">' . esc_html__( 'Select Image', 'flipem' ) . '</button>';
	echo '<button type="button" class="button flipem-generator-media-clear" data-flipem-media-clear="' . esc_attr( $key ) . '">' . esc_html__( 'Clear', 'flipem' ) . '</button>';
	echo '</div>';
	flipem_render_generator_field_end();
}

/**
 * Render settings form tab.
 */
function flipem_render_settings_tab() {
	?>
	<form action="options.php" method="post" class="flipem-settings-form">
		<?php
		settings_fields( 'flipem_settings_group' );
		do_settings_sections( 'flipem' );
		submit_button( __( 'Save Global Settings', 'flipem' ) );
		?>
	</form>
	<?php
}

/**
 * Render shortcode generator tab.
 */
function flipem_render_generator_tab() {
	$generator_defaults = flipem_get_generator_defaults();
	$generator_presets  = flipem_get_generator_presets();
	?>
	<div id="flipem-generator" class="flipem-generator">
		<div class="flipem-generator-fields">
			<div class="flipem-generator-card flipem-generator-card-main">
				<h2><?php echo esc_html__( 'FlipEm Generator', 'flipem' ); ?></h2>
				<p><?php echo esc_html__( 'Build a card, preview it live, and copy the exact shortcode.', 'flipem' ); ?></p>

				<div class="flipem-generator-section">
					<h3><?php echo esc_html__( 'Presets', 'flipem' ); ?></h3>
					<div class="flipem-generator-presets">
						<?php foreach ( $generator_presets as $preset_key => $preset_data ) : ?>
							<button type="button" class="button flipem-generator-preset-button" data-flipem-preset="<?php echo esc_attr( $preset_key ); ?>"><?php echo esc_html( $preset_data['label'] ); ?></button>
						<?php endforeach; ?>
					</div>
				</div>

				<div class="flipem-generator-section">
					<h3><?php echo esc_html__( 'Behavior', 'flipem' ); ?></h3>
					<div class="flipem-generator-grid">
						<?php
						flipem_render_generator_select_field( 'type', __( 'type', 'flipem' ), $generator_defaults['type'], array( 'over' => 'over', 'click' => 'click', 'button' => 'button', 'auto' => 'auto' ) );
						flipem_render_generator_select_field( 'direction', __( 'direction', 'flipem' ), $generator_defaults['direction'], array( 'right' => 'right', 'left' => 'left', 'top' => 'top', 'bottom' => 'bottom' ) );
						flipem_render_generator_number_field( 'autoflip', __( 'autoflip (ms)', 'flipem' ), $generator_defaults['autoflip'], 1 );
						flipem_render_generator_number_field( 'autoflipstart', __( 'autoflipstart (ms)', 'flipem' ), $generator_defaults['autoflipstart'], 0 );
						?>
					</div>
				</div>

				<div class="flipem-generator-section">
					<h3><?php echo esc_html__( 'Layout', 'flipem' ); ?></h3>
					<div class="flipem-generator-grid">
						<?php
						flipem_render_generator_text_field( 'width', __( 'width', 'flipem' ), $generator_defaults['width'] );
						flipem_render_generator_text_field( 'height', __( 'height', 'flipem' ), $generator_defaults['height'] );
						flipem_render_generator_text_field( 'ratio', __( 'ratio', 'flipem' ), $generator_defaults['ratio'] );
						flipem_render_generator_select_field( 'float', __( 'float', 'flipem' ), $generator_defaults['float'], array( 'none' => 'none', 'left' => 'left', 'right' => 'right' ) );
						flipem_render_generator_text_field( 'margin', __( 'margin', 'flipem' ), $generator_defaults['margin'] );
						flipem_render_generator_text_field( 'padding', __( 'padding', 'flipem' ), $generator_defaults['padding'] );
						?>
					</div>
				</div>

				<div class="flipem-generator-section">
					<h3><?php echo esc_html__( 'Style', 'flipem' ); ?></h3>
					<div class="flipem-generator-grid">
						<?php
						flipem_render_generator_text_field( 'border', __( 'border', 'flipem' ), $generator_defaults['border'] );
						flipem_render_generator_text_field( 'borderradius', __( 'borderradius', 'flipem' ), $generator_defaults['borderradius'] );
						flipem_render_generator_color_field( 'color', __( 'color', 'flipem' ), $generator_defaults['color'], '#222222' );
						flipem_render_generator_select_field( 'textalign', __( 'textalign', 'flipem' ), $generator_defaults['textalign'], array( 'left' => 'left', 'center' => 'center', 'right' => 'right', 'justify' => 'justify', 'start' => 'start', 'end' => 'end' ) );
						?>
					</div>
				</div>
			</div>

			<div class="flipem-generator-card">
				<h3><?php echo esc_html__( 'Backgrounds', 'flipem' ); ?></h3>
				<div class="flipem-generator-grid">
					<?php
					flipem_render_generator_color_field( 'background', __( 'background', 'flipem' ), $generator_defaults['background'], '#ffffff' );
					flipem_render_generator_media_field( 'backgroundimagefront', __( 'background image front', 'flipem' ), $generator_defaults['backgroundimagefront'] );
					flipem_render_generator_media_field( 'backgroundimageback', __( 'background image back', 'flipem' ), $generator_defaults['backgroundimageback'] );
					flipem_render_generator_select_field( 'backgroundrepeat', __( 'background repeat', 'flipem' ), $generator_defaults['backgroundrepeat'], array( 'no-repeat' => 'no-repeat', 'repeat' => 'repeat', 'repeat-x' => 'repeat-x', 'repeat-y' => 'repeat-y', 'space' => 'space', 'round' => 'round' ) );
					flipem_render_generator_select_field( 'backgroundsize', __( 'background size', 'flipem' ), $generator_defaults['backgroundsize'], array( 'cover' => 'cover', 'contain' => 'contain', 'auto' => 'auto' ) );
					flipem_render_generator_select_field( 'backgroundposition', __( 'background position', 'flipem' ), $generator_defaults['backgroundposition'], array( 'center center' => 'center center', 'center top' => 'center top', 'center bottom' => 'center bottom', 'left center' => 'left center', 'right center' => 'right center', 'left top' => 'left top', 'left bottom' => 'left bottom', 'right top' => 'right top', 'right bottom' => 'right bottom' ) );
					?>
				</div>
			</div>

			<div class="flipem-generator-card">
				<label class="flipem-generator-label" for="flipem_generator_front">
					<span class="flipem-generator-label-text"><?php echo esc_html__( 'Front Content', 'flipem' ); ?></span>
					<?php echo wp_kses( flipem_get_help_icon_html( 'front' ), flipem_get_help_icon_allowed_html() ); ?>
				</label>
				<?php
				if ( function_exists( 'wp_editor' ) ) {
					wp_editor(
						$generator_defaults['front'],
						'flipem_generator_front',
						array(
							'textarea_name' => 'flipem_generator_front',
							'textarea_rows' => 8,
							'media_buttons' => true,
							'quicktags'     => true,
							'tinymce'       => array(
								'toolbar1' => 'bold,italic,forecolor,bullist,numlist,link,unlink,undo,redo,formatselect',
								'toolbar2' => '',
							),
							'editor_class'  => 'flipem-generator-textarea',
						)
					);
				} else {
					echo '<textarea id="flipem_generator_front" class="flipem-generator-textarea">' . esc_textarea( $generator_defaults['front'] ) . '</textarea>';
				}
				?>
			</div>

			<div class="flipem-generator-card">
				<label class="flipem-generator-label" for="flipem_generator_back">
					<span class="flipem-generator-label-text"><?php echo esc_html__( 'Back Content', 'flipem' ); ?></span>
					<?php echo wp_kses( flipem_get_help_icon_html( 'back' ), flipem_get_help_icon_allowed_html() ); ?>
				</label>
				<?php
				if ( function_exists( 'wp_editor' ) ) {
					wp_editor(
						$generator_defaults['back'],
						'flipem_generator_back',
						array(
							'textarea_name' => 'flipem_generator_back',
							'textarea_rows' => 8,
							'media_buttons' => true,
							'quicktags'     => true,
							'tinymce'       => array(
								'toolbar1' => 'bold,italic,forecolor,bullist,numlist,link,unlink,undo,redo,formatselect',
								'toolbar2' => '',
							),
							'editor_class'  => 'flipem-generator-textarea',
						)
					);
				} else {
					echo '<textarea id="flipem_generator_back" class="flipem-generator-textarea">' . esc_textarea( $generator_defaults['back'] ) . '</textarea>';
				}
				?>
			</div>
		</div>

		<div class="flipem-generator-preview">
			<div class="flipem-generator-card">
				<h3>
					<?php echo esc_html__( 'Live Preview', 'flipem' ); ?>
					<?php echo wp_kses( flipem_get_help_icon_html( 'preview' ), flipem_get_help_icon_allowed_html() ); ?>
				</h3>
				<div class="flipem-generator-preview-stage" id="flipem-generator-preview-stage"></div>
				<div class="flipem-generator-shortcode-block">
				<h3>
					<?php echo esc_html__( 'Shortcode', 'flipem' ); ?>
					<?php echo wp_kses( flipem_get_help_icon_html( 'shortcode' ), flipem_get_help_icon_allowed_html() ); ?>
				</h3>
				<textarea id="flipem-generator-shortcode" class="flipem-generator-shortcode" readonly></textarea>
				<div class="flipem-generator-actions">
					<button type="button" class="button button-primary" id="flipem-generator-copy"><?php echo esc_html__( 'Copy Shortcode', 'flipem' ); ?></button>
					<span id="flipem-generator-copy-status" aria-live="polite"></span>
				</div>
				</div>
			</div>
			<p class="flipem-generator-preview-note">
				<?php echo esc_html__( 'Show some love and ', 'flipem' ); ?>
				<a href="<?php echo esc_url( 'https://wordpress.org/support/plugin/flipem/reviews/#new-post' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'leave us a review', 'flipem' ); ?></a>
				<?php echo esc_html__( '. If you need help, ', 'flipem' ); ?>
				<a href="<?php echo esc_url( 'https://andreipetcu.com/contact/' ); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html__( 'get in touch', 'flipem' ); ?></a>
				<?php echo esc_html__( '.', 'flipem' ); ?>
			</p>
		</div>
	</div>
	<?php
}

/**
 * Render settings page markup.
 */
function flipem_render_settings_page() {
	if ( ! current_user_can( 'manage_options' ) ) {
		return;
	}

	$tab = 'generator';
	if ( isset( $_GET['tab'] ) ) { // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab switch parameter.
		$tab = sanitize_key( wp_unslash( $_GET['tab'] ) ); // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Sanitized view parameter.
	}
	if ( ! in_array( $tab, array( 'global', 'generator', 'settings' ), true ) ) {
		$tab = 'generator';
	}

	if ( 'settings' === $tab ) {
		$tab = 'global';
	}
	?>
	<div class="wrap flipem-admin-wrap">
		<h1><?php echo esc_html__( 'FlipEm', 'flipem' ); ?></h1>
		<h2 class="nav-tab-wrapper">
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=flipem&tab=generator' ) ); ?>" class="nav-tab <?php echo 'generator' === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__( 'Generator', 'flipem' ); ?></a>
			<a href="<?php echo esc_url( admin_url( 'admin.php?page=flipem&tab=global' ) ); ?>" class="nav-tab <?php echo 'global' === $tab ? 'nav-tab-active' : ''; ?>"><?php echo esc_html__( 'Global Settings', 'flipem' ); ?></a>
		</h2>

		<?php
		if ( 'global' === $tab ) {
			flipem_render_settings_tab();
		} else {
			flipem_render_generator_tab();
		}
		?>
	</div>
	<?php
}
