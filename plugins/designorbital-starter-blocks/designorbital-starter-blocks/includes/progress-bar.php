<?php
/**
 * Progress Bar block: helpers for render.php and the Line layout's markup.
 * Must match the editor's markup in src/progress-bar/ (progress-bar.js,
 * layouts/line.js, utils.js).
 *
 * Other code can add layouts, label and value options, classes and styles
 * through the filters below.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns the maximum value: the saved one when above 0, else 100.
 *
 * @param array $attributes Block attributes.
 * @return float Maximum.
 */
function dosb_progress_bar_max( $attributes ) {
	$max = isset( $attributes['progressBarMax'] ) ? (float) $attributes['progressBarMax'] : 100;

	return $max > 0 ? $max : 100;
}

/**
 * Returns the value shown: between 0 and the maximum, a whole number.
 *
 * @param array $attributes Block attributes.
 * @return int Value.
 */
function dosb_progress_bar_value( $attributes ) {
	$value = isset( $attributes['progressBarValue'] ) ? (float) $attributes['progressBarValue'] : 75;

	return (int) round( min( dosb_progress_bar_max( $attributes ), max( 0, $value ) ) );
}

/**
 * Returns the filled share in percent, 0–100. Must match getPercent() in
 * src/progress-bar/utils.js.
 *
 * @param array $attributes Block attributes.
 * @return int Percent.
 */
function dosb_progress_bar_percent( $attributes ) {
	$value = isset( $attributes['progressBarValue'] ) ? (float) $attributes['progressBarValue'] : 75;

	return (int) min( 100, max( 0, round( $value * 100 / dosb_progress_bar_max( $attributes ) ) ) );
}

/**
 * Returns a safe tag for the title.
 *
 * @param array $attributes Block attributes.
 * @return string Tag name.
 */
function dosb_progress_bar_title_tag( $attributes ) {
	$tag = isset( $attributes['progressBarTitleTag'] ) ? $attributes['progressBarTitleTag'] : 'div';

	return in_array( $tag, array( 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'div', 'span', 'p' ), true ) ? $tag : 'div';
}

/**
 * Returns a color value safe for an inline style, or ''.
 *
 * @param mixed $value Saved color or gradient.
 * @return string CSS value, or ''.
 */
function dosb_progress_bar_css_value( $value ) {
	if ( ! is_string( $value ) || '' === $value ) {
		return '';
	}

	// Colors, var() presets and gradients; nothing that could end the declaration.
	return preg_match( '/^[a-z0-9#%.,() \-]+\z/i', $value ) ? $value : '';
}

/**
 * Returns the label and value options. Without other code: the label shows,
 * first. Must match getProContentOptions() defaults in the editor.
 *
 * @param array $attributes Block attributes.
 * @return array `showLabel` and `swap`.
 */
function dosb_progress_bar_content_options( $attributes ) {
	/**
	 * Filters whether the label shows and whether label and value swap.
	 *
	 * @param array $options    `showLabel` and `swap`.
	 * @param array $attributes Block attributes.
	 */
	return (array) apply_filters(
		'dosb_progress_bar_content_options',
		array(
			'showLabel' => true,
			'swap'      => false,
		),
		$attributes
	);
}

/**
 * Returns the Line track: a header with label and value, and the track with
 * its fill. Other layouts built on the line track use it too.
 *
 * @param array $context     Render context: `attributes`, `title`, `value`, `a11y`, `swap`.
 * @param bool  $value_inside Whether the value may sit inside the fill.
 * @return string HTML.
 */
function dosb_progress_bar_line_track( $context, $value_inside = true ) {
	$attributes = $context['attributes'];
	$inside     = $value_inside && 'inside' === ( isset( $attributes['progressBarValuePosition'] ) ? $attributes['progressBarValuePosition'] : 'top' );
	$header     = $inside ? '' : $context['value'];
	$html       = '';

	if ( '' !== $context['title'] || '' !== $header ) {
		$html .= '<div class="dosb-progress-bar-header">' . dosb_progress_bar_pair( $context['title'], $header, $context['swap'] ) . '</div>';
	}

	return $html . '<div class="dosb-progress-bar-track"' . $context['a11y'] . '><div class="dosb-progress-bar-fill">' . ( $inside ? $context['value'] : '' ) . '</div></div>';
}

