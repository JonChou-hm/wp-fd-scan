<?php

/**
 * @fs_premium_only
 */

namespace SrwVendor;

//phpcs:disable
use SrwVendor\Core\FormRenderer\FieldRenderer;
use SrwVendor\Core\Helpers\Statuses;
\defined('ABSPATH') || exit;
/**
 * @var WC_Order      $order
 * @var FieldRenderer $fields
 * @var string        $show_shipping
 */
if (!$order) {
    return;
}
$order_items = $order->get_items();
$refund_meta = $order->get_meta('wpsp_srw_request_data');
$request_status = $order->get_meta('wpsp_srw_request_status');
$request_note = $order->get_meta('wpsp_srw_request_note');
if (\in_array($request_status, Statuses::get_final_statuses(), \true)) {
    ?>
	<h2><?php 
    \printf(\esc_html__('Refund status: %s', 'smart-refunds-returns-for-woocommerce'), Statuses::get_status_label($request_status));
    ?></h2>
	<?php 
    if (!empty($request_note)) {
        ?>
		<p><?php 
        echo \wp_kses_post($request_note);
        ?></p>
	<?php 
    }
}
?>
<form method="post" class="refund-front-form" action="" enctype="multipart/form-data">
	<section id="wpsp_srw_table" class="woocommerce-refund-details">
		<?php 
\do_action('wpsp_srw/code/user-account/before-refund-table', $order);
?>
		<div class="woocommerce-table-refund-details-wrapper">
			<table class="woocommerce-table woocommerce-table-refund-details">
				<thead>
				<tr>
					<th class="product-name"><?php 
\esc_html_e('Product', 'smart-refunds-returns-for-woocommerce');
?></th>
					<th class="item-cost"><?php 
\esc_html_e('Cost', 'smart-refunds-returns-for-woocommerce');
?></th>
					<th class="item-total"><?php 
\esc_html_e('Total', 'smart-refunds-returns-for-woocommerce');
?></th>
					<th class="item-qty"><?php 
\esc_html_e('Quantity to refund', 'smart-refunds-returns-for-woocommerce');
?></th>
					<th class="item-total"><?php 
\esc_html_e('Declared refund total', 'smart-refunds-returns-for-woocommerce');
?></th>
				</tr>
				</thead>
				<tbody>
				<?php 
