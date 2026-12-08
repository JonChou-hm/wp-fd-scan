<?php
/**
 * An order, as the document and audit layers need to see it.
 *
 * Invoices, credit notes, the Н-18 requisites and the NRA audit file are the same law whichever cart
 * took the money, and none of them is a WooCommerce matter: what they need from an order is its
 * number, its money, its dates, its buyer, its lines and somewhere to write a note. That is this
 * interface, and each shop has one implementation of it - WooCommerce in WooOrder, FluentCart in its
 * own module. The document engine knows no shop beyond this.
 *
 * The reading methods are named as WooCommerce names them, because that is the shop almost every
 * caller still comes from, and a second name for get_total() would buy nothing.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Orders;

use BulCommerce\Company\BuyerDetails;
use BulCommerce\Documents\Document;
use BulCommerce\Vat\CurrencyConversion;

interface SaleOrder {

	/** Which shop this order belongs to: \BulCommerce\Store::WOO or ::FLUENT. */
	public function shop(): string;

	public function get_id(): int;

	/**
	 * The shop's own order object: a \WC_Order, a FluentCart order.
	 *
	 * It is what the plugin's public filters and actions carry, because they were documented with it
	 * long before there was a second shop and a merchant's snippet reads an order the way their shop
	 * does. Nothing inside the document engine uses it.
	 *
	 * @return mixed
	 */
	public function native();

	/** What the merchant and the buyer call this order; it is printed on the document. */
	public function get_order_number(): string;

	public function get_currency(): string;

	/** The amount charged, in the order currency. A document must come to exactly this. */
	public function get_total(): float;

	/** How much of it has been given back. */
	public function get_total_refunded(): float;

	/** The gateway's own id, e.g. 'cod' or 'bacs'; '' when the order has no payment method. */
	public function get_payment_method(): string;

	/** The gateway as the buyer saw it named. */
	public function get_payment_method_title(): string;

	/** The payment's id at the gateway, or '' when there is none. */
	public function get_transaction_id(): string;

	/**
	 * The nature of the payment, which decides the tax event date and the Н-18 requisites.
	 *
	 * Each shop names its own gateways - what WooCommerce calls "cod" FluentCart calls
	 * "offline_payment" - so each shop says what its own slug means rather than having it guessed at.
	 *
	 * @return string cash_on_delivery|bank_transfer|card_or_online|other|none
	 */
	public function payment_kind(): string;

	/** Y-m-d the order was placed, or '' when the shop does not say. */
	public function created_date(): string;

	/** The moment the order was placed, as a Unix timestamp, or 0 when the shop does not say. */
	public function created_at(): int;

	/** Y-m-d the order was paid, or '' when it is not paid. */
	public function paid_date(): string;

	/** Y-m-d the order was completed (delivered), or '' when it is not. */
	public function completed_date(): string;

	/** The shop's own status word, without a prefix: 'completed', 'processing', 'refunded'. */
	public function status(): string;

	/** @param string|string[] $status */
	public function has_status( $status ): bool;

	/** @return mixed */
	public function get_meta( string $key );

	public function meta_exists( string $key ): bool;

	/** @param mixed $value */
	public function update_meta_data( string $key, $value ): void;

	public function delete_meta_data( string $key ): void;

	/** Write the meta changed since the last save. */
	public function save(): void;

	/** Add to the order's own history, where the merchant reads what happened to it. */
	public function add_order_note( string $note ): void;

	/** Where the merchant opens this order. */
	public function edit_url(): string;

	/**
	 * Where the buyer finds their own orders in the shop this order belongs to, or '' when that shop
	 * offers no such page. A link to the other shop's account is a link to a place this order is not.
	 */
	public function account_url(): string;

	/** Whether the shop already has the money for this order. */
	public function is_paid(): bool;

	/**
	 * The money has arrived: the order is paid for, with the payment's own reference on it.
	 *
	 * Each shop completes an order its own way, and both of them do more than set a status: stock,
	 * e-mails and the order's own history all follow from this one call.
	 */
	public function payment_complete( string $transaction_id = '' ): void;

	/** The payment did not happen, and why. The order stays where the buyer can try again. */
	public function mark_failed( string $note ): void;

	/** Where the buyer goes to pay for this order, now or on a second attempt. */
	public function pay_url(): string;

	/** Where the buyer lands once the order is paid for: the shop's own thank-you. */
	public function received_url(): string;

	/**
	 * The shop's own secret for this order, which its links are signed with.
	 *
	 * WooCommerce calls it the order key and FluentCart calls it the uuid; either way it is what makes
	 * a link to one order unguessable, and it never appears in anything a stranger can read.
	 */
	public function key(): string;

	/**
	 * The WordPress user whose order this is, or 0 for a guest.
	 *
	 * What it answers is "may this logged-in visitor see the order's documents", so it is the WordPress
	 * user and not the shop's own customer record: FluentCart keeps a customer for a guest too.
	 */
	public function user_id(): int;

	/**
	 * The order read into document lines, with the VAT the shop itself recorded when it has any.
	 *
	 * @return array{lines:\BulCommerce\Vat\Line[],authoritative_vat:array<int,int>|null}
	 */
	/**
	 * What the order holds, for showing a buyer: the name, how many, and a picture when the shop has
	 * one. Display only - nothing is calculated from this, which is what document_lines() is for.
	 *
	 * @return array<int,array{name:string,quantity:string,image:string}> image is a URL, or '' when there is none
	 */
	public function items(): array;

	public function document_lines(): array;

	/**
	 * The itemised part of a refund, as positive-magnitude lines.
	 *
	 * @return array{lines:\BulCommerce\Vat\Line[],authoritative_vat:array<int,int>|null}
	 */
	public function refund_lines( SaleRefund $refund, ?Document $original ): array;

	/** @return SaleRefund[] */
	public function refunds(): array;

	/** One refund of this order by its id, or null. */
	public function refund( int $refund_id ): ?SaleRefund;

	/** Whether the buyer asked for an invoice, and the company details they gave. */
	public function buyer(): BuyerDetails;

	/**
	 * The person behind the order, for a document that is not to a company.
	 *
	 * @return array{name:string,address:string,city:string,country:string,email:string,phone:string}
	 */
	public function buyer_address(): array;

	/**
	 * The EU VAT regime decided for this order, as stored on it.
	 *
	 * @return array{services?:string,goods?:string,vat_number?:string,ship_country?:string}
	 */
	public function vat_regime(): array;

	/**
	 * Which EU operation a 0% document line is, given the order's regime.
	 *
	 * @param array<string,mixed> $line   a document line
	 * @param array<string,mixed> $regime the order's regime
	 * @return string one of \BulCommerce\Vat\EuVatRegime's operations
	 */
	public function line_regime( array $line, array $regime ): string;

	/**
	 * The coupon discount on a document line, without VAT, in the document's currency.
	 *
	 * @param array<string,mixed> $line
	 */
	public function line_discount_net_minor( array $line, ?CurrencyConversion $fx ): int;

	/** The note about the place of supply of electronically supplied services, or '' when none applies. */
	public function digital_place_note(): string;

	/** Whether the order itself records how its prices were put together, rather than leaving it to be guessed. */
	public function pricing_mode_recorded(): bool;
}
