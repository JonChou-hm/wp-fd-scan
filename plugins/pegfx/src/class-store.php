<?php
/**
 * Reads and writes the plugin's options.
 *
 * @package PegFX
 */

namespace PegFX;

use PegFX\Domain\Currency_Config;
use PegFX\Domain\Currency_Rows;
use PegFX\Domain\Settings;

/**
 * Option storage. Values are sanitized into domain objects on read and memoized per request.
 */
final class Store {

	public const OPTION_CURRENCIES = 'pegfx_currencies';
	public const OPTION_SETTINGS   = 'pegfx_settings';

	/**
	 * Memoized extra currency; false until read.
	 *
	 * @var Currency_Config|null|false
	 */
	private Currency_Config|null|false $extra_currency = false;

	/**
	 * Memoized settings.
	 *
	 * @var Settings|null
	 */
	private ?Settings $settings = null;

	/**
	 * The store's base currency.
	 *
	 * Read from the option directly, never through get_woocommerce_currency(), which this
	 * plugin filters: that would recurse and would return the visitor's currency.
	 *
	 * @return string
	 */
	public function base_currency(): string {
		$code = get_option( 'woocommerce_currency', 'USD' );
		return is_string( $code ) && '' !== $code ? $code : 'USD';
	}

	/**
	 * Store default price decimals, read directly for the same reason.
	 *
	 * @return int
	 */
	public function base_decimals(): int {
		return absint( get_option( 'woocommerce_price_num_decimals', 2 ) );
	}

	/**
	 * The extra currency offered next to the base currency, or null when none is set.
	 *
	 * @return Currency_Config|null
	 */
	public function extra_currency(): ?Currency_Config {
		if ( false === $this->extra_currency ) {
			$this->extra_currency = Currency_Rows::first( get_option( self::OPTION_CURRENCIES, array() ), $this->base_currency() );
		}
		return $this->extra_currency;
	}

	/**
	 * The stored settings of any configured currency, offered or not.
	 *
	 * @param string $code Currency code.
	 * @return Currency_Config|null
	 */
	public function stored_currency( string $code ): ?Currency_Config {
		return Currency_Rows::find( get_option( self::OPTION_CURRENCIES, array() ), $code );
	}

	/**
	 * General settings.
	 *
	 * @return Settings
	 */
	public function settings(): Settings {
		if ( null === $this->settings ) {
			$this->settings = Settings::from_array( get_option( self::OPTION_SETTINGS, array() ) );
		}
		return $this->settings;
	}

	/**
	 * Save the extra currency. Other rows of the option are kept (see Currency_Rows::with_first()).
	 *
	 * @param Currency_Config $config Validated currency.
	 * @return void
	 */
	public function save_extra_currency( Currency_Config $config ): void {
		update_option( self::OPTION_CURRENCIES, Currency_Rows::with_first( get_option( self::OPTION_CURRENCIES, array() ), $config ), true );
		$this->extra_currency = false;
	}

	/**
	 * Save the settings, keeping fields of the option that Peg FX does not read.
	 *
	 * @param Settings $settings Sanitized settings.
	 * @return void
	 */
	public function save_settings( Settings $settings ): void {
		update_option( self::OPTION_SETTINGS, $settings->merged_into( get_option( self::OPTION_SETTINGS, array() ) ), true );
		$this->settings = null;
	}

	/**
	 * Forget memoized values, e.g. after another process changed the options.
	 *
	 * @return void
	 */
	public function flush(): void {
		$this->extra_currency = false;
		$this->settings       = null;
	}
}
