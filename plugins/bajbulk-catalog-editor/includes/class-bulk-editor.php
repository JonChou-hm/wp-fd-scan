<?php
/**
 * Bulk Editor handler.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Bulk_Editor', false ) ) {

/**
 * Class Bulk_Editor
 */
class Bulk_Editor {

	/**
	 * Save a single field on a product (Inline editing).
	 *
	 * @param int    $product_id Product ID.
	 * @param string $field      Field name.
	 * @param mixed  $value      New value.
	 * @return array
	 */
	public static function save_field( $product_id, $field, $value ) {
		$product_id = absint( $product_id );
		$field      = sanitize_key( $field );
		$product    = wc_get_product( $product_id );
		if ( ! $product ) {
			return array(
				'success' => false,
				'message' => __( 'Product not found.', 'bajbulk-catalog-editor' ),
			);
		}

		$old_value       = self::get_field_value( $product, $field );
		$sanitized_value = '';

		switch ( $field ) {
			case 'name':
				$sanitized_value = sanitize_text_field( $value );
				$product->set_name( $sanitized_value );
				break;

			case 'sku':
				$sanitized_value = sanitize_text_field( $value );
				$product->set_sku( $sanitized_value );
				break;

			case 'regular_price':
				$sanitized_value = ( '' === $value || null === $value ) ? '' : wc_format_decimal( $value );
				$product->set_regular_price( $sanitized_value );
				break;

			case 'sale_price':
				$sanitized_value = ( '' === $value || null === $value ) ? '' : wc_format_decimal( $value );
				$product->set_sale_price( $sanitized_value );
				break;

			case 'stock_quantity':
				$product->set_manage_stock( true );
				$new_stock       = ( '' === $value || null === $value ) ? null : max( 0, (int) $value );
				$sanitized_value = $new_stock;
				$product->set_stock_quantity( $new_stock );
				if ( null !== $new_stock ) {
					$product->set_stock_status( $new_stock > 0 ? 'instock' : 'outofstock' );
				}
				break;

			case 'stock_status':
				$status                 = sanitize_text_field( $value );
				$allowed_stock_statuses = array( 'instock', 'outofstock', 'onbackorder' );
				if ( ! in_array( $status, $allowed_stock_statuses, true ) ) {
					$status = 'instock';
				}
				$sanitized_value = $status;
				$product->set_stock_status( $sanitized_value );
				if ( 'instock' === $sanitized_value && $product->get_manage_stock() && ( null === $product->get_stock_quantity() || (int) $product->get_stock_quantity() <= 0 ) ) {
					$product->set_stock_quantity( 1 );
				} elseif ( 'outofstock' === $sanitized_value && $product->get_manage_stock() ) {
					$product->set_stock_quantity( 0 );
				}
				break;

			case 'status':
				$status           = sanitize_text_field( $value );
				$allowed_statuses = array( 'publish', 'draft', 'pending', 'private' );
				if ( ! in_array( $status, $allowed_statuses, true ) ) {
					$status = 'publish';
				}
				$sanitized_value = $status;
				$product->set_status( $sanitized_value );
				break;

			case 'categories':
				if ( is_array( $value ) ) {
					$cat_ids         = array_map( 'absint', $value );
					$sanitized_value = $cat_ids;
					$product->set_category_ids( $cat_ids );
				} else {
					$sanitized_value = array();
					$product->set_category_ids( array() );
				}
				break;

			case 'tags':
				if ( is_array( $value ) ) {
					$tag_ids         = array_map( 'absint', $value );
					$sanitized_value = $tag_ids;
					$product->set_tag_ids( $tag_ids );
				} else {
					$sanitized_value = array();
					$product->set_tag_ids( array() );
				}
				break;

			default:
				return array(
					'success' => false,
					'message' => __( 'Unsupported field.', 'bajbulk-catalog-editor' ),
				);
		}

		$saved = $product->save();

		// Notify Pro history logger or extensions with validated, sanitized values
		do_action( 'bajbulk_after_field_saved', $product_id, $field, $old_value, $sanitized_value );

		return array(
			'success' => true,
			'message' => __( 'Field updated successfully.', 'bajbulk-catalog-editor' ),
			'product' => Product_Query::format_product( $product ),
		);
	}

