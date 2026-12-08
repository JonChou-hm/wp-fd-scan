<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * @var array $attributes
 */
$next_url = Quickout_Step_Router::get_next_step_url( get_the_ID() );

if ( ! $next_url ) {
	if ( current_user_can( 'edit_posts' ) ) {
		echo '<p style="color:#b32d2e;">' . esc_html__( 'Quickout: this page isn\'t assigned to a funnel step with a "next" page yet.', 'quickout' ) . '</p>';
	}
	return;
}

$product_id = isset( $attributes['productId'] ) ? absint( $attributes['productId'] ) : 0;
if ( $product_id ) {
	$next_url = add_query_arg( 'add-to-cart', $product_id, $next_url );
}

$text = isset( $attributes['buttonText'] ) && '' !== $attributes['buttonText']
	? $attributes['buttonText']
	: __( 'Continue', 'quickout' );
?>
<a class="quickout-next-step-btn wp-block-button__link" href="<?php echo esc_url( $next_url ); ?>">
	<?php echo esc_html( $text ); ?>
</a>
