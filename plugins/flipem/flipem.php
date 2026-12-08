<?php
/*
FlipEm
Copyright (c) 2026 Andrei Petcu
Author: Andrei Petcu <hello@andreipetcu.com>
GNU General Public License v2.0 (GPLv2)
â¤ï¸Ž: FFF
*/

/**
 * Plugin Name: FlipEm
 * Description: Add 3D flipping cards to WordPress content and sidebars using shortcodes and a widget.
 * Version: 1.1.0
 * Author: Andrei Petcu
 * Author URI: https://andreipetcu.com
 * Text Domain: flipem
 * Domain Path: /languages
 * Requires at least: 4.9
 * Tested up to: 6.9
 * Requires PHP: 7.0
 * License: GPLv2 or later
 * License URI: https://www.gnu.org/licenses/old-licenses/gpl-2.0.html
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

define( 'FLIPEM_VERSION', '1.1.0' );
define( 'FLIPEM_PLUGIN_FILE', __FILE__ );
define( 'FLIPEM_PLUGIN_DIR', plugin_dir_path( __FILE__ ) );
define( 'FLIPEM_PLUGIN_URL', plugin_dir_url( __FILE__ ) );

$GLOBALS['flipem_shortcode_stack'] = array();
$GLOBALS['flipem_shortcode_faces'] = array();
$GLOBALS['flipem_assets_needed'] = false;

/**
 * Default plugin options.
 *
 * @return array
 */
function flipem_get_default_options() {
	return array(
		'type'          => 'over',
		'direction'     => 'right',
		'autoflip'      => '3000',
		'autoflipstart' => '0',
		'float'         => 'none',
		'margin'        => '0 0 20px 0',
		'width'         => '320px',
		'height'        => '220px',
		'border'        => '1px solid #dddddd',
		'borderradius'  => '8px',
		'padding'       => '16px',
		'background'    => '#ffffff',
		'backgroundimage' => '',
		'backgroundimagefront' => '',
		'backgroundimageback' => '',
		'backgroundrepeat' => 'no-repeat',
		'backgroundsize' => 'cover',
		'backgroundposition' => 'center center',
		'color'         => '#222222',
		'textalign'     => 'left',
		'ratio'         => '',
	);
}

/**
 * Plugin activation callback.
 */
function flipem_activate() {
	$defaults = flipem_get_default_options();
	$current  = get_option( 'flipem_defaults', array() );

	if ( ! is_array( $current ) ) {
		$current = array();
	}

	$clean = flipem_sanitize_options_array( $current, $defaults );
	$clean = wp_parse_args( $clean, $defaults );

	update_option( 'flipem_defaults', $clean );
}
register_activation_hook( __FILE__, 'flipem_activate' );

/**
 * Add plugin meta link for more plugins.
 *
 * @param array  $plugin_meta Existing meta links.
 * @param string $plugin_file Plugin file path.
 * @return array
 */
