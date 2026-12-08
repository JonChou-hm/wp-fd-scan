<?php
/**
 * CSV export for Nextrays Bulk Product Manager.
 *
 * FREE VERSION (wordpress.org): export only. One row per product, one
 * column per free editable field plus id and type. CSV import is a Pro
 * feature and is not present in this code at all.
 *
 * Export streams from a temp file so large exports do not exhaust
 * memory, and caps the row count so a runaway request cannot hang the
 * admin. Exported values are formatted for a spreadsheet: term lists as
 * comma-separated slugs, booleans as 1/0, prices as plain decimals.
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NXTBPM_CSV {

	/**
	 * Export columns, in order.
	 */
	const COLUMNS = array(
		'id',
		'sku',
		'type',
		'title',
		'regular_price',
		'sale_price',
		'stock_quantity',
		'stock_status',
		'categories',
		'tags',
		'featured',
		'status',
	);

	/**
	 * Maximum products in one export.
	 */
	const MAX_EXPORT = 10000;

	/**
	 * Export a list of product IDs to a CSV string.
	 *
	 * @param array $ids Product IDs.
	 * @return string|WP_Error CSV text, or WP_Error.
	 */
	public static function export( $ids ) {
		$ids = array_values( array_unique( array_map( 'absint', (array) $ids ) ) );
		$ids = array_filter(
			$ids,
			function ( $id ) {
				return $id > 0;
			}
		);
		if ( empty( $ids ) ) {
			return new WP_Error( 'nxtbpm_no_products', __( 'No products to export.', 'nextrays-bulk-product-manager' ) );
		}
		if ( count( $ids ) > self::MAX_EXPORT ) {
			return new WP_Error(
				'nxtbpm_too_many',
				sprintf(
					/* translators: %d: maximum number of products. */
					__( 'Export is limited to %d products at a time.', 'nextrays-bulk-product-manager' ),
					self::MAX_EXPORT
				)
			);
		}

		$handle = fopen( 'php://temp', 'r+' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen
		if ( false === $handle ) {
			return new WP_Error( 'nxtbpm_export_failed', __( 'Could not open a temporary file for the export.', 'nextrays-bulk-product-manager' ) );
		}
		fputcsv( $handle, self::COLUMNS );

		foreach ( $ids as $id ) {
			$product = wc_get_product( $id );
			if ( ! $product ) {
				continue;
			}
			$snapshot = NXTBPM_Product_Service::get_snapshot( $id );
			if ( is_wp_error( $snapshot ) ) {
				continue;
			}
			$row = array();
			foreach ( self::COLUMNS as $column ) {
				$row[] = self::format_cell( $column, $product, $snapshot );
			}
			fputcsv( $handle, $row );
		}

		rewind( $handle );
		$csv = stream_get_contents( $handle );
		fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose
		return $csv;
	}

	/**
	 * Format one export cell.
	 *
	 * @param string     $column   Column key.
	 * @param WC_Product $product  Product object.
	 * @param array      $snapshot Snapshot from NXTBPM_Product_Service::get_snapshot().
	 * @return string
	 */
	protected static function format_cell( $column, $product, $snapshot ) {
		switch ( $column ) {
			case 'id':
				return (string) $product->get_id();
			case 'type':
				return (string) $product->get_type();
			case 'title':
				// Variations have no title field in the snapshot; fall
				// back to the product name (parent name + attributes).
				if ( isset( $snapshot['title'] ) ) {
					return (string) $snapshot['title'];
				}
				return (string) $product->get_name( 'edit' );
			case 'categories':
			case 'tags':
				// Variations have no categories/tags in the snapshot.
				$term_ids = isset( $snapshot[ $column ] ) ? $snapshot[ $column ] : array();
				return self::terms_to_slugs( $term_ids, 'categories' === $column ? 'product_cat' : 'product_tag' );
			case 'featured':
				return ! empty( $snapshot['featured'] ) ? '1' : '0';
			default:
				$value = isset( $snapshot[ $column ] ) ? $snapshot[ $column ] : null;
				if ( is_array( $value ) ) {
					return implode( ',', $value );
				}
				if ( null === $value ) {
					return '';
				}
				return (string) $value;
		}
	}

	/**
	 * Term IDs to a comma-separated slug list.
	 *
	 * @param array  $term_ids Term IDs.
	 * @param string $taxonomy Taxonomy slug.
	 * @return string
	 */
	protected static function terms_to_slugs( $term_ids, $taxonomy ) {
		$slugs = array();
		foreach ( (array) $term_ids as $term_id ) {
			$term = get_term( (int) $term_id, $taxonomy );
			if ( $term && ! is_wp_error( $term ) ) {
				$slugs[] = $term->slug;
			}
		}
		return implode( ',', $slugs );
	}
}
