<?php
/**
 * Fiscal receipts of orders printed through ErpNet.FP, either by the web server
 * (server mode) or by the admin's browser on the computer the printer is
 * connected to (browser mode: the plugin prepares the request, the browser sends
 * it and hands back the printer's answer).
 *
 * A receipt that may have printed but whose result is unknown is recorded as
 * "uncertain": a new receipt is refused until the merchant confirms, after
 * checking the device, that it was not printed.
 *
 * The order is the plugin's own, not WooCommerce's: a fiscal device records what the shop took, and
 * which cart took it is none of the device's business. Everything here - the lines, the refunds, the
 * records kept on the order - is read through that order, so a FluentCart sale is printed and reversed
 * by exactly this code.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Fiscal;

use BulCommerce\Install\Schema;
use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleOrders;
use BulCommerce\Orders\SaleRefund;
use BulCommerce\Settings;
use BulCommerce\Shipping\CourierProfile;
use BulCommerce\Support\Alerts;
use BulCommerce\Vat\CalculationException;
use BulCommerce\Vat\Money;
use BulCommerce\Vat\TotalsCalculator;

final class FiscalService {

	public const RECEIPT_META  = '_bulcom_fiscal_receipt';
	public const REVERSAL_META = '_bulcom_fiscal_reversal';
	public const PENDING_META  = '_bulcom_fiscal_pending';
	public const UNRECORDED_META = '_bulcom_fiscal_unrecorded';

	/** Reversals of part of the receipt (the items of refunds), each with the refunds it covers. */
	public const PARTIAL_META = '_bulcom_fiscal_partial';

	/** A receipt counts as possibly printed (never as not printed) after this long without a result. */
	public const LOCK_SECONDS = 600;

	private bool $server_call = false;

	public function __construct( private ?ErpNetClient $client = null ) {}

	/** @return string|null lock name when taken */
	private function lock( SaleOrder $order ): ?string {
		global $wpdb;
		// The shop is in the name: an order id is a shop's own counting, and printing for one shop must
		// not hold up printing for the other.
		$name = 'bulcom_fiscal_' . $order->shop() . '_' . $order->get_id();
		if ( '1' !== (string) $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, 5)', $name ) ) ) {
			throw new CalculationException( __( 'A receipt for this order is being printed right now.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $name;
	}

	private function unlock( ?string $name ): void {
		global $wpdb;
		if ( $name ) {
			$wpdb->query( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
		}
	}

	public static function receipt( SaleOrder $order ): ?array {
		$r = $order->get_meta( self::RECEIPT_META );
		return is_array( $r ) && ! empty( $r['receipt_number'] ) ? $r : null;
	}

	public static function reversal( SaleOrder $order ): ?array {
		$r = $order->get_meta( self::REVERSAL_META );
		return is_array( $r ) && ! empty( $r['receipt_number'] ) ? $r : null;
	}

	/** @return array<int,array> reversals of part of the receipt, oldest first */
	public static function partial_reversals( SaleOrder $order ): array {
		$list = $order->get_meta( self::PARTIAL_META );
		return is_array( $list ) ? array_values( array_filter( $list, 'is_array' ) ) : array();
	}

	/** Refunds of the order not yet covered by a reversal of the receipt. @return SaleRefund[] */
	public static function unreversed_refunds( SaleOrder $order ): array {
		$done = array();
		foreach ( self::partial_reversals( $order ) as $partial ) {
			$done = array_merge( $done, array_map( 'intval', (array) ( $partial['refund_ids'] ?? array() ) ) );
		}
		return array_values( array_filter( $order->refunds(), static fn( $r ) => $r instanceof SaleRefund && ! in_array( $r->get_id(), $done, true ) ) );
	}

	public static function pending( SaleOrder $order ): ?array {
		$p = $order->get_meta( self::PENDING_META );
		return is_array( $p ) && ! empty( $p['usn'] ) ? $p : null;
	}

	/**
	 * The request to send to ErpNet.FP; the order is marked as having a receipt in progress.
	 *
	 * @param string $kind receipt|reversal
	 * @return array{printer:string,kind:string,usn:string,request:array,server_url:string}
	 * @throws CalculationException When the receipt must not or cannot be printed.
	 */
	public function prepare( SaleOrder $order, string $kind, string $reason = 'refund' ): array {
		$s = FiscalSettings::all();
		if ( 'yes' !== $s['enabled'] ) {
			throw new CalculationException( __( 'Fiscal receipts are not enabled.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 'EUR' !== $order->get_currency() ) {
			throw new CalculationException( __( 'Fiscal receipts are printed in euro only.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 'yes' === $s['enabled'] && 'browser' !== $s['mode'] && ! $this->server_call ) {
			throw new CalculationException( __( 'Receipts are printed by the web server in this shop\'s settings.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$lock = $this->lock( $order );
		try {
			return $this->prepare_locked( SaleOrders::find( $order->get_id(), $order->shop() ) ?? $order, $kind, $reason, $s );
		} finally {
			$this->unlock( $lock );
		}
	}

	private function prepare_locked( SaleOrder $order, string $kind, string $reason, array $s ): array {
		$pending = self::pending( $order );
		if ( $pending && empty( $pending['uncertain'] ) && (int) $pending['at'] <= time() - self::LOCK_SECONDS ) {
			// No result arrived in time: it may still have printed.
			$pending['uncertain'] = true;
			$pending['detail']    = __( 'No result arrived from the printer.', 'bulcommerce' );
			$order->update_meta_data( self::PENDING_META, $pending );
			$order->save();
		}
		if ( $pending ) {
			throw new CalculationException(
				! empty( $pending['uncertain'] )
					? __( 'The last receipt of this order may have been printed but its result is unknown. Check the fiscal device (e.g. its last receipt), then confirm below whether it was printed.', 'bulcommerce' ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
					: __( 'A receipt for this order is being printed right now.', 'bulcommerce' ) // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			);
		}
		$receipt  = self::receipt( $order );
		$reversed = self::reversal( $order );
		if ( 'receipt' === $kind && $receipt && ! $reversed ) {
			throw new CalculationException( __( 'This order already has a fiscal receipt.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( 'reversal' === $kind && ( ! $receipt || $reversed ) ) {
			throw new CalculationException( __( 'There is no fiscal receipt to reverse.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}

		$builder = new ReceiptBuilder( FiscalSettings::tax_groups( $s, Settings::vat_registered() ), (int) $s['text_max'], $s['operator'], $s['operator_password'] );
		$refunds = array();
		if ( 'reversal' === $kind ) {
			// A refund reverses what it gave back, not the whole receipt (a partial refund would
			// otherwise reverse every item and the order be charged in full again).
			$refunds = 'refund' === $reason ? self::unreversed_refunds( $order ) : array();
			$lines   = $refunds ? $this->refund_lines( $order, $refunds ) : array();
			$already = array_sum( array_map( static fn( array $p ) => (int) ( $p['amount_minor'] ?? 0 ), self::partial_reversals( $order ) ) );
			$whole   = (int) ( $receipt['amount_minor'] ?? 0 );
			$amount  = array_sum( array_map( static fn( array $l ) => (int) $l['gross_minor'], $lines ) );
			if ( $lines && $already + $amount < $whole ) {
				$request = $builder->partial_reversal( $receipt, $lines, $reason );
			} else {
				$request = $builder->reversal( $receipt, $reason ); // everything given back (or a mistake): the whole receipt
				$amount  = $whole - $already;
				$refunds = array();
				if ( $already > 0 ) {
					// Part was reversed already: what is left of the receipt.
					$request = $builder->partial_reversal( $receipt, $this->remaining_lines( $receipt, $order ), $reason );
				}
			}
			$usn = $receipt['usn'];
		} else {
			$lines   = $this->lines( $order );
			$type    = FiscalSettings::payment_type( $s, $order->get_payment_method() );
			// The lines are checked (tax groups, negative amounts) before a sale number is taken: a refused
			// receipt must not burn a number and leave a gap in the unique-sale-number series.
			$builder->receipt( '0', $lines, $type );
			$usn_series = $s['device_serial'] . '-' . $s['pos_code'];
			$usn_number = self::next_sequence( $usn_series );
			$usn        = ReceiptBuilder::usn( $s['device_serial'], $s['pos_code'], $usn_number );
			$request = $builder->receipt( $usn, $lines, $type );
			$amount  = array_sum( array_map( static fn( array $l ) => (int) $l['gross_minor'], $lines ) );
		}

		$order->update_meta_data(
			self::PENDING_META,
			array(
				'usn'       => $usn,
				// Which number was taken, so a refusal that never printed can give it back.
				'usn_series' => $usn_series ?? '',
				'usn_number' => $usn_number ?? 0,
				'kind'      => $kind,
				'at'        => time(),
				'by'        => get_current_user_id(),
				'amount'    => $amount,
				'items'     => $request['items'],
				'payments'  => $request['payments'],
				'uncertain' => false,
				'refund_ids' => array_map( static fn( SaleRefund $r ) => $r->get_id(), $refunds ),
				// Per rate, what a partial reversal gives back: the rest of the receipt is counted from these.
				'by_rate'    => $refunds ? self::by_rate( $lines ) : array(),
			)
		);
		$order->save();
		return array(
			'printer'    => $s['printer_id'],
			'kind'       => $kind,
			'usn'        => $usn,
			'request'    => $request,
			'server_url' => $s['server_url'],
		);
	}

	/**
	 * Records the printer's answer.
	 *
	 * @param array{result:string,receipt:array,messages:string[]} $outcome
	 */
	public function record( SaleOrder $order, string $usn, array $outcome ): string {
		$order   = SaleOrders::find( $order->get_id(), $order->shop() ) ?? $order;
		$pending = self::pending( $order );
		if ( ! $pending || $pending['usn'] !== $usn ) {
			if ( ErpNetClient::PRINTED === $outcome['result'] ) {
				// A late result (e.g. after the lock expired): keep it and tell the merchant, never drop it.
				$late   = (array) $order->get_meta( self::UNRECORDED_META );
				$late[] = $outcome['receipt'] + array(
					'usn' => $usn,
					'at'  => current_datetime()->format( 'Y-m-d H:i:s' ),
				);
				$order->update_meta_data( self::UNRECORDED_META, $late );
				$order->save();
				/* translators: 1: receipt number, 2: sale number */
				Alerts::raise( sprintf( __( 'The printer reported fiscal receipt %1$s (sale number %2$s) for this order after it was no longer expected. Check the device and the order\'s receipts.', 'bulcommerce' ), (string) ( $outcome['receipt']['receipt_number'] ?? '' ), $usn ), $order );
				return 'unrecorded';
			}
			throw new CalculationException( __( 'No receipt with this number is waiting for a result on this order.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$details = implode( '; ', $outcome['messages'] );
		if ( ErpNetClient::PRINTED === $outcome['result'] && null !== ( $outcome['receipt']['amount'] ?? null ) && Money::to_minor( (float) $outcome['receipt']['amount'] ) !== (int) $pending['amount'] ) {
			/* translators: 1: printed amount, 2: expected amount */
			Alerts::raise( sprintf( __( 'The fiscal receipt was printed for %1$s EUR but the order expected %2$s EUR. Check the receipt.', 'bulcommerce' ), Money::format( Money::to_minor( (float) $outcome['receipt']['amount'] ) ), Money::format( (int) $pending['amount'] ) ), $order );
		}
		if ( ErpNetClient::PRINTED === $outcome['result'] ) {
			$record = $outcome['receipt'] + array(
				'usn'        => $usn,
				'printed_at' => current_datetime()->format( 'Y-m-d H:i:s' ),
				'by'         => get_current_user_id(),
				'amount_minor' => (int) $pending['amount'],
				'items'        => (array) ( $pending['items'] ?? array() ),
				'payments'     => (array) ( $pending['payments'] ?? array() ),
			);
			if ( 'reversal' === $pending['kind'] && ! empty( $pending['refund_ids'] ) ) {
				// Part of the receipt (a partial refund): the receipt stays for the rest.
				$partials   = self::partial_reversals( $order );
				$partials[] = $record + array(
					'refund_ids' => array_map( 'intval', (array) $pending['refund_ids'] ),
					'by_rate'    => array_map( 'intval', (array) ( $pending['by_rate'] ?? array() ) ),
				);
				$order->update_meta_data( self::PARTIAL_META, $partials );
				/* translators: 1: receipt number, 2: amount */
				$order->add_order_note( sprintf( __( '[BulCommerce] Reversal fiscal receipt %1$s printed for %2$s EUR (part of the receipt, for a refund).', 'bulcommerce' ), $record['receipt_number'], Money::format( (int) $pending['amount'] ) ) );
			} elseif ( 'reversal' === $pending['kind'] ) {
				$order->update_meta_data( self::REVERSAL_META, $record );
				/* translators: 1: receipt number, 2: amount */
				$order->add_order_note( sprintf( __( '[BulCommerce] Reversal fiscal receipt %1$s printed for %2$s EUR.', 'bulcommerce' ), $record['receipt_number'], Money::format( (int) $pending['amount'] ) ) );
			} else {
				if ( self::reversal( $order ) ) {
					// A new receipt after a reversed one: keep the old pair in the history.
					$history   = (array) $order->get_meta( '_bulcom_fiscal_history' );
					$history[] = array( 'receipt' => self::receipt( $order ), 'reversal' => self::reversal( $order ), 'partial' => self::partial_reversals( $order ) );
					$order->update_meta_data( '_bulcom_fiscal_history', $history );
					$order->delete_meta_data( self::REVERSAL_META );
					$order->delete_meta_data( self::PARTIAL_META );
				}
				$order->update_meta_data( self::RECEIPT_META, $record );
				/* translators: 1: receipt number, 2: unique sale number, 3: amount */
				$order->add_order_note( sprintf( __( '[BulCommerce] Fiscal receipt %1$s (sale number %2$s) printed for %3$s EUR.', 'bulcommerce' ), $record['receipt_number'], $usn, Money::format( (int) $pending['amount'] ) ) );
			}
			$order->delete_meta_data( self::PENDING_META );
		} elseif ( ErpNetClient::REFUSED === $outcome['result'] ) {
			// A refusal is the one outcome that says nothing was printed - the uncertain case is handled
			// below - so the sale number it took is given back rather than left as a gap in the series. A
			// mistyped printer id answers this way, and five presses used to burn five numbers for nothing.
			self::return_sequence( (string) ( $pending['usn_series'] ?? '' ), (int) ( $pending['usn_number'] ?? 0 ) );
			$order->delete_meta_data( self::PENDING_META );
			/* translators: %s: printer messages */
			Alerts::raise( sprintf( __( 'The fiscal receipt was not printed: %s', 'bulcommerce' ), $details ), $order );
		} else {
			$pending['uncertain'] = true;
			$pending['detail']    = $details;
			$pending['task']      = (string) ( $outcome['receipt']['task'] ?? ( $pending['task'] ?? '' ) );
			$order->update_meta_data( self::PENDING_META, $pending );
			/* translators: %s: details */
			Alerts::raise( sprintf( __( 'It is not known whether the fiscal receipt was printed (%s). Check the fiscal device and confirm on the order.', 'bulcommerce' ), $details ), $order );
		}
		$order->save();
		return $outcome['result'];
	}

	/** Server mode: prepare, print through ErpNet.FP from the web server, record. */
	public function print_on_server( SaleOrder $order, string $kind, string $reason = 'refund' ): string {
		$this->server_call = true;
		try {
			$job = $this->prepare( $order, $kind, $reason );
		} finally {
			$this->server_call = false;
		}
		$client = $this->client ?? new ErpNetClient( CourierProfile::transport(), $job['server_url'] );
		return $this->record( $order, $job['usn'], $client->print( $job['printer'], 'reversal' === $kind ? 'reversalreceipt' : 'receipt', $job['request'] ) );
	}

	/** After checking the device: the uncertain receipt was (true) or was not (false) printed. */
	public function resolve_uncertain( SaleOrder $order, bool $printed, string $usn, string $receipt_number = '', string $fiscal_memory = '', string $receipt_datetime = '' ): void {
		$pending = self::pending( $order );
		if ( ! $pending || empty( $pending['uncertain'] ) || $pending['usn'] !== $usn ) {
			throw new CalculationException( __( 'This receipt is no longer waiting for a confirmation; reload the order.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		if ( ! $printed && '' !== (string) ( $pending['task'] ?? '' ) && 'server' === FiscalSettings::all()['mode'] ) {
			$client = $this->client ?? new ErpNetClient( CourierProfile::transport(), FiscalSettings::all()['server_url'] );
			if ( in_array( $client->task_status( (string) $pending['task'] ), array( 'enqueued', 'running' ), true ) ) {
				throw new CalculationException( __( 'The printer still has this receipt in its queue; it may print any moment. Wait and check again.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
		}
		if ( $printed ) {
			$datetime = self::receipt_datetime( $receipt_datetime );
			if ( '' === trim( $receipt_number ) || '' === trim( $fiscal_memory ) || null === $datetime ) {
				throw new CalculationException( __( 'Enter the receipt number, the fiscal memory number and the date and time printed on the receipt.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			$this->record(
				$order,
				$pending['usn'],
				array(
					'result'   => ErpNetClient::PRINTED,
					'receipt'  => array(
						'receipt_number'   => trim( $receipt_number ),
						'receipt_datetime' => $datetime,
						'fiscal_memory'    => trim( $fiscal_memory ),
						'amount'           => null,
					),
					'messages' => array( 'confirmed manually' ),
				)
			);
			return;
		}
		$order->delete_meta_data( self::PENDING_META );
		/* translators: %s: unique sale number */
		$order->add_order_note( sprintf( __( '[BulCommerce] Confirmed that the fiscal receipt with sale number %s was not printed.', 'bulcommerce' ), $pending['usn'] ) );
		$order->save();
	}

	/** "14.09.2026 13:55" or ISO "2026-09-14T13:55:18" as the device's date and time format. */
	private static function receipt_datetime( string $value ): ?string {
		$value = trim( $value );
		if ( preg_match( '/^(\d{1,2})\.(\d{1,2})\.(\d{4})\s+(\d{1,2}):(\d{2})(?::(\d{2}))?$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[1], (int) $m[3] ) ) {
			return sprintf( '%04d-%02d-%02dT%02d:%02d:%02d', $m[3], $m[2], $m[1], $m[4], $m[5], $m[6] ?? 0 );
		}
		if ( preg_match( '/^(\d{4})-(\d{2})-(\d{2})T(\d{2}):(\d{2}):(\d{2})$/', $value, $m ) && checkdate( (int) $m[2], (int) $m[3], (int) $m[1] ) ) {
			return $value;
		}
		return null;
	}

	/** @return array<int,array{name:string,quantity:string,rate_bp:int,gross_minor:int}> */
	private function lines( SaleOrder $order ): array {
		$input  = $order->document_lines();
		$totals = ( new TotalsCalculator() )->calculate( $input['lines'], $input['authoritative_vat'] );
		if ( Money::to_minor( (float) $order->get_total() ) !== $totals->gross_minor ) {
			throw new CalculationException( __( 'The order lines do not add up to the order total, so no fiscal receipt is printed.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return array_map(
			static fn( array $l ) => array(
				'name'        => (string) $l['name'],
				'quantity'    => (string) $l['quantity'],
				'rate_bp'     => (int) $l['rate_bp'],
				'gross_minor' => (int) $l['gross_minor'],
			),
			$totals->lines
		);
	}

	/**
	 * What refunds gave back, as receipt lines.
	 *
	 * @param SaleRefund[] $refunds
	 * @return array<int,array{name:string,quantity:string,rate_bp:int,gross_minor:int}>
	 */
	private function refund_lines( SaleOrder $order, array $refunds ): array {
		$out = array();
		foreach ( $refunds as $refund ) {
			$input  = $order->refund_lines( $refund, null );
			$totals = ( new TotalsCalculator() )->calculate( $input['lines'], $input['authoritative_vat'] );
			if ( Money::to_minor( abs( (float) $refund->get_amount() ) ) !== $totals->gross_minor ) {
				throw new CalculationException( __( 'The refund is not itemised (an amount without products), so its reversal cannot be built from it; print the reversal of the whole receipt with the fiscal device, or refund by items.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
			}
			foreach ( $totals->lines as $l ) {
				$out[] = array(
					'name'        => (string) $l['name'],
					'quantity'    => (string) $l['quantity'],
					'rate_bp'     => (int) $l['rate_bp'],
					'gross_minor' => (int) $l['gross_minor'],
				);
			}
		}
		return $out;
	}

	/**
	 * What is left of a receipt after its partial reversals, per tax group, as receipt lines.
	 *
	 * @return array<int,array{name:string,quantity:string,rate_bp:int,gross_minor:int}>
	 */
	/** @return array<int,int> rate in basis points => gross in minor units */
	private static function by_rate( array $lines ): array {
		$out = array();
		foreach ( $lines as $line ) {
			$out[ (int) $line['rate_bp'] ] = ( $out[ (int) $line['rate_bp'] ] ?? 0 ) + (int) $line['gross_minor'];
		}
		return $out;
	}

	private function remaining_lines( array $receipt, SaleOrder $order ): array {
		$left = array();
		foreach ( $this->lines( $order ) as $line ) {
			$left[ (int) $line['rate_bp'] ] = ( $left[ (int) $line['rate_bp'] ] ?? 0 ) + (int) $line['gross_minor'];
		}
		foreach ( self::partial_reversals( $order ) as $partial ) {
			// What was printed, as recorded then; a refund deleted since must not make the rest larger.
			$given = (array) ( $partial['by_rate'] ?? array() );
			if ( ! $given ) {
				$covered = array();
				foreach ( (array) ( $partial['refund_ids'] ?? array() ) as $refund_id ) {
					$refund = $order->refund( (int) $refund_id );
					if ( $refund ) {
						$covered[] = $refund;
					}
				}
				$given = self::by_rate( $this->refund_lines( $order, $covered ) );
			}
			foreach ( $given as $bp => $gross ) {
				$left[ (int) $bp ] = ( $left[ (int) $bp ] ?? 0 ) - (int) $gross;
			}
		}
		$out = array();
		foreach ( $left as $bp => $gross ) {
			if ( $gross > 0 ) {
				$out[] = array(
					'name'        => __( 'Rest of the receipt', 'bulcommerce' ),
					'quantity'    => '1',
					'rate_bp'     => $bp,
					'gross_minor' => $gross,
				);
			}
		}
		return $out;
	}

	/** Next number of a unique-sale-number sequence, safe under concurrent requests. */
	/**
	 * Hand a sale number back, but only while it is still the last one taken: another receipt that has
	 * since taken one owns the series, and winding it back would hand out a number twice.
	 */
	public static function return_sequence( string $key, int $number ): void {
		global $wpdb;
		if ( '' === $key || $number < 1 ) {
			return;
		}
		$table  = Schema::sequences_table();
		$series = substr( 'usn:' . $key, 0, 32 );
		$wpdb->query( $wpdb->prepare( "UPDATE {$table} SET next_number = %d WHERE series = %s AND next_number = %d", $number, $series, $number + 1 ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
	}

	public static function next_sequence( string $key ): int {
		global $wpdb;
		$table  = Schema::sequences_table();
		$series = substr( 'usn:' . $key, 0, 32 );
		// The row is created outside the transaction, so concurrent callers only wait on the row lock.
		if ( false === $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$table} (series, next_number) VALUES (%s, 1)", $series ) ) ) { // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
			throw new CalculationException( 'The sale number sequence could not be read: ' . $wpdb->last_error ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$wpdb->query( 'START TRANSACTION' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
		$next = $wpdb->get_var( $wpdb->prepare( "SELECT next_number FROM {$table} WHERE series = %s FOR UPDATE", $series ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
		$ok   = null !== $next && false !== $wpdb->query( $wpdb->prepare( "UPDATE {$table} SET next_number = next_number + 1 WHERE series = %s", $series ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables; values are prepared.
		$wpdb->query( $ok ? 'COMMIT' : 'ROLLBACK' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- the plugin's own tables.
		if ( ! $ok ) {
			throw new CalculationException( 'The sale number sequence could not be updated; please try again.' . ( $wpdb->last_error ? ' ' . $wpdb->last_error : '' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		$next = (int) $next;
		if ( $next < 1 || $next > 9999999 ) {
			throw new CalculationException( __( 'The unique sale number sequence is exhausted for this device and point of sale; set another point-of-sale code.', 'bulcommerce' ) ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- exception messages are escaped where they are displayed.
		}
		return $next;
	}
}
