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
	echo wp_kses_post( sprintf( esc_html__( 'You have been outbid on the auction for %s.', 'auctionvibe-for-woocommerce' ), '<strong>' . $product->get_title() . '</strong>' ) );
?>
</p>
<p>
<?php
	/* translators: %s: bid amount */
	echo wp_kses_post( sprintf( esc_html__( 'The new high bid is %s.', 'auctionvibe-for-woocommerce' ), '<strong>' . wc_price( $new_bid_amount ) . '</strong>' ) );
?>
</p>
<p>
	<a href="<?php echo esc_url( $product->get_permalink() ); ?>" style="padding: 10px 20px; background-color: #d9534f; color: #fff; text-decoration: none; border-radius: 4px;">
		<?php esc_html_e( 'Place a Higher Bid', 'auctionvibe-for-woocommerce' ); ?>
	</a>
</p>
<p><?php esc_html_e( 'Thank you for participating!', 'auctionvibe-for-woocommerce' ); ?></p>
<?php
do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
