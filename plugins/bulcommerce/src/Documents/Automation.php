<?php
/**
 * Issues documents automatically from order lifecycle events. Failures are
 * never swallowed: each one becomes an order note plus an admin alert, and
 * the order's own status change or refund still goes through.
 *
 * Timing: documents are issued at priority 5 on the status / refund hooks,
 * before WooCommerce sends the matching customer email at priority 10, so the
 * email can link to the document it is about.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Settings;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\AmbiguousRateException;

final class Automation {

	public const VIES_CONFIRMED_META = '_bulcom_vies_confirmed';

	/** @var array<string,true> refund/invoice pairs already handled in this request */
	private array $handled_refunds = array();

	public function __construct( private ?DocumentService $service = null ) {}

	/** Built on first use, so merely registering the module never constructs the service graph. */
	private function service(): DocumentService {
		return $this->service ??= new DocumentService();
	}

	/** issue_on_status value: issue when the order is placed. */
	public const ON_PLACEMENT = 'placed';

	public function register(): void {
		// Recorded on every order, whatever the documents switch says. It is the pricing configuration in
		// force when the order was placed, and a shop that switches documents on later must issue for
		// those orders as they were priced — not as the shop happens to be set that day. Skipping it
		// would leave the tax mode to be guessed from the order, which is right only most of the time.
		add_action( 'woocommerce_before_order_object_save', array( $this, 'remember_mode' ) );

		if ( ! \BulCommerce\Settings::documents_enabled() ) {
			return; // nothing is issued, so nothing below has anything to do
		}

		// The invoice and the sales document each have their moment; an order gets the one it needs.
		$triggers = array_unique( array( self::trigger_for( DocumentType::INVOICE ), self::trigger_for( DocumentType::RECEIPT ) ) );
		if ( in_array( self::ON_PLACEMENT, $triggers, true ) ) {
			// Payments that need nothing more at the checkout: right after the order is put together.
			add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_placed' ), 20, 3 );
			add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_placed' ), 20 );
			// Online payments: once the payment succeeds (its date and reference are known then). Issuing is
			// idempotent, so the status fallbacks below only catch gateways that skip woocommerce_payment_complete.
			add_action( 'woocommerce_payment_complete', fn( $order_id ) => $this->issue_at( self::ON_PLACEMENT, (int) $order_id ), 5, 1 );
			foreach ( array( 'processing', 'completed', 'on-hold' ) as $status ) {
				add_action( 'woocommerce_order_status_' . $status, fn( $order_id, $order = null ) => $this->issue_at( self::ON_PLACEMENT, (int) $order_id, $order ), 5, 2 );
			}
		}
		foreach ( $triggers as $trigger ) {
			if ( ! in_array( $trigger, array( 'manual', '', self::ON_PLACEMENT ), true ) ) {
				add_action( 'woocommerce_order_status_' . $trigger, fn( $order_id, $order = null ) => $this->issue_at( $trigger, (int) $order_id, $order ), 5, 2 );
			}
		}
		add_action( 'woocommerce_order_status_cancelled', array( $this, 'on_cancelled' ), 5, 2 );

		add_action( 'woocommerce_order_partially_refunded', array( $this, 'on_refunded' ), 5, 2 );
		add_action( 'woocommerce_order_fully_refunded', array( $this, 'on_refunded' ), 5, 2 );
		add_action( 'woocommerce_order_refunded', array( $this, 'on_refunded' ), 5, 2 ); // fallback; issuing is idempotent
		add_action( 'woocommerce_refund_deleted', array( $this, 'on_refund_deleted' ), 10, 2 );

		// Classic checkout: once the order is processed — after EuVatRegime has recorded the VAT regime on it
		// (priority 5 on the same hook), so an EU buyer's confirmation carries the right VAT notes; on
		// woocommerce_checkout_order_created that record did not exist yet. Before on_placed (20), which
		// may issue the final document.
		add_action( 'woocommerce_checkout_order_processed', array( $this, 'on_checkout_classic' ), 8, 3 );
		add_action( 'woocommerce_store_api_checkout_order_processed', array( $this, 'on_checkout' ) );
		add_action( 'bulcommerce_document_issued', array( $this, 'catch_up_refunds' ), 10, 2 );
	}

	/** @param \WC_Order|\WC_Order_Refund $order */
	public function remember_mode( $order ): void {
		if ( $order instanceof \WC_Order && ! $order instanceof \WC_Order_Refund && ! $order->get_id() ) {
			OrderLines::remember_mode( $order );
		}
	}

	/**
	 * @param int|string     $order_id
	 * @param mixed          $data
	 * @param \WC_Order|null $order
	 */
	public function on_checkout_classic( $order_id, $data = null, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( (int) $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->on_checkout( $order );
		}
	}

	public function on_checkout( \WC_Order $order ): void {
		$this->safely(
			$order,
			function () use ( $order ) {
				BuyerDetails::flag_unverified( $order );
				if ( Settings::yes( 'issue_confirmation' ) ) {
					$this->service()->issue_confirmation( $order );
				}
			}
		);
	}

	/**
	 * The order is placed and put together (both checkouts): a payment that needs nothing
	 * more gets its document now. Nothing may escape: the classic checkout deletes the
	 * order when anything thrown reaches it.
	 *
	 * @param int|\WC_Order   $order_id order id (classic) or the order itself (blocks)
	 * @param array           $data     posted data (classic)
	 * @param \WC_Order|null  $order
	 */
	public function on_placed( $order_id, $data = array(), $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : ( $order_id instanceof \WC_Order ? $order_id : wc_get_order( $order_id ) );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$this->safely(
			$order,
			function () use ( $order ) {
				if ( self::pays_offline( $order ) ) {
					$this->issue_at( self::ON_PLACEMENT, $order->get_id(), $order );
				}
			}
		);
	}

	/**
	 * When a document of this type is issued automatically: "manual", "placed" or an order status.
	 * The sales document follows the invoice unless it has its own moment.
	 */
	public static function trigger_for( string $type ): string {
		$invoice = Settings::get( 'issue_on_status' );
		if ( DocumentType::RECEIPT !== $type ) {
			return $invoice;
		}
		$receipt = Settings::get( 'receipt_on_status' );
		return '' === $receipt || 'invoice' === $receipt ? $invoice : $receipt;
	}

	/** The moment has come for the document this order needs, if it is that document's moment. */
	private function issue_at( string $trigger, int $order_id, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		// Trying the shop out: nothing is issued and nothing is numbered, and the order says so once.
		if ( \BulCommerce\Documents\DemoMode::on() ) {
			if ( ! $order->get_meta( \BulCommerce\Documents\DemoMode::NOTE_META ) ) {
				$order->add_order_note( \BulCommerce\Documents\DemoMode::order_note() );
				$order->update_meta_data( \BulCommerce\Documents\DemoMode::NOTE_META, 'yes' );
				$order->save();
			}
			return;
		}
		if ( \BulCommerce\Install\NumberingCheck::pending() ) {
			// Paused until the numbering is checked: one note on the order, no alert per order.
			if ( ! $order->get_meta( '_bulcom_paused_note' ) ) {
				$order->add_order_note( __( '[BulCommerce] No document was issued: documents are paused until the numbering is checked (Settings → Numbering). Issue it from this order afterwards.', 'bulcommerce' ) );
				$order->update_meta_data( '_bulcom_paused_note', 'yes' );
				$order->save();
			}
			return;
		}
		$type = $this->service()->sale_type_for( $order );
		if ( ! $type || self::trigger_for( $type ) !== $trigger ) {
			return;
		}
		// Cash on delivery is paid when the parcel is delivered (the tax event): "as soon as the order
		// is made" waits for that, the order completed, so a refused parcel is never a documented sale.
		if ( self::ON_PLACEMENT === $trigger && 'cod' === $order->get_payment_method() && ! $order->has_status( 'completed' ) ) {
			return;
		}
		$this->on_trigger_status( $order->get_id(), $order );
	}

	/** Payment on delivery, by bank transfer or nothing to pay: nothing more to wait for at checkout. */
	public static function pays_offline( \WC_Order $order ): bool {
		return in_array( $order->get_payment_method(), array( 'cod', 'bacs', 'cheque', '' ), true ) || ! $order->needs_payment();
	}

	/** @param \WC_Order|null $order */
	public function on_trigger_status( int $order_id, $order = null ): void {
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( ! $order instanceof \WC_Order ) {
			return;
		}
		$type = $this->service()->sale_type_for( $order );
		if ( ! $type ) {
			return;
		}
		if ( DocumentType::INVOICE === $type && self::vat_unverified( $order ) ) {
			if ( ! $this->service()->sale_record( $order->get_id() ) ) {
				Alerts::raise( __( 'The invoice was not issued automatically because the buyer\'s VAT number could not be verified in VIES. Verify it, confirm it in the order\'s "Bulgarian documents" panel and issue the invoice from there.', 'bulcommerce' ), $order );
			}
			return;
		}
		$this->safely( $order, fn() => $this->service()->issue_sale_record( $order, $type ) );
	}

	/** @param \WC_Order|null $order */
	public function on_cancelled( int $order_id, $order = null ): void {
		if ( ! Settings::yes( 'credit_note_on_cancel' ) ) {
			return;
		}
		$order = $order instanceof \WC_Order ? $order : wc_get_order( $order_id );
		if ( $order instanceof \WC_Order ) {
			$this->safely( $order, fn() => $this->service()->issue_cancellation_credit_note( $order ) );
		}
	}

	public function on_refunded( $order_id, $refund_id = 0 ): void {
		$order  = wc_get_order( (int) $order_id );
		$refund = $refund_id ? wc_get_order( (int) $refund_id ) : null;
		if ( ! $order instanceof \WC_Order || ! $refund instanceof \WC_Order_Refund ) {
			return;
		}
		$this->credit_refund( $order, new \BulCommerce\Orders\WooRefund( $refund ) );
	}

	/**
	 * Refunds made before the invoice existed get their credit notes right after it.
	 *
	 * The action carries the shop's own order object, and this is the WooCommerce half of the plugin:
	 * a FluentCart order is left to the FluentCart half, which does the same for its own refunds.
	 *
	 * @param \WC_Order|mixed $order
	 */
	public function catch_up_refunds( Document $document, $order = null ): void {
		if ( DocumentType::INVOICE !== $document->type || ! $order instanceof \WC_Order ) {
			return;
		}
		foreach ( $this->service()->pending_refunds( $order ) as $refund ) {
			$this->credit_refund( $order, $refund );
		}
	}

	public function on_refund_deleted( $refund_id, $order_id ): void {
		$order = wc_get_order( (int) $order_id );
		$note  = ( new DocumentRepository() )->find_by_source_key( 'credit:refund:' . (int) $refund_id );
		if ( $order instanceof \WC_Order && $note ) {
			$this->safely(
				$order,
				fn() => Alerts::raise(
					sprintf(
						/* translators: %s: credit note title */
						__( 'A refund was deleted, but %s issued for it stays valid (issued documents cannot be deleted). If the refund was a mistake, correct it with a new document.', 'bulcommerce' ),
						$note->title()
					),
					$order
				)
			);
		}
	}

	public static function vat_unverified( \WC_Order $order ): bool {
		return 'yes' === $order->get_meta( '_bulcom_vies_flagged' ) && ! $order->get_meta( self::VIES_CONFIRMED_META );
	}

	private function credit_refund( \WC_Order $order, \BulCommerce\Orders\SaleRefund $refund ): void {
		// Several hooks fire per refund; handle each refund once per invoice state.
		$key = $refund->get_id() . ':' . ( $this->service()->creditable_invoice( $order->get_id() )?->id ?? 0 );
		if ( isset( $this->handled_refunds[ $key ] ) ) {
			return;
		}
		$this->handled_refunds[ $key ] = true;
		// This runs inside wc_create_refund(), which deletes the refund if anything
		// escapes — so nothing may be thrown from here, including from the error path.
		try {
			try {
				$this->service()->issue_refund_credit_note( $order, $refund );
			} catch ( AmbiguousRateException $e ) {
				$this->block( $order, $refund, $e->getMessage() . ' ' . __( 'Choose the VAT rate in the order\'s "Bulgarian documents" panel.', 'bulcommerce' ) );
			} catch ( \Throwable $e ) {
				$this->block( $order, $refund, $e->getMessage() );
			}
		} catch ( \Throwable $e ) {
			$this->log( $e );
		}
	}

	private function block( \WC_Order $order, \BulCommerce\Orders\SaleRefund $refund, string $reason ): void {
		$message = sprintf(
			/* translators: 1: refund amount, 2: explanation */
			__( 'No credit note was issued for the refund of %1$s: %2$s', 'bulcommerce' ),
			wc_format_decimal( $refund->get_amount(), 2 ),
			$reason
		);
		$this->service()->record_blocked_refund( $order, $refund->get_id(), $message );
		Alerts::raise( $message, $order );
	}

	private function safely( \WC_Order $order, callable $work ): void {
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
