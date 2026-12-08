<?php
/** WooCommerce order monitoring and incident capture.
 *
 * @package Payment_Recovery_Monitor_For_WooCommerce
 */

defined( 'ABSPATH' ) || exit;

/**
 * Captures WooCommerce payment events and scans for unresolved incidents.
 */
class PRMW_Monitor {
	/** Register hooks. */
	public static function init() {
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'status_changed' ), 10, 4 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'payment_completed' ) );
		// Official WooCommerce Stripe Gateway hooks (9.8.0+). These run after processing.
		add_action( 'wc_stripe_webhook_received', array( __CLASS__, 'stripe_webhook_received' ), 10, 3 );
		add_action( 'wc_gateway_stripe_process_webhook_payment_error', array( __CLASS__, 'stripe_webhook_failed' ), 10, 3 );
		// Upgrade the added table for existing installations without requiring reactivation.
		if ( '0.1.21' !== get_option( 'payincident_db_version' ) ) {
			PRMW_Storage::install();
		}
		add_action( 'payincident_daily_scan', array( __CLASS__, 'scan_orders' ) );
		self::schedule_daily_scan();
	}

	/** Schedule the daily scan through Action Scheduler when available.
	 *
	 * Action Scheduler is bundled with WooCommerce. WP-Cron remains a fallback
	 * for installations where Action Scheduler is not available.
	 */
	private static function schedule_daily_scan() {
		$hook  = 'payincident_daily_scan';
		$args  = array();
		$group = 'payincident';

		if ( function_exists( 'as_next_scheduled_action' ) && function_exists( 'as_schedule_recurring_action' ) ) {
			if ( ! as_next_scheduled_action( $hook, $args, $group ) ) {
				as_schedule_recurring_action( time() + HOUR_IN_SECONDS, DAY_IN_SECONDS, $hook, $args, $group, true );
			}
			// Avoid running the same daily scan through both scheduling systems.
			if ( wp_next_scheduled( $hook ) ) {
				wp_clear_scheduled_hook( $hook );
			}
			return;
		}

		if ( ! wp_next_scheduled( $hook ) ) {
			wp_schedule_event( time() + HOUR_IN_SECONDS, 'daily', $hook );
		}
	}

	/** Clear the plugin's recurring scan when the plugin is deactivated. */
	public static function unschedule_daily_scan() {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( 'payincident_daily_scan', array(), 'payincident' );
		}
		wp_clear_scheduled_hook( 'payincident_daily_scan' );
	}

	/** Record order status transitions and maintain the active incident.
	 *
	 * @param int      $order_id Order ID.
	 * @param string   $from_status Previous order status.
	 * @param string   $to_status New order status.
	 * @param WC_Order $order WooCommerce order object.
	 */
	public static function status_changed( $order_id, $from_status, $to_status, $order ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}

		PRMW_Storage::add_event(
			$order_id,
			'order_status_changed',
			$from_status,
			$to_status,
			sprintf(
				/* translators: 1: old order status, 2: new order status. */
				__( 'Order status changed from %1$s to %2$s.', 'payment-recovery-monitor-for-woocommerce' ),
				$from_status,
				$to_status
			)
		);

		if ( in_array( $to_status, array( 'pending', 'on-hold', 'failed' ), true ) ) {
			PRMW_Storage::upsert_incident( $order, self::get_status_summary( $to_status ), 'warning' );
		} else {
			PRMW_Storage::resolve_incident( $order_id, $order );
		}
	}

	/** Record a webhook after the official Stripe gateway has processed it.
	 *
	 * @param string        $webhook_type Stripe webhook type.
	 * @param array         $notification Stripe webhook notification data.
	 * @param WC_Order|null $order Related WooCommerce order, if available.
	 */
	public static function stripe_webhook_received( $webhook_type, $notification, $order = null ) {
		PRMW_Storage::record_stripe_webhook( $notification, $order, 'processed' );
	}

	/** Record a Stripe webhook payment-processing failure when the gateway reports one.
	 *
	 * @param WC_Order|null  $order Related WooCommerce order, if available.
	 * @param array          $notification Stripe webhook notification data.
	 * @param Exception|null $exception Processing exception, if available.
	 */
	public static function stripe_webhook_failed( $order, $notification, $exception = null ) {
		$error = $exception && is_object( $exception ) && is_callable( array( $exception, 'getMessage' ) ) ? $exception->getMessage() : '';
		PRMW_Storage::record_stripe_webhook( $notification, $order, 'failed', $error );
	}

	/** Record successful payment event.
	 *
	 * @param int $order_id Paid WooCommerce order ID.
	 */
	public static function payment_completed( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order ) {
			return;
		}
		PRMW_Storage::add_event( $order_id, 'payment_completed', '', $order->get_status(), __( 'WooCommerce recorded payment completion.', 'payment-recovery-monitor-for-woocommerce' ) );
		PRMW_Storage::resolve_incident( $order_id, $order );
	}

	/** Scan a bounded batch of potentially stuck orders. */
	public static function scan_orders() {
		$results = self::scan_orders_detailed();
		return absint( $results['reviewed'] );
	}

	/** Scan orders and return separate inspection and review counts. */
	public static function scan_orders_detailed() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array(
				'checked'         => 0,
				'reviewed'        => 0,
				'below_threshold' => 0,
			);
		}
		$settings = get_option( 'payincident_settings', array() );
		$minutes  = isset( $settings['stuck_minutes'] ) ? max( 5, absint( $settings['stuck_minutes'] ) ) : 60;
		$cutoff   = time() - ( $minutes * MINUTE_IN_SECONDS );
		$orders   = wc_get_orders(
			array(
				'type'    => 'shop_order',
				'status'  => array( 'pending', 'on-hold', 'failed' ),
				'limit'   => 100,
				'orderby' => 'date',
				'order'   => 'ASC',
				'return'  => 'objects',
			)
		);
		$results  = array(
			'checked'         => 0,
			'reviewed'        => 0,
			'below_threshold' => 0,
		);
		foreach ( $orders as $order ) {
			if ( ! $order instanceof WC_Order ) {
				continue;
			}
			++$results['checked'];
			// A definitive failed order should enter the incident queue immediately.
			// The age threshold applies only to potentially stuck pending/on-hold orders.
			if ( 'failed' !== $order->get_status() ) {
				$date = $order->get_date_created();
				if ( ! $date || $date->getTimestamp() > $cutoff ) {
					++$results['below_threshold'];
					continue;
				}
			}
			$summary = self::get_status_summary( $order->get_status() );
			PRMW_Storage::upsert_incident( $order, $summary, 'warning' );
			++$results['reviewed'];
		}
		update_option( 'payincident_last_scan', time(), false );
		update_option( 'payincident_last_scan_count', $results['reviewed'], false );
		update_option( 'payincident_last_scan_results', $results, false );
		return $results;
	}

	/** Human-readable status summary.
	 *
	 * @param string $status WooCommerce order status.
	 * @return string Translated status summary.
	 */
	public static function get_status_summary( $status ) {
		$messages = array(
			'pending' => __( 'Order is awaiting payment. Check the gateway transaction before taking action.', 'payment-recovery-monitor-for-woocommerce' ),
			'on-hold' => __( 'Order is on hold. Confirm the payment state and review the order notes.', 'payment-recovery-monitor-for-woocommerce' ),
			'failed'  => __( 'Payment or order processing failed. Review gateway details before asking the customer to retry.', 'payment-recovery-monitor-for-woocommerce' ),
		);
		return isset( $messages[ $status ] ) ? $messages[ $status ] : __( 'Payment incident requires review.', 'payment-recovery-monitor-for-woocommerce' );
	}
}
