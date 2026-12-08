<?php
/**
 * Gift card add-to-cart template.
 * Renders the full purchase form + add-to-cart button for gift card products.
 *
 * Variables available:
 * @var WC_Product $product      Product object
 * @var array      $amounts      Available denominations
 * @var bool       $allow_custom Whether custom amounts are allowed
 * @var string     $custom_min   Minimum custom amount
 * @var string     $custom_max   Maximum custom amount
 *
 * @package WPC_Gift_Cards
 */

defined( 'ABSPATH' ) || exit;

if ( ! $product->is_purchasable() ) {
	return;
}
?>
<form class="cart wpcgc-add-to-cart-form" method="post" enctype="multipart/form-data">

	<?php
	/**
	 * Hook: woocommerce_before_add_to_cart_button.
	 */
	do_action( 'woocommerce_before_add_to_cart_button' );
	?>

	<?php include WPCGC_DIR . 'templates/single-product/gift-card-form.php'; ?>

	<button type="submit" name="add-to-cart" value="<?php echo esc_attr( $product->get_id() ); ?>"
	        class="single_add_to_cart_button button alt wpcgc-add-to-cart-btn wpcgc-btn-disabled" disabled>
		<?php echo esc_html( $product->single_add_to_cart_text() ); ?>
	</button>

	<?php
	/**
	 * Hook: woocommerce_after_add_to_cart_button.
	 */
	do_action( 'woocommerce_after_add_to_cart_button' );
	?>

</form>
