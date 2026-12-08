<?php

namespace ChatmanDesign\JustAskWP\Integrations;
use ChatmanDesign\JustAskWP\Core;

class WooCommerceIntegration {

	public static function init(): void {
		\add_action( 'plugins_loaded', [ __CLASS__, 'on_plugins_loaded' ] );
	}

	public static function on_plugins_loaded(): void {
		if ( class_exists( 'WooCommerce' ) ) {
			\add_filter( Core::prefix( 'post_export_data' ), [ __CLASS__, 'on_post_export_data' ] );
			\add_filter( Core::prefix( 'query_posts_to_export_post_types' ), [ __CLASS__, 'on_query_posts_to_export_post_types' ] );
		}
	} // on_plugins_loaded()

	public static function on_post_export_data( array $data ): array {
		if ( \get_post_type() === 'product' || \get_post_type() === 'product_variation' ) {
			$product = \wc_get_product( \get_the_ID() );
			if ( $product ) {
				$data['sku']   = $product->get_sku();
				$data['price'] = $product->get_price();

				if ( $product->is_on_sale() ) {
					$data['on_sale']       = true;
					$data['regular_price'] = $product->get_regular_price();
					$data['sale_price']    = $product->get_sale_price();
				}

				$manage_stock = get_option( 'woocommerce_manage_stock' );
				if ( $manage_stock === 'yes' ) {
					$data['stock_status'] = $product->get_stock_status();
				}

				if ( class_exists( 'WC_Brands' ) ) {
					$brand = wp_get_post_terms(
						\get_the_ID(),
						'product_brand',
						[
							'fields' => 'names',
							'number' => 1,
						]
					);
					if ( ! empty( $brand ) ) {
						$data['brand'] = $brand[0];
					}
				}

				if ( \function_exists( 'wc_display_product_attributes' ) ) {
					\ob_start();
					wc_display_product_attributes( $product );
					$data['additional_info'] = \ob_get_clean();
				}

				Core::log( 'WC addl_info', $data );

			} // if product
		} // if type == product

		return $data;
	} // on_post_export_data()

	public static function on_query_posts_to_export_post_types( array $post_types ): array {
		if ( \in_array( 'product', $post_types, true ) ) {
			$post_types[] = 'product_variation';
		}

		return $post_types;
	}
} // class
