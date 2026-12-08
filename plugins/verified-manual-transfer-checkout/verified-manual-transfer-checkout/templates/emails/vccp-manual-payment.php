<?php
/**
 * VERIFIED manual payments (Zelle / Cash App) — HTML email.
 *
 * Shared by all five manual-payment emails; $kind selects the sections:
 *   instructions | reminder | not_found   (customer)
 *   admin_new    | admin_reported         (merchant)
 *
 * Override by copying to yourtheme/woocommerce/emails/vccp-manual-payment.php.
 *
 * @var WC_Order $order
 * @var string   $email_heading
 * @var string   $additional_content
 * @var string   $intro
 * @var string   $kind
 * @var array    $ctx  See VVZC_Manual_Emails::context().
 * @var bool     $sent_to_admin
 * @var bool     $plain_text
 * @var WC_Email $email
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 * @version 1.57.0
 */

defined( 'ABSPATH' ) || exit;

$vvzc_is_admin_kind = in_array( $kind, array( 'admin_new', 'admin_reported' ), true );
$vvzc_base          = sanitize_hex_color( get_option( 'woocommerce_email_base_color', '#7f54b3' ) ) ?: '#7f54b3';
$vvzc_btn           = 'display:inline-block;background:' . $vvzc_base . ';color:#ffffff;text-decoration:none;font-weight:600;padding:12px 20px;border-radius:4px;margin:0 8px 8px 0;';
$vvzc_btn_alt       = 'display:inline-block;background:#ffffff;color:' . $vvzc_base . ';text-decoration:none;font-weight:600;padding:11px 19px;border-radius:4px;border:1px solid ' . $vvzc_base . ';margin:0 8px 8px 0;';
$vvzc_box           = 'border:1px solid #e5e5e5;border-radius:6px;padding:4px 16px;margin:0 0 20px;';
$vvzc_th            = 'text-align:left;padding:10px 12px 10px 0;border-bottom:1px solid #eeeeee;vertical-align:top;white-space:nowrap;font-weight:normal;color:#636363;';
$vvzc_td            = 'text-align:left;padding:10px 0;border-bottom:1px solid #eeeeee;vertical-align:top;';
$vvzc_memo_style    = 'font-family:Menlo,Consolas,monospace;font-size:20px;font-weight:700;letter-spacing:1px;background:#f6f6f6;border:1px dashed #cccccc;border-radius:4px;padding:4px 10px;display:inline-block;';

