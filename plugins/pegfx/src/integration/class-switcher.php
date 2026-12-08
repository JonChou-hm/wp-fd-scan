<?php
/**
 * Currency switcher block, shortcode and query handling.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Exchange;
use PegFX\Store;

/**
 * Renders the switcher and applies a choice made with it.
 *
 * Choosing a currency loads the current URL with `?pegfx_currency=CAD`. Any frontend request
 * carrying that argument stores the choice in the `pegfx_currency` cookie; page requests are
 * then redirected to the URL without the argument, so cached URLs stay clean.
 */
final class Switcher {

	public const SHORTCODE = 'pegfx_currency_switcher';

	public const STYLE_HANDLE = 'pegfx-switcher';

	/**
	 * Create the hooks.
	 *
	 * @param Context  $context  Request context.
	 * @param Exchange $exchange Offered currencies.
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
		add_action( 'init', array( $this, 'remember_choice' ), 5 );
		add_action( 'init', array( $this, 'register_block' ) );
		add_action( 'template_redirect', array( $this, 'redirect_to_clean_url' ), 1 );
		add_shortcode( self::SHORTCODE, array( $this, 'render_shortcode' ) );
	}

	/**
	 * Store a valid `?pegfx_currency=` choice in the cookie.
	 *
	 * @return void
	 */
	public function remember_choice(): void {
		$choice = $this->context->query_choice();
		if ( null !== $choice && $this->context->is_frontend() && $this->context->is_valid_choice( $choice ) ) {
			$this->context->remember( $choice );
			// The page request is redirected with no-cache headers, so the hint cookie is safe to set.
			$this->context->remember_resolved( $choice );
		}
	}

	/**
	 * Redirect a page request to the same URL without the query argument.
	 *
	 * @return void
	 */
	public function redirect_to_clean_url(): void {
		if ( null === $this->context->query_choice() || ! $this->context->is_frontend() ) {
			return;
		}
		Page_Cache::send_no_store();
		wp_safe_redirect( remove_query_arg( Context::QUERY_ARG ), 302, 'Peg FX' );
		exit;
	}

	/**
	 * Register the dynamic block.
	 *
	 * @return void
	 */
	public function register_block(): void {
		// The block's block.json names this handle, so it must exist before the block type.
		wp_register_style( self::STYLE_HANDLE, PEGFX_URL . 'assets/css/pegfx-switcher.css', array(), PEGFX_VERSION );
		register_block_type( PEGFX_DIR . 'blocks/switcher' );
	}

	/**
	 * Shortcode callback.
	 *
	 * @return string
	 */
	public function render_shortcode(): string {
		return $this->render();
	}

	/**
	 * Switcher markup: a disclosure button and a list of links, one per offered currency.
	 *
	 * Each link carries `?pegfx_currency=XXX`, so choosing works without JavaScript. The script
	 * closes the list on Escape or an outside click, moves focus with the arrow keys, and
	 * updates the active currency when a cached page is refreshed.
	 *
	 * @param string $wrapper_attributes Extra attributes for the wrapper (from the block editor).
	 * @return string
	 */
	public function render( string $wrapper_attributes = '' ): string {
		// In checkout-only mode pages stay in the base currency; the estimate has its own picker.
		if ( $this->store->settings()->checkout_only() ) {
			return '';
		}
		return $this->markup( array_keys( $this->exchange->offered() ), $this->context->active(), '' !== $wrapper_attributes ? $wrapper_attributes : 'class="pegfx-switcher"' );
	}

	/**
	 * Picker for the checkout estimate (see estimate_codes()). Empty when there is nothing to pick.
	 *
	 * @param string|null $active Currency shown as chosen; the visitor's when null.
	 * @return string
	 */
	public function estimate_picker( ?string $active = null ): string {
		$page = '';
		// The block checkout gets the picker from the Store API, and the classic checkout from its
		// order review refresh: link to the page that asked, not to the API. Without a referer,
		// the links go to the checkout.
		if ( wp_doing_ajax() || ( defined( 'REST_REQUEST' ) && REST_REQUEST ) ) {
			$referer = wp_get_referer();
			$page    = false !== $referer ? $referer : wc_get_checkout_url();
		}
		return $this->markup( $this->estimate_codes(), $active ?? $this->context->visitor(), 'class="pegfx-switcher pegfx-switcher--estimate"', $page );
	}

	/**
	 * Currencies the estimate's picker offers: every offered currency except the base currency,
	 * since the order is always paid in the base currency.
	 *
	 * @return string[]
	 */
	public function estimate_codes(): array {
		return array_values( array_diff( array_keys( $this->exchange->offered() ), array( $this->exchange->base() ) ) );
	}

	/**
	 * The disclosure button and the list of links.
	 *
	 * @param string[] $codes   Currencies to list.
	 * @param string   $active  Currency shown on the button and marked current.
	 * @param string   $wrapper Attributes of the wrapper element.
	 * @param string   $page    URL the links add the choice to; empty for the current request's.
	 * @return string
	 */
	private function markup( array $codes, string $active, string $wrapper, string $page = '' ): string {
		if ( count( $codes ) < 2 || ! in_array( $active, $codes, true ) ) {
			return '';
		}

		wp_enqueue_script( Page_Cache::SCRIPT_HANDLE );
		wp_enqueue_style( self::STYLE_HANDLE );

		$names = function_exists( 'get_woocommerce_currencies' ) ? get_woocommerce_currencies() : array();

		$options = '';
		foreach ( $codes as $code ) {
			$options .= sprintf(
				'<li><a class="pegfx-switcher__option" href="%1$s" rel="nofollow" data-pegfx-currency="%2$s"%3$s>%4$s<span class="pegfx-switcher__name">%5$s</span>%6$s</a></li>',
				esc_url( '' === $page ? add_query_arg( Context::QUERY_ARG, $code ) : add_query_arg( Context::QUERY_ARG, $code, $page ) ),
				esc_attr( $code ),
				$code === $active ? ' aria-current="true"' : '',
				$this->currency_label( $code ),
				esc_html( $names[ $code ] ?? $code ),
				'<svg class="pegfx-switcher__check" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M3.5 8.5l3 3 6-7" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg>'
			);
		}

		return sprintf(
			'<div %1$s data-pegfx-switcher="%2$s"><details class="pegfx-switcher__details"><summary class="pegfx-switcher__toggle"><span class="pegfx-switcher__sr">%3$s </span><span class="pegfx-switcher__current">%4$s</span><svg class="pegfx-switcher__chevron" viewBox="0 0 16 16" aria-hidden="true" focusable="false"><path d="M4 6l4 4 4-4" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round"/></svg></summary><ul class="pegfx-switcher__menu">%5$s</ul></details></div>',
			$wrapper,
			esc_attr( $active ),
			esc_html__( 'Currency:', 'pegfx' ),
			$this->currency_label( $active ),
			$options
		);
	}

	/**
	 * A currency's symbol badge and code, as shown on the button and in the list.
	 *
	 * @param string $code Currency code.
	 * @return string Escaped HTML.
	 */
	private function currency_label( string $code ): string {
		$symbol = function_exists( 'get_woocommerce_currency_symbol' ) ? get_woocommerce_currency_symbol( $code ) : '';
		// WooCommerce stores symbols as HTML entities (&euro;); decode them, then escape once.
		$symbol = html_entity_decode( (string) $symbol, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		return sprintf(
			'<span class="pegfx-switcher__symbol" aria-hidden="true">%1$s</span><span class="pegfx-switcher__code">%2$s</span>',
			esc_html( '' !== $symbol ? $symbol : $code ),
			esc_html( $code )
		);
	}
}
