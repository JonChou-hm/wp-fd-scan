<?php
/**
 * Default email template for gift card delivery.
 *
 * Variables available:
 * @var object $card        Card object from DB
 * @var string $code        Formatted card code
 * @var string $brand_color Hex brand color
 * @var string $logo_url    Shop logo URL
 * @var string $shop_name   Shop name
 * @var string $balance     Formatted balance string
 * @var string $qr_url      QR code image URL
 *
 * @package WPC_Gift_Cards
 */

defined( 'ABSPATH' ) || exit;
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<meta name="viewport" content="width=device-width, initial-scale=1.0">
	<title><?php esc_html_e( 'You received a Gift Card!', 'wpc-egift-cards' ); ?></title>
</head>
<body style="margin:0;padding:0;background-color:#f4f4f7;font-family:'Segoe UI',Tahoma,Geneva,Verdana,sans-serif;">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background-color:#f4f4f7;">
	<tr>
		<td align="center" style="padding:40px 20px;">
			<table role="presentation" width="600" cellspacing="0" cellpadding="0" style="background-color:#ffffff;border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.08);">
				<!-- Header -->
				<tr>
					<td style="background:linear-gradient(135deg, <?php echo esc_attr( $brand_color ); ?>, <?php echo esc_attr( self::adjust_color( $brand_color, -30 ) ); ?>);padding:40px 40px 30px;text-align:center;">
						<?php if ( $logo_url ) : ?>
							<img src="<?php echo esc_url( $logo_url ); ?>" alt="<?php echo esc_attr( $shop_name ); ?>" style="max-height:48px;margin-bottom:16px;" />
						<?php endif; ?>
						<h1 style="margin:0;color:#ffffff;font-size:28px;font-weight:700;letter-spacing:-0.5px;">
							🎁 <?php esc_html_e( 'You received a Gift Card!', 'wpc-egift-cards' ); ?>
						</h1>
						<?php if ( $card->sender_name ) : ?>
							<p style="margin:12px 0 0;color:rgba(255,255,255,0.85);font-size:16px;">
								<?php printf(
									/* translators: %s: sender name */
									esc_html__( 'From %s', 'wpc-egift-cards' ),
									'<strong>' . esc_html( $card->sender_name ) . '</strong>'
								); ?>
							</p>
						<?php endif; ?>
					</td>
				</tr>

				<!-- Balance -->
				<tr>
					<td style="padding:32px 40px 24px;text-align:center;">
						<div style="display:inline-block;background-color:#f8f9fc;border-radius:12px;padding:20px 40px;">
							<p style="margin:0 0 4px;color:#6b7280;font-size:13px;text-transform:uppercase;letter-spacing:1px;"><?php esc_html_e( 'Card Value', 'wpc-egift-cards' ); ?></p>
							<p style="margin:0;color:#111827;font-size:36px;font-weight:800;"><?php echo wp_kses_post( $balance ); ?></p>
						</div>
					</td>
				</tr>

				<!-- Personal message -->
				<?php if ( ! empty( $card->personal_message ) ) : ?>
					<tr>
						<td style="padding:0 40px 24px;">
							<div style="background-color:#fafafe;border-left:4px solid <?php echo esc_attr( $brand_color ); ?>;padding:16px 20px;border-radius:0 8px 8px 0;">
								<p style="margin:0;color:#4b5563;font-size:15px;line-height:1.6;font-style:italic;">
									"<?php echo esc_html( $card->personal_message ); ?>"
								</p>
							</div>
						</td>
					</tr>
				<?php endif; ?>

				<!-- Gift Card Code -->
				<tr>
					<td style="padding:0 40px 24px;text-align:center;">
						<p style="margin:0 0 8px;color:#6b7280;font-size:13px;text-transform:uppercase;letter-spacing:1px;"><?php esc_html_e( 'Your Gift Card Code', 'wpc-egift-cards' ); ?></p>
						<div style="display:inline-block;background-color:#111827;color:#ffffff;font-size:22px;font-weight:700;letter-spacing:3px;padding:14px 28px;border-radius:8px;font-family:'Courier New',monospace;">
							<?php echo esc_html( $code ); ?>
						</div>
					</td>
				</tr>

				<!-- QR Code -->
				<?php
				$settings  = get_option( 'wpcgc_settings', [] );
				$enable_qr = $settings['enable_qr'] ?? 'yes';
				if ( 'yes' === $enable_qr && ! empty( $qr_url ) ) :
					?>
					<tr>
						<td style="padding:0 40px 24px;text-align:center;">
							<img src="<?php echo esc_attr( $qr_url ); ?>" alt="QR Code" width="140" height="140" style="border-radius:8px;" />
							<p style="margin:8px 0 0;color:#9ca3af;font-size:12px;"><?php esc_html_e( 'Scan to redeem', 'wpc-egift-cards' ); ?></p>
						</td>
					</tr>
				<?php endif; ?>

				<!-- Expiration -->
				<?php if ( $card->expires_at ) : ?>
					<tr>
						<td style="padding:0 40px 24px;text-align:center;">
							<p style="margin:0;color:#ef4444;font-size:13px;">
								⏰ <?php printf(
									/* translators: %s: expiration date */
									esc_html__( 'Expires: %s', 'wpc-egift-cards' ),
									esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) )
								); ?>
							</p>
						</td>
					</tr>
				<?php endif; ?>

				<!-- CTA -->
				<tr>
					<td style="padding:0 40px 32px;text-align:center;">
						<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>" style="display:inline-block;background-color:<?php echo esc_attr( $brand_color ); ?>;color:#ffffff;text-decoration:none;padding:14px 32px;border-radius:8px;font-size:15px;font-weight:600;">
							<?php esc_html_e( 'Start Shopping →', 'wpc-egift-cards' ); ?>
						</a>
					</td>
				</tr>

				<!-- Footer -->
				<tr>
					<td style="background-color:#f9fafb;padding:24px 40px;text-align:center;border-top:1px solid #e5e7eb;">
						<p style="margin:0;color:#9ca3af;font-size:12px;">
							<?php echo esc_html( $shop_name ); ?> — <?php esc_html_e( 'This is an automated message. Please do not reply.', 'wpc-egift-cards' ); ?>
						</p>
					</td>
				</tr>
			</table>
		</td>
	</tr>
</table>
</body>
</html>