/**
 * Returns two parts in their order, or swapped.
 *
 * @param string $first  Part shown first by default.
 * @param string $second Part shown second by default.
 * @param bool   $swap   Whether to swap them.
 * @return string HTML.
 */
function dosb_progress_bar_pair( $first, $second, $swap ) {
	return $swap ? $second . $first : $first . $second;
}

/**
 * Returns the Line layout's classes and styles. Must match layouts/line.js.
 *
 * @param array $attributes Block attributes.
 * @return array `classes` and `styles`.
 */
function dosb_progress_bar_line_layout( $attributes ) {
	$a = $attributes;

	return array(
		'classes' => array(
			! empty( $a['progressBarRounded'] ) || ! isset( $a['progressBarRounded'] ) ? 'dosb-progress-bar-rounded' : '',
			! empty( $a['progressBarStriped'] ) ? 'dosb-progress-bar-striped' : '',
			! empty( $a['progressBarStriped'] ) && ! empty( $a['progressBarStripedAnimated'] ) ? 'dosb-progress-bar-striped-animated' : '',
			( ! isset( $a['progressBarShowValue'] ) || ! empty( $a['progressBarShowValue'] ) ) && 'inside' === ( isset( $a['progressBarValuePosition'] ) ? $a['progressBarValuePosition'] : 'top' ) ? 'dosb-progress-bar-value-inside' : '',
		),
		'styles'  => array(
			'--dosb-progress-bar-thickness'     => ( isset( $a['progressBarThickness'] ) && is_numeric( $a['progressBarThickness'] ) ? (float) $a['progressBarThickness'] : 10 ) . 'px',
			'--dosb-progress-bar-fill-gradient' => dosb_progress_bar_css_value( isset( $a['progressBarFillGradient'] ) ? $a['progressBarFillGradient'] : '' ),
		),
	);
}

/**
 * Returns the whole block's markup.
 *
 * @param array $attributes Block attributes.
 * @return string HTML.
 */
