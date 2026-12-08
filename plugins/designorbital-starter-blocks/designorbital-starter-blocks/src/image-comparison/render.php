<?php
/**
 * Front-end output of the Image Comparison block. Both images are in the
 * page, so the comparison reads without JavaScript; a range input moves the
 * divider by keyboard and for screen readers.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array $attributes Block attributes.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dosb_size   = isset( $attributes['sizeSlug'] ) ? (string) $attributes['sizeSlug'] : 'large';
$dosb_before = dosb_image_comparison_image( isset( $attributes['beforeId'] ) ? (int) $attributes['beforeId'] : 0, isset( $attributes['beforeUrl'] ) ? (string) $attributes['beforeUrl'] : '', isset( $attributes['beforeAlt'] ) ? (string) $attributes['beforeAlt'] : '', $dosb_size, 'dosb-image-comparison__image dosb-image-comparison__before' );
$dosb_after  = dosb_image_comparison_image( isset( $attributes['afterId'] ) ? (int) $attributes['afterId'] : 0, isset( $attributes['afterUrl'] ) ? (string) $attributes['afterUrl'] : '', isset( $attributes['afterAlt'] ) ? (string) $attributes['afterAlt'] : '', $dosb_size, 'dosb-image-comparison__image dosb-image-comparison__after' );

// A comparison needs both images.
if ( '' === $dosb_before || '' === $dosb_after ) {
	return;
}

$dosb_context = dosb_image_comparison_context( $attributes );
$dosb_labels  = dosb_image_comparison_labels( $attributes );
$dosb_wrapper = dosb_image_comparison_wrapper_attributes( $attributes );

$dosb_wrapper['data-wp-interactive']        = 'designorbital-starter-blocks/image-comparison';
$dosb_wrapper['data-wp-context']            = (string) wp_json_encode( $dosb_context );
$dosb_wrapper['data-wp-class--is-vertical'] = 'context.vertical';
?>
<figure <?php echo get_block_wrapper_attributes( $dosb_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<div
		class="dosb-image-comparison__frame"
		data-wp-style----dosb-image-comparison-position="context.offset"
		data-wp-on--pointerdown="actions.press"
		data-wp-on--pointermove="actions.drag"
		data-wp-on--pointerup="actions.release"
		data-wp-on--pointercancel="actions.release"
	>
		<?php echo $dosb_after; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in dosb_image_comparison_image(). ?>
		<?php echo $dosb_before; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped in dosb_image_comparison_image(). ?>
		<?php if ( ! empty( $attributes['showLabels'] ) ) : ?>
			<span class="dosb-image-comparison__label dosb-image-comparison__label--before" aria-hidden="true"><?php echo esc_html( $dosb_labels['before'] ); ?></span>
			<span class="dosb-image-comparison__label dosb-image-comparison__label--after" aria-hidden="true"><?php echo esc_html( $dosb_labels['after'] ); ?></span>
		<?php endif; ?>
		<input
			type="range"
			class="dosb-image-comparison__range"
			min="0"
			max="100"
			step="1"
			value="<?php echo esc_attr( $dosb_context['position'] ); ?>"
			aria-label="<?php echo esc_attr( sprintf( /* translators: 1: label of the first image, 2: label of the second image. */ __( 'Divider between %1$s and %2$s', 'designorbital-starter-blocks' ), $dosb_labels['before'], $dosb_labels['after'] ) ); ?>"
			data-wp-bind--value="context.position"
			data-wp-on--input="actions.slide"
		/>
		<span class="dosb-image-comparison__handle" aria-hidden="true">
			<span class="dosb-image-comparison__knob">
				<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" focusable="false"><path d="M9 7l-5 5 5 5M15 7l5 5-5 5" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>
			</span>
		</span>
		<?php echo dosb_image_comparison_extra_html( $dosb_context, $attributes ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by its filters. ?>
	</div>
</figure>
