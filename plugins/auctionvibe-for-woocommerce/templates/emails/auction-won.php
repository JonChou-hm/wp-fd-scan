<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
?>
<p><?php printf( esc_html__( 'Hello,', 'auctionvibe-for-woocommerce' ) ); ?></p>
<p>
<?php
	/* translators: %s: product title */
	echo wp_kses_post( sprintf( esc_html__( 'Congratulations! You have won the auction for %s.', 'auctionvibe-for-woocommerce' ), '<strong>' . $product->get_title() . '</strong>' ) );
?>
</p>
<p>
<?php
	/* translators: %s: winning bid amount */
	echo wp_kses_post( sprintf( esc_html__( 'Your winning bid was %s.', 'auctionvibe-for-woocommerce' ), '<strong>' . wc_price( $winning_bid_amount ) . '</strong>' ) );
?>
</p>
<p>
<?php if ( $order && is_a( $order, 'WC_Order' ) && $order->needs_payment() ) : ?>
	<a href="<?php echo esc_url( $order->get_checkout_payment_url() ); ?>" style="padding: 15px 30px; background-color: #5cb85c; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px;">
	<?php esc_html_e( 'Pay Now', 'auctionvibe-for-woocommerce' ); ?>
	</a>
<?php elseif ( $product ) : ?>
	<a href="<?php echo esc_url( $product->get_permalink() ); ?>" style="padding: 15px 30px; background-color: #1e40af; color: #fff; text-decoration: none; border-radius: 4px; font-weight: bold; font-size: 16px;">
	<?php esc_html_e( 'View Auction', 'auctionvibe-for-woocommerce' ); ?>
	</a>
<?php endif; ?>
</p>
<p><?php esc_html_e( 'Please complete your payment to finalize the order.', 'auctionvibe-for-woocommerce' ); ?></p>
<p><?php esc_html_e( 'Thank you!', 'auctionvibe-for-woocommerce' ); ?></p>
<?php
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
