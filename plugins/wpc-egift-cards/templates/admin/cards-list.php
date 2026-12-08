<?php
/**
 * Admin: Gift Cards list page.
 *
 * @var array  $cards       Gift card objects
 * @var int    $total       Total cards count
 * @var int    $total_pages Total pages
 * @var int    $page        Current page
 * @var string $status      Current status filter
 * @var string $search      Search query
 * @var array  $statuses    Status counts
 * @package WPC_Gift_Cards
 */
defined( 'ABSPATH' ) || exit;

$current_url = admin_url( 'admin.php?page=wpcgc-gift-cards' );
?>

<div class="wpcgc-card">
	<div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px; margin-bottom:20px;">
		<!-- Status Filters -->
		<div class="wpcgc-status-filter" style="margin-bottom:0;">
			<a href="<?php echo esc_url( $current_url ); ?>" class="<?php echo empty( $status ) ? 'current' : ''; ?>">
				<?php esc_html_e( 'All', 'wpc-egift-cards' ); ?>
				<span class="count">(<?php echo esc_html( $total ); ?>)</span>
			</a>
			<?php
			$status_labels = [
				'active'   => __( 'Active', 'wpc-egift-cards' ),
				'disabled' => __( 'Disabled', 'wpc-egift-cards' ),
				'expired'  => __( 'Expired', 'wpc-egift-cards' ),
				'depleted' => __( 'Depleted', 'wpc-egift-cards' ),
			];
			foreach ( $status_labels as $s => $label ) :
				$count = isset( $statuses[ $s ] ) ? $statuses[ $s ]->count : 0;
				?>
				| <a href="<?php echo esc_url( add_query_arg( 'status', $s, $current_url ) ); ?>"
				   class="<?php echo $status === $s ? 'current' : ''; ?>">
					<?php echo esc_html( $label ); ?>
					<span class="count">(<?php echo esc_html( $count ); ?>)</span>
				</a>
			<?php endforeach; ?>
		</div>

		<div class="wpcgc-header-actions" style="display:flex; gap:8px;">
			<button type="button" id="wpcgc-bulk-generate-btn" class="wpcgc-btn-admin primary">+ <?php esc_html_e( 'Generate Cards', 'wpc-egift-cards' ); ?></button>
			<button type="button" id="wpcgc-export-csv-btn" class="wpcgc-btn-admin"><?php esc_html_e( 'Export CSV', 'wpc-egift-cards' ); ?></button>
		</div>
	</div>

	<!-- Search -->
	<form method="get" class="wpcgc-search-form">
		<input type="hidden" name="page" value="wpcgc-gift-cards" />
		<?php if ( $status ) : ?>
			<input type="hidden" name="status" value="<?php echo esc_attr( $status ); ?>" />
		<?php endif; ?>
		<p class="search-box">
			<input type="search" name="s" value="<?php echo esc_attr( $search ); ?>"
			       placeholder="<?php esc_attr_e( 'Search by code, email, name...', 'wpc-egift-cards' ); ?>" />
			<input type="submit" class="button" value="<?php esc_attr_e( 'Search', 'wpc-egift-cards' ); ?>" />
		</p>
	</form>

	<!-- Cards Table -->
	<table class="wpcgc-table">
		<thead>
		<tr>
			<th><?php esc_html_e( 'Code', 'wpc-egift-cards' ); ?></th>
			<th><?php esc_html_e( 'Balance', 'wpc-egift-cards' ); ?></th>
			<th><?php esc_html_e( 'Status', 'wpc-egift-cards' ); ?></th>
			<th><?php esc_html_e( 'Individual', 'wpc-egift-cards' ); ?></th>
			<th><?php esc_html_e( 'Summary', 'wpc-egift-cards' ); ?></th>
			<th class="wpcgc-col-actions"><?php esc_html_e( 'Actions', 'wpc-egift-cards' ); ?></th>
		</tr>
		</thead>
		<tbody>
		<?php if ( empty( $cards ) ) : ?>
			<tr>
				<td colspan="6" class="wpcgc-no-items"><?php esc_html_e( 'No gift cards found.', 'wpc-egift-cards' ); ?></td>
			</tr>
		<?php else : ?>
			<?php foreach ( $cards as $card ) : ?>
				<tr class="wpcgc-card-row" data-card-id="<?php echo esc_attr( $card->id ); ?>">
					<td>
						<code class="wpcgc-code"><?php echo esc_html( Wpcgc_Card_Manager::format_code( $card->code ) ); ?></code>
					</td>
					<td>
						<span class="wpcgc-balance-display" data-card-id="<?php echo esc_attr( $card->id ); ?>">
							<?php echo wp_kses_post( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) ); ?>
						</span>
						<span class="wpcgc-initial-balance">/<?php echo wp_kses_post( wc_price( $card->initial_balance, [ 'currency' => $card->currency ] ) ); ?></span>
					</td>
					<td>
						<?php echo wp_kses_post( Wpcgc_Admin::status_badge( $card->status ) ); ?>
					</td>
					<td>
						<?php if ( ! empty( $card->individual_use ) ) : ?>
							<span class="wpcgc-individual-yes">✓</span>
						<?php else : ?>
							<span class="wpcgc-delivered-no">—</span>
						<?php endif; ?>
					</td>
					<td class="wpcgc-col-summary">
						<?php if ( $card->recipient_email ) : ?>
							<div class="wpcgc-summary-item hint--left" aria-label="<?php esc_attr_e( 'Recipient', 'wpc-egift-cards' ); ?>">
								<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 21v-2a4 4 0 0 0-4-4H9a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
								<?php echo esc_html( $card->recipient_name ?: $card->recipient_email ); ?>
								<?php if ( $card->recipient_name ) : ?>
									<span class="wpcgc-summary-secondary">(<?php echo esc_html( $card->recipient_email ); ?>)</span>
								<?php endif; ?>
							</div>
						<?php endif; ?>
						<?php if ( $card->order_id ) : ?>
							<div class="wpcgc-summary-item hint--left" aria-label="<?php esc_attr_e( 'Order', 'wpc-egift-cards' ); ?>">
								<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="8" cy="21" r="1"/><circle cx="19" cy="21" r="1"/><path d="M2.05 2.05h2l2.66 12.42a2 2 0 0 0 2 1.58h9.78a2 2 0 0 0 1.95-1.57l1.65-7.43H5.12"/></svg>
								<a href="<?php echo esc_url( admin_url( 'post.php?post=' . $card->order_id . '&action=edit' ) ); ?>">#<?php echo esc_html( $card->order_id ); ?></a>
								<?php if ( $card->delivered_at ) : ?>
									<span class="wpcgc-summary-check" title="<?php esc_attr_e( 'Delivered', 'wpc-egift-cards' ); ?>">(<?php esc_html_e( 'Delivered', 'wpc-egift-cards' ); ?>)</span>
								<?php endif; ?>
							</div>
						<?php endif; ?>
						<div class="wpcgc-summary-item hint--left" aria-label="<?php esc_attr_e( 'Created', 'wpc-egift-cards' ); ?>">
							<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="18" height="18" x="3" y="4" rx="2" ry="2"/><line x1="16" x2="16" y1="2" y2="6"/><line x1="8" x2="8" y1="2" y2="6"/><line x1="3" x2="21" y1="10" y2="10"/></svg>
							<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->created_at ) ) ); ?>
						</div>
						<?php if ( $card->expires_at ) : ?>
							<div class="wpcgc-summary-item hint--left" aria-label="<?php esc_attr_e( 'Expires', 'wpc-egift-cards' ); ?>">
								<svg width="12" height="12" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><polyline points="12 6 12 12 16 14"/></svg>
								<?php echo esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) ); ?>
							</div>
						<?php endif; ?>
					</td>
					<td class="wpcgc-col-actions">
						<div class="wpcgc-actions">
							<button type="button" class="wpcgc-action-icon hint--top hint--bounce wpcgc-btn-transactions" data-card-id="<?php echo esc_attr( $card->id ); ?>" aria-label="<?php esc_attr_e( 'Transactions', 'wpc-egift-cards' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></svg></button>
							<button type="button" class="wpcgc-action-icon hint--top hint--bounce wpcgc-btn-adjust" data-card-id="<?php echo esc_attr( $card->id ); ?>" aria-label="<?php esc_attr_e( 'Adjust Balance', 'wpc-egift-cards' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M19 7V4a1 1 0 0 0-1-1H5a2 2 0 0 0 0 4h15a1 1 0 0 1 1 1v4h-3a2 2 0 0 0 0 4h3a1 1 0 0 0 1-1v-2.5"/><path d="M3 5v14a2 2 0 0 0 2 2h15a1 1 0 0 0 1-1v-4"/></svg></button>
							<?php if ( 'active' === $card->status ) : ?>
								<button type="button" class="wpcgc-action-icon wpcgc-action-delete hint--top hint--bounce wpcgc-btn-disable" data-card-id="<?php echo esc_attr( $card->id ); ?>" aria-label="<?php esc_attr_e( 'Disable', 'wpc-egift-cards' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"/><path d="m4.9 4.9 14.2 14.2"/></svg></button>
							<?php elseif ( 'disabled' === $card->status ) : ?>
								<button type="button" class="wpcgc-action-icon hint--top hint--bounce wpcgc-btn-enable" data-card-id="<?php echo esc_attr( $card->id ); ?>" aria-label="<?php esc_attr_e( 'Enable', 'wpc-egift-cards' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M22 11.08V12a10 10 0 1 1-5.93-9.14"/><path d="m9 11 3 3L22 4"/></svg></button>
							<?php endif; ?>
							<?php if ( $card->recipient_email ) : ?>
								<button type="button" class="wpcgc-action-icon hint--top hint--bounce wpcgc-btn-resend" data-card-id="<?php echo esc_attr( $card->id ); ?>" aria-label="<?php esc_attr_e( 'Resend Email', 'wpc-egift-cards' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><rect width="20" height="16" x="2" y="4" rx="2"/><path d="m22 7-8.97 5.7a1.94 1.94 0 0 1-2.06 0L2 7"/></svg></button>
							<?php endif; ?>
							<?php if ( Wpcgc::is_pdf_enabled() ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=wpcgc_download_pdf&card_id=' . $card->id ), 'wpcgc-admin-nonce', 'nonce' ) ); ?>" class="wpcgc-action-icon hint--top hint--bounce" target="_blank" aria-label="<?php esc_attr_e( 'PDF Gift Card', 'wpc-egift-cards' ); ?>"><svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><path d="M8 13h2"/><path d="M8 17h2"/><path d="M14 13h2"/><path d="M14 17h2"/></svg></a>
							<?php endif; ?>
						</div>
					</td>
				</tr>
			<?php endforeach; ?>
		<?php endif; ?>
		</tbody>
	</table>

	<!-- Pagination -->
	<?php if ( $total_pages > 1 ) : ?>
		<div class="tablenav bottom">
			<div class="tablenav-pages">
				<span class="displaying-num">
					<?php /* translators: %s: total number of items */ ?>
					<?php printf( esc_html__( '%s items', 'wpc-egift-cards' ), esc_html( number_format_i18n( $total ) ) ); ?>
				</span>
				<span class="pagination-links">
					<?php
					echo wp_kses_post( paginate_links( [
						'base'      => add_query_arg( 'paged', '%#%' ),
						'format'    => '',
						'current'   => $page,
						'total'     => $total_pages,
						'prev_text' => '&laquo;',
						'next_text' => '&raquo;',
					] ) );
					?>
				</span>
			</div>
		</div>
	<?php endif; ?>
</div>

<!-- Bulk Generate Modal -->
<div id="wpcgc-modal-generate" class="wpcgc-modal" style="display:none;">
	<div class="wpcgc-modal-overlay"></div>
	<div class="wpcgc-modal-content">
		<div class="wpcgc-modal-header">
			<h2><?php esc_html_e( 'Generate Gift Cards', 'wpc-egift-cards' ); ?></h2>
			<span class="wpcgc-modal-close">×</span>
		</div>
		<div class="wpcgc-modal-body">
			<div class="wpcgc-modal-field">
				<label><?php esc_html_e( 'Number of Cards', 'wpc-egift-cards' ); ?></label>
				<input type="number" id="wpcgc-gen-count" min="1" max="500" value="10" />
			</div>
			<div class="wpcgc-modal-field">
				<label><?php esc_html_e( 'Amount per Card', 'wpc-egift-cards' ); ?></label>
				<input type="number" id="wpcgc-gen-amount" min="0.01" step="0.01" value="50" />
			</div>
			<div class="wpcgc-modal-field">
				<label><?php esc_html_e( 'Expiration Date', 'wpc-egift-cards' ); ?> <small>(<?php esc_html_e( 'optional', 'wpc-egift-cards' ); ?>)</small></label>
				<input type="datetime-local" id="wpcgc-gen-expires" />
			</div>
			<div class="wpcgc-modal-field">
				<label>
					<input type="checkbox" id="wpcgc-gen-individual-use" value="1" />
					<?php esc_html_e( 'Individual use only', 'wpc-egift-cards' ); ?>
				</label>
				<p class="description"><?php esc_html_e( 'If checked, this gift card cannot be used in conjunction with other gift cards.', 'wpc-egift-cards' ); ?></p>
			</div>
		</div>
		<div class="wpcgc-modal-footer">
			<button type="button" class="wpcgc-btn-admin" id="wpcgc-modal-cancel"><?php esc_html_e( 'Cancel', 'wpc-egift-cards' ); ?></button>
			<button type="button" class="wpcgc-btn-admin primary" id="wpcgc-gen-submit"><?php esc_html_e( 'Generate', 'wpc-egift-cards' ); ?></button>
		</div>
	</div>
</div>

<!-- Transactions Modal -->
<div id="wpcgc-modal-transactions" class="wpcgc-modal" style="display:none;">
	<div class="wpcgc-modal-overlay"></div>
	<div class="wpcgc-modal-content wpcgc-modal-content--wide">
		<div class="wpcgc-modal-header">
			<h2><?php esc_html_e( 'Transaction History', 'wpc-egift-cards' ); ?></h2>
			<span class="wpcgc-modal-close">×</span>
		</div>
		<div class="wpcgc-modal-body">
			<table class="wpcgc-table">
				<thead>
				<tr>
					<th><?php esc_html_e( 'ID', 'wpc-egift-cards' ); ?></th>
					<th><?php esc_html_e( 'Type', 'wpc-egift-cards' ); ?></th>
					<th><?php esc_html_e( 'Amount', 'wpc-egift-cards' ); ?></th>
					<th><?php esc_html_e( 'Balance After', 'wpc-egift-cards' ); ?></th>
					<th><?php esc_html_e( 'Note', 'wpc-egift-cards' ); ?></th>
					<th><?php esc_html_e( 'Date', 'wpc-egift-cards' ); ?></th>
				</tr>
				</thead>
				<tbody id="wpcgc-transactions-body"></tbody>
			</table>
		</div>
	</div>
</div>

<!-- Adjust Balance Modal -->
<div id="wpcgc-modal-adjust" class="wpcgc-modal" style="display:none;">
	<div class="wpcgc-modal-overlay"></div>
	<div class="wpcgc-modal-content">
		<div class="wpcgc-modal-header">
			<h2><?php esc_html_e( 'Adjust Balance', 'wpc-egift-cards' ); ?></h2>
			<span class="wpcgc-modal-close">×</span>
		</div>
		<div class="wpcgc-modal-body">
			<input type="hidden" id="wpcgc-adjust-card-id" value="" />
			<div class="wpcgc-modal-field">
				<label><?php esc_html_e( 'Type', 'wpc-egift-cards' ); ?></label>
				<select id="wpcgc-adjust-type">
					<option value="credit"><?php esc_html_e( 'Credit (Add)', 'wpc-egift-cards' ); ?></option>
					<option value="debit"><?php esc_html_e( 'Debit (Subtract)', 'wpc-egift-cards' ); ?></option>
				</select>
			</div>
			<div class="wpcgc-modal-field">
				<label><?php esc_html_e( 'Amount', 'wpc-egift-cards' ); ?></label>
				<input type="number" id="wpcgc-adjust-amount" min="0.01" step="0.01" />
			</div>
			<div class="wpcgc-modal-field">
				<label><?php esc_html_e( 'Note', 'wpc-egift-cards' ); ?> <small>(<?php esc_html_e( 'optional', 'wpc-egift-cards' ); ?>)</small></label>
				<input type="text" id="wpcgc-adjust-note" />
			</div>
		</div>
		<div class="wpcgc-modal-footer">
			<button type="button" class="wpcgc-btn-admin wpcgc-modal-close"><?php esc_html_e( 'Cancel', 'wpc-egift-cards' ); ?></button>
			<button type="button" class="wpcgc-btn-admin primary" id="wpcgc-adjust-submit"><?php esc_html_e( 'Adjust', 'wpc-egift-cards' ); ?></button>
		</div>
	</div>
</div>
