<?php
/**
 * Base class for DealPulse third-party compatibilities.
 *
 * A compatibility is one class in one file
 * (`compatibilities/class-wpext-dealpulse-compatibility-<slug>.php`) that
 * extends this class. It must not instantiate itself: the registry
 * (WPEXT_Dealpulse_Compatibilities) creates it, calls is_active() and, only
 * when that returns true, calls init().
 *
 * @package WPEXT_Dealpulse
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Abstract compatibility.
 */
abstract class WPEXT_Dealpulse_Compatibility {

	/**
	 * Registry slug (set by the registry).
	 *
	 * @var string
	 */
	protected $slug = '';

	/**
	 * Whether the third-party plugin/theme is present.
	 *
	 * Detect by class, constant or function. Never by reading an option
	 * (an option can outlive the plugin that wrote it).
	 *
	 * @return bool
	 */
	abstract public function is_active(): bool;

	/**
	 * Register hooks. Called once, only when is_active() is true.
	 *
	 * @return void
	 */
	abstract public function init(): void;

	/**
	 * Hook at which the registry checks is_active() and calls init().
	 *
	 * Plugins: `plugins_loaded` (default). Themes: `after_setup_theme`
	 * (theme code is not loaded yet on `plugins_loaded`).
	 *
	 * @return string plugins_loaded|after_setup_theme
	 */
	public function get_load_action(): string {
		return 'plugins_loaded';
	}

	/**
	 * Registry slug.
	 *
	 * @return string
	 */
	public function get_slug(): string {
		return $this->slug;
	}

	/**
	 * Set the registry slug.
	 *
	 * @param string $slug Slug.
	 * @return void
	 */
	public function set_slug( string $slug ): void {
		$this->slug = $slug;
	}

	/* -----------------------------------------------------------------
	 * Currency helpers.
	 *
	 * Contract: DealPulse computes deal prices in the store BASE currency
	 * from raw ('edit') product prices, then passes them through
	 * `wpext_dealpulse_discounted_price`. Standalone base amounts
	 * (fixed savings, thresholds, regular price fallbacks) go through
	 * `wpext_dealpulse_convert_amount`. A currency compatibility converts
	 * base -> active currency in both filters (see register_currency_filters()).
	 * -------------------------------------------------------------- */

	/**
	 * Store base currency (unfiltered WooCommerce setting).
	 *
	 * @return string
	 */
	public function get_base_currency(): string {
		return (string) get_option( 'woocommerce_currency' );
	}

	/**
	 * Currency the visitor currently sees.
	 *
	 * @return string
	 */
	public function get_active_currency(): string {
		return function_exists( 'get_woocommerce_currency' ) ? (string) get_woocommerce_currency() : $this->get_base_currency();
	}

	/**
	 * Convert an amount between currencies. Default: no conversion.
	 *
	 * @param float|int|string $amount Amount.
	 * @param string|null      $from   Source currency (null = base).
	 * @param string|null      $to     Target currency (null = active).
	 * @return float|int|string
	 */
	public function convert( $amount, $from = null, $to = null ) {
		return $amount;
	}

	/**
	 * Convert a product price (base -> active). Override when the switcher
	 * needs the product (per-product prices).
	 *
	 * @param float           $amount  Amount in base currency.
	 * @param WC_Product|null $product Product.
	 * @return float|int|string
	 */
	protected function convert_product_price( $amount, $product = null ) {
		return $this->convert( $amount );
	}

	/**
	 * Register the standard currency filters.
	 *
	 * @param bool $convert_deal_price Convert the final deal price. Pass false
	 *                                 when the switcher already converts the
	 *                                 value DealPulse computes (to avoid double conversion).
	 * @return void
	 */
	protected function register_currency_filters( bool $convert_deal_price = true ): void {
		if ( $convert_deal_price ) {
			add_filter( 'wpext_dealpulse_discounted_price', array( $this, 'filter_discounted_price' ), 10, 4 );
		}
		add_filter( 'wpext_dealpulse_convert_amount', array( $this, 'filter_convert_amount' ), 10, 2 );
		add_filter( 'wpext_dealpulse_dynamic_tag_output', array( $this, 'filter_dynamic_tag_output' ), 10, 3 );
	}

