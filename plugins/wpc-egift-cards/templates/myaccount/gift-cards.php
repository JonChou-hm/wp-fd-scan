<?php
/**
 * My Account > Gift Cards tab content.
 *
 * @var array $received Cards received by the user
 * @var array $purchased Cards purchased by the user
 * @package WPC_Gift_Cards
 */
defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'Wpcgc_Pdf' ) && file_exists( WPCGC_DIR . 'includes/class-wpcgc-pdf.php' ) ) {
	require_once WPCGC_DIR . 'includes/class-wpcgc-pdf.php';
}
?>
<div class="wpcgc-account">
	<div class="wpcgc-account-tabs">
		<span class="wpcgc-tab-btn wpcgc-tab-btn--active" data-tab="received">
			<?php esc_html_e( 'Received', 'wpc-egift-cards' ); ?>
			<span class="wpcgc-tab-count"><?php echo count( $received ); ?></span>
		</span>
		<span class="wpcgc-tab-btn" data-tab="purchased">
			<?php esc_html_e( 'Purchased', 'wpc-egift-cards' ); ?>
			<span class="wpcgc-tab-count"><?php echo count( $purchased ); ?></span>
		</span>
	</div>

	<!-- Received Cards -->
	<div class="wpcgc-tab-content wpcgc-tab-content--active" data-tab="received">
		<?php if ( empty( $received ) ) : ?>
			<div class="wpcgc-empty-state">
				<p>🎁 <?php esc_html_e( 'No gift cards received yet.', 'wpc-egift-cards' ); ?></p>
			</div>
		<?php else : ?>
			<div class="wpcgc-cards-grid">
				<?php foreach ( $received as $card ) : ?>
					<div class="wpcgc-card-item wpcgc-card-item--<?php echo esc_attr( $card->status ); ?>">
						<div class="wpcgc-card-header">
							<code class="wpcgc-card-code"><?php echo esc_html( Wpcgc_Card_Manager::format_code( $card->code ) ); ?></code>
							<span class="wpcgc-card-status wpcgc-card-status--<?php echo esc_attr( $card->status ); ?>">
								<?php echo esc_html( ucfirst( $card->status ) ); ?>
							</span>
						</div>
						<div class="wpcgc-card-balance">
							<span class="wpcgc-balance-label"><?php esc_html_e( 'Balance', 'wpc-egift-cards' ); ?></span>
							<span class="wpcgc-balance-value">
								<?php echo wp_kses_post( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) ); ?>
								<span class="wpcgc-balance-initial">/ <?php echo wp_kses_post( wc_price( $card->initial_balance, [ 'currency' => $card->currency ] ) ); ?></span>
							</span>
						</div>
						<div class="wpcgc-card-meta">
							<?php /* translators: %s: sender name */ ?>
							<span><?php printf( esc_html__( 'From: %s', 'wpc-egift-cards' ), esc_html( $card->sender_name ?: $card->sender_email ) ); ?></span>
							<?php if ( $card->expires_at ) : ?>
								<?php /* translators: %s: expiration date */ ?>
								<span><?php printf( esc_html__( 'Expires: %s', 'wpc-egift-cards' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) ) ); ?></span>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $card->personal_message ) ) : ?>
							<div class="wpcgc-card-message">
								<em>"<?php echo esc_html( $card->personal_message ); ?>"</em>
							</div>
						<?php endif; ?>
						<div class="wpcgc-card-actions">
							<?php
							$image_url = '';
							if ( ! empty( $card->image_id ) ) {
								$image_url = wp_get_attachment_image_url( $card->image_id, 'large' );
							} elseif ( ! empty( $card->product_id ) ) {
								$header_images = get_post_meta( $card->product_id, '_wpcgc_header_images', true );
								if ( ! empty( $header_images ) && is_array( $header_images ) ) {
									$image_url = wp_get_attachment_image_url( $header_images[0], 'large' );
								}
							}
							
							$qr_uri = ( Wpcgc::is_qr_enabled() && class_exists( 'Wpcgc_Pdf' ) ) ? Wpcgc_Pdf::generate_qr_data_uri( $card->code, 150 ) : '';
							$preview_data = [
								'image_url'      => $image_url,
								'amount_html'    => wc_price( $card->initial_balance, [ 'currency' => $card->currency ] ),
								'sender_name'    => $card->sender_name ?: $card->sender_email,
								'recipient_name' => $card->recipient_name ?: $card->recipient_email,
								'message'        => $card->personal_message,
								'code'           => Wpcgc_Card_Manager::format_code( $card->code ),
								'qr_uri'         => $qr_uri,
							];
							?>
							<a href="#" class="wpcgc-btn-action hint--top hint--bounce wpcgc-cart-preview-link" data-gc="<?php echo esc_attr( wp_json_encode( $preview_data ) ); ?>" aria-label="<?php esc_attr_e( 'View', 'wpc-egift-cards' ); ?>">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
							</a>
							<?php if ( Wpcgc::is_pdf_enabled() ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=wpcgc_download_pdf&card_id=' . $card->id ), 'wpcgc-frontend-nonce', 'nonce' ) ); ?>" class="wpcgc-btn-action hint--top hint--bounce" target="_blank" aria-label="<?php esc_attr_e( 'PDF Gift Card', 'wpc-egift-cards' ); ?>">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><path d="M8 13h2"/><path d="M8 17h2"/><path d="M14 13h2"/><path d="M14 17h2"/></svg>
							</a>
							<?php endif; ?>
							<a href="#" class="wpcgc-btn-action hint--top hint--bounce wpcgc-btn-transactions" data-card-id="<?php echo esc_attr( $card->id ); ?>" aria-label="<?php esc_attr_e( 'Transactions', 'wpc-egift-cards' ); ?>">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M3 12a9 9 0 1 0 9-9 9.75 9.75 0 0 0-6.74 2.74L3 8"/><path d="M3 3v5h5"/><path d="M12 7v5l4 2"/></svg>
							</a>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
	</div>

	<!-- Purchased Cards -->
	<div class="wpcgc-tab-content" data-tab="purchased">
		<?php if ( empty( $purchased ) ) : ?>
			<div class="wpcgc-empty-state">
				<p>🛒 <?php esc_html_e( 'No gift cards purchased yet.', 'wpc-egift-cards' ); ?></p>
			</div>
		<?php else : ?>
			<div class="wpcgc-cards-grid">
				<?php foreach ( $purchased as $card ) : ?>
					<div class="wpcgc-card-item wpcgc-card-item--<?php echo esc_attr( $card->status ); ?>">
						<div class="wpcgc-card-header">
							<code class="wpcgc-card-code"><?php echo esc_html( Wpcgc_Card_Manager::format_code( $card->code ) ); ?></code>
							<span class="wpcgc-card-status wpcgc-card-status--<?php echo esc_attr( $card->status ); ?>">
								<?php echo esc_html( ucfirst( $card->status ) ); ?>
							</span>
						</div>
						<div class="wpcgc-card-balance">
							<span class="wpcgc-balance-label"><?php esc_html_e( 'Balance', 'wpc-egift-cards' ); ?></span>
							<span class="wpcgc-balance-value">
								<?php echo wp_kses_post( wc_price( $card->current_balance, [ 'currency' => $card->currency ] ) ); ?>
								<span class="wpcgc-balance-initial">/ <?php echo wp_kses_post( wc_price( $card->initial_balance, [ 'currency' => $card->currency ] ) ); ?></span>
							</span>
						</div>
						<div class="wpcgc-card-meta">
							<?php if ( $card->recipient_email ) : ?>
								<?php /* translators: %s: recipient name */ ?>
								<span><?php printf( esc_html__( 'To: %s', 'wpc-egift-cards' ), esc_html( $card->recipient_name ?: $card->recipient_email ) ); ?></span>
							<?php endif; ?>
							<?php /* translators: %s: purchase date */ ?>
							<span><?php printf( esc_html__( 'Date: %s', 'wpc-egift-cards' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->created_at ) ) ) ); ?></span>
							<?php if ( $card->expires_at ) : ?>
								<?php /* translators: %s: expiration date */ ?>
								<span><?php printf( esc_html__( 'Expires: %s', 'wpc-egift-cards' ), esc_html( date_i18n( get_option( 'date_format' ), strtotime( $card->expires_at ) ) ) ); ?></span>
							<?php endif; ?>
						</div>
						<?php if ( ! empty( $card->personal_message ) ) : ?>
							<div class="wpcgc-card-message">
								<em>"<?php echo esc_html( $card->personal_message ); ?>"</em>
							</div>
						<?php endif; ?>
						<div class="wpcgc-card-actions">
							<?php
							$image_url = '';
							if ( ! empty( $card->image_id ) ) {
								$image_url = wp_get_attachment_image_url( $card->image_id, 'large' );
							} elseif ( ! empty( $card->product_id ) ) {
								$header_images = get_post_meta( $card->product_id, '_wpcgc_header_images', true );
								if ( ! empty( $header_images ) && is_array( $header_images ) ) {
									$image_url = wp_get_attachment_image_url( $header_images[0], 'large' );
								}
							}
							$qr_uri = ( Wpcgc::is_qr_enabled() && class_exists( 'Wpcgc_Pdf' ) ) ? Wpcgc_Pdf::generate_qr_data_uri( $card->code, 150 ) : '';
							$preview_data = [
								'image_url'      => $image_url,
								'amount_html'    => wc_price( $card->initial_balance, [ 'currency' => $card->currency ] ),
								'sender_name'    => $card->sender_name ?: $card->sender_email,
								'recipient_name' => $card->recipient_name ?: $card->recipient_email,
								'message'        => $card->personal_message,
								'code'           => Wpcgc_Card_Manager::format_code( $card->code ),
								'qr_uri'         => $qr_uri,
							];
							?>
							<a href="#" class="wpcgc-btn-action hint--top hint--bounce wpcgc-cart-preview-link" data-gc="<?php echo esc_attr( wp_json_encode( $preview_data ) ); ?>" aria-label="<?php esc_attr_e( 'View', 'wpc-egift-cards' ); ?>">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>
							</a>
							<?php if ( Wpcgc::is_pdf_enabled() ) : ?>
							<a href="<?php echo esc_url( wp_nonce_url( admin_url( 'admin-ajax.php?action=wpcgc_download_pdf&card_id=' . $card->id ), 'wpcgc-frontend-nonce', 'nonce' ) ); ?>" class="wpcgc-btn-action hint--top hint--bounce" target="_blank" aria-label="<?php esc_attr_e( 'PDF Gift Card', 'wpc-egift-cards' ); ?>">
								<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14.5 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7.5L14.5 2z"/><polyline points="14 2 14 8 20 8"/><path d="M8 13h2"/><path d="M8 17h2"/><path d="M14 13h2"/><path d="M14 17h2"/></svg>
							</a>
							<?php endif; ?>
						</div>
					</div>
				<?php endforeach; ?>
			</div>
		<?php endif; ?>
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
			<div class="wpcgc-table-responsive">
				<table class="wpcgc-table">
					<thead>
					<tr>
						<th><?php esc_html_e( 'Type', 'wpc-egift-cards' ); ?></th>
						<th><?php esc_html_e( 'Amount', 'wpc-egift-cards' ); ?></th>
						<th><?php esc_html_e( 'Balance', 'wpc-egift-cards' ); ?></th>
						<th><?php esc_html_e( 'Note', 'wpc-egift-cards' ); ?></th>
						<th><?php esc_html_e( 'Date', 'wpc-egift-cards' ); ?></th>
					</tr>
					</thead>
					<tbody id="wpcgc-transactions-body"></tbody>
				</table>
			</div>
		</div>
	</div>
</div>
