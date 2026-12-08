<?php
namespace ProdScribe_AI\WooCommerce;

/**
 * Class ProductData
 *
 * Retrieves product data for AI context.
 */
class ProductData {

	/**
	 * Get product data by ID.
	 *
	 * @param int $product_id Product ID.
	 * @return array Product data.
	 */
	public function get_product_data( $product_id ) {
		$product = wc_get_product( $product_id );

		if ( ! $product ) {
			return [];
		}

		$data = [
			'title'     => $product->get_name(),
			'image_url' => get_the_post_thumbnail_url( $product_id, 'full' ),
		];

		$category_ids = $product->get_category_ids();
		if ( ! empty( $category_ids ) ) {
			$term = get_term( $category_ids[0], 'product_cat' );
			if ( $term && ! is_wp_error( $term ) ) {
				$data['category'] = $term->name;
			}
		}

		// attributes
		$attributes = [];
		foreach ( $product->get_attributes() as $attribute ) {
			if ( $attribute->is_taxonomy() ) {
				$terms = wc_get_product_terms( $product_id, $attribute->get_name(), [ 'fields' => 'names' ] );
				$value = implode( ', ', $terms );
			} else {
				$value = $attribute->get_options();
				$value = is_array( $value ) ? implode( ', ', $value ) : $value;
			}
			$attributes[] = $attribute->get_name() . ': ' . $value;
		}
		$data['attributes'] = implode( "\n", $attributes );

		return $data;
	}
}
