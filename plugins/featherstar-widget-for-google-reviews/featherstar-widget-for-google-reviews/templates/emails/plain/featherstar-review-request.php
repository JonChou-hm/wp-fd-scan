<?php
/**
 * Google review request (plain text), sent by Featherstar Widget.
 *
 * Override it by copying it to yourtheme/woocommerce/emails/plain/featherstar-review-request.php.
 *
 * Plain text, so wp_kses() with no tags allowed: it strips any HTML but keeps apostrophes and quotes as they are.
 * esc_html() would write them as &#039; and &quot;, and WooCommerce's plain-text conversion drops &#039;
 * ("We'd" became "Wed").
 *
 * @package Featherstar
 */

defined( 'ABSPATH' ) || exit;

echo '= ' . wp_kses( wp_strip_all_tags( $email_heading ), array() ) . " =\n\n";
echo wp_kses( $greeting, array() ) . "\n\n";
echo wp_kses( $body, array() ) . "\n\n";

if ( $additional_content ) {
	echo wp_kses( wp_strip_all_tags( wptexturize( $additional_content ) ), array() ) . "\n\n";
}

echo "----------------------------------------\n\n";
echo wp_kses( sprintf( $footer, $unsubscribe_url ), array() ) . "\n\n";
// The shop's footer text, with its line breaks kept (WooCommerce's default puts the store address on a new line).
// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own footer text, as in its plain-text templates.
$featherstar_footer = (string) apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) );
echo wp_kses_post( preg_replace( '/<br\s*\/?>/i', "\n", $featherstar_footer ) );
