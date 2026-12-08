<?php
/**
 * The one REST route: a read-only, paginated product list.
 *
 * @package Feedsmith_Product_Feed
 */

defined( 'ABSPATH' ) || exit;

const FEEDSMITH_PER_PAGE_DEFAULT = 250;
const FEEDSMITH_PER_PAGE_MAX     = 1000;
const FEEDSMITH_PAGE_MAX         = 1000000;
const FEEDSMITH_BATCH            = 100;

/**
 * Register GET /feedsmith/v1/products.
 */
function feedsmith_register_route() {
	register_rest_route(
		'feedsmith/v1',
		'/products',
		array(
			'methods'             => WP_REST_Server::READABLE,
			'callback'            => 'feedsmith_get_products',
			'permission_callback' => 'feedsmith_check_key',
			'show_in_index'       => false,
			'args'                => array(
				'page'     => array(
					'default'           => 1,
					'sanitize_callback' => 'absint',
				),
				'per_page' => array(
					'default'           => FEEDSMITH_PER_PAGE_DEFAULT,
					'sanitize_callback' => 'absint',
				),
			),
		)
	);
}
add_action( 'rest_api_init', 'feedsmith_register_route' );

/**
 * Stop page caches and CDNs storing feed responses, which are authenticated by a header.
 *
 * @param WP_HTTP_Response $response Response.
 * @param WP_REST_Server   $server   Server.
 * @param WP_REST_Request  $request  Request.
 * @return WP_HTTP_Response
 */
function feedsmith_no_store( $response, $server, $request ) {
	if ( $response instanceof WP_HTTP_Response && FEEDSMITH_ROUTE === $request->get_route() ) {
		$response->header( 'Cache-Control', 'no-store, private' );
	}
	return $response;
}
add_filter( 'rest_post_dispatch', 'feedsmith_no_store', 10, 3 );

/**
 * Route callback.
 *
 * @param WP_REST_Request $request Request.
 * @return WP_REST_Response
 */
function feedsmith_get_products( $request ) {
	$page     = min( FEEDSMITH_PAGE_MAX, max( 1, (int) $request['page'] ) );
	$per_page = min( FEEDSMITH_PER_PAGE_MAX, max( 1, (int) $request['per_page'] ) );

	$query = wc_get_products(
		array(
			'status'     => 'publish',
			'type'       => array( 'simple', 'external', 'variation' ),
			'visibility' => 'catalog',
			'orderby'    => 'ID',
			'order'      => 'ASC',
			'limit'      => $per_page,
			'page'       => $page,
			'paginate'   => true,
			'return'     => 'ids',
		)
	);

	$settings = feedsmith_settings();
	$items    = array();
	foreach ( array_chunk( $query->products, FEEDSMITH_BATCH ) as $ids ) {
		// Posts, terms and meta for the batch and its parents in a few queries, not one set per product.
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $ids );
		}
		$with_parents = array_values( array_unique( array_filter( array_merge( $ids, array_map( 'wp_get_post_parent_id', $ids ) ) ) ) );
		if ( function_exists( '_prime_post_caches' ) ) {
			_prime_post_caches( $with_parents );
		}
		update_meta_cache( 'post', $with_parents );

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			$item    = $product ? feedsmith_item( $product, $settings ) : null;
			if ( null !== $item ) {
				$items[] = $item;
			}
		}
		// Runtime cache only: a shared persistent cache is left alone.
		if ( function_exists( 'wp_cache_supports' ) && wp_cache_supports( 'flush_runtime' ) ) {
			wp_cache_flush_runtime();
		}
	}

	$response = new WP_REST_Response(
		array(
			'products'           => $items,
			'page'               => $page,
			'pages'              => (int) $query->max_num_pages,
			'total'              => (int) $query->total,
			'prices_include_tax' => wc_prices_include_tax(),
		)
	);
	$response->header( 'X-WP-Total', (string) (int) $query->total );
	$response->header( 'X-WP-TotalPages', (string) (int) $query->max_num_pages );
	return $response;
}

/**
 * Build one feed item, or null when the product (or its parent) is not public.
 *
 * @param WC_Product $product  Simple product or variation.
 * @param array      $settings Result of feedsmith_settings().
 * @return array|null
 */