function dosb_progress_bar_render( $attributes ) {
	$a       = $attributes;
	$value   = dosb_progress_bar_value( $a );
	$max     = dosb_progress_bar_max( $a );
	$options = dosb_progress_bar_content_options( $a );
	$format  = dosb_number_counter_number_format();
	$title   = isset( $a['progressBarTitle'] ) ? (string) $a['progressBarTitle'] : '';
	$label   = trim( preg_replace( '/\s+/', ' ', wp_strip_all_tags( $title ) ) );
	$tag     = dosb_progress_bar_title_tag( $a );
	$animate = ! isset( $a['progressBarAnimate'] ) || ! empty( $a['progressBarAnimate'] );
	$number  = number_format( $value, 0, '', $format['thousandsSep'] );

	$title_html = $options['showLabel'] && '' !== $title
		? '<' . $tag . ' class="dosb-progress-bar-title">' . wp_kses(
			$title,
			array(
				'strong' => array(),
				'b'      => array(),
				'em'     => array(),
				'i'      => array(),
			)
		) . '</' . $tag . '>'
		: '';

	$value_html = '';

	if ( ! isset( $a['progressBarShowValue'] ) || ! empty( $a['progressBarShowValue'] ) ) {
		$suffix     = isset( $a['progressBarSuffix'] ) ? (string) $a['progressBarSuffix'] : '%';
		$value_html = '<span class="dosb-progress-bar-value"><span class="dosb-progress-bar-number">' . esc_html( $number ) . '</span>'
			. ( '' !== $suffix ? '<span class="dosb-progress-bar-suffix">' . esc_html( $suffix ) . '</span>' : '' ) . '</span>';
	}

	$a11y = ' role="progressbar" aria-valuemin="0" aria-valuemax="' . esc_attr( $max ) . '" aria-valuenow="' . esc_attr( $value ) . '"'
		. ( $options['showLabel'] && '' !== $label ? ' aria-label="' . esc_attr( $label ) . '"' : '' );

	$context = array(
		'attributes' => $a,
		'title'      => $title_html,
		'value'      => $value_html,
		'a11y'       => $a11y,
		'swap'       => ! empty( $options['swap'] ),
	);

	$layout = dosb_progress_bar_line_layout( $a ) + array(
		'name' => 'line',
		'html' => dosb_progress_bar_line_track( $context ),
	);

	/**
	 * Filters the layout: `name`, `classes`, `styles` and `html`. Other code
	 * adds layouts here; without it every bar is Line.
	 *
	 * @param array $layout  Layout.
	 * @param array $context Render context.
	 */
	$layout = (array) apply_filters( 'dosb_progress_bar_layout', $layout, $context );

	// Same order as the editor's style (utils.js STYLE_ORDER), then the layout's own.
	$styles = array_merge(
		array(
			'--dosb-progress-bar-value'       => (string) dosb_progress_bar_percent( $a ),
			'--dosb-progress-bar-duration'    => $animate ? ( isset( $a['progressBarDuration'] ) && is_numeric( $a['progressBarDuration'] ) ? (float) $a['progressBarDuration'] : 1.5 ) . 's' : '',
			'--dosb-progress-bar-fill'        => dosb_progress_bar_css_value( isset( $a['progressBarFillColor'] ) ? $a['progressBarFillColor'] : '' ),
			'--dosb-progress-bar-track'       => dosb_progress_bar_css_value( isset( $a['progressBarTrackColor'] ) ? $a['progressBarTrackColor'] : '' ),
			'--dosb-progress-bar-value-color' => dosb_progress_bar_css_value( isset( $a['progressBarValueColor'] ) ? $a['progressBarValueColor'] : '' ),
			'--dosb-progress-bar-value-size'  => isset( $a['progressBarValueSize'] ) && is_numeric( $a['progressBarValueSize'] ) && '' !== $a['progressBarValueSize'] ? (float) $a['progressBarValueSize'] . 'px' : '',
		),
		isset( $layout['styles'] ) ? (array) $layout['styles'] : array()
	);

	/**
	 * Filters the wrapper's CSS variables, for every layout.
	 *
	 * @param string[] $styles     Values, keyed by variable.
	 * @param array    $attributes Block attributes.
	 */
	$styles = (array) apply_filters( 'dosb_progress_bar_styles', $styles, $a );

	$style = '';

	foreach ( $styles as $property => $css ) {
		if ( '' !== $css ) {
			$style .= $property . ':' . $css . ';';
		}
	}

	$classes = array_merge(
		array(
			'dosb-progress-bar',
			'dosb-progress-bar-' . sanitize_html_class( $layout['name'] ),
			! empty( $a['textAlign'] ) ? 'has-text-align-' . sanitize_html_class( $a['textAlign'] ) : '',
			$animate ? 'dosb-progress-bar-animate' : '',
		),
		isset( $layout['classes'] ) ? (array) $layout['classes'] : array()
	);

	$wrapper = get_block_wrapper_attributes(
		array(
			'class'               => implode( ' ', array_filter( $classes ) ),
			'style'               => $style,
			'data-wp-interactive' => 'designorbital-starter-blocks/progress-bar',
			'data-wp-context'     => wp_json_encode(
				array(
					'animate'      => $animate,
					'target'       => $value,
					'thousandsSep' => $format['thousandsSep'],
				)
			),
			'data-wp-init'        => 'callbacks.init',
		)
	);

	return '<div ' . $wrapper . '>' . $layout['html'] . '</div>';
}
