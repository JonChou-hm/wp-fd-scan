<?php
/**
 * Front end of the Rotating Badge block: the ring of text, the block in the
 * middle and an optional link over the whole badge.
 *
 * @package DesignOrbitalStarterBlocks
 *
 * @var array    $attributes Block attributes.
 * @var string   $content    Rendered inner block (the centre).
 * @var WP_Block $block      Block instance.
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$dosb_number = static function ( $name, $fallback, $min, $max ) use ( $attributes ) {
	$value = $attributes[ $name ] ?? $fallback;

	return is_numeric( $value ) ? max( $min, min( $max, (int) $value ) ) : $fallback;
};

// Translated pattern text may hold entities (&#039;): decoded once, escaped on output.
$dosb_text      = trim( html_entity_decode( (string) ( $attributes['text'] ?? '' ), ENT_QUOTES, 'UTF-8' ) );
$dosb_sizes     = dosb_rotating_badge_sizes( $attributes['size'] ?? null, 200, 40 );
$dosb_centers   = dosb_rotating_badge_sizes( $attributes['centerSize'] ?? null, 100, 0 );
$dosb_text_size = $dosb_number( 'textSize', 16, 6, 120 );
$dosb_ring      = array(
	'id'         => wp_unique_id( 'dosb-rotating-badge-' ),
	'text'       => $dosb_text,
	'separator'  => (string) ( $attributes['separator'] ?? '' ),
	'repeat'     => $dosb_number( 'repeat', 2, 1, 12 ),
	'view'       => $dosb_sizes['base'],
	'text_size'  => $dosb_text_size,
	'start'      => $dosb_number( 'startAngle', 0, 0, 359 ),
	'inset'      => $dosb_number( 'ringInset', 0, 0, 200 ),
	'fit'        => ! isset( $attributes['fitText'] ) || ! empty( $attributes['fitText'] ),
	'attributes' => $attributes,
);

/**
 * Filters the rings drawn around the centre.
 *
 * @param string[] $rings      Ring markup.
 * @param array    $ring       Settings of the main ring.
 * @param array    $attributes Block attributes.
 */
$dosb_rings = '' === $dosb_text ? array() : (array) apply_filters( 'dosb_rotating_badge_rings', array( dosb_rotating_badge_ring_svg( $dosb_ring ) ), $dosb_ring, $attributes );

$dosb_styles = array( '--dosb-rb-speed:' . $dosb_number( 'speed', 15, 2, 120 ) . 's' );

foreach ( $dosb_sizes as $dosb_screen => $dosb_value ) {
	$dosb_styles[] = '--dosb-rb-size-' . $dosb_screen . ':' . $dosb_value . 'px';
}

foreach ( $dosb_centers as $dosb_screen => $dosb_value ) {
	$dosb_styles[] = '--dosb-rb-center-' . $dosb_screen . ':' . $dosb_value . 'px';
}

$dosb_wrapper = array(
	'class' => implode(
		' ',
		array_filter(
			array(
				isset( $attributes['spin'] ) && ! $attributes['spin'] ? 'dosb-rotating-badge--still' : '',
				'counterclockwise' === ( $attributes['direction'] ?? '' ) ? 'dosb-rotating-badge--reverse' : '',
				! empty( $attributes['pauseOnHover'] ) ? 'dosb-rotating-badge--pause-hover' : '',
			)
		)
	),
	'style' => implode( ';', $dosb_styles ) . ';',
);

/**
 * Filters the badge's wrapper classes and styles.
 *
 * @param array $wrapper    `class` and `style`.
 * @param array $attributes Block attributes.
 */
$dosb_wrapper = (array) apply_filters( 'dosb_rotating_badge_wrapper', $dosb_wrapper, $attributes );

$dosb_url = isset( $attributes['url'] ) ? esc_url( $attributes['url'] ) : '';
$dosb_rel = trim( (string) ( $attributes['rel'] ?? '' ) );

if ( '_blank' === ( $attributes['linkTarget'] ?? '' ) ) {
	$dosb_rel = trim( $dosb_rel . ' noopener' );
}

// The centre's own circle, when it has a background.
$dosb_center_styles = array();

foreach ( array(
	'centerBackground' => 'background',
	'centerColor'      => 'color',
) as $dosb_name => $dosb_property ) {
	$dosb_color = isset( $attributes[ $dosb_name ] ) ? dosb_rotating_badge_color( $attributes[ $dosb_name ] ) : '';

	if ( '' !== $dosb_color ) {
		$dosb_center_styles[] = $dosb_property . ':' . $dosb_color;
	}
}

$dosb_center_class = 'dosb-rotating-badge__center' . ( ! empty( $attributes['centerBackground'] ) ? ' dosb-rotating-badge__center--filled' : '' );

dosb_rotating_badge_output_css();
?>
<div <?php echo get_block_wrapper_attributes( $dosb_wrapper ); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by get_block_wrapper_attributes(). ?>>
	<?php if ( $dosb_rings ) : ?>
		<span class="dosb-rotating-badge__rings">
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- SVG built from escaped parts.
			echo implode( '', $dosb_rings );
			?>
		</span>
	<?php endif; ?>

	<?php if ( '' !== trim( $content ) ) : ?>
		<div class="<?php echo esc_attr( $dosb_center_class ); ?>"<?php echo $dosb_center_styles ? ' style="' . esc_attr( implode( ';', $dosb_center_styles ) ) . '"' : ''; ?>>
			<?php
			// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Rendered inner block.
			echo $content;
			?>
		</div>
	<?php endif; ?>

	<?php if ( '' !== $dosb_url ) : ?>
		<a class="dosb-rotating-badge__link" href="<?php echo $dosb_url; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by esc_url(). ?>"<?php echo '_blank' === ( $attributes['linkTarget'] ?? '' ) ? ' target="_blank"' : ''; ?><?php echo '' !== $dosb_rel ? ' rel="' . esc_attr( $dosb_rel ) . '"' : ''; ?>><span class="dosb-rotating-badge__sr"><?php echo esc_html( '' !== $dosb_text ? $dosb_text : __( 'Open link', 'designorbital-starter-blocks' ) ); ?></span></a>
	<?php elseif ( '' !== $dosb_text ) : ?>
		<span class="dosb-rotating-badge__sr"><?php echo esc_html( $dosb_text ); ?></span>
	<?php endif; ?>
</div>
