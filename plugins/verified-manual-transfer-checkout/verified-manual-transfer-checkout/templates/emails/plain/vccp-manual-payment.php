<?php
/**
 * VERIFIED manual payments (Zelle / Cash App) — plain-text email.
 *
 * Override by copying to yourtheme/woocommerce/emails/plain/vccp-manual-payment.php.
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var string   $intro
 * @var string   $kind
 * @var array    $ctx
 * @var bool     $sent_to_admin
 * @var WC_Email $email
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 * @version 1.57.0
 */

defined( 'ABSPATH' ) || exit;

$vvzc_is_admin_kind = in_array( $kind, array( 'admin_new', 'admin_reported' ), true );
$vvzc_line          = "\n" . str_repeat( '=', 50 ) . "\n";

echo wp_kses( $vvzc_line . wp_strip_all_tags( $email_heading ) . $vvzc_line . "\n", array() );
echo wp_kses( wp_strip_all_tags( wptexturize( $intro ) ) . "\n\n", array() );

if ( ! $vvzc_is_admin_kind ) {
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Send to: %s', 'verified-manual-transfer-checkout' ), $ctx['recipient'] . ' (' . $ctx['service'] . ')' ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Exact amount: %s', 'verified-manual-transfer-checkout' ), $ctx['amount'] ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %1$s, %2$s: order, payment or service details filled in at runtime */ __( 'Payment memo: %1$s (paste into %2$s)', 'verified-manual-transfer-checkout' ), $ctx['memo'], $ctx['memo_field'] ) ) . "\n\n", array() );
	if ( ! empty( $ctx['goods_note'] ) ) {
		echo wp_kses( wp_strip_all_tags( $ctx['goods_note'] ) . "\n\n", array() );
	}
	if ( $ctx['app'] ) {
		echo wp_kses( wp_strip_all_tags( $ctx['app']['short'] . ' (' . $ctx['app']['hint'] . '): ' . esc_url_raw( $ctx['app']['url'] ) ) . "\n", array() );
	}
	foreach ( $ctx['extra_lines'] as $vvzc_extra_line ) {
		echo wp_kses( wp_strip_all_tags( $vvzc_extra_line ) . "\n", array() );
	}
	echo wp_kses( wp_strip_all_tags( sprintf( 'not_found' === $kind ? /* translators: %s: order, payment or service details filled in at runtime */ __( 'Payment details: %s', 'verified-manual-transfer-checkout' ) : /* translators: %s: order, payment or service details filled in at runtime */ __( 'Already paid? Tell us here: %s', 'verified-manual-transfer-checkout' ), esc_url_raw( $ctx['report_url'] ) ) ) . "\n", array() );
	if ( $ctx['deadline'] && 'not_found' !== $kind ) {
		echo wp_kses( "\n" . wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Please send payment by %s.', 'verified-manual-transfer-checkout' ), $ctx['deadline'] ) ) . ( $ctx['auto_cancel'] ? ' ' . wp_strip_all_tags( /* translators: placeholders: order, payment or service details filled in at runtime */ __( 'Unpaid orders are cancelled after this time.', 'verified-manual-transfer-checkout' ) ) : '' ) . "\n", array() );
	}
	if ( '' !== trim( $ctx['instructions'] ) ) {
		echo wp_kses( "\n" . wp_strip_all_tags( $ctx['instructions'] ) . "\n", array() );
	}
} else {
	echo wp_kses( strtoupper( wp_strip_all_tags( __( 'Look for this payment', 'verified-manual-transfer-checkout' ) ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Payment memo: %s', 'verified-manual-transfer-checkout' ), $ctx['memo'] ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Amount: %s', 'verified-manual-transfer-checkout' ), $ctx['amount'] ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'From (name): %s', 'verified-manual-transfer-checkout' ), '' !== $ctx['payer'] ? $ctx['payer'] : '-' ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'From (account): %s', 'verified-manual-transfer-checkout' ), '' !== $ctx['sender'] ? $ctx['sender'] : '-' ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Sent to (your account): %s', 'verified-manual-transfer-checkout' ), $ctx['recipient'] . ' (' . $ctx['service'] . ')' ) ) . "\n", array() );
	if ( 'admin_reported' === $kind ) {
		echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Their confirmation #: %s', 'verified-manual-transfer-checkout' ), '' !== $ctx['customer_ref'] ? $ctx['customer_ref'] : /* translators: placeholders: order, payment or service details filled in at runtime */ __( 'Not provided', 'verified-manual-transfer-checkout' ) ) ) . "\n", array() );
	}
	echo wp_kses( "\n" . strtoupper( wp_strip_all_tags( __( 'How to confirm it', 'verified-manual-transfer-checkout' ) ) ) . "\n", array() );
	echo wp_kses( '1. ' . wp_strip_all_tags( sprintf( /* translators: %1$s, %2$s, %3$s: order, payment or service details filled in at runtime */ __( 'Open your %1$s account and find a payment of %2$s with memo %3$s.', 'verified-manual-transfer-checkout' ), $ctx['service'], $ctx['amount'], $ctx['memo'] ) ) . "\n", array() );
	echo wp_kses( '2. ' . wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'Open the order and click "Confirm payment received": %s', 'verified-manual-transfer-checkout' ), esc_url_raw( $ctx['edit_url'] ) ) ) . "\n", array() );
	echo wp_kses( '3. ' . wp_strip_all_tags( __( 'WooCommerce then marks the order paid and emails the customer. Ship after that.', 'verified-manual-transfer-checkout' ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( sprintf( /* translators: %s: order, payment or service details filled in at runtime */ __( 'All manual payments: %s', 'verified-manual-transfer-checkout' ), esc_url_raw( $ctx['queue_url'] ) ) ) . "\n", array() );
	echo wp_kses( wp_strip_all_tags( __( 'Never confirm based on a screenshot or this email alone - only when the money shows in your account.', 'verified-manual-transfer-checkout' ) ) . "\n", array() );
}

echo "\n----------------------------------------\n\n";

do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, true, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Render the standard WooCommerce email sections.
if ( $vvzc_is_admin_kind ) {
	do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, true, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Render the standard WooCommerce email sections.
}

if ( $additional_content ) {
	echo wp_kses( "\n" . wp_strip_all_tags( wptexturize( $additional_content ) ) . "\n", array() );
}

echo wp_kses( "\n" . wp_strip_all_tags( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) ), array() ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Standard WooCommerce email footer filter.
