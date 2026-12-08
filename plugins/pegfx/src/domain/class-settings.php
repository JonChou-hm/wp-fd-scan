<?php
/**
 * General plugin settings.
 *
 * @package PegFX
 */

namespace PegFX\Domain;

/**
 * Immutable settings, stored in the `pegfx_settings` option.
 */
final class Settings {

	public const CACHE_OFF     = 'off';
	public const CACHE_REFRESH = 'refresh';

	/** Prices, cart and checkout in the visitor's currency, and orders charged in it. */
	public const DISPLAY_SHOP = 'shop';

	/** Everything stays in the base currency; cart and checkout add an estimate in the visitor's currency. */
	public const DISPLAY_CHECKOUT = 'checkout';

	/**
	 * Build settings. Use from_array() for raw input.
	 *
	 * @param bool   $geolocate  Pick the currency from the visitor's country.
	 * @param string $cache_mode 'off' or 'refresh'.
	 * @param string $display    'shop' or 'checkout'.
	 */
	public function __construct(
		public readonly bool $geolocate = true,
		public readonly string $cache_mode = self::CACHE_REFRESH,
		public readonly string $display = self::DISPLAY_SHOP
	) {
	}

	/**
	 * Whether Peg FX only shows an estimate at the cart and checkout, and converts nothing.
	 *
	 * @return bool
	 */
	public function checkout_only(): bool {
		return self::DISPLAY_CHECKOUT === $this->display;
	}

	/**
	 * Sanitize the raw option. Missing or invalid values use the defaults.
	 *
	 * @param mixed $raw Raw option or form value.
	 * @return self
	 */
	public static function from_array( $raw ): self {
		$raw      = is_array( $raw ) ? $raw : array();
		$defaults = new self();

		return new self(
			array_key_exists( 'geolocate', $raw ) ? Currency_Config::to_bool( $raw['geolocate'] ) : $defaults->geolocate,
			in_array( $raw['cache_mode'] ?? null, array( self::CACHE_OFF, self::CACHE_REFRESH ), true ) ? $raw['cache_mode'] : $defaults->cache_mode,
			in_array( $raw['display'] ?? null, array( self::DISPLAY_SHOP, self::DISPLAY_CHECKOUT ), true ) ? $raw['display'] : $defaults->display
		);
	}

	/**
	 * Option array form.
	 *
	 * @return array{geolocate: bool, cache_mode: string, display: string}
	 */
	public function to_array(): array {
		return array(
			'geolocate'  => $this->geolocate,
			'cache_mode' => $this->cache_mode,
			'display'    => $this->display,
		);
	}

	/**
	 * Option array form on top of the stored option. Fields Peg FX does not read stay as they
	 * were, so values an earlier Peg FX version or another plugin kept there survive a save.
	 *
	 * @param mixed $stored Stored option.
	 * @return array<string, mixed>
	 */
	public function merged_into( $stored ): array {
		return $this->to_array() + ( is_array( $stored ) ? $stored : array() );
	}
}
