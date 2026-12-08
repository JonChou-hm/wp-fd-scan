<?php
/**
 * Issues documents for orders. Every method either returns an issued
 * document (or null when there is legitimately nothing to issue) or throws;
 * callers decide how to surface the failure.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

use BulCommerce\Company\EikValidator;
use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Orders\SaleRefund;
use BulCommerce\Orders\WooRefund;
use BulCommerce\Settings;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\AmbiguousRateException;
use BulCommerce\Vat\CalculationException;
use BulCommerce\Vat\CreditNotePlanner;
use BulCommerce\Vat\CreditPlan;
use BulCommerce\Vat\CurrencyConversion;
use BulCommerce\Vat\EuVatRegime;
use BulCommerce\Vat\Money;
use BulCommerce\Vat\Rate;
use BulCommerce\Vat\Totals;
use BulCommerce\Vat\TotalsCalculator;

final class DocumentService {

	public const BLOCKED_REFUNDS_META = '_bulcom_blocked_refunds';
	public const COVERED_REFUNDS_META = '_bulcom_covered_refunds';

	/** Currency in which Bulgarian invoices and credit notes must state base and VAT. */
	public const LEGAL_CURRENCY = 'EUR';

	private DocumentRepository $repository;
	private TotalsCalculator $calculator;
	private ?\Closure $rates;

	/** @param \Closure(string,string):array{rate:string,date:string}|null $rates currency, date => ECB rate */
	public function __construct(
		?DocumentRepository $repository = null,
		?OrderLines $order_lines = null,
		?TotalsCalculator $calculator = null,
		?\Closure $rates = null
	) {
		unset( $order_lines ); // an order reads itself into lines now; the parameter is kept for callers that pass it
		$this->repository = $repository ?? new DocumentRepository();
		$this->calculator = $calculator ?? new TotalsCalculator();
		$this->rates      = $rates;
	}

	/**
	 * The order as the document layer needs it, whatever the caller had in hand.
	 *
	 * Screens, hooks and the tests all pass the shop's own order object, so the public methods take one
	 * and come through here; everything below them works with the interface only.
	 *
	 * @param \WC_Order|SaleOrder $order
	 */
	private function order( $order ): SaleOrder {
		$sale = SaleOrders::of( $order );
		if ( ! $sale instanceof SaleOrder ) {
			throw new \InvalidArgumentException( 'Not an order this plugin can document.' );
		}
		return $sale;
	}

	/** @param \WC_Order_Refund|SaleRefund $refund */
	private function refund_of( $refund ): SaleRefund {
		if ( $refund instanceof SaleRefund ) {
			return $refund;
		}
		if ( $refund instanceof \WC_Order_Refund ) {
			return new WooRefund( $refund );
		}
		throw new \InvalidArgumentException( 'Not a refund this plugin can credit.' );
	}

	/**
	 * The conversion to euro for a document of an order in another currency, or
	 * null when the document stays in the order currency.
	 *
	 * @throws CalculationException When a legal document cannot be issued in euro.
	 */
	private function conversion_for( SaleOrder $order, string $type, ?string $date ): ?CurrencyConversion {
		if ( self::LEGAL_CURRENCY === $order->get_currency() || ! in_array( $type, array( DocumentType::INVOICE, DocumentType::RECEIPT ), true ) ) {
			return null;
		}
		if ( ! Settings::yes( 'foreign_currency_invoices' ) ) {
			if ( DocumentType::RECEIPT === $type ) {
				return null; // non-fiscal sales document in the order currency, as before
			}
			throw new CalculationException(
				sprintf(
					/* translators: 1: order currency, 2: required currency */
					__( 'The order is in %1$s. Invoices must state the tax base and VAT in %2$s; turn on "Invoices for orders in other currencies" in BulCommerce → Settings to convert them at the ECB rate. The document was not issued.', 'bulcommerce' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					$order->get_currency(), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					self::LEGAL_CURRENCY // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				)
			);
		}
		if ( function_exists( 'wc_get_price_decimals' ) && 2 !== (int) wc_get_price_decimals() ) {
			throw new CalculationException( __( 'Currency conversion needs prices with two decimals; the document was not issued.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$date = $date ?: current_datetime()->format( 'Y-m-d' );
		try {
			$found = $this->rates ? ( $this->rates )( $order->get_currency(), $date ) : ( new \BulCommerce\Support\EcbRates() )->rate( $order->get_currency(), $date );
			return new CurrencyConversion( $order->get_currency(), (string) $found['rate'], (string) $found['date'] );
		} catch ( \Throwable $e ) {
			throw new CalculationException( sprintf( /* translators: %s: error */ __( 'The ECB exchange rate needed to issue the document in euro is not available: %s', 'bulcommerce' ), $e->getMessage() ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
	}

	/**
	 * Which sale document this order should get automatically, or null for none.
	 *
	 * @param \WC_Order|SaleOrder $order
	 */
	public function sale_type_for( $order ): ?string {
		$order = $this->order( $order );
		if ( $order->buyer()->wants_invoice ) {
			$type = DocumentType::INVOICE;
		} else {
			$type = match ( Settings::get( 'individuals_document' ) ) {
				Settings::INDIVIDUALS_INVOICE => DocumentType::INVOICE,
				Settings::INDIVIDUALS_RECEIPT => DocumentType::RECEIPT,
				default                       => null,
			};
		}
		if ( 0 === Settlements::charged_minor( $order ) ) {
			// Nothing to pay and nothing settled otherwise: an order fully covered by a single-purpose
			// voucher, or given away. A document for 0.00 says a sale happened for nothing, which is not
			// what happened: the VAT was accounted for when that voucher was sold, and the handing over is
			// not a supply of its own. A voucher for multiple uses is the other case - its redemption is
			// the supply, the paid edition settles it, and the order is documented for the whole amount.
			// A shop that wants a document anyway says so through the filter below.
			$type = null;
		}

		/**
		 * The sale document type for an order, or null for none. The paid "external invoicing" add-on
		 * uses this to always issue a sales document and never an invoice (the accountant invoices in
		 * their own system). Returned value must be a sale-record type or null.
		 *
		 * @param string|null          $type
		 * @param \WC_Order|SaleOrder  $order the shop's own order object
		 */
		$filtered = apply_filters( 'bulcommerce_sale_type', $type, $order->native() );
		if ( null === $filtered || DocumentType::is_sale_record( (string) $filtered ) ) {
			return $filtered;
		}
		// A filter that answered with something that is not a sale record is ignored rather than
		// silently turned into "document nothing", which would be the most damaging reading.
		_doing_it_wrong( 'bulcommerce_sale_type', 'The filter must return a sale-record document type or null.', '1.5.4' );
		return $type;
	}

	/** Latest invoice or sales document of the order. */
	public function sale_record( int $order_id, string $shop = \BulCommerce\Store::WOO ): ?Document {
		return $this->repository->latest_sale_record( $order_id, $shop );
	}

	/** The invoice that refunds and cancellations of this order correct, if any. */
	public function creditable_invoice( int $order_id, string $shop = \BulCommerce\Store::WOO ): ?Document {
		$sale = $this->sale_record( $order_id, $shop );
		return $sale && DocumentType::INVOICE === $sale->type ? $sale : null;
	}

	public function planner_for( Document $invoice ): CreditNotePlanner {
		$notes = $this->repository->credit_notes_for( $invoice->id );
		return new CreditNotePlanner(
			CreditNotePlanner::sum_groups( $invoice->payload['groups'] ?? array() ),
			CreditNotePlanner::sum_groups( ...array_map( static fn( Document $n ) => $n->payload['groups'] ?? array(), $notes ) )
		);
	}

	public function is_fully_credited( Document $invoice ): bool {
		return 0 === $this->planner_for( $invoice )->remaining_total();
	}

	/**
	 * Invoice or sales document for the order. An order has one active sale
	 * document; a new one is issued only after the previous invoice was fully
	 * credited (e.g. a cancelled order that was reinstated).
	 */
	/** @param \WC_Order|SaleOrder $order */
	public function issue_sale_record( $order, string $type ): Document {
		$order = $this->order( $order );
		if ( ! DocumentType::is_sale_record( $type ) ) {
			throw new \InvalidArgumentException( 'Not a sale document type.' );
		}
		$existing = $this->sale_record( $order->get_id(), $order->shop() );
		if ( $existing && ! ( DocumentType::INVOICE === $existing->type && $this->is_fully_credited( $existing ) ) ) {
			return $existing;
		}
		$count = $this->repository->count_sale_records( $order->get_id(), $order->shop() );
		$key   = $this->next_sale_key( $order );
		if ( $count && (float) $order->get_total_refunded() > 0 ) {
			// A new document for the whole order would ignore the money already returned.
			throw new CalculationException( __( 'The order was reinstated after refunds, so a new document for the whole order would charge the refunded amount again. It was not issued; issue the correct document by hand.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// A reinstated order is sold again now, not on the original payment date.
		return $this->issue_for_whole_order( $order, $type, $key, $count ? current_datetime()->format( 'Y-m-d' ) : $this->tax_event_date( $order ) );
	}

	/** Whether this document was annulled, and with which protocol. */
	/**
	 * One correction of a document at a time. An annulment protocol and a credit note are numbered in
	 * different series, so they lock different sequence rows and under REPEATABLE READ neither guard sees
	 * the other's uncommitted row: both could pass, and a document ended up carrying an annulment and a
	 * credit note at once, which the rules forbid. The lock is advisory and outside the series, so the
	 * numbering transaction is untouched.
	 *
	 * @return callable():void the release
	 */
	private static function hold_document( int $document_id ): callable {
		global $wpdb;
		$name = substr( 'bulcom_doc_' . $document_id, 0, 64 );
		$held = isset( $wpdb ) && '1' === (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own lock; values are prepared.
		return static function () use ( $wpdb, $name, $held ): void {
			if ( $held ) {
				$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own lock; values are prepared.
			}
		};
	}

	public function annulment_of( Document $document ): ?Document {
		return $this->repository->annulment_for( $document->id );
	}

	/**
	 * The source key of the next sale document of an order. It counts every sale document
	 * the order ever had, annulled ones included: an annulled document keeps its key, so
	 * reusing it would hand the annulled document back instead of issuing a new one.
	 */
	private function next_sale_key( SaleOrder $order ): string {
		$ever = $this->repository->count_sale_records_ever( $order->get_id(), $order->shop() );
		return self::key( $order, 'sale:' . $order->get_id() ) . ( $ever ? ':' . ( $ever + 1 ) : '' );
	}

	/**
	 * A source key, told apart by shop.
	 *
	 * The key is unique across the table and an order id is a shop's own counting, so a second shop's
	 * keys carry its name. WooCommerce keys are left exactly as they have always been written, because
	 * every document already issued is found by its own key.
	 */
	private static function key( SaleOrder $order, string $key ): string {
		return self::source_key( $order->shop(), $key );
	}

	/**
	 * The same rule, for the few places outside this class that have to find a document by its key.
	 *
	 * @param string $shop \BulCommerce\Store::WOO or ::FLUENT
	 */
	public static function source_key( string $shop, string $key ): string {
		return \BulCommerce\Store::WOO === $shop ? $key : $shop . ':' . $key;
	}

	/**
	 * Art. 116 of the VAT Act: a wrongly issued document is not corrected and not deleted.
	 * It is annulled with a protocol that names the reason, the annulled document and the
	 * one issued in its place, and both documents are kept. The annulled document stops
	 * being a sale: it leaves the reports and the order can be documented again.
	 *
	 * @param string $reason      why the document is annulled (required)
	 * @param bool   $reissue     issue the same kind of document for the order again
	 * @return array{protocol:Document,replacement:?Document}
	 */
	public function annul( Document $document, string $reason, bool $reissue = false ): array {
		// Not while the shop is trying things out. The protocol is written straight through the
		// repository, not through store(), so demo mode would not have stopped it: the order would end
		// with a real protocol, a real number out of its series, and - with a reissue - a "replacement"
		// that was only drawn and never written, leaving the sale documented by nothing at all.
		if ( DemoMode::on() ) {
			throw new CalculationException( DemoMode::message() ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$reason = trim( $reason );
		if ( '' === $reason ) {
			throw new CalculationException( __( 'An annulment protocol must say why the document is annulled.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! DocumentType::is_sale_record( $document->type ) ) {
			throw new CalculationException( __( 'Only an invoice or a sales document is annulled with a protocol.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( $this->repository->annulment_for( $document->id ) ) {
			throw new CalculationException( __( 'This document is already annulled.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( $this->repository->credit_notes_for( $document->id ) ) {
			throw new CalculationException( __( 'This document has credit notes, so it cannot be annulled: a document that was corrected stays in force.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$order = SaleOrders::for_document( $document );
		if ( ! $order instanceof SaleOrder ) {
			throw new CalculationException( __( 'The order of this document no longer exists.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		// Before anything is written, and before a reissue issues its replacement: both the annulled
		// document's period and the one the protocol lands in have to be open.
		$this->assert_period_open( $document->tax_event_date ?: substr( $document->issued_at, 0, 10 ), 'annul' );
		$this->assert_period_open( current_datetime()->format( 'Y-m-d' ), 'annul' );

		$replacement = null;
		if ( $reissue ) {
			// A document issued after this one is the replacement already: an earlier attempt
			// whose protocol failed left it behind, and a retry must not issue a second one.
			$existing = $this->repository->latest_sale_record( $order->get_id(), $order->shop() );
			// Issued first, so its number and date can go on the protocol, as Art. 116 asks.
			// The supply did not move, so it keeps the tax event date of the annulled document.
			$replacement = $existing && $existing->id > $document->id
				? $existing
				: $this->issue_for_whole_order( $order, $document->type, $this->next_sale_key( $order ), $document->tax_event_date ?: substr( $document->issued_at, 0, 10 ) );
		}

		$payload = array(
			'type'           => DocumentType::ANNULMENT,
			'title'          => DocumentType::title_bg( DocumentType::ANNULMENT ),
			'order_id'       => $order->get_id(),
			'order_number'   => $order->get_order_number(),
			'issued_place'   => Settings::get( 'seller_city' ),
			'currency'       => $document->currency,
			'seller'         => $this->seller_snapshot(),
			'buyer'          => (array) ( $document->payload['buyer'] ?? array() ),
			'author'         => Settings::get( 'document_author' ),
			'reason'         => $reason,
			'annulled'       => array(
				'id'          => $document->id,
				'type'        => $document->type,
				'title'       => DocumentType::title_of( $document ),
				'number'      => $document->formatted_number(),
				'issue_date'  => substr( $document->issued_at, 0, 10 ),
				'gross_minor' => $document->gross_minor,
			),
			'replacement'    => $replacement ? array(
				'id'         => $replacement->id,
				'type'       => $replacement->type,
				'title'      => DocumentType::title_of( $replacement ),
				'number'     => $replacement->formatted_number(),
				'issue_date' => substr( $replacement->issued_at, 0, 10 ),
			) : null,
			'lines'          => array(),
			'groups'         => array(),
			'net_minor'      => 0,
			'vat_minor'      => 0,
			'gross_minor'    => 0,
			'vat_registered' => Settings::vat_registered(),
		) + $this->layout_snapshot( $order, DocumentType::ANNULMENT );

		$release = self::hold_document( $document->id );
		try {
			$result = $this->repository->issue(
				array(
					'type'           => DocumentType::ANNULMENT,
					'order_id'       => $order->get_id(),
					'refund_id'      => null,
					'related_id'     => $document->id,
					'source_key'     => 'annul:' . $document->id,
					// Re-checked while the series is locked: a refund may have credited the
					// document after the checks above and before this row is written.
					'guard'          => function () use ( $document ): void {
						if ( $this->repository->credit_notes_for( $document->id ) ) {
							throw new CalculationException( __( 'This document has credit notes, so it cannot be annulled: a document that was corrected stays in force.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
						}
					},
					'tax_event_date' => null,
					'currency'       => $document->currency,
					'net_minor'      => 0,
					'vat_minor'      => 0,
					'gross_minor'    => 0,
					'payload'        => $payload,
				)
			);
		} catch ( \Throwable $e ) {
			// The replacement is committed and the protocol is not, so the order is left carrying two sale
			// documents in force and its sale is counted twice, in the month and in the NRA file. Nothing else
			// looks for that state, and the recovery - annul again, which adopts the replacement instead of
			// issuing a second one - is the merchant's to start, so say it loudly and name both documents.
			if ( null !== $replacement ) {
				Alerts::raise_once(
					'annul-protocol-' . $document->id,
					sprintf(
						/* translators: 1: the document still in force, 2: the replacement issued for it */
						__( '%1$s was not annulled: its replacement %2$s was issued, but the annulment protocol could not be written. The order now has two documents in force and its sale is counted twice, in the month and in the NRA file. Annul %1$s again - the replacement already issued is used, not a second one.', 'bulcommerce' ),
						$document->formatted_number(),
						$replacement->formatted_number()
					),
					DAY_IN_SECONDS,
					$order
				);
			}
			throw $e;
		} finally {
			$release();
		}

		$protocol = $result['document'];
		if ( $result['created'] ) {
			$order->add_order_note(
				sprintf(
					/* translators: 1: annulled document, 2: protocol number, 3: reason */
					__( '[BulCommerce] %1$s was annulled with protocol № %2$s. Reason: %3$s', 'bulcommerce' ),
					$document->title(),
					$protocol->formatted_number(),
					$reason
				)
			);
			$order->save();
		}

		return array(
			'protocol'    => $protocol,
			'replacement' => $replacement,
		);
	}

	/** @param \WC_Order|SaleOrder $order */
	public function issue_proforma( $order ): Document {
		$order = $this->order( $order );
		return $this->issue_for_whole_order( $order, DocumentType::PROFORMA, self::key( $order, 'proforma:' . $order->get_id() ), null );
	}

	/** @param \WC_Order|SaleOrder $order */
	public function issue_confirmation( $order ): Document {
		$order = $this->order( $order );
		return $this->issue_for_whole_order( $order, DocumentType::CONFIRMATION, self::key( $order, 'confirmation:' . $order->get_id() ), null );
	}

	/**
	 * Credit note for a refund.
	 *
	 * Returns null, recording why, when there is legitimately nothing to
	 * credit: no invoice, a zero refund, or an amount already covered by a
	 * cancellation credit note.
	 *
	 * @throws AmbiguousRateException When the merchant must choose the VAT rate.
	 */
	/**
	 * @param \WC_Order|SaleOrder          $order
	 * @param \WC_Order_Refund|SaleRefund  $refund
	 */
	public function issue_refund_credit_note( $order, $refund, ?int $chosen_rate_bp = null ): ?Document {
		// Demo mode, so nothing is credited and - this is the point - nothing is recorded as credited
		// either. A demo credit note would come back unwritten while the order was marked as settled
		// against it, and the refund would never get its real credit note once the shop went live.
		if ( DemoMode::on() ) {
			return null;
		}
		$order   = $this->order( $order );
		$refund  = $this->refund_of( $refund );
		$invoice = $this->creditable_invoice( $order->get_id(), $order->shop() );
		if ( ! $invoice ) {
			return null;
		}
		$source = self::key( $order, 'credit:refund:' . $refund->get_id() );
		$existing = $this->repository->find_by_source_key( $source );
		if ( $existing ) {
			return $existing;
		}

		$fx       = CurrencyConversion::from_array( (array) ( $invoice->payload['fx'] ?? array() ) );
		$original = Money::to_minor( (float) $refund->get_amount() );
		$amount   = $original;
		if ( $fx && $original > 0 ) {
			// A correction of a converted invoice uses that invoice's rate. Refunds are converted
			// as a running total, so their credit notes add up to the invoice to the cent.
			$orig_done = 0;
			$eur_done  = 0;
			foreach ( $this->repository->credit_notes_for( $invoice->id ) as $note ) {
				if ( null !== $note->refund_id ) {
					$orig_done += (int) ( $note->payload['fx']['original_total_minor'] ?? 0 );
					$eur_done  += $note->gross_minor;
				}
			}
			$amount = $orig_done + $original >= (int) ( $invoice->payload['fx']['original_total_minor'] ?? PHP_INT_MAX )
				? $this->planner_for( $invoice )->remaining_total()
				: min( $this->planner_for( $invoice )->remaining_total(), $fx->to_eur( $orig_done + $original ) - $eur_done );
		}
		if ( $amount <= 0 ) {
			$this->mark_refund_covered( $order, $refund->get_id() );
			return null;
		}
		$planner = $this->planner_for( $invoice );
		if ( 0 === $planner->remaining_total() ) {
			// Everything was already credited, typically by cancelling the order first.
			$this->mark_refund_covered( $order, $refund->get_id() );
			return null;
		}

		$itemized = $order->refund_lines( $refund, $invoice );
		if ( $fx && $itemized['lines'] ) {
			$itemized_original = array_sum( array_map( static fn( \BulCommerce\Vat\Line $l ) => $l->gross_amount(), $itemized['lines'] ) );
			$itemized          = array(
				// Fully itemized refunds convert to exactly the credited amount.
				'lines'             => $fx->lines( $itemized['lines'], $itemized_original, $itemized_original === $original ? $amount : null ),
				'authoritative_vat' => null,
			);
		}
		$itemized_tot = $itemized['lines'] ? $this->calculator->calculate( $itemized['lines'], $itemized['authoritative_vat'] ) : null;
		$plan         = $planner->refund(
			$amount,
			$itemized['lines'],
			$itemized_tot ? $itemized_tot->gross_by_rate() : array(),
			$itemized['authoritative_vat'],
			$this->correction_label( $invoice ),
			$chosen_rate_bp
		);

		$reason = $refund->get_reason();
		$doc    = $this->store_credit_note( $order, $invoice, $plan, $source, $refund->get_id(), '' !== $reason ? $reason : 'Възстановена сума', $original );
		if ( ! empty( $invoice->payload['settlements'] ) ) {
			// The invoice was for the whole sale, part of it met with a voucher; a refund returns the money
			// only, so the credit note is for that part alone. If the voucher went back to the buyer as
			// well, the rest of the sale has to be credited too, and nothing here can see that it did.
			Alerts::raise_once(
				'credit_settled_' . $order->get_id(),
				sprintf(
					/* translators: 1: credit note number, 2: invoice number */
					__( 'Credit note %1$s returns the money refunded on this order. Invoice %2$s also carries an amount paid with a voucher, which a refund does not return. If the voucher was given back too, credit the rest of the invoice as well.', 'bulcommerce' ),
					$doc->formatted_number(),
					$invoice->formatted_number()
				),
				DAY_IN_SECONDS,
				$order
			);
		}
		$this->clear_blocked_refund( $order, $refund->get_id() );
		return $doc;
	}

	/** Credit note for everything not yet credited, e.g. on cancellation. */
	/** @param \WC_Order|SaleOrder $order */
	public function issue_cancellation_credit_note( $order ): ?Document {
		// The same, and more so: this one marks every waiting refund as covered by the credit note it
		// issues. In demo mode that note is never written, and the refunds would stay marked for good.
		if ( DemoMode::on() ) {
			return null;
		}
		$order   = $this->order( $order );
		$invoice = $this->creditable_invoice( $order->get_id(), $order->shop() );
		if ( ! $invoice ) {
			return null;
		}
		$planner = $this->planner_for( $invoice );
		if ( 0 === $planner->remaining_total() ) {
			return null;
		}
		$plan  = $planner->full_credit( 'Корекция поради анулиране на поръчка № ' . $order->get_order_number() . ' по фактура № ' . $invoice->formatted_number() );
		$count = count( $this->repository->credit_notes_for( $invoice->id ) );
		$doc   = $this->store_credit_note( $order, $invoice, $plan, self::key( $order, 'credit:cancel:' . $invoice->id . ':' . $count ), null, 'Анулиране на поръчка' );

		// Refunds still waiting for a credit note are now covered by this one.
		foreach ( $order->refunds() as $refund ) {
			if ( ! $this->repository->find_by_source_key( self::key( $order, 'credit:refund:' . $refund->get_id() ) ) ) {
				$this->mark_refund_covered( $order, $refund->get_id() );
			}
		}
		return $doc;
	}

	/**
	 * @param \WC_Order|SaleOrder $order
	 * @return array<int,string> refund_id => reason no credit note was issued
	 */
	public static function blocked_refunds( $order ): array {
		$blocked = $order->get_meta( self::BLOCKED_REFUNDS_META );
		return is_array( $blocked ) ? $blocked : array();
	}

	/**
	 * @param \WC_Order|SaleOrder $order
	 * @return int[] refunds that need no credit note of their own
	 */
	public static function covered_refunds( $order ): array {
		$covered = $order->get_meta( self::COVERED_REFUNDS_META );
		return is_array( $covered ) ? array_map( 'intval', $covered ) : array();
	}

	/**
	 * @param \WC_Order|SaleOrder $order
	 * @return SaleRefund[] refunds that have neither a credit note nor cover
	 */
	public function pending_refunds( $order ): array {
		$order   = $this->order( $order );
		$covered = self::covered_refunds( $order );
		return array_values(
			array_filter(
				$order->refunds(),
				fn( SaleRefund $refund ): bool => ! in_array( $refund->get_id(), $covered, true ) && ! $this->repository->find_by_source_key( self::key( $order, 'credit:refund:' . $refund->get_id() ) )
			)
		);
	}

	/** @param \WC_Order|SaleOrder $order */
	public function record_blocked_refund( $order, int $refund_id, string $message ): void {
		$order                 = $this->order( $order );
		$blocked               = self::blocked_refunds( $order );
		$blocked[ $refund_id ] = $message;
		$order->update_meta_data( self::BLOCKED_REFUNDS_META, $blocked );
		$order->save();
	}

	private function mark_refund_covered( SaleOrder $order, int $refund_id ): void {
		$covered = self::covered_refunds( $order );
		if ( ! in_array( $refund_id, $covered, true ) ) {
			$covered[] = $refund_id;
			$order->update_meta_data( self::COVERED_REFUNDS_META, $covered );
		}
		$this->clear_blocked_refund( $order, $refund_id, false );
		$order->save();
	}

	private function clear_blocked_refund( SaleOrder $order, int $refund_id, bool $save = true ): void {
		$blocked = self::blocked_refunds( $order );
		if ( ! isset( $blocked[ $refund_id ] ) ) {
			return;
		}
		unset( $blocked[ $refund_id ] );
		if ( $blocked ) {
			$order->update_meta_data( self::BLOCKED_REFUNDS_META, $blocked );
		} else {
			$order->delete_meta_data( self::BLOCKED_REFUNDS_META );
		}
		if ( $save ) {
			$order->save();
		}
	}

	private function store_credit_note( SaleOrder $order, Document $invoice, CreditPlan $plan, string $source, ?int $refund_id, string $reason, ?int $original_minor = null ): Document {
		$totals  = $plan->totals( $this->calculator );
		$planned = CreditNotePlanner::sum_groups( $totals->groups );

		// Re-checked under the series lock: a concurrent credit note may have used up the invoice meanwhile.
		$guard = function () use ( $invoice, $planned ): void {
			$remaining = $this->planner_for( $invoice )->remaining_by_rate();
			foreach ( $planned as $bp => $figures ) {
				if ( $figures['gross'] > ( $remaining[ $bp ] ?? 0 ) ) {
					throw new CalculationException( 'The invoice was credited by another request at the same time; reload the order and try again.' );
				}
			}
		};

		$fx      = CurrencyConversion::from_array( (array) ( $invoice->payload['fx'] ?? array() ) );
		$release = self::hold_document( $invoice->id );
		try {
			return $this->store( $order, DocumentType::CREDIT_NOTE, $source, $totals, current_datetime()->format( 'Y-m-d' ), $invoice, $refund_id, $reason, $guard, $fx, $original_minor );
		} finally {
			$release();
		}
	}

	private function issue_for_whole_order( SaleOrder $order, string $type, string $source_key, ?string $tax_event_date ): Document {
		$existing = $this->repository->find_by_source_key( $source_key );
		if ( $existing ) {
			return $existing;
		}
		$fx     = $this->conversion_for( $order, $type, $tax_event_date );
		$input  = $order->document_lines();
		$totals = $this->calculator->calculate( $input['lines'], $input['authoritative_vat'] );

		$charged = Settlements::charged_minor( $order );
		if ( $totals->gross_minor !== $charged ) {
			// Which lines of the order the document did not read is the first thing to look at: another
			// plugin writes its own kind of line (a voucher paying part of the order, say) and only the
			// shop knows which plugin that is. "Check the lines, fees and taxes" sent merchants looking
			// in the three places the document does read.
			$unread = $order instanceof \BulCommerce\Orders\WooOrder ? OrderLines::unread_types( $order->native() ) : array();
			$hint   = $unread
				? ' The order has lines the document does not know (' . implode( ', ', $unread ) . '), written by another plugin. Tell us which plugin and they will be read.'
				: ' Check the order lines, fees and taxes.';
			throw new CalculationException(
				sprintf(
					'Document total %1$s does not match the order total %2$s; the document was not issued.%3$s',
					Money::to_decimal( $totals->gross_minor ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					Money::to_decimal( $charged ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					$hint // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				)
			);
		}
		if ( $fx ) {
			// Reconciled in the order currency above; the euro document adds up to the converted total.
			$totals = $this->calculator->calculate( $fx->lines( $input['lines'], $charged ) );
		}
		return $this->store( $order, $type, $source_key, $totals, $tax_event_date, null, null, '', null, $fx, $fx ? $charged : null );
	}

	private function store( SaleOrder $order, string $type, string $source_key, Totals $totals, ?string $tax_event_date, ?Document $related, ?int $refund_id, string $reason, ?callable $guard = null, ?CurrencyConversion $fx = null, ?int $original_minor = null ): Document {
		if ( ! Settings::documents_enabled() ) {
			// The master switch is off. Every way of issuing ends here, so nothing can slip past a screen
			// that forgot to hide its button.
			throw new CalculationException( __( 'Documents are switched off for this shop. Switch them back on in BulCommerce → Settings → Invoices and documents.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! \BulCommerce\Edition::entitled() ) {
			// An unactivated paid copy issues no documents; every caller turns this into a generic notice.
			throw new CalculationException( __( 'The document could not be prepared right now. Please try again.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$this->assert_period_open( $tax_event_date ?: $this->tax_event_date( $order ), 'issue' );
		// A credit note corrects its invoice as it was issued: with VAT when the invoice had it,
		// even if the shop has left the VAT register since (and the other way round).
		$vat_reg = $related && DocumentType::CREDIT_NOTE === $type && isset( $related->payload['vat_registered'] )
			? (bool) $related->payload['vat_registered']
			: Settings::vat_registered();
		// The EU regime of the order as it was decided (a credit note: as its invoice had it).
		// A document issued before the regime existed, or without one, stays domestic for its credit notes.
		$regime = $related && DocumentType::CREDIT_NOTE === $type
			? ( is_array( $related->payload['vat_regime'] ?? null ) ? $related->payload['vat_regime'] : array( 'services' => EuVatRegime::DOMESTIC, 'goods' => EuVatRegime::DOMESTIC ) )
			: $order->vat_regime();
		$regime = $vat_reg && EuVatRegime::applies( $regime + array( 'services' => EuVatRegime::DOMESTIC, 'goods' => EuVatRegime::DOMESTIC ) ) ? $regime : null;
		$this->assert_issuable( $order, $type, $totals, $fx, $vat_reg, null !== $regime );
		$currency = $fx ? self::LEGAL_CURRENCY : $order->get_currency();
		$notes    = $this->vat_notes( $totals, $vat_reg, $regime );
		if ( DocumentType::is_sale_record( $type ) || DocumentType::PROFORMA === $type ) {
			$place = $order->digital_place_note();
			if ( '' !== $place && ! $regime ) {
				$notes[] = $place;
			}
		}
		if ( $fx ) {
			$notes[] = $fx->note( $original_minor );
		}

		$payload = array(
			'type'           => $type,
			'title'          => DocumentType::title_bg( $type ),
			'order_id'       => $order->get_id(),
			'order_number'   => $order->get_order_number(),
			'order_date'     => $order->created_date(),
			'tax_event_date' => $tax_event_date,
			'currency'       => $currency,
			'fx'             => $fx ? $fx->to_array() + array( 'original_total_minor' => $original_minor ) : null,
			'seller'         => $this->seller_snapshot( $vat_reg ),
			// A credit note carries the buyer of the invoice it corrects (already validated when the invoice
			// was issued), not the live order, which may have been edited since — so the two documents always
			// match. Same source annul() uses; every other document snapshots the current order.
			'buyer'          => $related && DocumentType::CREDIT_NOTE === $type && isset( $related->payload['buyer'] )
				? (array) $related->payload['buyer']
				: $this->buyer_snapshot( $order ),
			'payment'        => $this->payment_snapshot( $order ),
			// What settled part of the order without being charged: printed under the amount of the
			// document, with what is left to pay. Empty for every document the free edition issues, and
			// for a credit note: a correction says what is being taken back, not how the sale it corrects
			// was paid, and those rows read against its own amount would be arithmetic nonsense.
			'settlements'    => $related && DocumentType::CREDIT_NOTE === $type
				? array()
				: self::in_currency( Settlements::rows( $order ), $fx ),
			'vat_registered' => $vat_reg,
			'vat_regime'     => $regime,
			'vat_notes'      => $notes,
			'author'         => Settings::get( 'document_author' ),
			'reason'         => $reason,
			'related'        => $related ? array(
				'id'         => $related->id,
				'type'       => $related->type,
				'title'      => DocumentType::title_of( $related ),
				'number'     => $related->formatted_number(),
				'issue_date' => substr( $related->issued_at, 0, 10 ),
			) : null,
		) + $totals->to_array() + $this->layout_snapshot( $order, $type );
		if ( $regime ) {
			// Each 0% line says which EU operation it is: reverse-charged service or intra-Community supply.
			foreach ( $payload['lines'] as $i => $line ) {
				$line = (array) $line;
				$tag  = 0 === (int) ( $line['rate_bp'] ?? 0 ) ? $order->line_regime( $line, $regime ) : EuVatRegime::DOMESTIC;
				if ( EuVatRegime::DOMESTIC !== $tag ) {
					$line['vat_regime'] = $tag;
				}
				$payload['lines'][ $i ] = $line;
			}
			// Lines not tied to an order line (a cancellation's credit note, the unitemised part of a
			// refund): at 0% they are the EU operation of the invoice they correct, when it had only one.
			$source_tags = array_values( array_unique( array_filter( array_map( static fn( $l ) => (string) ( ( (array) $l )['vat_regime'] ?? '' ), (array) ( $related ? ( $related->payload['lines'] ?? array() ) : $payload['lines'] ) ) ) ) );
			$untagged    = false;
			foreach ( $payload['lines'] as $i => $line ) {
				if ( 0 === (int) ( $line['rate_bp'] ?? 0 ) && ! isset( $line['vat_regime'] ) ) {
					if ( 1 === count( $source_tags ) ) {
						$payload['lines'][ $i ]['vat_regime'] = $source_tags[0];
					} else {
						$untagged = true;
					}
				}
			}
			// Mixed and not tied to lines: every basis the regime has, without line numbers.
			$payload['vat_notes'] = array_merge( EuVatRegime::notes( $regime, $untagged ? null : $payload['lines'] ), $payload['vat_notes'] );
		}
		if ( DocumentType::CREDIT_NOTE === $type ) {
			$gateway = \BulCommerce\Nra\AuditSettings::gateway( $order->get_payment_method() );
			$refund  = $gateway ? \BulCommerce\Nra\AuditSettings::refund_text( (int) $gateway['r_paym'] ) : '';
			if ( '' !== $refund ) {
				$payload['refund_method'] = $refund;
			}
		}
		if ( N18Document::applies( $order, $type ) ) {
			$payload['n18'] = N18Document::snapshot( $order, $payload['lines'], Settings::vat_registered() );
			if ( null === $payload['n18'] ) {
				unset( $payload['n18'] );
				\BulCommerce\Support\Alerts::raise_once( 'n18_e_shop_n', __( 'Documents of card payments were issued without the Ordinance Н-18 QR code because the e-shop number from the NRA is empty. Enter it in BulCommerce → NRA audit file.', 'bulcommerce' ), DAY_IN_SECONDS, $order );
			}
		}
		if ( DocumentType::is_sale_record( $type ) ) {
			foreach ( $payload['lines'] as $i => $line ) {
				$line                  = is_array( $line ) ? $line : (array) $line;
				$line['discount_net_minor'] = $order->line_discount_net_minor( $line, $fx );
				$payload['lines'][ $i ] = $line;
			}
		}

		if ( DemoMode::on() ) {
			// The shop is trying things out: the document is drawn and handed back, and that is all. No
			// number is taken, no row is written, no note is added to the order and the listeners that
			// e-mail, fiscalise and copy a document to the accountant are never told - all of them hang
			// on the action below. The series stays open, so the first real document can still start
			// wherever the shop decides. Last in the method on purpose: everything above has already
			// decided what the paper says, so what is seen here is what would have been issued.
			return DemoMode::unsaved( $order, $type, $currency, $totals->net_minor, $totals->vat_minor, $totals->gross_minor, $tax_event_date, $payload );
		}

		$result = $this->repository->issue(
			array(
				'type'           => $type,
				'order_id'       => $order->get_id(),
				'shop'           => $order->shop(),
				'refund_id'      => $refund_id,
				'related_id'     => $related?->id,
				'source_key'     => $source_key,
				'tax_event_date' => $tax_event_date,
				'currency'       => $currency,
				'net_minor'      => $totals->net_minor,
				'vat_minor'      => $totals->vat_minor,
				'gross_minor'    => $totals->gross_minor,
				'payload'        => $payload,
			) + ( $guard ? array( 'guard' => $guard ) : array() )
		);

		$document = $result['document'];
		if ( $result['created'] ) {
			// Art. 52о, par. 3: an invoice replaces the separate document only when it carries items 3–6.
			// Checked on the stored snapshot, which is the document the buyer receives.
			$missing = isset( $document->payload['n18'] ) ? N18Document::missing_requisites( $document->payload ) : array();
			if ( $missing ) {
				\BulCommerce\Support\Alerts::raise(
					sprintf(
						/* translators: %s: list of missing requisites */
						__( 'The document of this card payment does not carry everything Art. 52о, par. 1 of Ordinance Н-18 requires: %s. Until it does, the sale needs a separate document with those details.', 'bulcommerce' ),
						implode( ', ', $missing )
					),
					$order
				);
			}
			$this->check_issued( $document, $order );
			// The document exists from here on: a failing note or listener must not be reported as a failed issue.
			try {
				$order->add_order_note(
					sprintf(
						/* translators: 1: document label and number, 2: amount */
						__( '[BulCommerce] Issued %1$s for %2$s.', 'bulcommerce' ),
						$document->title(),
						Money::format( $document->gross_minor ) . ' ' . $document->currency
					)
				);
				/**
				 * Fires after a document has been issued.
				 *
				 * @param Document              $document
				 * @param \WC_Order|SaleOrder   $order the shop's own order object
				 */
				do_action( 'bulcommerce_document_issued', $document, $order->native() );
			} catch ( \Throwable $e ) {
				if ( function_exists( 'wc_get_logger' ) ) {
					wc_get_logger()->error( 'After issuing ' . $document->title() . ': ' . $e->getMessage(), array( 'source' => 'bulcommerce' ) );
				}
			}
		}
		return $document;
	}

	/**
	 * What a merchant should know about an invoice just issued: art. 113, par. 4 of the VAT Act
	 * gives five days from the tax event, and the VAT of each rate should be its base times the
	 * rate (WooCommerce rounding each line can leave it a cent or more apart).
	 */
	private function check_issued( Document $document, SaleOrder $order ): void {
		if ( ! in_array( $document->type, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE ), true ) ) {
			return;
		}
		$event  = (string) ( $document->payload['tax_event_date'] ?? '' );
		$issued = substr( $document->issued_at, 0, 10 );
		if ( DocumentType::INVOICE === $document->type && '' !== $event && EuVatRegime::ICS === ( $document->payload['vat_regime']['goods'] ?? '' ) ) {
			// An intra-Community supply is invoiced by the 15th of the month after the tax event.
			$deadline = gmdate( 'Y-m-15', strtotime( substr( $event, 0, 7 ) . '-01 UTC +1 month' ) );
			if ( $issued > $deadline ) {
				\BulCommerce\Support\Alerts::raise(
					sprintf(
						/* translators: 1: document number, 2: date */
						__( 'Invoice № %1$s for an intra-Community supply was issued after %2$s, the 15th of the month after the tax event.', 'bulcommerce' ),
						$document->formatted_number(),
						wp_date( 'd.m.Y', strtotime( $deadline . ' 12:00 UTC' ) )
					),
					$order
				);
			}
		} elseif ( DocumentType::INVOICE === $document->type && '' !== $event ) {
			$late = (int) floor( ( strtotime( $issued . ' UTC' ) - strtotime( $event . ' UTC' ) ) / DAY_IN_SECONDS );
			if ( $late > 5 && ! $this->replaces_annulled( $document ) ) {
				\BulCommerce\Support\Alerts::raise(
					sprintf(
						/* translators: 1: document number, 2: days */
						__( 'Invoice № %1$s was issued %2$d days after the tax event; the VAT Act (art. 113, par. 4) allows up to 5. Check the order statuses that issue invoices.', 'bulcommerce' ),
						$document->formatted_number(),
						$late
					),
					$order
				);
			}
		}
		if ( empty( $document->payload['vat_registered'] ) ) {
			return;
		}
		// A company from another EU country with a VAT number: goods sent there (art. 7) and most
		// services (art. 21, par. 2) are without Bulgarian VAT. BulCommerce does not take VAT off by itself.
		$buyer_vat = strtoupper( (string) ( $document->payload['buyer']['vat_number'] ?? '' ) );
		if ( DocumentType::INVOICE === $document->type && ! Settings::yes( 'eu_vat_regime' ) && $document->vat_minor > 0 && preg_match( '/^[A-Z]{2}/', $buyer_vat ) && ! str_starts_with( $buyer_vat, 'BG' ) ) {
			\BulCommerce\Support\Alerts::raise(
				sprintf(
					/* translators: 1: document number, 2: VAT number */
					__( 'Invoice № %1$s charges Bulgarian VAT to %2$s, a company registered for VAT in another EU country. Such sales are often without Bulgarian VAT (intra-Community supply or reverse charge): turn on "Companies from other EU countries" in BulCommerce → Settings, and check this invoice with your accountant.', 'bulcommerce' ),
					$document->formatted_number(),
					$buyer_vat
				),
				$order
			);
		}
		foreach ( (array) ( $document->payload['groups'] ?? array() ) as $group ) {
			$bp       = (int) ( $group['rate_bp'] ?? 0 );
			$expected = (int) round( (int) ( $group['base_minor'] ?? 0 ) * $bp / 10000 );
			if ( $bp > 0 && abs( $expected - (int) ( $group['vat_minor'] ?? 0 ) ) > 1 ) {
				\BulCommerce\Support\Alerts::raise_once(
					'vat_rounding',
					sprintf(
						/* translators: 1: document number, 2: VAT rate */
						__( 'In document № %1$s the VAT at %2$s differs by more than a cent from the tax base times the rate, because WooCommerce rounds the tax of every line. Turn on "Round tax at subtotal level" in WooCommerce → Settings → Tax.', 'bulcommerce' ),
						$document->formatted_number(),
						Rate::label( $bp )
					),
					DAY_IN_SECONDS,
					$order
				);
				return;
			}
		}
	}

	/**
	 * Whether this invoice stands in the place of an annulled one for the same tax event.
	 *
	 * Art. 116 does not correct a document: it is annulled and a new one is issued in its place, and
	 * the replacement keeps the annulled document's tax event date. So it is always dated "late" by as
	 * many days as the correction took, however quickly the merchant worked. The five days of art. 113,
	 * par. 4 were answered by the document it replaces, so here the alert would be noise and its advice
	 * - check the order statuses that issue invoices - would point at the wrong thing.
	 */
	private function replaces_annulled( Document $document ): bool {
		// Read off the source key, which carries how many sale documents the order has ever had: the
		// first has none, each one issued in the place of an earlier one ends with its own count. The
		// annulment protocol cannot be asked for instead - a replacement is issued before the protocol
		// is written, so that art. 116 can name its number and date on it.
		return 1 === preg_match( '/^(?:[a-z_]+:)?sale:\d+:(\d+)$/', $document->source_key, $counted )
			&& (int) $counted[1] > 1;
	}

	/** Refuse documents that would be legally incomplete. */
	private function assert_issuable( SaleOrder $order, string $type, Totals $totals, ?CurrencyConversion $fx = null, ?bool $vat_reg = null, bool $eu_regime = false ): void {
		if ( in_array( $type, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE, DocumentType::RECEIPT ), true ) && \BulCommerce\Install\NumberingCheck::pending() ) {
			throw new CalculationException( __( 'Documents are paused until the numbering is checked in BulCommerce → Settings → Numbering (the shop had orders before this version).', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$vat_reg = $vat_reg ?? Settings::vat_registered();
		$missing = array();
		foreach ( array(
			'seller_name'    => __( 'company name', 'bulcommerce' ),
			'seller_eik'     => __( 'EIK', 'bulcommerce' ),
			'seller_city'    => __( 'city', 'bulcommerce' ),
			'seller_address' => __( 'address', 'bulcommerce' ),
		) as $key => $label ) {
			if ( '' === trim( Settings::get( $key ) ) ) {
				$missing[] = $label;
			}
		}
		if ( $vat_reg && '' === trim( Settings::get( 'seller_vat_number' ) ) ) {
			$missing[] = __( 'VAT number', 'bulcommerce' );
		}
		if ( $missing ) {
			throw new CalculationException(
				sprintf(
					/* translators: %s: list of missing settings */
					__( 'Seller details are incomplete (%s). Complete them in BulCommerce → Settings before documents can be issued.', 'bulcommerce' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					implode( ', ', $missing ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				)
			);
		}

		// Buyer-details checks belong to every sale record, not only to an invoice: with the paid
		// "external invoicing" add-on a company's sale is documented with a sales document, and the
		// same wrong EIK or stale VAT regime would otherwise pass unchecked into the accountant's system.
		$company = $order->buyer();
		if ( DocumentType::is_sale_record( $type ) ) {
			if ( $eu_regime ) {
				// The regime belongs to the buyer it was decided for.
				$decided = (string) ( $order->vat_regime()['vat_number'] ?? '' );
				$current = $company->wants_invoice ? (string) ( \BulCommerce\Company\VatNumber::parse( $company->vat_number ) ?? '' ) : '';
				if ( $decided !== $current ) {
					throw new CalculationException( __( 'The buyer\'s VAT number differs from the one the EU VAT regime was decided for. Set the VAT regime again on the order (BulCommerce box) before issuing.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				}
			}
			if ( $company->wants_invoice && '' !== $company->eik && ! EikValidator::is_valid( $company->eik ) && 'BG' . $company->eik !== $company->vat_number ) {
				throw new CalculationException( sprintf( /* translators: %s: EIK */ __( 'The buyer EIK %s is not valid; correct it on the order before issuing the invoice.', 'bulcommerce' ), $company->eik ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
		}

		if ( ! in_array( $type, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE ), true ) ) {
			return;
		}
		if ( self::LEGAL_CURRENCY !== $order->get_currency() && ! $fx ) {
			throw new CalculationException(
				sprintf(
					/* translators: 1: order currency, 2: required currency */
					__( 'The order is in %1$s. Invoices must state the tax base and VAT in %2$s; turn on "Invoices for orders in other currencies" in BulCommerce → Settings to convert them at the ECB rate. The document was not issued.', 'bulcommerce' ), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					$order->get_currency(), // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					self::LEGAL_CURRENCY // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
				)
			);
		}
		if ( ! $vat_reg && 0 !== $totals->vat_minor ) {
			throw new CalculationException( __( 'The order has VAT, but the seller is not registered for VAT in the settings. Turn off VAT in WooCommerce or mark the company as VAT registered; the document was not issued.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! $vat_reg && '' === trim( Settings::get( 'non_vat_basis' ) ) ) {
			throw new CalculationException( __( 'The legal basis for not charging VAT is empty in the settings, so the invoice was not issued.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// A 0% line needs a legal basis only when it is a real zero-rated supply (it carries an amount), not
		// an empty artifact: a delivery paid directly to the courier is a 0.00 line (0% with no amount) and
		// must not block the invoice for an ordinary 20% order.
		if ( $vat_reg && ! $eu_regime && self::has_zero_rated_amount( $totals ) && '' === trim( Settings::get( 'zero_rate_basis' ) ) ) {
			throw new CalculationException( __( 'The document has lines at 0% VAT but the legal basis for 0% / exempt lines is empty in the settings, so it was not issued.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		// An order placed before the pricing mode was recorded can only be guessed at, and the guess reads
		// today's WooCommerce tax setting - which says nothing about how that order was priced. When the
		// guess lands on "no VAT anywhere" for a seller who charges it, the zero is not the shop's decision
		// but our not knowing, and a legal basis filled in for real zero-rated supplies (exports, books)
		// would otherwise let it through in silence. The document is still issued, because refusing would
		// leave a genuinely zero-rated old order with no way out; it is said out loud instead.
		if ( $vat_reg && ! $eu_regime && 0 === $totals->vat_minor && ! $order->pricing_mode_recorded() ) {
			// One alert for all such orders, naming them, rather than one line each: a shop that switches
			// documents on and works through its old orders would otherwise fill the list and push the
			// serious alerts out of it. The order's own note still carries the detail.
			Alerts::raise_about_order(
				'guessed-mode',
				__( 'These orders were placed before BulCommerce recorded how their prices were put together, and their documents came out with no VAT at all. Check each against what was really charged before you send it: an older order priced with VAT included is invoiced correctly only once that is known.', 'bulcommerce' ),
				$order
			);
		}
	}

	/**
	 * Whether the document has a real zero-rated supply: any 0% line that carries an amount, not an empty
	 * 0.00 line (a delivery paid directly to the courier). The check is per line, not per 0% group, so a
	 * genuine zero-rated line is still caught when another 0% line (a fee or discount) nets it to zero.
	 */
	private static function has_zero_rated_amount( Totals $totals ): bool {
		foreach ( $totals->lines as $line ) {
			if ( 0 === (int) ( $line['rate_bp'] ?? 0 ) && 0 !== (int) ( $line['gross_minor'] ?? 0 ) ) {
				return true;
			}
		}
		return false;
	}

	/** Logo, due date, identification code, footer and amount in words, as set when the document is issued. */
	private function layout_snapshot( SaleOrder $order, string $type ): array {
		$out  = self::layout_of( Settings::all(), $type );
		$days = (int) Settings::get( 'payment_due_days' );
		if ( $days > 0 && in_array( $type, array( DocumentType::INVOICE, DocumentType::PROFORMA ), true ) && '' === $order->paid_date() && 'cash_on_delivery' !== $order->payment_kind() ) {
			$out['due_date'] = current_datetime()->modify( '+' . $days . ' days' )->format( 'Y-m-d' );
		}
		return $out;
	}

	/**
	 * The part of the look that comes from the settings alone, without the order: the logo, the
	 * identification code, the footer, the amount in words and the subtotals.
	 *
	 * It is public and takes the values rather than reading them, because the settings screen draws
	 * a preview of the document from what is typed but not yet saved. One mapping, two callers: a
	 * preview built from a copy of these rules would drift from the documents themselves.
	 *
	 * @param array<string,mixed> $values settings, in the shape Settings::all() has them
	 * @return array<string,mixed>
	 */
	public static function layout_of( array $values, string $type ): array {
		$get  = static fn( string $key ): string => is_scalar( $values[ $key ] ?? null ) ? trim( (string) $values[ $key ] ) : '';
		$out  = array();
		$logo = (int) $get( 'document_logo' );
		if ( $logo ) {
			$out['logo'] = $logo;
			$file        = function_exists( 'get_attached_file' ) ? (string) get_attached_file( $logo ) : '';
			$uploads     = function_exists( 'wp_get_upload_dir' ) ? (string) ( wp_get_upload_dir()['basedir'] ?? '' ) : '';
			if ( '' !== $file && '' !== $uploads && str_starts_with( $file, $uploads ) ) {
				// The file itself, so a logo replaced in the media library later does not change issued documents.
				$out['logo_file'] = ltrim( substr( $file, strlen( $uploads ) ), '/' );
			}
		}
		if ( in_array( $type, array( DocumentType::INVOICE, DocumentType::CREDIT_NOTE ), true ) && '' !== $get( 'document_id_code' ) ) {
			$out['id_code'] = $get( 'document_id_code' );
		}
		if ( '' !== $get( 'document_footer' ) ) {
			$out['footer'] = $get( 'document_footer' );
		}
		if ( Settings::ticked( $values['amount_in_words'] ?? '' ) ) {
			$out['amount_in_words'] = true;
		}
		if ( Settings::ticked( $values['document_subtotals'] ?? '' ) ) {
			$out['subtotals'] = true;
		}
		return $out;
	}

	/**
	 * Settlement rows in the currency of the document: an order in leva whose document is in euro has
	 * its euro amounts on it, so the rows under the amount add up to the amount above them.
	 *
	 * @param array<int,array{label:string,amount_minor:int,items:int[]}> $rows
	 * @return array<int,array{label:string,amount_minor:int,items:int[]}>
	 */
	private static function in_currency( array $rows, ?CurrencyConversion $fx ): array {
		if ( ! $fx ) {
			return $rows;
		}
		foreach ( $rows as $i => $row ) {
			$rows[ $i ]['amount_minor'] = $fx->to_eur( (int) $row['amount_minor'] );
		}
		return $rows;
	}

	private function seller_snapshot( ?bool $vat_reg = null ): array {
		$keys = array( 'name', 'eik', 'vat_number', 'city', 'address', 'mol', 'iban', 'bank', 'phone', 'email' );
		$out  = array();
		foreach ( $keys as $key ) {
			$out[ $key ] = Settings::get( 'seller_' . $key );
		}
		if ( ! ( $vat_reg ?? Settings::vat_registered() ) ) {
			$out['vat_number'] = '';
		}
		return $out;
	}

	private function buyer_snapshot( SaleOrder $order ): array {
		$company = $order->buyer();
		$person  = $order->buyer_address();
		if ( $company->wants_invoice ) {
			return array(
				'is_company'  => true,
				'name'        => $company->company_name,
				'eik'         => $company->eik,
				'vat_number'  => $company->vat_number,
				'vies_status' => $company->vies?->status ?? '',
				'mol'         => $company->mol,
				'address'     => $company->address,
				'email'       => $person['email'],
				'phone'       => $person['phone'],
			);
		}
		return array(
			'is_company' => false,
			'name'       => $person['name'],
			'eik'        => '',
			'vat_number' => '',
			'mol'        => '',
			'address'    => $person['address'],
			'email'      => $person['email'],
			'phone'      => $person['phone'],
		);
	}

	private function payment_snapshot( SaleOrder $order ): array {
		$method = $order->get_payment_method();
		$kind   = $order->payment_kind();
		return array(
			'method'         => $method,
			'title'          => $order->get_payment_method_title(),
			/**
			 * Classify a payment method for fiscal reporting.
			 *
			 * @param string              $kind cash_on_delivery|bank_transfer|card_or_online|other|none
			 * @param \WC_Order|SaleOrder $order the shop's own order object
			 */
			'kind'           => (string) apply_filters( 'bulcommerce_payment_kind', $kind, $order->native() ),
			'transaction_id' => $order->get_transaction_id(),
			'paid_date'      => $order->paid_date(),
		);
	}

	/** @return string[] legal notes printed under the VAT breakdown */
	private function vat_notes( Totals $totals, bool $vat_reg, ?array $regime = null ): array {
		$notes = array();
		if ( ! $vat_reg ) {
			$basis = trim( (string) Settings::get( 'non_vat_basis' ) );
			if ( '' !== $basis ) {
				$notes[] = 'Основание за неначисляване на ДДС: ' . $basis;
			}
		} elseif ( $regime ) {
			return $notes; // the EU bases are added per line once the lines are known (store())
		} elseif ( self::has_zero_rated_amount( $totals ) && '' !== trim( Settings::get( 'zero_rate_basis' ) ) ) {
			$notes[] = 'Основание за нулева ставка / освобождаване: ' . Settings::get( 'zero_rate_basis' );
		}
		return $notes;
	}

	/**
	 * Refuse the write when the accounting period it belongs to has been closed.
	 *
	 * A month that has gone to the accountant and been declared must stay as it was declared: issuing,
	 * annulling or correcting a document inside it afterwards changes figures that are already filed.
	 * The free edition closes no periods, so nothing objects; the paid edition's period lock answers
	 * with the reason, which every caller shows as it stands.
	 *
	 * @param string $date   Y-m-d the document belongs to (its tax event, or the day it is issued).
	 * @param string $action 'issue' or 'annul'.
	 * @throws CalculationException when the period is closed.
	 */
	private function assert_period_open( string $date, string $action ): void {
		/**
		 * Why the accounting period of this date is closed, or '' when it is open.
		 *
		 * @param string $reason
		 * @param string $date   Y-m-d
		 * @param string $action 'issue' or 'annul'
		 */
		$reason = (string) apply_filters( 'bulcommerce_period_closed', '', $date, $action );
		if ( '' !== $reason ) {
			throw new CalculationException( $reason ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
	}

	private function tax_event_date( SaleOrder $order ): string {
		// Cash on delivery: the shop marks the order paid when it is placed, but the sale happens on delivery.
		$date = 'cash_on_delivery' === $this->payment_snapshot( $order )['kind']
			? $order->completed_date()
			: ( $order->paid_date() ?: $order->completed_date() );
		return '' !== $date ? $date : current_datetime()->format( 'Y-m-d' );
	}

	private function correction_label( Document $original ): string {
		return 'Корекция по ' . mb_strtolower( DocumentType::title_of( $original ) ) . ' № ' . $original->formatted_number() . ' от ' . implode( '.', array_reverse( explode( '-', substr( $original->issued_at, 0, 10 ) ) ) );
	}
}
