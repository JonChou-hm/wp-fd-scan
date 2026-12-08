<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
?>


<?php
$academy_product = wc_get_product( $product_id );
if ( $force_login_before_enroll && ! is_user_logged_in() ) : ?>

	<button type="button" class="academy-btn academy-btn--bg-purple academy-btn-popup-login">
		<span class="academy-icon academy-icon--cart" aria-hidden="true"></span>
		<?php echo 'layout_two' !== $card_style ? esc_html__( 'Add to cart', 'academy' ) : ''; ?>
	</button>

<?php elseif ( Academy\Helper::is_product_in_cart( $product_id ) ) : ?>
	<a class="academy-btn academy-btn--preset-purple" href="<?php echo esc_url( wc_get_cart_url() ); ?>">
		<?php esc_html_e( 'View Cart', 'academy' ); ?>
	</a>
<?php elseif ( $academy_product && $academy_product->is_purchasable() ) : ?>
	<a href="<?php echo esc_url( $academy_product->add_to_cart_url() ); ?>"
		data-quantity="1"
		class="academy-btn academy-btn--preset-purple add_to_cart_button ajax_add_to_cart product_type_simple"
		data-product_id="<?php echo esc_attr( $academy_product->get_id() ); ?>"
		data-product_sku="<?php echo esc_attr( $academy_product->get_sku() ); ?>">
		<span class="academy-icon academy-icon--cart" aria-hidden="true"></span>
		<?php echo 'layout_two' !== $card_style ? esc_html( $academy_product->add_to_cart_text() ) : ''; ?>
	</a>
<?php endif; ?>