function flipem_plugin_row_meta( $plugin_meta, $plugin_file ) {
	if ( plugin_basename( __FILE__ ) !== $plugin_file ) {
		return $plugin_meta;
	}

	$plugin_meta[] = '<a href="' . esc_url( 'https://andreipetcu.com/contact/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'Support', 'flipem' ) . '</a>';
	$plugin_meta[] = '<a href="' . esc_url( 'https://andreipetcu.com/demos/' ) . '" target="_blank" rel="noopener noreferrer">' . esc_html__( 'More plugins', 'flipem' ) . '</a>';

	return $plugin_meta;
}
add_filter( 'plugin_row_meta', 'flipem_plugin_row_meta', 10, 2 );

/**
 * Sanitize complete options array.
 *
 * @param array $input Raw options.
 * @param array $fallbacks Fallback options.
 * @return array
 */
function flipem_sanitize_options_array( $input, $fallbacks = array() ) {
	$defaults  = flipem_get_default_options();
	$fallbacks = wp_parse_args( (array) $fallbacks, $defaults );
	$input     = is_array( $input ) ? $input : array();
	$source    = wp_parse_args( $input, $fallbacks );

	$clean                 = array();
	$clean['type']         = flipem_sanitize_type( $source['type'], $fallbacks['type'] );
	$clean['direction']    = flipem_sanitize_direction( $source['direction'], $fallbacks['direction'] );
	$clean['autoflip']     = (string) flipem_sanitize_positive_int( $source['autoflip'], $fallbacks['autoflip'] );
	$clean['autoflipstart'] = (string) flipem_sanitize_positive_int( $source['autoflipstart'], $fallbacks['autoflipstart'] );
	$clean['float']        = flipem_sanitize_float( $source['float'], $fallbacks['float'] );
	$clean['margin']       = flipem_sanitize_css_box_value( $source['margin'], $fallbacks['margin'], true );
	$clean['width']        = flipem_sanitize_css_size_value( $source['width'], $fallbacks['width'], true );
	$clean['height']       = flipem_sanitize_css_size_value( $source['height'], $fallbacks['height'], true );
	$clean['border']       = flipem_sanitize_border( $source['border'], $fallbacks['border'] );
	$clean['borderradius'] = flipem_sanitize_border_radius( $source['borderradius'], $fallbacks['borderradius'] );
	$clean['padding']      = flipem_sanitize_css_box_value( $source['padding'], $fallbacks['padding'], false );
	$clean['background']   = flipem_sanitize_css_color( $source['background'], $fallbacks['background'] );
	$clean['backgroundimage'] = flipem_sanitize_background_image( $source['backgroundimage'], $fallbacks['backgroundimage'] );
	$clean['backgroundimagefront'] = flipem_sanitize_background_image( $source['backgroundimagefront'], $fallbacks['backgroundimagefront'] );
	$clean['backgroundimageback'] = flipem_sanitize_background_image( $source['backgroundimageback'], $fallbacks['backgroundimageback'] );
	$clean['backgroundrepeat'] = flipem_sanitize_background_repeat( $source['backgroundrepeat'], $fallbacks['backgroundrepeat'] );
	$clean['backgroundsize'] = flipem_sanitize_background_size( $source['backgroundsize'], $fallbacks['backgroundsize'] );
	$clean['backgroundposition'] = flipem_sanitize_background_position( $source['backgroundposition'], $fallbacks['backgroundposition'] );
	$clean['color']        = flipem_sanitize_css_color( $source['color'], $fallbacks['color'] );
	$clean['textalign']    = flipem_sanitize_textalign( $source['textalign'], $fallbacks['textalign'] );
	$clean['ratio']        = flipem_sanitize_ratio_string( $source['ratio'] );

	return $clean;
}

/**
 * Retrieve merged option values.
 *
 * @return array
 */
function flipem_get_options() {
	$defaults = flipem_get_default_options();
	$stored   = get_option( 'flipem_defaults', array() );
	return flipem_sanitize_options_array( $stored, $defaults );
}

/**
 * Extend safe inline CSS properties for rendered card face content.
 *
 * @param array $styles Allowed safe CSS properties.
 * @return array
 */
function flipem_safe_style_css( $styles ) {
	$flipem_styles = array(
		'align-items',
		'align-self',
		'background',
		'background-color',
		'background-image',
		'background-position',
		'background-repeat',
		'background-size',
		'border-radius',
		'box-sizing',
		'color',
		'display',
		'flex',
		'flex-basis',
		'flex-direction',
		'flex-grow',
		'flex-shrink',
		'flex-wrap',
		'font-size',
		'font-weight',
		'gap',
		'height',
		'justify-content',
		'justify-self',
		'line-height',
		'margin',
		'margin-top',
		'margin-right',
		'margin-bottom',
		'margin-left',
		'max-height',
		'max-width',
		'min-height',
		'min-width',
		'object-fit',
		'object-position',
		'overflow',
		'overflow-x',
		'overflow-y',
		'padding',
		'padding-top',
		'padding-right',
		'padding-bottom',
		'padding-left',
		'text-align',
		'text-decoration',
		'text-shadow',
		'width',
	);

	return array_unique( array_merge( $styles, $flipem_styles ) );
}
add_filter( 'safe_style_css', 'flipem_safe_style_css' );

/**
 * Get allowed HTML for rendered card face content.
 *
 * @return array
 */
function flipem_get_face_allowed_html() {
	$allowed = wp_kses_allowed_html( 'post' );
	$global  = array(
		'class'       => true,
		'style'       => true,
		'id'          => true,
		'title'       => true,
		'role'        => true,
		'aria-label'  => true,
		'aria-hidden' => true,
	);
	$tags    = array(
		'a',
		'article',
		'button',
		'div',
		'figcaption',
		'figure',
		'h1',
		'h2',
		'h3',
		'h4',
		'h5',
		'h6',
		'img',
		'li',
		'ol',
		'p',
		'section',
		'span',
		'strong',
		'em',
		'b',
		'i',
		'u',
		'small',
		'ul',
	);

	foreach ( $tags as $tag ) {
		if ( ! isset( $allowed[ $tag ] ) || ! is_array( $allowed[ $tag ] ) ) {
			$allowed[ $tag ] = array();
		}

		$allowed[ $tag ] = array_merge( $allowed[ $tag ], $global );
	}

	if ( ! isset( $allowed['a'] ) || ! is_array( $allowed['a'] ) ) {
		$allowed['a'] = array();
	}

	$allowed['a'] = array_merge(
		$allowed['a'],
		array(
			'href'     => true,
			'target'   => true,
			'rel'      => true,
			'download' => true,
		)
	);

	if ( ! isset( $allowed['button'] ) || ! is_array( $allowed['button'] ) ) {
		$allowed['button'] = array();
	}

	$allowed['button'] = array_merge(
		$allowed['button'],
		array(
			'type'     => true,
			'name'     => true,
			'value'    => true,
			'disabled' => true,
		)
	);

	if ( ! isset( $allowed['img'] ) || ! is_array( $allowed['img'] ) ) {
		$allowed['img'] = array();
	}

	$allowed['img'] = array_merge(
		$allowed['img'],
		array(
			'alt'      => true,
			'decoding' => true,
			'height'   => true,
			'loading'  => true,
			'sizes'    => true,
			'src'      => true,
			'srcset'   => true,
			'width'    => true,
		)
	);

	return $allowed;
}

/**
 * Sanitize rendered face HTML after shortcode processing.
 *
 * @param string $content Rendered face content.
 * @return string
 */
function flipem_sanitize_face_html( $content ) {
	return wp_kses( (string) $content, flipem_get_face_allowed_html() );
}

/**
 * Register front-end assets.
 */
function flipem_register_assets() {
	wp_register_style( 'flipem', FLIPEM_PLUGIN_URL . 'assets/css/flipem.css', array(), FLIPEM_VERSION );
	wp_register_script( 'flipem', FLIPEM_PLUGIN_URL . 'assets/js/flipem.js', array( 'jquery' ), FLIPEM_VERSION, true );

	if ( ! empty( $GLOBALS['flipem_assets_needed'] ) ) {
		wp_enqueue_style( 'flipem' );
		wp_enqueue_script( 'flipem' );
	}
}
add_action( 'wp_enqueue_scripts', 'flipem_register_assets' );

/**
 * Print styles in footer when a card is rendered after wp_head.
 */
function flipem_maybe_print_late_assets() {
	if ( empty( $GLOBALS['flipem_assets_needed'] ) ) {
		return;
	}

	if ( wp_style_is( 'flipem', 'registered' ) && ! wp_style_is( 'flipem', 'done' ) ) {
		wp_enqueue_style( 'flipem' );
		wp_print_styles( array( 'flipem' ) );
	}

	if ( wp_script_is( 'flipem', 'registered' ) && ! wp_script_is( 'flipem', 'enqueued' ) && ! wp_script_is( 'flipem', 'done' ) ) {
		wp_enqueue_script( 'flipem' );
	}
}
add_action( 'wp_footer', 'flipem_maybe_print_late_assets', 1 );

/**
 * Mark assets needed and enqueue if already registered.
 */
function flipem_mark_assets_needed() {
	$GLOBALS['flipem_assets_needed'] = true;

	if ( did_action( 'wp_enqueue_scripts' ) ) {
		wp_enqueue_style( 'flipem' );
		wp_enqueue_script( 'flipem' );
	}
}

/**
 * Register shortcodes.
 */
function flipem_register_shortcodes() {
	add_shortcode( 'flipem_card', 'flipem_shortcode_card' );
	add_shortcode( 'flipem_front', 'flipem_shortcode_front' );
	add_shortcode( 'flipem_back', 'flipem_shortcode_back' );
}
add_action( 'init', 'flipem_register_shortcodes' );

/**
 * Capture front face content while inside [flipem_card].
 *
 * @param array  $atts Ignored.
 * @param string $content Face content.
 * @return string
 */
function flipem_shortcode_front( $atts, $content = null ) {
	unset( $atts );
	$stack = isset( $GLOBALS['flipem_shortcode_stack'] ) ? $GLOBALS['flipem_shortcode_stack'] : array();

	if ( empty( $stack ) ) {
		return '';
	}

	$card_id = end( $stack );

	if ( isset( $GLOBALS['flipem_shortcode_faces'][ $card_id ] ) ) {
		$GLOBALS['flipem_shortcode_faces'][ $card_id ]['front'] .= (string) $content;
	}

	return '';
}

/**
 * Capture back face content while inside [flipem_card].
 *
 * @param array  $atts Ignored.
 * @param string $content Face content.
 * @return string
 */
function flipem_shortcode_back( $atts, $content = null ) {
	unset( $atts );
	$stack = isset( $GLOBALS['flipem_shortcode_stack'] ) ? $GLOBALS['flipem_shortcode_stack'] : array();

	if ( empty( $stack ) ) {
		return '';
	}

	$card_id = end( $stack );

	if ( isset( $GLOBALS['flipem_shortcode_faces'][ $card_id ] ) ) {
		$GLOBALS['flipem_shortcode_faces'][ $card_id ]['back'] .= (string) $content;
	}

	return '';
}

/**
 * Render card shortcode.
 *
 * @param array  $atts Shortcode attributes.
 * @param string $content Nested content.
 * @return string
 */
function flipem_shortcode_card( $atts, $content = null ) {
	$card_id = uniqid( 'flipem-card-', true );

	$GLOBALS['flipem_shortcode_faces'][ $card_id ] = array(
		'front' => '',
		'back'  => '',
	);
	$GLOBALS['flipem_shortcode_stack'][] = $card_id;

	do_shortcode( (string) $content );

	array_pop( $GLOBALS['flipem_shortcode_stack'] );

	$faces = $GLOBALS['flipem_shortcode_faces'][ $card_id ];
	unset( $GLOBALS['flipem_shortcode_faces'][ $card_id ] );

	return flipem_render_card(
		array(
			'atts'  => (array) $atts,
			'front' => $faces['front'],
			'back'  => $faces['back'],
		)
	);
}

/**
 * Build allowed inline style string from whitelist mapping.
 *
 * @param array $map CSS property map.
 * @param array $options Sanitized options.
 * @return string
 */
function flipem_build_style_string( $map, $options ) {
	$style = array();

	foreach ( $map as $css_prop => $option_key ) {
		if ( ! isset( $options[ $option_key ] ) ) {
			continue;
		}

		$value = trim( (string) $options[ $option_key ] );
		if ( '' === $value ) {
			continue;
		}

		$style[] = $css_prop . ':' . $value;
	}

	return implode( ';', $style );
}

/**
 * Render a FlipEm card from normalized arguments.
 *
 * @param array $args Render args.
 * @return string
 */
function flipem_render_card( $args ) {
	$args = is_array( $args ) ? $args : array();
	$atts = isset( $args['atts'] ) && is_array( $args['atts'] ) ? $args['atts'] : array();

	$raw_front = isset( $args['front'] ) ? (string) $args['front'] : '';
	$raw_back  = isset( $args['back'] ) ? (string) $args['back'] : '';

	$defaults       = flipem_get_options();
	$defaults_ratio = wp_parse_args( array( 'ratio' => '' ), $defaults );
	$merged         = shortcode_atts( $defaults_ratio, $atts, 'flipem_card' );
	$clean          = flipem_sanitize_options_array( $merged, $defaults_ratio );

	$width_provided  = isset( $atts['width'] ) && '' !== trim( (string) $atts['width'] );
	$height_provided = isset( $atts['height'] ) && '' !== trim( (string) $atts['height'] );

	if ( '' !== $clean['ratio'] ) {
		if ( $width_provided && ! $height_provided ) {
			$clean['height'] = '';
		} elseif ( $height_provided && ! $width_provided ) {
			$clean['width'] = '';
		}

		flipem_apply_ratio_dimension( $clean['width'], $clean['height'], $clean['ratio'] );
	}

	$card_style = flipem_build_style_string(
		array(
			'float'         => 'float',
			'margin'        => 'margin',
			'width'         => 'width',
			'height'        => 'height',
			'border'        => 'border',
			'border-radius' => 'borderradius',
		),
		$clean
	);

	$face_style = flipem_build_style_string(
		array(
			'background'    => 'background',
			'padding'       => 'padding',
			'color'         => 'color',
			'text-align'    => 'textalign',
			'border-radius' => 'borderradius',
		),
		$clean
	);

	$front_background_image = '' !== $clean['backgroundimagefront'] ? $clean['backgroundimagefront'] : $clean['backgroundimage'];
	$back_background_image  = '' !== $clean['backgroundimageback'] ? $clean['backgroundimageback'] : $clean['backgroundimage'];

	$front_face_style = $face_style;
	$back_face_style  = $face_style;

	if ( '' !== $front_background_image ) {
		$front_face_style .= ( '' !== $front_face_style ? ';' : '' ) . "background-image:url('" . $front_background_image . "');background-repeat:" . $clean['backgroundrepeat'] . ';background-size:' . $clean['backgroundsize'] . ';background-position:' . $clean['backgroundposition'];
	}

	if ( '' !== $back_background_image ) {
		$back_face_style .= ( '' !== $back_face_style ? ';' : '' ) . "background-image:url('" . $back_background_image . "');background-repeat:" . $clean['backgroundrepeat'] . ';background-size:' . $clean['backgroundsize'] . ';background-position:' . $clean['backgroundposition'];
	}

	flipem_mark_assets_needed();

	$card_classes = array(
		'flipem-card',
		'flipem-type-' . $clean['type'],
		'flipem-dir-' . $clean['direction'],
	);

	$front_content = flipem_sanitize_face_html( do_shortcode( $raw_front ) );
	$back_content  = flipem_sanitize_face_html( do_shortcode( $raw_back ) );

	$card_style_attr = '' !== $card_style ? ' style="' . esc_attr( $card_style ) . '"' : '';
	$front_face_style_attr = '' !== $front_face_style ? ' style="' . esc_attr( $front_face_style ) . '"' : '';
	$back_face_style_attr  = '' !== $back_face_style ? ' style="' . esc_attr( $back_face_style ) . '"' : '';

	$output  = '<div class="' . esc_attr( implode( ' ', $card_classes ) ) . '"';
	$output .= ' data-flipem-type="' . esc_attr( $clean['type'] ) . '"';
	$output .= ' data-flipem-direction="' . esc_attr( $clean['direction'] ) . '"';
	$output .= ' data-flipem-autoflip="' . esc_attr( $clean['autoflip'] ) . '"';
	$output .= ' data-flipem-autoflipstart="' . esc_attr( $clean['autoflipstart'] ) . '"';
	$output .= ' aria-expanded="false"';
	$output .= $card_style_attr;
	$output .= '>';
	$output .= '<div class="flipem-inner">';
	$output .= '<div class="flipem-face flipem-front"' . $front_face_style_attr . '>' . $front_content . '</div>';
	$output .= '<div class="flipem-face flipem-back"' . $back_face_style_attr . '>' . $back_content . '</div>';
	$output .= '</div>';
	$output .= '</div>';

	return $output;
}

/**
 * Convert ratio value into float.
 *
 * @param string $ratio Ratio string.
 * @return float
 */
function flipem_parse_ratio( $ratio ) {
	$ratio = trim( (string) $ratio );

	if ( '' === $ratio ) {
		return 0.0;
	}

	if ( false !== strpos( $ratio, ':' ) ) {
		$parts = explode( ':', $ratio );
		if ( 2 !== count( $parts ) ) {
			return 0.0;
		}

		$left  = (float) trim( $parts[0] );
		$right = (float) trim( $parts[1] );
		if ( $left <= 0 || $right <= 0 ) {
			return 0.0;
		}

		return $left / $right;
	}

	if ( is_numeric( $ratio ) ) {
		$value = (float) $ratio;
		if ( $value > 0 ) {
			return $value;
		}
	}

	return 0.0;
}

/**
 * Parse numeric CSS size with unit.
 *
 * @param string $value CSS value.
 * @return array|false
 */
function flipem_parse_size_with_unit( $value ) {
	$value = trim( (string) $value );

	if ( preg_match( '/^(-?\\d*\\.?\\d+)(px|%|em|rem|vh|vw|vmin|vmax|pt|pc|cm|mm|in|ex|ch)$/i', $value, $matches ) ) {
		return array(
			'number' => (float) $matches[1],
			'unit'   => strtolower( $matches[2] ),
		);
	}

	return false;
}

/**
 * Format decimal CSS numbers.
 *
 * @param float $number Number.
 * @return string
 */
function flipem_format_decimal( $number ) {
	$formatted = number_format( (float) $number, 4, '.', '' );
	$formatted = rtrim( rtrim( $formatted, '0' ), '.' );
	return '' === $formatted ? '0' : $formatted;
}

/**
 * Apply ratio to calculate missing width or height.
 *
 * @param string $width Width value.
 * @param string $height Height value.
 * @param string $ratio Ratio string.
 */
function flipem_apply_ratio_dimension( &$width, &$height, $ratio ) {
	$ratio_value = flipem_parse_ratio( $ratio );

	if ( $ratio_value <= 0 ) {
		return;
	}

	$width = trim( (string) $width );
	$height = trim( (string) $height );

	if ( '' !== $width && '' === $height ) {
		$parsed = flipem_parse_size_with_unit( $width );
		if ( false === $parsed ) {
			return;
		}

		$height = flipem_format_decimal( $parsed['number'] / $ratio_value ) . $parsed['unit'];
		return;
	}

	if ( '' !== $height && '' === $width ) {
		$parsed = flipem_parse_size_with_unit( $height );
		if ( false === $parsed ) {
			return;
		}

		$width = flipem_format_decimal( $parsed['number'] * $ratio_value ) . $parsed['unit'];
	}
}

/**
 * Validate a single CSS length token.
 *
 * @param string $token Token.
 * @return bool
 */
function flipem_is_valid_length_token( $token ) {
	$token = trim( (string) $token );

	if ( '' === $token ) {
		return false;
	}

	if ( '0' === $token || '-0' === $token ) {
		return true;
	}

	return (bool) preg_match( '/^-?\\d*\\.?\\d+(px|%|em|rem|vh|vw|vmin|vmax|pt|pc|cm|mm|in|ex|ch)$/i', $token );
}

/**
 * Sanitize enum values.
 */
function flipem_sanitize_type( $value, $fallback = 'over' ) {
	$allowed = array( 'over', 'click', 'button', 'auto' );
	$value   = strtolower( trim( (string) $value ) );
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

function flipem_sanitize_direction( $value, $fallback = 'right' ) {
	$allowed = array( 'right', 'left', 'top', 'bottom' );
	$value   = strtolower( trim( (string) $value ) );
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

function flipem_sanitize_float( $value, $fallback = 'none' ) {
	$allowed = array( 'none', 'left', 'right' );
	$value   = strtolower( trim( (string) $value ) );
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

function flipem_sanitize_textalign( $value, $fallback = 'left' ) {
	$allowed = array( 'left', 'right', 'center', 'justify', 'start', 'end' );
	$value   = strtolower( trim( (string) $value ) );
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

/**
 * Sanitize positive integer.
 */
function flipem_sanitize_positive_int( $value, $fallback = 0 ) {
	if ( '' === trim( (string) $value ) ) {
		return absint( $fallback );
	}

	if ( ! is_numeric( $value ) ) {
		return absint( $fallback );
	}

	return absint( $value );
}

/**
 * Sanitize ratio string.
 */
function flipem_sanitize_ratio_string( $value ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	if ( preg_match( '/^\\d*\\.?\\d+$/', $value ) ) {
		return $value;
	}

	if ( preg_match( '/^\\d*\\.?\\d+\\s*:\\s*\\d*\\.?\\d+$/', $value ) ) {
		return preg_replace( '/\\s+/', '', $value );
	}

	return '';
}

/**
 * Sanitize CSS color values.
 */
function flipem_sanitize_css_color( $value, $fallback = '' ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );

	if ( '' === $value ) {
		return '' !== $fallback ? $fallback : '';
	}

	$hex = sanitize_hex_color( $value );
	if ( ! empty( $hex ) ) {
		return $hex;
	}

	if ( preg_match( '/^(rgba?|hsla?)\\(\\s*[-0-9\\.\\s,%\\/]+\\)$/i', $value ) ) {
		return $value;
	}

	if ( preg_match( '/^var\\(--[a-zA-Z0-9_-]+\\)$/', $value ) ) {
		return $value;
	}

	$named_colors = array( 'transparent', 'currentcolor', 'inherit', 'initial', 'black', 'white', 'red', 'blue', 'green', 'gray', 'grey', 'yellow', 'orange', 'purple', 'pink', 'brown' );
	if ( in_array( strtolower( $value ), $named_colors, true ) ) {
		return $value;
	}

	return '' !== $fallback ? $fallback : '';
}

/**
 * Sanitize background image URL.
 *
 * @param string $value Candidate URL.
 * @param string $fallback Fallback URL.
 * @return string
 */
function flipem_sanitize_background_image( $value, $fallback = '' ) {
	$value = trim( (string) $value );
	if ( '' === $value ) {
		return '';
	}

	$sanitized = esc_url_raw( $value );
	if ( '' !== $sanitized ) {
		return $sanitized;
	}

	$fallback = trim( (string) $fallback );
	return '' !== $fallback ? esc_url_raw( $fallback ) : '';
}

/**
 * Sanitize background-repeat value.
 *
 * @param string $value Value.
 * @param string $fallback Fallback.
 * @return string
 */
function flipem_sanitize_background_repeat( $value, $fallback = 'no-repeat' ) {
	$allowed = array( 'no-repeat', 'repeat', 'repeat-x', 'repeat-y', 'space', 'round' );
	$value = strtolower( trim( wp_strip_all_tags( (string) $value ) ) );
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

/**
 * Sanitize background-size value.
 *
 * @param string $value Value.
 * @param string $fallback Fallback.
 * @return string
 */
function flipem_sanitize_background_size( $value, $fallback = 'cover' ) {
	$allowed = array( 'cover', 'contain', 'auto' );
	$value = strtolower( trim( wp_strip_all_tags( (string) $value ) ) );
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

/**
 * Sanitize background-position value.
 *
 * @param string $value Value.
 * @param string $fallback Fallback.
 * @return string
 */
function flipem_sanitize_background_position( $value, $fallback = 'center center' ) {
	$allowed = array(
		'left top',
		'left center',
		'left bottom',
		'center top',
		'center center',
		'center bottom',
		'right top',
		'right center',
		'right bottom',
		'top',
		'bottom',
		'left',
		'right',
		'center',
	);
	$value = strtolower( trim( wp_strip_all_tags( (string) $value ) ) );
	return in_array( $value, $allowed, true ) ? $value : $fallback;
}

/**
 * Sanitize single CSS size value.
 */
function flipem_sanitize_css_size_value( $value, $fallback = '', $allow_auto = false ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	if ( $allow_auto && 'auto' === strtolower( $value ) ) {
		return 'auto';
	}

	if ( flipem_is_valid_length_token( $value ) ) {
		return $value;
	}

	return $fallback;
}

/**
 * Sanitize CSS box values (1-4 tokens).
 */
function flipem_sanitize_css_box_value( $value, $fallback = '', $allow_auto = false ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	$tokens = preg_split( '/\\s+/', $value );

	if ( empty( $tokens ) || count( $tokens ) > 4 ) {
		return $fallback;
	}

	$clean = array();
	foreach ( $tokens as $token ) {
		if ( $allow_auto && 'auto' === strtolower( $token ) ) {
			$clean[] = 'auto';
			continue;
		}

		if ( ! flipem_is_valid_length_token( $token ) ) {
			return $fallback;
		}

		$clean[] = $token;
	}

	return implode( ' ', $clean );
}

/**
 * Sanitize CSS border radius.
 */
function flipem_sanitize_border_radius( $value, $fallback = '' ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	if ( false === strpos( $value, '/' ) ) {
		return flipem_sanitize_css_box_value( $value, $fallback, false );
	}

	$parts = explode( '/', $value );
	if ( 2 !== count( $parts ) ) {
		return $fallback;
	}

	$first  = flipem_sanitize_css_box_value( trim( $parts[0] ), '', false );
	$second = flipem_sanitize_css_box_value( trim( $parts[1] ), '', false );

	if ( '' === $first || '' === $second ) {
		return $fallback;
	}

	return $first . ' / ' . $second;
}

/**
 * Sanitize CSS border shorthand.
 */
function flipem_sanitize_border( $value, $fallback = '' ) {
	$value = trim( wp_strip_all_tags( (string) $value ) );

	if ( '' === $value ) {
		return '';
	}

	if ( ! preg_match( '/^[a-zA-Z0-9#\\.\\s,%()_-]+$/', $value ) ) {
		return $fallback;
	}

	return preg_replace( '/\\s+/', ' ', $value );
}

require_once FLIPEM_PLUGIN_DIR . 'includes/flipem-admin-settings.php';
require_once FLIPEM_PLUGIN_DIR . 'includes/flipem-widget.php';
