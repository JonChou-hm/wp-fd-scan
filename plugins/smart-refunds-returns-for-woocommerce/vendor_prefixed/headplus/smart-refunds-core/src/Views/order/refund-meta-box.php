<?php

namespace SrwVendor;

//phpcs:disable
/**
 * @template refund-meta-box.php
 * @var WC_Order $order ;
 */
use SrwVendor\Core\FormRenderer\FieldRenderer;
use SrwVendor\Core\FormRenderer\FormValuesRenderer;
use SrwVendor\Core\Helpers\Statuses;

// A completed return is read-only. The wrapper class greys the controls out;
// the real enforcement lives in Ajax::create_refund(), which ignores item and
// form changes while the request is locked.
$srw_is_locked = Statuses::is_locked((string) $order->get_meta('wpsp_srw_request_status'));
?>
<div class="panel-wrap woocommerce<?php echo $srw_is_locked ? ' srw-locked' : ''; ?>">
	<div id="refund_data" class="panel woocommerce-refund-data">
		<div class="flex-wrapper">
			<div class="col col-table">
				<?php 
require_once __DIR__ . '/refund-table.php';
?>
			</div>
			<div class="col col-request">
				<h2><?php
\esc_html_e('Refund Form', 'smart-refunds-returns-for-woocommerce');
?></h2>
				<?php
$request_data = $order->get_meta('wpsp_srw_request_data');
$request_data = is_array($request_data) ? $request_data : [];

// Uploaded files stay read-only - the AJAX save is a serialised post and cannot
// carry files. Every other field is rendered as a real input, pre-filled with
// the customer's answer, so staff can correct it or fill it in for a request
// that arrived by phone.
$uploads = (new FormValuesRenderer())->output_uploads($order);
$editable = (new FieldRenderer())->output($request_data, \true);

if ('' !== $editable || '' !== $uploads) {
    ?>
					<p class="description"><?php
    \esc_html_e('These are the customer\'s answers. You can edit them, and change the quantities in the table, then save with the button below.', 'smart-refunds-returns-for-woocommerce');
    ?></p>
					<?php
    echo $uploads;
    echo '<div class="srw-admin-form-fields">' . $editable . '</div>';
} else {
    ?>
					<p class="description">
						<?php
    \printf(\esc_html__('The return form has not been created yet, you can do it %1$shere &rarr;%2$s', 'smart-refunds-returns-for-woocommerce'), '<a href="' . \admin_url('admin.php?page=wc-settings&tab=smart_refunds&section=form') . '"><strong>', '</strong></a>');
    ?>
					</p>
					<?php
}
require_once __DIR__ . '/table-footer.php';
?>
			</div>
		</div>
	</div>
</div>
<?php 
