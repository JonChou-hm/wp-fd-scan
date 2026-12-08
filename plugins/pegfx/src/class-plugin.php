<?php
/**
 * Composition root.
 *
 * @package PegFX
 */

namespace PegFX;

use PegFX\Admin\Settings_Page;
use PegFX\Integration\Checkout_Estimate;
use PegFX\Integration\Coupons;
use PegFX\Integration\Orders;
use PegFX\Integration\Page_Cache;
use PegFX\Integration\Pricing;
use PegFX\Integration\Rest_Controller;
use PegFX\Integration\Shipping;
use PegFX\Integration\Switcher;

/**
 * Builds the services once and registers every hook layer.
 */
final class Plugin {

	/**
	 * The booted plugin.
	 *
	 * @var self|null
	 */
	private static ?self $instance = null;

	/**
	 * Wire the services.
	 *
	 * @param Store    $store    Option storage.
	 * @param Exchange $exchange Offered currencies and conversions.
	 * @param Context  $context  Active currency for this request.
	 * @param Switcher $switcher Switcher renderer.
	 */
	private function __construct(
		public readonly Store $store,
		public readonly Exchange $exchange,
		public readonly Context $context,
		private readonly Switcher $switcher
	) {
	}

	/**
	 * Boot on plugins_loaded, once WooCommerce is available.
	 *
	 * @return void
	 */
	public static function boot(): void {
		if ( null !== self::$instance || ! class_exists( \WooCommerce::class ) ) {
			return;
		}

		$store      = new Store();
		$exchange   = new Exchange( $store );
		$context    = new Context( $store, $exchange );
		$page_cache = new Page_Cache( $context, $exchange, $store );
		$switcher   = new Switcher( $context, $exchange, $store );

		self::$instance = new self( $store, $exchange, $context, $switcher );

		( new Pricing( $context, $exchange ) )->register();
		( new Coupons( $context, $exchange ) )->register();
		( new Shipping( $context, $exchange ) )->register();
		( new Orders( $context, $exchange ) )->register();
		$page_cache->register();
		( new Rest_Controller( $context, $exchange, $page_cache ) )->register();
		$switcher->register();
		( new Checkout_Estimate( $context, $exchange, $store, $switcher ) )->register();

		if ( is_admin() ) {
			( new Settings_Page( $store, $exchange ) )->register();
		}

		/**
		 * Fires once Peg FX has booted, before WordPress initializes. Code that extends Peg FX through
		 * its hooks registers them here, so they apply from the first currency lookup on.
		 *
		 * @param Plugin $plugin The booted plugin.
		 */
		do_action( 'pegfx_loaded', self::$instance );
	}

	/**
	 * The booted plugin, or null before boot or without WooCommerce.
	 *
	 * @return self|null
	 */
	public static function instance(): ?self {
		return self::$instance;
	}

	/**
	 * Switcher renderer, for the block's render.php.
	 *
	 * @return Switcher
	 */
	public function switcher(): Switcher {
		return $this->switcher;
	}
}
