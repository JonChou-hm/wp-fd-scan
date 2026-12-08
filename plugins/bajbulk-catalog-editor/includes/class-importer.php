<?php
/**
 * CSV Product Importer.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Importer', false ) ) {

/**
 * Class Importer
 */
class Importer {

	/**
	 * Process CSV file upload and parse headers / sample rows.
	 *
	 * @param array $file $_FILES entry.
	 * @return array
	 */
	public static function upload_and_parse( $file ) {
		if ( empty( $file['tmp_name'] ) || ! is_uploaded_file( $file['tmp_name'] ) ) {
			return array(
				'success' => false,
				'message' => __( 'No file uploaded or invalid file.', 'bajbulk-catalog-editor' ),
			);
		}

		$ext = strtolower( pathinfo( $file['name'], PATHINFO_EXTENSION ) );
		if ( 'csv' !== $ext && 'txt' !== $ext ) {
			return array(
				'success' => false,
				'message' => __( 'Only CSV files are allowed.', 'bajbulk-catalog-editor' ),
			);
		}

		$handle = fopen( $file['tmp_name'], 'r' );
		if ( ! $handle ) {
			return array(
				'success' => false,
				'message' => __( 'Failed to read uploaded CSV file.', 'bajbulk-catalog-editor' ),
			);
		}

		$delimiter = sanitize_text_field( get_option( 'bajbulk_csv_delimiter', ',' ) );
		$headers   = fgetcsv( $handle, 0, $delimiter );

		if ( empty( $headers ) ) {
			fclose( $handle );
			return array(
				'success' => false,
				'message' => __( 'CSV file is empty or missing headers.', 'bajbulk-catalog-editor' ),
			);
		}

		// Read up to 3 sample rows.
		$sample_rows = array();
		$count = 0;
		while ( ( $row = fgetcsv( $handle, 0, $delimiter ) ) !== false && $count < 3 ) {
			$sample_rows[] = $row;
			$count++;
		}
		fclose( $handle );

		// Save temp file for import processing using wp_handle_upload.
		if ( ! function_exists( 'wp_handle_upload' ) ) {
			require_once ABSPATH . 'wp-admin/includes/file.php';
		}

		$upload_dir_filter = function( $uploads ) {
			$temp_dir = $uploads['basedir'] . '/bajbulk_imports';
			wp_mkdir_p( $temp_dir );
			$uploads['path'] = $temp_dir;
			$uploads['url']  = $uploads['baseurl'] . '/bajbulk_imports';
			return $uploads;
		};

		add_filter( 'upload_dir', $upload_dir_filter );
		$uploaded = wp_handle_upload(
			$file,
			array(
				'test_form' => false,
				'mimes'     => array(
					'csv' => 'text/csv',
					'txt' => 'text/plain',
				),
			)
		);
		remove_filter( 'upload_dir', $upload_dir_filter );

		if ( isset( $uploaded['error'] ) || empty( $uploaded['file'] ) ) {
			return array(
				'success' => false,
				'message' => isset( $uploaded['error'] ) ? $uploaded['error'] : __( 'Failed to save import file.', 'bajbulk-catalog-editor' ),
			);
		}

		$temp_filename = basename( $uploaded['file'] );

		return array(
			'success'       => true,
			'file_token'    => $temp_filename,
			'headers'       => $headers,
			'sample_rows'   => $sample_rows,
			'matched_map'   => self::auto_match_columns( $headers ),
		);
	}

	/**
	 * Run batch import step.
	 *
	 * @param string $file_token
	 * @param array  $mapping
	 * @param int    $offset
	 * @param int    $batch_size
	 * @return array
	 */
	public static function process_batch( $file_token, $mapping, $offset = 0, $batch_size = 50 ) {
		$upload_dir = wp_upload_dir();
		$file_path  = $upload_dir['basedir'] . '/bajbulk_imports/' . sanitize_file_name( $file_token );

		if ( ! file_exists( $file_path ) ) {
			return array(
				'success' => false,
				'message' => __( 'Import session expired. Please upload file again.', 'bajbulk-catalog-editor' ),
			);
		}

		$handle = fopen( $file_path, 'r' );
		if ( ! $handle ) {
			return array(
				'success' => false,
				'message' => __( 'Cannot open CSV file.', 'bajbulk-catalog-editor' ),
			);
		}

		$delimiter = sanitize_text_field( get_option( 'bajbulk_csv_delimiter', ',' ) );
		$headers   = fgetcsv( $handle, 0, $delimiter );

		// Seek to offset.
		$current_row = 0;
		while ( $current_row < $offset && ( fgetcsv( $handle, 0, $delimiter ) ) !== false ) {
			$current_row++;
		}

		$imported = 0;
		$updated  = 0;
		$skipped  = 0;
		$errors   = array();
		$done     = false;

		while ( ( $row = fgetcsv( $handle, 0, $delimiter ) ) !== false ) {
			$row_data = array();
			foreach ( $mapping as $field => $col_index ) {
				if ( '' !== $col_index && isset( $row[ (int) $col_index ] ) ) {
					$row_data[ $field ] = trim( $row[ (int) $col_index ] );
				}
			}

			$res = self::import_single_row( $row_data );
			if ( 'created' === $res ) {
				$imported++;
			} elseif ( 'updated' === $res ) {
				$updated++;
			} else {
				$skipped++;
			}

			$current_row++;
			if ( ( $imported + $updated + $skipped ) >= $batch_size ) {
				break;
			}
		}

		if ( feof( $handle ) ) {
			$done = true;
			fclose( $handle );
			@unlink( $file_path );
		} else {
			fclose( $handle );
		}

		return array(
			'success'  => true,
			'offset'   => $current_row,
			'imported' => $imported,
			'updated'  => $updated,
			'skipped'  => $skipped,
			'done'     => $done,
		);
	}

