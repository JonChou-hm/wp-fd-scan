<?php
/**
 * A few more products under the side cart: the cross-sells the shop set on what is in the cart,
 * or products like them (same categories). Only products a buyer can add in one click are offered:
 * in stock, purchasable, with a price and no variations to choose.
 *
 * @package BulCommerce
 */

namespace BulCommerce\Checkout;

final class CartSuggestions {

	/**
	 * The entry point the boot sequence names without loading this file.
	 *
	 * Routes are all this class has, and routes exist only on a REST request, so naming the class in
	 * the hook instead of building it means the shop's pages never read it.
	 */
	public static function add_routes(): void {
		( new self() )->routes();
	}

	public function routes(): void {
		register_rest_route(
			'bulcom/v1',
			'/cart-suggestions',
			array(
				'methods'             => \WP_REST_Server::READABLE,
				'callback'            => array( $this, 'handle' ),
				'permission_callback' => '__return_true', // the shop's own catalogue, as the shop pages show it
			)
		);
	}

	public function handle( \WP_REST_Request $request ) {
		$settings = CartDrawerSettings::all();
		if ( ! CartDrawer::enabled() || ! function_exists( 'WC' ) || ( CartDrawerSettings::SUGGEST_NONE === $settings['suggest'] && CartDrawerSettings::OFFER_OFF === $settings['offer'] ) ) {
			return rest_ensure_response( array( 'items' => array() ) );
		}
		// A REST request has no cart of its own: this buyer's cart is loaded from their session.
		if ( ! WC()->cart && function_exists( 'wc_load_cart' ) ) {
			wc_load_cart();
		}
		if ( ! WC()->cart ) {
			return rest_ensure_response( array( 'items' => array() ) );
		}
		$offer    = $this->offer( $settings );
		$response = rest_ensure_response(
			array(
				// The product put forward is not offered a second time in the list below it.
				'items' => CartDrawerSettings::SUGGEST_NONE === $settings['suggest'] ? array() : $this->items( (int) $settings['suggest_count'], $settings['suggest'], (int) ( $offer['id'] ?? 0 ) ),
				'offer' => $offer,
			)
		);
		$response->header( 'Cache-Control', 'no-store' ); // it follows this buyer's cart
		return $response;
	}

	/**
	 * The product the shop puts forward: the one it chose, or the newest product on sale. Never one
	 * already in the cart, and only a product a buyer can add in one click.
	 *
	 * @param array<string,string> $settings
	 * @return array{id:int,name:string,price:string,was:string,image:string,permalink:string}|null
	 */
	public function offer( array $settings ): ?array {
		if ( CartDrawerSettings::OFFER_OFF === $settings['offer'] ) {
			return null;
		}
		$in_cart = array();
		foreach ( WC()->cart ? WC()->cart->get_cart() : array() as $line ) {
			$product = $line['data'] ?? null;
			if ( $product instanceof \WC_Product ) {
				$in_cart[] = $product->get_id();
				$in_cart[] = $product->get_parent_id();
			}
		}
		if ( CartDrawerSettings::OFFER_CHOSEN === $settings['offer'] ) {
			$ids = array( (int) $settings['offer_product'] );
		} else {
			$on_sale = wc_get_product_ids_on_sale();
			if ( ! $on_sale ) {
				return null; // "the newest on sale" but nothing is on sale: no offer, not the newest at full price
			}
			$ids = (array) wc_get_products(
				array(
					'status'  => 'publish',
					'limit'   => 5,
					'orderby' => 'date',
					'order'   => 'DESC',
					'return'  => 'ids',
					'include' => $on_sale,
				)
			);
		}
		foreach ( array_map( 'intval', $ids ) as $id ) {
			$product = $id ? wc_get_product( $id ) : null;
			if ( ! $product instanceof \WC_Product || in_array( $id, $in_cart, true ) || ! $this->addable( $product ) ) {
				continue;
			}
			return $this->card( $product );
		}
		return null;
	}

	/** One click adds it: no variations to choose, in stock, purchasable, with a price. */
	private function addable( \WC_Product $product ): bool {
		return $product->is_purchasable() && $product->is_in_stock() && ! $product->is_type( 'variable' ) && ! $product->is_type( 'grouped' ) && '' !== (string) $product->get_price();
	}

