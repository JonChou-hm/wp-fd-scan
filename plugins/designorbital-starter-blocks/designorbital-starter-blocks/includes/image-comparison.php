<?php
/**
 * The Image Comparison block's server side: its images, labels and the
 * Interactivity API context its front end reads. Other code can change the
 * context, the wrapper attributes and add HTML inside the frame through the
 * filters below.
 *
 * @package DesignOrbitalStarterBlocks
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Returns one image of the comparison. A Media Library image prints with
 * WordPress's own srcset, sizes and lazy loading; a plain URL (as in
 * patterns) prints as it is.
 *
 * @param int    $id    Attachment ID, or 0.
 * @param string $url   Image URL, used without an attachment.
 * @param string $alt   Alternative text; empty uses the attachment's own.
 * @param string $size  Image size.
 * @param string $class_name Class name.
 * @return string HTML, or an empty string without an image.
 */
function dosb_image_comparison_image( $id, $url, $alt, $size, $class_name ) {
	$attributes = array(
		'class'    => $class_name,
		'decoding' => 'async',
	);

	if ( '' !== $alt ) {
		$attributes['alt'] = $alt;
	}

	if ( $id && wp_attachment_is_image( $id ) ) {
		return (string) wp_get_attachment_image( $id, $size, false, $attributes );
	}

	if ( '' === $url ) {
		return '';
	}

	return sprintf(
		'<img class="%1$s" src="%2$s" alt="%3$s" loading="lazy" decoding="async" />',
		esc_attr( $class_name ),
		esc_url( $url ),
		esc_attr( $alt )
	);
}

/**
 * Returns the labels of the two images.
 *
 * @param array $attributes Block attributes.
 * @return string[] `before` and `after`.
 */
function dosb_image_comparison_labels( $attributes ) {
	$before = isset( $attributes['beforeLabel'] ) ? trim( (string) $attributes['beforeLabel'] ) : '';
	$after  = isset( $attributes['afterLabel'] ) ? trim( (string) $attributes['afterLabel'] ) : '';

	return array(
		'before' => '' !== $before ? $before : __( 'Before', 'designorbital-starter-blocks' ),
		'after'  => '' !== $after ? $after : __( 'After', 'designorbital-starter-blocks' ),
	);
}

/**
 * Returns the Interactivity API context of a comparison.
 *
 * @param array $attributes Block attributes.
 * @return array Context.
 */
function dosb_image_comparison_context( $attributes ) {
	$position = isset( $attributes['position'] ) && is_numeric( $attributes['position'] ) ? min( 100, max( 0, round( (float) $attributes['position'], 1 ) ) ) : 50;

	$context = array(
		'position' => $position,
		'offset'   => $position . '%',
		'vertical' => isset( $attributes['direction'] ) && 'vertical' === $attributes['direction'],
		'dragging' => false,
	);

	/**
	 * Filters the Interactivity API context of a comparison.
	 *
	 * @param array $context    Context.
	 * @param array $attributes Block attributes.
	 */
	return (array) apply_filters( 'dosb_image_comparison_context', $context, $attributes );
}

/**
 * Returns the wrapper attributes of a comparison.
 *
 * @param array $attributes Block attributes.
 * @return string[] HTML attributes.
 */
function dosb_image_comparison_wrapper_attributes( $attributes ) {
	/**
	 * Filters the wrapper attributes of a comparison.
	 *
	 * @param string[] $wrapper    HTML attributes.
	 * @param array    $attributes Block attributes.
	 */
	return (array) apply_filters( 'dosb_image_comparison_wrapper_attributes', array( 'class' => 'dosb-image-comparison' ), $attributes );
}

/**
 * Returns extra HTML inside the frame, after the handle. Empty by default.
 *
 * @param array $context    Context.
 * @param array $attributes Block attributes.
 * @return string HTML.
 */
function dosb_image_comparison_extra_html( $context, $attributes ) {
	/**
	 * Filters extra HTML inside a comparison's frame.
	 *
	 * @param string $html       HTML.
	 * @param array  $context    Context.
	 * @param array  $attributes Block attributes.
	 */
	return (string) apply_filters( 'dosb_image_comparison_extra_html', '', $context, $attributes );
}
