<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Payment detail page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payment_View_Page
 */
class NXTAF_Payment_View_Page {

	/**
	 * Render the payment detail page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$context           = isset( $view_data['context'] ) && is_array( $view_data['context'] ) ? $view_data['context'] : array();
		$payment           = isset( $context['payment'] ) && is_array( $context['payment'] ) ? $context['payment'] : array();
		$affiliate         = isset( $context['affiliate'] ) && is_array( $context['affiliate'] ) ? $context['affiliate'] : array();
		$items             = isset( $context['items'] ) && is_array( $context['items'] ) ? $context['items'] : array();
		$payment_methods   = isset( $view_data['payment_methods'] ) && is_array( $view_data['payment_methods'] ) ? $view_data['payment_methods'] : array();
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_payments_page_slug();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'View Payment', 'nxt-affiliate' );
		$admin_notice      = isset( $view_data['admin_notice'] ) && is_array( $view_data['admin_notice'] ) ? $view_data['admin_notice'] : array();
		$back_url          = add_query_arg( array( 'page' => $page_slug ), admin_url( 'admin.php' ) );
		$create_url        = add_query_arg( array( 'page' => $page_slug, 'action' => 'create' ), admin_url( 'admin.php' ) );
		$available_actions = isset( $payment['available_actions'] ) && is_array( $payment['available_actions'] ) ? $payment['available_actions'] : array();
		$payment_id        = isset( $payment['id'] ) ? absint( $payment['id'] ) : 0;
		$is_draft_editable = ! empty( $payment['is_draft_editable'] );
		?>
		<div class="wrap nxtaf-payments-shell">
			<div class="nxtaf-payments-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php esc_html_e( 'Review the payout batch amounts, settlement info, and the exact commissions included in this affiliate payment.', 'nxt-affiliate' ); ?>
					</p>
				</div>
				<div class="nxtaf-payments-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Payments', 'nxt-affiliate' ); ?></a>
					<a class="button" href="<?php echo esc_url( $create_url ); ?>"><?php esc_html_e( 'Create Payment', 'nxt-affiliate' ); ?></a>
				</div>
			</div>

			<div id="nxtaf-payments-notice" class="notice" hidden>
				<p class="nxtaf-admin-notice__message"></p>
			</div>

			<?php if ( ! empty( $admin_notice['message'] ) ) : ?>
				<div class="notice notice-<?php echo esc_attr( 'error' === $admin_notice['type'] ? 'error' : 'success' ); ?> is-dismissible">
					<p><?php echo esc_html( $admin_notice['message'] ); ?></p>
				</div>
			<?php endif; ?>

			<div class="nxtaf-payments-sections">
				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Summary', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-payments-grid">
						<?php self::render_detail_row( __( 'Payment Number', 'nxt-affiliate' ), isset( $payment['payment_number'] ) ? $payment['payment_number'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_status_row( __( 'Status', 'nxt-affiliate' ), isset( $payment['status'] ) ? $payment['status'] : '', isset( $payment['status_label'] ) ? $payment['status_label'] : __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Affiliate', 'nxt-affiliate' ), isset( $payment['affiliate_label'] ) ? $payment['affiliate_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Created Date', 'nxt-affiliate' ), isset( $payment['created_at_display'] ) ? $payment['created_at_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Paid At', 'nxt-affiliate' ), isset( $payment['paid_at_display'] ) ? $payment['paid_at_display'] : '', __( 'Not paid yet', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Amounts', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-payments-grid">
						<?php self::render_detail_row( __( 'Gross Amount', 'nxt-affiliate' ), isset( $payment['gross_display'] ) ? $payment['gross_display'] : '', __( 'Unavailable', 'nxt-affiliate' ), 'nxtaf-payment-amount nxtaf-payment-amount--gross' ); ?>
						<?php self::render_detail_row( __( 'Adjustment Amount', 'nxt-affiliate' ), isset( $payment['adjustment_display'] ) ? $payment['adjustment_display'] : '', __( 'Unavailable', 'nxt-affiliate' ), 'nxtaf-payment-amount nxtaf-payment-amount--adjustment' ); ?>
						<?php self::render_detail_row( __( 'Net Amount', 'nxt-affiliate' ), isset( $payment['net_display'] ) ? $payment['net_display'] : '', __( 'Unavailable', 'nxt-affiliate' ), 'nxtaf-payment-amount nxtaf-payment-amount--net' ); ?>
						<?php self::render_detail_row( __( 'Currency', 'nxt-affiliate' ), isset( $payment['currency'] ) ? $payment['currency'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Payment Info', 'nxt-affiliate' ); ?></h2>
					<?php if ( $is_draft_editable ) : ?>
						<p class="description"><?php esc_html_e( 'While this payout remains in Draft, you can update the payment method, adjustment amount, and draft note. If you change the adjustment amount, a new adjustment reason will be required before saving.', 'nxt-affiliate' ); ?></p>
						<form id="nxtaf-payment-draft-form" class="nxtaf-payment-draft-form" data-payment-id="<?php echo esc_attr( (string) $payment_id ); ?>" data-original-adjustment="<?php echo esc_attr( isset( $payment['adjustment_raw'] ) ? $payment['adjustment_raw'] : '0.00' ); ?>">
							<div class="nxtaf-payments-grid">
								<div class="nxtaf-payments-field">
									<label for="nxtaf-draft-payment-method"><strong><?php esc_html_e( 'Payment Method', 'nxt-affiliate' ); ?></strong></label>
									<select id="nxtaf-draft-payment-method" name="payment_method">
										<option value=""><?php esc_html_e( 'Select a payment method', 'nxt-affiliate' ); ?></option>
										<?php foreach ( $payment_methods as $method_key => $method_label ) : ?>
											<option value="<?php echo esc_attr( $method_key ); ?>" <?php selected( isset( $payment['payment_method_raw'] ) ? $payment['payment_method_raw'] : '', $method_key ); ?>><?php echo esc_html( $method_label ); ?></option>
										<?php endforeach; ?>
									</select>
								</div>
								<div class="nxtaf-payments-field">
									<label for="nxtaf-draft-adjustment-amount"><strong><?php esc_html_e( 'Adjustment Amount', 'nxt-affiliate' ); ?></strong></label>
									<input type="text" id="nxtaf-draft-adjustment-amount" name="adjustment_amount" inputmode="decimal" autocomplete="off" value="<?php echo esc_attr( isset( $payment['adjustment_raw'] ) ? $payment['adjustment_raw'] : '0.00' ); ?>" />
								</div>
							</div>
							<div class="nxtaf-payments-stack">
								<div class="nxtaf-payments-field">
									<label for="nxtaf-draft-notes"><strong><?php esc_html_e( 'Draft Note', 'nxt-affiliate' ); ?></strong></label>
									<textarea id="nxtaf-draft-notes" name="notes" rows="4"><?php echo esc_textarea( isset( $payment['notes_raw'] ) ? $payment['notes_raw'] : '' ); ?></textarea>
								</div>
							</div>
						</form>
						<?php if ( ! empty( $payment['adjustment_reason'] ) ) : ?>
							<div class="nxtaf-payments-stack">
								<div class="nxtaf-payments-detail">
									<strong><?php esc_html_e( 'Current Adjustment Reason', 'nxt-affiliate' ); ?></strong>
									<div><?php echo esc_html( $payment['adjustment_reason'] ); ?></div>
								</div>
							</div>
						<?php endif; ?>
						<div class="nxtaf-payments-section__actions">
							<button type="submit" form="nxtaf-payment-draft-form" class="button button-primary"><?php esc_html_e( 'Save Draft Changes', 'nxt-affiliate' ); ?></button>
						</div>
					<?php else : ?>
						<div class="nxtaf-payments-grid">
							<?php self::render_detail_row( __( 'Payment Method', 'nxt-affiliate' ), isset( $payment['method_label'] ) ? $payment['method_label'] : '', __( 'Not set yet', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Reference Number', 'nxt-affiliate' ), isset( $payment['reference_number'] ) ? $payment['reference_number'] : '', __( 'Not recorded yet', 'nxt-affiliate' ) ); ?>
							<?php self::render_detail_row( __( 'Paid By', 'nxt-affiliate' ), isset( $payment['paid_by_label'] ) ? $payment['paid_by_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						</div>
						<?php if ( ! empty( $payment['adjustment_reason'] ) ) : ?>
							<div class="nxtaf-payments-stack">
								<div class="nxtaf-payments-detail">
									<strong><?php esc_html_e( 'Adjustment Reason', 'nxt-affiliate' ); ?></strong>
									<div><?php echo esc_html( $payment['adjustment_reason'] ); ?></div>
								</div>
							</div>
						<?php endif; ?>
						<?php if ( 'hold' === ( isset( $payment['status'] ) ? $payment['status'] : '' ) || ! empty( $payment['hold_reason'] ) ) : ?>
							<div class="nxtaf-payments-stack">
								<div class="nxtaf-payments-detail">
									<strong><?php esc_html_e( 'Hold Reason', 'nxt-affiliate' ); ?></strong>
									<div><?php echo esc_html( ! empty( $payment['hold_reason'] ) ? $payment['hold_reason'] : __( 'Not provided.', 'nxt-affiliate' ) ); ?></div>
								</div>
							</div>
						<?php endif; ?>
						<div class="nxtaf-payments-stack">
							<div class="nxtaf-payments-detail">
								<strong><?php esc_html_e( 'Notes', 'nxt-affiliate' ); ?></strong>
								<div><?php echo esc_html( ! empty( $payment['notes'] ) ? (string) $payment['notes'] : __( 'No internal notes recorded.', 'nxt-affiliate' ) ); ?></div>
							</div>
						</div>
					<?php endif; ?>
				</section>

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Included Commissions', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-table-wrap">
						<table class="wp-list-table widefat striped table-view-list nxtaf-table nxtaf-payment-items-table">
							<thead>
								<tr>
									<th><?php esc_html_e( 'Commission Number', 'nxt-affiliate' ); ?></th>
									<th><?php esc_html_e( 'Order ID', 'nxt-affiliate' ); ?></th>
									<th><?php esc_html_e( 'Amount', 'nxt-affiliate' ); ?></th>
									<th><?php esc_html_e( 'Status', 'nxt-affiliate' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $items ) ) : ?>
									<tr>
										<td colspan="4" class="nxtaf-empty-state"><?php esc_html_e( 'No commission items were found for this payment.', 'nxt-affiliate' ); ?></td>
									</tr>
								<?php else : ?>
									<?php foreach ( $items as $item ) : ?>
										<tr>
											<td><?php echo esc_html( isset( $item['commission_number'] ) ? $item['commission_number'] : '' ); ?></td>
											<td>
												<?php if ( ! empty( $item['order_edit_url'] ) ) : ?>
													<a href="<?php echo esc_url( $item['order_edit_url'] ); ?>"><?php echo esc_html( isset( $item['order_id'] ) ? (string) $item['order_id'] : '' ); ?></a>
												<?php else : ?>
													<?php echo esc_html( isset( $item['order_id'] ) ? (string) $item['order_id'] : '' ); ?>
												<?php endif; ?>
											</td>
											<td>
												<?php if ( ! empty( $item['has_partial_refund'] ) ) : ?>
													<span class="nxtaf-payment-partial-flag"><?php esc_html_e( 'Partial Refund', 'nxt-affiliate' ); ?></span><br />
												<?php endif; ?>
												<?php echo esc_html( isset( $item['amount_display'] ) ? $item['amount_display'] : '' ); ?>
											</td>
											<td><span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( isset( $item['commission_status'] ) ? $item['commission_status'] : '' ); ?>"><?php echo esc_html( isset( $item['status_label'] ) ? $item['status_label'] : '' ); ?></span></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>
				</section>
			</div>

			<?php if ( ! empty( $available_actions ) && count( $available_actions ) > 1 ) : ?>
				<div class="nxtaf-payments-page__footer-actions">
					<?php foreach ( $available_actions as $action_key => $action_label ) : ?>
						<?php if ( 'view' === $action_key ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<a
							class="button <?php echo esc_attr( 'cancel' === $action_key ? 'button-secondary nxtaf-button-danger' : 'button-primary' ); ?> nxtaf-payment-action-link"
							href="#"
							data-payment-id="<?php echo esc_attr( (string) $payment_id ); ?>"
							data-action-type="<?php echo esc_attr( $action_key ); ?>"
							data-payment-method="<?php echo esc_attr( isset( $payment['payment_method_raw'] ) ? $payment['payment_method_raw'] : '' ); ?>"
						>
							<?php echo esc_html( $action_label ); ?>
						</a>
					<?php endforeach; ?>
				</div>
			<?php endif; ?>
		</div>
		<?php
	}

	/**
	 * Render one detail row.
	 *
	 * @param string $label Label.
	 * @param string $value Value.
	 * @param string $fallback Fallback text.
	 * @param string $value_class Optional value CSS class.
	 * @return void
	 */
	protected static function render_detail_row( $label, $value, $fallback = '', $value_class = '' ) {
		$display_value = '' !== $value ? $value : $fallback;
		?>
		<div class="nxtaf-payments-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div<?php echo '' !== $value && '' !== $value_class ? ' class="' . esc_attr( $value_class ) . '"' : ''; ?>><?php echo esc_html( $display_value ); ?></div>
		</div>
		<?php
	}

	/**
	 * Render a status row.
	 *
	 * @param string $label Label.
	 * @param string $status_key Status key.
	 * @param string $status_label Status label.
	 * @return void
	 */
	protected static function render_status_row( $label, $status_key, $status_label ) {
		?>
		<div class="nxtaf-payments-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div>
				<span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( $status_key ); ?>">
					<?php echo esc_html( $status_label ); ?>
				</span>
			</div>
		</div>
		<?php
	}
}
