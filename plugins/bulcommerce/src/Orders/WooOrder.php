<?php
/**
 * A WooCommerce order, as the document layer sees it.
 *
 * Almost every method here is one line, because WooCommerce answers these questions itself; the
 * wrapper exists so the document engine can be given an order without being given WooCommerce. The
 * few methods with a body in them are the ones where the answer was already written somewhere else
 * for WooCommerce orders and is simply pointed at: the lines, the buyer, the EU regime.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Orders;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Documents\Document;
use BulCommerce\Documents\OrderLines;
use BulCommerce\Nra\LineDiscount;
use BulCommerce\Store;
use BulCommerce\Vat\CurrencyConversion;
use BulCommerce\Vat\DigitalServices;
use BulCommerce\Vat\EuVatRegime;

final class WooOrder implements SaleOrder {

	private \WC_Order $order;
	private OrderLines $lines;

	public function __construct( \WC_Order $order, ?OrderLines $lines = null ) {
		$this->order = $order;
		$this->lines = $lines ?? new OrderLines();
	}

	/** The order this wraps, for code that is WooCommerce's own. */
	public function order(): \WC_Order {
		return $this->order;
	}

	public function native() {
		return $this->order;
	}

	public function shop(): string {
		return Store::WOO;
	}

	public function get_id(): int {
		return $this->order->get_id();
	}

	public function get_order_number(): string {
		return (string) $this->order->get_order_number();
	}

	public function get_currency(): string {
		return (string) $this->order->get_currency();
	}

	public function get_total(): float {
		return (float) $this->order->get_total();
	}

	public function get_total_refunded(): float {
		return (float) $this->order->get_total_refunded();
	}

	public function get_payment_method(): string {
		return (string) $this->order->get_payment_method();
	}

	public function get_payment_method_title(): string {
		return (string) $this->order->get_payment_method_title();
	}

	public function get_transaction_id(): string {
		return (string) $this->order->get_transaction_id();
	}

	/** WooCommerce's own gateways, as the fiscal side of the plugin has always classified them. */
	public function payment_kind(): string {
		return match ( $this->get_payment_method() ) {
			'cod'    => 'cash_on_delivery',
			'bacs'   => 'bank_transfer',
			'cheque' => 'other',
			''       => 'none',
			default  => 'card_or_online',
		};
	}

	public function created_date(): string {
		$date = $this->order->get_date_created();
		return $date ? $date->date( 'Y-m-d' ) : '';
	}

	public function created_at(): int {
		$date = $this->order->get_date_created();
		return $date ? (int) $date->getTimestamp() : 0;
	}

	public function paid_date(): string {
		$date = $this->order->get_date_paid();
		return $date ? $date->date( 'Y-m-d' ) : '';
	}

	public function completed_date(): string {
		$date = $this->order->get_date_completed();
		return $date ? $date->date( 'Y-m-d' ) : '';
	}

	public function status(): string {
		return (string) $this->order->get_status();
	}

	/** @param string|string[] $status */
	public function has_status( $status ): bool {
		return (bool) $this->order->has_status( $status );
	}

	public function get_meta( string $key ) {
		return $this->order->get_meta( $key );
	}

	public function meta_exists( string $key ): bool {
		return (bool) $this->order->meta_exists( $key );
	}

	public function update_meta_data( string $key, $value ): void {
		$this->order->update_meta_data( $key, $value );
	}

	public function delete_meta_data( string $key ): void {
		$this->order->delete_meta_data( $key );
	}

	public function save(): void {
		$this->order->save();
	}

	public function add_order_note( string $note ): void {
		$this->order->add_order_note( $note );
	}

	public function account_url(): string {
		return function_exists( 'wc_get_page_permalink' ) ? (string) wc_get_page_permalink( 'myaccount' ) : '';
	}

	public function edit_url(): string {
		return (string) $this->order->get_edit_order_url();
	}

	public function is_paid(): bool {
		return (bool) $this->order->is_paid();
	}

	public function payment_complete( string $transaction_id = '' ): void {
		$this->order->payment_complete( $transaction_id );
	}

	public function mark_failed( string $note ): void {
		$this->order->update_status( 'failed', $note );
	}

	public function pay_url(): string {
		return (string) $this->order->get_checkout_payment_url( false );
	}

	public function received_url(): string {
		return (string) $this->order->get_checkout_order_received_url();
	}

	public function key(): string {
		return (string) $this->order->get_order_key();
	}

	public function user_id(): int {
		return (int) $this->order->get_user_id();
	}

	/**
	 * Orders completed within these days, by id.
	 *
	 * @return int[]
	 */
	public static function completed_between( string $from, string $to ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		return array_map(
			'intval',
			(array) wc_get_orders(
				array(
					'type'           => 'shop_order',
					'status'         => 'completed',
					'date_completed' => $from . '...' . $to,
					'limit'          => -1,
					'return'         => 'ids',
				)
			)
		);
	}

	/**
	 * Orders paid within these days that are still being processed, by id.
	 *
	 * @return int[]
	 */
	public static function paid_processing_between( string $from, string $to ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		return array_map(
			'intval',
			(array) wc_get_orders(
				array(
					'type'      => 'shop_order',
					'status'    => 'processing',
					'date_paid' => $from . '...' . $to,
					'limit'     => -1,
					'return'    => 'ids',
				)
			)
		);
	}

	/**
	 * Orders of this payment method, placed after a moment and still not paid for, oldest first.
	 *
	 * What a gateway's own reconcile works through: a payment whose answer never came back by the
	 * buyer's browser is asked about at the bank instead.
	 *
	 * @return SaleOrder[]
	 */
	public static function unpaid_since( string $payment_method, int $since, int $limit ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$orders = wc_get_orders(
			array(
				'limit'          => $limit,
				'orderby'        => 'date',
				'order'          => 'ASC', // oldest first: the ones closest to the bank's cut-off.
				'status'         => array( 'pending', 'on-hold', 'failed' ),
				'payment_method' => $payment_method,
				'date_created'   => '>' . $since,
			)
		);
		$out = array();
		foreach ( is_array( $orders ) ? $orders : array() as $order ) {
			if ( $order instanceof \WC_Order ) {
				$out[] = new self( $order );
			}
		}
		return $out;
	}

	/**
	 * The newest order carrying this meta value, or null.
	 *
	 * A payment comes back from the bank naming its own reference, and the order that sent it is the
	 * one that wrote that reference down. The newest holder wins: a short bank reference can repeat
	 * over the years, and the live payment is the recent one.
	 */
	public static function find_by_meta( string $key, string $value ): ?SaleOrder {
		if ( '' === $value || ! function_exists( 'wc_get_orders' ) ) {
			return null;
		}
		$orders = wc_get_orders(
			array(
				'limit'      => 1,
				'orderby'    => 'date',
				'order'      => 'DESC',
				'meta_query' => array( // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- one order by its own reference.
					array(
						'key'   => $key,
						'value' => $value,
					),
				),
			)
		);
		$order = is_array( $orders ) ? reset( $orders ) : null;
		return $order instanceof \WC_Order ? new self( $order ) : null;
	}

	/**
	 * Every refund made within these days, with the order it belongs to.
	 *
	 * @return array<int,array{order:SaleOrder,refund:SaleRefund}> oldest first
	 */
	public static function refunds_between( string $from, string $to ): array {
		if ( ! function_exists( 'wc_get_orders' ) ) {
			return array();
		}
		$refunds = (array) wc_get_orders(
			array(
				'type'         => 'shop_order_refund',
				'date_created' => $from . '...' . $to,
				'limit'        => -1,
				'orderby'      => 'date',
				'order'        => 'ASC',
			)
		);
		$parents = array();
		$out     = array();
		foreach ( $refunds as $refund ) {
			if ( ! $refund instanceof \WC_Order_Refund ) {
				continue;
			}
			$parent_id = $refund->get_parent_id();
			if ( ! array_key_exists( $parent_id, $parents ) ) {
				// Several refunds can share one order; load the parent once.
				$loaded                = $parent_id ? wc_get_order( $parent_id ) : null;
				$parents[ $parent_id ] = $loaded instanceof \WC_Order ? new self( $loaded ) : null;
			}
			if ( null === $parents[ $parent_id ] ) {
				continue; // a refund whose order is gone
			}
			$out[] = array(
				'order'  => $parents[ $parent_id ],
				'refund' => new WooRefund( $refund ),
			);
		}
		return $out;
	}

	public function items(): array {
		$out = array();
		foreach ( $this->order->get_items( 'line_item' ) as $item ) {
			$product = $item instanceof \WC_Order_Item_Product ? $item->get_product() : null;
			$image   = $product instanceof \WC_Product && $product->get_image_id()
				? (string) wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_gallery_thumbnail' )
				: '';
			$out[]   = array(
				'name'     => (string) $item->get_name(),
				'quantity' => (string) ( method_exists( $item, 'get_quantity' ) ? $item->get_quantity() : 1 ),
				'image'    => $image,
			);
		}
		return $out;
	}

	public function document_lines(): array {
		return $this->lines->for_order( $this->order );
	}

	public function refund_lines( SaleRefund $refund, ?Document $original ): array {
		$native = $refund instanceof WooRefund ? $refund->refund() : null;
		if ( ! $native instanceof \WC_Order_Refund ) {
			return array(
				'lines'             => array(),
				'authoritative_vat' => null,
			);
		}
		return $this->lines->for_refund( $native, $this->order, $original );
	}

	/** @return SaleRefund[] */
	public function refunds(): array {
		return array_map( static fn( \WC_Order_Refund $refund ): SaleRefund => new WooRefund( $refund ), array_values( $this->order->get_refunds() ) );
	}

	public function refund( int $refund_id ): ?SaleRefund {
		$refund = $refund_id ? wc_get_order( $refund_id ) : null;
		return $refund instanceof \WC_Order_Refund && $refund->get_parent_id() === $this->get_id() ? new WooRefund( $refund ) : null;
	}

	public function buyer(): BuyerDetails {
		return BuyerDetails::from_order( $this->order );
	}

	public function buyer_address(): array {
		$country = (string) $this->order->get_billing_country();
		$address = array_filter(
			array(
				$this->order->get_billing_address_1(),
				$this->order->get_billing_address_2(),
				trim( $this->order->get_billing_postcode() . ' ' . $this->order->get_billing_city() ),
				'BG' !== $country && '' !== $country ? ( WC()->countries->get_countries()[ $country ] ?? $country ) : '',
			)
		);
		return array(
			'name'    => trim( (string) $this->order->get_formatted_billing_full_name() ),
			'address' => implode( ', ', $address ),
			'city'    => trim( (string) $this->order->get_billing_city() ),
			'country' => $country,
			'email'   => (string) $this->order->get_billing_email(),
			'phone'   => (string) $this->order->get_billing_phone(),
		);
	}

	public function vat_regime(): array {
		return EuVatRegime::for_order( $this->order );
	}

	public function line_regime( array $line, array $regime ): string {
		$ref  = (string) ( $line['ref'] ?? '' );
		$item = ctype_digit( $ref ) ? $this->order->get_item( (int) $ref ) : null;
		return $item instanceof \WC_Order_Item ? EuVatRegime::item_regime( $item, $regime, $this->order ) : EuVatRegime::DOMESTIC;
	}

	public function line_discount_net_minor( array $line, ?CurrencyConversion $fx ): int {
		return LineDiscount::net( $line, $this->order, $fx );
	}

	public function digital_place_note(): string {
		return DigitalServices::place_note( $this->order );
	}

	public function pricing_mode_recorded(): bool {
		return OrderLines::mode_recorded( $this->order );
	}
}
