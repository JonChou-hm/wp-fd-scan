<?php
/**
 * Uncached visitor context endpoint.
 *
 * @package PegFX
 */

namespace PegFX\Integration;

use PegFX\Context;
use PegFX\Exchange;

/**
 * `GET /wp-json/pegfx/v1/context?products=1,2,3&rendered=USD`
 *
 * Resolves the visitor's currency from the cookie and geolocation and, when it differs from
 * the currency the page was rendered in, returns fresh price HTML for the listed products
 * (and their variations). Responses are never cacheable.
 */
final class Rest_Controller {

	public const NAMESPACE = 'pegfx/v1';

	/**
	 * Most product ids one request answers; the frontend splits larger pages into batches.
	 */
	public const MAX_PRODUCTS = 100;

	/**
	 * Create the controller.
	 *
	 * @param Context    $context    Request context.
	 * @param Exchange   $exchange   Offered currencies.
	 * @param Page_Cache $page_cache Price fragment renderer.
	 */
	public function __construct(
		private readonly Context $context,
		private readonly Exchange $exchange,
		private readonly Page_Cache $page_cache
	) {
	}

	/**
	 * Register the hooks.
	 *
	 * @return void
	 */
	public function register(): void {
		add_action( 'rest_api_init', array( $this, 'register_routes' ) );
	}

	/**
	 * Register the route.
	 *
	 * @return void
	 */
	public function register_routes(): void {
		register_rest_route(
			self::NAMESPACE,
			'/context',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'get_context' ),
				'permission_callback' => '__return_true',
				'args'                => array(
					'products' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
					'rendered' => array(
						'type'              => 'string',
						'default'           => '',
						'sanitize_callback' => 'sanitize_text_field',
					),
				),
			)
		);
	}

	/**
	 * Visitor currency and, when needed, fresh price fragments.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function get_context( \WP_REST_Request $request ): \WP_REST_Response {
		$currency   = $this->context->active();
		$prices     = array();
		$variations = array();

		$this->context->remember_resolved( $currency );

		if ( strtoupper( (string) $request->get_param( 'rendered' ) ) !== $currency ) {
			// WooCommerce does not load the session for custom REST routes. Without it, tax-inclusive
			// prices use the store's base location instead of the shopper's address and VAT exemption,
			// and would differ from what the cart then shows.
			if ( function_exists( 'wc_load_cart' ) && null === WC()->cart && $this->can_load_session() ) {
				wc_load_cart();
			}
			foreach ( $this->product_ids( (string) $request->get_param( 'products' ) ) as $id ) {
				$product = wc_get_product( $id );
				if ( ! $product instanceof \WC_Product || 'publish' !== $product->get_status() ) {
					continue;
				}
				$prices[ (string) $id ] = $this->page_cache->price_fragment( $product );
				if ( $product instanceof \WC_Product_Variable ) {
					foreach ( $product->get_visible_children() as $child_id ) {
						$child = wc_get_product( $child_id );
						if ( $child instanceof \WC_Product ) {
							$variations[ (string) $child_id ] = $this->page_cache->price_fragment( $child );
						}
					}
				}
			}
		}

		$response = new \WP_REST_Response(
			array(
				'currency'   => $currency,
				'base'       => $this->exchange->base(),
				'prices'     => (object) $prices,
				'variations' => (object) $variations,
			)
		);
		$response->header( 'Cache-Control', 'no-store, private, max-age=0' );
		return $response;
	}

	/**
	 * Whether loading the WooCommerce session is safe for this request.
	 *
	 * @return bool
	 */
	private function can_load_session(): bool {
		// Without a REST nonce, WordPress treats a logged-in shopper as logged out on this route,
		// and WooCommerce would then destroy their session, cart included. Load it for guests and
		// authenticated requests only; logged-in pages are rarely page-cached, so this route
		// seldom serves them.
		return is_user_logged_in() || false === wp_parse_auth_cookie( '', 'logged_in' );
	}

	/**
	 * Parse a comma separated list of product ids.
	 *
	 * @param string $raw Raw list.
	 * @return int[]
	 */
	private function product_ids( string $raw ): array {
		$ids = array_filter( array_map( 'absint', explode( ',', $raw ) ) );
		return array_slice( array_values( array_unique( $ids ) ), 0, self::MAX_PRODUCTS );
	}
}
