<?php
/**
 * Grid AJAX handlers: product listing, inline editing and variations.
 *
 * FREE VERSION (wordpress.org): the free grid has a fixed column set
 * (custom columns are Pro). Variable products expand to variation rows,
 * and the five variation-applicable fields (regular price, sale price,
 * SKU, stock quantity, stock status) are editable on variations inline
 * through the same inline-save handler. Inline saves write through the
 * product service only, and only the 10 free fields are editable.
 *
 * Every handler verifies the nxtbpm_nonce nonce and the
 * manage_woocommerce capability before doing anything.
 *
 * @package Bulk_Product_Manager
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

class NXTBPM_Grid {

	/**
	 * Register AJAX handlers.
	 */
	public function __construct() {
		add_action( 'wp_ajax_nxtbpm_get_products', array( $this, 'ajax_get_products' ) );
		add_action( 'wp_ajax_nxtbpm_inline_save', array( $this, 'ajax_inline_save' ) );
		add_action( 'wp_ajax_nxtbpm_get_variations', array( $this, 'ajax_get_variations' ) );
	}

	/**
	 * Verify nonce + capability. Sends a JSON error and exits on failure.
	 */
	protected function verify_request() {
		if ( ! check_ajax_referer( 'nxtbpm_nonce', false, false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed. Please reload the page and try again.', 'nextrays-bulk-product-manager' ) ), 403 );
		}
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to manage products.', 'nextrays-bulk-product-manager' ) ), 403 );
		}
	}

	/**
	 * AJAX: paged, filtered product rows (or the full matching ID list
	 * when fields=ids, for "select all matching").
	 */
	public function ajax_get_products() {
		$this->verify_request();

		$fields = isset( $_REQUEST['fields'] ) ? sanitize_key( wp_unslash( $_REQUEST['fields'] ) ) : 'rows'; // phpcs:ignore WordPress.Security.NonceVerification.Recommended

		$args = array(
			's'            => isset( $_REQUEST['s'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['s'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'category'     => isset( $_REQUEST['category'] ) ? sanitize_title( wp_unslash( $_REQUEST['category'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'tag'          => isset( $_REQUEST['tag'] ) ? sanitize_title( wp_unslash( $_REQUEST['tag'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'brand'        => isset( $_REQUEST['brand'] ) ? sanitize_title( wp_unslash( $_REQUEST['brand'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'type'         => isset( $_REQUEST['type'] ) ? sanitize_key( wp_unslash( $_REQUEST['type'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'stock_status' => isset( $_REQUEST['stock_status'] ) ? sanitize_key( wp_unslash( $_REQUEST['stock_status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'status'       => isset( $_REQUEST['status'] ) ? sanitize_key( wp_unslash( $_REQUEST['status'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'featured'     => isset( $_REQUEST['featured'] ) && '1' === $_REQUEST['featured'] ? true : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'on_sale'      => isset( $_REQUEST['on_sale'] ) && '1' === $_REQUEST['on_sale'], // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'price_min'    => isset( $_REQUEST['price_min'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['price_min'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'price_max'    => isset( $_REQUEST['price_max'] ) ? sanitize_text_field( wp_unslash( $_REQUEST['price_max'] ) ) : '', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'orderby'      => isset( $_REQUEST['orderby'] ) ? sanitize_key( wp_unslash( $_REQUEST['orderby'] ) ) : 'date', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'order'        => isset( $_REQUEST['order'] ) ? sanitize_key( wp_unslash( $_REQUEST['order'] ) ) : 'DESC', // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'page'         => isset( $_REQUEST['page'] ) ? absint( $_REQUEST['page'] ) : 1, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'per_page'     => isset( $_REQUEST['per_page'] ) ? absint( $_REQUEST['per_page'] ) : 20, // phpcs:ignore WordPress.Security.NonceVerification.Recommended
			'fields'       => 'ids',
		);

		if ( 'ids' === $fields ) {
			// Full matching ID list (no pagination) for "select all matching".
			$args['per_page'] = -1;
			$args['page']     = 1;
			$result           = NXTBPM_Product_Service::search_products( $args );
			wp_send_json_success(
				array(
					'ids'   => array_map( 'absint', $result['products'] ),
					'total' => $result['total'],
				)
			);
		}

		$result = NXTBPM_Product_Service::search_products( $args );
		$rows   = array();
		foreach ( $result['products'] as $product_id ) {
			$row = NXTBPM_Product_Service::get_product_row( $product_id );
			if ( null !== $row ) {
				$rows[] = $row;
			}
		}
		wp_send_json_success(
			array(
				'rows'  => $rows,
				'total' => $result['total'],
				'pages' => $result['max_num_pages'],
				'page'  => $args['page'],
			)
		);
	}

	/**
	 * AJAX: save one field on one product (inline edit).
	 */
	public function ajax_inline_save() {
		$this->verify_request();

		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$field      = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing
		$value      = isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : ''; // phpcs:ignore WordPress.Security.NonceVerification.Missing, WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- sanitised per-field by the service.

		$product = wc_get_product( $product_id );
		if ( ! $product ) {
			wp_send_json_error( array( 'message' => __( 'Product not found.', 'nextrays-bulk-product-manager' ) ) );
		}

		$old    = NXTBPM_Product_Service::get_field_value( $product, $field );
		$result = NXTBPM_Product_Service::set_field_value( $product, $field, $value );
		if ( is_wp_error( $result ) ) {
			wp_send_json_error( array( 'message' => $result->get_error_message() ) );
		}

		try {
			$product->save();
		} catch ( \Exception $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		} catch ( \Throwable $e ) {
			wp_send_json_error( array( 'message' => $e->getMessage() ) );
		}

		// Re-read the saved value from a fresh object.
		$fresh = wc_get_product( $product_id );
		$new   = $fresh ? NXTBPM_Product_Service::get_field_value( $fresh, $field ) : $old;

		// A variation save refreshes the variation row (and its parent
		// row, whose price range / stock may have changed) instead of a
		// product row.
		if ( $fresh && 'variation' === $fresh->get_type() ) {
			wp_send_json_success(
				array(
					'old'       => $old,
					'new'       => $new,
					'variation' => NXTBPM_Product_Service::get_variation_row( $fresh ),
					'parentRow' => NXTBPM_Product_Service::get_product_row( $fresh->get_parent_id() ),
				)
			);
		}

		wp_send_json_success(
			array(
				'old' => $old,
				'new' => $new,
				'row' => NXTBPM_Product_Service::get_product_row( $product_id ),
			)
		);
	}

	/**
	 * AJAX: variation rows for one variable product.
	 */
	public function ajax_get_variations() {
		$this->verify_request();

		$parent_id = isset( $_REQUEST['parent_id'] ) ? absint( $_REQUEST['parent_id'] ) : 0; // phpcs:ignore WordPress.Security.NonceVerification.Recommended
		$rows      = array();
		foreach ( NXTBPM_Product_Service::get_variations( $parent_id ) as $variation ) {
			$rows[] = NXTBPM_Product_Service::get_variation_row( $variation );
		}
		wp_send_json_success( array( 'variations' => $rows ) );
	}
}
