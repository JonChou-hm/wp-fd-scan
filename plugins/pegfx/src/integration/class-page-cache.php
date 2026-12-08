<?php
/**
 * Page cache safety and cached-page price refresh.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Domain\Settings;
use PegFX\Exchange;
use PegFX\Store;

/**
 * Keeps one visitor's currency out of another visitor's cached page.
 *
 * 1. A page rendered in a non-base currency is never cacheable: DONOTCACHEPAGE is defined
 *    and `Cache-Control: no-store, private` is sent. Base-currency pages stay cacheable.
 * 2. In 'refresh' mode, product price HTML is wrapped in `.pegfx-price[data-pegfx-product]`
 *    and the rendered currency is printed on `<html data-pegfx-currency>`. A cached page can
 *    only be a base-currency page, so on those pages a small script asks the uncached
 *    `pegfx/v1/context` endpoint for the visitor's currency and, if it differs, swaps
 *    in the price fragments it returns. Prices are hidden while that runs, with a timeout
 *    so they never stay hidden.
 */
final class Page_Cache {

	public const SCRIPT_HANDLE = 'pegfx-frontend';

	/**
	 * Style and script handle of the guard that hides prices while a cached page refreshes them.
	 */
	public const GUARD_HANDLE = 'pegfx-refresh-guard';

	/**
	 * True while price HTML is rendered for the REST endpoint, which must not be wrapped.
	 *
	 * @var bool
	 */
	private bool $rendering_fragments = false;

