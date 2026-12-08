<?php
/**
 * The delivery line of the classic checkout's order table when the delivery options are
 * chosen in the plugin's section beside the customer details: the chosen option and its price.
 * Without options WooCommerce's own row is used, so its messages still show.
 *
 * Variables from WooCommerce: $package, $available_methods, $show_package_details,
 * $show_shipping_calculator, $package_details, $package_name, $index, $chosen_method,
 * $formatted_destination, $has_calculated_shipping.
 *
 * @package BulCommerce
 */

defined( 'ABSPATH' ) || exit;

$bulcommerce_methods = ! empty( $available_methods ) && is_array( $available_methods ) ? $available_methods : array();
$bulcommerce_chosen  = $bulcommerce_methods[ $chosen_method ?? '' ] ?? null;
// WooCommerce caches which template file it located, so this file can be served on a page
// that has no delivery section of ours (the cart). Then, and whenever nothing is chosen yet,
// WooCommerce's own row is rendered: with its radio buttons, messages and calculator.
if ( ! $bulcommerce_chosen instanceof WC_Shipping_Rate || ! \BulCommerce\Shipping\Checkout\ClassicDeliveryFields::short_row_applies() ) {
	include \BulCommerce\Shipping\Checkout\ClassicDeliveryFields::woocommerce_shipping_row();
	return;
}
?>
<tr class="woocommerce-shipping-totals shipping bulcom-shipping-line">
	<th><?php echo wp_kses_post( $package_name ); ?></th>
	<td data-title="<?php echo esc_attr( wp_strip_all_tags( $package_name ) ); ?>">
		<?php
		// A plain line (the options with their styling are in the section beside the customer details).
		$bulcommerce_cost = (float) $bulcommerce_chosen->get_cost();
		$bulcommerce_tax  = (float) array_sum( (array) $bulcommerce_chosen->get_taxes() );
		$bulcommerce_incl = WC()->cart && WC()->cart->display_prices_including_tax();
		$bulcommerce_meta = $bulcommerce_chosen->get_meta_data();
		// The method's own title: its label also carries the price, which is printed next to it.
		$bulcommerce_name = (string) ( $bulcommerce_meta['_bulcom_title'] ?? '' ) ?: wp_strip_all_tags( $bulcommerce_chosen->get_label() );
		echo '<span class="bulcom-shipping-line__name">' . esc_html( $bulcommerce_name ) . '</span> ';
		$bulcommerce_fee = (float) ( $bulcommerce_meta['_bulcom_courier_fee'] ?? 0 );
		if ( 'yes' === ( $bulcommerce_meta['_bulcom_receiver_pays'] ?? '' ) && $bulcommerce_fee > 0 ) {
			// Paid to the courier on delivery: the expected fee, not "free" and not "not calculated" (a fee to
			// show beats "pending"). The "≈" marker follows the price source and the shop's setting, exactly as
			// the delivery-option list does, so the two never contradict each other.
			$bulcommerce_estimated = \BulCommerce\Shipping\Quote::SOURCE_LIVE !== (string) ( $bulcommerce_meta['_bulcom_price_source'] ?? '' )
				|| 'yes' === (string) ( $bulcommerce_meta['_bulcom_estimate'] ?? '' );
			$bulcommerce_price     = \BulCommerce\Shipping\ReceiverFee::approx( $bulcommerce_estimated ) . wc_price( $bulcommerce_fee );
		} elseif ( 'yes' === ( $bulcommerce_meta['_bulcom_pending'] ?? '' ) ) {
			$bulcommerce_price = esc_html__( 'Not calculated yet', 'bulcommerce' );
		} else {
			$bulcommerce_price = $bulcommerce_cost > 0 ? wc_price( $bulcommerce_incl ? $bulcommerce_cost + $bulcommerce_tax : $bulcommerce_cost ) : esc_html__( 'Free', 'bulcommerce' );
		}
		echo '<strong class="bulcom-shipping-line__price">' . wp_kses_post( $bulcommerce_price ) . '</strong>';
		// What the service is, in the shop's own words - the options list is elsewhere on this
		// checkout, so the order table is where the buyer reads it before paying.
		$bulcommerce_desc = (string) \BulCommerce\Shipping\Checkout\DeliveryDisplay::rate( $bulcommerce_chosen )['desc'];
		if ( '' !== $bulcommerce_desc ) {
			echo '<span class="bulcom-shipping-line__desc">' . esc_html( $bulcommerce_desc ) . '</span>';
		}
		if ( ! empty( $show_package_details ) && ! empty( $package_details ) ) {
			// Which items travel in this parcel, as WooCommerce's own row shows them.
			echo '<p class="woocommerce-shipping-contents"><small>' . esc_html( $package_details ) . '</small></p>';
		}
		?>
	</td>
</tr>