	/**
	 * The product as the panel shows it. The price is built from the product itself (the shop's price
	 * HTML carries markup and text for screen readers), as the shop displays prices in the cart.
	 *
	 * @return array{id:int,name:string,price:string,was:string,image:string,permalink:string}
	 */
	private function card( \WC_Product $product ): array {
		$image = (int) $product->get_image_id() ? wp_get_attachment_image_url( (int) $product->get_image_id(), 'woocommerce_thumbnail' ) : '';
		$money = static fn( float $amount ): string => trim( html_entity_decode( wp_strip_all_tags( wc_price( $amount ) ), ENT_QUOTES, 'UTF-8' ) );
		$was   = $product->is_on_sale() && '' !== (string) $product->get_regular_price()
			? $money( (float) wc_get_price_to_display( $product, array( 'price' => $product->get_regular_price() ) ) )
			: '';
		return array(
			'id'        => $product->get_id(),
			'name'      => wp_strip_all_tags( $product->get_name() ),
			'price'     => $money( (float) wc_get_price_to_display( $product ) ),
			'was'       => $was,
			'image'     => (string) $image,
			'permalink' => (string) $product->get_permalink(),
		);
	}

	/**
	 * Products for the preview on the settings screen: the shop's own, with their names, pictures
	 * and prices, so the panel is shown as a buyer would see it. There is no cart in the admin, so
	 * the newest products that can be added in one click are taken.
	 *
	 * @param int[] $except
	 * @return array<int,array{id:int,name:string,price:string,was:string,image:string,permalink:string,amount:float}>
	 */
	public function sample( int $count, array $except = array() ): array {
		if ( $count < 1 || ! function_exists( 'wc_get_products' ) ) {
			return array();
		}
		$ids = (array) wc_get_products(
			array(
				'status'  => 'publish',
				'limit'   => $count + count( $except ) + 6,
				'orderby' => 'date',
				'order'   => 'DESC',
				'return'  => 'ids',
			)
		);
		$out = array();
		foreach ( array_map( 'intval', $ids ) as $id ) {
			if ( count( $out ) >= $count || in_array( $id, $except, true ) ) {
				continue;
			}
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || ! $this->addable( $product ) ) {
				continue;
			}
			$out[] = $this->card( $product ) + array( 'amount' => (float) wc_get_price_to_display( $product ) );
		}
		return $out;
	}

	/** @return array<int,array{id:int,name:string,price:string,image:string,permalink:string}> */
	public function items( int $count, string $kind, int $except = 0 ): array {
		$cart     = WC()->cart ? WC()->cart->get_cart() : array();
		$in_cart  = array();
		$cross    = array();
		$cats     = array();
		foreach ( $cart as $line ) {
			$product = $line['data'] ?? null;
			if ( ! $product instanceof \WC_Product ) {
				continue;
			}
			$in_cart[] = $product->get_id();
			$parent    = $product->get_parent_id() ? wc_get_product( $product->get_parent_id() ) : $product;
			if ( $parent instanceof \WC_Product ) {
				$in_cart = array_merge( $in_cart, array( $parent->get_id() ) );
				$cross   = array_merge( $cross, $parent->get_cross_sell_ids() );
				$cats    = array_merge( $cats, $parent->get_category_ids() );
			}
		}
		if ( ! $in_cart ) {
			return array();
		}
		if ( $except ) {
			$in_cart[] = $except;
		}
		$ids = CartDrawerSettings::SUGGEST_CROSS === $kind ? array_map( 'intval', $cross ) : array();
		if ( CartDrawerSettings::SUGGEST_LIKE === $kind && $cats ) {
			// wc_get_products' "category" is matched by slug, not term id: resolve the cart's category ids.
			$slugs = array();
			foreach ( array_unique( array_map( 'intval', $cats ) ) as $cat_id ) {
				$term = $cat_id ? get_term( $cat_id, 'product_cat' ) : null;
				if ( $term instanceof \WP_Term ) {
					$slugs[] = $term->slug;
				}
			}
			$ids = $slugs ? wc_get_products(
				array(
					'status'   => 'publish',
					'limit'    => $count + count( $in_cart ) + 4,
					'exclude'  => array_values( array_unique( $in_cart ) ),
					'category' => array_values( array_unique( $slugs ) ),
					'orderby'  => 'popularity',
					'return'   => 'ids',
					'category_operator' => 'IN',
				)
			) : array();
		}
		$out = array();
		foreach ( array_values( array_unique( array_map( 'intval', (array) $ids ) ) ) as $id ) {
			if ( count( $out ) >= $count || in_array( $id, $in_cart, true ) ) {
				continue;
			}
			$product = wc_get_product( $id );
			if ( ! $product instanceof \WC_Product || ! $this->addable( $product ) ) {
				continue;
			}
			$out[] = $this->card( $product );
		}
		return $out;
	}
}
