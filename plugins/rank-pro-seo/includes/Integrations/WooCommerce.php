<?php
/**
 * WooCommerce integration.
 *
 * @package RankProSEO
 */

namespace RankProSEO\Integrations;

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Product SEO helpers.
 */
final class WooCommerce {
	/**
	 * Hook integration.
	 *
	 * @return void
	 */
	public static function hooks(): void {
		if ( ! class_exists( 'WooCommerce' ) || ! rank_pro_seo_is_module_enabled( 'woocommerce' ) ) {
			return;
		}

		add_filter( 'rank_pro_seo_schema', array( self::class, 'product_schema' ) );
	}

	/**
	 * Add product fields to schema graph.
	 *
	 * @param array<string,mixed> $schema Schema.
	 * @return array<string,mixed>
	 */
	public static function product_schema( array $schema ): array {
		if ( ! is_singular( 'product' ) || ! function_exists( 'wc_get_product' ) ) {
			return $schema;
		}

		$product = wc_get_product( get_the_ID() );
		if ( ! $product ) {
			return $schema;
		}

		$schema['@graph'][] = array(
			'@type'       => 'Product',
			'@id'         => get_permalink() . '#product',
			'name'        => $product->get_name(),
			'description' => wp_strip_all_tags( $product->get_short_description() ?: $product->get_description() ),
			'sku'         => $product->get_sku(),
			'offers'      => array(
				'@type'         => 'Offer',
				'price'         => $product->get_price(),
				'priceCurrency' => get_woocommerce_currency(),
				'availability'  => $product->is_in_stock() ? 'https://schema.org/InStock' : 'https://schema.org/OutOfStock',
				'url'           => get_permalink(),
			),
		);

		return $schema;
	}
}
