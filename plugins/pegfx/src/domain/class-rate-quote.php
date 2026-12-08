<?php
/**
 * An effective exchange rate and where it came from.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * Immutable effective rate for one currency.
 *
 * A currency without a usable rate has no quote and must not be offered: it is never sold at
 * 0 or 1 by accident.
 */
final class Rate_Quote {

	public const SOURCE_BASE  = 'base';
	public const SOURCE_FIXED = 'fixed';

	/**
	 * Build a quote.
	 *
	 * @param string $code   Currency code.
	 * @param float  $rate   Units of this currency per 1 base unit; check it with is_valid_rate().
	 * @param string $source Where the rate came from, recorded on orders: 'base', 'fixed', or a
	 *                       label set by the code that supplied the quote.
	 */
	public function __construct(
		public readonly string $code,
		public readonly float $rate,
		public readonly string $source
	) {
	}

	/**
	 * Quote from a currency's hand-set rate, or null when it has none.
	 *
	 * @param Currency_Config $config Currency config.
	 * @return self|null
	 */
	public static function fixed( Currency_Config $config ): ?self {
		if ( null === $config->fixed_rate || ! self::is_valid_rate( $config->fixed_rate ) ) {
			return null;
		}
		return new self( $config->code, $config->fixed_rate, self::SOURCE_FIXED );
	}

	/**
	 * A quote supplied by other code for $code, or null when it must not be used.
	 *
	 * Only a Rate_Quote for that exact currency with a usable rate is accepted. Anything else
	 * means the currency is not offered: it is never sold at 0 or 1 by accident.
	 *
	 * @param mixed  $candidate Value returned by a filter.
	 * @param string $code      Currency the quote must be for.
	 * @return self|null
	 */
	public static function accept( $candidate, string $code ): ?self {
		return $candidate instanceof self && $candidate->code === $code && self::is_valid_rate( $candidate->rate ) ? $candidate : null;
	}

	/**
	 * Whether a value is a usable rate: a positive finite number.
	 *
	 * @param mixed $rate Candidate rate.
	 * @return bool
	 */
	public static function is_valid_rate( $rate ): bool {
		if ( ! is_int( $rate ) && ! is_float( $rate ) && ! ( is_string( $rate ) && is_numeric( $rate ) ) ) {
			return false;
		}
		$rate = (float) $rate;
		return is_finite( $rate ) && $rate > 0;
	}
}
