<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EasySheet_Query {
	public function easysheet_get_products( $easysheet_args ) {
		$easysheet_page         = max( 1, absint( $easysheet_args['page'] ) );
		$easysheet_limit        = min( 100, max( 1, absint( $easysheet_args['limit'] ) ) );
		$easysheet_search       = isset( $easysheet_args['search'] ) ? sanitize_text_field( $easysheet_args['search'] ) : '';
		$easysheet_type         = isset( $easysheet_args['type'] ) ? sanitize_key( $easysheet_args['type'] ) : 'all';
		$easysheet_stock_status = isset( $easysheet_args['stock_status'] ) ? sanitize_key( $easysheet_args['stock_status'] ) : 'all';
		$easysheet_category     = isset( $easysheet_args['category'] ) ? absint( $easysheet_args['category'] ) : 0;
		$easysheet_include_variations = isset( $easysheet_args['include_variations'] ) ? (bool) $easysheet_args['include_variations'] : true;

		if ( ! in_array( $easysheet_type, array( 'all', 'simple', 'variable', 'grouped', 'external', 'variation' ), true ) ) {
			$easysheet_type = 'all';
		}

		if ( 'variation' === $easysheet_type && ! $easysheet_include_variations ) {
			return array(
				'products'     => array(),
				'total'        => 0,
				'total_pages'  => 1,
				'current_page' => $easysheet_page,
			);
		}

		$easysheet_query_args   = array(
			'limit'    => $easysheet_limit,
			'page'     => $easysheet_page,
			'paginate' => true,
			'return'   => 'objects',
			'status'   => array( 'publish', 'draft', 'pending', 'private' ),
			'orderby'  => 'name',
			'order'    => 'ASC',
		);

		if ( 'variation' === $easysheet_type ) {
			$easysheet_query_args['type'] = 'variable';
		} elseif ( in_array( $easysheet_type, array( 'simple', 'variable', 'grouped', 'external' ), true ) ) {
			$easysheet_query_args['type'] = $easysheet_type;
		} else {
			$easysheet_query_args['type'] = array( 'simple', 'variable', 'grouped', 'external' );
		}

		if ( 'variation' !== $easysheet_type && in_array( $easysheet_stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ) {
			$easysheet_query_args['stock_status'] = $easysheet_stock_status;
		}

		if ( $easysheet_category ) {
			$easysheet_term = get_term( $easysheet_category, 'product_cat' );
			if ( $easysheet_term && ! is_wp_error( $easysheet_term ) ) {
				$easysheet_query_args['category'] = array( $easysheet_term->slug );
			}
		}

		if ( $easysheet_search ) {
			$easysheet_query_args['s'] = $easysheet_search;
		}

		$easysheet_result   = wc_get_products( $easysheet_query_args );
		$easysheet_products = isset( $easysheet_result->products ) ? $easysheet_result->products : array();
		$easysheet_total    = isset( $easysheet_result->total ) ? absint( $easysheet_result->total ) : 0;

		if ( $easysheet_search && 1 === $easysheet_page ) {
			$easysheet_sku_query = $easysheet_query_args;
			unset( $easysheet_sku_query['s'], $easysheet_sku_query['paginate'], $easysheet_sku_query['page'] );
			$easysheet_sku_query['sku']   = $easysheet_search;
			$easysheet_sku_query['limit'] = 1;
			$easysheet_sku_product       = wc_get_products( $easysheet_sku_query );
			if ( ! empty( $easysheet_sku_product ) ) {
				$easysheet_sku_product = reset( $easysheet_sku_product );
				$easysheet_found       = false;
				foreach ( $easysheet_products as $easysheet_product ) {
					if ( $easysheet_product->get_id() === $easysheet_sku_product->get_id() ) {
						$easysheet_found = true;
						break;
					}
				}
				if ( ! $easysheet_found ) {
					++$easysheet_total;
					$easysheet_products[] = $easysheet_sku_product;
				}
			}
		}

		if ( $easysheet_search && $easysheet_include_variations && 1 === $easysheet_page && in_array( $easysheet_type, array( 'all', 'variable', 'variation' ), true ) ) {
			$easysheet_variation_sku_query = $easysheet_query_args;
			unset( $easysheet_variation_sku_query['s'], $easysheet_variation_sku_query['paginate'], $easysheet_variation_sku_query['page'], $easysheet_variation_sku_query['category'], $easysheet_variation_sku_query['stock_status'] );
			$easysheet_variation_sku_query['type']  = 'variation';
			$easysheet_variation_sku_query['sku']   = $easysheet_search;
			$easysheet_variation_sku_query['limit'] = 1;
			$easysheet_variation_products           = wc_get_products( $easysheet_variation_sku_query );
			if ( ! empty( $easysheet_variation_products ) ) {
				$easysheet_sku_variation = reset( $easysheet_variation_products );
				$easysheet_parent        = $easysheet_sku_variation instanceof WC_Product_Variation ? wc_get_product( $easysheet_sku_variation->get_parent_id() ) : false;
				$easysheet_matches_filter = $easysheet_parent instanceof WC_Product && $easysheet_parent->is_type( 'variable' );
				if ( $easysheet_matches_filter && $easysheet_category && ! has_term( $easysheet_category, 'product_cat', $easysheet_parent->get_id() ) ) {
					$easysheet_matches_filter = false;
				}
				if ( $easysheet_matches_filter && in_array( $easysheet_stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) && $easysheet_sku_variation->get_stock_status() !== $easysheet_stock_status ) {
					$easysheet_matches_filter = false;
				}

				if ( $easysheet_matches_filter ) {
					$easysheet_parent_found = false;
					foreach ( $easysheet_products as $easysheet_product ) {
						if ( $easysheet_product->get_id() === $easysheet_parent->get_id() ) {
							$easysheet_parent_found = true;
							break;
						}
					}
					if ( ! $easysheet_parent_found ) {
						$easysheet_products[] = $easysheet_parent;
						++$easysheet_total;
					}
				}
			}
		}

		$easysheet_rows = array();
		foreach ( $easysheet_products as $easysheet_product ) {
			if ( $easysheet_product instanceof WC_Product ) {
				$easysheet_is_variable = $easysheet_product->is_type( 'variable' );
				if ( 'variation' !== $easysheet_type ) {
					$easysheet_rows[] = $this->easysheet_format_product( $easysheet_product );
				}

				if ( ! $easysheet_include_variations || ! $easysheet_is_variable ) {
					continue;
				}

				foreach ( $easysheet_product->get_children() as $easysheet_variation_id ) {
					$easysheet_variation = wc_get_product( $easysheet_variation_id );
					if ( ! $easysheet_variation instanceof WC_Product_Variation ) {
						continue;
					}
					if ( in_array( $easysheet_stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) && $easysheet_variation->get_stock_status() !== $easysheet_stock_status ) {
						continue;
					}
					$easysheet_rows[] = $this->easysheet_format_variation( $easysheet_variation, $easysheet_product );
				}
			}
		}

		return array(
			'products'     => $easysheet_rows,
			'total'        => $easysheet_total,
			'total_pages'  => max( 1, (int) ceil( $easysheet_total / $easysheet_limit ) ),
			'current_page' => $easysheet_page,
		);
	}

	private function easysheet_format_product( $easysheet_product ) {
		$easysheet_types    = wc_get_product_types();
		$easysheet_type     = $easysheet_product->get_type();

		return array(
			'id'             => (int) $easysheet_product->get_id(),
			'parent_id'      => 0,
			'is_variation'   => false,
			'is_variable'    => $easysheet_product->is_type( 'variable' ),
			'name'           => $easysheet_product->get_name(),
			'sku'            => $easysheet_product->get_sku(),
			'type'           => isset( $easysheet_types[ $easysheet_type ] ) ? $easysheet_types[ $easysheet_type ] : ucfirst( $easysheet_type ),
			'regular_price'  => $easysheet_product->is_type( 'variable' ) ? '' : $easysheet_product->get_regular_price(),
			'sale_price'     => $easysheet_product->is_type( 'variable' ) ? '' : $easysheet_product->get_sale_price(),
			'stock_quantity' => null === $easysheet_product->get_stock_quantity() ? '' : (int) $easysheet_product->get_stock_quantity(),
			'stock_status'   => $easysheet_product->get_stock_status(),
			'status'         => $easysheet_product->get_status(),
		);
	}

	private function easysheet_format_variation( $easysheet_variation, $easysheet_parent ) {
		$easysheet_attributes = sanitize_text_field( wc_get_formatted_variation( $easysheet_variation, true, false, false ) );
		$easysheet_name       = '↳ ' . $easysheet_parent->get_name();
		if ( '' !== $easysheet_attributes ) {
			$easysheet_name .= ' — ' . $easysheet_attributes;
		}

		return array(
			'id'             => (int) $easysheet_variation->get_id(),
			'parent_id'      => (int) $easysheet_parent->get_id(),
			'is_variation'   => true,
			'is_variable'    => false,
			'name'           => $easysheet_name,
			'sku'            => $easysheet_variation->get_sku(),
			'type'           => __( 'Variation', 'easysheet-bulk-product-editor-for-woocommerce' ),
			'regular_price'  => $easysheet_variation->get_regular_price(),
			'sale_price'     => $easysheet_variation->get_sale_price(),
			'stock_quantity' => null === $easysheet_variation->get_stock_quantity() ? '' : (int) $easysheet_variation->get_stock_quantity(),
			'stock_status'   => $easysheet_variation->get_stock_status(),
			'status'         => 'publish' === $easysheet_variation->get_status() ? 'publish' : 'private',
		);
	}
}