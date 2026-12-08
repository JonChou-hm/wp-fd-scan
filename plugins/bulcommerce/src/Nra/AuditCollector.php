<?php
/**
 * Gathers the data of one month's audit file from the issued documents and
 * the WooCommerce refunds.
 *
 * Scope: every sale made in the month, reported with the document in force for it — the invoice
 * or sales document whose delivery (tax event) date is in the month — and every refund made in
 * the month for such a sale. A document annulled under art. 116 of the VAT Act (issued wrongly)
 * is not a sale of its own: the sale is reported with the document issued in its place, which
 * keeps the delivery date; a sale left without any document in force is listed as a warning, never
 * dropped silently. A sale cancelled with a credit note that returned no money did not happen. A
 * document in force for an order cancelled without one is reported, with a warning to correct it.
 * Figures come from the issued documents, so the file matches what was invoiced to the cent.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Nra;

use BulCommerce\Documents\Document;
use BulCommerce\Documents\DocumentRepository;
use BulCommerce\Documents\DocumentType;
use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Settings;
use BulCommerce\Vat\Money;

final class AuditCollector {

	private DocumentRepository $repository;

	public function __construct( ?DocumentRepository $repository = null ) {
		$this->repository = $repository ?? new DocumentRepository();
	}

	/** @param array|null $settings e-shop and payment settings to report with; the current ones by default */
	public function build( int $year, int $month, ?array $settings = null ): AuditResult {
		if ( ! \BulCommerce\Edition::entitled() ) {
			// An unactivated paid copy produces no export. Carry an error so ok() is false and callers skip it
			// (never write or attach a 0-byte audit file, never read the empty summary).
			return new AuditResult( '', array( __( 'The NRA export is not available right now.', 'bulcommerce' ) ), array(), array() );
		}
		$data   = $this->collect( $year, $month, $settings );
		$result = ( new AuditBuilder() )->build( $data['shop'], $data['orders'], $data['refunds'] );
		$errors = array_values( array_unique( array_merge( $data['errors'], $result->errors ) ) );
		return new AuditResult( $errors ? '' : $result->xml, $errors, array_values( array_unique( array_merge( $data['warnings'], $result->warnings ) ) ), $result->summary );
	}

	/** @return array{shop:array,orders:array,refunds:array,errors:string[],warnings:string[]} */
	public function collect( int $year, int $month, ?array $settings = null ): array {
		$from     = sprintf( '%04d-%02d-01', $year, $month );
		$to       = gmdate( 'Y-m-t', (int) strtotime( $from . ' 00:00:00 UTC' ) );
		$settings = $settings ?? AuditSettings::all();
		$currency = $year >= 2026 ? 'EUR' : 'BGN'; // the euro replaced the lev on 2026-01-01
		$errors   = array();
		$warnings = array();

		$shop = array(
			'eik'           => preg_replace( '/\D/', '', Settings::get( 'seller_eik' ) ),
			'e_shop_n'      => (string) $settings['e_shop_n'],
			'domain_name'   => (string) $settings['domain_name'],
			'e_shop_type'   => (int) $settings['e_shop_type'],
			'creation_date' => current_datetime()->format( 'Y-m-d' ),
			'year'          => $year,
			'month'         => $month,
		);

		// The NRA checks the web address against Annex 33 and refuses the whole file when the two differ.
		// A shop on its own domain files that domain, so when the setting and the site have drifted apart
		// - the shop moved, or the field was edited - it is worth saying before the file goes out.
		//
		// The two are compared as addresses, not as text. The field is free text whose default is the bare
		// host, so a merchant who retypes it often writes "https://shop.bg" or "shop.bg/" - the same shop,
		// spelled differently, and warning about that would be a false alarm on an address that is right.
		// A scheme or a path in the field is still worth saying, because it is what goes into the file,
		// but it is a different thing from the wrong domain and it is said as such.
		$host    = (string) wp_parse_url( home_url(), PHP_URL_HOST );
		$typed   = trim( (string) $shop['domain_name'] );
		$plain   = static function ( string $name ): string {
			$name = trim( $name );
			$name = (string) preg_replace( '#^[a-z][a-z0-9+.-]*://#i', '', $name ); // a scheme the merchant typed
			return strtolower( (string) preg_replace( '#[/?\#].*$#', '', $name ) ); // a path, query or fragment
		};
		$bare    = static fn( string $name ): string => (string) preg_replace( '/^www\./i', '', $plain( $name ) );
		$own     = 1 === $shop['e_shop_type'];
		if ( $own && '' !== $host && '' !== $typed && $bare( $typed ) !== $bare( $host ) ) {
			$warnings[] = sprintf(
				/* translators: 1: the web address in the settings, 2: this site's own address */
				__( 'The web address reported to the NRA is "%1$s", but this shop runs on "%2$s". It must be exactly what you filed in Annex 33, or the file is refused.', 'bulcommerce' ),
				$typed,
				$host
			);
		} elseif ( $own && '' !== $typed && $plain( $typed ) !== strtolower( $typed ) ) {
			// A leading "www." is left alone: the NRA takes the address either way. Only a scheme or a
			// path is pointed at, because neither belongs in the field and both go into the file as typed.
			$warnings[] = sprintf(
				/* translators: 1: the web address as it is set, 2: the same address as a plain domain */
				__( 'The web address is set as "%1$s". The NRA file holds the domain alone, so write it as "%2$s" unless Annex 33 says otherwise.', 'bulcommerce' ),
				$typed,
				$plain( $typed )
			);
		}

		$orders     = array();
		$unmapped   = array();
		$currencies = array();
		$cancelled  = array();
		$late       = array();
		$settled    = array();
		foreach ( $this->repository->sale_records_between( $from, $to ) as $document ) {
			if ( $document->currency !== $currency ) {
				$currencies[] = $document->formatted_number();
				continue;
			}
			if ( substr( $document->issued_at, 0, 10 ) > $to ) {
				$late[] = $document->formatted_number();
			}
			$order = SaleOrders::for_document( $document );

			// Credit notes that return no money (a cancellation) mean the sale did not happen.
			$credited = 0;
			$refunded = false;
			foreach ( DocumentType::INVOICE === $document->type ? $this->repository->credit_notes_for( $document->id ) : array() as $note ) {
				// Only corrections made by the end of this month: a file already submitted for it
				// comes out the same when it is built again later.
				if ( substr( $note->issued_at, 0, 10 ) > $to ) {
					continue;
				}
				$credited += abs( $note->gross_minor );
				$refunded  = $refunded || null !== $note->refund_id;
			}
			// Money given back through the shop (a refund after the cancellation's credit note) means the
			// payment came in: the sale is reported, and so is its refund.
			if ( ! $refunded && $order ) {
				foreach ( $order->refunds() as $order_refund ) {
					$when = $order_refund->created_date();
					if ( '' !== $when && $when <= $to && $order_refund->get_amount() > 0 ) {
						$refunded = true;
						break;
					}
				}
			}
			if ( ! $refunded && $credited >= $document->gross_minor && $document->gross_minor > 0 ) {
				$cancelled[] = $document->formatted_number();
				continue;
			}
			if ( ! $refunded && $credited > 0 ) {
				$warnings[] = sprintf( /* translators: %s: document number */ __( 'Document %s is partly credited without a refund; it is reported at its full value. Check it with your accountant.', 'bulcommerce' ), $document->formatted_number() );
			}
			if ( $order && $order->has_status( array( 'cancelled', 'failed' ) ) ) {
				// The document says a sale happened; the order says it did not. The document decides until it is corrected.
				$warnings[] = sprintf( /* translators: 1: document number, 2: order number */ __( 'Document %1$s belongs to order %2$s, which is cancelled; it is still reported as a sale. If nothing was delivered, annul it (if it was issued wrongly) or issue a credit note.', 'bulcommerce' ), $document->formatted_number(), $order->get_order_number() );
			} elseif ( $order && $order->has_status( array( 'draft', 'auto-draft', 'checkout-draft' ) ) ) {
				// A document was issued (so the order was once paid or placed), but the order is now a draft. The
				// document still decides, so it is reported - but the merchant is told, because a draft usually means
				// the sale was not meant to stand.
				$warnings[] = sprintf( /* translators: 1: document number, 2: order number */ __( 'Document %1$s belongs to order %2$s, which is now a draft; it is still reported as a sale because the document was issued for it. If the sale did not happen, annul the document (if it was issued wrongly) or issue a credit note; if it did, take the order out of draft.', 'bulcommerce' ), $document->formatted_number(), $order->get_order_number() );
			}

			$payment = (array) ( $document->payload['payment'] ?? array() );
			$method  = (string) ( $payment['method'] ?? '' );
			$codes   = $order ? AuditSettings::for_order( $order, $method, $settings ) : AuditSettings::gateway( $method, $settings );
			if ( null === $codes ) {
				$unmapped[ $method ] = (string) ( $payment['title'] ?? $method );
				continue;
			}
			if ( ! $order ) {
				$warnings[] = sprintf( /* translators: %s: document number */ __( 'The order of document %s no longer exists; discounts on it cannot be shown separately.', 'bulcommerce' ), $document->formatted_number() );
			}
			if ( ! empty( $document->payload['settlements'] ) ) {
				$settled[] = $document->formatted_number();
			}
			$trans_n = (string) ( $payment['transaction_id'] ?? '' );
			if ( '' === $trans_n && $order ) {
				$trans_n = $order->get_transaction_id();
			}
			$orders[] = array(
				'ord_n'    => (string) ( $document->payload['order_number'] ?? $document->order_id ),
				'ord_d'    => $order && '' !== $order->created_date() ? $order->created_date() : ( (string) ( $document->payload['order_date'] ?? '' ) ?: substr( $document->issued_at, 0, 10 ) ),
				'doc_n'    => $document->number,
				'doc_date' => (string) ( $document->payload['issue_date'] ?? substr( $document->issued_at, 0, 10 ) ),
				'paym'     => $codes['paym'],
				'pos_n'    => 2 === $codes['paym'] ? $codes['pos_n'] : '',
				'trans_n'  => in_array( $codes['paym'], array( 2, 4 ), true ) ? $trans_n : '',
				'proc_id'  => 4 === $codes['paym'] ? $codes['proc_id'] : '',
				'lines'    => $this->lines( $document, $order, $warnings ),
			);
		}
		if ( $cancelled ) {
			$warnings[] = sprintf( /* translators: %s: document numbers */ __( 'Documents cancelled with a credit note and no refund are not reported as sales: %s.', 'bulcommerce' ), implode( ', ', $cancelled ) );
		}
		if ( $settled ) {
			// The file carries one payment per order, which is all its schema allows, so the sale is
			// reported whole against the way the rest of it was paid. The money that actually came in for
			// these orders is less by the voucher, and the accountant has to know which they are.
			$warnings[] = sprintf( /* translators: %s: document numbers */ __( 'Part of these sales was paid with a voucher: %s. The file reports one payment method per order, so the amount received for them is smaller than the sale. The voucher itself was paid for when it was sold.', 'bulcommerce' ), implode( ', ', array_slice( $settled, 0, 15 ) ) );
		}
		if ( $late ) {
			$warnings[] = sprintf( /* translators: %s: document numbers */ __( 'These documents were issued after the month ended: %s. If you already submitted this month\'s file, submit the new one again (the last file within the deadline counts).', 'bulcommerce' ), implode( ', ', array_slice( $late, 0, 15 ) ) );
		}
		$repeated = array_keys( array_filter( array_count_values( array_column( $orders, 'ord_n' ) ), static fn( $count ) => $count > 1 ) );
		if ( $repeated ) {
			$warnings[] = sprintf( /* translators: %s: order numbers */ __( 'These orders appear more than once because each has several sales documents in the month: %s.', 'bulcommerce' ), implode( ', ', $repeated ) );
		}
		if ( $currencies ) {
			$errors[] = sprintf( /* translators: 1: currency, 2: document numbers */ __( 'Documents not in %1$s cannot go into this file: %2$s.', 'bulcommerce' ), $currency, implode( ', ', array_slice( $currencies, 0, 10 ) ) );
		}
		if ( $unmapped ) {
			$errors[] = sprintf( /* translators: %s: payment method names */ __( 'Choose how these payment methods are reported to the NRA (below): %s.', 'bulcommerce' ), implode( ', ', array_unique( $unmapped ) ) );
		}

		$missing = $this->completed_without_document( $from, $to );
		if ( $missing['annulled'] ) {
			$warnings[] = sprintf( /* translators: %s: order numbers */ __( 'These completed orders had their document annulled and no new one issued, so their sale is not in the file: %s. Issue the correct document; it keeps the delivery date and goes into this month.', 'bulcommerce' ), implode( ', ', array_slice( $missing['annulled'], 0, 15 ) ) );
		}
		$missing = $missing['none'];
		if ( $missing ) {
			$warnings[] = sprintf( /* translators: 1: count, 2: order numbers */ __( 'Orders completed or paid in this month without an invoice or sales document are not in the file (%1$d): %2$s.', 'bulcommerce' ), count( $missing ), implode( ', ', array_slice( $missing, 0, 15 ) ) . ( count( $missing ) > 15 ? ', …' : '' ) );
		}

		return array(
			'shop'     => $shop,
			'orders'   => $orders,
			'refunds'  => $this->refunds( $from, $to, $settings, $currency, $errors ),
			'errors'   => $errors,
			'warnings' => $warnings,
		);
	}

	/** Document lines with the price before discount. */
	private function lines( Document $document, ?SaleOrder $order, array &$warnings ): array {
		$out = array();
		foreach ( (array) ( $document->payload['lines'] ?? array() ) as $line ) {
			$rate_bp = (int) ( $line['rate_bp'] ?? 0 );
			if ( 0 !== $rate_bp % 100 ) {
				$warnings[] = sprintf( /* translators: %s: document number */ __( 'Document %s has a VAT rate with decimals; the NRA file holds whole percentages only.', 'bulcommerce' ), $document->formatted_number() );
			}
			$net  = (int) ( $line['net_minor'] ?? 0 );
			$gross = (int) ( $line['gross_minor'] ?? 0 );
			$out[] = array(
				'name'             => (string) ( $line['name'] ?? '' ),
				'quantity'         => (string) ( $line['quantity'] ?? '1' ),
				// Recorded when the document was issued; older documents fall back to the order as it is now.
				// The live order's discount is in the order currency; pass the document's fx so a foreign-currency
				// order's discount is converted to euro, matching the net/gross on this (euro) document line.
				'net_before_minor' => $net + ( isset( $line['discount_net_minor'] ) ? max( 0, (int) $line['discount_net_minor'] ) : ( $order ? $order->line_discount_net_minor( $line, \BulCommerce\Vat\CurrencyConversion::from_array( (array) ( $document->payload['fx'] ?? array() ) ) ) : 0 ) ),
				'net_minor'        => $net,
				'vat_minor'        => (int) ( $line['vat_minor'] ?? 0 ),
				'gross_minor'      => $gross,
				'rate_percent'     => (int) round( $rate_bp / 100 ),
			);
		}
		return $out;
	}

	/** Refunds made in the period for documented orders, one entry per order and day. */
	private function refunds( string $from, string $to, array $settings, string $currency, array &$errors ): array {
		$entries    = array();
		$unmapped   = array();
		$currencies = array();
		foreach ( SaleOrders::refunds_between( $from, $to ) as $pair ) {
			$order  = $pair['order'];
			$refund = $pair['refund'];
			$sale   = $this->repository->latest_sale_record( $order->get_id(), $order->shop() );
			if ( ! $sale ) {
				continue; // not a sale reported to the NRA
			}
			$amount = Money::to_minor( $refund->get_amount() );
			if ( $amount <= 0 ) {
				continue;
			}
			$fx = \BulCommerce\Vat\CurrencyConversion::from_array( (array) ( $sale->payload['fx'] ?? array() ) );
			if ( $fx && $sale->currency === $currency ) {
				// The sale was documented in euro: report the refund in euro, as its credit note has it.
				$note   = $this->repository->find_by_source_key( \BulCommerce\Documents\DocumentService::source_key( $order->shop(), 'credit:refund:' . $refund->get_id() ) );
				$amount = $note ? $note->gross_minor : $fx->to_eur( $amount );
			} elseif ( $order->get_currency() !== $currency ) {
				$currencies[] = $order->get_order_number();
				continue;
			}
			// The payment method as it was when the sale was documented.
			$method = (string) ( $sale->payload['payment']['method'] ?? $order->get_payment_method() );
			$codes  = AuditSettings::gateway( $method, $settings );
			if ( null === $codes ) {
				$unmapped[ $method ] = (string) ( $sale->payload['payment']['title'] ?? $order->get_payment_method_title() );
				continue;
			}
			$date = $refund->created_date() ?: $from;
			$key  = $order->shop() . '|' . $order->get_id() . '|' . $date . '|' . $codes['r_paym'];
			$entries[ $key ] ??= array(
				'r_ord_n'        => $order->get_order_number(),
				'r_amount_minor' => 0,
				'r_date'         => $date,
				'r_paym'         => $codes['r_paym'],
			);
			$entries[ $key ]['r_amount_minor'] += $amount;
		}
		if ( $unmapped ) {
			$errors[] = sprintf( /* translators: %s: payment method names */ __( 'Choose how these payment methods are reported to the NRA (below): %s.', 'bulcommerce' ), implode( ', ', array_unique( $unmapped ) ) );
		}
		if ( $currencies ) {
			$errors[] = sprintf( /* translators: 1: currency, 2: order numbers */ __( 'Refunds of orders not in %1$s cannot go into this file: %2$s.', 'bulcommerce' ), $currency, implode( ', ', array_unique( $currencies ) ) );
		}
		return array_values( $entries );
	}

	/**
	 * Orders completed, or paid and processing, in the period without a sale document in force.
	 *
	 * Public because this is not only an audit-file matter: a sale with no document is a sale with no
	 * document whether or not the shop files the audit file, so the document archive screen asks the
	 * same question for the period the merchant is about to send to the accountant.
	 *
	 * @return array{none:string[],annulled:string[]} order numbers never documented / whose documents were all annulled
	 */
	public function completed_without_document( string $from, string $to ): array {
		$missing = array(
			'none'     => array(),
			'annulled' => array(),
		);
		foreach ( SaleOrders::sold_between( $from, $to ) as $shop => $sold ) {
			$processing_set = array_fill_keys( $sold['paid_processing'], true );
			$ids            = array_values( array_unique( array_merge( $sold['completed'], $sold['paid_processing'] ) ) );
			// Which of them are documented, in one query per 500 instead of one per order. The document
			// archive screen asks this on every load, and a busy month made it thousands of queries; the
			// per-order work below runs only for the few that are missing something.
			$documented = array();
			$ever       = array();
			foreach ( array_chunk( $ids, 500 ) as $chunk ) {
				$documented += $this->repository->orders_with_sale_records( $chunk, (string) $shop );
				$ever       += $this->repository->orders_with_sale_records_ever( $chunk, (string) $shop );
			}
			foreach ( $ids as $id ) {
				if ( isset( $documented[ $id ] ) ) {
					continue;
				}
				// Cash on delivery: the shop dates the payment at "processing", but the sale happens on
				// delivery and its document is issued at "completed" - a parcel still on the way is not
				// "paid without a document". Only a "processing" order can be in that state, so only those
				// need loading to check the method.
				$order = isset( $processing_set[ $id ] ) ? SaleOrders::find( (int) $id, (string) $shop ) : null;
				if ( $order && 'cash_on_delivery' === $order->payment_kind() && $order->has_status( 'processing' ) ) {
					continue;
				}
				// Once documented, now only annulled documents: the sale still needs its document.
				$order = $order ?? SaleOrders::find( (int) $id, (string) $shop );
				if ( $order && 0 === \BulCommerce\Documents\Settlements::charged_minor( $order ) ) {
					continue; // nothing to pay and nothing settled otherwise: no document is due for it, so none is missing
				}
				$missing[ isset( $ever[ $id ] ) ? 'annulled' : 'none' ][] = $order ? $order->get_order_number() : (string) $id;
			}
		}
		return $missing;
	}
}
