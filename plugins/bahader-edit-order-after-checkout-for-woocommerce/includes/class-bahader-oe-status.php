<?php
/**
 * Custom order statuses, holding orders during the window, and releasing them.
 *
 * @package Bahader_Edit_Order
 */

defined( 'ABSPATH' ) || exit;

/**
 * Handles "Open for changes" and "Cancel requested" statuses.
 */
class Bahader_OE_Status {

	const OPEN       = 'bahader-oe-open';
	const CANCEL_REQ = 'bahader-oe-cancel';
	const HOOK       = 'bahader_oe_release_order';
	const GROUP      = 'bahader-edit-order-after-checkout-for-woocommerce';

	/**
	 * Hook in.
	 */
	public static function init() {
		add_action( 'init', array( __CLASS__, 'register_statuses' ) );
		add_filter( 'wc_order_statuses', array( __CLASS__, 'add_statuses' ) );

		// Hold new paid orders instead of moving them to Processing. The filter is also used by
		// WooCommerce to decide whether to set the paid date, so only answer it during payment_complete().
		add_action( 'woocommerce_pre_payment_complete', array( __CLASS__, 'payment_started' ), 10, 1 );
		add_action( 'woocommerce_payment_complete', array( __CLASS__, 'payment_finished' ), 1, 1 );
		add_filter( 'woocommerce_payment_complete_order_status', array( __CLASS__, 'hold_paid' ), 20, 3 );
		add_filter( 'woocommerce_cod_process_payment_order_status', array( __CLASS__, 'hold_cod' ), 20, 2 );

		// When an order enters the open status: stamp the window, reduce stock, schedule release.
		add_action( 'woocommerce_order_status_' . self::OPEN, array( __CLASS__, 'on_open' ), 10, 2 );
		add_action( self::HOOK, array( __CLASS__, 'release' ), 10, 1 );
		add_action( 'woocommerce_order_status_changed', array( __CLASS__, 'on_status_changed' ), 10, 3 );

		// Treat held orders as paid for reports and payment checks.
		add_filter( 'woocommerce_order_is_paid_statuses', array( __CLASS__, 'add_paid_status' ) );
		add_filter( 'woocommerce_reports_order_statuses', array( __CLASS__, 'add_report_status' ) );

		// Send the normal new-order and customer emails when an order goes straight to the open status.
		add_filter( 'woocommerce_email_actions', array( __CLASS__, 'email_actions' ) );
		add_action( 'woocommerce_email', array( __CLASS__, 'hook_emails' ) );
	}

