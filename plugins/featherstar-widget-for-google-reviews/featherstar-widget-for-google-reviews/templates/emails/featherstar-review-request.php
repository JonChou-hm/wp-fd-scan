<?php
/**
 * Google review request (HTML), sent by Featherstar Widget.
 *
 * Override it by copying it to yourtheme/woocommerce/emails/featherstar-review-request.php.
 *
 * @package Featherstar
 *
 * @var string   $email_heading
 * @var string   $greeting
 * @var string   $body            Built-in text; the line holding the review link becomes a button.
 * @var string   $review_link
 * @var string   $button
 * @var string   $footer          "... Unsubscribe: %s"
 * @var string   $unsubscribe_url
 * @var string   $additional_content
 * @var WC_Email $email
 */

defined( 'ABSPATH' ) || exit;

$featherstar_base = (string) get_option( 'woocommerce_email_base_color', '#7f54b3' );
$featherstar_text = function_exists( 'wc_light_or_dark' ) ? wc_light_or_dark( $featherstar_base, '#202020', '#ffffff' ) : '#ffffff';

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email header, as in its templates.
do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p><?php echo esc_html( $greeting ); ?></p>
<?php
foreach ( preg_split( "/\n\s*\n/", $body ) as $featherstar_para ) {
	$featherstar_lines = array();
	foreach ( explode( "\n", $featherstar_para ) as $featherstar_line ) {
		if ( trim( $featherstar_line ) === $review_link ) {
			$featherstar_lines[] = '<a href="' . esc_url( $review_link ) . '" style="display:inline-block;margin:14px 0 4px;padding:12px 22px;border-radius:6px;background:' . esc_attr( $featherstar_base ) . ';color:' . esc_attr( $featherstar_text ) . ';font-weight:bold;text-decoration:none;">' . esc_html( $button ) . '</a>';
		} else {
			$featherstar_lines[] = esc_html( $featherstar_line );
		}
	}
	echo '<p>' . implode( '<br>', $featherstar_lines ) . '</p>'; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- escaped line by line above.
}

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

// "You received this email because ... Unsubscribe: %s" → the sentence, then the last words as the link.
if ( preg_match( '/^(.*[?.!])\s*(.+?)\s*:\s*%s$/u', $footer, $featherstar_m ) ) {
	echo '<p style="font-size:12px;color:#888;">' . esc_html( $featherstar_m[1] ) . ' <a href="' . esc_url( $unsubscribe_url ) . '" style="color:#888;">' . esc_html( $featherstar_m[2] ) . '</a></p>';
} else {
	echo '<p style="font-size:12px;color:#888;">' . esc_html( sprintf( $footer, $unsubscribe_url ) ) . '</p>';
}

// phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WooCommerce's own email footer, as in its templates.
do_action( 'woocommerce_email_footer', $email );
