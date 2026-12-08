<?php
/**
 * PDF Gift Card Template
 *
 * @var object $card
 * @var string $company_name
 * @var string $logo_data
 * @var string $qr_data_uri
 * @var string $brand_color
 * @var string $formatted_code
 */
defined( 'ABSPATH' ) || exit;

// Fetch card image if present
$card_image_data = '';
if ( ! empty( $card->image_id ) ) {
	$image_path = get_attached_file( $card->image_id );
	if ( ! empty( $image_path ) && file_exists( $image_path ) ) {
		$file_type = wp_check_filetype( $image_path );
		$file_data = file_get_contents( $image_path ); // phpcs:ignore WordPress.WP.AlternativeFunctions
		if ( $file_data ) {
			$card_image_data = 'data:' . $file_type['type'] . ';base64,' . base64_encode( $file_data );
		}
	}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
	<meta charset="UTF-8">
	<title><?php esc_html_e( 'Gift Card', 'wpc-egift-cards' ); ?></title>
	<style>
		@page {
			margin: 40px;
			size: A5 portrait;
		}
		body {
			font-family: 'DejaVu Sans', sans-serif;
			margin: 0;
			padding: 0;
			background-color: #ffffff;
			color: #1f2937;
		}
		.card-container {
			border-radius: 16px;
			overflow: hidden;
			border: 1px solid #e5e7eb;
			background: #ffffff;
			max-width: 100%;
			margin: 0 auto;
		}
		.card-banner {
			line-height: 0;
			background-color: <?php echo esc_attr( $brand_color ); ?>;
			text-align: center;
		}
		.card-banner img {
			display: block;
			width: 100%;
			height: auto;
			border: 0;
		}
		.card-banner .placeholder {
			padding: 60px 20px;
			font-size: 40px;
			line-height: 1;
			color: #ffffff;
			font-family: sans-serif;
		}
		.card-body {
			padding: 24px;
		}
		.card-header-table {
			width: 100%;
			border-collapse: collapse;
			margin-bottom: 24px;
		}
		.card-title {
			font-size: 28px;
			font-weight: bold;
			color: #374151;
			text-align: left;
		}
		.card-balance {
			font-size: 28px;
			font-weight: 800;
			color: #111827;
			text-align: right;
		}
		.balance-slash {
			font-size: 16px;
			font-weight: normal;
			color: #94a3b8;
		}
		.card-details-table {
			width: 100%;
			border-collapse: collapse;
			border-top: 1px solid #e5e7eb;
			border-bottom: 1px solid #e5e7eb;
			margin-bottom: 24px;
		}
		.card-details-table td.details-cell {
			padding: 16px 0;
		}
		.detail-text {
			color: #6b7280;
			line-height: 1.5;
			font-size: 14px;
		}
		.personal-message {
			color: #9ca3af;
			font-style: italic;
			line-height: 1.5;
			font-size: 14px;
			margin-top: 12px;
		}
		.card-footer-table {
			width: 100%;
			border-collapse: collapse;
		}
		.code-label {
			font-size: 11px;
			font-weight: bold;
			text-transform: uppercase;
			letter-spacing: 1.5px;
			color: #9ca3af;
			margin-bottom: 6px;
		}
		.code-value {
			font-size: 20px;
			font-weight: bold;
			letter-spacing: 2px;
			color: #374151;
		}
		.qr-wrapper {
			text-align: right;
			width: 70px;
		}
		.qr-code {
			display: block;
			width: 64px;
			height: 64px;
			margin-left: auto;
		}
		.expiration-notice {
			text-align: center;
			margin-top: 24px;
			color: #ef4444;
			font-size: 14px;
		}
		.pdf-footer {
			position: absolute;
			bottom: 10px;
			left: 0;
			right: 0;
			text-align: center;
			font-size: 10px;
			color: #9ca3af;
		}
	</style>
</head>
<body>
	<div class="card-container">
		<div class="card-banner">
			<?php if ( $card_image_data ) : ?>
				<img src="<?php echo esc_attr( $card_image_data ); ?>" alt="Gift Card Image">
			<?php elseif ( $logo_data ) : ?>
				<div style="padding: 40px 20px;"><img src="<?php echo esc_attr( $logo_data ); ?>" style="max-height: 60px; width: auto; margin: 0 auto;" alt="Logo"></div>
			<?php else : ?>
				<div class="placeholder"><?php esc_html_e( 'A Gift For You', 'wpc-egift-cards' ); ?></div>
			<?php endif; ?>
		</div>

		<div class="card-body">
			<table class="card-header-table">
				<tr>
					<td class="card-title"><?php esc_html_e( 'Gift Card', 'wpc-egift-cards' ); ?></td>
					<td class="card-balance">
						<?php echo wp_kses_post( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) ); ?>
						<?php if ( $card->current_balance < $card->initial_balance ) : ?>
							<span class="balance-slash">/ <?php echo wp_kses_post( wc_price( $card->initial_balance, [ 'currency' => $card->currency ] ) ); ?></span>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<table class="card-details-table">
				<tr>
					<td class="details-cell">
						<table width="100%" cellspacing="0" cellpadding="0">
							<tr>
								<td align="left" class="detail-text">
									<?php if ( $card->sender_name ) : ?>
										<?php /* translators: %s: sender name */ ?>
										<?php printf( esc_html__( 'From %s', 'wpc-egift-cards' ), esc_html( $card->sender_name ) ); ?>
									<?php endif; ?>
								</td>
								<td align="right" class="detail-text">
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
							<div class="personal-message">
								<?php echo nl2br( esc_html( $card->personal_message ) ); ?>
							</div>
						<?php endif; ?>
					</td>
				</tr>
			</table>

			<table class="card-footer-table">
				<tr>
					<td align="left" valign="middle">
						<div class="code-label"><?php esc_html_e( 'GIFT CODE', 'wpc-egift-cards' ); ?></div>
						<div class="code-value"><?php echo esc_html( $formatted_code ); ?></div>
					</td>
					<td class="qr-wrapper" valign="middle">
						<?php if ( $qr_data_uri ) : ?>
							<img src="<?php echo esc_attr( $qr_data_uri ); ?>" class="qr-code" alt="QR Code">
						<?php endif; ?>
					</td>
				</tr>
			</table>
		</div>
	</div>

	<?php if ( $card->expires_at ) : ?>
		<div class="expiration-notice">
			<?php printf(
				/* translators: %s: expiration date */
				esc_html__( 'Expires: %s', 'wpc-egift-cards' ),
				esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) )
			); ?>
		</div>
	<?php endif; ?>

	<div class="pdf-footer">
		<?php
		printf(
			/* translators: 1: card ID, 2: generated date, 3: site name, 4: current year */
			esc_html__( 'Gift Card #%1$d | Generated on %2$s | %3$s %4$s', 'wpc-egift-cards' ),
			(int) $card->id,
			esc_html( date_i18n( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ) ) ),
			esc_html( $company_name ),
			esc_html( gmdate( 'Y' ) )
		);
		?>
	</div>
</body>
</html>
