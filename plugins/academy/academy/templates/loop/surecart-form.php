<?php
// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- template/local variables use conventional names (course_id, lesson_id, etc.) for override compatibility

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( $is_enabled_academy_login && ! is_user_logged_in() ) : ?>
	<button type="button" class="academy-btn academy-btn--bg-purple academy-btn-popup-login">
		<span class="academy-icon academy-icon--cart" aria-hidden="true"></span>
		<?php
		if ( 'layout_two' !== $card_style ) {
			esc_html_e( 'Add to cart', 'academy' );
		}
		?>
	</button>
<?php else :
	$academy_number_of_price = count( $prices );
	$academy_cart_icon = '<span class="academy-icon academy-icon--cart" aria-hidden="true"></span>';
	$academy_course_status = $academy_number_of_price > 1 ? __( 'Enroll Now', 'academy' ) : __( 'Add to cart', 'academy' );
	$academy_product_link = esc_url( $course_permalink );

	if ( 1 === $academy_number_of_price ) {
		$academy_price = reset( $prices );
		$academy_checkout_url = \SureCart::pages()->url( 'checkout' );
		$academy_product_link = esc_url( add_query_arg(
			[
				'line_items' => [
					[
						'price_id' => $academy_price->id,
						'quantity' => 1
					]
				]
			],
			$academy_checkout_url
		));
	}
	?>
	<div class="academy-widget-enroll__add-to-cart academy-widget-enroll__add-to-cart--surecart">
		<a class="academy-btn academy-btn--bg-purple" href="<?php echo esc_url( $academy_product_link ); ?>">
			<?php
			if ( 1 === $academy_number_of_price ) {
				echo wp_kses_post( $academy_cart_icon );
			}

			if ( 'layout_two' !== $card_style || $academy_number_of_price > 1 ) {
				echo esc_html( $academy_course_status );
			}
			?>
		</a>
	</div>
<?php endif; ?>