	/**
	 * Create the hooks.
	 *
	 * @param Context  $context  Request context.
	 * @param Exchange $exchange Conversions.
	 * @param Store    $store    Option storage.
	 */
	public function __construct(
		private readonly Context $context,
		private readonly Exchange $exchange,
		private readonly Store $store
	) {
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'template_redirect', array( $this, 'prevent_caching' ), 0 );
		add_filter( 'woocommerce_get_price_html', array( $this, 'wrap_price_html' ), 9999, 2 );
		add_filter( 'language_attributes', array( $this, 'add_currency_attribute' ) );
		add_action( 'wp_enqueue_scripts', array( $this, 'enqueue_script' ) );
	}

	/**
	 * Mark non-base pages as uncacheable.
	 *
	 * @return void
	 */
	public function prevent_caching(): void {
		if ( ! $this->context->is_frontend() || $this->context->is_base() ) {
			return;
		}
		if ( ! defined( 'DONOTCACHEPAGE' ) ) {
			define( 'DONOTCACHEPAGE', true ); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared page cache convention.
		}
		self::send_no_store();
		$this->context->remember_resolved( $this->context->active() );
	}

	/**
	 * Send headers that keep a response out of every cache.
	 *
	 * On WordPress 6.7, which Peg FX supports, nocache_headers() sends only `no-cache, must-revalidate`
	 * to anonymous visitors. That still lets shared caches store the response, so `no-store,
	 * private` is set here explicitly.
	 *
	 * @return void
	 */
	public static function send_no_store(): void {
		if ( headers_sent() ) {
			return;
		}
		nocache_headers();
		header( 'Cache-Control: no-cache, no-store, must-revalidate, max-age=0, private' );
	}

	/**
	 * Wrap price HTML so a cached page can refresh it.
	 *
	 * @param mixed $html    Price HTML.
	 * @param mixed $product Product.
	 * @return mixed
	 */
	public function wrap_price_html( $html, $product ) {
		if ( $this->rendering_fragments || ! is_string( $html ) || '' === $html || ! $product instanceof \WC_Product || ! $this->is_refresh_page() ) {
			return $html;
		}
		return sprintf( '<span class="pegfx-price" data-pegfx-product="%d">%s</span>', $product->get_id(), $html );
	}

	/**
	 * Print the rendered currency on the html element.
	 *
	 * @param mixed $output Attributes.
	 * @return mixed
	 */
	public function add_currency_attribute( $output ) {
		if ( ! is_string( $output ) || is_admin() || ! $this->context->is_frontend() ) {
			return $output;
		}
		return $output . ' data-pegfx-currency="' . esc_attr( $this->context->active() ) . '"';
	}

	/**
	 * Load the switcher and refresh script.
	 *
	 * @return void
	 */
	public function enqueue_script(): void {
		if ( ! $this->context->is_frontend() ) {
			return;
		}
		wp_register_script( self::SCRIPT_HANDLE, PEGFX_URL . 'assets/js/pegfx-frontend.js', array(), PEGFX_VERSION, array( 'strategy' => 'defer' ) );
		wp_localize_script(
			self::SCRIPT_HANDLE,
			'pegfxFrontend',
			array(
				'rendered' => $this->context->active(),
				'base'     => $this->exchange->base(),
				'refresh'  => $this->is_refresh_page() && $this->context->is_base(),
				'endpoint' => esc_url_raw( rest_url( Rest_Controller::NAMESPACE . '/context' ) ),
				'queryArg' => \PegFX\Context::QUERY_ARG,
				'hint'     => \PegFX\Context::HINT_COOKIE,
				'timeout'  => $this->guard_timeout() - 200,
				'batch'    => Rest_Controller::MAX_PRODUCTS,
			)
		);
		wp_enqueue_script( self::SCRIPT_HANDLE );
		$this->enqueue_refresh_guard();
	}

	/**
	 * Hide prices until the refresh finishes, with a timeout that always shows them again.
	 *
	 * Only base pages can be cached, so only they need the guard. Both parts print in the head,
	 * before the prices render.
	 *
	 * @return void
	 */
	private function enqueue_refresh_guard(): void {
		if ( ! $this->is_refresh_page() || ! $this->context->is_base() ) {
			return;
		}
		wp_register_style( self::GUARD_HANDLE, false, array(), PEGFX_VERSION );
		wp_add_inline_style( self::GUARD_HANDLE, 'html.pegfx-refreshing .pegfx-price{visibility:hidden}' );
		wp_enqueue_style( self::GUARD_HANDLE );

		wp_register_script( self::GUARD_HANDLE, false, array(), PEGFX_VERSION, array( 'in_footer' => false ) );
		wp_add_inline_script(
			self::GUARD_HANDLE,
			sprintf(
				"(function(d){var m=d.cookie.match(/(?:^|; )%s=([A-Z]{3})/);if(m&&m[1]===%s){return;}d.documentElement.classList.add('pegfx-refreshing');setTimeout(function(){d.documentElement.classList.remove('pegfx-refreshing');},%d);})(document);",
				esc_js( \PegFX\Context::HINT_COOKIE ),
				wp_json_encode( $this->context->active() ),
				$this->guard_timeout()
			)
		);
		wp_enqueue_script( self::GUARD_HANDLE );
	}

	/**
	 * Render a product's price HTML without the refresh wrapper.
	 *
	 * @param \WC_Product $product Product.
	 * @return string
	 */
	public function price_fragment( \WC_Product $product ): string {
		$this->rendering_fragments = true;
		try {
			return (string) $product->get_price_html();
		} finally {
			$this->rendering_fragments = false;
		}
	}

	/**
	 * Whether this is a frontend page render with refresh mode on.
	 *
	 * @return bool
	 */
	private function is_refresh_page(): bool {
		// A page that shows an order in its own currency (pay, order received) keeps that currency.
		// In checkout-only mode every page is in the base currency, so there is nothing to refresh.
		$settings = $this->store->settings();
		return Settings::CACHE_REFRESH === $settings->cache_mode
			&& ! $settings->checkout_only()
			&& $this->context->is_frontend()
			&& ! $this->context->is_forced()
			&& ! wp_doing_ajax()
			&& ! ( defined( 'REST_REQUEST' ) && REST_REQUEST );
	}

	/**
	 * Milliseconds after which hidden prices are shown even if the refresh did not finish.
	 *
	 * @return int
	 */
	private function guard_timeout(): int {
		/**
		 * Filters how long prices may stay hidden while a cached page refreshes them.
		 *
		 * @param int $timeout Milliseconds, default 2500.
		 */
		return max( 300, (int) apply_filters( 'pegfx_refresh_timeout', 2500 ) );
	}
}
