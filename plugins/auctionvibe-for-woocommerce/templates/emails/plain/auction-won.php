<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n";
echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

echo esc_html__( 'Hello,', 'auctionvibe-for-woocommerce' ) . "\n\n";
/* translators: %s: product title */
echo esc_html( sprintf( esc_html__( 'Congratulations! You have won the auction for %s.', 'auctionvibe-for-woocommerce' ), $product->get_title() ) ) . "\n\n";
/* translators: %s: winning bid amount */
echo esc_html( sprintf( esc_html__( 'Your winning bid was %s.', 'auctionvibe-for-woocommerce' ), wp_strip_all_tags( wc_price( $winning_bid_amount ) ) ) ) . "\n\n";
echo esc_html__( 'Thank you!', 'auctionvibe-for-woocommerce' ) . "\n\n";

if ( $order && is_a( $order, 'WC_Order' ) && $order->needs_payment() ) {
	echo esc_html__( 'Pay Now to finalize your order by visiting:', 'auctionvibe-for-woocommerce' ) . "\n";
	echo esc_url( $order->get_checkout_payment_url() ) . "\n\n";
} elseif ( $product ) {
	echo esc_html__( 'View your won auction at:', 'auctionvibe-for-woocommerce' ) . "\n";
	echo esc_url( $product->get_permalink() ) . "\n\n";
}

echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";