function feedsmith_item( $product, $settings ) {
	static $parents = array();

	$parent_id = $product instanceof WC_Product_Variation ? $product->get_parent_id() : 0;
	if ( $parent_id ) {
		if ( ! array_key_exists( $parent_id, $parents ) ) {
			$parent                = wc_get_product( $parent_id );
			$parents[ $parent_id ] = $parent ? feedsmith_shared_data( $parent, $settings ) : null;
		}
		$shared = $parents[ $parent_id ];
	} else {
		$shared = feedsmith_shared_data( $product, $settings );
	}
	if ( null === $shared ) {
		return null;
	}

	$meta = $shared['meta'];
	if ( $parent_id ) {
		// The variation's own fields win over the parent's.
		$meta = feedsmith_cap_meta( feedsmith_meta( $product->get_id(), $settings['meta_keys'] ) + $meta, $settings['meta_keys'] );
	}
	$dimensions = null;
	if ( $product->has_dimensions() ) {
		$dimensions = array(
			'length' => feedsmith_number( $product->get_length() ),
			'width'  => feedsmith_number( $product->get_width() ),
			'height' => feedsmith_number( $product->get_height() ),
			'unit'   => (string) get_option( 'woocommerce_dimension_unit' ),
		);
	}
	$shipping_class = (string) $product->get_shipping_class();
	$optional       = array();
	if ( $settings['cost'] ) {
		$optional['cost_of_goods'] = feedsmith_cost_of_goods( $product );
	}
	if ( $settings['sales'] ) {
		$optional['total_sales'] = $shared['total_sales'];
	}

	$regular     = (string) $product->get_regular_price();
	$description = (string) $product->get_description();
	$image       = wp_get_attachment_url( (int) $product->get_image_id() );
	$stock       = $product->managing_stock() ? $product->get_stock_quantity() : null;
	$gtin        = is_callable( array( $product, 'get_global_unique_id' ) ) ? (string) $product->get_global_unique_id() : '';
	$weight      = (string) $product->get_weight();
	$statuses    = array(
		'instock'     => 'in_stock',
		'onbackorder' => 'backorder',
	);
	$attributes  = array();
	foreach ( $shared['attributes'] as $name => $label ) {
		$value = feedsmith_text( $product->get_attribute( $name ) );
		if ( '' === $value && $parent_id ) {
			// A variation only holds its variation attributes; the parent's other attributes apply to it too.
			$value = $shared['fixed_attributes'][ $name ] ?? '';
		}
		if ( '' !== $value ) {
			$attributes[ $label ] = $value;
		}
	}

	return array(
		'id'                     => $product->get_id(),
		'item_group_id'          => $parent_id ? $parent_id : null,
		'sku'                    => (string) $product->get_sku(),
		'parent_sku'             => $parent_id ? $shared['sku'] : null,
		'parent_title'           => $parent_id ? $shared['title'] : null,
		'parent_link'            => $parent_id ? $shared['link'] : null,
		'title'                  => (string) $product->get_name(),
		'description'            => '' !== $description ? $description : $shared['description'],
		'short_description'      => $shared['short_description'],
		'link'                   => (string) $product->get_permalink(),
		'image_link'             => $image ? $image : null,
		'additional_image_links' => $shared['additional_image_links'],
		'price'                  => feedsmith_price( '' !== $regular ? $regular : $product->get_price() ),
		'sale_price'             => feedsmith_price( $product->get_sale_price() ),
		'sale_price_start'       => feedsmith_date( $product->get_date_on_sale_from() ),
		'sale_price_end'         => feedsmith_date( $product->get_date_on_sale_to() ),
		'currency'               => get_woocommerce_currency(),
		'availability'           => $statuses[ $product->get_stock_status() ] ?? 'out_of_stock',
		'stock_quantity'         => null === $stock ? null : wc_stock_amount( $stock ),
		'brand'                  => $shared['brand'],
		'gtin'                   => '' !== $gtin ? $gtin : null,
		'weight'                 => '' !== $weight ? $weight : null,
		'weight_unit'            => (string) get_option( 'woocommerce_weight_unit' ),
		'product_type'           => $shared['product_type'],
		'categories'             => $shared['categories'],
		'tags'                   => $shared['tags'],
		'attributes'             => (object) $attributes,
		'status'                 => $product->get_status(),
		'date_created'           => feedsmith_date( $product->get_date_created() ),
		'date_modified'          => feedsmith_date( $product->get_date_modified() ),
		'on_sale'                => (bool) $product->is_on_sale(),
		'tax_status'             => (string) $product->get_tax_status(),
		'tax_class'              => (string) $product->get_tax_class(),
		'shipping_class'         => '' !== $shipping_class ? $shipping_class : null,
		'dimensions'             => $dimensions,
		'average_rating'         => $shared['average_rating'],
		'review_count'           => $shared['review_count'],
		'featured'               => $shared['featured'],
		'catalog_visibility'     => $shared['catalog_visibility'],
		'meta'                   => (object) $meta,
	) + $optional;
}

/**
 * Data a variation shares with its parent, or null when the product is not
 * published, is password-protected or is hidden from the catalogue.
 *
 * @param WC_Product $product  Simple product or the parent of a variation.
 * @param array      $settings Result of feedsmith_settings().
 * @return array|null
 */
