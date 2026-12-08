<?php
/**
 * Rendered instead of the theme's normal single-product template when
 * Quickout Checkout is enabled for this product — same Buy Box + Checkout
 * Form as a funnel Landing step, just living at the product's own URL
 * instead of a separate step page. Keeps the theme's header/footer (unlike
 * the Instant Checkout canvas template) so the product page still looks
 * like the rest of the site.
 */
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

get_header( 'shop' );

$quickout_product_id = get_queried_object_id();
$quickout_funnel_id   = Quickout_Product_Checkout::get_active_funnel_id_for_current_product();
$quickout_step_id     = $quickout_funnel_id ? Quickout_Product_Checkout::get_landing_step_id( $quickout_funnel_id ) : 0;
?>
<div class="container quickout-product-page">
	<?php if ( $quickout_step_id ) : ?>
		<?php echo Quickout_BuyBox_Renderer::render( $quickout_step_id, get_the_title( $quickout_product_id ) ); ?>
		<?php echo Quickout_Checkout_Renderer::render(); ?>
	<?php else : ?>
		<p><?php esc_html_e( 'Checkout is unavailable right now.', 'quickout' ); ?></p>
	<?php endif; ?>
</div>
<?php
get_footer( 'shop' );