	/**
	 * `wpext_dealpulse_discounted_price` callback: base -> active.
	 *
	 * @param float|string             $new     Deal price (base currency).
	 * @param float|string             $price   Price passed to the WooCommerce getter.
	 * @param WC_Product|null          $product Product.
	 * @param array<string, mixed>|null $deal   Deal.
	 * @return float|string
	 */
	public function filter_discounted_price( $new, $price = null, $product = null, $deal = null ) {
		if ( ! is_numeric( $new ) ) {
			return $new;
		}

		return $this->convert_product_price( (float) $new, $product );
	}

	/**
	 * `wpext_dealpulse_convert_amount` callback: base -> active.
	 *
	 * @param float|string $amount  Amount (base currency).
	 * @param string       $context Usage context.
	 * @return float|string
	 */
	public function filter_convert_amount( $amount, $context = '' ) {
		if ( ! is_numeric( $amount ) ) {
			return $amount;
		}

		return $this->convert( (float) $amount );
	}

	/**
	 * Convert numeric money dynamic tags and format them.
	 *
	 * Tags already rendered with wc_price() from filtered getters are left
	 * untouched (they are already in the active currency).
	 *
	 * @param mixed                $value    Tag value.
	 * @param string               $tag_name Tag name.
	 * @param array<string, mixed> $data     Context.
	 * @return mixed
	 */
	public function filter_dynamic_tag_output( $value, $tag_name = '', $data = array() ) {
		if ( ! is_numeric( $value ) || ! in_array( $tag_name, self::get_money_dynamic_tags(), true ) ) {
			return $value;
		}

		$converted = $this->convert( (float) $value );

		return function_exists( 'wc_price' ) ? wc_price( (float) $converted ) : $converted;
	}

	/**
	 * Dynamic tags that hold money amounts in base currency.
	 *
	 * @return string[]
	 */
	public static function get_money_dynamic_tags(): array {
		/**
		 * Filter dynamic tags treated as base-currency money amounts.
		 *
		 * @param string[] $tags Tag names.
		 */
		return (array) apply_filters(
			'wpext_dealpulse_money_dynamic_tags',
			array( 'product_price', 'product_sale_price', 'cart_discount_amount' )
		);
	}

	/* -----------------------------------------------------------------
	 * Cache helpers.
	 * -------------------------------------------------------------- */

	/**
	 * Run a purge callback (once per request, on shutdown) whenever a deal
	 * is saved, deleted, starts or finishes, so cached pages do not keep
	 * showing stale timers/prices.
	 *
	 * @param callable $callback Purge callback.
	 * @return void
	 */
	protected function purge_on_deal_change( callable $callback ): void {
		$schedule = static function () use ( $callback ) {
			static $scheduled = false;
			if ( $scheduled ) {
				return;
			}
			$scheduled = true;
			add_action( 'shutdown', $callback );
		};

		foreach ( self::get_deal_change_actions() as $action ) {
			add_action( $action, $schedule );
		}
	}

	/**
	 * Lite actions that change what a cached page should show.
	 *
	 * @return string[]
	 */
	public static function get_deal_change_actions(): array {
		/**
		 * Filter actions that trigger a page-cache purge.
		 *
		 * @param string[] $actions Action names.
		 */
		return (array) apply_filters(
			'wpext_dealpulse_cache_purge_actions',
			array(
				'wpext_dealpulse_deal_saved',
				'wpext_dealpulse_deal_deleted',
				'wpext_dealpulse_deal_started',
				'wpext_dealpulse_after_deal_finished',
			)
		);
	}
}
