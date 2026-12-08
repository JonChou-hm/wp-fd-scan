<?php
/**
 * Offered currencies, their rates and conversions.
 *
 * @package PegFX
 */

namespace PegFX;

use PegFX\Domain\Conversion;
use PegFX\Domain\Currency_Config;
use PegFX\Domain\Currency_Decimals;
use PegFX\Domain\Rate_Quote;

/**
 * The service every hook layer converts through.
 *
 * A currency is offered when it is the base currency, or an enabled additional currency with a
 * usable rate. Peg FX's additional currency is the extra currency from the settings, sold at the
 * rate set by hand. The `pegfx_currencies`, `pegfx_currency_quote`, `pegfx_product_price` and
 * `pegfx_price_signature` filters let other code supply more currencies, other rates and other
 * product prices; whatever they return is validated here.
 */
final class Exchange {

	/**
	 * Memoized additional currencies, enabled or not, keyed by code.
	 *
	 * @var array<string, Currency_Config>|null
	 */
	private ?array $currencies = null;

	/**
	 * Memoized quotes of offered currencies, base first.
	 *
	 * @var array<string, Rate_Quote>|null
	 */
	private ?array $offered = null;

	/**
	 * Create the service.
	 *
	 * @param Store $store Option storage.
	 */
	public function __construct( private readonly Store $store ) {
	}

	/**
	 * Base currency code.
	 *
	 * @return string
	 */
	public function base(): string {
		return $this->store->base_currency();
	}

	/**
	 * Additional currencies the store has configured, enabled or not, keyed by code.
	 *
	 * @return array<string, Currency_Config>
	 */
	public function currencies(): array {
		if ( null === $this->currencies ) {
			$base  = $this->base();
			$extra = $this->store->extra_currency();

			/**
			 * Filters the additional currencies the store has configured, enabled or not.
			 *
			 * Peg FX configures one: the extra currency from its settings. Entries that are not a
			 * Currency_Config keyed by its own code, and the base currency, are ignored.
			 *
			 * @param array<string, Currency_Config> $currencies Currencies keyed by code.
			 * @param string                         $base       Store base currency.
			 */
			$filtered = apply_filters( 'pegfx_currencies', null === $extra ? array() : array( $extra->code => $extra ), $base );

			$this->currencies = Currency_Config::accept_all( $filtered, $base );
		}
		return $this->currencies;
	}

	/**
	 * Quotes of every offered currency, base first.
	 *
	 * @return array<string, Rate_Quote>
	 */
	public function offered(): array {
		if ( null === $this->offered ) {
			$base          = $this->base();
			$this->offered = array( $base => new Rate_Quote( $base, 1.0, Rate_Quote::SOURCE_BASE ) );
			foreach ( $this->currencies() as $code => $config ) {
				$quote = $config->enabled ? $this->quote_for( $config, $base ) : null;
				if ( null !== $quote ) {
					$this->offered[ $code ] = $quote;
				}
			}
		}
		return $this->offered;
	}

	/**
	 * Quote for an offered currency.
	 *
	 * @param string $code Currency code.
	 * @return Rate_Quote|null
	 */
	public function quote( string $code ): ?Rate_Quote {
		return $this->offered()[ $code ] ?? null;
	}

	/**
	 * Whether visitors can use a currency.
	 *
	 * @param string $code Currency code.
	 * @return bool
	 */
	public function is_offered( string $code ): bool {
		return null !== $this->quote( $code );
	}

	/**
	 * Offered non-base currencies mapped to their countries, for the resolver.
	 *
	 * @return array<string, string[]>
	 */
	public function country_map(): array {
		$map = array();
		foreach ( array_keys( $this->offered() ) as $code ) {
			$config = $this->config( $code );
			if ( null !== $config ) {
				$map[ $code ] = $config->countries;
			}
		}
		return $map;
	}

	/**
	 * Config of a non-base currency.
	 *
	 * @param string $code Currency code.
	 * @return Currency_Config|null
	 */
	public function config( string $code ): ?Currency_Config {
		return $this->currencies()[ $code ] ?? null;
	}