$total_qty = 0;
$total_refund_sum = 0.0;
foreach ($order_items as $item_id => $item) {
    /**
     * @var WC_Order_Item_Product $item
     */
    $product = $item->get_product();
    $purchase_note = $product ? $product->get_purchase_note() : '';
    $qty = $item->get_quantity();
    $refunded_qty = $order->get_qty_refunded_for_item($item_id);
    if ($refunded_qty) {
        $qty = $qty - $refunded_qty * -1;
    }
    $total_qty += $qty;
    $total_refund_sum += $order->get_item_total($item, \true);
    $item_total = $item->get_total() + $item->get_total_tax();
    ?>
					<tr class="product_item">
						<td class="item-name">
							<?php 
    $item_name = \wp_kses_post($item->get_name());
    if ($product) {
        ?>
								<a href="<?php 
        echo \esc_url($product->get_permalink());
        ?>">
									<?php 
        echo $item_name;
        ?>
								</a>
							<?php 
    } else {
        ?>
								<?php 
        echo $item_name;
        ?>
							<?php 
    }
    ?>
						</td>
						<td class="item-cost">
							<?php 
    echo \wc_price($order->get_item_total($item, \true), ['currency' => $order->get_currency()]);
    ?>
						</td>
						<td class="item-total">
							<?php 
    echo \wc_price($item_total, ['currency' => $order->get_currency()]);
    // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    ?>
						</td>
						<td class="item-qty" style="width:160px;">
							<?php 
    if ($qty < 1) {
        ?>
								<span class="refunded-icon" style="vertical-align: bottom;">
									<svg stroke="currentColor" fill="currentColor" stroke-width="0" viewBox="0 0 512 512" height="12px" width="12px" xmlns="http://www.w3.org/2000/svg">
										<path
											d="M212.333 224.333H12c-6.627 0-12-5.373-12-12V12C0 5.373 5.373 0 12 0h48c6.627 0 12 5.373 12 12v78.112C117.773 39.279 184.26 7.47 258.175 8.007c136.906.994 246.448 111.623 246.157 248.532C504.041 393.258 393.12 504 256.333 504c-64.089 0-122.496-24.313-166.51-64.215-5.099-4.622-5.334-12.554-.467-17.42l33.967-33.967c4.474-4.474 11.662-4.717 16.401-.525C170.76 415.336 211.58 432 256.333 432c97.268 0 176-78.716 176-176 0-97.267-78.716-176-176-176-58.496 0-110.28 28.476-142.274 72.333h98.274c6.627 0 12 5.373 12 12v48c0 6.627-5.373 12-12 12z"></path>
									</svg>
								</span>
								<?php 
        \esc_html_e('Refunded', 'smart-refunds-returns-for-woocommerce');
        ?>
							<?php 
    } else {
        ?>
								<label>
									<input
										class="qty-input"
										step="1"
										type="number"
										min="0"
										max="<?php 
        echo \esc_attr($qty);
        ?>"
										value="0"
										name="wpsp_srw_form[items][<?php 
        echo \esc_attr($item_id);
        ?>][qty]"
										data-item-price="<?php 
        echo \esc_attr($order->get_item_total($item, \true));
        ?>"
										data-item-total="<?php 
        echo \esc_attr($item_total);
        ?>"
									/>
								</label>
								<span class="product-quantity"><?php 
        \printf('&times;&nbsp;%s', $qty);
        ?></span>
							<?php 
    }
    ?>
						</td>
						<td class="item-total">
							<span class="item-total-refund-qty">
							<?php 
    if ($qty < 1) {
        echo '-';
    } else {
        echo \wc_price($item_total, ['currency' => $order->get_currency()]);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
    }
    ?>
							</span>
						</td>
					</tr>
				<?php 
}
?>
				<?php 
