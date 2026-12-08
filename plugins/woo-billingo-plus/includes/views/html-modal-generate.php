<?php
if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

$prograss_bar_text = array(
	'total' => array(
		'singular' => __( 'One in total', 'wc-billingo-plus' ),
		/* translators: %d: Total number of orders */
		'plural' => __( '%d in total', 'wc-billingo-plus' ),
	),
	'current' => array(
		'default' => __( '1 invoice generating', 'wc-billingo-plus' ),
		'singular' => __( '1 invoice generated', 'wc-billingo-plus' ),
		/* translators: %d: Number of generated invoices */
		'plural' => __( '%d invoices generated', 'wc-billingo-plus' ),
	),
	'selected' => array(
		'singular' => __( 'One order selected', 'wc-billingo-plus' ),
		/* translators: %d: Number of selected orders */
		'plural' => __( '%d orders selected', 'wc-billingo-plus' ),
	)
);

$prograss_bar_text_json = wp_json_encode( $prograss_bar_text );
$prograss_bar_text_attr = function_exists( 'wc_esc_json' ) ? wc_esc_json( $prograss_bar_text_json ) : _wp_specialchars( $prograss_bar_text_json, ENT_QUOTES, 'UTF-8', true );

$document_types = array(
	'invoice' => esc_html__('Invoice','wc-billingo-plus'),
	'proform' => esc_html__('Proforma invoice','wc-billingo-plus'),
	'deposit' => esc_html__('Deposit invoice','wc-billingo-plus'),
	'void' => esc_html__('Reverse invoice','wc-billingo-plus'),
);

$titles = array(
	'generator' => esc_html__('Generate documents','wc-billingo-plus'),
	'invoice' => esc_html__('Generate invoices','wc-billingo-plus'),
	'download' => esc_html__('Print & Download documents','wc-billingo-plus'),
);
$titles_json = wp_json_encode( $titles );
$titles_attr = function_exists( 'wc_esc_json' ) ? wc_esc_json( $titles_json ) : _wp_specialchars( $titles_json, ENT_QUOTES, 'UTF-8', true );

?>

