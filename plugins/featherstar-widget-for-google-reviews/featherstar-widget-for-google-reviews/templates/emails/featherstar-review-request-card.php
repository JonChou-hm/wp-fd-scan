<?php
/**
 * Google review request, Featherstar card design (HTML). Table layout and inline styles, so it looks the same in
 * Gmail, Outlook and Apple Mail. Logo, colours, button text, stars and the credit line are set in
 * WooCommerce → Settings → Emails → Google review request, and for requests after appointments in
 * Featherstar → Review requests → After appointments.
 *
 * Override it by copying it to yourtheme/woocommerce/emails/featherstar-review-request-card.php (after orders) or
 * yourtheme/featherstar/emails/featherstar-review-request-card.php (after appointments).
 *
 * @package Featherstar
 *
 * @var string $email_heading
 * @var string $greeting
 * @var string $body            Built-in text; the line holding the review link becomes the stars and the button.
 * @var string $review_link
 * @var string $button
 * @var string $footer          "... Unsubscribe: %s"
 * @var string $unsubscribe_url
 * @var string $additional_content
 * @var string $shop_name
 * @var string $logo            Image URL or ''.
 * @var string $accent          #rrggbb
 * @var string $background      #rrggbb
 * @var bool   $stars
 * @var bool   $credit
 * @var string $credit_ref      Where the credit link says it came from; the WooCommerce email does not set it.
 * @var string $lang
 */

defined( 'ABSPATH' ) || exit;

$featherstar_on_accent = Featherstar_Review_Requests::on_colour( $accent, '#1d1d1f', '#ffffff' );
$featherstar_ref       = isset( $credit_ref ) ? (string) $credit_ref : 'wc-email';
$featherstar_font      = "-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";
$featherstar_p         = 'margin:0 0 16px;font-family:' . $featherstar_font . ';font-size:16px;line-height:1.55;color:#2b2b2e;';

// The stars and the button, placed where the review link stands in the text.
$featherstar_cta = '';
if ( $stars ) {
	$featherstar_star = '<a href="' . esc_url( $review_link ) . '" style="color:' . esc_attr( $accent ) . ';text-decoration:none;font-size:30px;line-height:1;padding:0 2px;">&#9733;</a>';
	$featherstar_cta .= '<div style="margin:6px 0 14px;text-align:center;">' . str_repeat( $featherstar_star, 5 ) . '</div>';
}
$featherstar_cta .= '<div style="text-align:center;margin:0 0 22px;"><a href="' . esc_url( $review_link ) . '" style="display:inline-block;padding:14px 28px;border-radius:999px;background:' . esc_attr( $accent ) . ';color:' . esc_attr( $featherstar_on_accent ) . ';font-family:' . esc_attr( $featherstar_font ) . ';font-size:16px;font-weight:600;text-decoration:none;">' . esc_html( $button ) . '</a></div>';

$featherstar_html = '';
foreach ( preg_split( "/\n\s*\n/", $body ) as $featherstar_para ) {
	$featherstar_text = array();
	foreach ( explode( "\n", $featherstar_para ) as $featherstar_line ) {
		if ( trim( $featherstar_line ) === $review_link ) {
			if ( $featherstar_text ) {
				$featherstar_html .= '<p style="' . esc_attr( $featherstar_p ) . '">' . implode( '<br>', $featherstar_text ) . '</p>';
				$featherstar_text  = array();
			}
			$featherstar_html .= $featherstar_cta;
		} else {
			$featherstar_text[] = esc_html( $featherstar_line );
		}
	}
	if ( $featherstar_text ) {
		$featherstar_html .= '<p style="' . esc_attr( $featherstar_p ) . '">' . implode( '<br>', $featherstar_text ) . '</p>';
	}
}
?>
<!DOCTYPE html>
<html lang="<?php echo esc_attr( $lang ); ?>">
<head>
<meta charset="<?php echo esc_attr( get_bloginfo( 'charset' ) ); ?>">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?php echo esc_html( $email_heading ); ?></title>
</head>
<body style="margin:0;padding:0;background:<?php echo esc_attr( $background ); ?>;">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:<?php echo esc_attr( $background ); ?>;">
	<tr>
		<td align="center" style="padding:32px 14px;">
			<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:560px;">
				<tr>
					<td align="center" style="padding:0 0 18px;">
						<?php if ( $logo ) : ?>
							<img src="<?php echo esc_url( $logo ); ?>" alt="<?php echo esc_attr( $shop_name ); ?>" style="max-height:48px;max-width:220px;height:auto;border:0;">
						<?php else : ?>
							<span style="font-family:<?php echo esc_attr( $featherstar_font ); ?>;font-size:18px;font-weight:700;color:#2b2b2e;"><?php echo esc_html( $shop_name ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
				<tr>
					<td style="background:#ffffff;border-radius:16px;padding:36px 32px 18px;border-top:4px solid <?php echo esc_attr( $accent ); ?>;">
						<h1 style="margin:0 0 20px;font-family:<?php echo esc_attr( $featherstar_font ); ?>;font-size:23px;line-height:1.3;font-weight:700;color:#1d1d1f;text-align:center;"><?php echo esc_html( $email_heading ); ?></h1>
						<p style="<?php echo esc_attr( $featherstar_p ); ?>"><?php echo esc_html( $greeting ); ?></p>
						<?php
						echo $featherstar_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- built from escaped parts above.
						if ( $additional_content ) {
							echo '<div style="' . esc_attr( $featherstar_p ) . '">' . wp_kses_post( wpautop( wptexturize( $additional_content ) ) ) . '</div>';
						}
						?>
					</td>
				</tr>
				<tr>
					<td align="center" style="padding:18px 20px 0;font-family:<?php echo esc_attr( $featherstar_font ); ?>;font-size:12px;line-height:1.5;color:#8a8580;">
						<?php
						if ( preg_match( '/^(.*[?.!])\s*(.+?)\s*:\s*%s$/u', $footer, $featherstar_m ) ) {
							echo esc_html( $featherstar_m[1] ) . ' <a href="' . esc_url( $unsubscribe_url ) . '" style="color:#8a8580;">' . esc_html( $featherstar_m[2] ) . '</a>';
						} else {
							echo esc_html( sprintf( $footer, $unsubscribe_url ) );
						}
						if ( $credit ) {
							echo '<br><a href="' . esc_url( 'https://featherstar.app/?ref=' . rawurlencode( $featherstar_ref ) ) . '" style="color:#b0aaa3;text-decoration:none;">Sent with Featherstar</a>';
						}
						?>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
