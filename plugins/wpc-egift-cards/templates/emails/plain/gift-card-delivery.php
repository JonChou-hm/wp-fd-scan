<?php
/**
 * Gift card delivery email (Plain text).
 *
 * @var object   $card          Card object from DB
 * @var WC_Email $email         Email instance
 * @var string   $email_heading Email heading
 * @var bool     $sent_to_admin Whether this is sent to admin
 * @var bool     $plain_text    Whether this is plain text
 *
 * @package WPC_Gift_Cards
 */

defined( 'ABSPATH' ) || exit;

echo "════════════════════════════════════════════════════════════════\n\n";
echo esc_html( wp_strip_all_tags( $email_heading ) ) . "\n\n";
echo "════════════════════════════════════════════════════════════════\n\n";

if ( $card->sender_name ) {
	printf(
		/* translators: %s: sender name */
		esc_html__( 'From: %s', 'wpc-egift-cards' ),
		esc_html( $card->sender_name )
	);
	echo "\n\n";
}

printf(
	/* translators: %s: formatted balance */
	esc_html__( 'Card Value: %s', 'wpc-egift-cards' ),
	esc_html( wp_strip_all_tags( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) ) )
);
echo "\n\n";

if ( ! empty( $card->personal_message ) ) {
	echo esc_html__( 'Message:', 'wpc-egift-cards' ) . "\n";
	echo '"' . esc_html( $card->personal_message ) . '"' . "\n\n";
}

echo "────────────────────────────────────────\n";
printf(
	/* translators: %s: gift card code */
	esc_html__( 'Your Gift Card Code: %s', 'wpc-egift-cards' ),
	esc_html( Wpcgc_Card_Manager::format_code( $card->code ) )
);
echo "\n";
echo "────────────────────────────────────────\n\n";

if ( $card->expires_at ) {
	printf(
		/* translators: %s: expiration date */
		esc_html__( 'Expires: %s', 'wpc-egift-cards' ),
		esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) )
	);
	echo "\n\n";
}

printf(
	/* translators: %s: shop URL */
	esc_html__( 'Start shopping: %s', 'wpc-egift-cards' ),
	esc_url_raw( wc_get_page_permalink( 'shop' ) )
);
echo "\n\n";

echo "════════════════════════════════════════════════════════════════\n";
echo esc_html( get_bloginfo( 'name' ) ) . "\n";

echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
