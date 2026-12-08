<?php
/**
 * Shared plugin configuration.
 *
 * @package NXT_Affiliate
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Class NXTAF_Config
 */
class NXTAF_Config {


	/**
	 * Get the text domain.
	 *
	 * @return string
	 */
	public static function get_text_domain() {
		return 'nxt-affiliate';
	}

	/**
	 * Get the management capability.
	 *
	 * @return string
	 */
	public static function get_capability() {
		return (string) apply_filters( 'nxtaf_manage_capability', 'manage_options' );
	}

	/**
	 * Get the top-level admin page slug.
	 *
	 * @return string
	 */
	public static function get_admin_page_slug() {
		return self::get_dashboard_page_slug();
	}

	/**
	 * Get the dashboard page slug.
	 *
	 * @return string
	 */
	public static function get_dashboard_page_slug() {
		return 'nxtaf-dashboard';
	}

	/**
	 * Get the applications page slug.
	 *
	 * @return string
	 */
	public static function get_applications_page_slug() {
		return 'nxtaf-applications';
	}

	/**
	 * Get the affiliates page slug.
	 *
	 * @return string
	 */
	public static function get_affiliates_page_slug() {
		return 'nxtaf-affiliates';
	}

	/**
	 * Get the coupons page slug.
	 *
	 * @return string
	 */
	public static function get_coupons_page_slug() {
		return 'nxtaf-coupons';
	}

	/**
	 * Get the tracking page slug.
	 *
	 * @return string
	 */
	public static function get_tracking_page_slug() {
		return 'nxtaf-tracking';
	}

	/**
	 * Get the commissions page slug.
	 *
	 * @return string
	 */
	public static function get_commissions_page_slug() {
		return 'nxtaf-commissions';
	}

	/**
	 * Get the payments page slug.
	 *
	 * @return string
	 */
	public static function get_payments_page_slug() {
		return 'nxtaf-payments';
	}

	/**
	 * Get the reports page slug.
	 *
	 * @return string
	 */
	public static function get_reports_page_slug() {
		return 'nxtaf-reports';
	}

	/**
	 * Get the notifications page slug.
	 *
	 * @return string
	 */
	public static function get_notifications_page_slug() {
		return 'nxtaf-notifications';
	}

	/**
	 * Get the upgrade page slug.
	 *
	 * @return string
	 */
	public static function get_upgrade_page_slug() {
		return 'nxtaf-upgrade';
	}

	/**
	 * Get the settings page slug.
	 *
	 * @return string
	 */
	public static function get_settings_page_slug() {
		return 'nxtaf-settings';
	}

