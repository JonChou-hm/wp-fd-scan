<?php
defined( 'ABSPATH' ) || exit;

class OF4301_WooCommerce {

	/**
	 * Try to find a meaningful redirect target for a WooCommerce 404.
	 * Priority: custom rule (already checked) → variant → deleted product → shop.
	 */
	public static function resolve( string $url ): string {
		if ( ! class_exists( 'WooCommerce' ) ) {
			return '';
		}

		$path = wp_parse_url( $url, PHP_URL_PATH );
		if ( ! $path ) {
			return '';
		}

		// 1. Feature #10 — Check if URL looks like a product variation.
		if ( get_option( 'of4301_wc_variant_redirect', '1' ) ) {
			$variant_dest = self::resolve_variation( $path );
			if ( $variant_dest ) {
				return $variant_dest;
			}
		}

		// 2. Check if path looks like a product URL.
		$product_slug = self::extract_product_slug( $path );
		if ( $product_slug ) {
			$product = self::find_product_by_slug( $product_slug );
			if ( $product ) {
				// Product exists but trashed/private → redirect to its primary category.
				$cats = wc_get_product_term_ids( $product->get_id(), 'product_cat' );
				if ( $cats ) {
					$term = get_term( reset( $cats ), 'product_cat' );
					if ( $term && ! is_wp_error( $term ) ) {
						return (string) get_term_link( $term );
					}
				}
				return wc_get_page_permalink( 'shop' ) ?: get_home_url();
			}
		}

		// 3. If URL starts with shop base → redirect to shop.
		$shop_page = wc_get_page_permalink( 'shop' );
		if ( $shop_page ) {
			$shop_path = wp_parse_url( $shop_page, PHP_URL_PATH );
			if ( $shop_path && str_starts_with( $path, $shop_path ) ) {
				return $shop_page;
			}
		}

		return '';
	}

	/**
	 * Feature #10 — Detect variation URLs and redirect to parent product.
	 *
	 * WooCommerce variations don't have their own URLs by default, but some
	 * themes/plugins create URLs like:
	 *   /product/moj-produkt/?attribute_pa_color=red
	 *   /product/moj-produkt/variation/123/
	 *
	 * We also handle the case where a variation was the only product with a
	 * certain attribute slug in the URL (e.g. from an old permalink structure).
	 */
	private static function resolve_variation( string $path ): string {
		// Pattern: /product-base/{slug}/variation/{id}/
		$product_base = get_option( 'woocommerce_product_url_base', 'product' );
		$variation_pattern = '#^/' . preg_quote( $product_base, '#' ) . '/([^/]+)/variation/(\d+)/?$#i';

		if ( preg_match( $variation_pattern, $path, $m ) ) {
			$variation_id = (int) $m[2];
			$variation    = wc_get_product( $variation_id );

			if ( $variation && $variation->get_type() === 'variation' ) {
				$parent = wc_get_product( $variation->get_parent_id() );
				if ( $parent && $parent->is_visible() ) {
					return (string) $parent->get_permalink();
				}
			}

			// Variation deleted or parent not visible → try by slug.
			$product = self::find_product_by_slug( $m[1] );
			if ( $product ) {
				return (string) get_permalink( $product->get_id() );
			}
		}

		// Pattern: variation as a direct post (some plugins create variation posts).
		if ( preg_match( '#^/' . preg_quote( $product_base, '#' ) . '/([^/]+)/?$#i', $path, $m ) ) {
			// Check if there's a variation post type with this slug.
			$var_posts = get_posts( [
				'post_type'   => 'product_variation',
				'name'        => $m[1],
				'post_status' => [ 'publish', 'private', 'trash' ],
				'numberposts' => 1,
			] );
			if ( $var_posts ) {
				$parent_id = wp_get_post_parent_id( $var_posts[0]->ID );
				if ( $parent_id ) {
					$parent = wc_get_product( $parent_id );
					if ( $parent ) {
						return (string) $parent->get_permalink();
					}
				}
			}
		}

		return '';
	}

	private static function extract_product_slug( string $path ): string {
		$product_base = get_option( 'woocommerce_product_url_base', 'product' );
		$pattern      = '#^/' . preg_quote( $product_base, '#' ) . '/([^/]+)/?#';
		if ( preg_match( $pattern, $path, $m ) ) {
			return $m[1];
		}
		return '';
	}

	private static function find_product_by_slug( string $slug ): ?\WC_Product {
		$posts = get_posts( [
			'post_type'   => 'product',
			'name'        => $slug,
			'post_status' => [ 'publish', 'draft', 'trash', 'private' ],
			'numberposts' => 1,
		] );
		if ( $posts ) {
			return wc_get_product( $posts[0]->ID ) ?: null;
		}
		return null;
	}
}
