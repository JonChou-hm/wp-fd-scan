<?php
/**
 * Customer note email
 *
 * This template can be overridden by copying it to yourtheme/woocommerce/emails/customer-note.php.
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * @see     https://docs.woocommerce.com/document/template-structure/
 * @package WooCommerce\Templates\Emails
 * @version 3.7.0
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/*
 * @hooked WC_Emails::email_header() Output the email header
 */
do_action( 'woocommerce_email_header', $email_heading, $email ); ?>

<?php /* translators: %s: Customer first name */ ?>
<p><?php printf( esc_html__( 'Hi %s,', 'datalogics'), esc_html( $order->get_billing_first_name() ) ); ?></p>
<p><?php esc_html_e( 'The following note has been added to your order:', 'datalogics'); ?></p>

<p><?php esc_html_e( 'As a reminder, here are your shipping details:', 'datalogics'); ?></p>
<p>
	<?php esc_html_e( 'Your Order Number', 'datalogics'); ?>: <?php echo esc_html($order->order_number)?><br>
	<?php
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
	?>
	<?php echo esc_html_e( 'Your Tracking Number', 'datalogics'); ?>: <?php echo esc_html($tracking)?><br>
	<br>
	<?php echo esc_html_e( 'You can tracking your order using the link below', 'datalogics'); ?>:<br>
	<?php echo esc_html($link)?>/?tracking=<?php echo esc_html($tracking)?>&order=<?php echo esc_html($order->order_number) ?>
</p>
<?php




/*
 * @hooked WC_Emails::email_footer() Output the email footer
 */
do_action( 'woocommerce_email_footer', $email );