<script type="text/template" id="tmpl-wc-billingo-plus-modal-generate">
	<div class="wc-backbone-modal wc-billingo-plus-modal-generate">
		<div class="wc-backbone-modal-content">
			<section class="wc-backbone-modal-main" role="main">
				<header class="wc-backbone-modal-header">
					<h1 data-titles="<?php echo esc_attr( $titles_json ); ?>"><?php esc_html_e('Generate invoices', 'wc-billingo-plus'); ?></h1>
					<button class="modal-close modal-close-link dashicons dashicons-no-alt">
						<span class="screen-reader-text"><?php esc_html_e( 'Close modal panel', 'wc-billingo-plus' ); ?></span>
					</button>
				</header>
				<article>

					<div class="wc-billingo-plus-modal-generate-form">
						<div class="wc-billingo-plus-modal-generate-form-options">
							<label><?php esc_html_e('Document type','wc-billingo-plus'); ?></label>
							<div class="wc-billingo-plus-modal-generate-form-options-type">
							<?php foreach($document_types as $type => $label): ?>
								<label for="wc_billingo_plus_bulk_invoice_<?php echo esc_attr($type); ?>">
									<input type="radio" name="bulk_invoice_type" id="wc_billingo_plus_bulk_invoice_<?php echo esc_attr($type); ?>" value="<?php echo esc_attr($type); ?>" <?php checked( 'invoice', $type); ?> />
									<span><?php echo esc_html($label); ?></span>
								</label>
							<?php endforeach; ?>
							</div>
						</div>
						<div class="wc-billingo-plus-modal-generate-form-options wc-billingo-plus-modal-generate-form-options-group">
							<div class="hidden-if-void">
								<label for="wc_billingo_plus_bulk_invoice_deadline"><?php esc_html_e('Payment deadline','wc-billingo-plus'); ?>(<?php esc_html_e('day', 'wc-billingo-plus'); ?>)</label>
								<input type="number" id="wc_billingo_plus_bulk_invoice_deadline" value="<?php echo absint(WC_Billingo_Plus()->get_option('payment_deadline', '0')); ?>" />
							</div>
							<div class="hidden-if-void">
								<label for="wc_billingo_plus_bulk_invoice_completed"><?php esc_html_e('Completion date','wc-billingo-plus'); ?></label>
								<input type="text" class="date-picker" id="wc_billingo_plus_bulk_invoice_completed" maxlength="10" value="<?php echo esc_attr( gmdate('Y-m-d') ); ?>" pattern="[0-9]{4}-(0[1-9]|1[012])-(0[1-9]|1[0-9]|2[0-9]|3[01])">
							</div>
							<?php if(count(WC_Billingo_Plus()->get_billingo_accounts()) > 1): ?>
							<div>
								<label for="wc_billingo_plus_bulk_invoice_account"><?php esc_html_e('Billingo account','wc-billingo-plus'); ?></label>
								<select id="wc_billingo_plus_bulk_invoice_account">
									<?php foreach (WC_Billingo_Plus()->get_billingo_accounts() as $account_key => $account_name): ?>
										<option value="<?php echo esc_attr($account_key); ?>" <?php selected( WC_Billingo_Plus()->get_option('agent_key', ''), $account_key); ?>><?php echo esc_html($account_name); ?> - <?php echo esc_html( substr( $account_key, 0, 16 ) ); ?>...</option>
									<?php endforeach; ?>
								</select>
							</div>
							<?php endif; ?>
						</div>
						<div class="wc-billingo-plus-modal-generate-form-options hidden-if-void">
							<label for="wc_billingo_plus_bulk_invoice_note"><?php esc_html_e('Note','wc-billingo-plus'); ?></label>
							<textarea id="wc_billingo_plus_bulk_invoice_note" placeholder="<?php esc_html_e('Here you can override the note specified in settings','wc-billingo-plus'); ?>"></textarea>
						</div>
					</div>

					<div class="wc-billingo-plus-modal-generate-download-type">
						<?php foreach($document_types as $type => $label): ?>
							<label for="wc_billingo_plus_generate_download_type_<?php echo esc_attr($type); ?>">
								<input type="checkbox" name="bulk_download_type" id="wc_billingo_plus_generate_download_type_<?php echo esc_attr($type); ?>" value="<?php echo esc_attr($type); ?>" <?php checked( 'invoice', $type); ?> />
								<span><?php echo esc_html($label); ?></span>
							</label>
						<?php endforeach; ?>		
					</div>

					<table class="wc-billingo-plus-modal-generate-table">
						<thead>
							<tr>
								<th class="cell-checkbox"><input class="wc-billingo-plus-modal-generate-selectall" type="checkbox" checked></th>
								<th><?php esc_html_e('Order', 'wc-billingo-plus'); ?></th>
								<th><?php esc_html_e('Billing address', 'wc-billingo-plus'); ?></th>
								<th><?php esc_html_e('Document', 'wc-billingo-plus'); ?></th>
							</tr>
						</thead>
						<tbody></tbody>
					</table>
				</article>
				<footer class="wc-billingo-plus-modal-generate-footer-form">
					<div class="inner">
						<p><span class="wc-billingo-plus-modal-generate-progress-bar-text-selected"></span></p>
						<a href="#" class="button button-primary wc-billingo-plus-modal-generate-button-next"><?php esc_html_e('Generate documents', 'wc-billingo-plus'); ?></a>
					</div>
				</footer>
				<footer class="wc-billingo-plus-modal-generate-footer-progress">
					<div class="inner">
						<div class="wc-billingo-plus-modal-generate-progress-pending">
							<p><?php esc_html_e('Invoices are currently generating, just a sec...', 'wc-billingo-plus'); ?></p>
							<div class="wc-billingo-plus-modal-generate-progress">
								<div class="wc-billingo-plus-modal-generate-progress-bar">
									<div class="wc-billingo-plus-modal-generate-progress-bar-inner"></div>
								</div>
								<div class="wc-billingo-plus-modal-generate-progress-bar-text" data-labels="<?php echo esc_attr( $prograss_bar_text_json ); ?>">
									<span class="wc-billingo-plus-modal-generate-progress-bar-text-current"></span>
									<span class="wc-billingo-plus-modal-generate-progress-bar-text-total"></span>
								</div>
							</div>
						</div>
						<div class="wc-billingo-plus-modal-generate-progress-buttons">
							<a href="#" class="button wc-billingo-plus-modal-generate-button-download"><?php esc_html_e('Download', 'wc-billingo-plus'); ?></a>
							<a href="#" class="button button-primary wc-billingo-plus-modal-generate-button-print"><?php esc_html_e('Print', 'wc-billingo-plus'); ?></a>
						</div>
					</div>
				</footer>
				<footer class="wc-billingo-plus-modal-generate-footer-download">
					<div class="inner">
						<a href="#" class="button wc-billingo-plus-modal-generate-button-download"><?php esc_html_e('Download', 'wc-billingo-plus'); ?></a>
						<a href="#" class="button button-primary wc-billingo-plus-modal-generate-button-print"><?php esc_html_e('Print', 'wc-billingo-plus'); ?></a>
					</div>
				</footer>
			</section>
		</div>
	</div>
	<div class="wc-backbone-modal-backdrop modal-close"></div>
</script>

<script type="text/html" id="wc_billingo_plus_modal_generate_sample_row">
	<tr>
		<td class="cell-checkbox"><input type="checkbox" name="order_ids[]" checked></td>
		<td class="cell-order-number">
			<strong></strong> <span></span>
		</td>
		<td class="cell-address">
			<div class="cell-address-inside">
				<i class="wc-billingo-plus-provider-icon"></i>
				<span></span>
			</div>
		</td>
		<td class="cell-documents">
			<div class="cell-documents-content">
				<span class="wc-billingo-plus-modal-generate-document-error"><span class="dashicons dashicons-warning"></span> <?php esc_html_e('Unable to generate invoice', 'wc-billingo-plus'); ?></span>
				<span class="wc-billingo-plus-modal-generate-loading-indicator"><?php esc_html_e('Generating...', 'wc-billingo-plus'); ?></span>
				<div class="wc-billingo-plus-modal-generate-documents"></div>
				<a href="#" class="wc-billingo-plus-modal-generate-document-print">
					<span class="dashicons dashicons-printer"></span>
				</a>
			</div>
		</td>
	</tr>
</script>