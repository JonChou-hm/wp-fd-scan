<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Payment create-workspace page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Payment_Create_Page
 */
class NXTAF_Payment_Create_Page {

	/**
	 * Render the create-payment workspace.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$list              = isset( $view_data['list'] ) && is_array( $view_data['list'] ) ? $view_data['list'] : array();
		$filters           = isset( $view_data['filters'] ) && is_array( $view_data['filters'] ) ? $view_data['filters'] : array();
		$items             = isset( $list['items'] ) && is_array( $list['items'] ) ? $list['items'] : array();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'Create Payments', 'nxt-affiliate' );
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_payments_page_slug();
		$payment_methods   = isset( $view_data['payment_methods'] ) && is_array( $view_data['payment_methods'] ) ? $view_data['payment_methods'] : array();
		$affiliate_options = isset( $view_data['affiliate_options'] ) && is_array( $view_data['affiliate_options'] ) ? $view_data['affiliate_options'] : array();
		$selection_summary = isset( $view_data['selection_summary'] ) && is_array( $view_data['selection_summary'] ) ? $view_data['selection_summary'] : array();
		$admin_notice      = isset( $view_data['admin_notice'] ) && is_array( $view_data['admin_notice'] ) ? $view_data['admin_notice'] : array();
		$back_url          = add_query_arg(
			array(
				'page' => $page_slug,
			),
			admin_url( 'admin.php' )
		);
		?>
		<div class="wrap nxtaf-payments-shell">
			<div class="nxtaf-payments-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php esc_html_e( 'Filter approved unpaid commissions, select the records to settle, review the summary, and create one draft payout batch per affiliate.', 'nxt-affiliate' ); ?>
					</p>
				</div>
				<div class="nxtaf-payments-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Payments', 'nxt-affiliate' ); ?></a>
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

			<section class="nxtaf-payments-section">
				<h2><?php esc_html_e( 'Filters', 'nxt-affiliate' ); ?></h2>
				<form class="nxtaf-toolbar" method="get">
					<input type="hidden" name="page" value="<?php echo esc_attr( $page_slug ); ?>" />
					<input type="hidden" name="action" value="create" />
					<div class="nxtaf-toolbar__filters">
						<input
							type="search"
							name="search"
							placeholder="<?php esc_attr_e( 'Search by commission ID, order ID, affiliate, coupon code, or customer email', 'nxt-affiliate' ); ?>"
							value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>"
						/>
						<select name="affiliate_id">
							<option value="0"><?php esc_html_e( 'Any affiliate', 'nxt-affiliate' ); ?></option>
							<?php foreach ( $affiliate_options as $affiliate_option ) : ?>
								<option value="<?php echo esc_attr( (string) $affiliate_option['id'] ); ?>" <?php selected( isset( $filters['affiliate_id'] ) ? absint( $filters['affiliate_id'] ) : 0, $affiliate_option['id'] ); ?>>
									<?php echo esc_html( $affiliate_option['label'] ); ?>
								</option>
							<?php endforeach; ?>
						</select>
						<input type="date" name="date_from" value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>" />
						<input type="date" name="date_to" value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>" />
						<button type="submit" class="button"><?php esc_html_e( 'Filter', 'nxt-affiliate' ); ?></button>
						<a class="button" href="<?php echo esc_url( add_query_arg( array( 'page' => $page_slug, 'action' => 'create' ), admin_url( 'admin.php' ) ) ); ?>"><?php esc_html_e( 'Reset', 'nxt-affiliate' ); ?></a>
					</div>
				</form>
			</section>

			<form method="post" action="<?php echo esc_url( admin_url( 'admin-post.php' ) ); ?>" class="nxtaf-payments-create-form">
				<input type="hidden" name="action" value="nxtaf_create_payments" />
				<?php wp_nonce_field( 'nxtaf_create_payments', 'nxtaf_payments_nonce' ); ?>
				<input type="hidden" name="filter_search" value="<?php echo esc_attr( isset( $filters['search'] ) ? $filters['search'] : '' ); ?>" />
				<input type="hidden" name="filter_affiliate_id" value="<?php echo esc_attr( isset( $filters['affiliate_id'] ) ? (string) $filters['affiliate_id'] : '0' ); ?>" />
				<input type="hidden" name="filter_date_from" value="<?php echo esc_attr( isset( $filters['date_from'] ) ? $filters['date_from'] : '' ); ?>" />
				<input type="hidden" name="filter_date_to" value="<?php echo esc_attr( isset( $filters['date_to'] ) ? $filters['date_to'] : '' ); ?>" />

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Selection Summary', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-payments-summary">
						<?php self::render_summary_card( __( 'Commissions', 'nxt-affiliate' ), isset( $selection_summary['commission_count'] ) ? (string) $selection_summary['commission_count'] : '0', 'commission_count' ); ?>
						<?php self::render_summary_card( __( 'Partial Refunds', 'nxt-affiliate' ), isset( $selection_summary['partial_refund_count'] ) ? (string) $selection_summary['partial_refund_count'] : '0', 'partial_refund_count' ); ?>
						<?php self::render_summary_card( __( 'Affiliates', 'nxt-affiliate' ), isset( $selection_summary['affiliate_count'] ) ? (string) $selection_summary['affiliate_count'] : '0', 'affiliate_count' ); ?>
						<?php self::render_summary_card( __( 'Total Original Commission', 'nxt-affiliate' ), isset( $selection_summary['total_original_display'] ) ? $selection_summary['total_original_display'] : '0', 'total_original_display' ); ?>
						<?php self::render_summary_card( __( 'Total Invalidated Commission', 'nxt-affiliate' ), isset( $selection_summary['total_invalidated_display'] ) ? $selection_summary['total_invalidated_display'] : '0', 'total_invalidated_display' ); ?>
						<?php self::render_summary_card( __( 'Total Gross Payable Commission', 'nxt-affiliate' ), isset( $selection_summary['total_payable_display'] ) ? $selection_summary['total_payable_display'] : '0', 'total_payable_display' ); ?>
					</div>
				</section>

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Eligible Approved Commissions', 'nxt-affiliate' ); ?></h2>
					<p class="description">
						<?php esc_html_e( 'Only approved unpaid commissions that are not already linked to another non-cancelled payout are shown here.', 'nxt-affiliate' ); ?>
					</p>
					<div class="nxtaf-payments-selection-tools">
						<label class="nxtaf-selection-toggle">
							<input type="checkbox" id="nxtaf-payment-select-all-matching" name="select_all_matching" value="1" />
							<span><?php esc_html_e( 'Select all commissions matching the current filters', 'nxt-affiliate' ); ?></span>
						</label>
					</div>

					<div class="nxtaf-table-wrap">
						<table class="wp-list-table widefat striped table-view-list nxtaf-table nxtaf-payment-create-table">
							<thead>
								<tr>
									<th scope="col" class="check-column">
										<input type="checkbox" id="nxtaf-payment-select-page" />
									</th>
									<th scope="col"><?php esc_html_e( 'Commission ID', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Date', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Affiliate', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Order ID', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Original Amount', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Invalidated Amount', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Payable Amount', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Currency', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Status', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Coupon Code', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Customer', 'nxt-affiliate' ); ?></th>
									<th scope="col"><?php esc_html_e( 'Source', 'nxt-affiliate' ); ?></th>
								</tr>
							</thead>
							<tbody>
								<?php if ( empty( $items ) ) : ?>
									<tr>
										<td colspan="13" class="nxtaf-empty-state">
											<?php esc_html_e( 'No eligible commissions matched your current filters.', 'nxt-affiliate' ); ?>
										</td>
									</tr>
								<?php else : ?>
									<?php foreach ( $items as $item ) : ?>
										<tr data-commission-id="<?php echo esc_attr( isset( $item['id'] ) ? (string) $item['id'] : '0' ); ?>">
											<td class="check-column">
												<input type="checkbox" class="nxtaf-payment-commission-checkbox" name="commission_ids[]" value="<?php echo esc_attr( isset( $item['id'] ) ? (string) $item['id'] : '0' ); ?>" />
											</td>
											<td><strong><?php echo esc_html( isset( $item['commission_number'] ) ? $item['commission_number'] : '' ); ?></strong></td>
											<td><?php echo esc_html( isset( $item['approved_at_display'] ) && '' !== $item['approved_at_display'] ? $item['approved_at_display'] : ( isset( $item['created_at_display'] ) ? $item['created_at_display'] : '' ) ); ?></td>
											<td><?php echo esc_html( isset( $item['affiliate_label'] ) ? $item['affiliate_label'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $item['order_id'] ) ? (string) $item['order_id'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $item['original_display'] ) ? $item['original_display'] : '' ); ?></td>
											<td>
												<?php if ( ! empty( $item['has_partial_refund'] ) ) : ?>
													<span class="nxtaf-payment-partial-flag"><?php esc_html_e( 'Partial Refund', 'nxt-affiliate' ); ?></span><br />
												<?php endif; ?>
												<?php echo esc_html( isset( $item['invalidated_display'] ) ? $item['invalidated_display'] : '' ); ?>
											</td>
											<td><?php echo esc_html( isset( $item['payable_display'] ) ? $item['payable_display'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $item['currency'] ) ? $item['currency'] : '' ); ?></td>
											<td><span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( isset( $item['status'] ) ? $item['status'] : '' ); ?>"><?php echo esc_html( isset( $item['status_label'] ) ? $item['status_label'] : '' ); ?></span></td>
											<td><?php echo esc_html( isset( $item['coupon_code_snapshot'] ) ? $item['coupon_code_snapshot'] : '' ); ?></td>
											<td><?php echo esc_html( isset( $item['customer_email'] ) ? $item['customer_email'] : __( 'Guest checkout', 'nxt-affiliate' ) ); ?></td>
											<td><?php echo esc_html( isset( $item['source_label'] ) ? $item['source_label'] : '' ); ?></td>
										</tr>
									<?php endforeach; ?>
								<?php endif; ?>
							</tbody>
						</table>
					</div>

					<?php self::render_pagination( $page_slug, $filters, $list ); ?>
				</section>

				<section class="nxtaf-payments-section">
					<h2><?php esc_html_e( 'Payment Info', 'nxt-affiliate' ); ?></h2>
					<p class="description"><?php esc_html_e( 'These values act as defaults for draft payments created from the current selection. Each draft payout can still be adjusted individually later.', 'nxt-affiliate' ); ?></p>
					<div class="nxtaf-payments-grid">
						<div class="nxtaf-payments-field">
							<label for="nxtaf-payment-method"><strong><?php esc_html_e( 'Payment Method', 'nxt-affiliate' ); ?></strong></label>
							<select id="nxtaf-payment-method" name="payment_method">
								<option value=""><?php esc_html_e( 'Select a payment method', 'nxt-affiliate' ); ?></option>
								<?php foreach ( $payment_methods as $method_key => $method_label ) : ?>
									<option value="<?php echo esc_attr( $method_key ); ?>"><?php echo esc_html( $method_label ); ?></option>
								<?php endforeach; ?>
							</select>
						</div>
						<div class="nxtaf-payments-field">
							<label for="nxtaf-adjustment-amount"><strong><?php esc_html_e( 'Adjustment Amount', 'nxt-affiliate' ); ?></strong></label>
							<input type="text" id="nxtaf-adjustment-amount" name="adjustment_amount" value="0.00" inputmode="decimal" autocomplete="off" />
						</div>
					</div>
					<div class="nxtaf-payments-stack">
						<div class="nxtaf-payments-field">
							<label for="nxtaf-adjustment-reason"><strong><?php esc_html_e( 'Adjustment Reason', 'nxt-affiliate' ); ?></strong></label>
							<textarea id="nxtaf-adjustment-reason" name="adjustment_reason" rows="3"></textarea>
							<p class="description"><?php esc_html_e( 'Use adjustments for manual payout corrections such as fee deductions, bonuses, or reconciliation changes. The same adjustment applies to each created draft payment batch.', 'nxt-affiliate' ); ?></p>
						</div>
						<div class="nxtaf-payments-field">
							<label for="nxtaf-payment-notes"><strong><?php esc_html_e( 'Draft Notes', 'nxt-affiliate' ); ?></strong></label>
							<textarea id="nxtaf-payment-notes" name="notes" rows="4"></textarea>
						</div>
					</div>
					<div class="nxtaf-payments-page__footer-actions">
						<button type="submit" class="button button-primary"><?php esc_html_e( 'Create Draft Payments', 'nxt-affiliate' ); ?></button>
					</div>
				</section>
			</form>
		</div>
		<?php
	}

	/**
	 * Render one summary card.
	 *
	 * @param string $label Card label.
	 * @param string $value Card value.
	 * @param string $field_key Summary field key.
	 * @return void
	 */
	protected static function render_summary_card( $label, $value, $field_key ) {
		?>
		<div class="nxtaf-payments-summary__card nxtaf-payments-summary__card--<?php echo esc_attr( sanitize_html_class( $field_key ) ); ?>">
			<span class="nxtaf-payments-summary__label"><?php echo esc_html( $label ); ?></span>
			<strong class="nxtaf-payments-summary__value" data-summary-field="<?php echo esc_attr( $field_key ); ?>"><?php echo esc_html( $value ); ?></strong>
		</div>
		<?php
	}

