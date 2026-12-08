<?php
/**
 * Product Query abstraction.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Product_Query', false ) ) {

/**
 * Class Product_Query
 */
class Product_Query {

	/**
	 * Get products with filters and pagination.
	 *
	 * @param array $args Query arguments.
	 * @return array Formatted product response.
	 */
	public static function get_products( $args = array() ) {
		$defaults = array(
			'page'         => 1,
			'per_page'     => absint( get_option( 'bajbulk_products_per_page', 25 ) ),
			'search'       => '',
			'sku'          => '',
			'category'     => '',
			'tag'          => '',
			'status'       => '',
			'type'         => '',
			'stock_status' => '',
			'featured'     => '',
			'price_min'    => '',
			'price_max'    => '',
			'stock_min'    => '',
			'stock_max'    => '',
			'date_from'    => '',
			'date_to'      => '',
			'orderby'      => 'date',
			'order'        => 'DESC',
		);

		$args = wp_parse_args( $args, $defaults );

		$query_args = array(
			'limit'    => $args['per_page'],
			'page'     => $args['page'],
			'orderby'  => $args['orderby'],
			'order'    => $args['order'],
			'paginate' => true,
		);

		// Status filter.
		if ( ! empty( $args['status'] ) ) {
			$query_args['status'] = $args['status'];
		} else {
			$query_args['status'] = array( 'publish', 'draft', 'pending', 'private' );
		}

		// Type filter.
		if ( ! empty( $args['type'] ) ) {
			$query_args['type'] = $args['type'];
		}

		// Stock status filter.
		if ( ! empty( $args['stock_status'] ) ) {
			$query_args['stock_status'] = $args['stock_status'];
		}

		// Search filter.
		if ( ! empty( $args['search'] ) ) {
			$query_args['s'] = $args['search'];
		}

		// Category filter.
		if ( ! empty( $args['category'] ) ) {
			$query_args['category'] = array( $args['category'] );
		}

		// Tag filter.
		if ( ! empty( $args['tag'] ) ) {
			$query_args['tag'] = array( $args['tag'] );
		}

		// Featured filter.
		if ( '' !== $args['featured'] ) {
			$query_args['featured'] = ( '1' === (string) $args['featured'] || 'yes' === $args['featured'] );
		}

		// Price range filter.
		if ( '' !== $args['price_min'] || '' !== $args['price_max'] ) {
			$price_query = array( 'relation' => 'AND' );
			if ( '' !== $args['price_min'] ) {
				$price_query[] = array(
					'key'     => '_price',
					'value'   => (float) $args['price_min'],
					'compare' => '>=',
					'type'    => 'NUMERIC',
				);
			}
			if ( '' !== $args['price_max'] ) {
				$price_query[] = array(
					'key'     => '_price',
					'value'   => (float) $args['price_max'],
					'compare' => '<=',
					'type'    => 'NUMERIC',
				);
			}
			$query_args['meta_query'] = $price_query;
		}

		// Stock range filter.
		if ( '' !== $args['stock_min'] || '' !== $args['stock_max'] ) {
			$stock_query = array( 'relation' => 'AND' );
			if ( '' !== $args['stock_min'] ) {
				$stock_query[] = array(
					'key'     => '_stock',
					'value'   => (int) $args['stock_min'],
					'compare' => '>=',
					'type'    => 'NUMERIC',
				);
			}
			if ( '' !== $args['stock_max'] ) {
				$stock_query[] = array(
					'key'     => '_stock',
					'value'   => (int) $args['stock_max'],
					'compare' => '<=',
					'type'    => 'NUMERIC',
				);
			}
			if ( isset( $query_args['meta_query'] ) ) {
				$query_args['meta_query'][] = $stock_query;
			} else {
				$query_args['meta_query'] = $stock_query;
			}
		}

		// SKU search.
		if ( ! empty( $args['sku'] ) ) {
			$query_args['sku'] = $args['sku'];
		}

		// Date filters.
		if ( ! empty( $args['date_from'] ) || ! empty( $args['date_to'] ) ) {
			$date_query = array();
			if ( ! empty( $args['date_from'] ) ) {
				$date_query['after'] = $args['date_from'] . ' 00:00:00';
			}
			if ( ! empty( $args['date_to'] ) ) {
				$date_query['before'] = $args['date_to'] . ' 23:59:59';
			}
			$query_args['date_query'] = array( $date_query );
		}

		$results  = wc_get_products( $query_args );
		$products = array();

		if ( ! empty( $results->products ) ) {
			foreach ( $results->products as $product ) {
				$products[] = self::format_product( $product );
			}
		}

		return array(
			'products' => $products,
			'total'    => isset( $results->total ) ? $results->total : count( $products ),
			'pages'    => isset( $results->max_num_pages ) ? $results->max_num_pages : 1,
			'page'     => absint( $args['page'] ),
			'per_page' => absint( $args['per_page'] ),
		);
	}