do_action( 'woocommerce_email_header', $email_heading, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Render the standard WooCommerce email sections.
?>

<p><?php echo wp_kses_post( wpautop( wptexturize( $intro ) ) ); ?></p>

<?php if ( ! $vvzc_is_admin_kind ) : ?>

	<h2><?php echo esc_html( sprintf( /* translators: %s: Zelle, Cash App or Venmo */ __( 'Pay with %s', 'verified-manual-transfer-checkout' ), $ctx['service'] ) ); ?></h2>
	<div style="<?php echo esc_attr( $vvzc_box ); ?>">
		<table cellspacing="0" cellpadding="0" border="0" width="100%" role="presentation">
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'Send to', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><strong style="font-size:16px;"><?php echo esc_html( $ctx['recipient'] ); ?></strong></td></tr>
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'Exact amount', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><strong style="font-size:16px;"><?php echo esc_html( $ctx['amount'] ); ?></strong></td></tr>
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>border-bottom:0;"><?php echo esc_html__( 'Payment memo', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>border-bottom:0;"><span style="<?php echo esc_attr( $vvzc_memo_style ); ?>"><?php echo esc_html( $ctx['memo'] ); ?></span><br /><small style="color:#636363;"><?php echo esc_html( sprintf( /* translators: %s: memo field */ __( 'Type or paste this into %s.', 'verified-manual-transfer-checkout' ), $ctx['memo_field'] ) ); ?></small></td></tr>
		</table>
	</div>
	<?php if ( ! empty( $ctx['goods_note'] ) ) : ?>
		<p><strong><?php echo esc_html( $ctx['goods_note'] ); ?></strong></p>
	<?php endif; ?>


	<p>
		<?php if ( $ctx['app'] ) : ?>
			<a href="<?php echo esc_url( $ctx['app']['url'] ); ?>" style="<?php echo esc_attr( $vvzc_btn ); ?>"><?php echo esc_html( $ctx['app']['short'] ); ?></a>
		<?php endif; ?>
		<a href="<?php echo esc_url( $ctx['report_url'] ); ?>" style="<?php echo esc_attr( $ctx['app'] ? $vvzc_btn_alt : $vvzc_btn ); ?>"><?php echo esc_html( 'not_found' === $kind ? __( 'View payment details', 'verified-manual-transfer-checkout' ) : __( 'I sent the payment', 'verified-manual-transfer-checkout' ) ); ?></a>
	</p>
	<?php if ( $ctx['app'] ) : ?>
		<p style="color:#636363;font-size:13px;"><?php echo esc_html( $ctx['app']['hint'] ); ?></p>
	<?php endif; ?>

	<?php foreach ( $ctx['extra_lines'] as $vvzc_extra_line ) : ?>
		<p><?php echo esc_html( $vvzc_extra_line ); ?></p>
	<?php endforeach; ?>

	<?php if ( $ctx['deadline'] && 'not_found' !== $kind ) : ?>
		<p>
			<?php
			echo esc_html( sprintf( /* translators: %s: date/time */ __( 'Please send payment by %s.', 'verified-manual-transfer-checkout' ), $ctx['deadline'] ) );
			if ( $ctx['auto_cancel'] ) {
				echo ' ' . esc_html__( 'Unpaid orders are cancelled after this time.', 'verified-manual-transfer-checkout' );
			}
			?>
		</p>
	<?php endif; ?>

	<?php if ( '' !== trim( $ctx['instructions'] ) ) : ?>
		<div style="margin:0 0 20px;"><?php echo wp_kses_post( wpautop( $ctx['instructions'] ) ); ?></div>
	<?php endif; ?>

<?php else : ?>

	<h2><?php echo esc_html__( 'Look for this payment', 'verified-manual-transfer-checkout' ); ?></h2>
	<div style="<?php echo esc_attr( $vvzc_box ); ?>">
		<table cellspacing="0" cellpadding="0" border="0" width="100%" role="presentation">
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'Payment memo', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><span style="<?php echo esc_attr( $vvzc_memo_style ); ?>"><?php echo esc_html( $ctx['memo'] ); ?></span></td></tr>
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'Amount', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><strong style="font-size:16px;"><?php echo esc_html( $ctx['amount'] ); ?></strong></td></tr>
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'From (name)', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><?php echo esc_html( '' !== $ctx['payer'] ? $ctx['payer'] : '—' ); ?></td></tr>
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html( $ctx['sender_label'] ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><?php echo esc_html( '' !== $ctx['sender'] ? $ctx['sender'] : '—' ); ?></td></tr>
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'Sent to (your account)', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><?php echo esc_html( $ctx['recipient'] . ' · ' . $ctx['service'] ); ?></td></tr>
			<?php if ( 'admin_reported' === $kind ) : ?>
				<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'Customer says sent', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><?php echo esc_html( $ctx['reported_at'] ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $ctx['reported_at'] ) : '—' ); ?></td></tr>
				<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>"><?php echo esc_html__( 'Their confirmation #', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>"><?php echo esc_html( '' !== $ctx['customer_ref'] ? $ctx['customer_ref'] : __( 'Not provided', 'verified-manual-transfer-checkout' ) ); ?></td></tr>
			<?php endif; ?>
			<tr><th style="<?php echo esc_attr( $vvzc_th ); ?>border-bottom:0;"><?php echo esc_html__( 'Order', 'verified-manual-transfer-checkout' ); ?></th><td style="<?php echo esc_attr( $vvzc_td ); ?>border-bottom:0;">#<?php echo esc_html( $order->get_order_number() ); ?> · <?php echo esc_html( $order->get_formatted_billing_full_name() ); ?> · <?php echo esc_html( $order->get_billing_email() ); ?></td></tr>
		</table>
	</div>

	<h2><?php echo esc_html__( 'How to confirm it', 'verified-manual-transfer-checkout' ); ?></h2>
	<ol style="margin:0 0 16px 20px;padding:0;">
		<li style="margin-bottom:6px;"><?php echo esc_html( sprintf( /* translators: 1: service 2: amount 3: memo */ __( 'Open your %1$s account and find a payment of %2$s with memo %3$s.', 'verified-manual-transfer-checkout' ), $ctx['service'], $ctx['amount'], $ctx['memo'] ) ); ?></li>
		<li style="margin-bottom:6px;"><?php echo esc_html( sprintf( /* translators: %s: service */ __( 'Open the order below and click “Confirm payment received” in the %s payment box (you can paste the transaction ID there).', 'verified-manual-transfer-checkout' ), $ctx['service'] ) ); ?></li>
		<li style="margin-bottom:6px;"><?php echo esc_html__( 'WooCommerce then marks the order paid and sends the customer their usual confirmation email. Ship after that.', 'verified-manual-transfer-checkout' ); ?></li>
	</ol>
	<p style="color:#636363;"><?php echo esc_html__( 'Can’t find it? Open the order and use “Can’t find this payment?” to ask the customer to check.', 'verified-manual-transfer-checkout' ); ?></p>
	<p>
		<a href="<?php echo esc_url( $ctx['edit_url'] ); ?>" style="<?php echo esc_attr( $vvzc_btn ); ?>"><?php echo esc_html( sprintf( /* translators: %s: order number */ __( 'Open order #%s to confirm', 'verified-manual-transfer-checkout' ), $order->get_order_number() ) ); ?></a>
		<a href="<?php echo esc_url( $ctx['queue_url'] ); ?>" style="<?php echo esc_attr( $vvzc_btn_alt ); ?>"><?php echo esc_html__( 'All manual payments', 'verified-manual-transfer-checkout' ); ?></a>
	</p>
	<p style="color:#a00;font-size:13px;"><?php echo esc_html__( 'Never confirm based on a screenshot or this email alone — only when the money shows in your account.', 'verified-manual-transfer-checkout' ); ?></p>

<?php endif; ?>

<?php
do_action( 'woocommerce_email_order_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Render the standard WooCommerce email sections.
if ( $vvzc_is_admin_kind ) {
	do_action( 'woocommerce_email_customer_details', $order, $sent_to_admin, $plain_text, $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Render the standard WooCommerce email sections.
}

if ( ! $vvzc_is_admin_kind ) :
	?>
	<p style="color:#8a8a8a;font-size:12px;"><?php echo esc_html( sprintf( /* translators: %s: service */ __( 'This is a manual payment directly to the merchant. VERIFIED provides checkout software only and does not process, receive, hold, transmit, or verify this payment. VERIFIED is not affiliated with %s.', 'verified-manual-transfer-checkout' ), $ctx['affiliation'] ) ); ?> <?php echo esc_html( $ctx['trademark'] ); ?></p>
	<?php
endif;

if ( $additional_content ) {
	echo wp_kses_post( wpautop( wptexturize( $additional_content ) ) );
}

do_action( 'woocommerce_email_footer', $email ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Render the standard WooCommerce email sections.