	/**
	 * Get application statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_application_statuses() {
		return array(
			'pending'      => __( 'Pending', 'nxt-affiliate' ),
			'pending_info' => __( 'Pending Info', 'nxt-affiliate' ),
			'approved'     => __( 'Approved', 'nxt-affiliate' ),
			'rejected'     => __( 'Rejected', 'nxt-affiliate' ),
			'blocked'      => __( 'Blocked', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a label for a status key.
	 *
	 * @param  string $status Status key.
	 * @return string
	 */
	public static function get_status_label( $status ) {
		$statuses = self::get_application_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get affiliate statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_affiliate_statuses() {
		return array(
			'active'        => __( 'Active', 'nxt-affiliate' ),
			'inactive'      => __( 'Inactive', 'nxt-affiliate' ),
			'pending_setup' => __( 'Pending Setup', 'nxt-affiliate' ),
			'suspended'     => __( 'Suspended', 'nxt-affiliate' ),
			'blocked'       => __( 'Blocked', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get an affiliate status label.
	 *
	 * @param  string $status Status key.
	 * @return string
	 */
	public static function get_affiliate_status_label( $status ) {
		$statuses = self::get_affiliate_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get portal statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_portal_statuses() {
		return array(
			'enabled'  => __( 'Enabled', 'nxt-affiliate' ),
			'disabled' => __( 'Disabled', 'nxt-affiliate' ),
			'pending'  => __( 'Pending', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a portal status label.
	 *
	 * @param  string $status Status key.
	 * @return string
	 */
	public static function get_portal_status_label( $status ) {
		$statuses = self::get_portal_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get coupon mapping statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_coupon_mapping_statuses() {
		return array(
			'active'   => __( 'Active', 'nxt-affiliate' ),
			'inactive' => __( 'Inactive', 'nxt-affiliate' ),
			'orphaned' => __( 'Orphaned', 'nxt-affiliate' ),
			'expired'  => __( 'Expired', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get coupon mapping statuses that are editable in Free.
	 *
	 * @return array<string, string>
	 */
	public static function get_coupon_editable_mapping_statuses() {
		$statuses = self::get_coupon_mapping_statuses();

		return array_intersect_key(
			$statuses,
			array(
				'active'   => true,
				'inactive' => true,
			)
		);
	}

	/**
	 * Get a coupon mapping status label.
	 *
	 * @param  string $status Status key.
	 * @return string
	 */
	public static function get_coupon_mapping_status_label( $status ) {
		$statuses = self::get_coupon_mapping_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get WooCommerce coupon snapshot statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_coupon_status_snapshots() {
		return array(
			'valid'   => __( 'Valid', 'nxt-affiliate' ),
			'expired' => __( 'Expired', 'nxt-affiliate' ),
			'deleted' => __( 'Deleted', 'nxt-affiliate' ),
			'draft'   => __( 'Draft', 'nxt-affiliate' ),
			'invalid' => __( 'Invalid', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a WooCommerce coupon snapshot label.
	 *
	 * @param  string $status Status key.
	 * @return string
	 */
	public static function get_coupon_status_snapshot_label( $status ) {
		$statuses = self::get_coupon_status_snapshots();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get tracking source types.
	 *
	 * @return array<string, string>
	 */
	public static function get_tracking_source_types() {
		$source_types = array(
			'coupon' => __( 'Coupon', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_tracking_source_types', $source_types );
	}

	/**
	 * Get a tracking source type label.
	 *
	 * @param  string $source_type Source type key.
	 * @return string
	 */
	public static function get_tracking_source_type_label( $source_type ) {
		$source_types = self::get_tracking_source_types();
		return isset( $source_types[ $source_type ] ) ? $source_types[ $source_type ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get tracking statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_tracking_statuses() {
		return array(
			'tracked'     => __( 'Tracked', 'nxt-affiliate' ),
			'rejected'    => __( 'Rejected', 'nxt-affiliate' ),
			'invalidated' => __( 'Invalidated', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a tracking status label.
	 *
	 * @param  string $status Tracking status key.
	 * @return string
	 */
	public static function get_tracking_status_label( $status ) {
		$statuses = self::get_tracking_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get tracking reason code labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_tracking_reason_codes() {
		$reason_codes = array(
			'coupon_not_found'             => __( 'Coupon not found', 'nxt-affiliate' ),
			'coupon_not_mapped'            => __( 'Coupon not mapped', 'nxt-affiliate' ),
			'coupon_mapping_inactive'      => __( 'Coupon mapping inactive', 'nxt-affiliate' ),
			'coupon_expired'               => __( 'Coupon expired', 'nxt-affiliate' ),
			'coupon_deleted'               => __( 'Coupon deleted', 'nxt-affiliate' ),
			'coupon_invalid'               => __( 'Coupon invalid', 'nxt-affiliate' ),
			'affiliate_not_found'          => __( 'Affiliate not found', 'nxt-affiliate' ),
			'affiliate_not_active'         => __( 'Affiliate not active', 'nxt-affiliate' ),
			'affiliate_trashed'            => __( 'Affiliate trashed', 'nxt-affiliate' ),
			'affiliate_blocked'            => __( 'Affiliate blocked', 'nxt-affiliate' ),
			'affiliate_suspended'          => __( 'Affiliate suspended', 'nxt-affiliate' ),
			'ambiguous_multi_coupon'       => __( 'Ambiguous multi-coupon', 'nxt-affiliate' ),
			'another_affiliate_coupon_won' => __( 'Another affiliate coupon won', 'nxt-affiliate' ),
			'duplicate_order_tracking'     => __( 'Duplicate order tracking', 'nxt-affiliate' ),
			'multiple_affiliate_coupons'   => __( 'Another affiliate coupon won', 'nxt-affiliate' ),
			'order_not_found'              => __( 'Order not found', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_tracking_reason_codes', $reason_codes );
	}

	/**
	 * Get a tracking reason code label.
	 *
	 * @param  string $reason_code Reason code.
	 * @return string
	 */
	public static function get_tracking_reason_code_label( $reason_code ) {
		$reason_codes = self::get_tracking_reason_codes();
		return isset( $reason_codes[ $reason_code ] ) ? $reason_codes[ $reason_code ] : __( 'None', 'nxt-affiliate' );
	}

	/**
	 * Get commission statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_commission_statuses() {
		return array(
			'pending'     => __( 'Pending', 'nxt-affiliate' ),
			'approved'    => __( 'Approved', 'nxt-affiliate' ),
			'rejected'    => __( 'Rejected', 'nxt-affiliate' ),
			'paid'        => __( 'Paid', 'nxt-affiliate' ),
			'invalidated' => __( 'Invalidated', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a commission status label.
	 *
	 * @param  string $status Commission status key.
	 * @return string
	 */
	public static function get_commission_status_label( $status ) {
		$statuses = self::get_commission_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get commission reason code labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_commission_reason_codes() {
		return array(
			'tracking_not_found'     => __( 'Tracking not found', 'nxt-affiliate' ),
			'tracking_not_valid'     => __( 'Tracking not valid', 'nxt-affiliate' ),
			'duplicate_commission'   => __( 'Duplicate commission', 'nxt-affiliate' ),
			'commission_generated'   => __( 'Commission generated', 'nxt-affiliate' ),
			'commission_rejected'    => __( 'Commission rejected', 'nxt-affiliate' ),
			'manual_rejection'       => __( 'Manual rejection', 'nxt-affiliate' ),
			'order_refunded'         => __( 'Order refunded', 'nxt-affiliate' ),
			'order_cancelled'        => __( 'Order cancelled', 'nxt-affiliate' ),
			'manual_invalidation'    => __( 'Manual invalidation', 'nxt-affiliate' ),
			'invalid_base_amount'    => __( 'Invalid base amount', 'nxt-affiliate' ),
			'affiliate_not_eligible' => __( 'Affiliate not eligible', 'nxt-affiliate' ),
			'rule_not_matched'       => __( 'Rule not matched', 'nxt-affiliate' ),
			'coupon_override_used'   => __( 'Coupon override used', 'nxt-affiliate' ),
			'partial_refund_applied' => __( 'Partial refund applied', 'nxt-affiliate' ),
			'full_refund_applied'    => __( 'Full refund applied', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a commission reason code label.
	 *
	 * @param  string $reason_code Reason code.
	 * @return string
	 */
	public static function get_commission_reason_code_label( $reason_code ) {
		$reason_codes = self::get_commission_reason_codes();
		return isset( $reason_codes[ $reason_code ] ) ? $reason_codes[ $reason_code ] : __( 'None', 'nxt-affiliate' );
	}

	/**
	 * Get commission types.
	 *
	 * @return array<string, string>
	 */
	public static function get_commission_types() {
		$types = array(
			'fixed'      => __( 'Fixed', 'nxt-affiliate' ),
			'percentage' => __( 'Percentage', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_commission_types', $types );
	}

	/**
	 * Get a commission type label.
	 *
	 * @param  string $commission_type Commission type key.
	 * @return string
	 */
	public static function get_commission_type_label( $commission_type ) {
		$types = self::get_commission_types();
		return isset( $types[ $commission_type ] ) ? $types[ $commission_type ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get commission base options.
	 *
	 * @return array<string, string>
	 */
	public static function get_commission_base_options() {
		$options = array(
			'discounted_product_subtotal_excl_shipping_tax' => __( 'Discounted product subtotal excluding shipping and tax', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_commission_base_options', $options );
	}

	/**
	 * Get a commission base label.
	 *
	 * @param  string $base_key Base rule key.
	 * @return string
	 */
	public static function get_commission_base_label( $base_key ) {
		$bases = self::get_commission_base_options();
		return isset( $bases[ $base_key ] ) ? $bases[ $base_key ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get commission auto-approval modes for Free.
	 *
	 * @return array<string, string>
	 */
	public static function get_commission_auto_approval_modes() {
		$modes = array(
			'manual_only'             => __( 'Manual only', 'nxt-affiliate' ),
			'completed_only'          => __( 'Completed only', 'nxt-affiliate' ),
			'processing_or_completed' => __( 'Processing or completed', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_commission_auto_approval_modes', $modes );
	}

	/**
	 * Get payment statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_payment_statuses() {
		return array(
			'draft'      => __( 'Draft', 'nxt-affiliate' ),
			'hold'       => __( 'Hold', 'nxt-affiliate' ),
			'processing' => __( 'Processing', 'nxt-affiliate' ),
			'paid'       => __( 'Paid', 'nxt-affiliate' ),
			'cancelled'  => __( 'Cancelled', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a payment status label.
	 *
	 * @param  string $status Payment status key.
	 * @return string
	 */
	public static function get_payment_status_label( $status ) {
		$statuses = self::get_payment_statuses();
		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get payment method labels.
	 *
	 * @return array<string, string>
	 */
	public static function get_payment_methods() {
		return array(
			'manual'        => __( 'Manual', 'nxt-affiliate' ),
			'bank_transfer' => __( 'Bank Transfer', 'nxt-affiliate' ),
			'paypal'        => __( 'PayPal', 'nxt-affiliate' ),
			'upi'           => __( 'UPI', 'nxt-affiliate' ),
			'other'         => __( 'Other', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a payment method label.
	 *
	 * @param  string $payment_method Payment method key.
	 * @return string
	 */
	public static function get_payment_method_label( $payment_method ) {
		$methods = self::get_payment_methods();
		return isset( $methods[ $payment_method ] ) ? $methods[ $payment_method ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get supported notification channels.
	 *
	 * @return array<string, string>
	 */
	public static function get_notification_channels() {
		return array(
			'email'              => __( 'Email', 'nxt-affiliate' ),
			'portal'             => __( 'Portal', 'nxt-affiliate' ),
			'cloud_chat'         => __( 'NXT Cloud Chat', 'nxt-affiliate' ),
			'sms'                => __( 'SMS', 'nxt-affiliate' ),
			'web_push'           => __( 'Web Push', 'nxt-affiliate' ),
			'slack_webhook'      => __( 'Slack / Webhook', 'nxt-affiliate' ),
			'custom_integration' => __( 'Custom Integration', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a notification channel label.
	 *
	 * @param  string $channel Channel key.
	 * @return string
	 */
	public static function get_notification_channel_label( $channel ) {
		$channels = self::get_notification_channels();
		$channel  = sanitize_key( (string) $channel );

		return isset( $channels[ $channel ] ) ? $channels[ $channel ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get notification delivery statuses.
	 *
	 * @return array<string, string>
	 */
	public static function get_notification_statuses() {
		return array(
			'pending' => __( 'Pending', 'nxt-affiliate' ),
			'sent'    => __( 'Sent', 'nxt-affiliate' ),
			'failed'  => __( 'Failed', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get a notification status label.
	 *
	 * @param  string $status Status key.
	 * @return string
	 */
	public static function get_notification_status_label( $status ) {
		$statuses = self::get_notification_statuses();
		$status   = sanitize_key( (string) $status );

		return isset( $statuses[ $status ] ) ? $statuses[ $status ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get supported recipient modes for notification settings.
	 *
	 * @return array<string, string>
	 */
	public static function get_notification_recipient_modes() {
		return array(
			'site_admin'             => __( 'Site Admin', 'nxt-affiliate' ),
			'site_admin_plus_custom' => __( 'Site Admin + Custom', 'nxt-affiliate' ),
			'application_email'      => __( 'Application Email', 'nxt-affiliate' ),
			'affiliate_email'        => __( 'Affiliate Email', 'nxt-affiliate' ),
			'custom'                 => __( 'Custom Recipients', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get supported email content types.
	 *
	 * @return array<string, string>
	 */
	public static function get_notification_email_content_types() {
		return array(
			'text/html'  => __( 'text/html', 'nxt-affiliate' ),
			'text/plain' => __( 'text/plain', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get email header alignment options.
	 *
	 * @return array<string, string>
	 */
	public static function get_notification_email_header_alignments() {
		return array(
			'left'   => __( 'Left', 'nxt-affiliate' ),
			'center' => __( 'Center', 'nxt-affiliate' ),
			'right'  => __( 'Right', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get email font family options.
	 *
	 * @return array<string, string>
	 */
	public static function get_notification_email_font_families() {
		return array(
			'helvetica' => __( 'Helvetica', 'nxt-affiliate' ),
			'arial'     => __( 'Arial', 'nxt-affiliate' ),
			'georgia'   => __( 'Georgia', 'nxt-affiliate' ),
			'verdana'   => __( 'Verdana', 'nxt-affiliate' ),
			'tahoma'    => __( 'Tahoma', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get Payments tabs.
	 *
	 * @return array<string, string>
	 */
	public static function get_payment_tabs() {
		return array(
			'all'        => __( 'All', 'nxt-affiliate' ),
			'draft'      => __( 'Draft', 'nxt-affiliate' ),
			'hold'       => __( 'Hold', 'nxt-affiliate' ),
			'processing' => __( 'Processing', 'nxt-affiliate' ),
			'paid'       => __( 'Paid', 'nxt-affiliate' ),
			'cancelled'  => __( 'Cancelled', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get payment table columns.
	 *
	 * @return array<string, string>
	 */
	public static function get_payment_columns() {
		return array(
			'payment_number'       => __( 'Payment ID', 'nxt-affiliate' ),
			'created_at'           => __( 'Date', 'nxt-affiliate' ),
			'affiliate'            => __( 'Affiliate', 'nxt-affiliate' ),
			'gross_amount'         => __( 'Gross Amount', 'nxt-affiliate' ),
			'net_amount'           => __( 'Net Amount', 'nxt-affiliate' ),
			'payment_method'       => __( 'Payment Method', 'nxt-affiliate' ),
			'reference_number'     => __( 'Reference Number', 'nxt-affiliate' ),
			'status'               => __( 'Status', 'nxt-affiliate' ),
			'currency'             => __( 'Currency', 'nxt-affiliate' ),
			'adjustment_amount'    => __( 'Adjustment Amount', 'nxt-affiliate' ),
			'paid_at'              => __( 'Paid At', 'nxt-affiliate' ),
			'paid_by'              => __( 'Paid By', 'nxt-affiliate' ),
			'updated_at'           => __( 'Updated At', 'nxt-affiliate' ),
			'commission_count'     => __( 'Commission Count', 'nxt-affiliate' ),
			'partial_refund_count' => __( 'Partial Refund Count', 'nxt-affiliate' ),
			'actions'              => __( 'Actions', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get default visible payment columns.
	 *
	 * @return string[]
	 */
	public static function get_default_payment_columns() {
		return array(
			'payment_number',
			'created_at',
			'affiliate',
			'gross_amount',
			'net_amount',
			'payment_method',
			'reference_number',
			'status',
			'actions',
		);
	}

	/**
	 * Get the payment number prefix.
	 *
	 * @return string
	 */
	public static function get_payment_number_prefix() {
		return (string) apply_filters( 'nxtaf_payment_number_prefix', 'PAY-' );
	}

	/**
	 * Get the payment number padding length.
	 *
	 * @return int
	 */
	public static function get_payment_number_padding() {
		return (int) apply_filters( 'nxtaf_payment_number_padding', 6 );
	}

	/**
	 * Get the notification number prefix.
	 *
	 * @return string
	 */
	public static function get_notification_number_prefix() {
		return (string) apply_filters( 'nxtaf_notification_number_prefix', 'NTF-' );
	}

	/**
	 * Get the notification number padding length.
	 *
	 * @return int
	 */
	public static function get_notification_number_padding() {
		return (int) apply_filters( 'nxtaf_notification_number_padding', 6 );
	}

	/**
	 * Get payments list items per page.
	 *
	 * @return int
	 */
	public static function get_payments_per_page() {
		return (int) apply_filters( 'nxtaf_payments_per_page', 20 );
	}

	/**
	 * Get eligible-commission workspace rows per page.
	 *
	 * @return int
	 */
	public static function get_payment_workspace_per_page() {
		return (int) apply_filters( 'nxtaf_payment_workspace_per_page', 20 );
	}

	/**
	 * Get Reports tabs.
	 *
	 * @return array<string, string>
	 */
	public static function get_report_tabs() {
		return array(
			'overview'    => __( 'Overview', 'nxt-affiliate' ),
			'tracking'    => __( 'Tracking', 'nxt-affiliate' ),
			'commissions' => __( 'Commissions', 'nxt-affiliate' ),
			'payments'    => __( 'Payments', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get report date presets.
	 *
	 * @return array<string, string>
	 */
	public static function get_report_date_presets() {
		return array(
			'today'        => __( 'Today', 'nxt-affiliate' ),
			'yesterday'    => __( 'Yesterday', 'nxt-affiliate' ),
			'last_7_days'  => __( 'Last 7 Days', 'nxt-affiliate' ),
			'last_30_days' => __( 'Last 30 Days', 'nxt-affiliate' ),
			'this_month'   => __( 'This Month', 'nxt-affiliate' ),
			'last_month'   => __( 'Last Month', 'nxt-affiliate' ),
			'custom'       => __( 'Custom', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get Commissions tabs.
	 *
	 * @return array<string, string>
	 */
	public static function get_commission_tabs() {
		return array(
			'all'         => __( 'All', 'nxt-affiliate' ),
			'pending'     => __( 'Pending', 'nxt-affiliate' ),
			'approved'    => __( 'Approved', 'nxt-affiliate' ),
			'rejected'    => __( 'Rejected', 'nxt-affiliate' ),
			'paid'        => __( 'Paid', 'nxt-affiliate' ),
			'invalidated' => __( 'Invalidated', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get commission table columns.
	 *
	 * @return array<string, string>
	 */
	public static function get_commission_columns() {
		return array(
			'commission_number'    => __( 'Commission ID', 'nxt-affiliate' ),
			'created_at'           => __( 'Date', 'nxt-affiliate' ),
			'affiliate'            => __( 'Affiliate', 'nxt-affiliate' ),
			'order_id'             => __( 'Order ID', 'nxt-affiliate' ),
			'source_type'          => __( 'Source', 'nxt-affiliate' ),
			'base_amount'          => __( 'Base Amount', 'nxt-affiliate' ),
			'commission_amount'    => __( 'Commission Amount', 'nxt-affiliate' ),
			'status'               => __( 'Status', 'nxt-affiliate' ),
			'tracking_id'          => __( 'Tracking ID', 'nxt-affiliate' ),
			'coupon_code_snapshot' => __( 'Coupon Code', 'nxt-affiliate' ),
			'coupon_id'            => __( 'Coupon ID', 'nxt-affiliate' ),
			'customer'             => __( 'Customer', 'nxt-affiliate' ),
			'commission_type'      => __( 'Commission Type', 'nxt-affiliate' ),
			'commission_rate'      => __( 'Commission Rate', 'nxt-affiliate' ),
			'currency'             => __( 'Currency', 'nxt-affiliate' ),
			'reason_code'          => __( 'Reason Code', 'nxt-affiliate' ),
			'approved_at'          => __( 'Approved At', 'nxt-affiliate' ),
			'paid_at'              => __( 'Paid At', 'nxt-affiliate' ),
			'updated_at'           => __( 'Updated At', 'nxt-affiliate' ),
			'actions'              => __( 'Actions', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get default visible commission columns.
	 *
	 * @return string[]
	 */
	public static function get_default_commission_columns() {
		return array(
			'commission_number',
			'created_at',
			'affiliate',
			'order_id',
			'source_type',
			'base_amount',
			'commission_amount',
			'status',
			'actions',
		);
	}

	/**
	 * Get the commission number prefix.
	 *
	 * @return string
	 */
	public static function get_commission_number_prefix() {
		return (string) apply_filters( 'nxtaf_commission_number_prefix', 'COM-' );
	}

	/**
	 * Get the commission number padding length.
	 *
	 * @return int
	 */
	public static function get_commission_number_padding() {
		return (int) apply_filters( 'nxtaf_commission_number_padding', 6 );
	}

	/**
	 * Get commission list items per page.
	 *
	 * @return int
	 */
	public static function get_commissions_per_page() {
		return (int) apply_filters( 'nxtaf_commissions_per_page', 20 );
	}

	/**
	 * Get Tracking tabs.
	 *
	 * @return array<string, string>
	 */
	public static function get_tracking_tabs() {
		return array(
			'coupon_attributions' => __( 'Coupon Attributions', 'nxt-affiliate' ),
			'rejected'            => __( 'Rejected', 'nxt-affiliate' ),
			'all'                 => __( 'All', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get tracking table columns.
	 *
	 * @return array<string, string>
	 */
	public static function get_tracking_columns() {
		return array(
			'tracking_number'      => __( 'Tracking ID', 'nxt-affiliate' ),
			'created_at'           => __( 'Date', 'nxt-affiliate' ),
			'affiliate'            => __( 'Affiliate', 'nxt-affiliate' ),
			'coupon_code_snapshot' => __( 'Coupon Code', 'nxt-affiliate' ),
			'order_id'             => __( 'Order ID', 'nxt-affiliate' ),
			'customer'             => __( 'Customer', 'nxt-affiliate' ),
			'source_type'          => __( 'Source', 'nxt-affiliate' ),
			'status'               => __( 'Status', 'nxt-affiliate' ),
			'coupon_id'            => __( 'Coupon ID', 'nxt-affiliate' ),
			'affiliate_id'         => __( 'Affiliate ID', 'nxt-affiliate' ),
			'customer_id'          => __( 'Customer ID', 'nxt-affiliate' ),
			'reason_code'          => __( 'Reason Code', 'nxt-affiliate' ),
			'notes_preview'        => __( 'Notes Preview', 'nxt-affiliate' ),
			'updated_at'           => __( 'Updated At', 'nxt-affiliate' ),
			'actions'              => __( 'Actions', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get default visible tracking columns.
	 *
	 * @return string[]
	 */
	public static function get_default_tracking_columns() {
		return array(
			'tracking_number',
			'created_at',
			'affiliate',
			'coupon_code_snapshot',
			'order_id',
			'customer',
			'source_type',
			'status',
			'actions',
		);
	}

	/**
	 * Get the tracking number prefix.
	 *
	 * @return string
	 */
	public static function get_tracking_number_prefix() {
		return (string) apply_filters( 'nxtaf_tracking_number_prefix', 'TRN-' );
	}

	/**
	 * Get the tracking number padding length.
	 *
	 * @return int
	 */
	public static function get_tracking_number_padding() {
		return (int) apply_filters( 'nxtaf_tracking_number_padding', 6 );
	}

	/**
	 * Get tracking list items per page.
	 *
	 * @return int
	 */
	public static function get_tracking_per_page() {
		return (int) apply_filters( 'nxtaf_tracking_per_page', 20 );
	}

	/**
	 * Get coupon tabs.
	 *
	 * @return array<string, string>
	 */
	public static function get_coupon_tabs() {
		return array(
			'all'        => __( 'All', 'nxt-affiliate' ),
			'active'     => __( 'Active', 'nxt-affiliate' ),
			'inactive'   => __( 'Inactive', 'nxt-affiliate' ),
			'expired'    => __( 'Expired', 'nxt-affiliate' ),
			'orphaned'   => __( 'Orphaned', 'nxt-affiliate' ),
			'unassigned' => __( 'Unassigned', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get coupon expiry state filters.
	 *
	 * @return array<string, string>
	 */
	public static function get_coupon_expiry_states() {
		return array(
			''            => __( 'Any expiry state', 'nxt-affiliate' ),
			'expired'     => __( 'Expired', 'nxt-affiliate' ),
			'not_expired' => __( 'Not expired', 'nxt-affiliate' ),
			'no_expiry'   => __( 'No expiry date', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get coupon table columns.
	 *
	 * @return array<string, string>
	 */
	public static function get_coupon_columns() {
		return array(
			'mapping_number'         => __( 'Mapping ID', 'nxt-affiliate' ),
			'coupon_code_snapshot'   => __( 'Coupon Code', 'nxt-affiliate' ),
			'coupon_id'              => __( 'Coupon ID', 'nxt-affiliate' ),
			'affiliate'              => __( 'Affiliate', 'nxt-affiliate' ),
			'affiliate_id'           => __( 'Affiliate ID', 'nxt-affiliate' ),
			'mapping_status'         => __( 'Mapping Status', 'nxt-affiliate' ),
			'coupon_status_snapshot' => __( 'WooCommerce Status', 'nxt-affiliate' ),
			'discount_type'          => __( 'Discount Type', 'nxt-affiliate' ),
			'amount'                 => __( 'Amount', 'nxt-affiliate' ),
			'expiry_date'            => __( 'Expiry Date', 'nxt-affiliate' ),
			'usage_limit'            => __( 'Usage Limit', 'nxt-affiliate' ),
			'usage_count'            => __( 'Usage Count', 'nxt-affiliate' ),
			'notes_preview'          => __( 'Notes Preview', 'nxt-affiliate' ),
			'created_at'             => __( 'Created Date', 'nxt-affiliate' ),
			'updated_at'             => __( 'Updated Date', 'nxt-affiliate' ),
			'last_synced_at'         => __( 'Last Synced At', 'nxt-affiliate' ),
			'actions'                => __( 'Actions', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get default visible coupon columns.
	 *
	 * @return string[]
	 */
	public static function get_default_coupon_columns() {
		return array(
			'coupon_code_snapshot',
			'affiliate',
			'mapping_status',
			'coupon_status_snapshot',
			'discount_type',
			'amount',
			'expiry_date',
			'actions',
		);
	}

	/**
	 * Get coupon bulk actions.
	 *
	 * @return array<string, string>
	 */
	public static function get_coupon_bulk_actions() {
		return array(
			'activate_mapping'   => __( 'Activate Mapping', 'nxt-affiliate' ),
			'inactivate_mapping' => __( 'Inactivate Mapping', 'nxt-affiliate' ),
			'unassign_affiliate' => __( 'Unassign Affiliate', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get coupon mapping number prefix.
	 *
	 * @return string
	 */
	public static function get_coupon_mapping_number_prefix() {
		return (string) apply_filters( 'nxtaf_coupon_mapping_number_prefix', 'CPM-' );
	}

	/**
	 * Get coupon mapping number padding length.
	 *
	 * @return int
	 */
	public static function get_coupon_mapping_number_padding() {
		return (int) apply_filters( 'nxtaf_coupon_mapping_number_padding', 6 );
	}

	/**
	 * Get coupons list items per page.
	 *
	 * @return int
	 */
	public static function get_coupons_per_page() {
		return (int) apply_filters( 'nxtaf_coupons_per_page', 20 );
	}

	/**
	 * Get affiliate source types.
	 *
	 * @return array<string, string>
	 */
	public static function get_affiliate_source_types() {
		return array(
			'application' => __( 'Application', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get an affiliate source type label.
	 *
	 * @param  string $source_type Source type key.
	 * @return string
	 */
	public static function get_affiliate_source_type_label( $source_type ) {
		$source_types = self::get_affiliate_source_types();
		return isset( $source_types[ $source_type ] ) ? $source_types[ $source_type ] : __( 'Unknown', 'nxt-affiliate' );
	}

	/**
	 * Get gender options.
	 *
	 * @return array<string, string>
	 */
	public static function get_gender_options() {
		return array(
			'female'            => __( 'Female', 'nxt-affiliate' ),
			'male'              => __( 'Male', 'nxt-affiliate' ),
			'non_binary'        => __( 'Non-binary', 'nxt-affiliate' ),
			'prefer_not_to_say' => __( 'Prefer not to say', 'nxt-affiliate' ),
			'other'             => __( 'Other', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get promotion methods.
	 *
	 * @return array<string, string>
	 */
	public static function get_promotion_methods() {
		return array(
			'youtube_videos'     => __( 'YouTube Videos', 'nxt-affiliate' ),
			'social_media'       => __( 'Social Media', 'nxt-affiliate' ),
			'blog_posts'         => __( 'Blog Posts', 'nxt-affiliate' ),
			'email_marketing'    => __( 'Email Marketing', 'nxt-affiliate' ),
			'communities_forums' => __( 'Communities / Forums', 'nxt-affiliate' ),
			'podcasts'           => __( 'Podcasts', 'nxt-affiliate' ),
			'paid_ads'           => __( 'Paid Ads', 'nxt-affiliate' ),
			'other'              => __( 'Other', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get country / region options from the bundled country dataset.
	 *
	 * @return array<string, string>
	 */
	public static function get_country_region_options() {
		$options = array();

		foreach ( self::get_country_region_data() as $country ) {
			$country_name = self::normalize_country_region_name(
				isset( $country['country_name'] ) ? $country['country_name'] : ''
			);

			if ( '' === $country_name ) {
				continue;
			}

			$options[ $country_name ] = $country_name;
		}

		if ( ! empty( $options ) ) {
			asort( $options, SORT_NATURAL | SORT_FLAG_CASE );
		}

		return $options;
	}

	/**
	 * Normalize one country / region value against the bundled dataset.
	 *
	 * @param  mixed $value Raw value.
	 * @return string
	 */
	public static function normalize_country_region_value( $value ) {
		$value = is_scalar( $value ) ? trim( (string) $value ) : '';

		if ( '' === $value ) {
			return '';
		}

		$options = self::get_country_region_options();

		if ( isset( $options[ $value ] ) ) {
			return $options[ $value ];
		}

		$value_upper = strtoupper( $value );

		foreach ( self::get_country_region_data() as $country ) {
			$country_name = self::normalize_country_region_name(
				isset( $country['country_name'] ) ? $country['country_name'] : ''
			);
			$iso2         = isset( $country['iso2'] ) ? strtoupper( trim( (string) $country['iso2'] ) ) : '';

			if ( '' !== $iso2 && $value_upper === $iso2 ) {
				return $country_name;
			}

			if ( '' !== $country_name && 0 === strcasecmp( $value, $country_name ) ) {
				return $country_name;
			}
		}

		return '';
	}

	/**
	 * Get raw country / region rows from the bundled JSON file.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	protected static function get_country_region_data() {
		static $country_data = null;

		if ( is_array( $country_data ) ) {
			return $country_data;
		}

		$country_data = array();
		$file_path    = NXTAF_PATH . 'languages/nxtaf-country-codes.json';

		if ( ! file_exists( $file_path ) ) {
			return $country_data;
		}

		$decoded = wp_json_file_decode(
			$file_path,
			array(
				'associative' => true,
			)
		);

		if ( ! is_array( $decoded ) ) {
			return $country_data;
		}

		foreach ( $decoded as $country ) {
			if ( is_array( $country ) ) {
				$country_data[] = $country;
			}
		}

		return $country_data;
	}

	/**
	 * Normalize one country / region label from bundled data.
	 *
	 * @param  mixed $country_name Raw country name.
	 * @return string
	 */
	protected static function normalize_country_region_name( $country_name ) {
		if ( ! is_scalar( $country_name ) ) {
			return '';
		}

		return trim( html_entity_decode( (string) $country_name, ENT_QUOTES | ENT_HTML5, 'UTF-8' ) );
	}

	/**
	 * Get applications list columns.
	 *
	 * @return array<string, string>
	 */
	public static function get_available_columns() {
		return array(
			'application_number'  => __( 'Application ID', 'nxt-affiliate' ),
			'applied_date'        => __( 'Applied Date', 'nxt-affiliate' ),
			'full_name'           => __( 'Applicant Name', 'nxt-affiliate' ),
			'username'            => __( 'Username', 'nxt-affiliate' ),
			'email'               => __( 'Email', 'nxt-affiliate' ),
			'gender'              => __( 'Gender', 'nxt-affiliate' ),
			'website_profile_url' => __( 'Website / Profile URL', 'nxt-affiliate' ),
			'country_region'      => __( 'Country / Region', 'nxt-affiliate' ),
			'phone_number'        => __( 'Phone Number', 'nxt-affiliate' ),
			'whatsapp_number'     => __( 'WhatsApp Number', 'nxt-affiliate' ),
			'address_line_1'      => __( 'Address Line 1', 'nxt-affiliate' ),
			'address_line_2'      => __( 'Address Line 2', 'nxt-affiliate' ),
			'town_city'           => __( 'Town / City', 'nxt-affiliate' ),
			'state_county'        => __( 'State / County', 'nxt-affiliate' ),
			'postcode_zip'        => __( 'Postcode / ZIP', 'nxt-affiliate' ),
			'promotion_summary'   => __( 'Promotion Summary', 'nxt-affiliate' ),
			'status'              => __( 'Status', 'nxt-affiliate' ),
			'actions'             => __( 'Actions', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get default visible columns.
	 *
	 * @return string[]
	 */
	public static function get_default_visible_columns() {
		return array(
			'application_number',
			'applied_date',
			'full_name',
			'username',
			'email',
			'gender',
			'website_profile_url',
			'country_region',
			'status',
			'actions',
		);
	}

	/**
	 * Get bulk actions.
	 *
	 * @return array<string, string>
	 */
	public static function get_bulk_actions() {
		return array(
			'approve'      => __( 'Approve', 'nxt-affiliate' ),
			'reject'       => __( 'Reject', 'nxt-affiliate' ),
			'request_info' => __( 'Request Info', 'nxt-affiliate' ),
			'block'        => __( 'Block', 'nxt-affiliate' ),
			'delete'       => __( 'Delete', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get affiliates list columns.
	 *
	 * @return array<string, string>
	 */
	public static function get_affiliate_columns() {
		return array(
			'affiliate_number'    => __( 'Affiliate ID', 'nxt-affiliate' ),
			'joined_date'         => __( 'Joined Date', 'nxt-affiliate' ),
			'full_name'           => __( 'Affiliate Name', 'nxt-affiliate' ),
			'username'            => __( 'Username', 'nxt-affiliate' ),
			'email'               => __( 'Email', 'nxt-affiliate' ),
			'referral_code'       => __( 'Referral Code', 'nxt-affiliate' ),
			'affiliate_status'    => __( 'Affiliate Status', 'nxt-affiliate' ),
			'portal_status'       => __( 'Portal Status', 'nxt-affiliate' ),
			'website_profile_url' => __( 'Website / Profile URL', 'nxt-affiliate' ),
			'phone_number'        => __( 'Phone Number', 'nxt-affiliate' ),
			'whatsapp_number'     => __( 'WhatsApp Number', 'nxt-affiliate' ),
			'gender'              => __( 'Gender', 'nxt-affiliate' ),
			'address_line_1'      => __( 'Address Line 1', 'nxt-affiliate' ),
			'address_line_2'      => __( 'Address Line 2', 'nxt-affiliate' ),
			'town_city'           => __( 'Town / City', 'nxt-affiliate' ),
			'state_county'        => __( 'State / County', 'nxt-affiliate' ),
			'country_region'      => __( 'Country / Region', 'nxt-affiliate' ),
			'postcode_zip'        => __( 'Postcode / ZIP', 'nxt-affiliate' ),
			'source_type'         => __( 'Source Type', 'nxt-affiliate' ),
			'linked_user'         => __( 'Linked User', 'nxt-affiliate' ),
			'approved_at'         => __( 'Approved At', 'nxt-affiliate' ),
			'actions'             => __( 'Actions', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get default visible affiliates columns.
	 *
	 * @return string[]
	 */
	public static function get_default_affiliate_columns() {
		return array(
			'affiliate_number',
			'joined_date',
			'full_name',
			'username',
			'email',
			'referral_code',
			'affiliate_status',
			'portal_status',
			'actions',
		);
	}

	/**
	 * Get affiliate bulk actions.
	 *
	 * @return array<string, string>
	 */
	public static function get_affiliate_bulk_actions() {
		return array(
			'activate'           => __( 'Activate', 'nxt-affiliate' ),
			'inactivate'         => __( 'Inactivate', 'nxt-affiliate' ),
			'suspend'            => __( 'Suspend', 'nxt-affiliate' ),
			'block'              => __( 'Block', 'nxt-affiliate' ),
			'enable_portal'      => __( 'Enable Portal', 'nxt-affiliate' ),
			'disable_portal'     => __( 'Disable Portal', 'nxt-affiliate' ),
			'move_to_trash'      => __( 'Move to Trash', 'nxt-affiliate' ),
			'restore'            => __( 'Restore', 'nxt-affiliate' ),
			'delete_permanently' => __( 'Delete Permanently', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get settings tabs.
	 *
	 * @return array<string, string>
	 */
	public static function get_settings_tabs() {
		$tabs = array(
			'general'              => __( 'General', 'nxt-affiliate' ),
			'registration'         => __( 'Registration', 'nxt-affiliate' ),
			'tracking'             => __( 'Tracking', 'nxt-affiliate' ),
			'commissions'          => __( 'Commissions', 'nxt-affiliate' ),
			'email'                => __( 'Emails', 'nxt-affiliate' ),
			'affiliate_management' => __( 'Affiliate Management', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_settings_tabs', $tabs );
	}

	/**
	 * Get the settings option name.
	 *
	 * @return string
	 */
	public static function get_settings_option_name() {
		return 'nxtaf_settings';
	}

	/**
	 * Get settings defaults.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings_defaults() {
		$defaults = array(
			'application_number_prefix'       => 'APP-',
			'delete_all_data_on_uninstall'    => 0,
			'login_button_url'                => '',
			'integration_rest_api_enabled'    => 0,
			'affiliate_portal_page_id'        => 0,
			'auto_enable_portal_on_approval'  => 0,
			'registration_access'             => 'anybody',
			'terms_conditions_page_id'        => 0,
			'enable_coupon_tracking'          => 1,
			'store_rejected_tracking_records' => 1,
			'winning_coupon_strategy'         => 'first_valid_affiliate_coupon',
			'enable_commission_generation'    => 1,
			'commission_type'                 => 'percentage',
			'commission_value'                => '10.00',
			'commission_base'                 => 'discounted_product_subtotal_excl_shipping_tax',
			'commission_auto_approval_mode'   => 'completed_only',
			'affiliate_trash_retention_days'  => 30,
			'affiliate_auto_cleanup_trashed'  => 0,
			'notifications'                   => array(),
		);

		return (array) apply_filters( 'nxtaf_settings_defaults', $defaults );
	}

	/**
	 * Get the available winning coupon strategies for Free.
	 *
	 * @return array<string, string>
	 */
	public static function get_tracking_winning_coupon_strategies() {
		$strategies = array(
			'first_valid_affiliate_coupon' => __( 'First valid affiliate coupon', 'nxt-affiliate' ),
		);

		return (array) apply_filters( 'nxtaf_tracking_winning_coupon_strategies', $strategies );
	}

	/**
	 * Get merged plugin settings.
	 *
	 * @return array<string, mixed>
	 */
	public static function get_settings() {
		$settings = get_option( self::get_settings_option_name(), array() );
		$settings = is_array( $settings ) ? $settings : array();

		return wp_parse_args( $settings, self::get_settings_defaults() );
	}

	/**
	 * Get the application number prefix.
	 *
	 * @return string
	 */
	public static function get_application_number_prefix() {
		$settings = self::get_settings();
		$prefix   = 'APP-';

		if ( ! empty( $settings['application_number_prefix'] ) ) {
			$prefix = sanitize_text_field( $settings['application_number_prefix'] );
		}

		return (string) apply_filters( 'nxtaf_application_number_prefix', $prefix );
	}

	/**
	 * Get registration access modes.
	 *
	 * @return array<string, string>
	 */
	public static function get_registration_access_modes() {
		return array(
			'anybody'        => __( 'Anybody', 'nxt-affiliate' ),
			'logged_in_only' => __( 'Only Logged-in Users', 'nxt-affiliate' ),
			'disabled'       => __( 'Disable', 'nxt-affiliate' ),
		);
	}

	/**
	 * Get the registration access mode.
	 *
	 * @return string
	 */
	public static function get_registration_access_mode() {
		$settings = self::get_settings();
		$mode     = isset( $settings['registration_access'] ) ? sanitize_key( (string) $settings['registration_access'] ) : 'anybody';
		$modes    = self::get_registration_access_modes();

		if ( ! isset( $modes[ $mode ] ) ) {
			$mode = 'anybody';
		}

		return $mode;
	}

	/**
	 * Determine whether uninstall should delete all plugin data.
	 *
	 * @return bool
	 */
	public static function should_delete_all_data_on_uninstall() {
		$settings = self::get_settings();

		return ! empty( $settings['delete_all_data_on_uninstall'] );
	}

	/**
	 * Get the configured custom login path or URL.
	 *
	 * @return string
	 */
	public static function get_login_button_url_setting() {
		$settings = self::get_settings();
		$value    = isset( $settings['login_button_url'] ) ? trim( (string) $settings['login_button_url'] ) : '';

		return '' !== $value ? $value : '';
	}

	/**
	 * Determine whether the authenticated integration REST API is enabled.
	 *
	 * @return bool
	 */
	public static function is_integration_rest_api_enabled() {
		$settings = self::get_settings();

		return ! empty( $settings['integration_rest_api_enabled'] );
	}

	/**
	 * Get the login URL used by frontend buttons and notifications.
	 *
	 * @param  string $redirect_to Optional redirect target.
	 * @return string
	 */
	public static function get_login_button_url( $redirect_to = '' ) {
		$redirect_to = is_string( $redirect_to ) ? trim( $redirect_to ) : '';
		$custom_url  = self::get_login_button_url_setting();

		if ( '' === $custom_url ) {
			return wp_login_url( $redirect_to );
		}

		if ( '/' === substr( $custom_url, 0, 1 ) ) {
			$custom_url = home_url( $custom_url );
		}

		$custom_url = esc_url_raw( $custom_url, array( 'http', 'https' ) );

		if ( '' === $custom_url ) {
			return wp_login_url( $redirect_to );
		}

		if ( '' !== $redirect_to ) {
			$custom_url = add_query_arg( 'redirect_to', $redirect_to, $custom_url );
		}

		return $custom_url;
	}

	/**
	 * Get the application number padding length.
	 *
	 * @return int
	 */
	public static function get_application_number_padding() {
		return (int) apply_filters( 'nxtaf_application_number_padding', 6 );
	}

	/**
	 * Get the affiliate number prefix.
	 *
	 * @return string
	 */
	public static function get_affiliate_number_prefix() {
		return (string) apply_filters( 'nxtaf_affiliate_number_prefix', 'AFF-' );
	}

	/**
	 * Get the affiliate number padding length.
	 *
	 * @return int
	 */
	public static function get_affiliate_number_padding() {
		return (int) apply_filters( 'nxtaf_affiliate_number_padding', 6 );
	}

	/**
	 * Format one coupon code for display.
	 *
	 * Coupon functionality remains case-flexible, but all UI output should
	 * present codes in uppercase for consistency.
	 *
	 * @param  mixed $coupon_code Raw coupon code.
	 * @return string
	 */
	public static function format_coupon_code_for_display( $coupon_code ) {
		$coupon_code = trim( (string) $coupon_code );

		if ( '' === $coupon_code ) {
			return '';
		}

		if ( function_exists( 'mb_strtoupper' ) ) {
			return mb_strtoupper( $coupon_code, 'UTF-8' );
		}

		return strtoupper( $coupon_code );
	}

	/**
	 * Get affiliates list items per page.
	 *
	 * @return int
	 */
	public static function get_affiliates_per_page() {
		return (int) apply_filters( 'nxtaf_affiliates_per_page', 20 );
	}

	/**
	 * Get minimum referral code length.
	 *
	 * @return int
	 */
	public static function get_referral_code_min_length() {
		return 4;
	}

	/**
	 * Get maximum referral code length.
	 *
	 * @return int
	 */
	public static function get_referral_code_max_length() {
		return 10;
	}

	/**
	 * Get list items per page.
	 *
	 * @return int
	 */
	public static function get_applications_per_page() {
		return (int) apply_filters( 'nxtaf_applications_per_page', 20 );
	}

	/**
	 * Get the configured terms page ID.
	 *
	 * @return int
	 */
	public static function get_terms_conditions_page_id() {
		$settings = self::get_settings();
		return isset( $settings['terms_conditions_page_id'] ) ? absint( $settings['terms_conditions_page_id'] ) : 0;
	}

	/**
	 * Get the configured affiliate portal page ID.
	 *
	 * @return int
	 */
	public static function get_affiliate_portal_page_id() {
		$settings = self::get_settings();
		return isset( $settings['affiliate_portal_page_id'] ) ? absint( $settings['affiliate_portal_page_id'] ) : 0;
	}

	/**
	 * Get the configured affiliate portal page URL.
	 *
	 * @return string
	 */
	public static function get_affiliate_portal_page_url() {
		$page_id = self::get_affiliate_portal_page_id();

		if ( $page_id < 1 || 'page' !== get_post_type( $page_id ) || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}

		$page_url = get_permalink( $page_id );
		return $page_url ? (string) $page_url : '';
	}

	/**
	 * Determine whether portal access should auto-enable after approval.
	 *
	 * @return bool
	 */
	public static function should_auto_enable_portal_on_approval() {
		$settings = self::get_settings();

		return ! empty( $settings['auto_enable_portal_on_approval'] );
	}

	/**
	 * Get the configured terms page URL.
	 *
	 * @return string
	 */
	public static function get_terms_conditions_page_url() {
		$page_id = self::get_terms_conditions_page_id();

		if ( $page_id < 1 || 'page' !== get_post_type( $page_id ) || 'publish' !== get_post_status( $page_id ) ) {
			return '';
		}

		$page_url = get_permalink( $page_id );
		return $page_url ? (string) $page_url : '';
	}

	/**
	 * Get affiliate trash retention days.
	 *
	 * @return int
	 */
	public static function get_affiliate_trash_retention_days() {
		$settings = self::get_settings();
		$days     = isset( $settings['affiliate_trash_retention_days'] ) ? absint( $settings['affiliate_trash_retention_days'] ) : 0;

		if ( $days < 1 ) {
			$days = 30;
		}

		return $days;
	}

	/**
	 * Determine whether automatic trashed-affiliate cleanup is enabled.
	 *
	 * @return bool
	 */
	public static function is_affiliate_auto_cleanup_enabled() {
		$settings = self::get_settings();
		return ! empty( $settings['affiliate_auto_cleanup_trashed'] );
	}

	/**
	 * Determine whether coupon-based tracking is enabled.
	 *
	 * @return bool
	 */
	public static function is_coupon_tracking_enabled() {
		$settings = self::get_settings();
		return ! empty( $settings['enable_coupon_tracking'] );
	}

	/**
	 * Determine whether rejected tracking records should be stored.
	 *
	 * @return bool
	 */
	public static function should_store_rejected_tracking_records() {
		$settings = self::get_settings();
		return ! empty( $settings['store_rejected_tracking_records'] );
	}

	/**
	 * Get the configured winning coupon strategy.
	 *
	 * @return string
	 */
	public static function get_tracking_winning_coupon_strategy() {
		$settings   = self::get_settings();
		$strategy   = isset( $settings['winning_coupon_strategy'] ) ? sanitize_key( $settings['winning_coupon_strategy'] ) : '';
		$strategies = self::get_tracking_winning_coupon_strategies();

		if ( ! isset( $strategies[ $strategy ] ) ) {
			$strategy = 'first_valid_affiliate_coupon';
		}

		return $strategy;
	}

	/**
	 * Determine whether commission generation is enabled.
	 *
	 * @return bool
	 */
	public static function is_commission_generation_enabled() {
		$settings = self::get_settings();
		return ! empty( $settings['enable_commission_generation'] );
	}

	/**
	 * Get the configured commission type.
	 *
	 * @return string
	 */
	public static function get_commission_type() {
		$settings = self::get_settings();
		$type     = isset( $settings['commission_type'] ) ? sanitize_key( (string) $settings['commission_type'] ) : '';
		$types    = self::get_commission_types();

		if ( ! isset( $types[ $type ] ) ) {
			$type = 'percentage';
		}

		return $type;
	}

	/**
	 * Get the configured commission value.
	 *
	 * @return string
	 */
	public static function get_commission_value() {
		$settings = self::get_settings();
		$value    = isset( $settings['commission_value'] ) ? (string) $settings['commission_value'] : '10.00';

		if ( '' === trim( $value ) || ! is_numeric( $value ) ) {
			return '10.00';
		}

		return number_format( (float) $value, 2, '.', '' );
	}

	/**
	 * Get the configured commission base key.
	 *
	 * @return string
	 */
	public static function get_commission_base() {
		$settings = self::get_settings();
		$base     = isset( $settings['commission_base'] ) ? sanitize_key( (string) $settings['commission_base'] ) : '';
		$bases    = self::get_commission_base_options();

		if ( ! isset( $bases[ $base ] ) ) {
			$base = 'discounted_product_subtotal_excl_shipping_tax';
		}

		return $base;
	}

	/**
	 * Get the configured commission auto-approval mode.
	 *
	 * @return string
	 */
	public static function get_commission_auto_approval_mode() {
		$settings = self::get_settings();
		$mode     = isset( $settings['commission_auto_approval_mode'] ) ? sanitize_key( (string) $settings['commission_auto_approval_mode'] ) : '';
		$modes    = self::get_commission_auto_approval_modes();

		if ( ! isset( $modes[ $mode ] ) ) {
			$mode = 'completed_only';
		}

		return $mode;
	}

	/**
	 * Get a namespaced user-meta key.
	 *
	 * @param  string $suffix Meta key suffix.
	 * @return string
	 */
	public static function get_user_meta_key( $suffix ) {
		return 'nxtaf_' . sanitize_key( $suffix );
	}
}