	/**
	 * Render workspace pagination.
	 *
	 * @param string $page_slug Page slug.
	 * @param array  $filters Filters.
	 * @param array  $list_data List data.
	 * @return void
	 */
	protected static function render_pagination( $page_slug, $filters, $list_data ) {
		$total_pages = isset( $list_data['pages'] ) ? (int) $list_data['pages'] : 0;

		if ( $total_pages < 2 ) {
			return;
		}

		$current_page        = isset( $list_data['paged'] ) ? max( 1, (int) $list_data['paged'] ) : 1;
		$query_args          = self::build_query_args( $filters );
		$query_args['page']  = $page_slug;
		$query_args['action'] = 'create';
		$query_args['paged'] = '%#%';

		$links = paginate_links(
			array(
				'base'      => add_query_arg( $query_args, admin_url( 'admin.php' ) ),
				'format'    => '',
				'total'     => $total_pages,
				'current'   => $current_page,
				'type'      => 'array',
				'prev_text' => __( 'Previous', 'nxt-affiliate' ),
				'next_text' => __( 'Next', 'nxt-affiliate' ),
			)
		);

		if ( empty( $links ) ) {
			return;
		}
		?>
		<nav class="tablenav-pages nxtaf-pagination" aria-label="<?php esc_attr_e( 'Eligible commissions pagination', 'nxt-affiliate' ); ?>">
			<span class="displaying-num">
				<?php
				printf(
					/* translators: %d: eligible commission count */
					esc_html__( '%d items', 'nxt-affiliate' ),
					isset( $list_data['total'] ) ? (int) $list_data['total'] : 0
				);
				?>
			</span>
			<span class="pagination-links">
				<?php foreach ( $links as $link ) : ?>
					<?php echo wp_kses_post( $link ); ?>
				<?php endforeach; ?>
			</span>
		</nav>
		<?php
	}

	/**
	 * Build query args while removing empty values.
	 *
	 * @param array $filters Filters.
	 * @return array<string, mixed>
	 */
	protected static function build_query_args( $filters ) {
		$args = array();

		foreach ( (array) $filters as $key => $value ) {
			if ( '' === $value || null === $value || array() === $value ) {
				continue;
			}

			$args[ $key ] = $value;
		}

		return $args;
	}
}
