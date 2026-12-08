<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- Variables are scoped to the template include.
/**
 * Product page extras template (Lite).
 *
 * @package WPEXT_Dealpulse
 *
 * @var string $description
 * @var string $button_label
 * @var string $button_link
 * @var bool   $has_description
 * @var bool   $has_button
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Filter the product CTA description.
 *
 * @param string $description Description.
 */
$description = apply_filters( 'wpext_dealpulse_product_cta_description', $description );

/**
 * Filter the product CTA button label.
 *
 * @param string $button_label Button label.
 */
$button_label = apply_filters( 'wpext_dealpulse_product_cta_button_label', $button_label );

/**
 * Filter the product CTA button link.
 *
 * @param string $button_link Button link.
 */
$button_link = apply_filters( 'wpext_dealpulse_product_cta_button_link', $button_link );
?>
<div class="wpext-dealpulse-product-cta">
	<?php if ( $has_description ) : ?>
		<div class="wpext-dealpulse-product-cta__text">
			<?php echo wp_kses_post( $description ); ?>
		</div>
	<?php endif; ?>
	<?php if ( $has_button ) : ?>
		<p class="wpext-dealpulse-product-cta__button-wrap">
			<a class="button wpext-dealpulse-product-cta__button" href="<?php echo esc_url( $button_link ); ?>">
				<?php echo esc_html( $button_label ); ?>
			</a>
		</p>
	<?php endif; ?>
</div>
