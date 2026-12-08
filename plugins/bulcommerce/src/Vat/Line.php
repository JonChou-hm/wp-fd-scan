<?php
/**
 * One input line of a document (product, shipping or fee), before totals.
 *
 * A line comes in one of two shapes:
 *  - gross: a VAT-inclusive amount; VAT is extracted from it.
 *  - net:   a net amount plus the tax WooCommerce's own tax engine already
 *           computed for it; that tax is authoritative.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class Line {

	public const KIND_PRODUCT  = 'product';
	public const KIND_SHIPPING = 'shipping';
	public const KIND_FEE      = 'fee';

	private function __construct(
		public string $kind,
		public string $name,
		public string $quantity,
		public int $rate_bp,
		public ?int $gross_minor,
		public ?int $net_minor,
		public ?int $tax_minor,
		public string $unit = '',
		public string $sku = '',
		public string $ref = ''
	) {}

	public static function gross( string $kind, string $name, float|int|string $quantity, int $gross_minor, int $rate_bp, string $unit = '', string $sku = '', string $ref = '' ): self {
		return new self( $kind, $name, self::qty( $quantity ), $rate_bp, $gross_minor, null, null, $unit, $sku, $ref );
	}

	public static function net( string $kind, string $name, float|int|string $quantity, int $net_minor, int $tax_minor, int $rate_bp, string $unit = '', string $sku = '', string $ref = '' ): self {
		return new self( $kind, $name, self::qty( $quantity ), $rate_bp, null, $net_minor, $tax_minor, $unit, $sku, $ref );
	}

	public function is_gross(): bool {
		return null !== $this->gross_minor;
	}

	/** The same line as a VAT-inclusive amount (e.g. after conversion to another currency). */
	public function as_gross( int $gross_minor ): self {
		return new self( $this->kind, $this->name, $this->quantity, $this->rate_bp, $gross_minor, null, null, $this->unit, $this->sku, $this->ref );
	}

	/** VAT-inclusive amount of the line: its gross, or net plus the recorded tax. */
	public function gross_amount(): int {
		return null !== $this->gross_minor ? $this->gross_minor : (int) $this->net_minor + (int) $this->tax_minor;
	}

	private static function qty( float|int|string $quantity ): string {
		if ( is_string( $quantity ) ) {
			$quantity = trim( $quantity );
		}
		if ( ! is_numeric( $quantity ) || ! is_finite( (float) $quantity ) ) {
			throw new \InvalidArgumentException( 'Quantity must be numeric.' );
		}
		$normalized = rtrim( rtrim( number_format( (float) $quantity, 4, '.', '' ), '0' ), '.' );
		return '-0' === $normalized ? '0' : $normalized;
	}
}
