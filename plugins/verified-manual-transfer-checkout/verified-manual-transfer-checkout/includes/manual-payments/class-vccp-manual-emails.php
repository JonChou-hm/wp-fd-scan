<?php
/**
 * WooCommerce emails for manual Zelle / Cash App / Venmo payments.
 *
 * All five appear under WooCommerce → Settings → Emails, where the merchant can
 * enable/disable them and edit the subject, heading, intro text, additional
 * content, recipients (admin emails) and HTML/plain format. The shared templates
 * can be overridden in a theme at:
 *   yourtheme/woocommerce/emails/vccp-manual-payment.php
 *   yourtheme/woocommerce/emails/plain/vccp-manual-payment.php
 *
 *  Customer                                         Merchant
 *  ───────────────────────────────────────────────  ───────────────────────────────────────────────
 *  vccp_manual_customer_instructions  (order placed) vccp_manual_admin_new_order    (order placed)
 *  vccp_manual_customer_reminder      (hourly cron)  vccp_manual_admin_reported     (customer says sent)
 *  vccp_manual_customer_not_found     (merchant action)
 *
 * By default the two "order placed" emails REPLACE WooCommerce's standard
 * "Order on-hold" (customer) and "New order" (admin) emails for Zelle, Cash App and Venmo
 * orders so nobody receives two emails for one order. Each has a checkbox to
 * turn that replacement off.
 *
 * @package VerifiedPayPalVenmoZelleCashAppCheckout
 * @since   1.0.0
 */

defined( 'ABSPATH' ) || exit;

/*
|--------------------------------------------------------------------------
| Registration and triggers (loaded on every request)
|--------------------------------------------------------------------------
*/

final class VVZC_Manual_Emails {

	/** Fired once when a manual order is placed (args: order ID). */
	const ACTION_PLACED = 'vccp_manual_order_awaiting_payment';

	/** Fired when the hourly sweep decides a reminder is due (args: order ID). */
	const ACTION_REMINDER = 'vccp_manual_payment_reminder_due';

	/** Fired when the merchant clicks "Payment not found" with "Email the customer" ticked (args: order ID). */
	const ACTION_NOT_FOUND = 'vccp_manual_payment_not_found_notify';

	/** Fired when the customer reports payment sent (args: order ID). */
	const ACTION_REPORTED = 'vccp_manual_payment_reported_notify';

	/**
	 * Register hooks.
	 *
	 * @return void
	 */
	public static function bootstrap() {
		add_filter( 'woocommerce_email_classes', array( __CLASS__, 'register' ) );
		add_filter( 'woocommerce_email_actions', array( __CLASS__, 'register_actions' ) );
		add_filter( 'woocommerce_email_enabled_customer_on_hold_order', array( __CLASS__, 'maybe_suppress_core_on_hold' ), 20, 2 );
		add_filter( 'woocommerce_email_enabled_new_order', array( __CLASS__, 'maybe_suppress_core_new_order' ), 20, 2 );
	}

	/**
	 * Add the email classes to WooCommerce.
	 *
	 * @param array $emails Email objects.
	 * @return array
	 */
	public static function register( $emails ) {
		require_once __DIR__ . '/class-vccp-manual-email-classes.php';
		$emails['VVZC_Manual_Email_Customer_Instructions'] = new VVZC_Manual_Email_Customer_Instructions();
		$emails['VVZC_Manual_Email_Customer_Reminder']     = new VVZC_Manual_Email_Customer_Reminder();
		$emails['VVZC_Manual_Email_Customer_Not_Found']    = new VVZC_Manual_Email_Customer_Not_Found();
		$emails['VVZC_Manual_Email_Admin_New_Order']       = new VVZC_Manual_Email_Admin_New_Order();
		$emails['VVZC_Manual_Email_Admin_Reported']        = new VVZC_Manual_Email_Admin_Reported();
		return $emails;
	}

	/**
	 * Let WooCommerce's mailer listen for our actions (it then fires "{action}_notification").
	 *
	 * @param array $actions Action names.
	 * @return array
	 */
	public static function register_actions( $actions ) {
		$actions[] = self::ACTION_PLACED;
		$actions[] = self::ACTION_REMINDER;
		$actions[] = self::ACTION_NOT_FOUND;
		$actions[] = self::ACTION_REPORTED;
		return $actions;
	}

	/**
	 * Saved settings for one of our emails, without instantiating the mailer.
	 *
	 * @param string $email_id Email ID.
	 * @return array
	 */
	public static function settings( $email_id ) {
		$settings = get_option( 'woocommerce_' . $email_id . '_settings', array() );
		return is_array( $settings ) ? $settings : array();
	}

	/**
	 * Whether one of our emails is enabled (defaults to enabled).
	 *
	 * @param string $email_id Email ID.
	 * @return bool
	 */
	public static function is_enabled( $email_id ) {
		$settings = self::settings( $email_id );
		return ! isset( $settings['enabled'] ) || 'yes' === $settings['enabled'];
	}

