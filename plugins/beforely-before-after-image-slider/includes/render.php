<?php
/**
 * Server-side markup for the slider block.
 *
 * @package Beforely
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Turns raw settings into a clean, validated set.
 *
 * @param array $raw Settings using the block attribute names.
 * @return array
 */
function beforely_normalize( $raw ) {
	$defaults = array(
		'beforeId'      => 0,
		'beforeUrl'     => '',
		'beforeAlt'     => '',
		'afterId'       => 0,
		'afterUrl'      => '',
		'afterAlt'      => '',
		'beforeLabel'   => '',
		'afterLabel'    => '',
		'orientation'   => 'horizontal',
		'startPosition' => 50,
		'moveOn'        => 'drag',
		'showLabels'    => 'always',
		'handleColor'   => '#ffffff',
		'animate'       => false,
		'borderRadius'  => 0,
		'caption'       => '',
	);
	$raw = wp_parse_args( (array) $raw, $defaults );

	$start        = is_numeric( $raw['startPosition'] ) ? (float) $raw['startPosition'] : 50.0;
	$color        = sanitize_hex_color( (string) $raw['handleColor'] );
	$before_label = sanitize_text_field( (string) $raw['beforeLabel'] );
	$after_label  = sanitize_text_field( (string) $raw['afterLabel'] );

	return array(
		'before_id'    => absint( $raw['beforeId'] ),
		'before_url'   => esc_url_raw( (string) $raw['beforeUrl'] ),
		'before_alt'   => sanitize_text_field( (string) $raw['beforeAlt'] ),
		'after_id'     => absint( $raw['afterId'] ),
		'after_url'    => esc_url_raw( (string) $raw['afterUrl'] ),
		'after_alt'    => sanitize_text_field( (string) $raw['afterAlt'] ),
		'before_label' => '' !== $before_label ? $before_label : __( 'Before', 'beforely-before-after-image-slider' ),
		'after_label'  => '' !== $after_label ? $after_label : __( 'After', 'beforely-before-after-image-slider' ),
		'orientation'  => 'vertical' === $raw['orientation'] ? 'vertical' : 'horizontal',
		'start'        => round( min( 100.0, max( 0.0, $start ) ), 1 ),
		'move_on'      => 'hover' === $raw['moveOn'] ? 'hover' : 'drag',
		'labels'       => in_array( $raw['showLabels'], array( 'always', 'hover', 'none' ), true ) ? $raw['showLabels'] : 'always',
		'color'        => $color ? $color : '#ffffff',
		'animate'      => rest_sanitize_boolean( $raw['animate'] ),
		'radius'       => min( 60, max( 0, (int) $raw['borderRadius'] ) ),
		'caption'      => wp_kses_post( (string) $raw['caption'] ),
	);
}

/**
 * Returns the <img> for one side, from a media library ID or a URL.
 *
 * @param int    $id    Attachment ID.
 * @param string $url   Image URL, used when there is no attachment.
 * @param string $alt   Alternative text. Empty keeps the media library text.
 * @param string $which "before" or "after".
 * @return string
 */
function beforely_image_html( $id, $url, $alt, $which ) {
	$class = 'beforely__img beforely__img--' . $which;

	if ( $id > 0 && wp_attachment_is_image( $id ) ) {
		$attr = array(
			'class'     => $class,
			'decoding'  => 'async',
			'draggable' => 'false',
		);
		if ( '' !== $alt ) {
			$attr['alt'] = $alt;
		}
		return wp_get_attachment_image( $id, 'full', false, $attr );
	}

	if ( '' !== $url ) {
		return sprintf(
			'<img class="%1$s" src="%2$s" alt="%3$s" loading="lazy" decoding="async" draggable="false" />',
			esc_attr( $class ),
			esc_url( $url ),
			esc_attr( $alt )
		);
	}

	return '';
}

/**
 * Builds the slider markup.
 *
 * @param array  $args               Output of beforely_normalize().
 * @param string $wrapper_attributes Already escaped attributes for the <figure>.
 * @return string Empty when either image is missing.
 */
function beforely_markup( $args, $wrapper_attributes ) {
	$before = beforely_image_html( $args['before_id'], $args['before_url'], $args['before_alt'], 'before' );
	$after  = beforely_image_html( $args['after_id'], $args['after_url'], $args['after_alt'], 'after' );
	if ( '' === $before || '' === $after ) {
		return '';
	}

	$classes = array(
		'beforely',
		'beforely--' . $args['orientation'],
		'beforely--labels-' . $args['labels'],
	);
	$style   = sprintf(
		'--beforely-pos:%1$s%%;--beforely-color:%2$s;--beforely-radius:%3$dpx',
		$args['start'],
		$args['color'],
		$args['radius']
	);

	$html  = '<figure ' . $wrapper_attributes . '>';
	$html .= sprintf(
		'<div class="%1$s" data-start="%2$s" data-mode="%3$s" data-animate="%4$s" style="%5$s">',
		esc_attr( implode( ' ', $classes ) ),
		esc_attr( $args['start'] ),
		esc_attr( $args['move_on'] ),
		$args['animate'] ? '1' : '0',
		esc_attr( $style )
	);
	$html .= $before . $after;
	if ( 'none' !== $args['labels'] ) {
		$html .= '<span class="beforely__label beforely__label--before" aria-hidden="true">' . esc_html( $args['before_label'] ) . '</span>';
		$html .= '<span class="beforely__label beforely__label--after" aria-hidden="true">' . esc_html( $args['after_label'] ) . '</span>';
	}
	$html .= sprintf(
		'<div class="beforely__handle" role="slider" tabindex="0" aria-label="%1$s" aria-orientation="%2$s" aria-valuemin="0" aria-valuemax="100" aria-valuenow="%3$d">',
		esc_attr__( 'Before and after comparison', 'beforely-before-after-image-slider' ),
		esc_attr( $args['orientation'] ),
		(int) round( $args['start'] )
	);
	$html .= '<span class="beforely__knob" aria-hidden="true"><svg class="beforely__icon" viewBox="0 0 24 24" focusable="false"><path d="M9 6.5 3.5 12 9 17.5zM15 6.5l5.5 5.5-5.5 5.5z"/></svg></span>';
	$html .= '</div></div>';
	if ( '' !== $args['caption'] ) {
		$html .= '<figcaption class="beforely-caption">' . $args['caption'] . '</figcaption>';
	}
	$html .= '</figure>';

	return $html;
}

/**
 * Render callback for the "beforely/slider" block.
 *
 * @param array $attributes Block attributes.
 * @return string
 */
function beforely_render_block( $attributes ) {
	$args = beforely_normalize( $attributes );
	return beforely_markup( $args, get_block_wrapper_attributes( array( 'class' => 'beforely-figure' ) ) );
}