$shipping_total = 0;
if ($show_shipping === 'yes') {
    $shipping_items = $order->get_items('shipping');
    foreach ($shipping_items as $shipping_item) {
        /**
         * @var WC_Order_Item_Shipping $shipping_item
         */
        $refunded = \false;
        $shipping_total = (float) $shipping_item->get_total() + (float) $shipping_item->get_total_tax();
        $refunded_shipping_qty = $order->get_qty_refunded_for_item($shipping_item->get_id(), 'shipping');
        if ($refunded_shipping_qty === 1) {
            $total_qty += 0;
            $refunded = \true;
        } elseif ($shipping_total > 0) {
            $total_qty += \abs($shipping_item->get_quantity());
        }
        if ($shipping_total > 0) {
            $total_refund_sum += $shipping_total;
        }
        ?>
						<tr class="shipping-item">
							<td><?php 
        \printf(\esc_html__('Shipping: %s', 'smart-refunds-returns-for-woocommerce'), $shipping_item->get_name());
        ?></td>
							<td><?php 
        echo \wc_price($shipping_total, ['currency' => $order->get_currency()]);
        ?></td>
							<td><?php 
        echo \wc_price($shipping_total, ['currency' => $order->get_currency()]);
        ?></td>
							<td class="item-qty">
								<?php 
        if ($refunded) {
            ?>
									<span class="refunded-icon" style="vertical-align: bottom;">
									<svg stroke="currentColor" fill="currentColor" stroke-width="0" viewBox="0 0 512 512" height="12px" width="12px" xmlns="http://www.w3.org/2000/svg">
										<path
											d="M212.333 224.333H12c-6.627 0-12-5.373-12-12V12C0 5.373 5.373 0 12 0h48c6.627 0 12 5.373 12 12v78.112C117.773 39.279 184.26 7.47 258.175 8.007c136.906.994 246.448 111.623 246.157 248.532C504.041 393.258 393.12 504 256.333 504c-64.089 0-122.496-24.313-166.51-64.215-5.099-4.622-5.334-12.554-.467-17.42l33.967-33.967c4.474-4.474 11.662-4.717 16.401-.525C170.76 415.336 211.58 432 256.333 432c97.268 0 176-78.716 176-176 0-97.267-78.716-176-176-176-58.496 0-110.28 28.476-142.274 72.333h98.274c6.627 0 12 5.373 12 12v48c0 6.627-5.373 12-12 12z"></path>
									</svg>
								</span>
									<?php 
            \esc_html_e('Refunded', 'smart-refunds-returns-for-woocommerce');
            ?>
								<?php 
        } else {
            ?>
									<?php 
            if ($shipping_total > 0) {
                ?>
										<label>
											<input
												class="qty-input"
												type="checkbox"
												value="1"
												name="wpsp_srw_form[items][<?php 
                echo $shipping_item->get_id();
                ?>][qty]"
												data-item-price="<?php 
                echo \esc_attr((float) $shipping_item->get_total() + (float) $shipping_item->get_total_tax());
                ?>"
											/>
										</label>
									<?php 
            }
            ?>
								<?php 
        }
        ?>
							</td>
							<td><span class="item-total-refund-qty">
							<?php 
        if ($refunded) {
            echo '-';
        } else {
            echo \wc_price(0, ['currency' => $order->get_currency()]);
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped
        }
        ?>
														</span></td>
						</tr>
						<?php
    }
}
// Extra fees charged on the order, selectable when the shop allows it.
if (isset($show_fees) && 'yes' === $show_fees) {
    foreach ($order->get_items('fee') as $fee_item) {
        /** @var \WC_Order_Item_Fee $fee_item */
        $fee_total = (float) $fee_item->get_total() + (float) $fee_item->get_total_tax();
        if ($fee_total <= 0) {
            continue;
        }
        $total_qty += 1;
        $total_refund_sum += $fee_total;
        ?>
					<tr class="fee-item">
						<td><?php \printf(\esc_html__('Fee: %s', 'smart-refunds-returns-for-woocommerce'), \esc_html($fee_item->get_name())); ?></td>
						<td><?php echo \wc_price($fee_total, ['currency' => $order->get_currency()]); ?></td>
						<td><?php echo \wc_price($fee_total, ['currency' => $order->get_currency()]); ?></td>
						<td class="item-qty">
							<label>
								<input
									class="qty-input"
									type="checkbox"
									value="1"
									name="wpsp_srw_form[items][<?php echo \esc_attr($fee_item->get_id()); ?>][qty]"
									data-item-price="<?php echo \esc_attr($fee_total); ?>"
								/>
							</label>
						</td>
						<td><span class="item-total-refund-qty"><?php echo \wc_price(0, ['currency' => $order->get_currency()]); ?></span></td>
					</tr>
					<?php
    }
}
?>
				<tr>
					<td></td>
					<td></td>
					<td></td>
					<td>
						<input type="hidden" id="refund-total-qty-input" value="0" name="wpsp_srw_form[total_refund_qty]"/>
					</td>
					<td><span class="refund-total-calc"><?php 
echo \wc_price(0, ['currency' => $order->get_currency()]);
// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped 
?></span></td>
				</tr>
				</tbody>
			</table>
		</div>
		<p class="check-all-button">
			<button type="button"
					data-text-check="<?php 
\esc_attr_e('Check all', 'smart-refunds-returns-for-woocommerce');
?>"
					data-text-uncheck="<?php 
\esc_attr_e('Uncheck all', 'smart-refunds-returns-for-woocommerce');
?>"
					class="button check"
			>
				<?php 
\esc_html_e('Check all', 'smart-refunds-returns-for-woocommerce');
?>

			</button>
		</p>

		<?php 
\do_action('wpsp_srw/code/user-account/after-refund-table', $order);
?>
		<div class="srw-request-form">
			<?php 
echo $fields->output();
?>
		</div>
		<p class="submit">
			<input type="submit" name="wpsp_srw_form[request_refund]" value="<?php 
\esc_attr_e('Confirm cancellation', 'smart-refunds-returns-for-woocommerce');
?>"">
			<?php 
\wp_nonce_field('wpsp_srw_request_send', 'wpsp_srw_form[wpsp_srw_request]');
?>
		</p>
		<?php 
\do_action('wpsp_srw/code/user-account/after-request-form', $order, $fields);
?>
	</section>
</form>
<?php 
