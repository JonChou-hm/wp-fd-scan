<?php
/**
 * An issued, immutable document as stored in the database.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Documents;

final class Document {

	private function __construct(
		public int $id,
		public string $type,
		public string $series,
		public int $number,
		public int $order_id,
		/** Which shop the order belongs to: BulCommerce\Store::WOO or ::FLUENT. */
		public string $shop,
		public ?int $refund_id,
		public ?int $related_id,
		public string $source_key,
		public string $issued_at,
		public ?string $tax_event_date,
		public string $currency,
		public int $net_minor,
		public int $vat_minor,
		public int $gross_minor,
		public array $payload
	) {}

	public static function from_row( array $row ): self {
		$payload = json_decode( (string) $row['payload'], true );
		return new self(
			(int) $row['id'],
			(string) $row['doc_type'],
			(string) $row['series'],
			(int) $row['number'],
			(int) $row['order_id'],
			// Documents issued before a second shop was possible carry no shop and are WooCommerce's.
			(string) ( $row['shop'] ?? '' ) ?: \BulCommerce\Store::WOO,
			null === $row['refund_id'] ? null : (int) $row['refund_id'],
			null === $row['related_id'] ? null : (int) $row['related_id'],
			(string) $row['source_key'],
			(string) $row['issued_at'],
			$row['tax_event_date'] ?: null,
			(string) $row['currency'],
			(int) $row['net_minor'],
			(int) $row['vat_minor'],
			(int) $row['gross_minor'],
			is_array( $payload ) ? $payload : array()
		);
	}

	public function formatted_number(): string {
		return DocumentType::format_number( $this->number );
	}

	/** @return array<int,int> rate_bp => gross_minor */
	public function gross_by_rate(): array {
		$out = array();
		foreach ( $this->payload['groups'] ?? array() as $group ) {
			$out[ (int) $group['rate_bp'] ] = ( $out[ (int) $group['rate_bp'] ] ?? 0 ) + (int) $group['gross_minor'];
		}
		return $out;
	}

	/** Rate recorded for an order item on this document, if any. */
	public function rate_for_item( int $item_id ): ?int {
		foreach ( $this->payload['lines'] ?? array() as $line ) {
			if ( (string) ( $line['ref'] ?? '' ) === (string) $item_id ) {
				return (int) $line['rate_bp'];
			}
		}
		return null;
	}

	/** The single VAT rate of this document when all its lines share one, else null (mixed rates). */
	public function sole_rate_bp(): ?int {
		$rates = array();
		foreach ( $this->payload['lines'] ?? array() as $line ) {
			$rates[ (int) ( $line['rate_bp'] ?? 0 ) ] = true;
		}
		return 1 === count( $rates ) ? (int) array_key_first( $rates ) : null;
	}

	public function title(): string {
		return DocumentType::label( $this->type ) . ' № ' . $this->formatted_number();
	}
}
