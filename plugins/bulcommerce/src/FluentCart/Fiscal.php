<?php
/**
 * Fiscal receipts of FluentCart orders.
 *
 * The receipt itself, its reversal, the sale numbers and everything the device answers are the
 * plugin's own fiscal service: a fiscal device records what the shop took, and which cart took it is
 * none of the device's business. What is here is only when that service is called on a FluentCart
 * order - FluentCart says an order was paid, completed, refunded or cancelled in its own words, and
 * each of those means the same thing for a receipt as it does on the WooCommerce side.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart;

use BulCommerce\FluentCart\Documents\FluentOrder;
use BulCommerce\Fiscal\FiscalModule;
use BulCommerce\Fiscal\FiscalService;
use BulCommerce\Fiscal\FiscalSettings;
use BulCommerce\Store;

final class Fiscal {

	public function register(): void {
		if ( ! FiscalSettings::enabled() ) {
			return;
		}
		$s = FiscalSettings::all();
		// Printing by itself is the web server's job (the device is reachable from it); in browser mode
		// the merchant prints from the shop's own fiscal screen, where the browser talks to the printer.
		if ( 'server' === $s['mode'] && 'manual' !== $s['auto_status'] ) {
			add_action( 'fluent_cart/order_status_changed_to_' . self::fluent_status( (string) $s['auto_status'] ), array( $this, 'on_due' ), 20 );
			if ( 'completed' !== $s['auto_status'] ) {
				// Cash on delivery is paid when the parcel is handed over: its receipt waits for that.
				add_action( 'fluent_cart/order_status_changed_to_completed', array( $this, 'on_due' ), 20 );
			}
			// A card payment also arrives as "paid", and FluentCart can report that without moving the
			// order's status - but only a shop that prints as soon as an order is being processed means
			// "print when the money arrives". A shop that prints on completion waits for completion,
			// which is the whole point of that setting.
			if ( 'processing' === $s['auto_status'] ) {
				add_action( 'fluent_cart/order_paid_done', array( $this, 'on_due' ), 20 );
			}
		}
		// The two corrections of a sale are separate: the invoice gets a credit note, the receipt a
		// reversal, and the reversal is printed at the device by the merchant - so this is a reminder.
		add_action( 'fluent_cart/order_refunded', array( $this, 'on_corrected' ), 20 );
		add_action( 'fluent_cart/order_partially_refunded', array( $this, 'on_corrected' ), 20 );
		add_action( 'fluent_cart/order_status_changed_to_canceled', array( $this, 'on_corrected' ), 20 );
		// And the other way round: a payment the shop reports as recorded with a receipt, and none is there.
		add_action( 'fluent_cart/order_status_changed_to_completed', array( $this, 'on_paid' ), 30 );
		add_action( 'fluent_cart/order_paid_done', array( $this, 'on_paid' ), 30 );
	}

	/** FluentCart's spelling of an order status this plugin's settings name WooCommerce's way. */
	private static function fluent_status( string $status ): string {
		return 'cancelled' === $status ? 'canceled' : $status;
	}

	/**
	 * This order has reached the moment its receipt is due: queue the printing.
	 *
	 * Nothing is printed inside the event - a device takes its time and this may be a payment
	 * gateway's callback - so it is queued, exactly as the WooCommerce side queues it.
	 *
	 * @param mixed $payload
	 */
	public function on_due( $payload ): void {
		$id = self::order_id( $payload );
		if ( $id < 1 ) {
			return;
		}
		// One payment can be two events (paid, and the status that went with it), and each of them
		// means the same receipt. An order that already has one, or has one on the way, is left alone
		// here rather than queueing a job whose only outcome is a refusal the merchant would read as
		// "the receipt was not printed".
		$order = FluentOrder::find( $id );
		if ( ! $order || FiscalService::receipt( $order ) || FiscalService::pending( $order ) ) {
			return;
		}
		FiscalModule::queue( $id, Store::FLUENT );
	}

	/**
	 * Money went back, or the order was cancelled: its receipt needs a reversal of its own.
	 *
	 * @param mixed $payload
	 */
	public function on_corrected( $payload ): void {
		$id = self::order_id( $payload );
		if ( $id > 0 ) {
			FiscalModule::reversal_due( FluentOrder::find( $id ) );
		}
	}

	/**
	 * The order is paid: if the shop reports that payment as recorded with a fiscal receipt and none
	 * was printed, say so once.
	 *
	 * @param mixed $payload
	 */
	public function on_paid( $payload ): void {
		$id = self::order_id( $payload );
		if ( $id > 0 ) {
			FiscalModule::receipt_due( FluentOrder::find( $id ) );
		}
	}

	/**
	 * The order id inside one of FluentCart's event payloads.
	 *
	 * Its events carry an array with the order in it, or the order itself, depending on the event.
	 *
	 * @param mixed $payload
	 */
	private static function order_id( $payload ): int {
		$order = is_array( $payload ) ? ( $payload['order'] ?? null ) : $payload;
		return is_object( $order ) ? (int) ( $order->id ?? 0 ) : 0;
	}
}
