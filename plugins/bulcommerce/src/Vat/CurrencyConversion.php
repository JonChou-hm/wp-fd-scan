<?php
/**
 * Conversion of a document from the order currency to euro at a reference
 * rate (units of the currency per 1 euro, as the ECB publishes it).
 *
 * The euro total is the converted order total, rounded once; line amounts are
 * converted and their rounding spread so they add up to that total exactly.
 * VAT is then extracted from the euro amounts per rate, like any document.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Vat;

final class CurrencyConversion {

	/** Rate precision: 5 decimals (the ECB publishes at most 4); keeps the integer maths far from overflow. */
	private const SCALE = 100000;

	private int $rate_micro;

	public function __construct( public string $currency, public string $rate, public string $rate_date ) {
		if ( ! preg_match( '/^[A-Z]{3}$/', $currency ) || 'EUR' === $currency ) {
			throw new \InvalidArgumentException( 'A conversion needs a currency other than the euro.' );
		}
		if ( ! is_numeric( $rate ) || (float) $rate <= 0 ) {
			throw new \InvalidArgumentException( 'The exchange rate must be positive.' );
		}
		$this->rate_micro = (int) round( (float) $rate * self::SCALE );
		if ( $this->rate_micro <= 0 ) {
			throw new \InvalidArgumentException( 'The exchange rate is too small.' );
		}
	}

	public function to_eur( int $minor ): int {
		if ( abs( $minor ) > intdiv( PHP_INT_MAX, self::SCALE ) ) {
			return (int) round( $minor * self::SCALE / $this->rate_micro );
		}
		return Money::div_round( $minor * self::SCALE, $this->rate_micro );
	}

	/**
	 * @param Line[] $lines         lines in the order currency
	 * @param int    $total_minor   what the document totals in the order currency
	 * @return Line[] VAT-inclusive lines in euro adding up to the converted total
	 */
	public function lines( array $lines, int $total_minor, ?int $eur_total = null ): array {
		$lines = array_values( $lines );
		if ( ! $lines ) {
			return array();
		}
		$micro = array();
		foreach ( $lines as $i => $line ) {
			// Micro units (1/10000 of a minor unit) for the allocation; floating point keeps
			// very large amounts (e.g. in HUF or KRW) away from integer overflow.
			$micro[ $i ] = (int) round( $line->gross_amount() * 10000 * self::SCALE / $this->rate_micro );
		}
		$eur = Allocation::to_sum( $micro, $eur_total ?? $this->to_eur( $total_minor ), count( $lines ) + 1 );
		return array_map( static fn( Line $line, int $i ) => $line->as_gross( $eur[ $i ] ), $lines, array_keys( $lines ) );
	}

	/** Printed under the totals of a converted document. */
	public function note( ?int $original_total_minor = null ): string {
		$rate = str_replace( '.', ',', rtrim( rtrim( number_format( $this->rate_micro / self::SCALE, 5, '.', '' ), '0' ), '.' ) );
		// The lev is converted at its fixed rate, not at an ECB reference rate of a day.
		$note = isset( \BulCommerce\Support\EcbRates::FIXED[ $this->currency ] )
			? sprintf( 'Сумите са в евро по фиксирания курс 1 EUR = %1$s %2$s.', $rate, $this->currency )
			: sprintf(
				'Сумите са в евро по курс на ЕЦБ 1 EUR = %1$s %2$s от %3$s.',
				$rate,
				$this->currency,
				implode( '.', array_reverse( explode( '-', $this->rate_date ) ) )
			);
		if ( null !== $original_total_minor ) {
			$note .= sprintf( ' Обща сума в %1$s: %2$s.', $this->currency, Money::format( $original_total_minor ) );
		}
		return $note;
	}

	public function to_array(): array {
		return array(
			'currency'  => $this->currency,
			'rate'      => $this->rate,
			'rate_date' => $this->rate_date,
		);
	}

	public static function from_array( array $data ): ?self {
		try {
			return new self( (string) ( $data['currency'] ?? '' ), (string) ( $data['rate'] ?? '' ), (string) ( $data['rate_date'] ?? '' ) );
		} catch ( \InvalidArgumentException ) {
			return null;
		}
	}
}