	/**
	 * Register the statuses so they persist on orders.
	 */
	public static function register_statuses() {
		register_post_status(
			'wc-' . self::OPEN,
			array(
				'label'                     => _x( 'Open for changes', 'Order status', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Open for changes <span class="count">(%s)</span>', 'Open for changes <span class="count">(%s)</span>', 'bahader-edit-order-after-checkout-for-woocommerce' ),
			)
		);
		register_post_status(
			'wc-' . self::CANCEL_REQ,
			array(
				'label'                     => _x( 'Cancel requested', 'Order status', 'bahader-edit-order-after-checkout-for-woocommerce' ),
				'public'                    => false,
				'exclude_from_search'       => false,
				'show_in_admin_all_list'    => true,
				'show_in_admin_status_list' => true,
				/* translators: %s: number of orders */
				'label_count'               => _n_noop( 'Cancel requested <span class="count">(%s)</span>', 'Cancel requested <span class="count">(%s)</span>', 'bahader-edit-order-after-checkout-for-woocommerce' ),
			)
		);
	}

	/**
	 * Add statuses to WooCommerce's list, right after Processing.
	 *
	 * @param array $statuses Statuses.
	 * @return array
	 */
	public static function add_statuses( $statuses ) {
		$out = array();
		foreach ( $statuses as $key => $label ) {
			$out[ $key ] = $label;
			if ( 'wc-processing' === $key ) {
				$out[ 'wc-' . self::OPEN ]       = _x( 'Open for changes', 'Order status', 'bahader-edit-order-after-checkout-for-woocommerce' );
				$out[ 'wc-' . self::CANCEL_REQ ] = _x( 'Cancel requested', 'Order status', 'bahader-edit-order-after-checkout-for-woocommerce' );
			}
		}
		return $out;
	}

	/**
	 * Whether new orders should be held.
	 *
	 * @param WC_Order|null $order Order.
	 * @return bool
	 */
	protected static function should_hold( $order ) {
		$hold = Bahader_OE_Window::on( 'enabled' ) && Bahader_OE_Window::on( 'hold' );
		return (bool) apply_filters( 'bahader_oe_hold_order', $hold, $order );
	}

	/**
	 * Order IDs currently inside WC_Order::payment_complete().
	 *
	 * @var int[]
	 */
	protected static $paying = array();

	/**
	 * Payment completion started for an order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function payment_started( $order_id ) {
		self::$paying[ (int) $order_id ] = true;
	}

	/**
	 * Payment completion finished for an order.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function payment_finished( $order_id ) {
		unset( self::$paying[ (int) $order_id ] );
	}

	/**
	 * Hold card and wallet payments.
	 *
	 * @param string        $status   Status WooCommerce would use.
	 * @param int           $order_id Order ID.
	 * @param WC_Order|null $order    Order.
	 * @return string
	 */
	public static function hold_paid( $status, $order_id = 0, $order = null ) {
		if ( 'processing' !== $status || empty( self::$paying[ (int) $order_id ] ) ) {
			return $status;
		}
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		return self::should_hold( $order ) ? self::OPEN : $status;
	}

	/**
	 * Hold cash on delivery orders.
	 *
	 * @param string   $status Status WooCommerce would use.
	 * @param WC_Order $order  Order.
	 * @return string
	 */
	public static function hold_cod( $status, $order = null ) {
		if ( 'processing' !== $status ) {
			return $status;
		}
		return self::should_hold( $order ) ? self::OPEN : $status;
	}

	/**
	 * Order entered the open status.
	 *
	 * @param int      $order_id Order ID.
	 * @param WC_Order $order    Order.
	 */
	public static function on_open( $order_id, $order = null ) {
		if ( ! $order instanceof WC_Order ) {
			$order = wc_get_order( $order_id );
		}
		if ( ! $order ) {
			return;
		}

		// WooCommerce reduces stock on processing/on-hold/completed and payment_complete.
		// COD orders skip those, so reduce here. The function is safe to call twice.
		wc_maybe_reduce_stock_levels( $order_id );

		$ends = Bahader_OE_Window::stamp( $order );

		// If the window has already passed (e.g. a status was set by hand later), release now.
		if ( $ends <= time() ) {
			self::release( $order_id );
			return;
		}

		self::unschedule( $order_id );
		as_schedule_single_action( $ends, self::HOOK, array( (int) $order_id ), self::GROUP );
	}

	/**
	 * Move a held order to Processing when the window closes.
	 *
	 * @param int $order_id Order ID.
	 */
	public static function release( $order_id ) {
		$order = wc_get_order( $order_id );
		if ( ! $order || ! $order->has_status( self::OPEN ) ) {
			return;
		}
		$order->update_status( 'processing', __( 'Change window closed. Order released for fulfilment.', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
	}

	/**
	 * Cancel the scheduled release when an order leaves the open status.
	 *
	 * @param int    $order_id Order ID.
	 * @param string $from     Old status.
	 * @param string $to       New status.
	 */
	public static function on_status_changed( $order_id, $from, $to ) {
		if ( self::OPEN === $from && self::OPEN !== $to ) {
			self::unschedule( $order_id );
		}
	}

	/**
	 * Plugin deactivated: release held orders so none are left in a status nothing handles.
	 */
	public static function deactivate() {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return;
		}
		$map = array(
			self::OPEN       => 'processing',
			self::CANCEL_REQ => 'on-hold',
		);
		foreach ( $map as $from => $to ) {
			do {
				$orders = wc_get_orders(
					array(
						'status' => $from,
						'limit'  => 50,
					)
				);
				foreach ( $orders as $order ) {
					$order->update_status( $to, __( 'Bahader Edit Order After Checkout was deactivated. Order released.', 'bahader-edit-order-after-checkout-for-woocommerce' ) );
				}
			} while ( count( $orders ) === 50 );
		}
		self::unschedule_all();
	}

	/**
	 * Cancel every pending release action.
	 */
	public static function unschedule_all() {
		if ( class_exists( 'ActionScheduler' ) && method_exists( ActionScheduler::store(), 'cancel_actions_by_hook' ) ) {
			ActionScheduler::store()->cancel_actions_by_hook( self::HOOK );
		}
	}

	/**
	 * Remove pending release actions for an order.
	 *
	 * @param int $order_id Order ID.
	 */
	protected static function unschedule( $order_id ) {
		if ( function_exists( 'as_unschedule_all_actions' ) ) {
			as_unschedule_all_actions( self::HOOK, array( (int) $order_id ), self::GROUP );
		}
	}

	/**
	 * Held orders count as paid.
	 *
	 * @param array $statuses Paid statuses.
	 * @return array
	 */
	public static function add_paid_status( $statuses ) {
		$statuses[] = self::OPEN;
		return $statuses;
	}

	/**
	 * Include held orders in legacy reports.
	 *
	 * @param array|false $statuses Statuses.
	 * @return array|false
	 */
	public static function add_report_status( $statuses ) {
		if ( is_array( $statuses ) && in_array( 'processing', $statuses, true ) ) {
			$statuses[] = self::OPEN;
		}
		return $statuses;
	}

	/**
	 * Register the status transitions that should send emails.
	 *
	 * @param array $actions Email actions.
	 * @return array
	 */
	public static function email_actions( $actions ) {
		$actions[] = 'woocommerce_order_status_pending_to_' . self::OPEN;
		$actions[] = 'woocommerce_order_status_failed_to_' . self::OPEN;
		$actions[] = 'woocommerce_order_status_on-hold_to_' . self::OPEN;
		return $actions;
	}

	/**
	 * Send the admin "New order" and customer "Processing order" emails on those transitions.
	 *
	 * @param WC_Emails $mailer Email class.
	 */
	public static function hook_emails( $mailer ) {
		$emails = $mailer->emails;
		foreach ( array( 'pending', 'failed', 'on-hold' ) as $from ) {
			$action = 'woocommerce_order_status_' . $from . '_to_' . self::OPEN . '_notification';
			if ( isset( $emails['WC_Email_New_Order'] ) && 'on-hold' !== $from ) {
				add_action( $action, array( $emails['WC_Email_New_Order'], 'trigger' ), 10, 2 );
			}
			if ( isset( $emails['WC_Email_Customer_Processing_Order'] ) ) {
				add_action( $action, array( $emails['WC_Email_Customer_Processing_Order'], 'trigger' ), 10, 2 );
			}
		}
	}
}
