<?php
/**
 * Central AJAX Handler.
 *
 * Dispatches all AJAX requests with nonce and capability verification.
 *
 * @package BajBulk\CatalogEditor
 */

namespace BajBulk;

defined( 'ABSPATH' ) || exit;

if ( ! class_exists( 'BajBulk\Ajax_Handler', false ) ) {

/**
 * Class Ajax_Handler
 */
class Ajax_Handler {

	/**
	 * Register AJAX actions.
	 */
	public static function init() {
		$actions = array(
			'bajbulk_get_products',
			'bajbulk_save_field',
			'bajbulk_bulk_action',
			'bajbulk_get_dashboard_data',
			'bajbulk_price_preview',
			'bajbulk_price_apply',
			'bajbulk_clear_sale_prices',
			'bajbulk_stock_preview',
			'bajbulk_stock_apply',
			'bajbulk_duplicate',
			'bajbulk_save_settings',
			'bajbulk_get_categories',
			'bajbulk_get_tags',
			'bajbulk_upload_csv',
			'bajbulk_process_import',
		);

		foreach ( $actions as $action ) {
			add_action( 'wp_ajax_' . $action, array( __CLASS__, 'handle' ) );
		}

		// Direct export action (GET request)
		add_action( 'admin_post_bajbulk_export_csv', array( __CLASS__, 'handle_export_csv' ) );
	}

	/**
	 * Dispatch AJAX request.
	 */
	public static function handle() {
		// Nonce check.
		if ( ! check_ajax_referer( 'bajbulk_nonce', 'nonce', false ) ) {
			wp_send_json_error( array( 'message' => __( 'Security check failed.', 'bajbulk-catalog-editor' ) ), 403 );
		}

		// Capability check.
		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_send_json_error( array( 'message' => __( 'You do not have permission to perform this action.', 'bajbulk-catalog-editor' ) ), 403 );
		}

		$action = isset( $_POST['action'] ) ? sanitize_text_field( wp_unslash( $_POST['action'] ) ) : '';

		switch ( $action ) {
			case 'bajbulk_get_products':
				self::handle_get_products();
				break;

			case 'bajbulk_save_field':
				self::handle_save_field();
				break;

			case 'bajbulk_bulk_action':
				self::handle_bulk_action();
				break;

			case 'bajbulk_get_dashboard_data':
				self::handle_get_dashboard_data();
				break;

			case 'bajbulk_price_preview':
				self::handle_price_preview();
				break;

			case 'bajbulk_price_apply':
				self::handle_price_apply();
				break;

			case 'bajbulk_clear_sale_prices':
				self::handle_clear_sale_prices();
				break;

			case 'bajbulk_stock_preview':
				self::handle_stock_preview();
				break;

			case 'bajbulk_stock_apply':
				self::handle_stock_apply();
				break;

			case 'bajbulk_duplicate':
				self::handle_duplicate();
				break;

			case 'bajbulk_save_settings':
				self::handle_save_settings();
				break;

			case 'bajbulk_get_categories':
				self::handle_get_categories();
				break;

			case 'bajbulk_get_tags':
				self::handle_get_tags();
				break;

			case 'bajbulk_upload_csv':
				self::handle_upload_csv();
				break;

			case 'bajbulk_process_import':
				self::handle_process_import();
				break;

			default:
				wp_send_json_error( array( 'message' => __( 'Invalid action.', 'bajbulk-catalog-editor' ) ) );
		}
	}

	/**
	 * Get products list.
	 */
	private static function handle_get_products() {
		$args = array(
			'page'         => isset( $_POST['page'] ) ? absint( $_POST['page'] ) : 1,
			'per_page'     => isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : get_option( 'bajbulk_products_per_page', 25 ),
			'search'       => isset( $_POST['search'] ) ? sanitize_text_field( wp_unslash( $_POST['search'] ) ) : '',
			'sku'          => isset( $_POST['sku'] ) ? sanitize_text_field( wp_unslash( $_POST['sku'] ) ) : '',
			'category'     => isset( $_POST['category'] ) ? sanitize_text_field( wp_unslash( $_POST['category'] ) ) : '',
			'tag'          => isset( $_POST['tag'] ) ? sanitize_text_field( wp_unslash( $_POST['tag'] ) ) : '',
			'status'       => isset( $_POST['status'] ) ? sanitize_text_field( wp_unslash( $_POST['status'] ) ) : '',
			'type'         => isset( $_POST['type'] ) ? sanitize_text_field( wp_unslash( $_POST['type'] ) ) : '',
			'stock_status' => isset( $_POST['stock_status'] ) ? sanitize_text_field( wp_unslash( $_POST['stock_status'] ) ) : '',
			'orderby'      => isset( $_POST['orderby'] ) ? sanitize_text_field( wp_unslash( $_POST['orderby'] ) ) : 'date',
			'order'        => isset( $_POST['order'] ) ? sanitize_text_field( wp_unslash( $_POST['order'] ) ) : 'DESC',
		);

		$data = Product_Query::get_products( $args );
		wp_send_json_success( $data );
	}

	/**
	 * Save single field.
	 */
	private static function handle_save_field() {
		$product_id = isset( $_POST['product_id'] ) ? absint( $_POST['product_id'] ) : 0;
		$field      = isset( $_POST['field'] ) ? sanitize_key( wp_unslash( $_POST['field'] ) ) : '';
		$raw_value  = isset( $_POST['value'] ) ? wp_unslash( $_POST['value'] ) : '';

		if ( ! $product_id || ! $field ) {
			wp_send_json_error( array( 'message' => __( 'Missing required parameters.', 'bajbulk-catalog-editor' ) ) );
		}

		$value = self::sanitize_field_value( $field, $raw_value );

		$res = Bulk_Editor::save_field( $product_id, $field, $value );
		if ( $res['success'] ) {
			wp_send_json_success( $res );
		} else {
			wp_send_json_error( $res );
		}
	}

	/**
	 * Handle bulk action.
	 */
	private static function handle_bulk_action() {
		$product_ids = isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) $_POST['product_ids'] ) : array();
		$action_name = isset( $_POST['bulk_action'] ) ? sanitize_text_field( wp_unslash( $_POST['bulk_action'] ) ) : '';
		$raw_data    = isset( $_POST['data'] ) && is_array( $_POST['data'] ) ? (array) wp_unslash( $_POST['data'] ) : array();

		if ( empty( $product_ids ) || empty( $action_name ) ) {
			wp_send_json_error( array( 'message' => __( 'No products selected or invalid action.', 'bajbulk-catalog-editor' ) ) );
		}

		$data = self::sanitize_bulk_data( $action_name, $raw_data );

		$res = Bulk_Editor::bulk_action( $product_ids, $action_name, $data );
		wp_send_json_success( $res );
	}

	/**
	 * Get dashboard data.
	 */
	private static function handle_get_dashboard_data() {
		$counts = Product_Query::get_product_counts();
		wp_send_json_success( array( 'counts' => $counts ) );
	}

	/**
	 * Price Preview.
	 */
	private static function handle_price_preview() {
		$args = array(
			'target_type' => isset( $_POST['target_type'] ) ? sanitize_text_field( wp_unslash( $_POST['target_type'] ) ) : 'selected',
			'product_ids' => isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) $_POST['product_ids'] ) : array(),
			'filters'     => self::parse_filters(),
			'field'       => isset( $_POST['field'] ) ? sanitize_text_field( wp_unslash( $_POST['field'] ) ) : 'regular_price',
			'operation'   => isset( $_POST['operation'] ) ? sanitize_text_field( wp_unslash( $_POST['operation'] ) ) : 'increase_percent',
			'value'       => isset( $_POST['value'] ) ? floatval( $_POST['value'] ) : 0,
			'round'       => isset( $_POST['round'] ) ? sanitize_text_field( wp_unslash( $_POST['round'] ) ) : 'none',
		);

		$res = Price_Manager::preview( $args );
		wp_send_json_success( $res );
	}

	/**
	 * Price Apply.
	 */
	private static function handle_price_apply() {
		$args = array(
			'target_type' => isset( $_POST['target_type'] ) ? sanitize_text_field( wp_unslash( $_POST['target_type'] ) ) : 'selected',
			'product_ids' => isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) $_POST['product_ids'] ) : array(),
			'filters'     => self::parse_filters(),
			'field'       => isset( $_POST['field'] ) ? sanitize_text_field( wp_unslash( $_POST['field'] ) ) : 'regular_price',
			'operation'   => isset( $_POST['operation'] ) ? sanitize_text_field( wp_unslash( $_POST['operation'] ) ) : 'increase_percent',
			'value'       => isset( $_POST['value'] ) ? floatval( $_POST['value'] ) : 0,
			'round'       => isset( $_POST['round'] ) ? sanitize_text_field( wp_unslash( $_POST['round'] ) ) : 'none',
		);

		$res = Price_Manager::apply( $args );
		wp_send_json_success( $res );
	}

	/**
	 * Clear Sale Prices.
	 */
	private static function handle_clear_sale_prices() {
		$args = array(
			'target_type' => isset( $_POST['target_type'] ) ? sanitize_text_field( wp_unslash( $_POST['target_type'] ) ) : 'selected',
			'product_ids' => isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) $_POST['product_ids'] ) : array(),
			'filters'     => self::parse_filters(),
		);
		$res = Price_Manager::clear_sale_prices( $args );
		if ( $res['success'] ) {
			wp_send_json_success( $res );
		} else {
			wp_send_json_error( $res );
		}
	}

	/**
	 * Stock Preview.
	 */
	private static function handle_stock_preview() {
		$args = array(
			'target_type'  => isset( $_POST['target_type'] ) ? sanitize_text_field( wp_unslash( $_POST['target_type'] ) ) : 'selected',
			'product_ids'  => isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) $_POST['product_ids'] ) : array(),
			'filters'      => self::parse_filters(),
			'action_type'  => isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : 'set_quantity',
			'value'        => isset( $_POST['value'] ) ? intval( $_POST['value'] ) : 0,
			'stock_status' => isset( $_POST['stock_status'] ) ? sanitize_text_field( wp_unslash( $_POST['stock_status'] ) ) : 'instock',
		);

		$res = Stock_Manager::preview( $args );
		wp_send_json_success( $res );
	}

	/**
	 * Stock Apply.
	 */
	private static function handle_stock_apply() {
		$args = array(
			'target_type'  => isset( $_POST['target_type'] ) ? sanitize_text_field( wp_unslash( $_POST['target_type'] ) ) : 'selected',
			'product_ids'  => isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) $_POST['product_ids'] ) : array(),
			'filters'      => self::parse_filters(),
			'action_type'  => isset( $_POST['action_type'] ) ? sanitize_text_field( wp_unslash( $_POST['action_type'] ) ) : 'set_quantity',
			'value'        => isset( $_POST['value'] ) ? intval( $_POST['value'] ) : 0,
			'stock_status' => isset( $_POST['stock_status'] ) ? sanitize_text_field( wp_unslash( $_POST['stock_status'] ) ) : 'instock',
		);

		$res = Stock_Manager::apply( $args );
		wp_send_json_success( $res );
	}

	/**
	 * Duplicate Products.
	 */
	private static function handle_duplicate() {
		$product_ids = isset( $_POST['product_ids'] ) ? array_map( 'absint', (array) $_POST['product_ids'] ) : array();
		if ( empty( $product_ids ) ) {
			wp_send_json_error( array( 'message' => __( 'No products selected.', 'bajbulk-catalog-editor' ) ) );
		}
		$res = Duplicator::duplicate( $product_ids );
		wp_send_json_success( $res );
	}

	/**
	 * Save Settings.
	 */
	private static function handle_save_settings() {
		$per_page  = isset( $_POST['per_page'] ) ? absint( $_POST['per_page'] ) : 25;
		$low_stock = isset( $_POST['low_stock'] ) ? absint( $_POST['low_stock'] ) : 5;
		$delimiter = isset( $_POST['csv_delimiter'] ) ? sanitize_text_field( wp_unslash( $_POST['csv_delimiter'] ) ) : ',';

		update_option( 'bajbulk_products_per_page', max( 5, min( 100, $per_page ) ) );
		update_option( 'bajbulk_low_stock_threshold', $low_stock );
		update_option( 'bajbulk_csv_delimiter', in_array( $delimiter, array( ',', ';', "\t", '|' ), true ) ? $delimiter : ',' );

		wp_send_json_success( array( 'message' => __( 'Settings saved successfully.', 'bajbulk-catalog-editor' ) ) );
	}

	/**
	 * Get Categories.
	 */
	private static function handle_get_categories() {
		wp_send_json_success( Product_Query::get_categories() );
	}

	/**
	 * Get Tags.
	 */
	private static function handle_get_tags() {
		wp_send_json_success( Product_Query::get_tags() );
	}

	/**
	 * Upload CSV file.
	 */
	private static function handle_upload_csv() {
		if ( empty( $_FILES['file'] ) ) {
			wp_send_json_error( array( 'message' => __( 'No file uploaded.', 'bajbulk-catalog-editor' ) ) );
		}
		$res = Importer::upload_and_parse( $_FILES['file'] );
		if ( $res['success'] ) {
			wp_send_json_success( $res );
		} else {
			wp_send_json_error( $res );
		}
	}

	/**
	 * Process CSV import batch.
	 */
	private static function handle_process_import() {
		$file_token  = isset( $_POST['file_token'] ) ? sanitize_file_name( wp_unslash( $_POST['file_token'] ) ) : '';
		$raw_mapping = isset( $_POST['mapping'] ) && is_array( $_POST['mapping'] ) ? wp_unslash( $_POST['mapping'] ) : array();
		$offset      = isset( $_POST['offset'] ) ? absint( $_POST['offset'] ) : 0;

		$mapping = array();
		foreach ( $raw_mapping as $m_key => $m_val ) {
			$mapping[ sanitize_key( $m_key ) ] = ( '' !== $m_val && null !== $m_val ) ? absint( $m_val ) : '';
		}

		if ( empty( $file_token ) || empty( $mapping ) ) {
			wp_send_json_error( array( 'message' => __( 'Invalid import parameters.', 'bajbulk-catalog-editor' ) ) );
		}

		$res = Importer::process_batch( $file_token, $mapping, $offset );
		wp_send_json_success( $res );
	}

	/**
	 * Handle Export CSV (Direct file stream).
	 */
	public static function handle_export_csv() {
		if ( ! check_admin_referer( 'bajbulk_export_nonce', 'nonce' ) ) {
			wp_die( esc_html__( 'Security check failed.', 'bajbulk-catalog-editor' ) );
		}

		if ( ! current_user_can( 'manage_woocommerce' ) ) {
			wp_die( esc_html__( 'You do not have permission to export products.', 'bajbulk-catalog-editor' ) );
		}

		$target_type = isset( $_GET['target_type'] ) ? sanitize_text_field( wp_unslash( $_GET['target_type'] ) ) : 'all';
		$product_ids = isset( $_GET['product_ids'] ) ? array_map( 'absint', array_filter( explode( ',', wp_unslash( $_GET['product_ids'] ) ) ) ) : array();
		$category    = isset( $_GET['category'] ) ? sanitize_text_field( wp_unslash( $_GET['category'] ) ) : '';
		$fields      = isset( $_GET['fields'] ) ? array_map( 'sanitize_text_field', (array) wp_unslash( $_GET['fields'] ) ) : array();

		Exporter::export( array(
			'target_type' => $target_type,
			'product_ids' => $product_ids,
			'filters'     => ! empty( $category ) ? array( 'category' => $category ) : array(),
			'fields'      => $fields,
		) );
	}

	/**
	 * Helper: Sanitize single field value based on field type.
	 *
	 * @param string $field
	 * @param mixed  $value
	 * @return mixed
	 */
	private static function sanitize_field_value( $field, $value ) {
		switch ( $field ) {
			case 'name':
			case 'sku':
				return sanitize_text_field( $value );

			case 'regular_price':
			case 'sale_price':
				return ( '' === $value || null === $value ) ? '' : wc_format_decimal( $value );

			case 'stock_quantity':
				return ( '' === $value || null === $value ) ? null : max( 0, (int) $value );

			case 'stock_status':
				$status = sanitize_text_field( $value );
				return in_array( $status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $status : 'instock';

			case 'status':
				$status = sanitize_text_field( $value );
				return in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $status : 'publish';

			case 'categories':
			case 'tags':
				return is_array( $value ) ? array_map( 'absint', $value ) : array();

			default:
				return is_array( $value ) ? array_map( 'sanitize_text_field', $value ) : sanitize_text_field( $value );
		}
	}

	/**
	 * Helper: Sanitize bulk action data payload.
	 *
	 * @param string $action_name
	 * @param array  $raw_data
	 * @return array
	 */
	private static function sanitize_bulk_data( $action_name, $raw_data ) {
		$sanitized = array();

		switch ( $action_name ) {
			case 'status':
				$status = isset( $raw_data['status'] ) ? sanitize_text_field( $raw_data['status'] ) : 'publish';
				$sanitized['status'] = in_array( $status, array( 'publish', 'draft', 'pending', 'private' ), true ) ? $status : 'publish';
				break;

			case 'stock_status':
				$stock_status = isset( $raw_data['stock_status'] ) ? sanitize_text_field( $raw_data['stock_status'] ) : 'instock';
				$sanitized['stock_status'] = in_array( $stock_status, array( 'instock', 'outofstock', 'onbackorder' ), true ) ? $stock_status : 'instock';
				break;

			case 'set_category':
			case 'add_category':
				$sanitized['category_ids'] = ! empty( $raw_data['category_ids'] ) ? array_map( 'absint', (array) $raw_data['category_ids'] ) : array();
				break;

			default:
				if ( is_array( $raw_data ) ) {
					foreach ( $raw_data as $k => $v ) {
						if ( is_array( $v ) ) {
							$sanitized[ sanitize_key( $k ) ] = array_map( 'sanitize_text_field', $v );
						} else {
							$sanitized[ sanitize_key( $k ) ] = sanitize_text_field( $v );
						}
					}
				}
				break;
		}

		return $sanitized;
	}

	/**
	 * Helper: Parse filters from POST data.
	 *
	 * @return array
	 */
	private static function parse_filters() {
		$filters = array();
		if ( ! empty( $_POST['category'] ) ) {
			$filters['category'] = sanitize_text_field( wp_unslash( $_POST['category'] ) );
		}
		if ( ! empty( $_POST['status'] ) ) {
			$filters['status'] = sanitize_text_field( wp_unslash( $_POST['status'] ) );
		}
		if ( ! empty( $_POST['stock_status'] ) ) {
			$filters['stock_status'] = sanitize_text_field( wp_unslash( $_POST['stock_status'] ) );
		}
		return $filters;
	}
}
}
