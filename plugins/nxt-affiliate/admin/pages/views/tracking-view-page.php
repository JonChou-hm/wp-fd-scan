<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Tracking detail page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Tracking_View_Page
 */
class NXTAF_Tracking_View_Page {

	/**
	 * Render the tracking detail page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$context           = isset( $view_data['context'] ) && is_array( $view_data['context'] ) ? $view_data['context'] : array();
		$tracking          = isset( $context['tracking'] ) && is_array( $context['tracking'] ) ? $context['tracking'] : array();
		$affiliate         = isset( $context['affiliate'] ) && is_array( $context['affiliate'] ) ? $context['affiliate'] : array();
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_tracking_page_slug();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'View Tracking Record', 'nxt-affiliate' );
		$dependency_notice = isset( $view_data['dependency_notice'] ) ? $view_data['dependency_notice'] : '';
		$back_url          = add_query_arg(
			array(
				'page' => $page_slug,
			),
			admin_url( 'admin.php' )
		);
		$order_edit_url    = isset( $tracking['order_edit_url'] ) ? $tracking['order_edit_url'] : '';
		?>
		<div class="wrap nxtaf-tracking-shell">
			<div class="nxtaf-tracking-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php esc_html_e( 'Review the exact coupon attribution evidence stored for this WooCommerce order.', 'nxt-affiliate' ); ?>
					</p>
				</div>
				<div class="nxtaf-tracking-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Tracking', 'nxt-affiliate' ); ?></a>
					<?php if ( '' !== $order_edit_url ) : ?>
						<a class="button" href="<?php echo esc_url( $order_edit_url ); ?>"><?php esc_html_e( 'View Order', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
				</div>
			</div>

			<?php if ( '' !== $dependency_notice ) : ?>
				<div class="notice notice-warning">
					<p><?php echo esc_html( $dependency_notice ); ?></p>
				</div>
			<?php endif; ?>

			<div class="nxtaf-tracking-sections">
				<section class="nxtaf-tracking-section">
					<h2><?php esc_html_e( 'Summary', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-tracking-grid">
						<?php self::render_detail_row( __( 'Tracking Number', 'nxt-affiliate' ), isset( $tracking['tracking_number'] ) ? $tracking['tracking_number'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Source Type', 'nxt-affiliate' ), isset( $tracking['source_label'] ) ? $tracking['source_label'] : '', __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Source Value', 'nxt-affiliate' ), isset( $tracking['source_value'] ) ? $tracking['source_value'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_status_row( __( 'Status', 'nxt-affiliate' ), isset( $tracking['status'] ) ? $tracking['status'] : '', isset( $tracking['status_label'] ) ? $tracking['status_label'] : __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Reason Code', 'nxt-affiliate' ), isset( $tracking['reason_label'] ) ? $tracking['reason_label'] : '', __( 'None', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Matched Coupon Count', 'nxt-affiliate' ), isset( $tracking['matched_coupon_count'] ) ? (string) absint( $tracking['matched_coupon_count'] ) : '0', '0' ); ?>
						<?php self::render_detail_row( __( 'Matched Affiliate Count', 'nxt-affiliate' ), isset( $tracking['matched_affiliate_count'] ) ? (string) absint( $tracking['matched_affiliate_count'] ) : '0', '0' ); ?>
						<?php self::render_detail_row( __( 'Winner Count', 'nxt-affiliate' ), isset( $tracking['winner_count'] ) ? (string) absint( $tracking['winner_count'] ) : '0', '0' ); ?>
						<?php self::render_detail_row( __( 'Attribution Mode', 'nxt-affiliate' ), isset( $tracking['attribution_mode_label'] ) ? $tracking['attribution_mode_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Created Date', 'nxt-affiliate' ), self::format_datetime( isset( $tracking['created_at'] ) ? $tracking['created_at'] : '' ), __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-tracking-section">
					<h2><?php esc_html_e( 'Affiliate', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-tracking-grid">
						<?php self::render_detail_row( __( 'Affiliate Number', 'nxt-affiliate' ), isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Affiliate Name', 'nxt-affiliate' ), isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Email', 'nxt-affiliate' ), isset( $affiliate['email'] ) ? $affiliate['email'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Referral Code', 'nxt-affiliate' ), isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-tracking-section">
					<h2><?php esc_html_e( 'Coupon Context', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-tracking-grid">
						<?php self::render_detail_row( __( 'Coupon ID', 'nxt-affiliate' ), isset( $tracking['coupon_id'] ) ? (string) $tracking['coupon_id'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Coupon Code Snapshot', 'nxt-affiliate' ), isset( $tracking['coupon_code_snapshot'] ) ? $tracking['coupon_code_snapshot'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Winning Coupon ID', 'nxt-affiliate' ), isset( $tracking['winning_coupon_id_label'] ) ? $tracking['winning_coupon_id_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Winning Coupon Code', 'nxt-affiliate' ), isset( $tracking['winning_coupon_code_label'] ) ? $tracking['winning_coupon_code_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Applied Coupon Codes', 'nxt-affiliate' ), isset( $tracking['order_applied_coupons_label'] ) ? $tracking['order_applied_coupons_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Matched Coupon Codes', 'nxt-affiliate' ), isset( $tracking['matched_coupons_label'] ) ? $tracking['matched_coupons_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Mapping Status Snapshot', 'nxt-affiliate' ), isset( $tracking['coupon_mapping_status_label'] ) ? $tracking['coupon_mapping_status_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'WooCommerce Status Snapshot', 'nxt-affiliate' ), isset( $tracking['coupon_status_snapshot_label'] ) ? $tracking['coupon_status_snapshot_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-tracking-section">
					<h2><?php esc_html_e( 'Coupon Attempts', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-tracking-grid">
						<?php self::render_list_detail_row( __( 'Resolution Attempts', 'nxt-affiliate' ), isset( $tracking['resolution_attempts'] ) ? $tracking['resolution_attempts'] : array(), __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-tracking-section">
					<h2><?php esc_html_e( 'Order Context', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-tracking-grid">
						<?php self::render_detail_row( __( 'Order ID', 'nxt-affiliate' ), isset( $tracking['order_id'] ) ? (string) $tracking['order_id'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Customer ID', 'nxt-affiliate' ), ! empty( $tracking['customer_id'] ) ? (string) absint( $tracking['customer_id'] ) : '', __( 'Guest', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Customer Email', 'nxt-affiliate' ), isset( $tracking['customer_email'] ) ? $tracking['customer_email'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

			</div>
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
		<div class="nxtaf-tracking-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div><?php echo esc_html( $display_value ); ?></div>
		</div>
		<?php
	}

	/**
	 * Render one detail row containing a simple list of values.
	 *
	 * @param string   $label Label.
	 * @param string[] $values Values.
	 * @param string   $fallback Fallback text.
	 * @return void
	 */
	protected static function render_list_detail_row( $label, $values, $fallback = '' ) {
		$values = array_values(
			array_filter(
				array_map(
					static function ( $value ) {
						return is_string( $value ) ? $value : '';
					},
					(array) $values
				)
			)
		);
		?>
		<div class="nxtaf-tracking-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<?php if ( ! empty( $values ) ) : ?>
				<ul>
					<?php foreach ( $values as $value ) : ?>
						<li><?php echo esc_html( $value ); ?></li>
					<?php endforeach; ?>
				</ul>
			<?php else : ?>
				<div><?php echo esc_html( $fallback ); ?></div>
			<?php endif; ?>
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
		<div class="nxtaf-tracking-detail">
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
