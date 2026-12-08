<?php
/**
 * Issuing documents for FluentCart orders as the order's own life goes on.
 *
 * The same rules as on the WooCommerce side, from the same settings: when the merchant wants the
 * document issued, which document each buyer gets, a credit note for a refund and one for a
 * cancellation. Only the signals are FluentCart's own.
 *
 * Nothing thrown here is allowed out: FluentCart is in the middle of taking an order or giving money
 * back, and a document that could not be written must not undo either. A failure becomes a note on
 * the order and an alert for the merchant, which is the same promise the WooCommerce side makes.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart\Documents;

use BulCommerce\Documents\Automation;
use BulCommerce\Documents\Document;
use BulCommerce\Documents\DocumentService;
use BulCommerce\Documents\DocumentType;
use BulCommerce\FluentCart\Payments;
use BulCommerce\Orders\SaleRefund;
use BulCommerce\Settings;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\AmbiguousRateException;

final class DocumentEvents {

	/** @var array<string,true> refund and invoice pairs already handled in this request */
	private array $handled = array();

	public function __construct( private ?DocumentService $service = null ) {}

	private function service(): DocumentService {
		return $this->service ??= new DocumentService();
	}

	public function register(): void {
		if ( ! Settings::documents_enabled() ) {
			return;
		}
		add_action( 'fluent_cart/order_created', array( $this, 'on_created' ), 20, 2 );

		// "As soon as the order is made" has two moments in FluentCart, as it has in WooCommerce: the
		// order being put together, and the money arriving. Issuing is idempotent, so both can fire.
		$triggers = array_unique( array( Automation::trigger_for( DocumentType::INVOICE ), Automation::trigger_for( DocumentType::RECEIPT ) ) );
		if ( in_array( Automation::ON_PLACEMENT, $triggers, true ) ) {
			add_action( 'fluent_cart/order_placed_offline', array( $this, 'on_placed_offline' ), 5 );
			add_action( 'fluent_cart/order_paid_done', array( $this, 'on_paid' ), 5 );
			add_action( 'fluent_cart/payment_status_changed_to_paid', array( $this, 'on_paid' ), 5 );
			// Cash on delivery is paid on delivery, so its "as soon as the order is made" is completion.
			add_action( 'fluent_cart/order_status_changed_to_completed', array( $this, 'on_paid' ), 5 );
		}
		foreach ( $triggers as $trigger ) {
			if ( in_array( $trigger, array( 'manual', '', Automation::ON_PLACEMENT ), true ) ) {
				continue;
			}
			add_action( 'fluent_cart/order_status_changed_to_' . self::fluent_status( $trigger ), array( $this, 'on_status' ), 5 );
		}

		add_action( 'fluent_cart/order_status_changed_to_canceled', array( $this, 'on_cancelled' ), 5 );
		add_action( 'fluent_cart/order_canceled', array( $this, 'on_cancelled' ), 5 );
		add_action( 'fluent_cart/order_refunded', array( $this, 'on_refunded' ), 5 );
		add_action( 'bulcommerce_document_issued', array( $this, 'catch_up_refunds' ), 10, 2 );
	}

	/** FluentCart's spelling of an order status this plugin's settings name WooCommerce's way. */
	private static function fluent_status( string $status ): string {
		return 'cancelled' === $status ? 'canceled' : $status;
	}

	/**
	 * The order has just been put together: the buyer's copy of what they ordered.
	 *
	 * @param mixed $order
	 * @param mixed $context
	 */
	public function on_created( $order = null, $context = null ): void {
		$sale = $this->order_of( $order );
		if ( ! $sale || ! Settings::yes( 'issue_confirmation' ) ) {
			return;
		}
		$this->safely( $sale, fn() => $this->service()->issue_confirmation( $sale ) );
	}

	/**
	 * Cash on delivery, chosen at the checkout: the sale is not made yet.
	 *
	 * The parcel can still be refused, and a refused parcel is not a sale to document. The order's
	 * completion is what says the money arrived, and that is handled with the paid orders.
	 *
	 * @param mixed $data
	 */
	public function on_placed_offline( $data = null ): void {
		$sale = $this->order_of( $data );
		if ( $sale && ! Payments::is_cod( $sale->get_payment_method() ) ) {
			$this->issue( $sale );
		}
	}

	/**
	 * The money has arrived, or the order is complete: the document can be issued.
	 *
	 * @param mixed $data
	 */
	public function on_paid( $data = null ): void {
		$sale = $this->order_of( $data );
		if ( ! $sale ) {
			return;
		}
		if ( Payments::is_cod( $sale->get_payment_method() ) && ! $sale->has_status( 'completed' ) ) {
			return; // paid on delivery: the sale happens when the parcel is handed over
		}
		$this->issue( $sale );
	}

	/**
	 * The order reached the status the merchant chose for issuing.
	 *
	 * @param mixed $data
	 */
	public function on_status( $data = null ): void {
		$sale = $this->order_of( $data );
		if ( $sale ) {
			$this->issue( $sale );
		}
	}

	/**
	 * The order was cancelled: what is left of its invoice is credited, if the settings ask for it.
	 *
	 * @param mixed $data
	 */
	public function on_cancelled( $data = null ): void {
		$sale = $this->order_of( $data );
		if ( ! $sale || ! Settings::yes( 'credit_note_on_cancel' ) ) {
			return;
		}
		$this->safely( $sale, fn() => $this->service()->issue_cancellation_credit_note( $sale ) );
	}

	/**
	 * Money was given back: every refund that has no credit note yet gets one.
	 *
	 * FluentCart hands over the refund it has just made, but a refund made while there was no invoice
	 * to correct has none either, so they are all looked at. Issuing is keyed by the refund, so a
	 * refund that already has its credit note is left alone.
	 *
	 * @param mixed $data
	 */
	public function on_refunded( $data = null ): void {
		$sale = $this->order_of( $data );
		if ( ! $sale ) {
			return;
		}
		foreach ( $this->service()->pending_refunds( $sale ) as $refund ) {
			$this->credit( $sale, $refund );
		}
	}

	/**
	 * Refunds made before the invoice existed get their credit notes right after it.
	 *
	 * @param Document      $document
	 * @param mixed         $order the shop's own order object, as the action carries it
	 */
	public function catch_up_refunds( $document, $order = null ): void {
		if ( ! $document instanceof Document || DocumentType::INVOICE !== $document->type ) {
			return;
		}
		$sale = $this->order_of( $order );
		if ( ! $sale ) {
			return;
		}
		foreach ( $this->service()->pending_refunds( $sale ) as $refund ) {
			$this->credit( $sale, $refund );
		}
	}

	/** The document this order should get, if its moment has come and it has none yet. */
	private function issue( FluentOrder $order ): void {
		// Trying the shop out: nothing is issued and nothing is numbered, and the order says so once.
		if ( \BulCommerce\Documents\DemoMode::on() ) {
			if ( '' === (string) $order->get_meta( \BulCommerce\Documents\DemoMode::NOTE_META ) ) {
				$order->add_order_note( \BulCommerce\Documents\DemoMode::order_note() );
				$order->update_meta_data( \BulCommerce\Documents\DemoMode::NOTE_META, 'yes' );
			}
			return;
		}
		if ( \BulCommerce\Install\NumberingCheck::pending() ) {
			// Paused until the numbering is checked: one note on the order, and no alert per order.
			if ( '' === (string) $order->get_meta( '_bulcom_paused_note' ) ) {
				$order->add_order_note( __( '[BulCommerce] No document was issued: documents are paused until the numbering is checked (Settings → Numbering). Issue it from this order afterwards.', 'bulcommerce' ) );
				$order->update_meta_data( '_bulcom_paused_note', 'yes' );
			}
			return;
		}
		$type = $this->service()->sale_type_for( $order );
		if ( ! $type ) {
			return;
		}
		$this->safely( $order, fn() => $this->service()->issue_sale_record( $order, $type ) );
	}

	/** The credit note for one refund, or the reason there is none, recorded on the order. */
	private function credit( FluentOrder $order, SaleRefund $refund ): void {
		$invoice = $this->service()->creditable_invoice( $order->get_id(), $order->shop() );
		$key     = $refund->get_id() . ':' . ( $invoice ? $invoice->id : 0 );
		if ( isset( $this->handled[ $key ] ) ) {
			return;
		}
		$this->handled[ $key ] = true;
		try {
			try {
				$this->service()->issue_refund_credit_note( $order, $refund );
			} catch ( AmbiguousRateException $e ) {
				$this->block( $order, $refund, $e->getMessage() . ' ' . __( 'Choose the VAT rate on the order and issue the credit note from there.', 'bulcommerce' ) );
			} catch ( \Throwable $e ) {
				$this->block( $order, $refund, $e->getMessage() );
			}
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	/** Why a refund has no credit note: on the order, in the alerts, and on the order's own record. */
	private function block( FluentOrder $order, SaleRefund $refund, string $reason ): void {
		$message = sprintf(
			/* translators: 1: refund amount, 2: explanation */
			__( 'No credit note was issued for the refund of %1$s: %2$s', 'bulcommerce' ),
			number_format( $refund->get_amount(), 2, '.', '' ),
			$reason
		);
		$this->service()->record_blocked_refund( $order, $refund->get_id(), $message );
		Alerts::raise( $message, $order );
	}

	/**
	 * The order behind a FluentCart signal, whichever shape it arrives in.
	 *
	 * FluentCart passes some of these an array with the order in it and some the order itself, and the
	 * order it passes is loaded for whatever that signal needed - not for a document. It is read again
	 * by its id, so a document is always written from the whole order.
	 *
	 * It has to be a FluentCart order and nothing else. One of these signals is this plugin's own
	 * "a document was issued", which carries whichever shop's order it was issued for, and an order id
	 * is a shop's own counting: taking a WooCommerce order's id for a FluentCart one would credit a
	 * stranger's order.
	 *
	 * @param mixed $data
	 */
	private function order_of( $data ): ?FluentOrder {
		if ( ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return null;
		}
		$order = is_array( $data ) ? ( $data['order'] ?? null ) : $data;
		if ( ! $order instanceof \FluentCart\App\Models\Order ) {
			return null;
		}
		$id = (int) ( $order->id ?? 0 );
		return $id > 0 ? FluentOrder::find( $id ) : null;
	}

	/** Run the work, and turn anything thrown into something the merchant can read. */
	private function safely( FluentOrder $order, callable $work ): void {
		try {
			try {
				$work();
			} catch ( \Throwable $e ) {
				Alerts::raise(
					sprintf(
						/* translators: %s: error message */
						__( 'A document could not be issued: %s', 'bulcommerce' ),
						$e->getMessage()
					),
					$order
				);
			}
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	private function log( \Throwable $e ): void {
		if ( function_exists( 'wc_get_logger' ) ) {
			wc_get_logger()->critical( $e->getMessage(), array( 'source' => 'bulcommerce' ) );
		}
	}
}