function feedsmith_shared_data( $product, $settings ) {
	$id = $product->get_id();
	if (
		'publish' !== $product->get_status()
		|| '' !== (string) get_post_field( 'post_password', $id, 'raw' )
		|| ! in_array( $product->get_catalog_visibility(), array( 'visible', 'catalog' ), true )
	) {
		return null;
	}

	$images = array();
	foreach ( array_slice( $product->get_gallery_image_ids(), 0, 10 ) as $image_id ) {
		$url = wp_get_attachment_url( (int) $image_id );
		if ( $url ) {
			$images[] = $url;
		}
	}

	$attributes = array();
	$fixed      = array();
	foreach ( $product->get_attributes() as $attribute ) {
		if ( $attribute instanceof WC_Product_Attribute ) {
			$attributes[ $attribute->get_name() ] = feedsmith_text( wc_attribute_label( $attribute->get_name(), $product ) );
			if ( ! $attribute->get_variation() ) {
				$fixed[ $attribute->get_name() ] = feedsmith_text( $product->get_attribute( $attribute->get_name() ) );
			}
		}
	}

	$categories = feedsmith_category_paths( $id );
	$brands     = taxonomy_exists( 'product_brand' ) ? feedsmith_term_names( $id, 'product_brand' ) : array();
	$brand      = $brands ? $brands[0] : feedsmith_text( $product->get_attribute( 'brand' ) );
	$reviews    = (int) $product->get_review_count();

	return array(
		'sku'                    => (string) $product->get_sku(),
		'title'                  => (string) $product->get_name(),
		'link'                   => (string) $product->get_permalink(),
		'average_rating'         => $reviews ? (string) wc_format_decimal( $product->get_average_rating(), 2 ) : null,
		'review_count'           => $reviews,
		'featured'               => (bool) $product->get_featured(),
		'catalog_visibility'     => (string) $product->get_catalog_visibility(),
		'total_sales'            => (int) $product->get_total_sales(),
		'meta'                   => feedsmith_meta( $id, $settings['meta_keys'] ),
		'description'            => (string) $product->get_description(),
		'short_description'      => (string) $product->get_short_description(),
		'additional_image_links' => $images,
		'brand'                  => '' !== $brand ? $brand : null,
		'product_type'           => $categories ? $categories[0] : null,
		'categories'             => $categories,
		'tags'                   => feedsmith_term_names( $id, 'product_tag' ),
		'attributes'             => $attributes,
		'fixed_attributes'       => $fixed,
	);
}

/**
 * Category paths ("Parent > Child") for a product, deepest first.
 *
 * @param int $product_id Product ID.
 * @return string[]
 */
function feedsmith_category_paths( $product_id ) {
	$terms = get_the_terms( $product_id, 'product_cat' );
	$paths = array();
	foreach ( is_array( $terms ) ? $terms : array() as $term ) {
		$names = array();
		foreach ( array_reverse( get_ancestors( $term->term_id, 'product_cat', 'taxonomy' ) ) as $ancestor_id ) {
			$ancestor = get_term( $ancestor_id, 'product_cat' );
			if ( $ancestor instanceof WP_Term ) {
				$names[] = feedsmith_text( $ancestor->name );
			}
		}
		$names[] = feedsmith_text( $term->name );
		$paths[] = array( count( $names ), implode( ' > ', $names ) );
	}
	usort(
		$paths,
		function ( $a, $b ) {
			return $b[0] <=> $a[0];
		}
	);
	return array_column( $paths, 1 );
}

/**
 * Term names for a product in one taxonomy.
 *
 * @param int    $product_id Product ID.
 * @param string $taxonomy   Taxonomy.
 * @return string[]
 */
function feedsmith_term_names( $product_id, $taxonomy ) {
	$terms = get_the_terms( $product_id, $taxonomy );
	return is_array( $terms ) ? array_map( 'feedsmith_text', wp_list_pluck( $terms, 'name' ) ) : array();
}

/**
 * Term names and labels are stored with HTML entities; JSON wants plain text.
 *
 * @param string $value Stored text.
 * @return string
 */
function feedsmith_text( $value ) {
	return html_entity_decode( (string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
}

/**
 * Price as a decimal string, or null when unset.
 *
 * @param string|float|null $value Raw price.
 * @return string|null
 */
function feedsmith_price( $value ) {
	return '' === (string) $value ? null : (string) wc_format_decimal( $value, wc_get_price_decimals() );
}

/**
 * Weight or dimension as stored, or null when unset.
 *
 * @param string|float|null $value Raw value.
 * @return string|null
 */
function feedsmith_number( $value ) {
	return '' === (string) $value ? null : (string) $value;
}

/**
 * Date as ISO 8601 UTC, or null.
 *
 * @param DateTimeInterface|null $date Date.
 * @return string|null
 */
function feedsmith_date( $date ) {
	return $date instanceof DateTimeInterface ? gmdate( 'Y-m-d\TH:i:s\Z', $date->getTimestamp() ) : null;
}
