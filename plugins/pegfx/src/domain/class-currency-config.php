<?php
/**
 * Configuration of one additional (non-base) currency.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * Immutable currency configuration, built from one row of the `pegfx_currencies` option.
 *
 * A row can carry more fields than these (see Currency_Rows); this class reads only its own.
 */
final class Currency_Config {

	/**
	 * Build a config. Values must already be valid; use from_array() for raw input.
	 *
	 * @param string     $code       ISO 4217 code, upper case.
	 * @param bool       $enabled    Whether visitors can use it.
	 * @param float|null $fixed_rate Exchange rate set by hand: units of this currency per 1 base unit.
	 * @param int|null   $decimals   Price decimals, null for the ISO 4217 standard.
	 * @param string[]   $countries  ISO 3166-1 alpha-2 codes mapped to this currency.
	 */
	public function __construct(
		public readonly string $code,
		public readonly bool $enabled,
		public readonly ?float $fixed_rate,
		public readonly ?int $decimals,
		public readonly array $countries
	) {
	}

	/**
	 * Sanitize one raw row. Returns null when the currency code is invalid.
	 *
	 * @param mixed $raw Raw row from the option or the settings form.
	 * @return self|null
	 */
	public static function from_array( $raw ): ?self {
		if ( ! is_array( $raw ) ) {
			return null;
		}

		$code = self::normalize_code( $raw['code'] ?? '' );
		if ( null === $code ) {
			return null;
		}

		$fixed_rate = null;
		if ( isset( $raw['fixed_rate'] ) && Rate_Quote::is_valid_rate( $raw['fixed_rate'] ) ) {
			$fixed_rate = (float) $raw['fixed_rate'];
		}

		$decimals = null;
		if ( isset( $raw['decimals'] ) && '' !== $raw['decimals'] && null !== $raw['decimals'] && is_numeric( $raw['decimals'] ) ) {
			$decimals = max( 0, min( 4, (int) $raw['decimals'] ) );
		}

		return new self(
			$code,
			self::to_bool( $raw['enabled'] ?? false ),
			$fixed_rate,
			$decimals,
			self::normalize_countries( $raw['countries'] ?? array() )
		);
	}

	/**
	 * Option array form.
	 *
	 * @return array{code: string, enabled: bool, fixed_rate: float|null, decimals: int|null, countries: string[]}
	 */
	public function to_array(): array {
		return array(
			'code'       => $this->code,
			'enabled'    => $this->enabled,
			'fixed_rate' => $this->fixed_rate,
			'decimals'   => $this->decimals,
			'countries'  => $this->countries,
		);
	}

	/**
	 * The currencies supplied by other code, keeping only configs keyed by their own code that
	 * are not the base currency.
	 *
	 * @param mixed  $candidates Value returned by a filter.
	 * @param string $base       Store base currency.
	 * @return array<string, self>
	 */
	public static function accept_all( $candidates, string $base ): array {
		$accepted = array();
		foreach ( is_array( $candidates ) ? $candidates : array() as $code => $config ) {
			if ( $config instanceof self && $config->code === $code && $code !== $base ) {
				$accepted[ $code ] = $config;
			}
		}
		return $accepted;
	}

	/**
	 * The same currency with other countries.
	 *
	 * @param string[] $countries ISO 3166-1 alpha-2 codes.
	 * @return self
	 */
	public function with_countries( array $countries ): self {
		return new self( $this->code, $this->enabled, $this->fixed_rate, $this->decimals, $countries );
	}

	/**
	 * Upper-case a currency code and check its shape.
	 *
	 * @param mixed $code Raw code.
	 * @return string|null
	 */
	public static function normalize_code( $code ): ?string {
		if ( ! is_string( $code ) ) {
			return null;
		}
		$code = strtoupper( trim( $code ) );
		return 1 === preg_match( '/^[A-Z]{3}$/', $code ) ? $code : null;
	}

	/**
	 * Turn a comma separated string or a list into unique upper-case alpha-2 codes.
	 *
	 * @param mixed $raw Raw countries.
	 * @return string[]
	 */
	public static function normalize_countries( $raw ): array {
		if ( is_string( $raw ) ) {
			$raw = preg_split( '/[\s,;]+/', $raw );
		}
		if ( ! is_array( $raw ) ) {
			return array();
		}

		$countries = array();
		foreach ( $raw as $country ) {
			if ( ! is_string( $country ) ) {
				continue;
			}
			$country = strtoupper( trim( $country ) );
			if ( 1 === preg_match( '/^[A-Z]{2}$/', $country ) ) {
				$countries[ $country ] = true;
			}
		}
		return array_keys( $countries );
	}

	/**
	 * Interpret form and option values ('1', 'yes', true, 1) as booleans.
	 *
	 * @param mixed $value Raw value.
	 * @return bool
	 */
	public static function to_bool( $value ): bool {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) ) {
			return in_array( strtolower( $value ), array( '1', 'yes', 'true', 'on' ), true );
		}
		return 1 === $value;
	}
}
