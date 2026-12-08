<?php
/**
 * Customer note email
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/plain/customer-note.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see https://docs.woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates\Emails\Plain
 * @version 3.7.0
 */

defined( 'ABSPATH' ) || exit;

echo "=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n";
echo esc_html( wp_strip_all_tags( $email_heading ) );
echo "\n=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=-=\n\n";

/* translators: %s: Customer first name */
echo sprintf( esc_html__( 'Hi %s,', 'datalogics'), esc_html( $order->get_billing_first_name() ) ) . "\n\n";
echo esc_html__( 'The following note has been added to your order:', 'datalogics') . "\n\n";

echo "----------\n\n";

echo esc_html(wptexturize( $customer_note ) . "\n\n"); // phpcs:ignore WordPress.XSS.EscapeOutput.OutputNotEscaped

echo "----------\n\n";

echo esc_html__( 'As a reminder, here are your shipping details:', 'datalogics') . "\n\n";

echo "----------\n\n";


$tracking = '';
foreach($order->meta_data as $meta) {
			

	$meta = (array)$meta;
	$meta = end($meta);

	if ($meta['key']=='datalogics_shipping') {

		$datalogics_shipping = is_string($meta['value']) ? json_decode($meta['value'],true) : $meta['value'];
		if (isset($datalogics_shipping['success'])) {

			$shipment = $datalogics_shipping;

		} else {

			$shipment = end($datalogics_shipping);
		}

		$tracking = $shipment['tracking_number'];
	}
}

$link = trim(get_option('datalogics_myaccount_tracking_email_link',''));
if ($link=='') {
	$link = trailingslashit(get_home_url()) . 'd-shipment-tracking/';
}


echo esc_html__( 'Your Order Number', 'datalogics') .': ' . esc_html($order->order_number) . "\n\n";
echo esc_html__( 'Your Tracking Number', 'datalogics') .': ' . esc_html($tracking . "\n\n");

echo "----------\n\n";

echo esc_html__( 'You can tracking your order using the link below', 'datalogics') . "\n\n";
echo esc_html($link . '/?tracking='.$tracking.'&order='.$order->order_number);

echo "\n\n----------------------------------------\n\n";


echo wp_kses_post( apply_filters( 'woocommerce_email_footer_text', get_option( 'woocommerce_email_footer_text' ) ) );
