<?php

namespace SrwVendor;

use SrwVendor\Core\FormRenderer\FieldRenderer;
use SrwVendor\Core\Helpers\Statuses;
\defined( 'ABSPATH' ) || exit;
/**
 * @var WC_Order      $order
 * @var FieldRenderer $fields
 */
if ( !$order ) {
    return;
}
$order_items = $order->get_items();
$refund_meta = $order->get_meta( 'wpsp_srw_request_data' );
$refund_status = $order->get_meta( 'wpsp_srw_request_status' );
?>
<div class="srw-refund-order-meta-box-actions">
	<h2><?php 
\esc_html_e( 'Refund status', 'smart-refunds-returns-for-woocommerce' );
?></h2>
	<p class="description">
		<?php 
\esc_html_e( 'Once the refund is verified, add a note, select a status and send the information to the customer.', 'smart-refunds-returns-for-woocommerce' );
?>
	</p>
	<p class="current-status">
		<strong><?php 
\printf( \esc_html__( 'Current refund status: %s.', 'smart-refunds-returns-for-woocommerce' ), \esc_html( Statuses::get_status_label( $refund_status ) ) );
?></strong>
	</p>
<?php 
if ( Statuses::is_locked( $refund_status ) ) {
    // Reopening never e-mails the customer (the hidden send_email box below is
    // left unchecked, so meta-box.js posts send_email=0). It lands on a
    // non-final status: where the silent "In progress" status is available it is
    // the better landing spot, otherwise "Approved" reopens the case just as
    // well. No status picker here on purpose - offering the full list invites a
    // mis-click into a status that would e-mail the customer.
    $srw_reopen_status = Statuses::APPROVED_STATUS;
    ?>
	<p class="description srw-locked-notice">
		<strong><?php 
    \esc_html_e( 'This return is closed, so the items and answers are locked. Reopening unlocks it for editing; the customer is not notified.', 'smart-refunds-returns-for-woocommerce' );
    ?></strong>
	</p>
	<p>
		<input type="hidden" id="wpsp_srw_request_status" name="wpsp_srw_request[status]" value="<?php 
    echo \esc_attr( $srw_reopen_status );
    ?>" />
		<textarea style="display:none;" id="wpsp_srw_request_note" name="wpsp_srw_request[note]"></textarea>
		<input type="checkbox" id="wpsp_srw_send_email" style="display:none;" />
		<button type="button" class="button button-primary srw-refund-button" name="save-requested-data"><?php 
    \esc_html_e( 'Reopen &rarr;', 'smart-refunds-returns-for-woocommerce' );
    ?></button>
		<span class="spinner"></span>
	</p>
	<?php 
} else {
    ?>
	<p>
		<textarea style="width:60%; height: 100px;" id="wpsp_srw_request_note" name="wpsp_srw_request[note]" class="regular-text" placeholder="<?php 
    \esc_attr_e( 'Refund note', 'smart-refunds-returns-for-woocommerce' );
    ?>"></textarea>
	</p>
	<p>
		<select id="wpsp_srw_request_status" name="wpsp_srw_request[status]" class="regular-text">
			<option value="">
			<?php 
    \esc_html_e( '--- select status ---', 'smart-refunds-returns-for-woocommerce' );
    ?>
			</option>
			<?php 
    foreach ( Statuses::get_selectable_statuses() as $status_id => $status_name ) {
        ?>
				<option <?php 
        \selected( $refund_status, $status_id );
        ?> value="<?php 
        echo \esc_attr( $status_id );
        ?>">
					<?php 
        echo \esc_html( $status_name );
        ?></option>
				<?php 
    }
    ?>
		</select>
		<button type="button" class="button button-primary srw-refund-button" name="save-requested-data"><?php 
    \esc_html_e( 'Update &rarr;', 'smart-refunds-returns-for-woocommerce' );
    ?></button>
		<span class="spinner"></span>
	</p>
	<p class="srw-notify-customer">
		<label>
			<input type="checkbox" id="wpsp_srw_send_email" checked="checked"
				data-notifying-statuses="<?php 
    // Which statuses actually have an e-mail, so the box can grey itself out
    // on the silent ones instead of promising a notification that never comes.
    echo \esc_attr( \wp_json_encode( Statuses::get_notifying_statuses() ) );
    ?>" />
			<?php 
    \esc_html_e( 'Notify the customer by email about this change', 'smart-refunds-returns-for-woocommerce' );
    ?>
		</label>
		<span class="description srw-notify-hint"></span>
	</p>
	<?php 
}
?>
</div>
<?php 