	/**
	 * Price decimals of a currency: the store default for the base currency; otherwise its own
	 * setting, else the ISO 4217 standard.
	 *
	 * A currency that is stored but not offered right now keeps its setting, so orders placed in
	 * it are read and shown with the precision they were placed with.
	 *
	 * @param string $code Currency code.
	 * @return int
	 */
	public function decimals( string $code ): int {
		if ( $code === $this->base() ) {
			return $this->store->base_decimals();
		}
		$config = $this->config( $code ) ?? $this->store->stored_currency( $code );
		return null !== $config && null !== $config->decimals ? $config->decimals : Currency_Decimals::standard( $code );
	}

	/**
	 * Decimals an order in a non-base currency is read, recalculated and displayed with.
	 *
	 * Never fewer than the ISO 4217 standard: an order keeps the precision it was placed with,
	 * even after its currency is removed or its decimals setting is lowered.
	 *
	 * @param string $code Currency code.
	 * @return int
	 */
	public function order_decimals( string $code ): int {
		return max( $this->decimals( $code ), Currency_Decimals::standard( $code ) );
	}

	/**
	 * Convert a product price, or return null when $code cannot be converted to.
	 *
	 * @param float  $base_price Price in the base currency.
	 * @param string $code       Target currency.
	 * @return float|null
	 */
	public function product_price( float $base_price, string $code ): ?float {
		$quote = $this->quote( $code );
		if ( null === $quote ) {
			return null;
		}
		$decimals = $this->decimals( $code );
		$price    = Conversion::product_price( $base_price, $quote->rate, $decimals );
		if ( $price <= 0 ) {
			return $price;
		}

		/**
		 * Filters a converted product price, e.g. to round it to a price ending.
		 *
		 * Only positive product prices pass through here; shipping, fees and coupon amounts do
		 * not. A value that is not a positive finite number is ignored.
		 *
		 * @param float      $price      Base price × rate, rounded to the currency's decimals.
		 * @param float      $base_price Price in the base currency.
		 * @param Rate_Quote $quote      Rate of the target currency.
		 * @param int        $decimals   Decimals of the target currency.
		 */
		return Conversion::accept_product_price( apply_filters( 'pegfx_product_price', $price, $base_price, $quote, $decimals ), $price, $decimals );
	}

	/**
	 * Convert a non-product amount, or return null when $code cannot be converted to.
	 *
	 * @param float  $base_amount Amount in the base currency.
	 * @param string $code        Target currency.
	 * @return float|null
	 */
	public function amount( float $base_amount, string $code ): ?float {
		$quote = $this->quote( $code );
		return null === $quote ? null : Conversion::amount( $base_amount, $quote->rate, $this->decimals( $code ) );
	}

	/**
	 * Stable signature of everything that changes converted prices for $code, for cache keys.
	 *
	 * @param string $code Currency code.
	 * @return string
	 */
	public function signature( string $code ): string {
		$quote     = $this->quote( $code );
		$signature = implode( '|', array( $code, null === $quote ? '-' : (string) $quote->rate, (string) $this->decimals( $code ) ) );

		/**
		 * Filters the signature that keys cached prices of a currency (variation prices, cart).
		 *
		 * Code that changes product prices through `pegfx_product_price` adds its settings here,
		 * so cached prices are recalculated when those settings change.
		 *
		 * @param string $signature Currency, rate and decimals.
		 * @param string $code      Currency code.
		 */
		return (string) apply_filters( 'pegfx_price_signature', $signature, $code );
	}

	/**
	 * Forget memoized currencies and quotes after options changed.
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->store->flush();
		$this->currencies = null;
		$this->offered    = null;
	}

	/**
	 * Rate an enabled additional currency is sold at, or null when it must not be offered.
	 *
	 * @param Currency_Config $config Currency config.
	 * @param string          $base   Store base currency.
	 * @return Rate_Quote|null
	 */
	private function quote_for( Currency_Config $config, string $base ): ?Rate_Quote {
		/**
		 * Filters the rate an enabled additional currency is sold at.
		 *
		 * Peg FX sells at the rate set by hand. Return null to stop offering the currency. A quote
		 * for another currency or without a positive finite rate also stops it: a currency is
		 * never sold at 0 or 1 by accident.
		 *
		 * @param Rate_Quote|null $quote  Quote from the hand-set rate, null when there is none.
		 * @param Currency_Config $config The currency.
		 * @param string          $base   Store base currency.
		 */
		return Rate_Quote::accept( apply_filters( 'pegfx_currency_quote', Rate_Quote::fixed( $config ), $config, $base ), $config->code );
	}
}