	/**
	 * Format a WooCommerce product object for JSON response.
	 *
	 * @param \WC_Product $product Product object.
	 * @return array
	 */
	public static function format_product( $product ) {
		$id           = $product->get_id();
		$image_id     = $product->get_image_id();
		$image_url    = $image_id ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : wc_placeholder_img_src();
		$categories   = wp_get_post_terms( $id, 'product_cat', array( 'fields' => 'id=>name' ) );
		$tags         = wp_get_post_terms( $id, 'product_tag', array( 'fields' => 'id=>name' ) );

		$data = array(
			'id'                => $id,
			'name'              => $product->get_name(),
			'slug'              => $product->get_slug(),
			'type'              => $product->get_type(),
			'status'            => $product->get_status(),
			'sku'               => $product->get_sku(),
			'regular_price'     => $product->get_regular_price(),
			'sale_price'        => $product->get_sale_price(),
			'price'             => $product->get_price(),
			'manage_stock'      => $product->get_manage_stock(),
			'stock_quantity'    => $product->get_stock_quantity(),
			'stock_status'      => $product->get_stock_status(),
			'image_url'         => $image_url,
			'categories'        => is_array( $categories ) ? array_values( $categories ) : array(),
			'category_ids'      => is_array( $categories ) ? array_keys( $categories ) : array(),
			'tags'              => is_array( $tags ) ? array_values( $tags ) : array(),
			'tag_ids'           => is_array( $tags ) ? array_keys( $tags ) : array(),
			'featured'          => $product->is_featured(),
			'weight'            => $product->get_weight(),
			'length'            => $product->get_length(),
			'width'             => $product->get_width(),
			'height'            => $product->get_height(),
			'short_description' => $product->get_short_description(),
			'edit_url'          => get_edit_post_link( $id, 'raw' ),
			'view_url'          => get_permalink( $id ),
			'is_variable'       => $product->is_type( 'variable' ),
			'variations'        => array(),
		);

		// Include variations if variable.
		if ( $product->is_type( 'variable' ) ) {
			$variation_ids = $product->get_children();
			foreach ( $variation_ids as $var_id ) {
				$variation = wc_get_product( $var_id );
				if ( $variation ) {
					$data['variations'][] = array(
						'id'             => $var_id,
						'name'           => $variation->get_name(),
						'sku'            => $variation->get_sku(),
						'regular_price'  => $variation->get_regular_price(),
						'sale_price'     => $variation->get_sale_price(),
						'price'          => $variation->get_price(),
						'stock_quantity' => $variation->get_stock_quantity(),
						'stock_status'   => $variation->get_stock_status(),
						'attributes'     => $variation->get_attributes(),
					);
				}
			}
		}

		return $data;
	}

