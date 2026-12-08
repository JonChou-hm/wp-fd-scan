<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Commission detail page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Commission_View_Page
 */
class NXTAF_Commission_View_Page {

	/**
	 * Render the commission detail page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$context           = isset( $view_data['context'] ) && is_array( $view_data['context'] ) ? $view_data['context'] : array();
		$commission        = isset( $context['commission'] ) && is_array( $context['commission'] ) ? $context['commission'] : array();
		$affiliate         = isset( $context['affiliate'] ) && is_array( $context['affiliate'] ) ? $context['affiliate'] : array();
		$tracking          = isset( $context['tracking'] ) && is_array( $context['tracking'] ) ? $context['tracking'] : array();
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_commissions_page_slug();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'View Commission', 'nxt-affiliate' );
		$dependency_notice = isset( $view_data['dependency_notice'] ) ? $view_data['dependency_notice'] : '';
		$back_url          = add_query_arg(
			array(
				'page' => $page_slug,
			),
			admin_url( 'admin.php' )
		);
		$order_edit_url    = isset( $commission['order_edit_url'] ) ? $commission['order_edit_url'] : '';
		$tracking_view_url = isset( $commission['tracking_view_url'] ) ? $commission['tracking_view_url'] : '';
		$payment_view_url  = isset( $commission['payment_view_url'] ) ? $commission['payment_view_url'] : '';
		$available_actions = isset( $commission['available_actions'] ) && is_array( $commission['available_actions'] ) ? $commission['available_actions'] : array();
		$commission_id     = isset( $commission['id'] ) ? absint( $commission['id'] ) : 0;
		$action_reason     = isset( $commission['action_reason'] ) ? trim( (string) $commission['action_reason'] ) : '';
		$show_action_reason = in_array( isset( $commission['status'] ) ? $commission['status'] : '', array( 'rejected', 'invalidated' ), true ) || '' !== $action_reason;
		?>
		<div class="wrap nxtaf-commissions-shell">
			<div class="nxtaf-commissions-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php esc_html_e( 'Review the stored commission evidence, calculation snapshot, and payout-ready status for this tracked WooCommerce order.', 'nxt-affiliate' ); ?>
					</p>
				</div>
				<div class="nxtaf-commissions-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Commissions', 'nxt-affiliate' ); ?></a>
					<?php if ( '' !== $tracking_view_url ) : ?>
						<a class="button" href="<?php echo esc_url( $tracking_view_url ); ?>"><?php esc_html_e( 'View Tracking', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $order_edit_url ) : ?>
						<a class="button" href="<?php echo esc_url( $order_edit_url ); ?>"><?php esc_html_e( 'View Order', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
					<?php if ( '' !== $payment_view_url ) : ?>
						<a class="button" href="<?php echo esc_url( $payment_view_url ); ?>"><?php esc_html_e( 'View Payment', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<div id="nxtaf-commissions-notice" class="notice" hidden>
				<p class="nxtaf-admin-notice__message"></p>
			</div>

			<?php if ( '' !== $dependency_notice ) : ?>
				<div class="notice notice-warning">
					<p><?php echo esc_html( $dependency_notice ); ?></p>
				</div>
			<?php endif; ?>

			<div class="nxtaf-commissions-sections">
				<section class="nxtaf-commissions-section">
					<h2><?php esc_html_e( 'Summary', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-commissions-grid">
						<?php self::render_detail_row( __( 'Commission Number', 'nxt-affiliate' ), isset( $commission['commission_number'] ) ? $commission['commission_number'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_status_row( __( 'Status', 'nxt-affiliate' ), isset( $commission['status'] ) ? $commission['status'] : '', isset( $commission['status_label'] ) ? $commission['status_label'] : __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Reason Code', 'nxt-affiliate' ), isset( $commission['reason_label'] ) ? $commission['reason_label'] : '', __( 'None', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Created Date', 'nxt-affiliate' ), self::format_datetime( isset( $commission['created_at'] ) ? $commission['created_at'] : '' ), __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Payment Batch', 'nxt-affiliate' ), isset( $commission['payment_number'] ) ? $commission['payment_number'] : '', __( 'Not assigned', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Payout Status', 'nxt-affiliate' ), isset( $commission['payment_status_context_label'] ) ? $commission['payment_status_context_label'] : '', __( 'Not in payout', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-commissions-section">
					<h2><?php esc_html_e( 'Affiliate', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-commissions-grid">
						<?php self::render_detail_row( __( 'Affiliate Number', 'nxt-affiliate' ), isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Affiliate Name', 'nxt-affiliate' ), isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Email', 'nxt-affiliate' ), isset( $affiliate['email'] ) ? $affiliate['email'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-commissions-section">
					<h2><?php esc_html_e( 'Tracking Context', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-commissions-grid">
						<?php self::render_detail_row( __( 'Tracking Number', 'nxt-affiliate' ), isset( $commission['tracking_number_label'] ) ? $commission['tracking_number_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Source Type', 'nxt-affiliate' ), isset( $commission['source_label'] ) ? $commission['source_label'] : '', __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Source Value', 'nxt-affiliate' ), isset( $commission['source_value'] ) ? $commission['source_value'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Coupon ID', 'nxt-affiliate' ), isset( $commission['coupon_id'] ) ? (string) $commission['coupon_id'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Coupon Code Snapshot', 'nxt-affiliate' ), isset( $commission['coupon_code_snapshot'] ) ? $commission['coupon_code_snapshot'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-commissions-section">
					<h2><?php esc_html_e( 'Order Context', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-commissions-grid">
						<?php self::render_detail_row( __( 'Order ID', 'nxt-affiliate' ), isset( $commission['order_id'] ) ? (string) $commission['order_id'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Customer ID', 'nxt-affiliate' ), ! empty( $commission['customer_id'] ) ? (string) absint( $commission['customer_id'] ) : '', __( 'Guest', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Customer Email', 'nxt-affiliate' ), isset( $commission['customer_email'] ) ? $commission['customer_email'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Currency', 'nxt-affiliate' ), isset( $commission['currency'] ) ? $commission['currency'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-commissions-section">
					<h2><?php esc_html_e( 'Calculation', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-commissions-grid">
						<?php self::render_detail_row( __( 'Base Amount', 'nxt-affiliate' ), isset( $commission['base_amount_display'] ) ? $commission['base_amount_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Commission Type', 'nxt-affiliate' ), isset( $commission['commission_type_label'] ) ? $commission['commission_type_label'] : '', __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Commission Rate', 'nxt-affiliate' ), isset( $commission['commission_rate_display'] ) ? $commission['commission_rate_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Original Amount', 'nxt-affiliate' ), isset( $commission['original_amount_display'] ) ? $commission['original_amount_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Current Commission Amount', 'nxt-affiliate' ), isset( $commission['commission_amount_display'] ) ? $commission['commission_amount_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Invalidated Amount', 'nxt-affiliate' ), isset( $commission['invalidated_amount_display'] ) ? $commission['invalidated_amount_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<?php if ( $show_action_reason ) : ?>
					<section class="nxtaf-commissions-section">
						<h2><?php esc_html_e( 'Action Reason', 'nxt-affiliate' ); ?></h2>
						<div class="nxtaf-commissions-stack">
							<div class="nxtaf-commissions-detail">
								<strong><?php esc_html_e( 'Action Reason', 'nxt-affiliate' ); ?></strong>
								<div><?php echo esc_html( '' !== $action_reason ? $action_reason : __( 'Not provided.', 'nxt-affiliate' ) ); ?></div>
							</div>
						</div>
					</section>
				<?php endif; ?>

				<section class="nxtaf-commissions-section">
					<h2><?php esc_html_e( 'Notes', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-commissions-stack">
						<div class="nxtaf-commissions-detail">
							<div><?php echo esc_html( ! empty( $commission['notes'] ) ? (string) $commission['notes'] : __( 'No internal notes recorded.', 'nxt-affiliate' ) ); ?></div>
						</div>
					</div>
				</section>
			</div>

			<?php if ( ! empty( $available_actions ) && count( $available_actions ) > 1 ) : ?>
				<div class="nxtaf-commissions-page__footer-actions">
					<?php foreach ( $available_actions as $action_key => $action_label ) : ?>
						<?php if ( 'view' === $action_key ) : ?>
							<?php continue; ?>
						<?php endif; ?>
						<a
							class="button <?php echo esc_attr( 'invalidate' === $action_key || 'reject' === $action_key ? 'button-secondary nxtaf-button-danger' : '' ); ?> nxtaf-commission-action-link"
							href="#"
							data-commission-id="<?php echo esc_attr( (string) $commission_id ); ?>"
							data-action-type="<?php echo esc_attr( $action_key ); ?>"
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
	 * @return void
	 */
	protected static function render_detail_row( $label, $value, $fallback = '' ) {
		$display_value = '' !== $value ? $value : $fallback;
		?>
		<div class="nxtaf-commissions-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div><?php echo esc_html( $display_value ); ?></div>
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
		<div class="nxtaf-commissions-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div>
				<span class="nxtaf-status-badge nxtaf-status-badge--<?php echo esc_attr( $status_key ); ?>">
					<?php echo esc_html( $status_label ); ?>
				</span>
			</div>
		</div>
		<?php
	}

	/**
	 * Format a stored UTC datetime for display.
	 *
	 * @param string $datetime Datetime string.
	 * @return string
	 */
	protected static function format_datetime( $datetime ) {
		return NXTAF_Datetime_Helper::format_utc_datetime_for_site( $datetime );
	}
}
