<?php
/**
 * Product service — the shared read/write contract for Nextrays Bulk
 * Product Manager.
 *
 * FREE VERSION (wordpress.org): 10 editable fields — title, regular price,
 * sale price, SKU, stock quantity, stock status, categories, tags, featured
 * and status. Variable products expand to variation rows in the grid, and
 * the five pricing/inventory fields (regular price, sale price, SKU, stock
 * quantity, stock status) are editable on variations too — variation
 * editing is part of the free version. The Pro version adds the remaining
 * 12 fields (descriptions, manage stock, brands, visibility, weight,
 * dimensions, shipping class, tax class, featured image), bulk delete,
 * duplication, CSV import, undo and change history. Those features are
 * not present in this code at all — nothing here is locked or gated.
 *
 * All product data access goes through WooCommerce CRUD (wc_get_product /
 * setters / save()); product data is never written with direct postmeta
 * calls. The only direct SQL in this file reads the WooCommerce lookup
 * table (wp_wc_product_meta_lookup) for on-sale and price-range filtering,
 * which WC CRUD cannot express — always prepared.
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NXTBPM_Product_Service {

	// ------------------------------------------------------------------
	// Field definitions
	// ------------------------------------------------------------------

	/**
	 * Editable field definitions (free version: 10 fields).
	 *
	 * @return array [field_key => ['label'=>, 'type'=>, 'group'=>, 'applies_to'=>[]]]
	 */
	public static function get_editable_fields() {
		$parents    = array( 'simple', 'variable' );
		// Pricing/inventory fields also apply to variations: a variation
		// is a WC_Product_Variation, whose set_regular_price/set_sku/
		// set_stock_quantity setters work exactly like a parent's.
		// Title, categories, tags, featured and status genuinely do not
		// apply to variations (data-model fact, not a lock).
		$variations = array( 'simple', 'variable', 'variation' );

		return array(
			'title'          => array(
				'label'      => __( 'Title', 'nextrays-bulk-product-manager' ),
				'type'       => 'text',
				'group'      => 'general',
				'applies_to' => $parents,
			),
			'regular_price'  => array(
				'label'      => __( 'Regular price', 'nextrays-bulk-product-manager' ),
				'type'       => 'price',
				'group'      => 'pricing',
				'applies_to' => $variations,
			),
			'sale_price'     => array(
				'label'      => __( 'Sale price', 'nextrays-bulk-product-manager' ),
				'type'       => 'price',
				'group'      => 'pricing',
				'applies_to' => $variations,
			),
			'sku'            => array(
				'label'      => __( 'SKU', 'nextrays-bulk-product-manager' ),
				'type'       => 'text',
				'group'      => 'inventory',
				'applies_to' => $variations,
			),
			'stock_quantity' => array(
				'label'      => __( 'Stock quantity', 'nextrays-bulk-product-manager' ),
				'type'       => 'number',
				'group'      => 'inventory',
				'applies_to' => $variations,
			),
			'stock_status'   => array(
				'label'      => __( 'Stock status', 'nextrays-bulk-product-manager' ),
				'type'       => 'select',
				'group'      => 'inventory',
				'applies_to' => $variations,
			),
			'categories'     => array(
				'label'      => __( 'Categories', 'nextrays-bulk-product-manager' ),
				'type'       => 'multi',
				'group'      => 'taxonomy',
				'applies_to' => $parents,
			),
			'tags'           => array(
				'label'      => __( 'Tags', 'nextrays-bulk-product-manager' ),
				'type'       => 'multi',
				'group'      => 'taxonomy',
				'applies_to' => $parents,
			),
			'featured'       => array(
				'label'      => __( 'Featured', 'nextrays-bulk-product-manager' ),
				'type'       => 'checkbox',
				'group'      => 'general',
				'applies_to' => $parents,
			),
			'status'         => array(
				'label'      => __( 'Status', 'nextrays-bulk-product-manager' ),
				'type'       => 'select',
				'group'      => 'general',
				'applies_to' => $parents,
			),
		);
	}

	/**
	 * Valid stock statuses (slug => label).
	 *
	 * @return array
	 */
	public static function get_stock_statuses() {
		return array(
			'instock'     => __( 'In stock', 'nextrays-bulk-product-manager' ),
			'outofstock'  => __( 'Out of stock', 'nextrays-bulk-product-manager' ),
			'onbackorder' => __( 'On backorder', 'nextrays-bulk-product-manager' ),
		);
	}

	/**
	 * Valid product statuses (slug => label).
	 *
	 * @return array
	 */
	public static function get_statuses() {
		return array(
			'publish' => __( 'Published', 'nextrays-bulk-product-manager' ),
			'draft'   => __( 'Draft', 'nextrays-bulk-product-manager' ),
			'private' => __( 'Private', 'nextrays-bulk-product-manager' ),
			'pending' => __( 'Pending review', 'nextrays-bulk-product-manager' ),
		);
	}

	// ------------------------------------------------------------------
	// Field read / write
	// ------------------------------------------------------------------

	/**
	 * Get the value of one editable field for a product.
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $field   Field key.
	 * @return mixed Field value (arrays for multi fields), null for unknown fields.
	 */
	public static function get_field_value( $product, $field ) {
		switch ( $field ) {
			case 'title':
				return $product->get_name( 'edit' );
			case 'regular_price':
				return $product->get_regular_price( 'edit' );
			case 'sale_price':
				return $product->get_sale_price( 'edit' );
			case 'sku':
				return $product->get_sku( 'edit' );
			case 'stock_quantity':
				return $product->get_stock_quantity( 'edit' );
			case 'stock_status':
				return $product->get_stock_status( 'edit' );
			case 'categories':
				return array_map( 'absint', $product->get_category_ids( 'edit' ) );
			case 'tags':
				return array_map( 'absint', $product->get_tag_ids( 'edit' ) );
			case 'featured':
				return (bool) $product->get_featured( 'edit' );
			case 'status':
				return $product->get_status( 'edit' );
			default:
				return null;
		}
	}

	/**
	 * Set one editable field on a product object. Sanitises + validates.
	 * Does NOT save — the caller must call $product->save().
	 *
	 * @param WC_Product $product Product object.
	 * @param string     $field   Field key.
	 * @param mixed      $value   New value.
	 * @return true|WP_Error True on success, WP_Error on validation failure.
	 */
	public static function set_field_value( $product, $field, $value ) {
		$fields = self::get_editable_fields();
		if ( ! isset( $fields[ $field ] ) ) {
			return new WP_Error(
				'nxtbpm_unknown_field',
				sprintf(
					/* translators: %s: field key. */
					__( 'Unknown field "%s".', 'nextrays-bulk-product-manager' ),
					$field
				)
			);
		}
		if ( ! in_array( $product->get_type(), $fields[ $field ]['applies_to'], true ) ) {
			return new WP_Error(
				'nxtbpm_not_applicable',
				sprintf(
					/* translators: 1: field label, 2: product type. */
					__( 'Field "%1$s" does not apply to %2$s products.', 'nextrays-bulk-product-manager' ),
					$fields[ $field ]['label'],
					$product->get_type()
				)
			);
		}

		switch ( $field ) {
			case 'title':
				$value = sanitize_text_field( $value );
				if ( '' === $value ) {
					return new WP_Error( 'nxtbpm_invalid_value', __( 'Title cannot be empty.', 'nextrays-bulk-product-manager' ) );
				}
				$product->set_name( $value );
				break;

			case 'regular_price':
				$value = '' === $value || null === $value ? '' : trim( (string) $value );
				if ( '' !== $value ) {
					if ( ! is_numeric( $value ) || (float) $value < 0 ) {
						return new WP_Error( 'nxtbpm_invalid_value', __( 'Regular price must be a number of 0 or more.', 'nextrays-bulk-product-manager' ) );
					}
					$sale = $product->get_sale_price( 'edit' );
					if ( '' !== $sale && null !== $sale && (float) $sale >= (float) $value ) {
						return new WP_Error( 'nxtbpm_invalid_value', __( 'Regular price must be higher than the current sale price.', 'nextrays-bulk-product-manager' ) );
					}
					$value = wc_format_decimal( $value );
				}
				$product->set_regular_price( $value );
				break;

			case 'sale_price':
				$value = '' === $value || null === $value ? '' : trim( (string) $value );
				if ( '' !== $value ) {
					if ( ! is_numeric( $value ) || (float) $value < 0 ) {
						return new WP_Error( 'nxtbpm_invalid_value', __( 'Sale price must be a number of 0 or more.', 'nextrays-bulk-product-manager' ) );
					}
					$regular = $product->get_regular_price( 'edit' );
					if ( '' !== $regular && null !== $regular && (float) $value >= (float) $regular ) {
						return new WP_Error( 'nxtbpm_invalid_value', __( 'Sale price must be lower than the regular price.', 'nextrays-bulk-product-manager' ) );
					}
					$value = wc_format_decimal( $value );
				}
				$product->set_sale_price( $value );
				break;

			case 'sku':
				$value = sanitize_text_field( (string) $value );
				if ( '' !== $value && $value !== $product->get_sku( 'edit' ) && ! self::is_sku_unique( $product->get_id(), $value ) ) {
					return new WP_Error(
						'nxtbpm_invalid_value',
						sprintf(
							/* translators: %s: SKU. */
							__( 'SKU "%s" is already used by another product.', 'nextrays-bulk-product-manager' ),
							$value
						)
					);
				}
				$product->set_sku( $value );
				break;

			case 'stock_quantity':
				if ( '' === $value || null === $value ) {
					$product->set_stock_quantity( null );
					break;
				}
				if ( ! preg_match( '/^-?\d+$/', trim( (string) $value ) ) ) {
					return new WP_Error( 'nxtbpm_invalid_value', __( 'Stock quantity must be a whole number.', 'nextrays-bulk-product-manager' ) );
				}
				if ( (int) $value < 0 ) {
					return new WP_Error( 'nxtbpm_invalid_value', __( 'Stock quantity cannot be negative.', 'nextrays-bulk-product-manager' ) );
				}
				$product->set_stock_quantity( (int) $value );
				break;

			case 'stock_status':
				$value = sanitize_key( $value );
				if ( ! array_key_exists( $value, self::get_stock_statuses() ) ) {
					return new WP_Error( 'nxtbpm_invalid_value', __( 'Invalid stock status.', 'nextrays-bulk-product-manager' ) );
				}
				$product->set_stock_status( $value );
				break;

			case 'categories':
			case 'tags':
				$taxonomy = 'categories' === $field ? 'product_cat' : 'product_tag';
				$term_ids = self::sanitise_term_ids( $value, $taxonomy );
				if ( is_wp_error( $term_ids ) ) {
					return $term_ids;
				}
				if ( 'categories' === $field ) {
					$product->set_category_ids( $term_ids );
				} else {
					$product->set_tag_ids( $term_ids );
				}
				break;

			case 'featured':
				$product->set_featured( self::to_bool( $value ) );
				break;

			case 'status':
				$value = sanitize_key( $value );
				if ( ! array_key_exists( $value, self::get_statuses() ) ) {
					return new WP_Error( 'nxtbpm_invalid_value', __( 'Invalid product status.', 'nextrays-bulk-product-manager' ) );
				}
				$product->set_status( $value );
				break;
		}

		return true;
	}

	/**
	 * Check whether a SKU is unique across products and variations.
	 *
	 * @param int    $product_id Product ID to exclude from the check.
	 * @param string $sku        SKU to check.
	 * @return bool
	 */
	public static function is_sku_unique( $product_id, $sku ) {
		if ( function_exists( 'wc_product_has_unique_sku' ) ) {
			return wc_product_has_unique_sku( $product_id, $sku );
		}
		// Fallback for WooCommerce < 9.0: check the lookup table directly.
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$found  = $wpdb->get_var(
			$wpdb->prepare(
				"SELECT product_id FROM $lookup WHERE sku = %s AND product_id != %d LIMIT 1",
				$sku,
				$product_id
			)
		);
		return null === $found;
	}

	/**
	 * Sanitise a multi (term ID) value and verify every term exists.
	 *
	 * @param mixed  $value    Array of IDs, single ID, or comma-separated string.
	 * @param string $taxonomy Taxonomy slug.
	 * @return array|WP_Error Array of term IDs, or WP_Error.
	 */
	protected static function sanitise_term_ids( $value, $taxonomy ) {
		if ( '' === $value || null === $value ) {
			return array();
		}
		if ( ! is_array( $value ) ) {
			$value = explode( ',', (string) $value );
		}
		$term_ids = array();
		foreach ( $value as $term_id ) {
			$term_id = absint( $term_id );
			if ( $term_id <= 0 ) {
				continue;
			}
			if ( ! term_exists( $term_id, $taxonomy ) ) {
				return new WP_Error( 'nxtbpm_invalid_value', __( 'One of the selected terms does not exist.', 'nextrays-bulk-product-manager' ) );
			}
			$term_ids[] = $term_id;
		}
		return array_values( array_unique( $term_ids ) );
	}

	/**
	 * Coerce a loose input value to boolean.
	 *
	 * @param mixed $value Input value.
	 * @return bool
	 */
	protected static function to_bool( $value ) {
		if ( is_bool( $value ) ) {
			return $value;
		}
		if ( is_numeric( $value ) ) {
			return (int) $value > 0;
		}
		return in_array( strtolower( trim( (string) $value ) ), array( 'yes', 'true', 'on' ), true );
	}

	// ------------------------------------------------------------------
	// Snapshots (used by the bulk engine diff + CSV export)
	// ------------------------------------------------------------------

	/**
	 * Capture all editable field values for a product.
	 *
	 * @param int $product_id Product ID.
	 * @return array|WP_Error Snapshot array, or WP_Error when not found.
	 */
	public static function get_snapshot( $product_id ) {
		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			return new WP_Error( 'nxtbpm_not_found', __( 'Product not found.', 'nextrays-bulk-product-manager' ) );
		}
		return self::get_field_values( $product );
	}

	/**
	 * All applicable editable field values for one product object.
	 *
	 * @param WC_Product $product Product object.
	 * @return array
	 */
	protected static function get_field_values( $product ) {
		$values = array();
		foreach ( self::get_editable_fields() as $key => $def ) {
			if ( ! in_array( $product->get_type(), $def['applies_to'], true ) ) {
				continue;
			}
			$values[ $key ] = self::get_field_value( $product, $key );
		}
		return $values;
	}

	// ------------------------------------------------------------------
	// Grid rows
	// ------------------------------------------------------------------

	/**
	 * One product row for grid display.
	 *
	 * @param int $id Product ID.
	 * @return array|null Row array, or null when the product does not exist.
	 */
	public static function get_product_row( $id ) {
		$product = wc_get_product( $id );
		if ( ! $product ) {
			return null;
		}

		$type           = $product->get_type();
		$statuses       = self::get_statuses();
		$stock_statuses = self::get_stock_statuses();
		$image_id       = (int) $product->get_image_id( 'edit' );
		$image_url      = $image_id > 0 ? wp_get_attachment_image_url( $image_id, 'thumbnail' ) : false;
		if ( ! $image_url ) {
			$image_url = function_exists( 'wc_placeholder_img_src' ) ? wc_placeholder_img_src( 'thumbnail' ) : '';
		}
		$date_created = $product->get_date_created();
		$variations   = 'variable' === $type ? $product->get_children() : array();

		return array(
			'id'                 => $product->get_id(),
			'title'              => $product->get_name( 'edit' ),
			'sku'                => $product->get_sku( 'edit' ),
			'type'               => $type,
			'type_label'         => 'variable' === $type ? __( 'Variable', 'nextrays-bulk-product-manager' ) : ucfirst( $type ),
			'status'             => $product->get_status( 'edit' ),
			'status_label'       => isset( $statuses[ $product->get_status( 'edit' ) ] ) ? $statuses[ $product->get_status( 'edit' ) ] : $product->get_status( 'edit' ),
			'price_html'         => $product->get_price_html(),
			'regular_price'      => $product->get_regular_price( 'edit' ),
			'sale_price'         => $product->get_sale_price( 'edit' ),
			'price'              => $product->get_price( 'edit' ),
			'stock_quantity'     => $product->get_stock_quantity( 'edit' ),
			'stock_status'       => $product->get_stock_status( 'edit' ),
			'stock_status_label' => isset( $stock_statuses[ $product->get_stock_status( 'edit' ) ] ) ? $stock_statuses[ $product->get_stock_status( 'edit' ) ] : $product->get_stock_status( 'edit' ),
			'manage_stock'       => (bool) $product->get_manage_stock( 'edit' ),
			'featured'           => (bool) $product->get_featured( 'edit' ),
			'categories'         => self::term_list( $product->get_category_ids( 'edit' ), 'product_cat' ),
			'tags'               => self::term_list( $product->get_tag_ids( 'edit' ), 'product_tag' ),
			'image_id'           => $image_id,
			'image_url'          => $image_url,
			'variation_count'    => count( $variations ),
			'date_created'       => $date_created ? $date_created->date( 'Y-m-d' ) : '',
			'edit_url'           => get_edit_post_link( $product->get_id(), '' ),
			'view_url'           => $product->get_permalink(),
			'fields'             => self::get_field_values( $product ),
		);
	}

	/**
	 * Variation objects for a variable product.
	 *
	 * @param int $parent_id Variable product ID.
	 * @return WC_Product_Variation[]
	 */
	public static function get_variations( $parent_id ) {
		$product = wc_get_product( $parent_id );
		if ( ! $product || 'variable' !== $product->get_type() ) {
			return array();
		}
		$variations = array();
		foreach ( $product->get_children() as $variation_id ) {
			$variation = wc_get_product( $variation_id );
			if ( $variation ) {
				$variations[] = $variation;
			}
		}
		return $variations;
	}

	/**
	 * One variation row for the expandable variations sub-table.
	 * Only the five variation-applicable fields are editable here
	 * (regular price, sale price, SKU, stock quantity, stock status).
	 *
	 * @param WC_Product_Variation $variation Variation object.
	 * @return array
	 */
	public static function get_variation_row( $variation ) {
		$stock_statuses = self::get_stock_statuses();
		$attributes     = array();
		foreach ( (array) $variation->get_attributes( 'edit' ) as $name => $term_slug ) {
			$label = function_exists( 'wc_attribute_label' ) ? wc_attribute_label( $name ) : $name;
			$value = $variation->get_attribute( $name );
			$attributes[] = $label . ': ' . ( '' !== $value ? $value : __( 'Any', 'nextrays-bulk-product-manager' ) );
		}

		return array(
			'id'                 => $variation->get_id(),
			'parent_id'          => $variation->get_parent_id( 'edit' ),
			'attributes_label'   => $attributes ? implode( ', ', $attributes ) : sprintf(
				/* translators: %d: variation ID. */
				__( 'Variation #%d', 'nextrays-bulk-product-manager' ),
				$variation->get_id()
			),
			'sku'                => $variation->get_sku( 'edit' ),
			'regular_price'      => $variation->get_regular_price( 'edit' ),
			'sale_price'         => $variation->get_sale_price( 'edit' ),
			'stock_quantity'     => $variation->get_stock_quantity( 'edit' ),
			'stock_status'       => $variation->get_stock_status( 'edit' ),
			'stock_status_label' => isset( $stock_statuses[ $variation->get_stock_status( 'edit' ) ] ) ? $stock_statuses[ $variation->get_stock_status( 'edit' ) ] : $variation->get_stock_status( 'edit' ),
			'manage_stock'       => (bool) $variation->get_manage_stock( 'edit' ),
			'fields'             => self::get_field_values( $variation ),
		);
	}

	/**
	 * Term id/name/slug triples for a list of term IDs.
	 *
	 * @param array  $term_ids Term IDs.
	 * @param string $taxonomy Taxonomy slug.
	 * @return array
	 */
	protected static function term_list( $term_ids, $taxonomy ) {
		$list = array();
		foreach ( (array) $term_ids as $term_id ) {
			$term = get_term( $term_id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$list[] = array(
					'id'   => (int) $term->term_id,
					'name' => $term->name,
					'slug' => $term->slug,
				);
			}
		}
		return $list;
	}

	// ------------------------------------------------------------------
	// Search
	// ------------------------------------------------------------------

	/**
	 * Search products with filters.
	 *
	 * Supported $args: s (title OR SKU search), category, tag, brand
	 * (slug, ID, or array of either), type (simple/variable), stock_status,
	 * status, featured (bool), on_sale (bool), price_min, price_max,
	 * orderby (id|date|title|price|menu_order), order (ASC|DESC),
	 * page, per_page (-1 = all), fields ('ids'|'objects').
	 *
	 * @param array $args Search arguments.
	 * @return array ['products'=>[ids|objects], 'total'=>int, 'max_num_pages'=>int]
	 */
	public static function search_products( $args = array() ) {
		$args = wp_parse_args(
			$args,
			array(
				's'            => '',
				'category'     => '',
				'tag'          => '',
				'brand'        => '',
				'type'         => '',
				'stock_status' => '',
				'status'       => '',
				'featured'     => '',
				'on_sale'      => false,
				'price_min'    => '',
				'price_max'    => '',
				'orderby'      => 'date',
				'order'        => 'DESC',
				'page'         => 1,
				'per_page'     => 20,
				'fields'       => 'ids',
			)
		);

		$empty = array(
			'products'      => array(),
			'total'         => 0,
			'max_num_pages' => 0,
		);

		$page     = max( 1, (int) $args['page'] );
		$per_page = (int) $args['per_page'];
		if ( -1 !== $per_page ) {
			$per_page = max( 1, min( 100, $per_page ) );
		}
		$orderby = in_array( $args['orderby'], array( 'id', 'date', 'title', 'price', 'menu_order' ), true ) ? $args['orderby'] : 'date';
		$order   = 'ASC' === strtoupper( (string) $args['order'] ) ? 'ASC' : 'DESC';

		$query = array(
			'limit'    => $per_page,
			'page'     => $page,
			'paginate' => true,
			'return'   => 'objects' === $args['fields'] ? 'objects' : 'ids',
			'order'    => $order,
		);

		if ( '' !== $args['type'] ) {
			$query['type'] = sanitize_key( $args['type'] );
		}
		if ( '' !== $args['stock_status'] ) {
			$query['stock_status'] = sanitize_key( $args['stock_status'] );
		}
		if ( '' !== $args['status'] ) {
			$query['status'] = sanitize_key( $args['status'] );
		}
		if ( '' !== $args['featured'] && null !== $args['featured'] ) {
			$query['featured'] = (bool) $args['featured'];
		}

		// Taxonomy filters (category / tag / brand) via tax_query, which
		// WC passes through to WP_Query. Accepts slugs, IDs, or arrays.
		// The brand filter only runs when the product_brand taxonomy
		// actually exists (WooCommerce's own brands); this plugin never
		// registers that shared taxonomy itself.
		$taxonomies = array(
			'category' => 'product_cat',
			'tag'      => 'product_tag',
		);
		if ( taxonomy_exists( 'product_brand' ) ) {
			$taxonomies['brand'] = 'product_brand';
		}
		$tax_query = array();
		foreach ( $taxonomies as $arg_key => $taxonomy ) {
			if ( '' === $args[ $arg_key ] || null === $args[ $arg_key ] ) {
				continue;
			}
			$terms   = (array) $args[ $arg_key ];
			$by_id   = array();
			$by_slug = array();
			foreach ( $terms as $term ) {
				if ( is_numeric( $term ) ) {
					$by_id[] = (int) $term;
				} elseif ( '' !== (string) $term ) {
					$by_slug[] = sanitize_title( (string) $term );
				}
			}
			if ( $by_id ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'term_id',
					'terms'    => $by_id,
				);
			}
			if ( $by_slug ) {
				$tax_query[] = array(
					'taxonomy' => $taxonomy,
					'field'    => 'slug',
					'terms'    => $by_slug,
				);
			}
		}
		if ( $tax_query ) {
			$query['tax_query'] = $tax_query;
		}

		// On-sale + price range come from the WC lookup table, which WC
		// CRUD cannot filter on. Intersect with the main query via include.
		$include = null;
		if ( ! empty( $args['on_sale'] ) ) {
			$include = self::get_onsale_product_ids();
		}
		if ( '' !== $args['price_min'] || '' !== $args['price_max'] ) {
			$price_ids = self::get_price_range_product_ids( $args['price_min'], $args['price_max'] );
			$include   = is_array( $include ) ? array_intersect( $include, $price_ids ) : $price_ids;
		}
		if ( is_array( $include ) ) {
			if ( empty( $include ) ) {
				return $empty;
			}
			$query['include'] = array_values( array_map( 'absint', $include ) );
		}

		// Text search: WC's 's' searches titles/content only, so run a
		// second query on 'sku' (LIKE match) and merge the ID sets.
		$s = trim( (string) $args['s'] );
		if ( '' !== $s ) {
			$base             = $query;
			$base['limit']    = -1;
			$base['page']     = 1;
			$base['paginate'] = false;
			$base['return']   = 'ids';
			unset( $base['orderby'] );
			$title_ids = wc_get_products( array_merge( $base, array( 's' => $s ) ) );
			$sku_ids   = wc_get_products( array_merge( $base, array( 'sku' => $s ) ) );
			$merged    = array_values( array_unique( array_merge( (array) $title_ids, (array) $sku_ids ) ) );
			if ( empty( $merged ) ) {
				return $empty;
			}
			$query['include'] = $merged;
		}

		// Price ordering: WC has no orderby=price, so order IDs by the
		// lookup table's min_price and pass them as include + orderby=include.
		if ( 'price' === $orderby ) {
			$ordered = self::get_product_ids_ordered_by_price( $order );
			if ( isset( $query['include'] ) ) {
				$allowed = array_flip( $query['include'] );
				$ordered = array_values(
					array_filter(
						$ordered,
						function ( $id ) use ( $allowed ) {
							return isset( $allowed[ $id ] );
						}
					)
				);
			}
			if ( empty( $ordered ) ) {
				return $empty;
			}
			$query['include'] = $ordered;
			$query['orderby'] = 'include';
		} else {
			$query['orderby'] = $orderby;
		}

		$result = wc_get_products( $query );
		if ( ! is_object( $result ) || ! isset( $result->products ) ) {
			return $empty;
		}
		return array(
			'products'      => $result->products,
			'total'         => (int) $result->total,
			'max_num_pages' => (int) $result->max_num_pages,
		);
	}

	/**
	 * IDs of products currently on sale, including variable parents whose
	 * variations are on sale (the parent lookup row alone misses those).
	 *
	 * @return array Product IDs.
	 */
	public static function get_onsale_product_ids() {
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$ids    = $wpdb->get_col(
			"SELECT DISTINCT CASE WHEN p.post_type = 'product_variation' THEN p.post_parent ELSE l.product_id END
			 FROM $lookup l
			 INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id
			 WHERE l.onsale = 1 AND p.post_type IN ('product', 'product_variation')"
		);
		return array_map( 'absint', (array) $ids );
	}

	/**
	 * IDs of products whose price range overlaps [min, max].
	 *
	 * @param mixed $min Minimum price ('' = no lower bound).
	 * @param mixed $max Maximum price ('' = no upper bound).
	 * @return array Product IDs.
	 */
	public static function get_price_range_product_ids( $min, $max ) {
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$where  = 'l.min_price IS NOT NULL AND l.max_price IS NOT NULL';
		$params = array();
		if ( '' !== $min && null !== $min && is_numeric( $min ) ) {
			$where   .= ' AND l.max_price >= %f';
			$params[] = (float) $min;
		}
		if ( '' !== $max && null !== $max && is_numeric( $max ) ) {
			$where   .= ' AND l.min_price <= %f';
			$params[] = (float) $max;
		}
		$sql = "SELECT l.product_id FROM $lookup l
			INNER JOIN {$wpdb->posts} p ON p.ID = l.product_id AND p.post_type = 'product'
			WHERE $where";
		if ( $params ) {
			$sql = $wpdb->prepare( $sql, $params ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
		}
		return array_map( 'absint', (array) $wpdb->get_col( $sql ) );
	}

	/**
	 * All product IDs ordered by price (lookup min_price), products
	 * without a price last. Used for orderby=price.
	 *
	 * @param string $order ASC|DESC.
	 * @return array Product IDs in price order.
	 */
	public static function get_product_ids_ordered_by_price( $order = 'ASC' ) {
		global $wpdb;
		$lookup = $wpdb->prefix . 'wc_product_meta_lookup';
		$dir    = 'DESC' === strtoupper( $order ) ? 'DESC' : 'ASC';
		$ids    = $wpdb->get_col(
			"SELECT p.ID FROM {$wpdb->posts} p
			 LEFT JOIN $lookup l ON l.product_id = p.ID
			 WHERE p.post_type = 'product'
			 ORDER BY (l.min_price IS NULL), l.min_price $dir, p.ID ASC"
		);
		return array_map( 'absint', (array) $ids );
	}
}
