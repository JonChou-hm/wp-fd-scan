<?php
// phpcs:ignoreFile WordPress.Files.FileName.InvalidClassFileName -- Project architecture uses controller/view filenames without class- prefixes.
/**
 * Coupon mapping view page markup.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Coupon_Mapping_View_Page
 */
class NXTAF_Coupon_Mapping_View_Page {

	/**
	 * Render the coupon mapping view page.
	 *
	 * @param array $view_data View data.
	 * @return void
	 */
	public static function render( $view_data ) {
		$context           = isset( $view_data['context'] ) && is_array( $view_data['context'] ) ? $view_data['context'] : array();
		$mapping           = isset( $context['mapping'] ) && is_array( $context['mapping'] ) ? $context['mapping'] : array();
		$coupon            = isset( $context['coupon'] ) && is_array( $context['coupon'] ) ? $context['coupon'] : array();
		$affiliate         = isset( $context['affiliate'] ) && is_array( $context['affiliate'] ) ? $context['affiliate'] : null;
		$page_slug         = isset( $view_data['page_slug'] ) ? $view_data['page_slug'] : NXTAF_Config::get_coupons_page_slug();
		$page_title        = isset( $view_data['page_title'] ) ? $view_data['page_title'] : __( 'View Coupon Mapping', 'nxt-affiliate' );
		$dependency_notice = isset( $view_data['dependency_notice'] ) ? $view_data['dependency_notice'] : '';
		$mapping_id        = isset( $mapping['id'] ) ? absint( $mapping['id'] ) : 0;
		$coupon_id         = isset( $mapping['coupon_id'] ) ? absint( $mapping['coupon_id'] ) : ( isset( $coupon['coupon_id'] ) ? absint( $coupon['coupon_id'] ) : 0 );
		$back_url          = add_query_arg(
			array(
				'page' => $page_slug,
			),
			admin_url( 'admin.php' )
		);
		$edit_url          = add_query_arg(
			array_filter(
				array(
					'page'       => $page_slug,
					'action'     => 'edit',
					'mapping_id' => $mapping_id,
					'coupon_id'  => $mapping_id > 0 ? null : $coupon_id,
				)
			),
			admin_url( 'admin.php' )
		);
		$woo_edit_url      = isset( $coupon['edit_url'] ) ? $coupon['edit_url'] : '';
		?>
		<div class="wrap nxtaf-coupon-shell">
			<div class="nxtaf-coupon-page__header">
				<div>
					<h1 class="wp-heading-inline"><?php echo esc_html( $page_title ); ?></h1>
					<p class="description">
						<?php esc_html_e( 'Review coupon assignment details, WooCommerce coupon status, and affiliate ownership in one place.', 'nxt-affiliate' ); ?>
					</p>
				</div>
				<div class="nxtaf-coupon-page__actions">
					<a class="button" href="<?php echo esc_url( $back_url ); ?>"><?php esc_html_e( 'Back to Coupons', 'nxt-affiliate' ); ?></a>
					<?php if ( '' !== $woo_edit_url ) : ?>
						<a class="button" href="<?php echo esc_url( $woo_edit_url ); ?>"><?php esc_html_e( 'Edit in WooCommerce', 'nxt-affiliate' ); ?></a>
					<?php endif; ?>
					<a class="button button-primary" href="<?php echo esc_url( $edit_url ); ?>"><?php esc_html_e( 'Edit Assignment', 'nxt-affiliate' ); ?></a>
				</div>
			</div>

			<?php if ( '' !== $dependency_notice ) : ?>
				<div class="notice notice-warning">
					<p><?php echo esc_html( $dependency_notice ); ?></p>
				</div>
			<?php endif; ?>

			<div class="nxtaf-coupon-sections">
				<section class="nxtaf-coupon-section">
					<h2><?php esc_html_e( 'Summary', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-coupon-grid">
						<?php self::render_detail_row( __( 'Mapping Number', 'nxt-affiliate' ), isset( $mapping['mapping_number'] ) ? $mapping['mapping_number'] : '', __( 'Not assigned yet', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Coupon Code', 'nxt-affiliate' ), isset( $mapping['coupon_code_display'] ) ? $mapping['coupon_code_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Coupon ID', 'nxt-affiliate' ), $coupon_id > 0 ? (string) $coupon_id : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Affiliate', 'nxt-affiliate' ), self::get_affiliate_label( $affiliate ), __( 'Unassigned', 'nxt-affiliate' ) ); ?>
						<?php self::render_status_row( __( 'Mapping Status', 'nxt-affiliate' ), isset( $mapping['mapping_status'] ) ? $mapping['mapping_status'] : '', isset( $mapping['mapping_status_label'] ) ? $mapping['mapping_status_label'] : __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_status_row( __( 'WooCommerce Status', 'nxt-affiliate' ), isset( $mapping['coupon_status_snapshot'] ) ? $mapping['coupon_status_snapshot'] : '', isset( $mapping['coupon_status_snapshot_label'] ) ? $mapping['coupon_status_snapshot_label'] : __( 'Unknown', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Assigned Date', 'nxt-affiliate' ), self::format_datetime( isset( $mapping['created_at'] ) ? $mapping['created_at'] : '' ), __( 'Not assigned yet', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Last Updated', 'nxt-affiliate' ), self::format_datetime( isset( $mapping['updated_at'] ) ? $mapping['updated_at'] : '' ), __( 'Not updated yet', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Assigned By', 'nxt-affiliate' ), isset( $mapping['created_by_label'] ) ? $mapping['created_by_label'] : '', __( 'Unknown', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-coupon-section">
					<h2><?php esc_html_e( 'WooCommerce Coupon', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-coupon-grid">
						<?php self::render_detail_row( __( 'Discount Type', 'nxt-affiliate' ), isset( $coupon['discount_type_label'] ) ? $coupon['discount_type_label'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Amount', 'nxt-affiliate' ), isset( $coupon['amount_display'] ) ? $coupon['amount_display'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Expiry Date', 'nxt-affiliate' ), isset( $coupon['expiry_date_display'] ) ? $coupon['expiry_date_display'] : '', __( 'No expiry', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Usage Limit', 'nxt-affiliate' ), isset( $coupon['usage_limit_display'] ) ? $coupon['usage_limit_display'] : '', __( 'Unlimited', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Usage Count', 'nxt-affiliate' ), isset( $coupon['usage_count_display'] ) ? $coupon['usage_count_display'] : '0', '0' ); ?>
						<?php self::render_detail_row( __( 'Product Restrictions', 'nxt-affiliate' ), isset( $coupon['product_restriction_summary'] ) ? $coupon['product_restriction_summary'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Category Restrictions', 'nxt-affiliate' ), isset( $coupon['category_restriction_summary'] ) ? $coupon['category_restriction_summary'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_link_row( __( 'WooCommerce Coupon', 'nxt-affiliate' ), $woo_edit_url, __( 'Edit in WooCommerce', 'nxt-affiliate' ), __( 'WooCommerce coupon is unavailable.', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-coupon-section">
					<h2><?php esc_html_e( 'Affiliate', 'nxt-affiliate' ); ?></h2>
					<div class="nxtaf-coupon-grid">
						<?php self::render_detail_row( __( 'Affiliate Number', 'nxt-affiliate' ), is_array( $affiliate ) && isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : '', __( 'Unassigned', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Affiliate Name', 'nxt-affiliate' ), is_array( $affiliate ) && isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : '', __( 'Unassigned', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Email', 'nxt-affiliate' ), is_array( $affiliate ) && isset( $affiliate['email'] ) ? $affiliate['email'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
						<?php self::render_detail_row( __( 'Referral Code', 'nxt-affiliate' ), is_array( $affiliate ) && isset( $affiliate['referral_code'] ) ? $affiliate['referral_code'] : '', __( 'Unavailable', 'nxt-affiliate' ) ); ?>
					</div>
				</section>

				<section class="nxtaf-coupon-section">
					<h2><?php esc_html_e( 'Notes', 'nxt-affiliate' ); ?></h2>
					<?php if ( ! empty( $mapping['notes'] ) ) : ?>
						<div class="nxtaf-coupon-notes"><?php echo nl2br( esc_html( $mapping['notes'] ) ); ?></div>
					<?php else : ?>
						<p class="nxtaf-muted"><?php esc_html_e( 'No internal notes have been added yet.', 'nxt-affiliate' ); ?></p>
					<?php endif; ?>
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
		<div class="nxtaf-coupon-detail">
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
		<div class="nxtaf-coupon-detail">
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
	 * Render a link row.
	 *
	 * @param string $label Label.
	 * @param string $url URL.
	 * @param string $link_text Link text.
	 * @param string $fallback Fallback text.
	 * @return void
	 */
	protected static function render_link_row( $label, $url, $link_text, $fallback ) {
		?>
		<div class="nxtaf-coupon-detail">
			<strong><?php echo esc_html( $label ); ?></strong>
			<div>
				<?php if ( '' !== $url ) : ?>
					<a href="<?php echo esc_url( $url ); ?>"><?php echo esc_html( $link_text ); ?></a>
				<?php else : ?>
					<?php echo esc_html( $fallback ); ?>
				<?php endif; ?>
			</div>
		</div>
		<?php
	}

	/**
	 * Build an affiliate label from detail data.
	 *
	 * @param array|null $affiliate Affiliate data.
	 * @return string
	 */
	protected static function get_affiliate_label( $affiliate ) {
		if ( empty( $affiliate ) || ! is_array( $affiliate ) ) {
			return '';
		}

		return trim(
			sprintf(
				'%1$s (%2$s)',
				isset( $affiliate['full_name'] ) ? $affiliate['full_name'] : __( 'Affiliate', 'nxt-affiliate' ),
				isset( $affiliate['affiliate_number'] ) ? $affiliate['affiliate_number'] : ''
			)
		);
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