	/**
	 * Import a single product row.
	 *
	 * @param array $data
	 * @return string 'created', 'updated', or 'skipped'
	 */
	private static function import_single_row( $data ) {
		if ( empty( $data['name'] ) && empty( $data['sku'] ) && empty( $data['id'] ) ) {
			return 'skipped';
		}

		$product = null;

		// Find by ID.
		if ( ! empty( $data['id'] ) ) {
			$product = wc_get_product( absint( $data['id'] ) );
		}

		// Find by SKU.
		if ( ! $product && ! empty( $data['sku'] ) ) {
			$pid = wc_get_product_id_by_sku( $data['sku'] );
			if ( $pid ) {
				$product = wc_get_product( $pid );
			}
		}

		$is_new = false;
		if ( ! $product ) {
			$product = new \WC_Product_Simple();
			$is_new  = true;
		}

		if ( ! empty( $data['name'] ) ) {
			$product->set_name( sanitize_text_field( $data['name'] ) );
		}
		if ( isset( $data['sku'] ) ) {
			$product->set_sku( sanitize_text_field( $data['sku'] ) );
		}
		if ( isset( $data['regular_price'] ) && '' !== $data['regular_price'] ) {
			$product->set_regular_price( wc_format_decimal( $data['regular_price'] ) );
		}
		if ( isset( $data['sale_price'] ) ) {
			$product->set_sale_price( '' === $data['sale_price'] ? '' : wc_format_decimal( $data['sale_price'] ) );
		}
		if ( isset( $data['stock_quantity'] ) && '' !== $data['stock_quantity'] ) {
			$product->set_manage_stock( true );
			$product->set_stock_quantity( (int) $data['stock_quantity'] );
		}
		if ( ! empty( $data['stock_status'] ) ) {
			$product->set_stock_status( sanitize_text_field( $data['stock_status'] ) );
		}
		if ( ! empty( $data['status'] ) ) {
			$product->set_status( sanitize_text_field( $data['status'] ) );
		}
		if ( ! empty( $data['categories'] ) ) {
			$cat_names = array_map( 'trim', explode( ',', $data['categories'] ) );
			$cat_ids   = array();
			foreach ( $cat_names as $cname ) {
				$term = get_term_by( 'name', $cname, 'product_cat' );
				if ( ! $term ) {
					$new_term = wp_insert_term( $cname, 'product_cat' );
					if ( ! is_wp_error( $new_term ) ) {
						$cat_ids[] = (int) $new_term['term_id'];
					}
				} else {
					$cat_ids[] = (int) $term->term_id;
				}
			}
			if ( ! empty( $cat_ids ) ) {
				$product->set_category_ids( $cat_ids );
			}
		}

		$product->save();
		return $is_new ? 'created' : 'updated';
	}

	/**
	 * Auto match CSV headers with product fields.
	 *
	 * @param array $headers
	 * @return array
	 */
	private static function auto_match_columns( $headers ) {
		$map     = array();
		$targets = array(
			'id'             => array( 'id', 'product_id', 'product id' ),
			'name'           => array( 'name', 'title', 'product_name', 'product name' ),
			'sku'            => array( 'sku', 'product_sku', 'code' ),
			'regular_price'  => array( 'regular_price', 'regular price', 'price', 'standard_price' ),
			'sale_price'     => array( 'sale_price', 'sale price', 'offer_price' ),
			'stock_quantity' => array( 'stock_quantity', 'stock', 'quantity', 'qty', 'inventory' ),
			'stock_status'   => array( 'stock_status', 'in_stock', 'stock status' ),
			'status'         => array( 'status', 'post_status', 'published' ),
			'categories'     => array( 'categories', 'category', 'product_cat' ),
			'tags'           => array( 'tags', 'tag', 'product_tag' ),
		);

		foreach ( $headers as $idx => $header ) {
			$h_clean = strtolower( trim( $header ) );
			foreach ( $targets as $field => $aliases ) {
				if ( in_array( $h_clean, $aliases, true ) && ! isset( $map[ $field ] ) ) {
					$map[ $field ] = (string) $idx;
					break;
				}
			}
		}

		return $map;
	}
}
}