	/**
	 * Whether our email should replace the WooCommerce core email for manual orders.
	 *
	 * @param string $email_id Our email ID.
	 * @return bool
	 */
	private static function replaces_core( $email_id ) {
		$settings = self::settings( $email_id );
		$replace  = ! isset( $settings['replace_core'] ) || 'yes' === $settings['replace_core'];
		return $replace && self::is_enabled( $email_id );
	}

	/**
	 * Suppress the core "Order on-hold" email for manual orders when our instructions email replaces it.
	 *
	 * @param bool          $enabled Enabled.
	 * @param WC_Order|null $order   Order.
	 * @return bool
	 */
	public static function maybe_suppress_core_on_hold( $enabled, $order ) {
		if ( $enabled && is_a( $order, 'WC_Order' ) && VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) && self::replaces_core( 'vccp_manual_customer_instructions' ) ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * Suppress the core "New order" admin email for manual orders when ours replaces it.
	 *
	 * @param bool          $enabled Enabled.
	 * @param WC_Order|null $order   Order.
	 * @return bool
	 */
	public static function maybe_suppress_core_new_order( $enabled, $order ) {
		if ( $enabled && is_a( $order, 'WC_Order' ) && VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) && self::replaces_core( 'vccp_manual_admin_new_order' ) ) {
			return false;
		}
		return $enabled;
	}

	/**
	 * How the customer's sending account is labelled in merchant emails.
	 *
	 * @param string $gateway_id Gateway ID.
	 * @return string
	 */
	public static function sender_label( $gateway_id ) {
		switch ( $gateway_id ) {
			case VVZC_Manual_Payments::CASH_APP_ID:
				return __( 'From ($Cashtag)', 'verified-manual-transfer-checkout' );
			case VVZC_Manual_Payments::VENMO_ID:
				return __( 'From (Venmo username)', 'verified-manual-transfer-checkout' );
			case VVZC_Manual_Payments::PAYPAL_ID:
				return __( 'From (PayPal email)', 'verified-manual-transfer-checkout' );
			case VVZC_Manual_Payments::INTERAC_ID:
				return __( 'From (Interac email/phone)', 'verified-manual-transfer-checkout' );
		}
		return __( 'From (Zelle email/phone)', 'verified-manual-transfer-checkout' );
	}

	/**
	 * Data every template needs, computed in one place.
	 *
	 * @param WC_Order $order Order.
	 * @return array
	 */
	public static function context( $order ) {
		$gateway_id = (string) $order->get_payment_method();
		if ( ! VVZC_Manual_Payments::is_manual_gateway( $gateway_id ) ) {
			$gateway_id = VVZC_Manual_Payments::ZELLE_ID; // WooCommerce email preview uses a dummy order.
		}
		$svc        = VVZC_Manual_Payments::service( $gateway_id );
		$window     = absint( VVZC_Manual_Payments::setting( $gateway_id, 'payment_window', 24 ) );
		$created    = $order->get_date_created() ? $order->get_date_created()->getTimestamp() : time();
		$deadline   = $window > 0 ? $created + $window * HOUR_IN_SECONDS : 0;

		return array(
			'service'      => $svc['name'],
			'memo_field'   => $svc['memo_field'],
			'recipient'    => '' !== VVZC_Manual_Payments::recipient( $gateway_id ) ? VVZC_Manual_Payments::recipient( $gateway_id ) : __( '(your receiving account)', 'verified-manual-transfer-checkout' ),
			'amount'       => VVZC_Manual_Payments::amount_display( $order ),
			'amount_plain' => VVZC_Manual_Payments::amount_number( $order ),
			'memo'         => VVZC_Manual_Payments::get_or_create_reference( $order ),
			'payer'        => (string) $order->get_meta( '_vccp_manual_payer_name', true ),
			'sender'       => (string) $order->get_meta( '_vccp_manual_sender_identifier', true ),
			'customer_ref' => (string) $order->get_meta( '_vccp_manual_customer_transaction_reference', true ),
			'reported_at'  => absint( $order->get_meta( '_vccp_manual_reported_at', true ) ),
			'deadline'     => $deadline ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $deadline ) : '',
			'auto_cancel'  => 'yes' === VVZC_Manual_Payments::setting( $gateway_id, 'auto_cancel', 'no' ),
			'instructions' => (string) VVZC_Manual_Payments::setting( $gateway_id, 'instructions', '' ),
			'app'          => VVZC_Manual_Payments::is_manual_gateway( $order->get_payment_method() ) ? VVZC_Manual_Payments::app_link( $order ) : array(),
			'sender_label' => self::sender_label( $gateway_id ),
			'extra_lines'  => VVZC_Manual_Payments::interac_instruction_lines( $gateway_id ),
			'trademark'    => VVZC_Manual_Payments::trademark_notice( $gateway_id ),
			'affiliation'  => VVZC_Manual_Payments::affiliation_name( $gateway_id ),
			// PayPal only: pay as goods and services (shown in the customer emails whatever the recipient type).
			'goods_note'   => VVZC_Manual_Payments::goods_and_services_note( $gateway_id ),
			'report_url'   => $order->get_checkout_order_received_url(),
			'edit_url'     => $order->get_edit_order_url(),
			'queue_url'    => admin_url( 'admin.php?page=vccp-manual-payments&manual_state=open' ),
		);
	}
}
