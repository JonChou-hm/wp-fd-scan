<?php
/**
 * Manual sync endpoints (orders, products).
 *
 * @package Webkul\SalesforceConnector
 */

namespace Webkul\SalesforceConnector\Rest;

defined( 'ABSPATH' ) || exit;

/**
 * /orders and /products routes.
 */
class Sync_Controller extends Rest_Controller {

	/**
	 * Routes.
	 */
	public function register_routes() {
		$this->route(
			'/orders/(?P<id>\d+)/sync',
			array(
				'POST' => array(
					'sync_order',
					$this->id_arg() + array(
						'force'    => array(
							'type'    => 'boolean',
							'default' => false,
						),
						'feed_ids' => array(
							'type'    => 'array',
							'items'   => array( 'type' => 'integer' ),
							'default' => array(),
						),
					),
				),
			)
		);
		$this->route( '/orders/(?P<id>\d+)/status', array( 'GET' => array( 'order_status', $this->id_arg() ) ) );
		$this->route(
			'/products',
			array(
				'GET' => array(
					'list_products',
					array(
						'page'     => array(
							'type'    => 'integer',
							'default' => 1,
						),
						'per_page' => array(
							'type'    => 'integer',
							'default' => 20,
							'minimum' => 1,
							'maximum' => 100,
						),
						'search'   => array(
							'type'              => 'string',
							'default'           => '',
							'sanitize_callback' => 'sanitize_text_field',
						),
						'status'   => array(
							'type'    => 'string',
							'default' => '',
							'enum'    => array( '', 'synced', 'error', 'unsynced' ),
						),
					),
				),
			)
		);
		$this->route( '/products/(?P<id>\d+)/sync', array( 'POST' => array( 'sync_product', $this->id_arg() ) ) );
	}

	/**
	 * POST /orders/{id}/sync – run feeds now.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function sync_order( \WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );
		if ( ! $order || $order instanceof \WC_Order_Refund ) {
			return new \WP_Error( 'wksfc_order_not_found', __( 'Order not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
		}
		$results = wksfc()->runner()->run_for_order(
			$order,
			'manual',
			array(
				'manual'   => true,
				'force'    => (bool) $request['force'],
				'feed_ids' => (array) $request['feed_ids'],
			)
		);
		return rest_ensure_response(
			array(
				'results' => $results,
				'links'   => $this->links_for_order( $order ),
			)
		);
	}

	/**
	 * GET /orders/{id}/status.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function order_status( \WP_REST_Request $request ) {
		$order = wc_get_order( (int) $request['id'] );
		if ( ! $order ) {
			return new \WP_Error( 'wksfc_order_not_found', __( 'Order not found.', 'webkul-commerce-sync-for-salesforce-and-woocommerce' ), array( 'status' => 404 ) );
		}
		$logs = wksfc()->log_repository()->query(
			array(
				'wc_type'  => 'order',
				'wc_id'    => $order->get_id(),
				'per_page' => 5,
			)
		);
		return rest_ensure_response(
			array(
				'links' => $this->links_for_order( $order ),
				'logs'  => $logs['items'],
			)
		);
	}

	/**
	 * Links of an order with record URLs.
	 *
	 * @param \WC_Order $order Order.
	 * @return array[]
	 */
	public function links_for_order( \WC_Order $order ) {
		$out = array();
		foreach ( wksfc()->object_map()->for_wc( 'order', array( $order->get_id() ) ) as $row ) {
			$account = wksfc()->accounts()->get( $row->account_id );
			$feed    = wksfc()->feeds()->get( $row->feed_id );
			$out[]   = array(
				'account'   => $account ? $account->name : '',
				'feed'      => $feed ? $feed->name : '',
				'sf_object' => $row->sf_object,
				'sf_id'     => $row->sf_id,
				'status'    => $row->status,
				'error'     => $row->last_error,
				'synced_at' => $row->synced_at,
				'url'       => $account && $row->sf_id ? rtrim( $account->credential( 'instance_url' ), '/' ) . '/' . $row->sf_id : '',
			);
		}
		return $out;
	}

	/**
	 * GET /products – WooCommerce products with their Salesforce link.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response
	 */
	public function list_products( \WP_REST_Request $request ) {
		$account = wksfc()->product_sync()->account();
		$args    = array(
			'limit'    => min( 100, max( 1, (int) $request['per_page'] ) ),
			'page'     => max( 1, (int) $request['page'] ),
			'paginate' => true,
			'orderby'  => 'date',
			'order'    => 'DESC',
			'type'     => array( 'simple', 'variable', 'grouped', 'external' ),
			'status'   => array( 'publish', 'private', 'draft' ),
		);
		if ( '' !== $request['search'] ) {
			$args['s'] = $request['search'];
		}
		$status_filter = (string) $request['status'];
		if ( $status_filter && $account ) {
			global $wpdb;
			$table = \Webkul\SalesforceConnector\Installer::tables()['object_map'];
			if ( 'unsynced' === $status_filter ) {
				// Products with no "synced" map row, resolved in SQL so no exclusion list hits WP_Query.
				$ids = $wpdb->get_col( // phpcs:ignore WordPress.DB.DirectDatabaseQuery
					$wpdb->prepare(
						"SELECT p.ID FROM {$wpdb->posts} p LEFT JOIN %i m ON m.wc_id = p.ID AND m.account_id = %d AND m.feed_id = 0 AND m.wc_type = 'product' AND m.status = 'synced' WHERE p.post_type = 'product' AND p.post_status IN ('publish', 'private', 'draft') AND m.id IS NULL",
						$table,
						$account->id
					)
				);
			} else {
				$ids = $wpdb->get_col( $wpdb->prepare( "SELECT wc_id FROM %i WHERE account_id = %d AND feed_id = 0 AND wc_type = 'product' AND status = %s", $table, $account->id, $status_filter ) ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery
			}
			$ids             = array_map( 'intval', (array) $ids );
			$args['include'] = $ids ?: array( 0 );
		}
		$result = wc_get_products( $args );
		$items  = array();
		foreach ( $result->products as $product ) {
			$row     = $account ? wksfc()->object_map()->get( $account->id, 0, 'product', $product->get_id() ) : null;
			$items[] = array(
				'id'        => $product->get_id(),
				'name'      => $product->get_name(),
				'sku'       => $product->get_sku(),
				'type'      => $product->get_type(),
				'price'     => $product->get_price(),
				'status'    => $row ? $row->status : 'unsynced',
				'sf_id'     => $row ? $row->sf_id : '',
				'error'     => $row ? $row->last_error : '',
				'synced_at' => $row ? $row->synced_at : null,
				'edit_url'  => get_edit_post_link( $product->get_id(), 'raw' ),
				'sf_url'    => $row && $row->sf_id && $account ? rtrim( $account->credential( 'instance_url' ), '/' ) . '/' . $row->sf_id : '',
			);
		}
		return rest_ensure_response(
			array(
				'items' => $items,
				'total' => (int) $result->total,
				'pages' => (int) $result->max_num_pages,
				'stats' => wksfc()->object_map()->count_by_status( 'product' ),
			)
		);
	}

	/**
	 * POST /products/{id}/sync.
	 *
	 * @param \WP_REST_Request $request Request.
	 * @return \WP_REST_Response|\WP_Error
	 */
	public function sync_product( \WP_REST_Request $request ) {
		$result = wksfc()->product_sync()->sync( (int) $request['id'] );
		return is_wp_error( $result ) ? $this->error( $result ) : rest_ensure_response( $result );
	}
}
