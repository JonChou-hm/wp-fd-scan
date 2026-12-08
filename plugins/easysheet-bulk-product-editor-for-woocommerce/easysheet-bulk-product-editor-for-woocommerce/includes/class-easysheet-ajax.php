<?php

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class EasySheet_Ajax {
	public function easysheet_init() {
		add_action( 'wp_ajax_easysheet_get_products', array( $this, 'easysheet_get_products' ) );
		add_action( 'wp_ajax_easysheet_save_products', array( $this, 'easysheet_save_products' ) );
	}

	private function easysheet_check_request() {
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You are not allowed to manage products.', 'easysheet-bulk-product-editor-for-woocommerce' ) ), 403 );
		}
	}

	public function easysheet_get_products() {
		check_ajax_referer( 'easysheet_nonce', 'nonce' );
		$this->easysheet_check_request();

		foreach ( array( 'search', 'type', 'stock_status', 'category', 'page', 'limit', 'include_variations' ) as $easysheet_input_key ) {
			if ( isset( $_POST[ $easysheet_input_key ] ) && ! is_scalar( $_POST[ $easysheet_input_key ] ) ) {
				wp_send_json_error( array( 'message' => __( 'One or more filter values are invalid.', 'easysheet-bulk-product-editor-for-woocommerce' ) ), 400 );
			}
		}

		$easysheet_search             = isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '';
		$easysheet_type               = isset( $_POST['type'] ) ? sanitize_key( wp_unslash( $_POST['type'] ) ) : 'all';
		$easysheet_stock_status       = isset( $_POST['stock_status'] ) ? sanitize_key( wp_unslash( $_POST['stock_status'] ) ) : 'all';
		$easysheet_category           = isset( $_POST['category'] ) ? absint( wp_unslash( $_POST['category'] ) ) : 0;
		$easysheet_page               = isset( $_POST['page'] ) ? max( 1, absint( wp_unslash( $_POST['page'] ) ) ) : 1;
		$easysheet_limit              = isset( $_POST['limit'] ) ? absint( wp_unslash( $_POST['limit'] ) ) : 25;
		$easysheet_include_variations = isset( $_POST['include_variations'] )
			? '1' === sanitize_text_field( wp_unslash( $_POST['include_variations'] ) )
			: true;

		if ( ! in_array( $easysheet_limit, array( 25, 50, 100 ), true ) ) {
			$easysheet_limit = 25;
		}

		$easysheet_query  = new EasySheet_Query();
		$easysheet_result = $easysheet_query->easysheet_get_products(
			array(
				'search'             => $easysheet_search,
				'type'               => $easysheet_type,
				'stock_status'       => $easysheet_stock_status,
				'category'           => $easysheet_category,
				'page'               => $easysheet_page,
				'limit'              => $easysheet_limit,
				'include_variations' => $easysheet_include_variations,
			)
		);

		wp_send_json_success( $easysheet_result );
	}

	public function easysheet_save_products() {
		check_ajax_referer( 'easysheet_nonce', 'nonce' );
		$this->easysheet_check_request();

		$easysheet_raw_rows = isset( $_POST['rows'] ) && is_string( $_POST['rows'] )
			? sanitize_text_field( wp_unslash( $_POST['rows'] ) )
			: '';
		$easysheet_rows     = json_decode( $easysheet_raw_rows, true );
		if ( ! is_array( $easysheet_rows ) ) {
			wp_send_json_error( array( 'message' => __( 'The submitted product data is invalid.', 'easysheet-bulk-product-editor-for-woocommerce' ) ), 400 );
		}
		if ( count( $easysheet_rows ) > 100 ) {
			wp_send_json_error( array( 'message' => __( 'Save no more than 100 products at a time.', 'easysheet-bulk-product-editor-for-woocommerce' ) ), 400 );
		}

		$easysheet_allowed_stock_status = array( 'instock', 'outofstock', 'onbackorder' );
		$easysheet_allowed_status       = array( 'publish', 'draft', 'pending', 'private' );
		$easysheet_updated              = 0;
		$easysheet_errors               = array();

		foreach ( $easysheet_rows as $easysheet_row ) {
			if ( ! is_array( $easysheet_row ) || ! isset( $easysheet_row['id'] ) || ! is_scalar( $easysheet_row['id'] ) || ! absint( $easysheet_row['id'] ) ) {
				$easysheet_errors[] = array(
					'id'      => 0,
					'message' => __( 'A row did not include a valid product ID.', 'easysheet-bulk-product-editor-for-woocommerce' ),
				);
				continue;
			}

			$easysheet_fields_are_scalar = true;
			foreach ( array( 'name', 'sku', 'regular_price', 'sale_price', 'stock_quantity', 'stock_status', 'status' ) as $easysheet_field ) {
				if ( array_key_exists( $easysheet_field, $easysheet_row ) && ! is_scalar( $easysheet_row[ $easysheet_field ] ) ) {
					$easysheet_fields_are_scalar = false;
					break;
				}
			}
			if ( ! $easysheet_fields_are_scalar ) {
				$easysheet_errors[] = array(
					'id'      => absint( $easysheet_row['id'] ),
					'message' => __( 'One or more values are invalid. No fields were saved for this product.', 'easysheet-bulk-product-editor-for-woocommerce' ),
				);
				continue;
			}

			$easysheet_id      = absint( $easysheet_row['id'] );
			$easysheet_product = wc_get_product( $easysheet_id );
			if ( ! $easysheet_product ) {
				$easysheet_errors[] = array(
					'id'      => $easysheet_id,
					'message' => __( 'This product no longer exists.', 'easysheet-bulk-product-editor-for-woocommerce' ),
				);
				continue;
			}

			$easysheet_target_id = $easysheet_product->is_type( 'variation' ) ? $easysheet_product->get_parent_id() : $easysheet_product->get_id();
			if ( ! current_user_can( 'edit_post', $easysheet_target_id ) ) {
				$easysheet_errors[] = array(
					'id'      => $easysheet_id,
					'message' => sprintf(
						/* translators: %d: Product ID */
						__( 'You do not have permission to edit product #%d.', 'easysheet-bulk-product-editor-for-woocommerce' ),
						$easysheet_product->get_id()
					),
				);
				continue;
			}

			$easysheet_is_variation = $easysheet_product instanceof WC_Product_Variation;
			$easysheet_is_variable  = $easysheet_product->is_type( 'variable' );
			if ( $easysheet_is_variation ) {
				$easysheet_allowed_status = array( 'publish', 'private' );
			} else {
				$easysheet_allowed_status = array( 'publish', 'draft', 'pending', 'private' );
			}

			$easysheet_values = array();
			$easysheet_valid  = true;

			if ( ! $easysheet_is_variation && array_key_exists( 'name', $easysheet_row ) ) {
				$easysheet_values['name'] = sanitize_text_field( $easysheet_row['name'] );
			}
			if ( array_key_exists( 'sku', $easysheet_row ) ) {
				$easysheet_values['sku'] = sanitize_text_field( $easysheet_row['sku'] );
			}
			foreach ( array( 'regular_price', 'sale_price' ) as $easysheet_decimal_field ) {
				if ( array_key_exists( $easysheet_decimal_field, $easysheet_row ) && ! ( $easysheet_is_variable && in_array( $easysheet_decimal_field, array( 'regular_price', 'sale_price' ), true ) ) ) {
					$easysheet_raw_value = sanitize_text_field( $easysheet_row[ $easysheet_decimal_field ] );
					if ( '' !== $easysheet_raw_value && ! is_numeric( wc_format_decimal( $easysheet_raw_value ) ) ) {
						$easysheet_valid = false;
						break;
					}
					$easysheet_values[ $easysheet_decimal_field ] = '' === $easysheet_raw_value ? '' : wc_format_decimal( $easysheet_raw_value );
				}
			}
			if ( array_key_exists( 'stock_quantity', $easysheet_row ) ) {
				$easysheet_value = sanitize_text_field( $easysheet_row['stock_quantity'] );
				if ( '' !== $easysheet_value && ! is_numeric( $easysheet_value ) ) {
					$easysheet_valid = false;
				} else {
					$easysheet_values['stock_quantity'] = '' === $easysheet_value ? null : intval( $easysheet_value );
				}
			}
			if ( array_key_exists( 'stock_status', $easysheet_row ) ) {
				$easysheet_value = sanitize_key( $easysheet_row['stock_status'] );
				if ( ! in_array( $easysheet_value, $easysheet_allowed_stock_status, true ) ) {
					$easysheet_valid = false;
				} else {
					$easysheet_values['stock_status'] = $easysheet_value;
				}
			}
			if ( array_key_exists( 'status', $easysheet_row ) ) {
				$easysheet_value = sanitize_key( $easysheet_row['status'] );
				if ( ! in_array( $easysheet_value, $easysheet_allowed_status, true ) ) {
					$easysheet_valid = false;
				} else {
					$easysheet_values['status'] = $easysheet_value;
				}
			}

			if ( ! $easysheet_valid ) {
				$easysheet_errors[] = array(
					'id'      => $easysheet_id,
					'message' => __( 'One or more values are invalid. No fields were saved for this product.', 'easysheet-bulk-product-editor-for-woocommerce' ),
				);
				continue;
			}

			try {
				$easysheet_changed = false;
				$easysheet_setters = array(
					'name'           => 'set_name',
					'sku'            => 'set_sku',
					'regular_price'  => 'set_regular_price',
					'sale_price'     => 'set_sale_price',
					'stock_quantity' => 'set_stock_quantity',
					'stock_status'   => 'set_stock_status',
					'status'         => 'set_status',
				);

				foreach ( $easysheet_values as $easysheet_key => $easysheet_value ) {
					$easysheet_current = '';
					switch ( $easysheet_key ) {
						case 'name':
							$easysheet_current = $easysheet_product->get_name();
							break;
						case 'sku':
							$easysheet_current = $easysheet_product->get_sku();
							break;
						case 'regular_price':
							$easysheet_current = $easysheet_product->get_regular_price();
							break;
						case 'sale_price':
							$easysheet_current = $easysheet_product->get_sale_price();
							break;
						case 'stock_quantity':
							$easysheet_current = $easysheet_product->get_stock_quantity();
							break;
						case 'stock_status':
							$easysheet_current = $easysheet_product->get_stock_status();
							break;
						case 'status':
							$easysheet_current = $easysheet_product->get_status();
							break;
					}

					if ( (string) $easysheet_current !== (string) $easysheet_value ) {
						if ( 'status' === $easysheet_key && in_array( $easysheet_value, array( 'publish', 'private' ), true ) && $easysheet_value !== $easysheet_current && ! current_user_can( 'publish_products' ) ) {
							$easysheet_errors[] = array(
								'id'      => $easysheet_id,
								'message' => __( 'You do not have permission to publish products.', 'easysheet-bulk-product-editor-for-woocommerce' ),
							);
							continue;
						}

						$easysheet_product->{$easysheet_setters[ $easysheet_key ]}( $easysheet_value );
						$easysheet_changed = true;
					}
				}

				if ( $easysheet_changed ) {
					$easysheet_product->save();
					if ( $easysheet_is_variation ) {
						WC_Product_Variable::sync( $easysheet_product->get_parent_id() );
					}
					++$easysheet_updated;
				}
			} catch ( WC_Data_Exception $easysheet_exception ) {
				$easysheet_errors[] = array(
					'id'      => $easysheet_id,
					'message' => sanitize_text_field( $easysheet_exception->getMessage() ),
				);
			} catch ( Exception $easysheet_exception ) {
				$easysheet_errors[] = array(
					'id'      => $easysheet_id,
					'message' => sanitize_text_field( $easysheet_exception->getMessage() ),
				);
			}
		}

		wp_send_json_success(
			array(
				'updated' => $easysheet_updated,
				'errors'  => $easysheet_errors,
			)
		);
	}
}