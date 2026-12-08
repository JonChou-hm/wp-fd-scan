<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n";
echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

echo esc_html__( 'Hello,', 'auctionvibe-for-woocommerce' ) . "\n\n";
/* translators: %s: product title */
echo esc_html( sprintf( esc_html__( 'You have been outbid on the auction for %s.', 'auctionvibe-for-woocommerce' ), $product->get_title() ) ) . "\n\n";
/* translators: %s: bid amount */
echo esc_html( sprintf( esc_html__( 'The new high bid is %s.', 'auctionvibe-for-woocommerce' ), wp_strip_all_tags( wc_price( $new_bid_amount ) ) ) ) . "\n\n";
echo esc_html__( 'Place a Higher Bid by visiting:', 'auctionvibe-for-woocommerce' ) . "\n" . esc_url( $product->get_permalink() ) . "\n\n";
echo esc_html__( 'Thank you for participating!', 'auctionvibe-for-woocommerce' ) . "\n\n";

echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";
