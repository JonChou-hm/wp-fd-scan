<?php
/**
 * CSV Product Exporter.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Exporter', false ) ) {

/**
 * Class Exporter
 */
class Exporter {

	/**
	 * Export products to downloadable CSV.
	 *
	 * @param array $args
	 */
	public static function export( $args = array() ) {
		$target_type = sanitize_text_field( $args['target_type'] ?? 'all' );
		$target_ids  = array_map( 'absint', (array) ( $args['product_ids'] ?? array() ) );
		$filters     = (array) ( $args['filters'] ?? array() );
		$fields      = (array) ( $args['fields'] ?? array() );

		if ( empty( $fields ) ) {
			$fields = (array) get_option( 'bajbulk_default_export_fields', array(
				'name', 'sku', 'regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'categories', 'status',
			) );
		}

		$product_ids = Price_Manager::resolve_product_ids( $target_type, $target_ids, $filters );

		$filename  = 'products-export-' . gmdate( 'Y-m-d-His' ) . '.csv';
		$delimiter = sanitize_text_field( get_option( 'bajbulk_csv_delimiter', ',' ) );

		header( 'Content-Type: text/csv; charset=utf-8' );
		header( 'Content-Disposition: attachment; filename="' . $filename . '"' );
		header( 'Pragma: no-cache' );
		header( 'Expires: 0' );

		$output = fopen( 'php://output', 'w' );

		// CSV BOM for Excel compatibility.
		fputs( $output, "\xEF\xBB\xBF" );

		// Write Header row.
		$header_row = array_map( array( __CLASS__, 'field_label' ), $fields );
		fputcsv( $output, $header_row, $delimiter );

		foreach ( $product_ids as $pid ) {
			$product = wc_get_product( $pid );
			if ( ! $product ) {
				continue;
			}

			$row = array();
			foreach ( $fields as $field ) {
				$row[] = self::get_export_value( $product, $field );
			}
			fputcsv( $output, $row, $delimiter );
		}

		fclose( $output );
		exit;
	}

	/**
	 * Get human readable field labels.
	 *
	 * @param string $field
	 * @return string
	 */
	public static function field_label( $field ) {
		$labels = array(
			'id'                => 'ID',
			'name'              => 'Name',
			'sku'               => 'SKU',
			'regular_price'     => 'Regular Price',
			'sale_price'        => 'Sale Price',
			'stock_quantity'    => 'Stock Quantity',
			'stock_status'      => 'Stock Status',
			'categories'        => 'Categories',
			'tags'              => 'Tags',
			'status'            => 'Status',
			'type'              => 'Type',
			'weight'            => 'Weight',
			'length'            => 'Length',
			'width'             => 'Width',
			'height'            => 'Height',
			'short_description' => 'Short Description',
			'description'       => 'Description',
		);

		return $labels[ $field ] ?? ucfirst( str_replace( '_', ' ', $field ) );
	}

	/**
	 * Extract field value for CSV cell.
	 *
	 * @param \WC_Product $product
	 * @param string      $field
	 * @return string
	 */
	private static function get_export_value( $product, $field ) {
		switch ( $field ) {
			case 'id':
				return $product->get_id();
			case 'name':
				return $product->get_name();
			case 'sku':
				return $product->get_sku();
			case 'regular_price':
				return $product->get_regular_price();
			case 'sale_price':
				return $product->get_sale_price();
			case 'stock_quantity':
				return $product->get_stock_quantity() !== null ? $product->get_stock_quantity() : '';
			case 'stock_status':
				return $product->get_stock_status();
			case 'status':
				return $product->get_status();
			case 'type':
				return $product->get_type();
			case 'categories':
				$cats = wp_get_post_terms( $product->get_id(), 'product_cat', array( 'fields' => 'names' ) );
				return is_array( $cats ) ? implode( ', ', $cats ) : '';
			case 'tags':
				$tags = wp_get_post_terms( $product->get_id(), 'product_tag', array( 'fields' => 'names' ) );
				return is_array( $tags ) ? implode( ', ', $tags ) : '';
			case 'weight':
				return $product->get_weight();
			case 'length':
				return $product->get_length();
			case 'width':
				return $product->get_width();
			case 'height':
				return $product->get_height();
			case 'short_description':
				return $product->get_short_description();
			case 'description':
				return $product->get_description();
			default:
				return '';
		}
	}
}
}