	/**
	 * Execute bulk action on selected products.
	 *
	 * @param array  $product_ids Array of product IDs.
	 * @param string $action      Action name.
	 * @param mixed  $data        Action payload.
	 * @return array
	 */
	public static function bulk_action( $product_ids, $action, $data = array() ) {
		$product_ids = array_map( 'absint', (array) $product_ids );
		$action      = sanitize_text_field( $action );
		$updated     = 0;
		$errors      = array();

		// Sanitize & validate incoming payload data
		$sanitized_data = array();
		switch ( $action ) {
			case 'status':
				$status           = isset( $data['status'] ) ? sanitize_text_field( $data['status'] ) : 'publish';
				$allowed_statuses = array( 'publish', 'draft', 'pending', 'private' );
				if ( ! in_array( $status, $allowed_statuses, true ) ) {
					$status = 'publish';
				}
				$sanitized_data['status'] = $status;
				break;

			case 'stock_status':
				$stock_status           = isset( $data['stock_status'] ) ? sanitize_text_field( $data['stock_status'] ) : 'instock';
				$allowed_stock_statuses = array( 'instock', 'outofstock', 'onbackorder' );
				if ( ! in_array( $stock_status, $allowed_stock_statuses, true ) ) {
					$stock_status = 'instock';
				}
				$sanitized_data['stock_status'] = $stock_status;
				break;

			case 'set_category':
			case 'add_category':
				$sanitized_data['category_ids'] = ! empty( $data['category_ids'] ) ? array_map( 'absint', (array) $data['category_ids'] ) : array();
				break;

			default:
				if ( is_array( $data ) ) {
					foreach ( $data as $k => $v ) {
						if ( is_array( $v ) ) {
							$sanitized_data[ sanitize_key( $k ) ] = array_map( 'sanitize_text_field', $v );
						} else {
							$sanitized_data[ sanitize_key( $k ) ] = sanitize_text_field( $v );
						}
					}
				}
				break;
		}

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			switch ( $action ) {
				case 'status':
					$product->set_status( $sanitized_data['status'] );
					$product->save();
					$updated++;
					break;

				case 'stock_status':
					$stock_status = $sanitized_data['stock_status'];
					$product->set_stock_status( $stock_status );
					if ( 'instock' === $stock_status && $product->get_manage_stock() && ( null === $product->get_stock_quantity() || (int) $product->get_stock_quantity() <= 0 ) ) {
						$product->set_stock_quantity( 1 );
					} elseif ( 'outofstock' === $stock_status && $product->get_manage_stock() ) {
						$product->set_stock_quantity( 0 );
					}
					$product->save();
					$updated++;
					break;

				case 'trash':
					wp_trash_post( $pid );
					$updated++;
					break;

				case 'delete':
					$product->delete( true );
					$updated++;
					break;

				case 'set_category':
					if ( ! empty( $sanitized_data['category_ids'] ) ) {
						$product->set_category_ids( $sanitized_data['category_ids'] );
						$product->save();
						$updated++;
					}
					break;

				case 'add_category':
					if ( ! empty( $sanitized_data['category_ids'] ) ) {
						$cur_cats = $product->get_category_ids();
						$merged   = array_unique( array_merge( $cur_cats, $sanitized_data['category_ids'] ) );
						$product->set_category_ids( $merged );
						$product->save();
						$updated++;
					}
					break;
			}
		}

		// Forward sanitized data to the hook
		do_action( 'bajbulk_after_bulk_action', $product_ids, $action, $sanitized_data, $updated );

		return array(
			'success' => true,
			'updated' => $updated,
			'errors'  => $errors,
			'message' => sprintf(
				/* translators: %d: number of updated products */
				__( '%d products updated successfully.', 'bajbulk-catalog-editor' ),
				$updated
			),
		);
	}

	/**
	 * Helper: Get current field value from product.
	 *
	 * @param \WC_Product $product
	 * @param string      $field
	 * @return mixed
	 */
	public static function get_field_value( $product, $field ) {
		switch ( $field ) {
			case 'name':
				return $product->get_name();
			case 'sku':
				return $product->get_sku();
			case 'regular_price':
				return $product->get_regular_price();
			case 'sale_price':
				return $product->get_sale_price();
			case 'stock_quantity':
				return $product->get_stock_quantity();
			case 'stock_status':
				return $product->get_stock_status();
			case 'status':
				return $product->get_status();
			case 'categories':
				return $product->get_category_ids();
			case 'tags':
				return $product->get_tag_ids();
			default:
				return '';
		}
	}
}
}