	/**
	 * Get live product count statistics for dashboard.
	 *
	 * @return array
	 */
	public static function get_product_counts() {
		global $wpdb;

		$counts              = wp_count_posts( 'product' );
		$low_stock_threshold = absint( get_option( 'bajbulk_low_stock_threshold', 5 ) );

		$on_sale_ids = wc_get_product_ids_on_sale();

		// Accurate SQL count for Low Stock products (stock > 0 and stock <= threshold)
		$sql_low_stock = "
			SELECT COUNT(DISTINCT p.ID) 
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm_stock ON (p.ID = pm_stock.post_id AND pm_stock.meta_key = '_stock')
			INNER JOIN {$wpdb->postmeta} pm_status ON (p.ID = pm_status.post_id AND pm_status.meta_key = '_stock_status')
			INNER JOIN {$wpdb->postmeta} pm_manage ON (p.ID = pm_manage.post_id AND pm_manage.meta_key = '_manage_stock')
			WHERE p.post_type IN ('product', 'product_variation')
			  AND p.post_status IN ('publish', 'draft', 'pending', 'private')
			  AND pm_manage.meta_value = 'yes'
			  AND pm_status.meta_value = 'instock'
			  AND CAST(pm_stock.meta_value AS SIGNED) > 0
			  AND CAST(pm_stock.meta_value AS SIGNED) <= %d
		";
		$low_stock_count = (int) $wpdb->get_var( $wpdb->prepare( $sql_low_stock, $low_stock_threshold ) );

		// Accurate SQL count for Out of Stock products
		$sql_out_of_stock = "
			SELECT COUNT(DISTINCT p.ID)
			FROM {$wpdb->posts} p
			INNER JOIN {$wpdb->postmeta} pm_status ON (p.ID = pm_status.post_id AND pm_status.meta_key = '_stock_status')
			WHERE p.post_type IN ('product', 'product_variation')
			  AND p.post_status IN ('publish', 'draft', 'pending', 'private')
			  AND pm_status.meta_value = 'outofstock'
		";
		$out_of_stock_count = (int) $wpdb->get_var( $sql_out_of_stock );

		$total = ( isset( $counts->publish ) ? (int) $counts->publish : 0 )
			+ ( isset( $counts->draft ) ? (int) $counts->draft : 0 )
			+ ( isset( $counts->pending ) ? (int) $counts->pending : 0 )
			+ ( isset( $counts->private ) ? (int) $counts->private : 0 );

		return array(
			'total'        => $total,
			'publish'      => isset( $counts->publish ) ? (int) $counts->publish : 0,
			'published'    => isset( $counts->publish ) ? (int) $counts->publish : 0,
			'draft'        => isset( $counts->draft ) ? (int) $counts->draft : 0,
			'pending'      => isset( $counts->pending ) ? (int) $counts->pending : 0,
			'low_stock'    => $low_stock_count,
			'out_of_stock' => $out_of_stock_count,
			'on_sale'      => is_array( $on_sale_ids ) ? count( $on_sale_ids ) : 0,
		);
	}

	/**
	 * Get categories taxonomy list.
	 *
	 * @return array
	 */
	public static function get_categories() {
		$terms = get_terms( array(
			'taxonomy'   => 'product_cat',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		) );

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$categories = array();
		foreach ( $terms as $term ) {
			$categories[] = array(
				'id'     => $term->term_id,
				'name'   => $term->name,
				'slug'   => $term->slug,
				'parent' => $term->parent,
				'count'  => $term->count,
			);
		}

		return $categories;
	}

	/**
	 * Get tags taxonomy list.
	 *
	 * @return array
	 */
	public static function get_tags() {
		$terms = get_terms( array(
			'taxonomy'   => 'product_tag',
			'hide_empty' => false,
			'orderby'    => 'name',
			'order'      => 'ASC',
		) );

		if ( is_wp_error( $terms ) ) {
			return array();
		}

		$tags = array();
		foreach ( $terms as $term ) {
			$tags[] = array(
				'id'   => $term->term_id,
				'name' => $term->name,
				'slug' => $term->slug,
			);
		}

		return $tags;
	}
}
}
