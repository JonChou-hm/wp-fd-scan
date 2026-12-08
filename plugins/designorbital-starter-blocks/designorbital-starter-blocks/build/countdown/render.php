<?php
/**
 * Front-end output of the Countdown Timer block. The starting values come
 * from the block's Interactivity API context, so the countdown reads
 * correctly before its script runs.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array  $attributes Block attributes.
 * @var string $content    Inner blocks, shown when time runs out.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dosb_end = dosb_countdown_end( $attributes );

if ( null === $dosb_end ) {
	return;
}

if ( $dosb_end <= time() && 'hide' === dosb_countdown_expiry( $attributes ) ) {
	return;
}

$dosb_units     = dosb_countdown_visible_units( $attributes );
$dosb_labels    = dosb_countdown_default_labels();
$dosb_custom    = isset( $attributes['labels'] ) && is_array( $attributes['labels'] ) ? $attributes['labels'] : array();
$dosb_separator = isset( $attributes['separator'] ) ? (string) $attributes['separator'] : '';
$dosb_is_text   = isset( $attributes['expiry'] ) && 'message' === $attributes['expiry'];
$dosb_message   = $dosb_is_text && isset( $attributes['expiredMessage'] ) ? trim( (string) $attributes['expiredMessage'] ) : '';
// The message choice shows the message; any other choice that shows something shows the inner blocks.
$dosb_blocks = $dosb_is_text ? '' : trim( $content );

$dosb_wrapper = dosb_countdown_wrapper_attributes( $attributes );

$dosb_wrapper['data-wp-interactive']  = 'designorbital-starter-blocks/countdown';
$dosb_wrapper['data-wp-context']      = (string) wp_json_encode( dosb_countdown_context( $attributes, $dosb_end, $dosb_units ) );
$dosb_wrapper['data-wp-init']         = 'callbacks.start';
$dosb_wrapper['data-wp-bind--hidden'] = 'context.hidden';
?>
<div <?php echo get_block_wrapper_attributes( $dosb_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<div class="dosb-countdown__units" role="timer" data-wp-bind--hidden="context.showAfter">
		<?php foreach ( $dosb_units as $dosb_index => $dosb_unit ) : ?>
			<?php if ( $dosb_index > 0 && '' !== $dosb_separator ) : ?>
				<span class="dosb-countdown__separator" aria-hidden="true"><?php echo esc_html( $dosb_separator ); ?></span>
			<?php endif; ?>
			<div class="dosb-countdown__unit" data-unit="<?php echo esc_attr( $dosb_unit ); ?>">
				<span class="dosb-countdown__number" data-wp-text="<?php echo esc_attr( 'context.text.' . $dosb_unit ); ?>"></span>
				<?php if ( ! empty( $attributes['showLabels'] ) ) : ?>
					<span class="dosb-countdown__label"><?php echo esc_html( ! empty( $dosb_custom[ $dosb_unit ] ) && is_string( $dosb_custom[ $dosb_unit ] ) ? $dosb_custom[ $dosb_unit ] : $dosb_labels[ $dosb_unit ] ); ?></span>
				<?php endif; ?>
			</div>
		<?php endforeach; ?>
	</div>
	<?php if ( '' !== $dosb_message || '' !== $dosb_blocks ) : ?>
		<div class="dosb-countdown__after" data-wp-bind--hidden="!context.showAfter">
			<?php if ( '' !== $dosb_message ) : ?>
				<p class="dosb-countdown__message"><?php echo nl2br( esc_html( $dosb_message ) ); ?></p>
			<?php endif; ?>
			<?php echo $dosb_blocks; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered inner blocks. ?>
		</div>
	<?php endif; ?>
</div>
