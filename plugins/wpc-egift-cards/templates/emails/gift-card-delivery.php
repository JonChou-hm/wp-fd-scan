<?php
/**
 * Gift card delivery email (HTML).
 *
 * This template can be overridden by copying it to yourtheme/wpc-egift-cards/emails/gift-card-delivery.php
 *
 * @var object              $card          Card object from DB
 * @var WC_Email            $email         Email instance
 * @var string              $email_heading Email heading
 * @var bool                $sent_to_admin Whether this is sent to admin
 * @var bool                $plain_text    Whether this is plain text
 *
 * @package WPC_Gift_Cards
 */

defined( 'ABSPATH' ) || exit;

$settings    = get_option( 'wpcgc_settings', [] );
$code        = Wpcgc_Card_Manager::format_code( $card->code );
$balance     = wc_price( $card->current_balance, [ 'currency' => $card->currency ] );
$shop_name   = get_bloginfo( 'name' );

// Header image and color
$card_color  = '#6366f1';
$card_image  = $card->image_id ? wp_get_attachment_image_url( $card->image_id, 'large' ) : '';
$lighter_bg  = Wpcgc_Delivery_Engine::adjust_color( $card_color, 40 );

// QR code as inline base64
$qr_data = site_url( '?wpcgc_redeem=' . rawurlencode( $card->code ) );
$qr_url  = Wpcgc::is_qr_enabled() ? Wpcgc_Delivery_Engine::get_qr_base64( $qr_data, $card->id ) : '';

/*
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<p style="margin: 0 0 24px;">
	<?php esc_html_e( "You've been gifted! Use your gift card to grab something you love. Happy shopping!", 'wpc-egift-cards' ); ?>
</p>

<!-- Gift Card Visual -->
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:24px;">
	<tr>
		<td>
			<!-- Card Container matching preview -->
			<div style="border-radius:16px;overflow:hidden;box-shadow:0 4px 24px rgba(0,0,0,0.1);border:1px solid #e5e7eb;background:#ffffff;max-width:540px;margin:0 auto;">
				
				<!-- Banner -->
				<div style="line-height:0;background:linear-gradient(135deg, #6366f1, #8b5cf6);">
					<?php if ( $card_image ) : ?>
						<img src="<?php echo esc_url( $card_image ); ?>" width="100%" style="display:block;width:100%;height:auto;border:0;" alt="" />
					<?php else : ?>
						<div style="padding:40px 20px;text-align:center;font-size:48px;line-height:1;color:#ffffff;">🎁</div>
					<?php endif; ?>
				</div>

				<!-- Body -->
				<div style="padding:20px 24px;background:#ffffff;">
					<!-- Header Row -->
					<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="margin-bottom:16px;">
						<tr>
							<td align="left" style="font-size:28px;font-weight:700;color:#374151;">
								<?php esc_html_e( 'Gift Card', 'wpc-egift-cards' ); ?>
							</td>
							<td align="right" style="font-size:28px;font-weight:800;color:#111827;">
								<?php echo wp_kses_post( $balance ); ?>
								<?php if ( $card->current_balance < $card->initial_balance ) : ?>
									<span style="font-size:16px;font-weight:400;color:#94a3b8;">/ <?php echo wp_kses_post( wc_price( $card->initial_balance, [ 'currency' => $card->currency ] ) ); ?></span>
								<?php endif; ?>
							</td>
						</tr>
					</table>

					<!-- Details -->
					<div style="padding:16px 0;border-top:1px solid #e5e7eb;border-bottom:1px solid #e5e7eb;margin-bottom:16px;">
						<table role="presentation" width="100%" cellspacing="0" cellpadding="0">
							<tr>
								<td align="left" style="color:#6b7280;line-height:1.5;font-size:14px;">
									<?php if ( $card->sender_name ) : ?>
										<?php /* translators: %s: sender name */ ?>
										<?php printf( esc_html__( 'From %s', 'wpc-egift-cards' ), esc_html( $card->sender_name ) ); ?>
									<?php endif; ?>
								</td>
								<td align="right" style="color:#6b7280;line-height:1.5;font-size:14px;">
									<?php if ( $card->recipient_email ) : ?>
										<?php
										$to_name = $card->recipient_name ?: $card->recipient_email;
										/* translators: %s: recipient name */
										printf( esc_html__( 'To %s', 'wpc-egift-cards' ), esc_html( $to_name ) );
										?>
									<?php endif; ?>
								</td>
							</tr>
						</table>
						<?php if ( ! empty( $card->personal_message ) ) : ?>
							<div style="color:#9ca3af;font-style:italic;line-height:1.5;font-size:14px;margin-top:4px;padding:0 12px;">
								<?php echo nl2br( esc_html( $card->personal_message ) ); ?>
							</div>
						<?php endif; ?>
					</div>

					<!-- Code & QR -->
					<table role="presentation" width="100%" cellspacing="0" cellpadding="0">
						<tr>
							<td align="left" valign="middle">
								<div style="font-size:10px;font-weight:600;text-transform:uppercase;letter-spacing:1.5px;color:#9ca3af;margin-bottom:4px;">
									<?php esc_html_e( 'GIFT CODE', 'wpc-egift-cards' ); ?>
								</div>
								<div style="font-size:15px;font-weight:700;letter-spacing:2px;color:#374151;">
									<?php echo esc_html( $code ); ?>
								</div>
							</td>
							<td align="right" valign="middle" width="56">
								<?php if ( Wpcgc::is_qr_enabled() && ! empty( $qr_url ) ) : ?>
									<img src="<?php echo esc_attr( $qr_url ); ?>" width="56" height="56" style="display:block;color:#9ca3af;" alt="QR Code" />
								<?php endif; ?>
							</td>
						</tr>
					</table>
				</div>
			</div>

			<!-- Expiration Notice (Moved Outside) -->
			<?php if ( $card->expires_at ) : ?>
				<div style="text-align:center;margin-top:16px;">
					<p style="margin:0;color:#ef4444;font-size:13px;">
						⏰ <?php printf(
							/* translators: %s: expiration date */
							esc_html__( 'Expires: %s', 'wpc-egift-cards' ),
							esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) )
						); ?>
					</p>
				</div>
			<?php endif; ?>

			<!-- CTA Button -->
			<div style="text-align:center;margin-top:24px;">
				<a href="<?php echo esc_url( wc_get_page_permalink( 'shop' ) ); ?>"
				   style="display:inline-block;background-color:<?php echo esc_attr( $card_color ); ?>;color:<?php echo esc_attr( '#ffffff' ); ?>;text-decoration:none;padding:14px 32px;border-radius:8px;font-size:15px;font-weight:600;">
					<?php esc_html_e( 'Start Shopping →', 'wpc-egift-cards' ); ?>
				</a>
			</div>
		</td>
	</tr>
</table>

<?php
/*
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );
