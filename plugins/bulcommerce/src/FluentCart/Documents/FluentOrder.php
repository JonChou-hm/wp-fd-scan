<?php
/**
 * A FluentCart order, as the document layer sees it.
 *
 * The other half of SaleOrder: everything an invoice, a credit note, the Н-18 requisites and the audit
 * file need from an order, answered out of FluentCart's own tables. Nothing above this file knows that
 * FluentCart keeps its money in whole cents, its buyer on an address row and its notes in an activity
 * log, which is the point of the interface.
 *
 * @package BulCommerce
 */

namespace BulCommerce\FluentCart\Documents;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Company\EikValidator;
use BulCommerce\Documents\Document;
use BulCommerce\Orders\SaleOrder;
use BulCommerce\Orders\SaleRefund;
use BulCommerce\Store;
use BulCommerce\Vat\CurrencyConversion;
use BulCommerce\Vat\EuVatRegime;
use BulCommerce\Vat\Money;

final class FluentOrder implements SaleOrder {

	/** What this plugin writes on an order of its own: the same keys as on a WooCommerce order. */
	private const REGIME_META = EuVatRegime::META;

	private object $order;
	private FluentLines $lines;

	/** @var array<string,mixed>|null the regime read off the order, worked out once */
	private ?array $regime = null;

	/** @var array<string,mixed> meta values already in hand, by key; null means "there is none" */
	private array $meta_known = array();

	/** Whether the lines' products have been fetched for the one place that needs them. */
	private bool $products_loaded = false;

	/** @param object $order a FluentCart order */
	public function __construct( $order, ?FluentLines $lines = null ) {
		$this->order = $order;
		$this->lines = $lines ?? new FluentLines();
	}

	/** The order of this id, with everything a document reads from it loaded in one go. */
	public static function find( int $order_id ): ?self {
		if ( $order_id < 1 || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return null;
		}
		$order = \FluentCart\App\Models\Order::query()
			->with( array( 'order_items', 'orderTaxRates', 'billing_address', 'shipping_address', 'customer' ) )
			->find( $order_id );
		return $order ? new self( $order ) : null;
	}

	public function native() {
		return $this->order;
	}

	public function shop(): string {
		return Store::FLUENT;
	}

	public function get_id(): int {
		return (int) $this->order->id;
	}

	/** FluentCart's own number for the order, which is what the merchant and the buyer call it. */
	public function get_order_number(): string {
		$number = trim( (string) ( $this->order->invoice_no ?? '' ) );
		return '' !== $number ? $number : (string) $this->get_id();
	}

	public function get_currency(): string {
		return strtoupper( (string) ( $this->order->currency ?? '' ) );
	}

	public function get_total(): float {
		return $this->minor( $this->order->total_amount ?? 0 ) / 100;
	}

	public function get_total_refunded(): float {
		return abs( $this->minor( $this->order->total_refund ?? 0 ) ) / 100;
	}

	public function get_payment_method(): string {
		return (string) ( $this->order->payment_method ?? '' );
	}

	public function get_payment_method_title(): string {
		$title = trim( (string) ( $this->order->payment_method_title ?? '' ) );
		return '' !== $title ? $title : $this->get_payment_method();
	}

	/** The payment's id at the gateway, from the charge FluentCart recorded for this order. */
	public function get_transaction_id(): string {
		$charge = method_exists( $this->order, 'getLatestTransaction' ) ? $this->order->getLatestTransaction() : null;
		return $charge ? trim( (string) ( $charge->vendor_charge_id ?? '' ) ) : '';
	}

	public function payment_kind(): string {
		return \BulCommerce\FluentCart\Payments::kind( $this->get_payment_method() );
	}

	public function created_date(): string {
		return self::shop_day( $this->order->created_at ?? '' );
	}

	/** FluentCart keeps its timestamps in UTC, so the moment is read as such. */
	public function created_at(): int {
		$value = $this->order->created_at ?? '';
		if ( $value instanceof \DateTimeInterface ) {
			return $value->getTimestamp();
		}
		$time = strtotime( trim( (string) $value ) . ' UTC' );
		return false === $time ? 0 : $time;
	}

	/**
	 * The day the money arrived.
	 *
	 * FluentCart does not keep a "paid on" column, so it is the day of the charge it recorded; an order
	 * marked paid without one (cash on delivery, a payment entered by hand) falls back to the day it was
	 * completed, and an unpaid order has no such day at all.
	 */
	public function paid_date(): string {
		if ( ! $this->is_paid() ) {
			return '';
		}
		$charge = method_exists( $this->order, 'getLatestTransaction' ) ? $this->order->getLatestTransaction() : null;
		$day    = $charge ? self::shop_day( $charge->created_at ?? '' ) : '';
		return '' !== $day ? $day : $this->completed_date();
	}

	public function completed_date(): string {
		$day = self::shop_day( $this->order->completed_at ?? '' );
		// An order that stands completed without the day it was completed on (imported, or created
		// completed) is dated by the day it was placed, not by today: a document for a sale of March
		// issued in April is dated April, and the month it belongs to is the one that has to carry it.
		return '' !== $day || ! $this->has_status( 'completed' ) ? $day : self::shop_day( $this->order->created_at ?? '' );
	}

	public function status(): string {
		return (string) ( $this->order->status ?? '' );
	}

	/**
	 * @param string|string[] $status
	 *
	 * The words a caller asks with are WooCommerce's, because that is where every caller of this was
	 * written; FluentCart's own spellings answer to them, and a payment state is answered from the
	 * payment, since FluentCart keeps the two apart.
	 */
	public function has_status( $status ): bool {
		$wanted = array_map( 'strval', (array) $status );
		$status = $this->status();
		$paid   = (string) ( $this->order->payment_status ?? '' );
		foreach ( $wanted as $want ) {
			// A caller may ask with WooCommerce's prefixed spelling; the prefix is cut off whole, never
			// character by character, which would make "completed" into "ompleted".
			$want = str_starts_with( $want, 'wc-' ) ? substr( $want, 3 ) : $want;
			$same = match ( $want ) {
				'cancelled', 'canceled' => in_array( $status, array( 'canceled', 'cancelled' ), true ),
				'refunded'              => 'refunded' === $paid,
				'failed'                => 'failed' === $status || 'failed' === $paid,
				'on-hold'               => 'on-hold' === $status,
				default                 => $want === $status,
			};
			if ( $same ) {
				return true;
			}
		}
		return false;
	}

	/** Whether the order is paid for, in FluentCart's own terms. */
	public function is_paid(): bool {
		return in_array( (string) ( $this->order->payment_status ?? '' ), array( 'paid', 'partially_refunded', 'refunded' ), true );
	}

	/**
	 * A meta value, or '' when there is none.
	 *
	 * FluentCart answers false for a key it does not have and WooCommerce answers '', and everything
	 * above this reads orders the WooCommerce way, so '' it is.
	 *
	 * @return mixed
	 */
	public function get_meta( string $key ) {
		$value = array_key_exists( $key, $this->meta_known ) ? $this->meta_known[ $key ] : $this->order->getMeta( $key, null );
		return null === $value || false === $value ? '' : $value;
	}

	public function meta_exists( string $key ): bool {
		return null !== ( array_key_exists( $key, $this->meta_known ) ? $this->meta_known[ $key ] : $this->order->getMeta( $key, null ) );
	}

	public function update_meta_data( string $key, $value ): void {
		$this->order->updateMeta( $key, $value );
		$this->meta_known[ $key ] = $value;
	}

	public function delete_meta_data( string $key ): void {
		$this->order->deleteMeta( $key );
		$this->meta_known[ $key ] = null;
	}

	/**
	 * Meta values this order already has in hand.
	 *
	 * FluentCart answers getMeta() with a query of its own every single time, so a screen that reads
	 * three keys off three hundred orders asks the database nine hundred questions. A screen that has
	 * read them all in one query hands them over here instead, naming every key it asked about - a key
	 * whose value is null is "this order has none", which is an answer too, and a key not named is
	 * still read from the order the ordinary way.
	 *
	 * @param array<string,mixed> $values
	 */
	public function prime_meta( array $values ): void {
		foreach ( $values as $key => $value ) {
			$this->meta_known[ (string) $key ] = $value;
		}
	}

	/**
	 * Read these meta keys for all these orders in one query and hand each order its own.
	 *
	 * A screen that lists orders and reads a few keys off each is otherwise one query per order per
	 * key. Afterwards every one of those keys is answered from the order itself, and a key that no
	 * order has is answered as "none" rather than asked about again.
	 *
	 * @param self[]   $orders
	 * @param string[] $keys
	 */
	public static function prime_many( array $orders, array $keys ): void {
		$keys = array_values( array_unique( array_map( 'strval', $keys ) ) );
		$ids  = array();
		foreach ( $orders as $order ) {
			if ( $order instanceof self && $order->get_id() > 0 ) {
				$ids[ $order->get_id() ] = $order;
			}
		}
		if ( ! $ids || ! $keys || ! class_exists( '\FluentCart\App\Models\OrderMeta' ) ) {
			return;
		}
		$values = array();
		foreach ( array_keys( $ids ) as $id ) {
			$values[ $id ] = array_fill_keys( $keys, null );
		}
		$rows = \FluentCart\App\Models\OrderMeta::query()
			->whereIn( 'order_id', array_map( 'intval', array_keys( $ids ) ) )
			->whereIn( 'meta_key', $keys )
			->get();
		foreach ( $rows as $row ) {
			$id  = (int) ( $row->order_id ?? 0 );
			$key = (string) ( $row->meta_key ?? '' );
			if ( isset( $values[ $id ] ) && array_key_exists( $key, $values[ $id ] ) ) {
				$values[ $id ][ $key ] = $row->meta_value;
			}
		}
		foreach ( $ids as $id => $order ) {
			$order->prime_meta( $values[ $id ] );
		}
	}

	/** FluentCart writes a meta value as it is given, so there is nothing left to flush. */
	public function save(): void {
	}

	public function add_order_note( string $note ): void {
		if ( method_exists( $this->order, 'addLog' ) ) {
			$this->order->addLog( 'BulCommerce', $note );
		}
	}

	/** FluentCart's own customer portal, where this order is one of the buyer's own. */
	public function account_url(): string {
		if ( ! class_exists( '\FluentCart\App\Services\TemplateService' ) ) {
			return '';
		}
		return (string) \FluentCart\App\Services\TemplateService::getCustomerProfileUrl( 'orders' );
	}

	public function edit_url(): string {
		return method_exists( $this->order, 'getViewUrl' ) ? (string) $this->order->getViewUrl( 'admin' ) : '';
	}

	/**
	 * The money has arrived.
	 *
	 * FluentCart completes an order through its own status helper, which writes the transaction, counts
	 * what has been paid, moves the order on and tells everything that listens. Doing less than that by
	 * hand would leave the shop's own screens and e-mails behind.
	 */
	public function payment_complete( string $transaction_id = '' ): void {
		$charge = $this->charge( $transaction_id );
		if ( $charge ) {
			$charge->status = 'succeeded';
			if ( '' !== $transaction_id ) {
				$charge->vendor_charge_id = $transaction_id;
			}
			$charge->save();
		}
		if ( ! class_exists( '\FluentCart\App\Helpers\StatusHelper' ) ) {
			return;
		}
		$helper = ( new \FluentCart\App\Helpers\StatusHelper() )->setOrder( $this->order );
		$helper->updateTotalPaid( (int) round( $this->get_total() * 100 ) );
		$helper->changeOrderStatus( 'processing', 'paid', $this->get_payment_method_title(), $this->get_payment_method() );
	}

	/**
	 * The charge this payment belongs to, made if the order has none.
	 *
	 * FluentCart counts what an order has been paid from its transactions, so a payment with no
	 * transaction behind it is money the shop does not see. An order placed through the checkout
	 * always has one; an order the merchant made by hand and then took a card payment for does not,
	 * and that is what this is for.
	 *
	 * @return object|null
	 */
	private function charge( string $transaction_id ) {
		$charge = method_exists( $this->order, 'getLatestTransaction' ) ? $this->order->getLatestTransaction() : null;
		if ( $charge || ! class_exists( '\FluentCart\App\Models\OrderTransaction' ) ) {
			return $charge;
		}
		return \FluentCart\App\Models\OrderTransaction::query()->create(
			array(
				'order_id'         => $this->get_id(),
				'order_type'       => (string) ( $this->order->type ?? 'payment' ),
				'transaction_type' => 'charge',
				'payment_method'   => $this->get_payment_method(),
				'payment_mode'     => 'live',
				'status'           => 'succeeded',
				'currency'         => $this->get_currency(),
				'total'            => (int) round( $this->get_total() * 100 ),
				'vendor_charge_id' => $transaction_id,
				'uuid'             => wp_generate_uuid4(),
			)
		);
	}

	public function mark_failed( string $note ): void {
		$this->add_order_note( $note );
		if ( ! class_exists( '\FluentCart\App\Helpers\StatusHelper' ) ) {
			return;
		}
		( new \FluentCart\App\Helpers\StatusHelper() )->setOrder( $this->order )
			->changeOrderStatus( 'failed', 'failed', $this->get_payment_method_title(), $this->get_payment_method() );
	}

	/** Where the buyer goes to pay for this order, now or on a second attempt. */
	public function pay_url(): string {
		$url = class_exists( '\FluentCart\App\Services\Payments\PaymentHelper' )
			? (string) \FluentCart\App\Services\Payments\PaymentHelper::getCustomPaymentLink( (string) ( $this->order->uuid ?? '' ) )
			: '';
		return '' !== $url ? self::whole( $url ) : $this->received_url();
	}

	public function received_url(): string {
		return method_exists( $this->order, 'getViewUrl' ) ? self::whole( (string) $this->order->getViewUrl() ) : '';
	}

	/**
	 * An address a bank can be given.
	 *
	 * FluentCart answers some of these with a path from the site root, which is enough for a link on
	 * the page but not for a gateway that has to send the buyer back from its own site.
	 */
	private static function whole( string $url ): string {
		$url = trim( $url );
		if ( '' === $url || str_starts_with( $url, 'http://' ) || str_starts_with( $url, 'https://' ) ) {
			return $url;
		}
		return home_url( '/' !== substr( $url, 0, 1 ) ? '/' . $url : $url );
	}

	/** FluentCart signs its own links with the order's uuid. */
	public function key(): string {
		return (string) ( $this->order->uuid ?? '' );
	}

	/**
	 * FluentCart keeps a customer record for a guest as well, with no WordPress user behind it, so
	 * this is the user on that record and 0 when there is none.
	 */
	public function user_id(): int {
		return (int) ( $this->order->customer->user_id ?? 0 );
	}

	/**
	 * Orders completed within these days, by id.
	 *
	 * FluentCart keeps its timestamps in UTC and the days asked for here are the shop's own, so the
	 * bounds are converted rather than compared as text: a sale at half past midnight belongs to the
	 * day the shop had, not to the day Greenwich had.
	 *
	 * @return int[]
	 */
	public static function completed_between( string $from, string $to ): array {
		if ( ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		// The day it was completed, and the day it was placed where there is no other. FluentCart writes
		// completed_at when an order moves to completed, so an order that was never moved - one imported,
		// or created completed from the start - has none, and asked for by that column alone it is a sale
		// nobody ever hears about again: not in the audit file's list of completed orders, so never even
		// reported as a sale without a document. FluentCart's own reports read the two the same way.
		$rows = \FluentCart\App\Models\Order::query()
			->where( 'status', 'completed' )
			->whereRaw(
				'COALESCE(completed_at, created_at) BETWEEN ? AND ?',
				array( self::utc_start( $from ), self::utc_end( $to ) )
			)
			->pluck( 'id' );
		return array_map( 'intval', (array) ( is_array( $rows ) ? $rows : $rows->toArray() ) );
	}

	/**
	 * Orders paid within these days that are still being processed, by id.
	 *
	 * FluentCart has no "paid on" column, so the day the money arrived is the day of the charge it
	 * recorded, which is what its own reports count by too.
	 *
	 * @return int[]
	 */
	public static function paid_processing_between( string $from, string $to ): array {
		if ( ! class_exists( '\FluentCart\App\Models\OrderTransaction' ) || ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		$charges = \FluentCart\App\Models\OrderTransaction::query()
			->where( 'transaction_type', 'charge' )
			->where( 'status', 'succeeded' )
			->whereBetween( 'created_at', array( self::utc_start( $from ), self::utc_end( $to ) ) )
			->pluck( 'order_id' );
		$ids = array_values( array_unique( array_map( 'intval', (array) ( is_array( $charges ) ? $charges : $charges->toArray() ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$rows = \FluentCart\App\Models\Order::query()
			->whereIn( 'id', $ids )
			->where( 'status', 'processing' )
			->pluck( 'id' );
		return array_map( 'intval', (array) ( is_array( $rows ) ? $rows : $rows->toArray() ) );
	}

	/**
	 * Orders of this payment method, placed after a moment and still not paid for, oldest first.
	 *
	 * @return self[]
	 */
	public static function unpaid_since( string $payment_method, int $since, int $limit ): array {
		if ( ! class_exists( '\FluentCart\App\Models\Order' ) ) {
			return array();
		}
		$rows = \FluentCart\App\Models\Order::query()
			->where( 'payment_method', $payment_method )
			->whereIn( 'payment_status', array( 'pending', 'failed' ) )
			->where( 'created_at', '>', gmdate( 'Y-m-d H:i:s', $since ) )
			->orderBy( 'id', 'ASC' )
			->limit( $limit )
			->get();
		$out = array();
		foreach ( $rows as $row ) {
			$out[] = new self( $row );
		}
		return $out;
	}

	/**
	 * The newest order carrying this meta value, or null.
	 *
	 * @see \BulCommerce\Orders\WooOrder::find_by_meta()
	 */
	public static function find_by_meta( string $key, string $value ): ?self {
		if ( '' === $value || ! class_exists( '\FluentCart\App\Models\OrderMeta' ) ) {
			return null;
		}
		$row = \FluentCart\App\Models\OrderMeta::query()
			->where( 'meta_key', $key )
			->where( 'meta_value', $value )
			->orderBy( 'order_id', 'DESC' )
			->first();
		return $row ? self::find( (int) $row->order_id ) : null;
	}

	/**
	 * Every refund made within these days, with the order it belongs to.
	 *
	 * @return array<int,array{order:SaleOrder,refund:SaleRefund}> oldest first
	 */
	public static function refunds_between( string $from, string $to ): array {
		if ( ! class_exists( '\FluentCart\App\Models\OrderTransaction' ) ) {
			return array();
		}
		$rows = \FluentCart\App\Models\OrderTransaction::query()
			->where( 'transaction_type', 'refund' )
			->whereBetween( 'created_at', array( self::utc_start( $from ), self::utc_end( $to ) ) )
			->orderBy( 'id', 'ASC' )
			->get();
		$orders = array();
		$out    = array();
		foreach ( $rows as $row ) {
			if ( in_array( (string) ( $row->status ?? '' ), array( 'failed', 'pending' ), true ) ) {
				continue; // a refund that failed at the gateway gave nothing back
			}
			$order_id = (int) ( $row->order_id ?? 0 );
			if ( ! array_key_exists( $order_id, $orders ) ) {
				$orders[ $order_id ] = self::find( $order_id );
			}
			if ( null === $orders[ $order_id ] ) {
				continue;
			}
			$out[] = array(
				'order'  => $orders[ $order_id ],
				'refund' => new FluentRefund( $row ),
			);
		}
		return $out;
	}

	/** The first instant of a shop day, as UTC text. */
	public static function utc_start( string $day ): string {
		return self::utc( $day . ' 00:00:00' );
	}

	/** The last instant of a shop day, as UTC text. */
	public static function utc_end( string $day ): string {
		return self::utc( $day . ' 23:59:59' );
	}

	private static function utc( string $local ): string {
		$time = function_exists( 'wp_timezone' ) ? new \DateTimeImmutable( $local, wp_timezone() ) : new \DateTimeImmutable( $local );
		return $time->setTimezone( new \DateTimeZone( 'UTC' ) )->format( 'Y-m-d H:i:s' );
	}

	/**
	 * What the order holds, as a buyer would read it.
	 *
	 * The picture is the product's own, which FluentCart keeps as a URL on the product rather than as a
	 * WordPress attachment of the line, so there is nothing to size here: it is handed over as it is.
	 */
	public function items(): array {
		$this->load_products();
		$out = array();
		// Iterated, not cast: FluentCart answers a relation with a collection.
		foreach ( $this->order->order_items ?? array() as $item ) {
			if ( ! is_object( $item ) ) {
				continue;
			}
			$name = trim( (string) ( $item->title ?? '' ) ) ?: trim( (string) ( $item->post_title ?? '' ) );
			if ( '' === $name ) {
				continue;
			}
			$product = $item->product ?? null;
			$out[]   = array(
				'name'     => $name,
				'quantity' => (string) ( $item->quantity ?? 1 ),
				'image'    => is_object( $product ) ? (string) ( $product->thumbnail ?? '' ) : '',
			);
		}
		return $out;
	}

	/**
	 * The products of the lines, in three queries rather than two per line.
	 *
	 * Only items() wants them - for the picture of each line - so they are not loaded with the order
	 * itself, where every other reader would pay for them. An older FluentCart that does not know the
	 * relation is left to answer line by line rather than being made to fail over a thumbnail.
	 */
	private function load_products(): void {
		if ( $this->products_loaded || ! method_exists( $this->order, 'load' ) ) {
			return;
		}
		$this->products_loaded = true;
		try {
			$this->order->load( array( 'order_items.product.detail' ) );
		} catch ( \Throwable $e ) {
			return;
		}
	}

	public function document_lines(): array {
		return $this->lines->for_order( $this->order );
	}

	public function refund_lines( SaleRefund $refund, ?Document $original ): array {
		if ( ! $refund instanceof FluentRefund ) {
			return array(
				'lines'             => array(),
				'authoritative_vat' => null,
			);
		}
		return $this->lines->for_refund( $this->order, $refund, $original );
	}

	/** @return SaleRefund[] */
	public function refunds(): array {
		$out = array();
		foreach ( $this->refund_rows() as $row ) {
			$out[] = new FluentRefund( $row );
		}
		return $out;
	}

	public function refund( int $refund_id ): ?SaleRefund {
		foreach ( $this->refund_rows() as $row ) {
			if ( (int) $row->id === $refund_id ) {
				return new FluentRefund( $row );
			}
		}
		return null;
	}

	/**
	 * Whether the buyer asked for an invoice, and for whom.
	 *
	 * This plugin's own fields come first, because that is where the buyer says "an invoice, to this
	 * company". A shop that collects the company in FluentCart's own B2B fields instead is read from
	 * there: a company name with a registration number is a company that is owed an invoice, and
	 * refusing to see it would leave the merchant typing it twice.
	 */
	public function buyer(): BuyerDetails {
		$ours = BuyerDetails::from_order( $this );
		if ( $ours->wants_invoice || '' !== $ours->company_name || '' !== $ours->eik ) {
			return $ours;
		}
		$billing = $this->address( 'billing' );
		// FluentCart keeps a buyer's company details in one of two places depending on how the order was
		// taken: on the billing address, or in the business details of its own tax step - which is where
		// the VAT number it confirmed is. Both are read, the address first, because the merchant can
		// correct that one on the order.
		$firm    = method_exists( $this->order, 'getBusinessInfo' ) ? (array) $this->order->getBusinessInfo() : array();
		$company = trim( (string) ( $billing->company_name ?? '' ) );
		$company = '' !== $company ? $company : trim( (string) ( $firm['company_name'] ?? '' ) );
		$eik     = EikValidator::normalize( trim( (string) ( $billing->legal_registration_id ?? '' ) ) );
		$eik     = '' !== $eik ? $eik : EikValidator::normalize( trim( (string) ( $firm['legal_registration_id'] ?? '' ) ) );
		// The same number the VAT regime of this order was decided for, read the same way round.
		$vat     = FluentRegime::vat_number( $this->order );
		if ( '' === $company || ( '' === $eik && null === $vat ) ) {
			return $ours;
		}
		return new BuyerDetails(
			true,
			$company,
			'' !== $eik ? $eik : ( $vat && 'BG' === $vat->country ? $vat->number : '' ),
			$vat ? (string) $vat : '',
			'',
			$this->buyer_address()['address'],
			null
		);
	}

	public function buyer_address(): array {
		$billing  = $this->address( 'billing' );
		$country  = strtoupper( trim( (string) ( $billing->country ?? '' ) ) );
		$customer = $this->order->customer ?? null;
		$name     = trim( (string) ( $billing->name ?? '' ) );
		if ( '' === $name && $customer ) {
			$name = trim( (string) ( $customer->first_name ?? '' ) . ' ' . (string) ( $customer->last_name ?? '' ) );
		}
		$address = array_filter(
			array(
				trim( (string) ( $billing->address_1 ?? '' ) ),
				trim( (string) ( $billing->address_2 ?? '' ) ),
				trim( trim( (string) ( $billing->postcode ?? '' ) ) . ' ' . trim( (string) ( $billing->city ?? '' ) ) ),
				'BG' !== $country && '' !== $country ? $country : '',
			)
		);
		return array(
			'name'    => $name,
			'address' => implode( ', ', $address ),
			'city'    => trim( (string) ( $billing->city ?? '' ) ),
			'country' => '' !== $country ? $country : 'BG',
			'email'   => trim( (string) ( $customer->email ?? ( $billing->email ?? '' ) ) ),
			'phone'   => trim( (string) ( $billing->phone ?? '' ) ),
		);
	}

	/**
	 * The EU VAT regime of this order.
	 *
	 * A regime written on the order outranks everything, as it does on the WooCommerce side, where the
	 * merchant can set it by hand. Otherwise it is read off what FluentCart recorded: the buyer's VAT
	 * number, that FluentCart confirmed it, and where the order goes.
	 */
	public function vat_regime(): array {
		$stored = $this->get_meta( self::REGIME_META );
		if ( is_array( $stored ) && $stored ) {
			return $stored;
		}
		return $this->regime ??= FluentRegime::of( $this->order );
	}

	public function line_regime( array $line, array $regime ): string {
		return FluentRegime::line( $this->order, $line, $regime );
	}

	/**
	 * The coupon discount on a line, without VAT.
	 *
	 * FluentCart records per line what the discount took off it, so this is that amount scaled to the
	 * units the document carries and then to net, exactly as the WooCommerce side does it.
	 */
	public function line_discount_net_minor( array $line, ?CurrencyConversion $fx ): int {
		$net   = (int) ( $line['net_minor'] ?? 0 );
		$gross = (int) ( $line['gross_minor'] ?? 0 );
		$ref   = (string) ( $line['ref'] ?? '' );
		if ( 'product' !== ( $line['kind'] ?? '' ) || '' === $ref || $gross <= 0 || $net <= 0 ) {
			return 0;
		}
		$item = null;
		foreach ( $this->order->order_items ?? array() as $row ) {
			if ( (string) $row->id === $ref ) {
				$item = $row;
				break;
			}
		}
		$units = $item ? (int) $item->quantity : 0;
		if ( null === $item || $units <= 0 ) {
			return 0;
		}
		$discount = $this->minor( $item->discount_total ?? 0 );
		if ( $fx ) {
			$discount = $fx->to_eur( $discount ); // the document line is in euro
		}
		if ( $discount <= 0 ) {
			return 0;
		}
		$share = min( 1.0, (float) ( $line['quantity'] ?? 0 ) / $units );
		return Money::div_round( (int) round( $discount * $share ) * $net, $gross );
	}

	/** FluentCart has digital products of its own, but no place-of-supply decision this plugin can read yet. */
	public function digital_place_note(): string {
		return '';
	}

	/** FluentCart records on every order how its prices were put together, so nothing has to be guessed. */
	public function pricing_mode_recorded(): bool {
		return true;
	}

	/**
	 * The refund transactions of this order, newest id last.
	 *
	 * @return array<int,object>
	 */
	private function refund_rows(): array {
		if ( ! class_exists( '\FluentCart\App\Models\OrderTransaction' ) ) {
			return array();
		}
		$rows = \FluentCart\App\Models\OrderTransaction::query()
			->where( 'order_id', $this->get_id() )
			->where( 'transaction_type', 'refund' )
			->orderBy( 'id', 'ASC' )
			->get();
		$out = array();
		foreach ( $rows as $row ) {
			// A refund that failed at the gateway gave nothing back and corrects nothing.
			if ( in_array( (string) ( $row->status ?? '' ), array( 'failed', 'pending' ), true ) ) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * One of the order's addresses.
	 *
	 * @return object
	 */
	private function address( string $type ) {
		$address = 'billing' === $type ? ( $this->order->billing_address ?? null ) : ( $this->order->shipping_address ?? null );
		if ( ! $address ) {
			$address = 'billing' === $type ? ( $this->order->shipping_address ?? null ) : ( $this->order->billing_address ?? null );
		}
		return $address ?? new \stdClass();
	}

	/** FluentCart keeps money in whole cents; a stray decimal string is rounded the same way. */
	private function minor( $amount ): int {
		return is_int( $amount ) ? $amount : (int) round( (float) $amount );
	}

	/**
	 * The Y-m-d of a FluentCart timestamp, in the shop's own time.
	 *
	 * FluentCart keeps its timestamps in UTC and hands them over either as that text or as a date
	 * object, depending on the column, so both are read and both are turned into the shop's own day -
	 * which is the day that belongs on a document.
	 *
	 * @param mixed $value
	 */
	public static function shop_day( $value ): string {
		if ( $value instanceof \DateTimeInterface ) {
			return (string) wp_date( 'Y-m-d', $value->getTimestamp() );
		}
		$value = trim( (string) $value );
		if ( '' === $value || '0000-00-00 00:00:00' === $value ) {
			return '';
		}
		$time = strtotime( $value . ' UTC' );
		return false === $time ? '' : (string) wp_date( 'Y-m-d', $time );
	}
}
